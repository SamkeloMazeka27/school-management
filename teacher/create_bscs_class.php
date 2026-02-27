<?php
require_once '../config/database.php';

$database = new Database();
$db = $database->getConnection();

// Check if BSCS class exists
$check = $db->query("SELECT id FROM classes WHERE class_name LIKE '%Computer Science%' OR course_code = 'BSCS'");
$existing = $check->fetch();

if (!$existing) {
    // Create BSCS class
    $query = "INSERT INTO classes (class_name, course_code, description, credits, duration_years, section) 
              VALUES ('Bachelor of Science in Computer Science', 'BSCS', '4-year Computer Science program', 12, 4, 'A')";
    $db->exec($query);
    $class_id = $db->lastInsertId();
    
    echo "<h2>BSCS Class Created!</h2>";
    echo "<p>Class ID: $class_id</p>";
    
    // Assign teacher to this class
    $update = "UPDATE teachers SET class_id = :class_id WHERE id = 4";
    $stmt = $db->prepare($update);
    $stmt->bindParam(':class_id', $class_id);
    $stmt->execute();
    
    echo "<p>Teacher ID 4 has been assigned to this class.</p>";
    
} else {
    echo "<h2>BSCS Class Already Exists</h2>";
    echo "<p>Class ID: " . $existing['id'] . "</p>";
    
    // Assign teacher to existing class
    $update = "UPDATE teachers SET class_id = :class_id WHERE id = 4";
    $stmt = $db->prepare($update);
    $stmt->bindParam(':class_id', $existing['id']);
    $stmt->execute();
    
    echo "<p>Teacher ID 4 has been assigned to existing class.</p>";
}

echo "<br><br>";
echo "<a href='dashboard.php'>Go to Teacher Dashboard</a>";
?>