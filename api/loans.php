<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';

$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents("php://input"), true) ?? [];
$MAX_LOAN_DAYS = 14;

switch ($method) {
    case 'GET':
        $sql = "
            SELECT lr.*, b.book_code, b.title, b.author, lc.full_name, lc.reader_type, lc.status AS card_status,
                   CASE
                       WHEN lr.status = 'borrowed' AND NOW() > lr.due_date THEN 'overdue'
                       ELSE lr.status
                   END AS computed_status
            FROM loan_records lr
            JOIN books b ON lr.book_id = b.id
            LEFT JOIN library_cards lc ON lr.card_code = lc.card_code
        ";
        $params = [];
        if (!empty($_GET['card_code'])) {
            $sql .= " WHERE lr.card_code = :card_code";
            $params[':card_code'] = trim($_GET['card_code']);
        }
        $sql .= " ORDER BY lr.id DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        echo json_encode(["success" => true, "data" => $stmt->fetchAll()]);
        break;

    case 'POST':
        $action = $input['action'] ?? 'add_to_cart';

        if ($action === 'add_to_cart') {
            if (empty($input['card_code']) || empty($input['book_id'])) {
                http_response_code(400);
                echo json_encode(["success" => false, "message" => "card_code and book_id are required"]);
                exit;
            }
            $cardCode = trim($input['card_code']);
            $bookId = (int)$input['book_id'];
            $qty = max(1, (int)($input['quantity'] ?? 1));

            $cardStmt = $pdo->prepare("SELECT * FROM library_cards WHERE card_code = :card_code AND status = 'active'");
            $cardStmt->execute([':card_code' => $cardCode]);
            if (!$cardStmt->fetch()) {
                http_response_code(400);
                echo json_encode(["success" => false, "message" => "Invalid or inactive physical card ID"]);
                exit;
            }

            $checkStmt = $pdo->prepare("SELECT id, quantity FROM loan_records WHERE card_code = :card_code AND book_id = :book_id AND status = 'cart'");
            $checkStmt->execute([':card_code' => $cardCode, ':book_id' => $bookId]);
            $existing = $checkStmt->fetch();

            $dueDate = date('Y-m-d H:i:s', strtotime("+$MAX_LOAN_DAYS days"));

            if ($existing) {
                $newQty = $existing['quantity'] + $qty;
                $upd = $pdo->prepare("UPDATE loan_records SET quantity = :qty WHERE id = :id");
                $upd->execute([':qty' => $newQty, ':id' => $existing['id']]);
                echo json_encode(["success" => true, "message" => "Updated quantity in borrow list", "id" => $existing['id']]);
            } else {
                $ins = $pdo->prepare("
                    INSERT INTO loan_records (card_code, book_id, quantity, due_date, status)
                    VALUES (:card_code, :book_id, :quantity, :due_date, 'cart')
                ");
                $ins->execute([
                    ':card_code' => $cardCode,
                    ':book_id'   => $bookId,
                    ':quantity'  => $qty,
                    ':due_date'  => $dueDate,
                ]);
                http_response_code(201);
                echo json_encode(["success" => true, "message" => "Added to borrow list", "id" => $pdo->lastInsertId()]);
            }
        } elseif ($action === 'checkout') {
            if (empty($input['card_code'])) {
                http_response_code(400);
                echo json_encode(["success" => false, "message" => "card_code is required"]);
                exit;
            }
            $cardCode = trim($input['card_code']);
            $days = isset($input['loan_days']) ? min($MAX_LOAN_DAYS, max(1, (int)$input['loan_days'])) : $MAX_LOAN_DAYS;
            $dueDate = date('Y-m-d H:i:s', strtotime("+$days days"));

            $stmt = $pdo->prepare("
                UPDATE loan_records
                SET status = 'borrowed', borrowed_at = NOW(), due_date = :due_date
                WHERE card_code = :card_code AND status = 'cart'
            ");
            $stmt->execute([':due_date' => $dueDate, ':card_code' => $cardCode]);
            echo json_encode([
                "success" => true,
                "message" => "Borrowed successfully (max $MAX_LOAN_DAYS days)",
                "due_date" => $dueDate,
                "affected_rows" => $stmt->rowCount()
            ]);
        } elseif ($action === 'return' || $action === 'mark_overdue') {
            if (empty($input['id'])) {
                http_response_code(400);
                echo json_encode(["success" => false, "message" => "Loan record id is required"]);
                exit;
            }
            if ($action === 'return') {
                $stmt = $pdo->prepare("UPDATE loan_records SET status = 'returned', returned_at = NOW() WHERE id = :id");
                $stmt->execute([':id' => (int)$input['id']]);
            } else {
                $stmt = $pdo->prepare("UPDATE loan_records SET status = 'overdue' WHERE id = :id");
                $stmt->execute([':id' => (int)$input['id']]);
            }
            echo json_encode(["success" => true, "message" => "Loan status updated"]);
        }
        break;

    case 'PUT':
        if (empty($input['id']) || !isset($input['quantity'])) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "id and quantity are required"]);
            exit;
        }
        $qty = max(1, (int)$input['quantity']);
        $stmt = $pdo->prepare("UPDATE loan_records SET quantity = :qty WHERE id = :id");
        $stmt->execute([':qty' => $qty, ':id' => (int)$input['id']]);
        echo json_encode(["success" => true, "message" => "Borrow quantity updated"]);
        break;

    case 'DELETE':
        $id = $_GET['id'] ?? ($input['id'] ?? null);
        if (!$id) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "id is required"]);
            exit;
        }
        $stmt = $pdo->prepare("DELETE FROM loan_records WHERE id = :id");
        $stmt->execute([':id' => (int)$id]);
        echo json_encode(["success" => true, "message" => "Removed item"]);
        break;

    default:
        http_response_code(405);
        echo json_encode(["success" => false, "message" => "Method not allowed"]);
}