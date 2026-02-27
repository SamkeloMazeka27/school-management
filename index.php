<?php
session_start();

// If user is already logged in, redirect to their dashboard
if (isset($_SESSION['user_id'])) {
    switch($_SESSION['role']) {
        case 'admin':
            header('Location: admin/dashboard.php');
            break;
        case 'student':
            header('Location: student/dashboard.php');
            break;
        case 'teacher':
            header('Location: teacher/dashboard.php');
            break;
        case 'tutor':
            header('Location: tutor/dashboard.php');
            break;
        case 'parent':
            header('Location: parent/dashboard.php');
            break;
        case 'accountant':
            header('Location: accountant/dashboard.php');
            break;
        case 'librarian':
            header('Location: librarian/dashboard.php');
            break;
        default:
            header('Location: auth/login.php');
    }
    exit();
} else {
    header('Location: auth/login.php');
    exit();
}
?>