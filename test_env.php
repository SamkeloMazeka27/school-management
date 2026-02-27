<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h2>School Management System - Environment Test</h2>";

// Check PHP version
echo "<p><strong>PHP Version:</strong> " . phpversion() . "</p>";

// Check if config file exists
echo "<p><strong>Checking config/database.php:</strong> ";
if (file_exists('config/database.php')) {
    echo "✅ Found</p>";
} else {
    echo "❌ NOT FOUND</p>";
}

// Check if login file exists
echo "<p><strong>Checking auth/login.php:</strong> ";
if (file_exists('auth/login.php')) {
    echo "✅ Found</p>";
} else {
    echo "❌ NOT FOUND</p>";
}

// Check database connection
echo "<h3>Database Connection Test:</h3>";
try {
    $pdo = new PDO("mysql:host=localhost", "root", "");
    echo "<p>✅ MySQL Connection successful</p>";
    
    // Check if database exists
    $stmt = $pdo->query("SHOW DATABASES LIKE 'school_management_system'");
    if ($stmt->rowCount() > 0) {
        echo "<p>✅ Database 'school_management_system' exists</p>";
    } else {
        echo "<p>❌ Database 'school_management_system' does NOT exist</p>";
    }
} catch(PDOException $e) {
    echo "<p>❌ MySQL Connection failed: " . $e->getMessage() . "</p>";
}

// Check folder permissions
echo "<h3>Folder Permissions:</h3>";
$folders = ['config', 'auth', 'admin', 'includes', 'assets'];
foreach ($folders as $folder) {
    if (is_dir($folder)) {
        echo "<p>📁 $folder: ✅ Exists (Permissions: " . substr(sprintf('%o', fileperms($folder)), -4) . ")</p>";
    } else {
        echo "<p>📁 $folder: ❌ Does not exist</p>";
    }
}

echo "<h3>Next Steps:</h3>";
echo "<p>1. If you see any ❌ above, fix those issues first</p>";
echo "<p>2. After fixing, try accessing: <a href='auth/login.php'>auth/login.php</a></p>";
?>