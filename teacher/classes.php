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

// Get classes taught by this teacher
$query = "SELECT c.*, 
          (SELECT COUNT(*) FROM students WHERE class_id = c.id) as student_count,
          (SELECT COUNT(*) FROM subjects WHERE class_id = c.id) as subject_count
          FROM classes c 
          WHERE c.id IN (SELECT DISTINCT class_id FROM subjects WHERE teacher_id = :teacher_id)
          ORDER BY c.class_name, c.section";
$stmt = $db->prepare($query);
$stmt->bindParam(':teacher_id', $teacher['id']);
$stmt->execute();
$classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "My Classes";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-school me-2"></i>My Classes
        </h2>
        <div class="user-info">
            <span>Welcome, <?php echo $_SESSION['full_name']; ?></span>
            <div class="avatar">
                <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
            </div>
        </div>
    </div>

    <?php if (count($classes) > 0): ?>
        <div class="row">
            <?php foreach ($classes as $class): ?>
            <div class="col-md-4 mb-4">
                <div class="card h-100">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0"><?php echo $class['class_name'] . ' ' . $class['section']; ?></h5>
                    </div>
                    <div class="card-body">
                        <p><i class="fas fa-door-open me-2"></i> Room: <?php echo $class['room_number'] ?? 'Not assigned'; ?></p>
                        <p><i class="fas fa-users me-2"></i> Students: <?php echo $class['student_count']; ?></p>
                        <p><i class="fas fa-book me-2"></i> Subjects: <?php echo $class['subject_count']; ?></p>
                        <p><i class="fas fa-users me-2"></i> Capacity: <?php echo $class['capacity'] ?? 'Unlimited'; ?></p>
                    </div>
                    <div class="card-footer bg-white">
                        <a href="class_students.php?class_id=<?php echo $class['id']; ?>" class="btn btn-sm btn-primary">
                            <i class="fas fa-users me-1"></i> View Students
                        </a>
                        <a href="class_timetable.php?class_id=<?php echo $class['id']; ?>" class="btn btn-sm btn-info">
                            <i class="fas fa-clock me-1"></i> Timetable
                        </a>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="alert alert-info">
            <i class="fas fa-info-circle me-2"></i>
            No classes assigned to you yet.
        </div>
    <?php endif; ?>
</div>

<?php require_once '../includes/footer.php'; ?>