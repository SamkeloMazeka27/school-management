<?php
session_start();
require_once '../config/database.php';
require_once '../includes/functions.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'parent') {
    header('Location: ../auth/login.php');
    exit();
}

$database = new Database();
$db = $database->getConnection();

// Get parent info
$user_id = $_SESSION['user_id'];
$query = "SELECT p.id FROM parents p WHERE p.user_id = :user_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$parent = $stmt->fetch(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $teacher_id = $_POST['teacher_id'] ?? 0;
    $student_id = $_POST['student_id'] ?? 0;
    $subject = $_POST['subject'] ?? '';
    $message = $_POST['message'] ?? '';
    
    // Validate
    if (!$teacher_id || !$student_id || !$subject || !$message) {
        $_SESSION['error'] = "All fields are required!";
        header("Location: contact_teacher.php?student_id=$student_id");
        exit();
    }
    
    try {
        // Insert message
        $query = "INSERT INTO parent_messages (parent_id, teacher_id, student_id, subject, message, created_at) 
                  VALUES (:parent_id, :teacher_id, :student_id, :subject, :message, NOW())";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':parent_id', $parent['id']);
        $stmt->bindParam(':teacher_id', $teacher_id);
        $stmt->bindParam(':student_id', $student_id);
        $stmt->bindParam(':subject', $subject);
        $stmt->bindParam(':message', $message);
        $stmt->execute();
        
        // Create notification for teacher
        $teacher_query = "SELECT user_id FROM teachers WHERE id = :teacher_id";
        $t_stmt = $db->prepare($teacher_query);
        $t_stmt->bindParam(':teacher_id', $teacher_id);
        $t_stmt->execute();
        $teacher = $t_stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($teacher) {
            $notif_query = "INSERT INTO notifications (user_id, type, title, message, link) 
                            VALUES (:user_id, 'message', :title, :message, :link)";
            $n_stmt = $db->prepare($notif_query);
            $title = "New message from parent about student";
            $link = "../teacher/messages.php";
            $n_stmt->bindParam(':user_id', $teacher['user_id']);
            $n_stmt->bindParam(':title', $title);
            $n_stmt->bindParam(':message', $message);
            $n_stmt->bindParam(':link', $link);
            $n_stmt->execute();
        }
        
        $_SESSION['success'] = "Message sent successfully!";
        
    } catch (Exception $e) {
        $_SESSION['error'] = "Failed to send message: " . $e->getMessage();
    }
}

header("Location: contact_teacher.php?student_id=$student_id");
exit();
?>