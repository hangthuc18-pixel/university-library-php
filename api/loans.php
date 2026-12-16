<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';

function normalizeDueDate(?string $rawDate, int $fallbackDays = 7): ?string {
    if ($rawDate === null || trim($rawDate) === '') {
        return date('Y-m-d 23:59:59', strtotime("+$fallbackDays days"));
    }
    $clean = trim($rawDate);
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $clean)) {
        return $clean . ' 23:59:59';
    }
    $ts = strtotime($clean);
    if ($ts === false) {
        return null;
    }
    return date('Y-m-d H:i:s', $ts);
}

$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents("php://input"), true) ?? [];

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
                echo json_encode(["success" => false, "message" => "Vui lòng nhập mã thẻ và chọn sách."]);
                exit;
            }

            $cardCode = trim($input['card_code']);
            $bookId = (int)$input['book_id'];
            $dueDate = normalizeDueDate($input['due_date'] ?? null, 7);

            if ($dueDate === null || strtotime(substr($dueDate, 0, 10)) < strtotime(date('Y-m-d'))) {
                http_response_code(400);
                echo json_encode(["success" => false, "message" => "Ngày trả sách không hợp lệ (phải từ hôm nay trở đi)."]);
                exit;
            }

            // 1. Kiểm tra thẻ hợp lệ và đang hoạt động
            $cardStmt = $pdo->prepare("SELECT * FROM library_cards WHERE card_code = :card_code AND status = 'active'");
            $cardStmt->execute([':card_code' => $cardCode]);
            if (!$cardStmt->fetch()) {
                http_response_code(400);
                echo json_encode(["success" => false, "message" => "Mã thẻ vật lý không hợp lệ hoặc chưa đăng ký độc giả."]);
                exit;
            }

            // 2. Kiểm tra tồn kho sách
            $bookStmt = $pdo->prepare("SELECT id, title, stock_quantity FROM books WHERE id = :book_id");
            $bookStmt->execute([':book_id' => $bookId]);
            $book = $bookStmt->fetch();
            if (!$book || (int)$book['stock_quantity'] < 1) {
                http_response_code(400);
                echo json_encode(["success" => false, "message" => "Sách này hiện đã hết trong kho."]);
                exit;
            }

            // 3. Chặn mượn trùng cuốn đang chờ mượn hoặc đang mượn chưa trả
            $checkStmt = $pdo->prepare("
                SELECT id, status FROM loan_records
                WHERE card_code = :card_code
                  AND book_id = :book_id
                  AND status IN ('cart', 'borrowed', 'overdue')
                LIMIT 1
            ");
            $checkStmt->execute([':card_code' => $cardCode, ':book_id' => $bookId]);
            $existing = $checkStmt->fetch();

            if ($existing) {
                http_response_code(400);
                $msg = ($existing['status'] === 'cart')
                    ? "Cuốn sách này đã có trong danh sách chờ mượn (mỗi sách chỉ được mượn 1 cuốn)."
                    : "Bạn đang mượn cuốn sách này và chưa trả, không thể mượn trùng!";
                echo json_encode(["success" => false, "message" => $msg]);
                exit;
            }

            // 4. Thêm vào danh sách chờ mượn với số lượng cố định = 1
            $ins = $pdo->prepare("
                INSERT INTO loan_records (card_code, book_id, quantity, due_date, status)
                VALUES (:card_code, :book_id, 1, :due_date, 'cart')
            ");
            $ins->execute([
                ':card_code' => $cardCode,
                ':book_id'   => $bookId,
                ':due_date'  => $dueDate,
            ]);

            http_response_code(201);
            echo json_encode([
                "success" => true,
                "message" => "Đã thêm sách vào danh sách mượn (Số lượng: 1).",
                "id" => $pdo->lastInsertId()
            ]);

        } elseif ($action === 'checkout') {
            if (empty($input['card_code'])) {
                http_response_code(400);
                echo json_encode(["success" => false, "message" => "Vui lòng nhập mã thẻ vật lý."]);
                exit;
            }
            if (empty($input['due_date'])) {
                http_response_code(400);
                echo json_encode(["success" => false, "message" => "Vui lòng chọn ngày trả sách trên lịch."]);
                exit;
            }

            $cardCode = trim($input['card_code']);
            $dueDate = normalizeDueDate($input['due_date'], 7);

            if ($dueDate === null || strtotime(substr($dueDate, 0, 10)) < strtotime(date('Y-m-d'))) {
                http_response_code(400);
                echo json_encode(["success" => false, "message" => "Ngày trả sách phải từ hôm nay trở đi."]);
                exit;
            }

            try {
                $pdo->beginTransaction();

                $cartStmt = $pdo->prepare("
                    SELECT lr.id, lr.book_id, b.title, b.stock_quantity
                    FROM loan_records lr
                    JOIN books b ON lr.book_id = b.id
                    WHERE lr.card_code = :card_code AND lr.status = 'cart'
                ");
                $cartStmt->execute([':card_code' => $cardCode]);
                $cartItems = $cartStmt->fetchAll();

                if (empty($cartItems)) {
                    $pdo->rollBack();
                    http_response_code(400);
                    echo json_encode(["success" => false, "message" => "Danh sách chờ mượn đang trống."]);
                    exit;
                }

                $decStock = $pdo->prepare("UPDATE books SET stock_quantity = stock_quantity - 1 WHERE id = :book_id AND stock_quantity > 0");
                foreach ($cartItems as $item) {
                    $decStock->execute([':book_id' => (int)$item['book_id']]);
                    if ($decStock->rowCount() === 0) {
                        $pdo->rollBack();
                        http_response_code(400);
                        echo json_encode(["success" => false, "message" => "Sách '{$item['title']}' vừa hết tồn kho."]);
                        exit;
                    }
                }

                $upd = $pdo->prepare("
                    UPDATE loan_records
                    SET status = 'borrowed', quantity = 1, borrowed_at = NOW(), due_date = :due_date
                    WHERE card_code = :card_code AND status = 'cart'
                ");
                $upd->execute([':due_date' => $dueDate, ':card_code' => $cardCode]);

                $pdo->commit();
                $displayDate = substr($dueDate, 0, 10);
                echo json_encode([
                    "success" => true,
                    "message" => "Xác nhận mượn thành công! Hạn trả: $displayDate",
                    "due_date" => $dueDate,
                    "affected_rows" => $upd->rowCount()
                ]);
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                http_response_code(500);
                echo json_encode(["success" => false, "message" => "Lỗi xử lý mượn sách: " . $e->getMessage()]);
            }

        } elseif ($action === 'return' || $action === 'mark_overdue') {
            if (empty($input['id'])) {
                http_response_code(400);
                echo json_encode(["success" => false, "message" => "Thiếu ID phiếu mượn."]);
                exit;
            }

            $loanId = (int)$input['id'];
            if ($action === 'return') {
                try {
                    $pdo->beginTransaction();
                    $loanStmt = $pdo->prepare("SELECT book_id, quantity, status FROM loan_records WHERE id = :id");
                    $loanStmt->execute([':id' => $loanId]);
                    $loan = $loanStmt->fetch();

                    if ($loan && $loan['status'] !== 'returned') {
                        $upd = $pdo->prepare("UPDATE loan_records SET status = 'returned', returned_at = NOW() WHERE id = :id");
                        $upd->execute([':id' => $loanId]);

                        if ($loan['status'] === 'borrowed' || $loan['status'] === 'overdue') {
                            $incStock = $pdo->prepare("UPDATE books SET stock_quantity = stock_quantity + :qty WHERE id = :book_id");
                            $incStock->execute([':qty' => (int)$loan['quantity'], ':book_id' => (int)$loan['book_id']]);
                        }
                    }
                    $pdo->commit();
                    echo json_encode(["success" => true, "message" => "Đã đánh dấu trả sách và hoàn tồn kho."]);
                } catch (PDOException $e) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    http_response_code(500);
                    echo json_encode(["success" => false, "message" => "Lỗi trả sách: " . $e->getMessage()]);
                }
            } else {
                $stmt = $pdo->prepare("UPDATE loan_records SET status = 'overdue' WHERE id = :id");
                $stmt->execute([':id' => $loanId]);
                echo json_encode(["success" => true, "message" => "Đã đánh dấu quá hạn."]);
            }
        }
        break;

    case 'PUT':
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "Số lượng mượn mỗi cuốn cố định bằng 1, không thể thay đổi."]);
        break;

    case 'DELETE':
        $id = $_GET['id'] ?? ($input['id'] ?? null);
        if (!$id) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Thiếu ID cần xóa."]);
            exit;
        }

        $findStmt = $pdo->prepare("
            SELECT status,
                   CASE
                       WHEN status = 'borrowed' AND NOW() > due_date THEN 'overdue'
                       ELSE status
                   END AS computed_status
            FROM loan_records
            WHERE id = :id
            LIMIT 1
        ");
        $findStmt->execute([':id' => (int)$id]);
        $loan = $findStmt->fetch();

        if (!$loan) {
            http_response_code(404);
            echo json_encode(["success" => false, "message" => "Không tìm thấy phiếu mượn cần xóa."]);
            exit;
        }

        if ($loan['computed_status'] === 'borrowed') {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Sách đang được mượn, vui lòng đánh dấu đã trả hoặc quá hạn trước khi xóa."]);
            exit;
        }

        $stmt = $pdo->prepare("DELETE FROM loan_records WHERE id = :id");
        $stmt->execute([':id' => (int)$id]);
        echo json_encode(["success" => true, "message" => "Đã xóa phiếu mượn khỏi cơ sở dữ liệu."]);
        break;

    default:
        http_response_code(405);
        echo json_encode(["success" => false, "message" => "Method not allowed"]);
}
