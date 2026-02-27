<?php
require_once '../config/database.php';
require_once '../includes/header.php';
require_once '../includes/functions.php';

checkRole(['student']);

$database = new Database();
$db = $database->getConnection();

// Get student information
$user_id = $_SESSION['user_id'];
$query = "SELECT s.*, u.full_name FROM students s JOIN users u ON s.user_id = u.id WHERE s.user_id = :user_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$student = $stmt->fetch(PDO::FETCH_ASSOC);

// Get enrolled subjects with details
$query = "SELECT ss.*, sub.subject_name, sub.subject_code, sub.credits, sub.semester,
          c.class_name, t.id as teacher_id, u2.full_name as teacher_name
          FROM student_subjects ss
          JOIN subjects sub ON ss.subject_id = sub.id
          LEFT JOIN classes c ON sub.class_id = c.id
          LEFT JOIN teachers t ON sub.teacher_id = t.id
          LEFT JOIN users u2 ON t.user_id = u2.id
          WHERE ss.student_id = :student_id
          ORDER BY sub.semester, sub.subject_name";
$stmt = $db->prepare($query);
$stmt->bindParam(':student_id', $student['id']);
$stmt->execute();
$subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Group subjects by semester
$grouped_subjects = [];
foreach ($subjects as $subject) {
    $semester = $subject['semester'] ?? 1;
    $grouped_subjects[$semester][] = $subject;
}

$page_title = "My Subjects";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-book me-2"></i>My Enrolled Subjects
        </h2>
        <div class="user-info">
            <span>Welcome, <?php echo $_SESSION['full_name']; ?></span>
            <div class="avatar">
                <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
            </div>
        </div>
    </div>

    <?php if (count($subjects) > 0): ?>
        <?php foreach ($grouped_subjects as $semester => $semester_subjects): ?>
            <div class="card mb-4">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0">Semester <?php echo $semester; ?></h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Subject Code</th>
                                    <th>Subject Name</th>
                                    <th>Credits</th>
                                    <th>Class</th>
                                    <th>Teacher</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($semester_subjects as $subject): ?>
                                <tr>
                                    <td><strong><?php echo $subject['subject_code']; ?></strong></td>
                                    <td><?php echo $subject['subject_name']; ?></td>
                                    <td><?php echo $subject['credits']; ?></td>
                                    <td><?php echo $subject['class_name'] ?? 'N/A'; ?></td>
                                    <td><?php echo $subject['teacher_name'] ?? 'Not assigned'; ?></td>
                                    <td>
                                        <a href="subject_details.php?id=<?php echo $subject['subject_id']; ?>" class="btn btn-sm btn-info">
                                            <i class="fas fa-eye"></i> Details
                                        </a>
                                        <a href="materials.php?subject_id=<?php echo $subject['subject_id']; ?>" class="btn btn-sm btn-success">
                                            <i class="fas fa-download"></i> Materials
                                        </a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>

        <!-- Summary Card -->
        <div class="card">
            <div class="card-header bg-info text-white">
                <h5 class="mb-0">Summary</h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-3">
                        <div class="stat-card">
                            <div class="stat-value"><?php echo count($subjects); ?></div>
                            <div class="stat-label">Total Subjects</div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stat-card">
                            <div class="stat-value">
                                <?php 
                                $total_credits = array_sum(array_column($subjects, 'credits'));
                                echo $total_credits;
                                ?>
                            </div>
                            <div class="stat-label">Total Credits</div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stat-card">
                            <div class="stat-value"><?php echo count($grouped_subjects); ?></div>
                            <div class="stat-label">Semesters</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    <?php else: ?>
        <div class="alert alert-info">
            <i class="fas fa-info-circle me-2"></i>
            You are not enrolled in any subjects yet. Please contact your academic advisor.
        </div>
    <?php endif; ?>
</div>

<style>
.stat-card {
    text-align: center;
    padding: 20px;
    background: #f8f9fc;
    border-radius: 10px;
    border-left: 4px solid var(--primary-color);
}

.stat-value {
    font-size: 32px;
    font-weight: bold;
    color: var(--primary-color);
}

.stat-label {
    font-size: 14px;
    color: #666;
    margin-top: 5px;
}

.card-header {
    font-weight: 600;
}
</style>

<?php require_once '../includes/footer.php'; ?>