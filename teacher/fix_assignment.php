<?php
require_once '../config/database.php';

$database = new Database();
$db = $database->getConnection();

echo "<h2>Fixing Teacher Assignment</h2>";

// Step 1: Check/Create BSCS class
$class_query = "SELECT id FROM classes WHERE course_code = 'BSCS' OR class_name LIKE '%Computer Science%'";
$class_stmt = $db->prepare($class_query);
$class_stmt->execute();
$class = $class_stmt->fetch();

if (!$class) {
    // Create BSCS class
    $insert = "INSERT INTO classes (class_name, course_code, description, credits, duration_years, section) 
               VALUES ('Bachelor of Science in Computer Science', 'BSCS', '4-year Computer Science program', 12, 4, 'A')";
    $db->exec($insert);
    $class_id = $db->lastInsertId();
    echo "<p>✅ Created BSCS class with ID: $class_id</p>";
} else {
    $class_id = $class['id'];
    echo "<p>✅ Found existing BSCS class with ID: $class_id</p>";
}

// Step 2: Assign teacher to class
$update = "UPDATE teachers SET class_id = :class_id WHERE id = 4";
$stmt = $db->prepare($update);
$stmt->bindParam(':class_id', $class_id);
$stmt->execute();

if ($stmt->rowCount() > 0) {
    echo "<p>✅ Teacher ID 4 assigned to class ID $class_id</p>";
} else {
    echo "<p>⚠️ Teacher ID 4 not found or already assigned</p>";
}

// Step 3: Update students to same class
$update_students = "UPDATE students SET class_id = :class_id WHERE class_id IS NULL OR class_id = 0";
$stmt = $db->prepare($update_students);
$stmt->bindParam(':class_id', $class_id);
$stmt->execute();

echo "<p>✅ Updated " . $stmt->rowCount() . " students to class ID $class_id</p>";

// Step 4: Show results
echo "<h3>Current Status:</h3>";

// Show teacher
$teacher = $db->query("SELECT t.*, u.full_name, c.class_name 
                       FROM teachers t 
                       JOIN users u ON t.user_id = u.id 
                       LEFT JOIN classes c ON t.class_id = c.id 
                       WHERE t.id = 4")->fetch();
echo "<p>Teacher: " . ($teacher['full_name'] ?? 'Unknown') . " - Class: " . ($teacher['class_name'] ?? 'Not assigned') . "</p>";

// Show students in class
$students = $db->prepare("SELECT COUNT(*) as count FROM students WHERE class_id = ?");
$students->execute([$class_id]);
$count = $students->fetch()['count'];
echo "<p>Students in class: $count</p>";

echo "<br><br>";
echo "<a href='dashboard.php'>Go to Teacher Dashboard</a>";
?>