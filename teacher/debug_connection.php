<?php
require_once '../config/database.php';

$database = new Database();
$db = $database->getConnection();

echo "<h2>Teacher-Student Connection Debug</h2>";

// Get current logged in teacher
session_start();
$user_id = $_SESSION['user_id'] ?? 0;

echo "<h3>Current User:</h3>";
echo "User ID: " . $user_id . "<br>";
echo "Role: " . ($_SESSION['role'] ?? 'unknown') . "<br>";

// Get teacher information
$query = "SELECT t.*, u.full_name, u.email, c.id as class_id, c.class_name 
          FROM teachers t 
          JOIN users u ON t.user_id = u.id 
          LEFT JOIN classes c ON t.class_id = c.id
          WHERE t.user_id = :user_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$teacher = $stmt->fetch(PDO::FETCH_ASSOC);

echo "<h3>Teacher Information:</h3>";
if ($teacher) {
    echo "<pre>";
    print_r($teacher);
    echo "</pre>";
    echo "Teacher ID: " . $teacher['id'] . "<br>";
    echo "Teacher Name: " . $teacher['full_name'] . "<br>";
    echo "Assigned Class ID: " . ($teacher['class_id'] ?? 'NOT ASSIGNED') . "<br>";
    echo "Class Name: " . ($teacher['class_name'] ?? 'N/A') . "<br>";
} else {
    echo "No teacher found for this user!<br>";
}

// Get all classes
echo "<h3>All Classes:</h3>";
$classes = $db->query("SELECT * FROM classes")->fetchAll(PDO::FETCH_ASSOC);
if (count($classes) > 0) {
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>ID</th><th>Class Name</th><th>Section</th><th>Course Code</th></tr>";
    foreach ($classes as $class) {
        echo "<tr>";
        echo "<td>" . $class['id'] . "</td>";
        echo "<td>" . $class['class_name'] . "</td>";
        echo "<td>" . ($class['section'] ?? 'N/A') . "</td>";
        echo "<td>" . ($class['course_code'] ?? 'N/A') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "No classes found!<br>";
}

// Get all students
echo "<h3>All Students:</h3>";
$query = "SELECT s.*, u.full_name, u.email, c.class_name 
          FROM students s 
          JOIN users u ON s.user_id = u.id 
          LEFT JOIN classes c ON s.class_id = c.id";
$stmt = $db->prepare($query);
$stmt->execute();
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (count($students) > 0) {
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>ID</th><th>Student ID</th><th>Name</th><th>Class ID</th><th>Class Name</th></tr>";
    foreach ($students as $student) {
        echo "<tr>";
        echo "<td>" . $student['id'] . "</td>";
        echo "<td>" . $student['student_id'] . "</td>";
        echo "<td>" . $student['full_name'] . "</td>";
        echo "<td>" . ($student['class_id'] ?? 'NULL') . "</td>";
        echo "<td>" . ($student['class_name'] ?? 'N/A') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "No students found!<br>";
}

// If teacher has class_id, show students in that class
if ($teacher && !empty($teacher['class_id'])) {
    echo "<h3>Students in Teacher's Class (Class ID: " . $teacher['class_id'] . "):</h3>";
    $query = "SELECT s.*, u.full_name, u.email 
              FROM students s 
              JOIN users u ON s.user_id = u.id 
              WHERE s.class_id = :class_id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':class_id', $teacher['class_id']);
    $stmt->execute();
    $class_students = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (count($class_students) > 0) {
        echo "<table border='1' cellpadding='5'>";
        echo "<tr><th>ID</th><th>Student ID</th><th>Name</th><th>Email</th></tr>";
        foreach ($class_students as $student) {
            echo "<tr>";
            echo "<td>" . $student['id'] . "</td>";
            echo "<td>" . $student['student_id'] . "</td>";
            echo "<td>" . $student['full_name'] . "</td>";
            echo "<td>" . $student['email'] . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "No students found in this class.<br>";
    }
}

echo "<br><br>";
echo "<a href='dashboard.php'>Back to Dashboard</a>";
?>