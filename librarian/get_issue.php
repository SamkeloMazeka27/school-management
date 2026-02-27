<?php
require_once '../config/database.php';
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'librarian') {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

$database = new Database();
$db = $database->getConnection();

$issue_id = isset($_GET['id']) ? $_GET['id'] : 0;

$query = "SELECT bb.*, b.title, b.book_id, b.author,
          s.student_id, u.full_name as student_name,
          u2.full_name as issued_by_name, u3.full_name as returned_to_name,
          DATE_FORMAT(bb.borrow_date, '%M %d, %Y') as borrow_date,
          DATE_FORMAT(bb.due_date, '%M %d, %Y') as due_date,
          DATE_FORMAT(bb.return_date, '%M %d, %Y') as return_date
          FROM book_borrowings bb
          JOIN books b ON bb.book_id = b.id
          JOIN students s ON bb.student_id = s.id
          JOIN users u ON s.user_id = u.id
          LEFT JOIN users u2 ON bb.issued_by = u2.id
          LEFT JOIN users u3 ON bb.returned_to = u3.id
          WHERE bb.id = :id";

$stmt = $db->prepare($query);
$stmt->bindParam(':id', $issue_id);
$stmt->execute();

if ($stmt->rowCount() > 0) {
    $issue = $stmt->fetch(PDO::FETCH_ASSOC);
    echo json_encode($issue);
} else {
    http_response_code(404);
    echo json_encode(['error' => 'Issue not found']);
}
?>