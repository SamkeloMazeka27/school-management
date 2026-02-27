<?php
require_once '../config/database.php';

$database = new Database();
$db = $database->getConnection();

echo "<h2>Course Linking Debug</h2>";

// Get teacher (ID 4)
$query = "SELECT t.*, u.full_name, c.class_name, c.course_code 
          FROM teachers t 
          JOIN users u ON t.user_id = u.id 
          LEFT JOIN classes c ON t.course_id = c.id 
          WHERE t.id = 4";
$stmt = $db->prepare($query);
$stmt->execute();
$teacher = $stmt->fetch(PDO::FETCH_ASSOC);

echo "<h3>Teacher Information:</h3>";
echo "<pre>";
print_r($teacher);
echo "</pre>";

// Get all courses/classes
echo "<h3>All Courses/Classes:</h3>";
$courses = $db->query("SELECT * FROM classes")->fetchAll(PDO::FETCH_ASSOC);
echo "<table border='1' cellpadding='5'>";
echo "<tr><th>ID</th><th>Course Name</th><th>Course Code</th></tr>";
foreach ($courses as $course) {
    echo "<tr>";
    echo "<td>" . $course['id'] . "</td>";
    echo "<td>" . $course['class_name'] . "</td>";
    echo "<td>" . ($course['course_code'] ?? 'N/A') . "</td>";
    echo "</tr>";
}
echo "</table>";

// Get all students with their course information
echo "<h3>All Students with Course Info:</h3>";
$query = "SELECT s.*, u.full_name, u.email 
          FROM students s 
          JOIN users u ON s.user_id = u.id";
$stmt = $db->prepare($query);
$stmt->execute();
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "<table border='1' cellpadding='5'>";
echo "<tr><th>ID</th><th>Student ID</th><th>Name</th><th>Course Name</th><th>Class ID</th></tr>";
foreach ($students as $student) {
    echo "<tr>";
    echo "<td>" . $student['id'] . "</td>";
    echo "<td>" . $student['student_id'] . "</td>";
    echo "<td>" . $student['full_name'] . "</td>";
    echo "<td>" . ($student['course_name'] ?? 'N/A') . "</td>";
    echo "<td>" . ($student['class_id'] ?? 'NULL') . "</td>";
    echo "</tr>";
}
echo "</table>";

echo "<br><br>";
echo "<a href='dashboard.php'>Back to Dashboard</a>";
?>