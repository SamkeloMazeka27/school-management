<?php
require_once '../config/database.php';

$database = new Database();
$db = $database->getConnection();

echo "<h2>Available Classes</h2>";

$query = "SELECT * FROM classes";
$stmt = $db->prepare($query);
$stmt->execute();
$classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (count($classes) > 0) {
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>ID</th><th>Class Name</th><th>Section</th><th>Course Code</th><th>Action</th></tr>";
    foreach ($classes as $class) {
        echo "<tr>";
        echo "<td>" . $class['id'] . "</td>";
        echo "<td>" . $class['class_name'] . "</td>";
        echo "<td>" . ($class['section'] ?? 'N/A') . "</td>";
        echo "<td>" . ($class['course_code'] ?? 'N/A') . "</td>";
        echo "<td><a href='assign_teacher.php?class_id=" . $class['id'] . "&teacher_id=4'>Assign Teacher 4 to this Class</a></td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>No classes found. Please create classes first.</p>";
}

echo "<br><br>";
echo "<a href='dashboard.php'>Back to Dashboard</a>";
?>