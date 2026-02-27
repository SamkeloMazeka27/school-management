<?php
require_once '../config/database.php';

// Get parameters
$class_id = isset($_GET['class_id']) ? $_GET['class_id'] : 0;
$teacher_id = isset($_GET['teacher_id']) ? $_GET['teacher_id'] : 0;

if ($class_id && $teacher_id) {
    $database = new Database();
    $db = $database->getConnection();
    
    try {
        // Update teacher with class_id
        $query = "UPDATE teachers SET class_id = :class_id WHERE id = :teacher_id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':class_id', $class_id);
        $stmt->bindParam(':teacher_id', $teacher_id);
        $stmt->execute();
        
        echo "<h2>Success!</h2>";
        echo "<p>Teacher ID $teacher_id has been assigned to Class ID $class_id.</p>";
        echo "<p><a href='dashboard.php'>Go to Teacher Dashboard</a></p>";
        
    } catch (Exception $e) {
        echo "<h2>Error</h2>";
        echo "<p>" . $e->getMessage() . "</p>";
    }
} else {
    echo "<h2>Invalid parameters</h2>";
    echo "<p><a href='check_classes.php'>Go back</a></p>";
}
?>