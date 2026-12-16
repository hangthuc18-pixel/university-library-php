<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';

$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents("php://input"), true) ?? [];

switch ($method) {
    case 'GET':
        // Luôn đối chiếu trực tiếp với library_cards để trạng thái không bao giờ bị lệch
        $stmt = $pdo->query("
            SELECT pc.id, pc.card_code, pc.created_at,
                   CASE
                       WHEN lc.id IS NOT NULL THEN 'assigned'
                       ELSE pc.status
                   END AS status,
                   lc.full_name AS holder_name
            FROM physical_cards pc
            LEFT JOIN library_cards lc ON pc.card_code = lc.card_code
            ORDER BY pc.id DESC
        ");
        echo json_encode(["success" => true, "data" => $stmt->fetchAll()]);
        break;

    case 'POST':
        $cardCode = trim($input['card_code'] ?? '');
        if ($cardCode === '') {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Vui lòng nhập ID thẻ vật lý cần thêm vào CSDL!"]);
            exit;
        }

        // 1. Kiểm tra trùng trong kho physical_cards
        $checkStmt = $pdo->prepare("SELECT id FROM physical_cards WHERE card_code = :card_code LIMIT 1");
        $checkStmt->execute([':card_code' => $cardCode]);
        if ($checkStmt->fetch()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "ID thẻ vật lý '$cardCode' đã tồn tại trong kho thẻ!"]);
            exit;
        }

        // 2. Kiểm tra thẻ có đang gắn với độc giả trong library_cards không
        $holderStmt = $pdo->prepare("SELECT full_name FROM library_cards WHERE card_code = :card_code LIMIT 1");
        $holderStmt->execute([':card_code' => $cardCode]);
        if ($holder = $holderStmt->fetch()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "ID thẻ '$cardCode' hiện đang được cấp cho độc giả {$holder['full_name']}!"]);
            exit;
        }

        // 3. Chặn thêm lại ID thẻ cũ nếu vẫn còn sách chưa trả (borrowed / overdue)
        $unreturnedStmt = $pdo->prepare("
            SELECT COUNT(*) FROM loan_records
            WHERE card_code = :card_code AND status IN ('borrowed', 'overdue')
        ");
        $unreturnedStmt->execute([':card_code' => $cardCode]);
        if ((int)$unreturnedStmt->fetchColumn() > 0) {
            http_response_code(400);
            echo json_encode([
                "success" => false,
                "message" => "Không thể thêm lại '$cardCode' vì mã thẻ này vẫn còn phiếu mượn sách chưa trả ở Mục 4! Hãy đánh dấu đã trả hết trước."
            ]);
            exit;
        }

        // Dọn sạch các dòng giỏ chờ 'cart' cũ (nếu có) trước khi đưa thẻ vào kho
        $pdo->prepare("DELETE FROM loan_records WHERE card_code = :card_code AND status = 'cart'")
            ->execute([':card_code' => $cardCode]);

        $stmt = $pdo->prepare("INSERT INTO physical_cards (card_code, status) VALUES (:card_code, 'available')");
        $stmt->execute([':card_code' => $cardCode]);

        http_response_code(201);
        echo json_encode([
            "success" => true,
            "message" => "Đã thêm ID thẻ vật lý '$cardCode' vào CSDL thành công!",
            "id" => $pdo->lastInsertId()
        ]);
        break;

    case 'DELETE':
        $id = $_GET['id'] ?? ($input['id'] ?? null);
        if (!$id) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Thiếu ID thẻ cần xóa."]);
            exit;
        }

        $findStmt = $pdo->prepare("SELECT card_code, status FROM physical_cards WHERE id = :id LIMIT 1");
        $findStmt->execute([':id' => (int)$id]);
        $card = $findStmt->fetch();

        if (!$card) {
            http_response_code(404);
            echo json_encode(["success" => false, "message" => "Không tìm thấy ID thẻ vật lý này."]);
            exit;
        }

        // Kiểm tra thực tế trong library_cards
        $activeHolder = $pdo->prepare("SELECT id FROM library_cards WHERE card_code = :code LIMIT 1");
        $activeHolder->execute([':code' => $card['card_code']]);
        if ($card['status'] === 'assigned' || $activeHolder->fetch()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Thẻ '{$card['card_code']}' đang được độc giả sử dụng, không thể xóa!"]);
            exit;
        }

        // Kiểm tra còn sách đang mượn/quá hạn chưa trả không
        $unreturnedStmt = $pdo->prepare("
            SELECT COUNT(*) FROM loan_records
            WHERE card_code = :code AND status IN ('borrowed', 'overdue')
        ");
        $unreturnedStmt->execute([':code' => $card['card_code']]);
        if ((int)$unreturnedStmt->fetchColumn() > 0) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Thẻ '{$card['card_code']}' vẫn còn sách chưa trả ở Mục 4, không thể xóa!"]);
            exit;
        }

        $pdo->prepare("DELETE FROM loan_records WHERE card_code = :code AND status = 'cart'")
            ->execute([':code' => $card['card_code']]);

        $delStmt = $pdo->prepare("DELETE FROM physical_cards WHERE id = :id");
        $delStmt->execute([':id' => (int)$id]);

        echo json_encode(["success" => true, "message" => "Đã xóa hoàn toàn ID thẻ '{$card['card_code']}' khỏi CSDL."]);
        break;

    default:
        http_response_code(405);
        echo json_encode(["success" => false, "message" => "Method not allowed"]);
}
