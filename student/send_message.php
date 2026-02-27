<?php
session_start();
require_once '../config/database.php';
require_once '../includes/functions.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'student') {
    header('Location: ../auth/login.php');
    exit();
}

$database = new Database();
$db = $database->getConnection();

// Get student info
$user_id = $_SESSION['user_id'];
$query = "SELECT s.id FROM students s WHERE s.user_id = :user_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $teacher_id = $_POST['teacher_id'] ?? 0;
    $subject = $_POST['subject'] ?? '';
    $message = $_POST['message'] ?? '';
    
    try {
        // Insert message (this would go to teacher's inbox)
        // For now, we'll create a notification
        $query = "INSERT INTO notifications (user_id, type, title, message, link) 
                  VALUES (:user_id, 'message', :title, :message, :link)";
        $stmt = $db->prepare($query);
        
        // Notify teacher (get teacher's user_id)
        $teacher_query = "SELECT user_id FROM teachers WHERE id = :teacher_id";
        $t_stmt = $db->prepare($teacher_query);
        $t_stmt->bindParam(':teacher_id', $teacher_id);
        $t_stmt->execute();
        $teacher = $t_stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($teacher) {
            $title = "Message from Student: $subject";
            $link = "../teacher/messages.php";
            $stmt->bindParam(':user_id', $teacher['user_id']);
            $stmt->bindParam(':title', $title);
            $stmt->bindParam(':message', $message);
            $stmt->bindParam(':link', $link);
            $stmt->execute();
        }
        
        $_SESSION['success'] = "Message sent successfully!";
    } catch (Exception $e) {
        $_SESSION['error'] = "Failed to send message: " . $e->getMessage();
    }
}

header('Location: dashboard.php');
exit();
?>