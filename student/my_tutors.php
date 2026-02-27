<?php
require_once '../config/database.php';
require_once '../includes/header.php';
require_once '../includes/functions.php';

checkRole(['student']);

$database = new Database();
$db = $database->getConnection();

// Get student information
$user_id = $_SESSION['user_id'];
$query = "SELECT s.*, u.full_name, u.email 
          FROM students s 
          JOIN users u ON s.user_id = u.id 
          WHERE s.user_id = :user_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$student = $stmt->fetch(PDO::FETCH_ASSOC);

// Get current academic year and semester
$academic_year = date('Y') . '-' . (date('Y') + 1);
$current_semester = (date('m') <= 6) ? 2 : 1;

// Get assigned tutors
$query = "SELECT ta.*, tu.id as tutor_id, tu.tutor_id as tutor_code,
          u2.full_name as tutor_name, u2.email as tutor_email,
          sub.subject_name, sub.subject_code,
          c.class_name, c.section
          FROM tutor_assignments ta
          JOIN tutors tu ON ta.tutor_id = tu.id
          JOIN users u2 ON tu.user_id = u2.id
          JOIN subjects sub ON ta.subject_id = sub.id
          JOIN classes c ON sub.class_id = c.id
          WHERE ta.student_id = :student_id 
          AND ta.status = 'Active'
          ORDER BY ta.start_date DESC";
$stmt = $db->prepare($query);
$stmt->bindParam(':student_id', $student['id']);
$stmt->execute();
$tutors = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get upcoming tutoring sessions
$query = "SELECT ts.*, u2.full_name as tutor_name, sub.subject_name
          FROM tutor_sessions ts
          JOIN tutors tu ON ts.tutor_id = tu.id
          JOIN users u2 ON tu.user_id = u2.id
          LEFT JOIN subjects sub ON ts.subject_id = sub.id
          WHERE ts.student_id = :student_id 
          AND ts.session_date >= CURDATE()
          AND ts.status = 'Scheduled'
          ORDER BY ts.session_date ASC, ts.session_time ASC";
$stmt = $db->prepare($query);
$stmt->bindParam(':student_id', $student['id']);
$stmt->execute();
$upcoming_sessions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get past sessions with feedback
$query = "SELECT ts.*, u2.full_name as tutor_name, sub.subject_name,
          tf.feedback, tf.rating
          FROM tutor_sessions ts
          JOIN tutors tu ON ts.tutor_id = tu.id
          JOIN users u2 ON tu.user_id = u2.id
          LEFT JOIN subjects sub ON ts.subject_id = sub.id
          LEFT JOIN tutor_feedback tf ON ts.id = tf.session_id
          WHERE ts.student_id = :student_id 
          AND (ts.session_date < CURDATE() OR ts.status = 'Completed')
          ORDER BY ts.session_date DESC
          LIMIT 10";
$stmt = $db->prepare($query);
$stmt->bindParam(':student_id', $student['id']);
$stmt->execute();
$past_sessions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle session request
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['request_session'])) {
    $tutor_id = $_POST['tutor_id'];
    $subject_id = $_POST['subject_id'];
    $preferred_date = $_POST['preferred_date'];
    $preferred_time = $_POST['preferred_time'];
    $topic = $_POST['topic'];
    $notes = $_POST['notes'];
    
    try {
        $query = "INSERT INTO tutor_sessions (tutor_id, student_id, subject_id, session_date, session_time, topic, notes, status) 
                  VALUES (?, ?, ?, ?, ?, ?, ?, 'Scheduled')";
        $stmt = $db->prepare($query);
        $stmt->execute([$tutor_id, $student['id'], $subject_id, $preferred_date, $preferred_time, $topic, $notes]);
        $message = "Tutoring session requested successfully!";
    } catch (Exception $e) {
        $error = "Error requesting session: " . $e->getMessage();
    }
}

$page_title = "My Tutors";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-user-friends me-2"></i>My Tutors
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

    <!-- Assigned Tutors -->
    <div class="card mb-4">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0"><i class="fas fa-chalkboard-teacher me-2"></i>My Assigned Tutors</h5>
        </div>
        <div class="card-body">
            <?php if (count($tutors) > 0): ?>
                <div class="row">
                    <?php foreach ($tutors as $tutor): ?>
                    <div class="col-md-6 mb-3">
                        <div class="card tutor-card">
                            <div class="card-body">
                                <div class="d-flex">
                                    <div class="tutor-avatar me-3">
                                        <i class="fas fa-user-circle fa-3x text-primary"></i>
                                    </div>
                                    <div class="tutor-info flex-grow-1">
                                        <h5 class="card-title"><?php echo $tutor['tutor_name']; ?></h5>
                                        <p class="card-text">
                                            <strong>Subject:</strong> <?php echo $tutor['subject_name']; ?><br>
                                            <strong>Started:</strong> <?php echo date('M d, Y', strtotime($tutor['start_date'])); ?><br>
                                            <strong>Email:</strong> <?php echo $tutor['tutor_email']; ?>
                                        </p>
                                        <button class="btn btn-sm btn-success" onclick="showRequestModal(
                                            <?php echo $tutor['tutor_id']; ?>,
                                            <?php echo $tutor['subject_id']; ?>,
                                            '<?php echo $tutor['tutor_name']; ?>',
                                            '<?php echo $tutor['subject_name']; ?>'
                                        )">
                                            <i class="fas fa-calendar-plus me-1"></i> Request Session
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="text-muted">You don't have any assigned tutors at the moment.</p>
            <?php endif; ?>
        </div>
    </div>

    <!-- Upcoming Sessions -->
    <div class="card mb-4">
        <div class="card-header bg-success text-white">
            <h5 class="mb-0"><i class="fas fa-calendar-alt me-2"></i>Upcoming Tutoring Sessions</h5>
        </div>
        <div class="card-body">
            <?php if (count($upcoming_sessions) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Time</th>
                                <th>Tutor</th>
                                <th>Subject</th>
                                <th>Topic</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($upcoming_sessions as $session): ?>
                            <tr>
                                <td><?php echo date('M d, Y', strtotime($session['session_date'])); ?></td>
                                <td><?php echo date('h:i A', strtotime($session['session_time'])); ?></td>
                                <td><?php echo $session['tutor_name']; ?></td>
                                <td><?php echo $session['subject_name'] ?? 'General'; ?></td>
                                <td><?php echo $session['topic'] ?: '-'; ?></td>
                                <td><span class="badge bg-warning">Scheduled</span></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-muted">No upcoming tutoring sessions.</p>
            <?php endif; ?>
        </div>
    </div>

    <!-- Past Sessions with Feedback -->
    <div class="card">
        <div class="card-header bg-info text-white">
            <h5 class="mb-0"><i class="fas fa-history me-2"></i>Past Sessions & Feedback</h5>
        </div>
        <div class="card-body">
            <?php if (count($past_sessions) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Tutor</th>
                                <th>Subject</th>
                                <th>Topic</th>
                                <th>Feedback</th>
                                <th>Rating</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($past_sessions as $session): ?>
                            <tr>
                                <td><?php echo date('M d, Y', strtotime($session['session_date'])); ?></td>
                                <td><?php echo $session['tutor_name']; ?></td>
                                <td><?php echo $session['subject_name'] ?? 'General'; ?></td>
                                <td><?php echo $session['topic'] ?: '-'; ?></td>
                                <td><?php echo $session['feedback'] ?: 'No feedback'; ?></td>
                                <td>
                                    <?php if ($session['rating']): ?>
                                        <?php for ($i = 1; $i <= 5; $i++): ?>
                                            <i class="fas fa-star<?php echo $i <= $session['rating'] ? ' text-warning' : '-o text-muted'; ?>"></i>
                                        <?php endfor; ?>
                                    <?php else: ?>
                                        <span class="text-muted">Not rated</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-muted">No past tutoring sessions.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Request Session Modal -->
<div class="modal fade" id="requestSessionModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Request Tutoring Session</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="request_session" value="1">
                    <input type="hidden" name="tutor_id" id="modalTutorId">
                    <input type="hidden" name="subject_id" id="modalSubjectId">
                    
                    <div class="mb-3">
                        <label class="form-label">Tutor</label>
                        <input type="text" class="form-control" id="modalTutorName" readonly>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Subject</label>
                        <input type="text" class="form-control" id="modalSubjectName" readonly>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Preferred Date *</label>
                            <input type="date" name="preferred_date" class="form-control" 
                                   min="<?php echo date('Y-m-d', strtotime('+1 day')); ?>" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Preferred Time *</label>
                            <input type="time" name="preferred_time" class="form-control" required>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Topic/Subject to Cover</label>
                        <input type="text" name="topic" class="form-control" 
                               placeholder="e.g., Algebra, Essay Writing">
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Additional Notes</label>
                        <textarea name="notes" class="form-control" rows="3" 
                                  placeholder="Any specific areas you need help with..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Request Session</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function showRequestModal(tutorId, subjectId, tutorName, subjectName) {
    document.getElementById('modalTutorId').value = tutorId;
    document.getElementById('modalSubjectId').value = subjectId;
    document.getElementById('modalTutorName').value = tutorName;
    document.getElementById('modalSubjectName').value = subjectName;
    new bootstrap.Modal(document.getElementById('requestSessionModal')).show();
}
</script>

<style>
.tutor-card {
    transition: all 0.3s;
    border: 1px solid #e0e0e0;
}

.tutor-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 25px rgba(0,0,0,0.1);
    border-color: var(--primary-color);
}

.tutor-avatar {
    color: var(--primary-color);
}

.table td {
    vertical-align: middle;
}

.fa-star.text-warning {
    color: #f6c23e;
}
</style>

<?php require_once '../includes/footer.php'; ?>