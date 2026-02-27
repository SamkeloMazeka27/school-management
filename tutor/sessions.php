<?php
require_once '../config/database.php';
require_once '../includes/header.php';
require_once '../includes/functions.php';

checkRole(['tutor']);

$database = new Database();
$db = $database->getConnection();

// Get tutor information
$user_id = $_SESSION['user_id'];
$query = "SELECT t.*, u.full_name FROM tutors t JOIN users u ON t.user_id = u.id WHERE t.user_id = :user_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$tutor = $stmt->fetch(PDO::FETCH_ASSOC);

// Get filter parameters
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';
$student_filter = isset($_GET['student_id']) ? $_GET['student_id'] : '';

// Get all students for filter
$students_query = "SELECT DISTINCT s.id, u.full_name 
                   FROM tutor_sessions ts
                   JOIN students s ON ts.student_id = s.id
                   JOIN users u ON s.user_id = u.id
                   WHERE ts.tutor_id = :tutor_id
                   ORDER BY u.full_name";
$students_stmt = $db->prepare($students_query);
$students_stmt->bindParam(':tutor_id', $utor['id']);
$students_stmt->execute();
$students = $students_stmt->fetchAll(PDO::FETCH_ASSOC);

// Build sessions query
$query = "SELECT ts.*, s.student_id, u2.full_name as student_name,
          sub.subject_name
          FROM tutor_sessions ts
          JOIN students s ON ts.student_id = s.id
          JOIN users u2 ON s.user_id = u2.id
          LEFT JOIN subjects sub ON ts.subject_id = sub.id
          WHERE ts.tutor_id = :tutor_id";

$params = [':tutor_id' => $tutor['id']];

if (!empty($status_filter)) {
    $query .= " AND ts.status = :status";
    $params[':status'] = $status_filter;
}

if (!empty($student_filter)) {
    $query .= " AND ts.student_id = :student_id";
    $params[':student_id'] = $student_filter;
}

$query .= " ORDER BY ts.session_date DESC, ts.session_time DESC";

$stmt = $db->prepare($query);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->execute();
$sessions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle session status update
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_session'])) {
    $session_id = $_POST['session_id'];
    $status = $_POST['status'];
    $notes = $_POST['notes'] ?? '';
    
    try {
        $query = "UPDATE tutor_sessions SET status = ?, notes = ? WHERE id = ? AND tutor_id = ?";
        $stmt = $db->prepare($query);
        $stmt->execute([$status, $notes, $session_id, $tutor['id']]);
        $message = "Session updated successfully!";
        
        // Refresh data
        $stmt->execute($params);
        $sessions = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        $error = "Error updating session: " . $e->getMessage();
    }
}

$page_title = "Tutoring Sessions";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-calendar me-2"></i>Tutoring Sessions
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

    <!-- Filters -->
    <div class="card mb-4">
        <div class="card-body">
            <form method="GET" class="row">
                <div class="col-md-4">
                    <label class="form-label">Filter by Status</label>
                    <select name="status" class="form-control">
                        <option value="">All Status</option>
                        <option value="Scheduled" <?php echo $status_filter == 'Scheduled' ? 'selected' : ''; ?>>Scheduled</option>
                        <option value="Completed" <?php echo $status_filter == 'Completed' ? 'selected' : ''; ?>>Completed</option>
                        <option value="Cancelled" <?php echo $status_filter == 'Cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Filter by Student</label>
                    <select name="student_id" class="form-control">
                        <option value="">All Students</option>
                        <?php foreach ($students as $student): ?>
                        <option value="<?php echo $student['id']; ?>" <?php echo $student_filter == $student['id'] ? 'selected' : ''; ?>>
                            <?php echo $student['full_name']; ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">&nbsp;</label>
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="fas fa-filter me-2"></i>Apply Filters
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Quick Action -->
    <div class="mb-3 text-end">
        <a href="schedule_session.php" class="btn btn-success">
            <i class="fas fa-plus-circle me-2"></i>Schedule New Session
        </a>
    </div>

    <!-- Sessions List -->
    <div class="card">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0">Tutoring Sessions</h5>
        </div>
        <div class="card-body">
            <?php if (count($sessions) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Time</th>
                                <th>Student</th>
                                <th>Topic</th>
                                <th>Duration</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($sessions as $session): ?>
                            <tr>
                                <td><?php echo date('M d, Y', strtotime($session['session_date'])); ?></td>
                                <td><?php echo date('h:i A', strtotime($session['session_time'])); ?></td>
                                <td>
                                    <strong><?php echo $session['student_name']; ?></strong>
                                    <br><small><?php echo $session['student_id']; ?></small>
                                </td>
                                <td><?php echo $session['topic'] ?: '-'; ?></td>
                                <td><?php echo $session['duration'] ? $session['duration'] . ' min' : '-'; ?></td>
                                <td>
                                    <span class="badge bg-<?php 
                                        echo $session['status'] == 'Completed' ? 'success' : 
                                            ($session['status'] == 'Scheduled' ? 'warning' : 'danger'); 
                                    ?>">
                                        <?php echo $session['status']; ?>
                                    </span>
                                </td>
                                <td>
                                    <button class="btn btn-sm btn-info" onclick="viewSession(<?php echo $session['id']; ?>)">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                    <?php if ($session['status'] == 'Scheduled'): ?>
                                    <button class="btn btn-sm btn-success" onclick="completeSession(<?php echo $session['id']; ?>)">
                                        <i class="fas fa-check"></i>
                                    </button>
                                    <button class="btn btn-sm btn-danger" onclick="cancelSession(<?php echo $session['id']; ?>)">
                                        <i class="fas fa-times"></i>
                                    </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-muted text-center py-4">No sessions found.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Session Details Modal -->
<div class="modal fade" id="sessionModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Session Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="sessionDetails">
                Loading...
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
function viewSession(id) {
    // Fetch session details via AJAX
    fetch('get_session.php?id=' + id)
        .then(response => response.json())
        .then(data => {
            let html = `
                <p><strong>Date:</strong> ${data.session_date}</p>
                <p><strong>Time:</strong> ${data.session_time}</p>
                <p><strong>Student:</strong> ${data.student_name}</p>
                <p><strong>Topic:</strong> ${data.topic || 'N/A'}</p>
                <p><strong>Duration:</strong> ${data.duration || 'N/A'} minutes</p>
                <p><strong>Status:</strong> ${data.status}</p>
                <p><strong>Notes:</strong> ${data.notes || 'No notes'}</p>
            `;
            document.getElementById('sessionDetails').innerHTML = html;
            new bootstrap.Modal(document.getElementById('sessionModal')).show();
        });
}

function completeSession(id) {
    if (confirm('Mark this session as completed?')) {
        window.location.href = 'update_session.php?id=' + id + '&status=Completed';
    }
}

function cancelSession(id) {
    if (confirm('Cancel this session?')) {
        window.location.href = 'update_session.php?id=' + id + '&status=Cancelled';
    }
}
</script>

<?php require_once '../includes/footer.php'; ?>