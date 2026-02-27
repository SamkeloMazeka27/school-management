<?php
// tutor/dashboard.php
require_once '../config/database.php';
require_once '../includes/header.php';
require_once '../includes/functions.php';

checkRole(['tutor']);

$database = new Database();
$db = $database->getConnection();

// Get tutor info with their subject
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

// Get students needing help in this subject
$query = "SELECT DISTINCT s.id, s.student_id, u.full_name, u.email,
          c.class_name, c.section,
          (SELECT AVG(marks_obtained / total_marks * 100) 
           FROM exam_results er 
           JOIN exams e ON er.exam_id = e.id 
           WHERE er.student_id = s.id AND e.subject_id = :subject_id) as subject_score
          FROM students s
          JOIN users u ON s.user_id = u.id
          LEFT JOIN classes c ON s.class_id = c.id
          JOIN student_subjects ss ON s.id = ss.student_id
          WHERE ss.subject_id = :subject_id
          ORDER BY subject_score ASC";
$stmt = $db->prepare($query);
$stmt->bindParam(':subject_id', $tutor['subject_id']);
$stmt->execute();
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get upcoming sessions
$query = "SELECT ts.*, s2.full_name as student_name, s.student_id
          FROM tutor_sessions ts
          JOIN students s ON ts.student_id = s.id
          JOIN users s2 ON s.user_id = s2.id
          WHERE ts.tutor_id = :tutor_id AND ts.status = 'Scheduled'
          ORDER BY ts.session_date, ts.session_time
          LIMIT 5";
$stmt = $db->prepare($query);
$stmt->bindParam(':tutor_id', $tutor['id']);
$stmt->execute();
$sessions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get available books for this subject
$query = "SELECT * FROM books WHERE category LIKE :subject 
          ORDER BY title LIMIT 5";
$stmt = $db->prepare($query);
$stmt->bindValue(':subject', '%' . $tutor['subject_name'] . '%');
$stmt->execute();
$books = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Tutor Dashboard";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-user-friends me-2"></i>Tutor Dashboard - <?php echo $tutor['subject_name']; ?>
        </h2>
        <div class="user-info">
            <span>Welcome, <?php echo $_SESSION['full_name']; ?></span>
            <div class="avatar">
                <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
            </div>
        </div>
    </div>

    <!-- Stats Row -->
    <div class="row mb-4">
        <div class="col-md-4">
            <div class="card stat-card bg-primary text-white">
                <div class="card-body">
                    <div class="stat-title">Students Needing Help</div>
                    <div class="stat-value"><?php echo count($students); ?></div>
                    <i class="fas fa-users stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card stat-card bg-success text-white">
                <div class="card-body">
                    <div class="stat-title">Upcoming Sessions</div>
                    <div class="stat-value"><?php echo count($sessions); ?></div>
                    <i class="fas fa-calendar stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card stat-card bg-info text-white">
                <div class="card-body">
                    <div class="stat-title">Available Books</div>
                    <div class="stat-value"><?php echo count($books); ?></div>
                    <i class="fas fa-book stat-icon"></i>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <!-- Students Column -->
        <div class="col-md-6">
            <div class="card mb-4">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0"><i class="fas fa-user-graduate me-2"></i>Students Who Need Help</h5>
                </div>
                <div class="card-body">
                    <?php if (count($students) > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Student</th>
                                        <th>Class</th>
                                        <th>Score</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($students as $student): ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo $student['full_name']; ?></strong>
                                            <br><small><?php echo $student['student_id']; ?></small>
                                        </td>
                                        <td><?php echo $student['class_name'] . ' ' . $student['section']; ?></td>
                                        <td>
                                            <?php if ($student['subject_score']): ?>
                                                <span class="badge bg-<?php echo $student['subject_score'] < 50 ? 'danger' : 'warning'; ?>">
                                                    <?php echo round($student['subject_score'], 1); ?>%
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">No data</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <a href="schedule_session.php?student_id=<?php echo $student['id']; ?>" class="btn btn-sm btn-success">
                                                <i class="fas fa-calendar-plus"></i> Schedule
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p class="text-muted">No students need help at this time.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Sessions Column -->
        <div class="col-md-6">
            <div class="card mb-4">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0"><i class="fas fa-clock me-2"></i>Upcoming Sessions</h5>
                </div>
                <div class="card-body">
                    <?php if (count($sessions) > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Date/Time</th>
                                        <th>Student</th>
                                        <th>Topic</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($sessions as $session): ?>
                                    <tr>
                                        <td>
                                            <?php echo date('M d', strtotime($session['session_date'])); ?>
                                            <br><small><?php echo date('h:i A', strtotime($session['session_time'])); ?></small>
                                        </td>
                                        <td><?php echo $session['student_name']; ?></td>
                                        <td><?php echo $session['topic'] ?: '-'; ?></td>
                                        <td><span class="badge bg-warning"><?php echo $session['status']; ?></span></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p class="text-muted">No upcoming sessions.</p>
                    <?php endif; ?>
                    
                    <a href="schedule_session.php" class="btn btn-success mt-3">
                        <i class="fas fa-plus-circle me-2"></i>Schedule New Session
                    </a>
                </div>
            </div>

            <!-- Books Column -->
            <div class="card">
                <div class="card-header bg-info text-white">
                    <h5 class="mb-0"><i class="fas fa-book me-2"></i>Recommended Books</h5>
                </div>
                <div class="card-body">
                    <?php if (count($books) > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Book Title</th>
                                        <th>Author</th>
                                        <th>Available</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($books as $book): ?>
                                    <tr>
                                        <td><?php echo $book['title']; ?></td>
                                        <td><?php echo $book['author']; ?></td>
                                        <td>
                                            <span class="badge bg-success"><?php echo $book['available_quantity']; ?>/<?php echo $book['quantity']; ?></span>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p class="text-muted">No books available for this subject.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>