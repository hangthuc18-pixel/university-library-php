<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';

$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents("php://input"), true) ?? [];

switch ($method) {
    case 'GET':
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

        // 1. Đối chiếu ID thẻ có tồn tại trong kho physical_cards không
        $physStmt = $pdo->prepare("SELECT id, status FROM physical_cards WHERE card_code = :card_code LIMIT 1");
        $physStmt->execute([':card_code' => $cardCode]);
        $physCard = $physStmt->fetch();

        if (!$physCard) {
            http_response_code(400);
            echo json_encode([
                "success" => false,
                "message" => "Sai ID thẻ vật lý! Mã '$cardCode' không tồn tại trong CSDL. Vui lòng nhập lại."
            ]);
            exit;
        }

        // 2. Kiểm tra thẻ đã cấp cho người khác chưa
        $dupHolder = $pdo->prepare("SELECT full_name FROM library_cards WHERE card_code = :card_code LIMIT 1");
        $dupHolder->execute([':card_code' => $cardCode]);
        if ($existingHolder = $dupHolder->fetch()) {
            http_response_code(400);
            echo json_encode([
                "success" => false,
                "message" => "Thẻ '$cardCode' đã được cấp cho độc giả {$existingHolder['full_name']} rồi! Không thể cấp trùng."
            ]);
            exit;
        }

        if ($physCard['status'] === 'revoked') {
            http_response_code(400);
            echo json_encode([
                "success" => false,
                "message" => "Thẻ '$cardCode' đang bị khóa do quá hạn! Hãy xóa ID thẻ này ở Mục 1 rồi thêm lại như thẻ mới."
            ]);
            exit;
        }

        try {
            $pdo->beginTransaction();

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
                "message" => "Khớp ID thẻ! Đã lưu thông tin độc giả đăng ký thẻ $cardCode.",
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
                echo json_encode(["success" => false, "message" => "Sai ID thẻ vật lý! Mã '$newCardCode' không tồn tại trong CSDL."]);
                exit;
            }
            if ($physCard['status'] !== 'available') {
                http_response_code(400);
                echo json_encode(["success" => false, "message" => "Thẻ vật lý '$newCardCode' hiện không trống."]);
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
            $cleanCode = trim($cardCode);
            $pdo->prepare("DELETE FROM library_cards WHERE card_code = :card_code")
                ->execute([':card_code' => $cleanCode]);

            $pdo->prepare("UPDATE physical_cards SET status = 'revoked' WHERE card_code = :card_code")
                ->execute([':card_code' => $cleanCode]);

            echo json_encode(["success" => true, "message" => "Đã xóa hồ sơ độc giả và khóa thẻ quá hạn $cleanCode."]);
        } elseif ($id) {
            $findStmt = $pdo->prepare("SELECT card_code FROM library_cards WHERE id = :id LIMIT 1");
            $findStmt->execute([':id' => (int)$id]);
            $row = $findStmt->fetch();

            $pdo->prepare("DELETE FROM library_cards WHERE id = :id")
                ->execute([':id' => (int)$id]);

            if ($row) {
                $pdo->prepare("UPDATE physical_cards SET status = 'available' WHERE card_code = :code")
                    ->execute([':code' => $row['card_code']]);
            }

            echo json_encode(["success" => true, "message" => "Đã xóa thông tin đăng ký thẻ và trả thẻ về trạng thái Trống."]);
        } else {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Thiếu ID hoặc mã thẻ cần xóa."]);
        }
        break;

    default:
        http_response_code(405);
        echo json_encode(["success" => false, "message" => "Method not allowed"]);
}
