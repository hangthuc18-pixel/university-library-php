<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';

$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents("php://input"), true) ?? [];

switch ($method) {
    case 'GET':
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

        // 1. Cấm thêm trùng ID thẻ đang tồn tại trong CSDL
        $checkStmt = $pdo->prepare("SELECT id FROM physical_cards WHERE card_code = :card_code LIMIT 1");
        $checkStmt->execute([':card_code' => $cardCode]);
        if ($checkStmt->fetch()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "ID thẻ vật lý '$cardCode' đã tồn tại trong CSDL! Không được thêm trùng ID."]);
            exit;
        }

        // 2. Thêm mới hoàn toàn (tính là ID mới với trạng thái Trống)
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

        // Chỉ chặn nếu thẻ đang có người đăng ký ở Mục 2
        $activeHolder = $pdo->prepare("SELECT id FROM library_cards WHERE card_code = :code LIMIT 1");
        $activeHolder->execute([':code' => $card['card_code']]);
        if ($activeHolder->fetch()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Thẻ '{$card['card_code']}' đang gắn với độc giả ở Mục 2, hãy xóa đăng ký độc giả trước!"]);
            exit;
        }

        // Xóa vĩnh viễn khỏi bảng physical_cards -> ID không còn tồn tại trong CSDL
        $delStmt = $pdo->prepare("DELETE FROM physical_cards WHERE id = :id");
        $delStmt->execute([':id' => (int)$id]);

        echo json_encode(["success" => true, "message" => "Đã xóa vĩnh viễn ID thẻ '{$card['card_code']}' khỏi CSDL."]);
        break;

    default:
        http_response_code(405);
        echo json_encode(["success" => false, "message" => "Method not allowed"]);
}
