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

$session_id = isset($_GET['id']) ? $_GET['id'] : 0;

$query = "SELECT ts.*, u.full_name as student_name, s.student_id,
          DATE_FORMAT(ts.session_date, '%M %d, %Y') as session_date,
          DATE_FORMAT(ts.session_time, '%h:%i %p') as session_time
          FROM tutor_sessions ts
          JOIN students s ON ts.student_id = s.id
          JOIN users u ON s.user_id = u.id
          WHERE ts.id = :id AND ts.tutor_id = :tutor_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':id', $session_id);
$stmt->bindParam(':tutor_id', $_SESSION['tutor_db_id']);
$stmt->execute();

if ($stmt->rowCount() > 0) {
    $session = $stmt->fetch(PDO::FETCH_ASSOC);
    echo json_encode($session);
} else {
    http_response_code(404);
    echo json_encode(['error' => 'Session not found']);
}
?>