<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once '../config/database.php';

$database = new Database();
$db = $database->getConnection();

echo "<h2>Database Debug Info</h2>";

// Check if users table exists and show structure
try {
    $result = $db->query("DESCRIBE users");
    echo "<h3>Users Table Structure:</h3>";
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th></tr>";
    while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
        echo "<tr>";
        foreach ($row as $col) {
            echo "<td>" . htmlspecialchars($col) . "</td>";
        }
        echo "</tr>";
    }
    echo "</table>";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}

// Show all users
echo "<h3>All Users in Database:</h3>";
try {
    $result = $db->query("SELECT id, username, email, full_name, role, status, created_at FROM users");
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>ID</th><th>Username</th><th>Email</th><th>Full Name</th><th>Role</th><th>Status</th><th>Created</th></tr>";
    while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
        echo "<tr>";
        echo "<td>" . $row['id'] . "</td>";
        echo "<td>" . $row['username'] . "</td>";
        echo "<td>" . $row['email'] . "</td>";
        echo "<td>" . $row['full_name'] . "</td>";
        echo "<td>" . $row['role'] . "</td>";
        echo "<td>" . ($row['status'] == 1 ? 'Active' : 'Pending') . "</td>";
        echo "<td>" . $row['created_at'] . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}

// Test password hashing
echo "<h3>Password Hash Test:</h3>";
$test_password = "test123";
$md5_hash = md5($test_password);
echo "Password 'test123' MD5 hash: " . $md5_hash . "<br>";

// Check if we can find the test user
try {
    $stmt = $db->prepare("SELECT * FROM users WHERE username = 'john'");
    $stmt->execute();
    if ($stmt->rowCount() > 0) {
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        echo "<h3>Test User 'john' found:</h3>";
        echo "Stored password hash: " . $user['password'] . "<br>";
        echo "MD5 of 'john123': " . md5('john123') . "<br>";
        echo "Passwords match: " . ($user['password'] == md5('john123') ? 'YES' : 'NO') . "<br>";
    } else {
        echo "Test user 'john' not found<br>";
    }
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}

// Check if we can find the admin user
try {
    $stmt = $db->prepare("SELECT * FROM users WHERE username = 'admin'");
    $stmt->execute();
    if ($stmt->rowCount() > 0) {
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        echo "<h3>Admin User found:</h3>";
        echo "Stored password hash: " . $user['password'] . "<br>";
        echo "MD5 of 'admin123': " . md5('admin123') . "<br>";
        echo "Passwords match: " . ($user['password'] == md5('admin123') ? 'YES' : 'NO') . "<br>";
    } else {
        echo "Admin user not found<br>";
    }
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>

<p><a href="login.php">Back to Login</a></p>