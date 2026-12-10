<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';

$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents("php://input"), true) ?? [];

switch ($method) {
    case 'GET':
        if (!empty($_GET['card_code'])) {
            $stmt = $pdo->prepare("SELECT * FROM library_cards WHERE card_code = :card_code LIMIT 1");
            $stmt->execute([':card_code' => trim($_GET['card_code'])]);
            $card = $stmt->fetch();
            if (!$card) {
                http_response_code(404);
                echo json_encode(["success" => false, "message" => "Physical card ID does not match any registered reader"]);
                exit;
            }
            echo json_encode(["success" => true, "data" => $card]);
        } else {
            $stmt = $pdo->query("SELECT * FROM library_cards ORDER BY id DESC");
            echo json_encode(["success" => true, "data" => $stmt->fetchAll()]);
        }
        break;

    case 'POST':
        $required = ['card_code', 'holder_code', 'full_name', 'reader_type'];
        foreach ($required as $field) {
            if (empty($input[$field])) {
                http_response_code(400);
                echo json_encode(["success" => false, "message" => "Missing required field: $field"]);
                exit;
            }
        }
        try {
            $stmt = $pdo->prepare("
                INSERT INTO library_cards (card_code, holder_code, full_name, reader_type, email, phone, status)
                VALUES (:card_code, :holder_code, :full_name, :reader_type, :email, :phone, :status)
            ");
            $stmt->execute([
                ':card_code'   => trim($input['card_code']),
                ':holder_code' => trim($input['holder_code']),
                ':full_name'   => trim($input['full_name']),
                ':reader_type' => trim($input['reader_type']),
                ':email'       => $input['email'] ?? null,
                ':phone'       => $input['phone'] ?? null,
                ':status'      => $input['status'] ?? 'active',
            ]);
            http_response_code(201);
            echo json_encode(["success" => true, "message" => "Card created", "id" => $pdo->lastInsertId()]);
        } catch (PDOException $e) {
            http_response_code(400);
            $msg = ($e->getCode() === '23000') ? "Duplicate card_code or database constraint error" : "Failed to create card: " . $e->getMessage();
            echo json_encode(["success" => false, "message" => $msg]);
        }
        break;

    case 'PUT':
        if (empty($input['id']) || empty($input['card_code']) || empty($input['holder_code']) || empty($input['full_name']) || empty($input['reader_type'])) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "id, card_code, holder_code, full_name, and reader_type are required"]);
            exit;
        }
        try {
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
                ':id'          => (int)$input['id'],
                ':card_code'   => trim($input['card_code']),
                ':holder_code' => trim($input['holder_code']),
                ':full_name'   => trim($input['full_name']),
                ':reader_type' => trim($input['reader_type']),
                ':email'       => $input['email'] ?? null,
                ':phone'       => $input['phone'] ?? null,
                ':status'      => $input['status'] ?? 'active',
            ]);
            echo json_encode(["success" => true, "message" => "Card updated", "affected_rows" => $stmt->rowCount()]);
        } catch (PDOException $e) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Failed to update card: " . $e->getMessage()]);
        }
        break;

    case 'DELETE':
        $id = $_GET['id'] ?? ($input['id'] ?? null);
        $cardCode = $_GET['card_code'] ?? ($input['card_code'] ?? null);

        if (!$cardCode && !$id) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Provide id or card_code to delete"]);
            exit;
        }

        try {
            if ($cardCode) {
                $stmt = $pdo->prepare("DELETE FROM library_cards WHERE card_code = :card_code");
                $stmt->execute([':card_code' => trim($cardCode)]);
            } else {
                $stmt = $pdo->prepare("DELETE FROM library_cards WHERE id = :id");
                $stmt->execute([':id' => (int)$id]);
            }
            echo json_encode(["success" => true, "message" => "Card record deleted", "affected_rows" => $stmt->rowCount()]);
        } catch (PDOException $e) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Failed to delete card: " . $e->getMessage()]);
        }
        break;

    default:
        http_response_code(405);
        echo json_encode(["success" => false, "message" => "Method not allowed"]);
}