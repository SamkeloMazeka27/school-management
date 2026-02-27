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

// Get student ID from URL if pre-selected
$pre_selected_student = isset($_GET['student_id']) ? $_GET['student_id'] : '';

// Get all assigned students for dropdown
$students_query = "SELECT s.id, s.student_id, u.full_name 
                   FROM tutor_assignments ta
                   JOIN students s ON ta.student_id = s.id
                   JOIN users u ON s.user_id = u.id
                   WHERE ta.tutor_id = :tutor_id AND ta.status = 'Active'
                   ORDER BY u.full_name";
$students_stmt = $db->prepare($students_query);
$students_stmt->bindParam(':tutor_id', $tutor['id']);
$students_stmt->execute();
$students = $students_stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle form submission
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $student_id = $_POST['student_id'];
    $session_date = $_POST['session_date'];
    $session_time = $_POST['session_time'];
    $duration = $_POST['duration'];
    $topic = $_POST['topic'];
    $notes = $_POST['notes'];
    
    // Validation
    if (empty($student_id) || empty($session_date) || empty($session_time)) {
        $error = "Please fill in all required fields.";
    } else {
        try {
            // Check for scheduling conflicts
            $check_query = "SELECT COUNT(*) as count FROM tutor_sessions 
                           WHERE tutor_id = :tutor_id 
                           AND session_date = :session_date 
                           AND session_time = :session_time 
                           AND status = 'Scheduled'";
            $check_stmt = $db->prepare($check_query);
            $check_stmt->bindParam(':tutor_id', $tutor['id']);
            $check_stmt->bindParam(':session_date', $session_date);
            $check_stmt->bindParam(':session_time', $session_time);
            $check_stmt->execute();
            $conflict = $check_stmt->fetch(PDO::FETCH_ASSOC)['count'];
            
            if ($conflict > 0) {
                $error = "You already have a session scheduled at this time.";
            } else {
                $query = "INSERT INTO tutor_sessions (tutor_id, student_id, session_date, session_time, duration, topic, notes, status) 
                          VALUES (:tutor_id, :student_id, :session_date, :session_time, :duration, :topic, :notes, 'Scheduled')";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':tutor_id', $tutor['id']);
                $stmt->bindParam(':student_id', $student_id);
                $stmt->bindParam(':session_date', $session_date);
                $stmt->bindParam(':session_time', $session_time);
                $stmt->bindParam(':duration', $duration);
                $stmt->bindParam(':topic', $topic);
                $stmt->bindParam(':notes', $notes);
                $stmt->execute();
                
                $message = "Session scheduled successfully!";
                
                // Clear form
                $pre_selected_student = '';
            }
        } catch (Exception $e) {
            $error = "Error scheduling session: " . $e->getMessage();
        }
    }
}

$page_title = "Schedule Session";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-calendar-plus me-2"></i>Schedule Tutoring Session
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

    <div class="row">
        <div class="col-md-8 mx-auto">
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0">Session Details</h5>
                </div>
                <div class="card-body">
                    <form method="POST" id="scheduleForm">
                        <div class="mb-3">
                            <label class="form-label">Select Student *</label>
                            <select name="student_id" class="form-control" required <?php echo count($students) == 0 ? 'disabled' : ''; ?>>
                                <option value="">-- Choose a student --</option>
                                <?php foreach ($students as $student): ?>
                                <option value="<?php echo $student['id']; ?>" 
                                        <?php echo $pre_selected_student == $student['id'] ? 'selected' : ''; ?>>
                                    <?php echo $student['full_name']; ?> (<?php echo $student['student_id']; ?>)
                                </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (count($students) == 0): ?>
                                <small class="text-danger">No active students assigned to you.</small>
                            <?php endif; ?>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Session Date *</label>
                                <input type="date" name="session_date" class="form-control" 
                                       min="<?php echo date('Y-m-d'); ?>" 
                                       value="<?php echo date('Y-m-d', strtotime('+1 day')); ?>" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Session Time *</label>
                                <input type="time" name="session_time" class="form-control" 
                                       value="15:00" required>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Duration (minutes)</label>
                                <select name="duration" class="form-control">
                                    <option value="30">30 minutes</option>
                                    <option value="60" selected>60 minutes</option>
                                    <option value="90">90 minutes</option>
                                    <option value="120">120 minutes</option>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Topic/Subject</label>
                                <input type="text" name="topic" class="form-control" 
                                       placeholder="e.g., Algebra, Essay Writing">
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Additional Notes</label>
                            <textarea name="notes" class="form-control" rows="4" 
                                      placeholder="Any specific topics or materials to cover..."></textarea>
                        </div>
                        
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            Please ensure the student is available at the selected time. You can check their schedule in the student profile.
                        </div>
                        
                        <div class="text-center">
                            <button type="submit" class="btn btn-success" <?php echo count($students) == 0 ? 'disabled' : ''; ?>>
                                <i class="fas fa-calendar-check me-2"></i>Schedule Session
                            </button>
                            <a href="dashboard.php" class="btn btn-secondary">Cancel</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>