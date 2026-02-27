<?php
require_once '../config/database.php';
require_once '../includes/header.php';
require_once '../includes/functions.php';

checkRole(['tutor']);

$database = new Database();
$db = $database->getConnection();

// Get tutor information
$user_id = $_SESSION['user_id'];
$query = "SELECT t.*, u.full_name, s.subject_name
          FROM tutors t 
          JOIN users u ON t.user_id = u.id 
          LEFT JOIN subjects s ON t.subject_id = s.id
          WHERE t.user_id = :user_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$tutor = $stmt->fetch(PDO::FETCH_ASSOC);

// Store tutor ID in session if not already set
if (!isset($_SESSION['tutor_db_id']) && $tutor) {
    $_SESSION['tutor_db_id'] = $tutor['id'];
}

// Get search parameter
$search = isset($_GET['search']) ? $_GET['search'] : '';

// FIXED: Get all students assigned to this tutor - removed reference to t.subject_id
$query = "SELECT s.id, s.student_id, u.full_name, u.email,
          c.class_name, c.section,
          ta.start_date, ta.end_date, ta.status as assignment_status,
          sub.subject_name,
          (SELECT AVG(marks_obtained / total_marks * 100) 
           FROM exam_results er 
           JOIN exams e ON er.exam_id = e.id 
           WHERE er.student_id = s.id AND e.subject_id = :subject_id) as subject_score,
          (SELECT COUNT(*) FROM tutor_sessions WHERE student_id = s.id AND tutor_id = :tutor_id) as session_count
          FROM tutor_assignments ta
          JOIN students s ON ta.student_id = s.id
          JOIN users u ON s.user_id = u.id
          LEFT JOIN classes c ON s.class_id = c.id
          LEFT JOIN subjects sub ON ta.subject_id = sub.id
          WHERE ta.tutor_id = :tutor_id AND ta.status = 'Active'";

$params = [
    ':tutor_id' => $tutor['id'],
    ':subject_id' => $tutor['subject_id']
];

if (!empty($search)) {
    $query .= " AND (u.full_name LIKE :search OR s.student_id LIKE :search)";
    $params[':search'] = "%$search%";
}

$query .= " ORDER BY u.full_name";

$stmt = $db->prepare($query);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->execute();
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "My Students";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-users me-2"></i>My Students
        </h2>
        <div class="user-info">
            <span>Welcome, <?php echo $_SESSION['full_name']; ?></span>
            <div class="avatar">
                <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
            </div>
        </div>
    </div>

    <!-- Tutor Info -->
    <div class="card mb-4">
        <div class="card-body">
            <div class="row">
                <div class="col-md-6">
                    <h5><?php echo $tutor['full_name']; ?></h5>
                    <p class="text-muted">Tutor ID: <?php echo $tutor['tutor_id']; ?></p>
                </div>
                <div class="col-md-6">
                    <p><strong>Subject:</strong> <?php echo $tutor['subject_name'] ?? 'General'; ?></p>
                    <p><strong>Total Students:</strong> <?php echo count($students); ?></p>
                </div>
            </div>
        </div>
    </div>

    <!-- Search -->
    <div class="card mb-4">
        <div class="card-body">
            <form method="GET" class="row">
                <div class="col-md-10">
                    <input type="text" name="search" class="form-control" 
                           placeholder="Search by student name or ID..." 
                           value="<?php echo htmlspecialchars($search); ?>">
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="fas fa-search me-2"></i>Search
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Students List -->
    <div class="card">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0">Assigned Students</h5>
        </div>
        <div class="card-body">
            <?php if (count($students) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Student ID</th>
                                <th>Name</th>
                                <th>Class</th>
                                <th>Subject</th>
                                <th>Performance</th>
                                <th>Sessions</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($students as $student): ?>
                            <tr>
                                <td><strong><?php echo $student['student_id']; ?></strong></td>
                                <td>
                                    <?php echo $student['full_name']; ?>
                                    <br><small><?php echo $student['email']; ?></small>
                                </td>
                                <td><?php echo $student['class_name'] . ' ' . $student['section']; ?></td>
                                <td><?php echo $student['subject_name'] ?? 'General'; ?></td>
                                <td>
                                    <?php if (isset($student['subject_score']) && $student['subject_score']): ?>
                                        <span class="badge bg-<?php 
                                            echo $student['subject_score'] >= 75 ? 'success' : 
                                                ($student['subject_score'] >= 50 ? 'warning' : 'danger'); 
                                        ?>">
                                            <?php echo round($student['subject_score'], 1); ?>%
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">No data</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge bg-info"><?php echo $student['session_count'] ?? 0; ?> sessions</span>
                                </td>
                                <td>
                                    <a href="schedule_session.php?student_id=<?php echo $student['id']; ?>" class="btn btn-sm btn-success" title="Schedule Session">
                                        <i class="fas fa-calendar-plus"></i>
                                    </a>
                                    <a href="student_progress.php?student_id=<?php echo $student['id']; ?>" class="btn btn-sm btn-info" title="View Progress">
                                        <i class="fas fa-chart-line"></i>
                                    </a>
                                    <a href="add_notes.php?student_id=<?php echo $student['id']; ?>" class="btn btn-sm btn-primary" title="Add Notes">
                                        <i class="fas fa-sticky-note"></i>
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-muted text-center py-4">No students assigned to you yet.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>