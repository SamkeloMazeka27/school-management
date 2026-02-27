<?php
require_once '../config/database.php';
require_once '../includes/functions.php';

// Check if user is logged in
session_start();
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$database = new Database();
$db = $database->getConnection();

$material_id = isset($_GET['id']) ? $_GET['id'] : 0;

try {
    $query = "SELECT sm.*, sub.subject_name, u.full_name as uploaded_by_name
              FROM study_materials sm
              JOIN subjects sub ON sm.subject_id = sub.id
              LEFT JOIN users u ON sm.uploaded_by = u.id
              WHERE sm.id = :id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':id', $material_id);
    $stmt->execute();
    
    if ($stmt->rowCount() > 0) {
        $material = $stmt->fetch(PDO::FETCH_ASSOC);
        echo json_encode(['success' => true, 'data' => $material]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Material not found']);
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>