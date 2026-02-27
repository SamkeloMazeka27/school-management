<?php
/**
 * Helper Functions for School Management System
 */

// Get student name by ID
function getStudentName($db, $student_id) {
    $query = "SELECT u.full_name FROM students s JOIN users u ON s.user_id = u.id WHERE s.id = ?";
    $stmt = $db->prepare($query);
    $stmt->execute([$student_id]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    return $result ? $result['full_name'] : 'Unknown';
}

// Get teacher name by ID
function getTeacherName($db, $teacher_id) {
    $query = "SELECT u.full_name FROM teachers t JOIN users u ON t.user_id = u.id WHERE t.id = ?";
    $stmt = $db->prepare($query);
    $stmt->execute([$teacher_id]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    return $result ? $result['full_name'] : 'Unknown';
}

// Get class name by ID
function getClassName($db, $class_id) {
    $query = "SELECT class_name FROM classes WHERE id = ?";
    $stmt = $db->prepare($query);
    $stmt->execute([$class_id]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    return $result ? $result['class_name'] : 'Unknown';
}

// Get subject name by ID
function getSubjectName($db, $subject_id) {
    $query = "SELECT subject_name FROM subjects WHERE id = ?";
    $stmt = $db->prepare($query);
    $stmt->execute([$subject_id]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    return $result ? $result['subject_name'] : 'Unknown';
}

// Calculate grade based on percentage
function calculateGrade($percentage) {
    if ($percentage >= 90) return 'A+';
    if ($percentage >= 80) return 'A';
    if ($percentage >= 70) return 'B+';
    if ($percentage >= 60) return 'B';
    if ($percentage >= 50) return 'C';
    if ($percentage >= 40) return 'D';
    return 'F';
}

// Format date
function formatDate($date, $format = 'M d, Y') {
    return date($format, strtotime($date));
}

// Format time
function formatTime($time, $format = 'h:i A') {
    return date($format, strtotime($time));
}

// Format currency
function formatCurrency($amount) {
    return '$' . number_format($amount, 2);
}

// Get status badge class
function getStatusBadge($status) {
    switch($status) {
        case 'Present': return 'success';
        case 'Absent': return 'danger';
        case 'Late': return 'warning';
        case 'Paid': return 'success';
        case 'Pending': return 'warning';
        case 'Overdue': return 'danger';
        case 'Active': return 'success';
        case 'Inactive': return 'secondary';
        default: return 'secondary';
    }
}

// Get role badge class
function getRoleBadge($role) {
    switch($role) {
        case 'admin': return 'danger';
        case 'teacher': return 'success';
        case 'student': return 'info';
        case 'parent': return 'warning';
        case 'tutor': return 'primary';
        case 'accountant': return 'secondary';
        case 'librarian': return 'dark';
        default: return 'secondary';
    }
}

// Generate random password
function generateRandomPassword($length = 8) {
    $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*()';
    return substr(str_shuffle($chars), 0, $length);
}

// Generate unique ID
function generateUniqueId($prefix, $db, $table, $field) {
    do {
        $id = $prefix . date('Y') . str_pad(mt_rand(1, 99999), 5, '0', STR_PAD_LEFT);
        $check = $db->prepare("SELECT id FROM $table WHERE $field = ?");
        $check->execute([$id]);
    } while ($check->rowCount() > 0);
    return $id;
}

// Get current academic year
function getAcademicYear() {
    $year = date('Y');
    $month = date('m');
    if ($month > 6) {
        return $year . '-' . ($year + 1);
    } else {
        return ($year - 1) . '-' . $year;
    }
}

// Get current semester
function getCurrentSemester() {
    $month = date('m');
    return ($month <= 6) ? 2 : 1; // Semester 1: July-Dec, Semester 2: Jan-June
}

// Send notification (placeholder for email/SMS)
function sendNotification($to, $subject, $message) {
    // In a real system, this would send email/SMS
    // For now, just log it
    error_log("Notification to: $to - Subject: $subject - Message: $message");
    return true;
}

// Check if user has permission
function hasPermission($user_role, $allowed_roles) {
    return in_array($user_role, $allowed_roles);
}

// Get user profile picture (placeholder)
function getProfilePicture($user_id) {
    return '../assets/images/default-avatar.png';
}

// Log user activity
function logActivity($db, $user_id, $action, $details = '') {
    $query = "INSERT INTO activity_logs (user_id, action, details, ip_address, created_at) 
              VALUES (?, ?, ?, ?, NOW())";
    $stmt = $db->prepare($query);
    $stmt->execute([$user_id, $action, $details, $_SERVER['REMOTE_ADDR']]);
}

// Get student's enrolled subjects
function getStudentSubjects($db, $student_id) {
    $query = "SELECT s.*, sub.subject_name, sub.subject_code, sub.credits,
              t.id as teacher_id, u.full_name as teacher_name
              FROM student_subjects ss
              JOIN subjects sub ON ss.subject_id = sub.id
              LEFT JOIN teachers t ON sub.teacher_id = t.id
              LEFT JOIN users u ON t.user_id = u.id
              WHERE ss.student_id = ?";
    $stmt = $db->prepare($query);
    $stmt->execute([$student_id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Get student's attendance summary
function getStudentAttendanceSummary($db, $student_id) {
    $query = "SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) as present,
                SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) as absent,
                SUM(CASE WHEN status = 'Late' THEN 1 ELSE 0 END) as late
              FROM attendance
              WHERE student_id = ?";
    $stmt = $db->prepare($query);
    $stmt->execute([$student_id]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

// Get student's fee summary
function getStudentFeeSummary($db, $student_id) {
    $query = "SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN status = 'Paid' THEN 1 ELSE 0 END) as paid,
                SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN status = 'Overdue' THEN 1 ELSE 0 END) as overdue,
                SUM(CASE WHEN status = 'Paid' THEN amount_paid ELSE 0 END) as paid_amount,
                SUM(CASE WHEN status != 'Paid' THEN amount_paid ELSE 0 END) as pending_amount
              FROM payments
              WHERE student_id = ?";
    $stmt = $db->prepare($query);
    $stmt->execute([$student_id]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

// Get student's exam results summary
function getStudentResultsSummary($db, $student_id) {
    $query = "SELECT 
                COUNT(*) as total_exams,
                AVG(marks_obtained / total_marks * 100) as average_percentage,
                SUM(CASE WHEN marks_obtained >= passing_marks THEN 1 ELSE 0 END) as passed
              FROM exam_results er
              JOIN exams e ON er.exam_id = e.id
              WHERE er.student_id = ?";
    $stmt = $db->prepare($query);
    $stmt->execute([$student_id]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

// Get teacher's assigned classes
function getTeacherClasses($db, $teacher_id) {
    $query = "SELECT c.*, 
              (SELECT COUNT(*) FROM student_subjects ss JOIN subjects s ON ss.subject_id = s.id WHERE s.class_id = c.id) as student_count
              FROM classes c
              WHERE c.id IN (SELECT DISTINCT class_id FROM subjects WHERE teacher_id = ?)";
    $stmt = $db->prepare($query);
    $stmt->execute([$teacher_id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Get teacher's subjects
function getTeacherSubjects($db, $teacher_id) {
    $query = "SELECT s.*, c.class_name
              FROM subjects s
              LEFT JOIN classes c ON s.class_id = c.id
              WHERE s.teacher_id = ?";
    $stmt = $db->prepare($query);
    $stmt->execute([$teacher_id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}