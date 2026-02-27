<?php
require_once '../config/database.php';
require_once '../includes/header.php';

checkRole(['parent']);

$database = new Database();
$db = $database->getConnection();

$message = '';
$error = '';

// Get parent info
$user_id = $_SESSION['user_id'];
$query = "SELECT p.*, u.full_name FROM parents p JOIN users u ON p.user_id = u.id WHERE p.user_id = :user_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$parent = $stmt->fetch(PDO::FETCH_ASSOC);

// Get all students for dropdown
$query = "SELECT s.id, s.student_id, u.full_name 
          FROM students s 
          JOIN users u ON s.user_id = u.id 
          ORDER BY u.full_name";
$stmt = $db->prepare($query);
$stmt->execute();
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $child_id = $_POST['child_id'] ?? 0;
    
    try {
        // Update parent's child_id
        $query = "UPDATE parents SET child_id = :child_id WHERE id = :parent_id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':child_id', $child_id);
        $stmt->bindParam(':parent_id', $parent['id']);
        $stmt->execute();
        
        // Also update student's parent_id
        $query = "UPDATE students SET parent_id = :parent_id WHERE id = :child_id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':parent_id', $parent['id']);
        $stmt->bindParam(':child_id', $child_id);
        $stmt->execute();
        
        $message = "Child linked successfully!";
        
        // Refresh parent data
        $stmt = $db->prepare("SELECT p.*, u.full_name FROM parents p JOIN users u ON p.user_id = u.id WHERE p.id = ?");
        $stmt->execute([$parent['id']]);
        $parent = $stmt->fetch(PDO::FETCH_ASSOC);
        
    } catch (Exception $e) {
        $error = "Error linking child: " . $e->getMessage();
    }
}

$page_title = "Link Child";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-link me-2"></i>Link Child to Your Account
        </h2>
        <div class="user-info">
            <span>Welcome, <?php echo $_SESSION['full_name']; ?></span>
            <div class="avatar">
                <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
            </div>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-success"><?php echo $message; ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-danger"><?php echo $error; ?></div>
    <?php endif; ?>

    <div class="card">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0">Select Your Child</h5>
        </div>
        <div class="card-body">
            <?php if ($parent['child_id']): ?>
                <div class="alert alert-info">
                    <strong>Currently linked child ID:</strong> <?php echo $parent['child_id']; ?>
                </div>
            <?php endif; ?>

            <form method="POST">
                <div class="mb-3">
                    <label class="form-label">Choose Child:</label>
                    <select name="child_id" class="form-control" required>
                        <option value="">-- Select a child --</option>
                        <?php foreach ($students as $student): ?>
                        <option value="<?php echo $student['id']; ?>" 
                                <?php echo ($parent['child_id'] == $student['id']) ? 'selected' : ''; ?>>
                            <?php echo $student['full_name']; ?> (<?php echo $student['student_id']; ?>)
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save me-2"></i>Link Child
                </button>
                <a href="dashboard.php" class="btn btn-secondary">Back to Dashboard</a>
            </form>
        </div>
    </div>

    <?php if (empty($students)): ?>
    <div class="alert alert-warning mt-3">
        <i class="fas fa-exclamation-triangle me-2"></i>
        No students found in the system. Please register students first.
    </div>
    <?php endif; ?>
</div>

<?php require_once '../includes/footer.php'; ?>