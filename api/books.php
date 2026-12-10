<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';

$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents("php://input"), true) ?? [];

switch ($method) {
    case 'GET':
        if (!empty($_GET['id'])) {
            $stmt = $pdo->prepare("SELECT * FROM books WHERE id = :id");
            $stmt->execute([':id' => (int)$_GET['id']]);
            echo json_encode(["success" => true, "data" => $stmt->fetch()]);
        } else {
            $stmt = $pdo->query("SELECT * FROM books ORDER BY id DESC");
            echo json_encode(["success" => true, "data" => $stmt->fetchAll()]);
        }
        break;

    case 'POST':
        if (empty($input['book_code']) || empty($input['title']) || empty($input['author'])) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "book_code, title, and author are required"]);
            exit;
        }
        try {
            $stmt = $pdo->prepare("
                INSERT INTO books (book_code, title, author, publisher, publish_year, category, isbn, description, stock_quantity)
                VALUES (:book_code, :title, :author, :publisher, :publish_year, :category, :isbn, :description, :stock_quantity)
            ");
            $stmt->execute([
                ':book_code'      => trim($input['book_code']),
                ':title'          => trim($input['title']),
                ':author'         => trim($input['author']),
                ':publisher'      => $input['publisher'] ?? null,
                ':publish_year'   => !empty($input['publish_year']) ? (int)$input['publish_year'] : null,
                ':category'       => $input['category'] ?? null,
                ':isbn'           => $input['isbn'] ?? null,
                ':description'    => $input['description'] ?? null,
                ':stock_quantity' => isset($input['stock_quantity']) ? max(0, (int)$input['stock_quantity']) : 0,
            ]);
            http_response_code(201);
            echo json_encode(["success" => true, "message" => "Book created", "id" => $pdo->lastInsertId()]);
        } catch (PDOException $e) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Failed to create book: " . $e->getMessage()]);
        }
        break;

    case 'PUT':
        if (empty($input['id']) || empty($input['book_code']) || empty($input['title']) || empty($input['author'])) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "id, book_code, title, and author are required"]);
            exit;
        }
        try {
            $stmt = $pdo->prepare("
                UPDATE books
                SET book_code = :book_code,
                    title = :title,
                    author = :author,
                    publisher = :publisher,
                    publish_year = :publish_year,
                    category = :category,
                    isbn = :isbn,
                    description = :description,
                    stock_quantity = :stock_quantity
                WHERE id = :id
            ");
            $stmt->execute([
                ':id'             => (int)$input['id'],
                ':book_code'      => trim($input['book_code']),
                ':title'          => trim($input['title']),
                ':author'         => trim($input['author']),
                ':publisher'      => $input['publisher'] ?? null,
                ':publish_year'   => !empty($input['publish_year']) ? (int)$input['publish_year'] : null,
                ':category'       => $input['category'] ?? null,
                ':isbn'           => $input['isbn'] ?? null,
                ':description'    => $input['description'] ?? null,
                ':stock_quantity' => isset($input['stock_quantity']) ? max(0, (int)$input['stock_quantity']) : 0,
            ]);
            echo json_encode(["success" => true, "message" => "Book updated", "affected_rows" => $stmt->rowCount()]);
        } catch (PDOException $e) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Failed to update book: " . $e->getMessage()]);
        }
        break;

    case 'DELETE':
        $id = $_GET['id'] ?? ($input['id'] ?? null);
        if (!$id) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Book id is required"]);
            exit;
        }
        try {
            $stmt = $pdo->prepare("DELETE FROM books WHERE id = :id");
            $stmt->execute([':id' => (int)$id]);
            echo json_encode(["success" => true, "message" => "Book deleted", "affected_rows" => $stmt->rowCount()]);
        } catch (PDOException $e) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Cannot delete book (may be referenced in loan records): " . $e->getMessage()]);
        }
        break;

    default:
        http_response_code(405);
        echo json_encode(["success" => false, "message" => "Method not allowed"]);
}