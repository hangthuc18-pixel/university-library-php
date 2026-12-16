<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';

$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents("php://input"), true) ?? [];

switch ($method) {
    case 'GET':
        if (!empty($_GET['available_cards'])) {
            $stmt = $pdo->query("
                SELECT pc.card_code
                FROM physical_cards pc
                LEFT JOIN library_cards lc ON pc.card_code = lc.card_code
                WHERE pc.status = 'available' AND lc.id IS NULL
                ORDER BY pc.card_code ASC
            ");
            $codes = array_column($stmt->fetchAll(), 'card_code');
            echo json_encode(["success" => true, "data" => $codes]);
            exit;
        }

        if (!empty($_GET['card_code'])) {
            $cardCode = trim($_GET['card_code']);

            $physStmt = $pdo->prepare("SELECT card_code, status FROM physical_cards WHERE card_code = :card_code LIMIT 1");
            $physStmt->execute([':card_code' => $cardCode]);
            $physCard = $physStmt->fetch();

            if (!$physCard) {
                http_response_code(404);
                echo json_encode([
                    "success" => false,
                    "message" => "Mã thẻ vật lý '$cardCode' không tồn tại trong cơ sở dữ liệu!"
                ]);
                exit;
            }

            if ($physCard['status'] === 'revoked') {
                http_response_code(403);
                echo json_encode([
                    "success" => false,
                    "message" => "Thẻ vật lý '$cardCode' đã bị thu hồi/khóa do vi phạm quá hạn!"
                ]);
                exit;
            }

            $stmt = $pdo->prepare("
                SELECT lc.*
                FROM library_cards lc
                JOIN physical_cards pc ON lc.card_code = pc.card_code
                WHERE lc.card_code = :card_code
                  AND lc.status = 'active'
                LIMIT 1
            ");
            $stmt->execute([':card_code' => $cardCode]);
            $card = $stmt->fetch();

            if (!$card) {
                http_response_code(404);
                echo json_encode([
                    "success" => false,
                    "message" => "Thẻ vật lý '$cardCode' chưa được thủ thư đăng ký thông tin độc giả!"
                ]);
                exit;
            }

            echo json_encode(["success" => true, "data" => $card]);
        } else {
            $stmt = $pdo->query("SELECT * FROM library_cards ORDER BY id DESC");
            echo json_encode(["success" => true, "data" => $stmt->fetchAll()]);
        }
        break;

    case 'POST':
        if (empty($input['card_code']) || empty($input['holder_code']) || empty($input['full_name'])) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Vui lòng nhập đầy đủ Mã thẻ vật lý, Mã định danh và Họ tên."]);
            exit;
        }

        $cardCode = trim($input['card_code']);

        // 1. Đối chiếu ID thẻ có sẵn trong CSDL physical_cards
        $physStmt = $pdo->prepare("SELECT id, status FROM physical_cards WHERE card_code = :card_code LIMIT 1");
        $physStmt->execute([':card_code' => $cardCode]);
        $physCard = $physStmt->fetch();

        if (!$physCard) {
            http_response_code(400);
            echo json_encode([
                "success" => false,
                "message" => "Sai ID thẻ vật lý! Mã '$cardCode' không tồn tại trong kho thẻ CSDL. Vui lòng nhập lại."
            ]);
            exit;
        }

        // 2. Kiểm tra thẻ đã có người đăng ký chưa
        $dupHolder = $pdo->prepare("SELECT full_name FROM library_cards WHERE card_code = :card_code LIMIT 1");
        $dupHolder->execute([':card_code' => $cardCode]);
        if ($existingHolder = $dupHolder->fetch()) {
            http_response_code(400);
            echo json_encode([
                "success" => false,
                "message" => "Thẻ '$cardCode' đã được cấp cho độc giả {$existingHolder['full_name']} rồi! Hãy chọn thẻ trống khác."
            ]);
            exit;
        }

        if ($physCard['status'] === 'revoked') {
            http_response_code(400);
            echo json_encode([
                "success" => false,
                "message" => "Thẻ vật lý '$cardCode' đã bị thu hồi/khóa, không thể đăng ký mới!"
            ]);
            exit;
        }

        // 3. Chặn cấp lại thẻ nếu còn sách chưa trả từ trước
        $unreturnedStmt = $pdo->prepare("
            SELECT COUNT(*) FROM loan_records
            WHERE card_code = :card_code AND status IN ('borrowed', 'overdue')
        ");
        $unreturnedStmt->execute([':card_code' => $cardCode]);
        if ((int)$unreturnedStmt->fetchColumn() > 0) {
            http_response_code(400);
            echo json_encode([
                "success" => false,
                "message" => "Thẻ '$cardCode' vẫn còn phiếu mượn chưa trả ở Mục 4! Vui lòng xử lý trả sách trước khi cấp cho độc giả mới."
            ]);
            exit;
        }

        try {
            $pdo->beginTransaction();

            // Dọn sạch các mục giỏ chờ 'cart' cũ (nếu có)
            $pdo->prepare("DELETE FROM loan_records WHERE card_code = :card_code AND status = 'cart'")
                ->execute([':card_code' => $cardCode]);

            $stmt = $pdo->prepare("
                INSERT INTO library_cards (card_code, holder_code, full_name, reader_type, email, phone, status)
                VALUES (:card_code, :holder_code, :full_name, :reader_type, :email, :phone, :status)
            ");
            $stmt->execute([
                ':card_code'   => $cardCode,
                ':holder_code' => trim($input['holder_code']),
                ':full_name'   => trim($input['full_name']),
                ':reader_type' => $input['reader_type'] ?? 'student',
                ':email'       => trim($input['email'] ?? ''),
                ':phone'       => trim($input['phone'] ?? ''),
                ':status'      => $input['status'] ?? 'active',
            ]);
            $newId = $pdo->lastInsertId();

            $updPhys = $pdo->prepare("UPDATE physical_cards SET status = 'assigned' WHERE card_code = :card_code");
            $updPhys->execute([':card_code' => $cardCode]);

            $pdo->commit();
            http_response_code(201);
            echo json_encode([
                "success" => true,
                "message" => "Khớp ID thẻ! Đã lưu thông tin độc giả gắn với thẻ $cardCode.",
                "id" => $newId
            ]);
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Lỗi đăng ký thẻ: " . $e->getMessage()]);
        }
        break;

    case 'PUT':
        if (empty($input['id']) || empty($input['card_code']) || empty($input['holder_code']) || empty($input['full_name'])) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Thiếu thông tin bắt buộc khi cập nhật thẻ."]);
            exit;
        }

        $id = (int)$input['id'];
        $newCardCode = trim($input['card_code']);

        $oldStmt = $pdo->prepare("SELECT card_code FROM library_cards WHERE id = :id LIMIT 1");
        $oldStmt->execute([':id' => $id]);
        $oldRow = $oldStmt->fetch();

        if (!$oldRow) {
            http_response_code(404);
            echo json_encode(["success" => false, "message" => "Không tìm thấy hồ sơ thẻ cần sửa."]);
            exit;
        }

        $oldCardCode = $oldRow['card_code'];

        if ($newCardCode !== $oldCardCode) {
            $physStmt = $pdo->prepare("SELECT status FROM physical_cards WHERE card_code = :card_code LIMIT 1");
            $physStmt->execute([':card_code' => $newCardCode]);
            $physCard = $physStmt->fetch();

            if (!$physCard) {
                http_response_code(400);
                echo json_encode(["success" => false, "message" => "Sai ID thẻ vật lý! Mã '$newCardCode' không tồn tại trong kho thẻ."]);
                exit;
            }
            if ($physCard['status'] !== 'available') {
                http_response_code(400);
                echo json_encode(["success" => false, "message" => "Thẻ vật lý '$newCardCode' hiện không trống (đã cấp hoặc bị khóa)."]);
                exit;
            }
        }

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                UPDATE library_cards
                SET card_code = :card_code,
                    holder_code = :holder_code,
                    full_name = :full_name,
                    reader_type = :reader_type,
                    email = :email,
                    phone = :phone,
                    status = :status
                WHERE id = :id
            ");
            $stmt->execute([
                ':id'          => $id,
                ':card_code'   => $newCardCode,
                ':holder_code' => trim($input['holder_code']),
                ':full_name'   => trim($input['full_name']),
                ':reader_type' => $input['reader_type'] ?? 'student',
                ':email'       => trim($input['email'] ?? ''),
                ':phone'       => trim($input['phone'] ?? ''),
                ':status'      => $input['status'] ?? 'active',
            ]);

            if ($newCardCode !== $oldCardCode) {
                $pdo->prepare("UPDATE physical_cards SET status = 'available' WHERE card_code = :code")
                    ->execute([':code' => $oldCardCode]);
                $pdo->prepare("UPDATE physical_cards SET status = 'assigned' WHERE card_code = :code")
                    ->execute([':code' => $newCardCode]);
            }

            $pdo->commit();
            echo json_encode(["success" => true, "message" => "Cập nhật thông tin thẻ thành công!"]);
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Lỗi cập nhật thẻ: " . $e->getMessage()]);
        }
        break;

    case 'DELETE':
        $id = $_GET['id'] ?? ($input['id'] ?? null);
        $cardCode = $_GET['card_code'] ?? ($input['card_code'] ?? null);

        if ($cardCode) {
            // Thu hồi thẻ quá hạn từ Mục 4
            $cleanCode = trim($cardCode);
            $checkCard = $pdo->prepare("SELECT id FROM library_cards WHERE card_code = :card_code LIMIT 1");
            $checkCard->execute([':card_code' => $cleanCode]);
            if (!$checkCard->fetch()) {
                http_response_code(400);
                echo json_encode(["success" => false, "message" => "Thông tin thẻ '$cleanCode' đã được xóa trước đó rồi."]);
                exit;
            }

            $pdo->prepare("DELETE FROM library_cards WHERE card_code = :card_code")
                ->execute([':card_code' => $cleanCode]);

            // Xóa sạch các sách đang nằm trong danh sách chờ mượn 'cart' của thẻ này
            $pdo->prepare("DELETE FROM loan_records WHERE card_code = :card_code AND status = 'cart'")
                ->execute([':card_code' => $cleanCode]);

            $pdo->prepare("UPDATE physical_cards SET status = 'revoked' WHERE card_code = :card_code")
                ->execute([':card_code' => $cleanCode]);

            echo json_encode(["success" => true, "message" => "Đã xóa hồ sơ độc giả và khóa thẻ quá hạn $cleanCode."]);
        } elseif ($id) {
            // Xóa đăng ký thẻ thông thường ở Mục 2
            $findStmt = $pdo->prepare("SELECT card_code FROM library_cards WHERE id = :id LIMIT 1");
            $findStmt->execute([':id' => (int)$id]);
            $row = $findStmt->fetch();

            if (!$row) {
                http_response_code(404);
                echo json_encode(["success" => false, "message" => "Không tìm thấy hồ sơ thẻ cần xóa."]);
                exit;
            }

            $code = $row['card_code'];

            // Chặn xóa nếu độc giả vẫn đang giữ sách chưa trả
            $unreturnedStmt = $pdo->prepare("
                SELECT COUNT(*) FROM loan_records
                WHERE card_code = :code AND status IN ('borrowed', 'overdue')
            ");
            $unreturnedStmt->execute([':code' => $code]);
            if ((int)$unreturnedStmt->fetchColumn() > 0) {
                http_response_code(400);
                echo json_encode([
                    "success" => false,
                    "message" => "Không thể xóa! Độc giả dùng thẻ '$code' vẫn đang giữ sách chưa trả. Vui lòng đánh dấu đã trả ở Mục 4 trước."
                ]);
                exit;
            }

            $pdo->prepare("DELETE FROM library_cards WHERE id = :id")
                ->execute([':id' => (int)$id]);

            // Dọn sạch các mục chờ mượn 'cart' của thẻ này
            $pdo->prepare("DELETE FROM loan_records WHERE card_code = :code AND status = 'cart'")
                ->execute([':code' => $code]);

            // Hoàn thẻ vật lý về trạng thái Trống (available)
            $pdo->prepare("UPDATE physical_cards SET status = 'available' WHERE card_code = :code")
                ->execute([':code' => $code]);

            echo json_encode(["success" => true, "message" => "Đã xóa hoàn toàn thông tin đăng ký và hoàn thẻ '$code' về trạng thái Trống."]);
        } else {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Thiếu ID hoặc mã thẻ cần xóa."]);
        }
        break;

    default:
        http_response_code(405);
        echo json_encode(["success" => false, "message" => "Method not allowed"]);
}
