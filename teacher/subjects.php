<?php
require_once '../config/database.php';
require_once '../includes/header.php';
require_once '../includes/functions.php';

checkRole(['teacher']);

$database = new Database();
$db = $database->getConnection();

// Get teacher information
$user_id = $_SESSION['user_id'];
$query = "SELECT t.*, u.full_name FROM teachers t JOIN users u ON t.user_id = u.id WHERE t.user_id = :user_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$teacher = $stmt->fetch(PDO::FETCH_ASSOC);

// Get subjects taught by this teacher
$query = "SELECT s.*, c.class_name, c.section,
          (SELECT COUNT(*) FROM student_subjects WHERE subject_id = s.id) as enrolled_students
          FROM subjects s
          LEFT JOIN classes c ON s.class_id = c.id
          WHERE s.teacher_id = :teacher_id
          ORDER BY s.subject_name";
$stmt = $db->prepare($query);
$stmt->bindParam(':teacher_id', $teacher['id']);
$stmt->execute();
$subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "My Subjects";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-book me-2"></i>My Subjects
        </h2>
        <div class="user-info">
            <span>Welcome, <?php echo $_SESSION['full_name']; ?></span>
            <div class="avatar">
                <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
            </div>
        </div>
    </div>

    <?php if (count($subjects) > 0): ?>
        <div class="row">
            <?php foreach ($subjects as $subject): ?>
            <div class="col-md-4 mb-4">
                <div class="card h-100">
                    <div class="card-header bg-success text-white">
                        <h5 class="mb-0"><?php echo $subject['subject_name']; ?></h5>
                    </div>
                    <div class="card-body">
                        <p><i class="fas fa-code me-2"></i> Code: <?php echo $subject['subject_code']; ?></p>
                        <p><i class="fas fa-school me-2"></i> Class: <?php echo $subject['class_name'] . ' ' . $subject['section']; ?></p>
                        <p><i class="fas fa-users me-2"></i> Enrolled: <?php echo $subject['enrolled_students']; ?> students</p>
                        <p><i class="fas fa-star me-2"></i> Credits: <?php echo $subject['credits']; ?></p>
                    </div>
                    <div class="card-footer bg-white">
                        <a href="subject_students.php?subject_id=<?php echo $subject['id']; ?>" class="btn btn-sm btn-primary">
                            <i class="fas fa-users me-1"></i> View Students
                        </a>
                        <a href="add_result.php?subject_id=<?php echo $subject['id']; ?>" class="btn btn-sm btn-success">
                            <i class="fas fa-plus-circle me-1"></i> Add Results
                        </a>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="alert alert-info">
            <i class="fas fa-info-circle me-2"></i>
            No subjects assigned to you yet.
        </div>
    <?php endif; ?>
</div>

<?php require_once '../includes/footer.php'; ?>