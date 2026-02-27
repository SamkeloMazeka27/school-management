<?php
require_once '../config/database.php';
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'tutor') {
    header('Location: ../auth/login.php');
    exit();
}

$database = new Database();
$db = $database->getConnection();

$session_id = isset($_GET['id']) ? $_GET['id'] : 0;
$new_status = isset($_GET['status']) ? $_GET['status'] : '';

$allowed_status = ['Completed', 'Cancelled'];

if (in_array($new_status, $allowed_status)) {
    try {
        $query = "UPDATE tutor_sessions SET status = :status WHERE id = :id AND tutor_id = :tutor_id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':status', $new_status);
        $stmt->bindParam(':id', $session_id);
        $stmt->bindParam(':tutor_id', $_SESSION['tutor_db_id']);
        $stmt->execute();
        
        $_SESSION['success'] = "Session updated successfully!";
    } catch (Exception $e) {
        $_SESSION['error'] = "Error updating session: " . $e->getMessage();
    }
}

header('Location: sessions.php');
exit();
?>