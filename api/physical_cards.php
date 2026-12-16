<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';

$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents("php://input"), true) ?? [];

switch ($method) {
    case 'GET':
        $stmt = $pdo->query("SELECT * FROM physical_cards ORDER BY id DESC");
        echo json_encode(["success" => true, "data" => $stmt->fetchAll()]);
        break;

    case 'POST':
        $cardCode = trim($input['card_code'] ?? '');
        if ($cardCode === '') {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Vui lòng nhập ID thẻ vật lý cần thêm vào CSDL!"]);
            exit;
        }

        // Kiểm tra trùng ID thẻ trong CSDL
        $checkStmt = $pdo->prepare("SELECT id FROM physical_cards WHERE card_code = :card_code LIMIT 1");
        $checkStmt->execute([':card_code' => $cardCode]);
        if ($checkStmt->fetch()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "ID thẻ vật lý '$cardCode' đã tồn tại trong CSDL rồi!"]);
            exit;
        }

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

        if ($card['status'] === 'assigned') {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Thẻ '{$card['card_code']}' đang được độc giả sử dụng, không thể xóa!"]);
            exit;
        }

        $delStmt = $pdo->prepare("DELETE FROM physical_cards WHERE id = :id");
        $delStmt->execute([':id' => (int)$id]);

        echo json_encode(["success" => true, "message" => "Đã xóa ID thẻ '{$card['card_code']}' khỏi CSDL."]);
        break;

    default:
        http_response_code(405);
        echo json_encode(["success" => false, "message" => "Method not allowed"]);
}
