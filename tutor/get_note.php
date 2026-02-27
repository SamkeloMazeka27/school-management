<?php
require_once '../config/database.php';
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'tutor') {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

$database = new Database();
$db = $database->getConnection();

$note_id = isset($_GET['id']) ? $_GET['id'] : 0;

$query = "SELECT n.*, u.full_name as student_name, s.student_id,
          DATE_FORMAT(n.created_at, '%M %d, %Y') as created_at
          FROM teacher_notes n
          LEFT JOIN students s ON n.student_id = s.id
          LEFT JOIN users u ON s.user_id = u.id
          WHERE n.id = :id AND n.teacher_id = :teacher_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':id', $note_id);
$stmt->bindParam(':teacher_id', $_SESSION['tutor_db_id']);
$stmt->execute();

if ($stmt->rowCount() > 0) {
    $note = $stmt->fetch(PDO::FETCH_ASSOC);
    echo json_encode($note);
} else {
    http_response_code(404);
    echo json_encode(['error' => 'Note not found']);
}
?>