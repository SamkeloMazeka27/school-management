<?php
require_once '../config/database.php';
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'accountant') {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

$database = new Database();
$db = $database->getConnection();

$payment_id = isset($_GET['id']) ? $_GET['id'] : 0;

$query = "SELECT p.*, s.student_id, u.full_name as student_name, 
          f.fee_type, a2.full_name as received_by_name,
          DATE_FORMAT(p.payment_date, '%M %d, %Y') as payment_date
          FROM payments p
          JOIN students s ON p.student_id = s.id
          JOIN users u ON s.user_id = u.id
          JOIN fees f ON p.fee_id = f.id
          LEFT JOIN accountants a ON p.received_by = a.user_id
          LEFT JOIN users a2 ON a.user_id = a2.id
          WHERE p.id = :id";
$stmt = $db->prepare($query);
$stmt->bindParam(':id', $payment_id);
$stmt->execute();

if ($stmt->rowCount() > 0) {
    $payment = $stmt->fetch(PDO::FETCH_ASSOC);
    echo json_encode($payment);
} else {
    http_response_code(404);
    echo json_encode(['error' => 'Payment not found']);
}
?>