<?php
require_once '../config/database.php';

$database = new Database();
$db = $database->getConnection();

echo "<h2>Database Debug - Parent Connection</h2>";

// Check parents table
echo "<h3>Parents Table:</h3>";
$query = "SELECT p.*, u.username, u.email, u.full_name 
          FROM parents p 
          JOIN users u ON p.user_id = u.id";
$stmt = $db->prepare($query);
$stmt->execute();
$parents = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (count($parents) > 0) {
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>ID</th><th>Parent ID</th><th>Name</th><th>Child ID</th><th>Username</th></tr>";
    foreach ($parents as $p) {
        echo "<tr>";
        echo "<td>" . $p['id'] . "</td>";
        echo "<td>" . $p['parent_id'] . "</td>";
        echo "<td>" . $p['full_name'] . "</td>";
        echo "<td>" . ($p['child_id'] ?? 'NULL') . "</td>";
        echo "<td>" . $p['username'] . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>No parents found in database.</p>";
}

// Check students table
echo "<h3>Students Table:</h3>";
$query = "SELECT s.*, u.full_name 
          FROM students s 
          JOIN users u ON s.user_id = u.id";
$stmt = $db->prepare($query);
$stmt->execute();
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (count($students) > 0) {
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>ID</th><th>Student ID</th><th>Name</th><th>Parent ID</th></tr>";
    foreach ($students as $s) {
        echo "<tr>";
        echo "<td>" . $s['id'] . "</td>";
        echo "<td>" . $s['student_id'] . "</td>";
        echo "<td>" . $s['full_name'] . "</td>";
        echo "<td>" . ($s['parent_id'] ?? 'NULL') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>No students found in database.</p>";
}

echo "<br><br>";
echo "<a href='dashboard.php'>Back to Parent Dashboard</a>";
?>