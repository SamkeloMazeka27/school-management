<?php
require_once '../config/database.php';
require_once '../includes/header.php';
require_once '../includes/functions.php';

checkRole(['parent']);

$database = new Database();
$db = $database->getConnection();

// Get parent information
$user_id = $_SESSION['user_id'];
$query = "SELECT p.*, u.full_name as parent_name 
          FROM parents p 
          JOIN users u ON p.user_id = u.id 
          WHERE p.user_id = :user_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$parent = $stmt->fetch(PDO::FETCH_ASSOC);

// Get student ID from URL
$student_id = isset($_GET['student_id']) ? $_GET['student_id'] : 0;

// Verify this student belongs to the parent
$query = "SELECT s.*, u.full_name, u.email,
          c.class_name
          FROM students s
          JOIN users u ON s.user_id = u.id
          LEFT JOIN classes c ON s.class_id = c.id
          WHERE s.id = :student_id AND (s.parent_id = :parent_id OR s.id = :parent_child_id)";
$stmt = $db->prepare($query);
$stmt->bindParam(':student_id', $student_id);
$stmt->bindParam(':parent_id', $parent['id']);
$stmt->bindParam(':parent_child_id', $parent['child_id']);
$stmt->execute();
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    header('Location: dashboard.php');
    exit();
}

// Get teachers for this student
$query = "SELECT DISTINCT t.id, t.teacher_id, u2.full_name as teacher_name,
          sub.subject_name, sub.subject_code
          FROM teachers t
          JOIN users u2 ON t.user_id = u2.id
          JOIN subjects sub ON t.id = sub.teacher_id
          JOIN student_subjects ss ON sub.id = ss.subject_id
          WHERE ss.student_id = :student_id
          ORDER BY sub.subject_name";
$stmt = $db->prepare($query);
$stmt->bindParam(':student_id', $student_id);
$stmt->execute();
$teachers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get message history
$query = "SELECT pm.*, 
          CASE 
              WHEN pm.parent_id IS NOT NULL THEN 'You' 
              ELSE u3.full_name 
          END as sender_display,
          CASE 
              WHEN pm.parent_id IS NOT NULL THEN 'parent' 
              ELSE 'teacher' 
          END as sender_type
          FROM parent_messages pm
          LEFT JOIN teachers t ON pm.teacher_id = t.id
          LEFT JOIN users u3 ON t.user_id = u3.id
          WHERE pm.student_id = :student_id
          ORDER BY pm.created_at DESC
          LIMIT 20";
$stmt = $db->prepare($query);
$stmt->bindParam(':student_id', $student_id);
$stmt->execute();
$messages = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Mark messages as read
$query = "UPDATE parent_messages SET is_read = 1 
          WHERE student_id = :student_id AND parent_id = :parent_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':student_id', $student_id);
$stmt->bindParam(':parent_id', $parent['id']);
$stmt->execute();

$page_title = "Contact Teachers - " . $student['full_name'];
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-envelope me-2"></i>Contact Teachers - <?php echo $student['full_name']; ?>
        </h2>
        <div class="user-info">
            <span>Welcome, <?php echo $_SESSION['full_name']; ?></span>
            <div class="avatar">
                <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
            </div>
        </div>
    </div>

    <!-- Student Info Bar -->
    <div class="card mb-4">
        <div class="card-body">
            <div class="row">
                <div class="col-md-2 text-center">
                    <div class="student-avatar-small">
                        <?php echo strtoupper(substr($student['full_name'], 0, 2)); ?>
                    </div>
                </div>
                <div class="col-md-10">
                    <h5><?php echo $student['full_name']; ?></h5>
                    <div class="row">
                        <div class="col-md-3">
                            <small class="text-muted">Student ID:</small><br>
                            <strong><?php echo $student['student_id']; ?></strong>
                        </div>
                        <div class="col-md-3">
                            <small class="text-muted">Class:</small><br>
                            <strong><?php echo $student['class_name'] ?? $student['course_name'] ?? 'Not assigned'; ?></strong>
                        </div>
                        <div class="col-md-3">
                            <small class="text-muted">Year Level:</small><br>
                            <strong><?php echo $student['year_level'] ?? 'Not specified'; ?></strong>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <!-- Teachers List -->
        <div class="col-md-4">
            <div class="card mb-4">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0"><i class="fas fa-chalkboard-teacher me-2"></i>Subject Teachers</h5>
                </div>
                <div class="card-body">
                    <?php if (count($teachers) > 0): ?>
                        <div class="list-group">
                            <?php foreach ($teachers as $teacher): ?>
                            <button class="list-group-item list-group-item-action teacher-item" 
                                    onclick="selectTeacher(<?php echo $teacher['id']; ?>, '<?php echo $teacher['teacher_name']; ?>')">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <strong><?php echo $teacher['teacher_name']; ?></strong>
                                        <br>
                                        <small class="text-muted"><?php echo $teacher['subject_name']; ?></small>
                                    </div>
                                    <i class="fas fa-chevron-right text-primary"></i>
                                </div>
                            </button>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-muted">No teachers assigned to this student.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Message Area -->
        <div class="col-md-8">
            <!-- Compose Message -->
            <div class="card mb-4">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0"><i class="fas fa-edit me-2"></i>Compose Message</h5>
                </div>
                <div class="card-body">
                    <form action="send_message.php" method="POST" id="messageForm">
                        <input type="hidden" name="student_id" value="<?php echo $student_id; ?>">
                        <input type="hidden" name="teacher_id" id="selectedTeacherId" required>
                        
                        <div class="mb-3">
                            <label class="form-label">To:</label>
                            <input type="text" class="form-control" id="selectedTeacherName" readonly placeholder="Select a teacher from the list">
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Subject</label>
                            <input type="text" class="form-control" name="subject" required>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Message</label>
                            <textarea class="form-control" name="message" rows="5" required></textarea>
                        </div>
                        
                        <button type="submit" class="btn btn-primary" id="sendBtn" disabled>
                            <i class="fas fa-paper-plane me-2"></i>Send Message
                        </button>
                    </form>
                </div>
            </div>

            <!-- Message History -->
            <?php if (count($messages) > 0): ?>
            <div class="card">
                <div class="card-header bg-info text-white">
                    <h5 class="mb-0"><i class="fas fa-history me-2"></i>Recent Conversations</h5>
                </div>
                <div class="card-body message-history" style="max-height: 400px; overflow-y: auto;">
                    <?php foreach ($messages as $msg): ?>
                    <div class="message-bubble <?php echo $msg['sender_type'] == 'parent' ? 'parent-message' : 'teacher-message'; ?> mb-3">
                        <div class="message-header">
                            <strong><?php echo $msg['sender_display']; ?></strong>
                            <small class="text-muted"><?php echo date('M d, Y h:i A', strtotime($msg['created_at'])); ?></small>
                        </div>
                        <div class="message-subject mt-1">
                            <strong>Subject:</strong> <?php echo $msg['subject']; ?>
                        </div>
                        <div class="message-body mt-2">
                            <?php echo nl2br($msg['message']); ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
function selectTeacher(teacherId, teacherName) {
    document.getElementById('selectedTeacherId').value = teacherId;
    document.getElementById('selectedTeacherName').value = teacherName;
    document.getElementById('sendBtn').disabled = false;
    
    // Highlight selected teacher
    document.querySelectorAll('.teacher-item').forEach(item => {
        item.classList.remove('active');
    });
    event.currentTarget.classList.add('active');
}

// Form validation
document.getElementById('messageForm').addEventListener('submit', function(e) {
    const teacherId = document.getElementById('selectedTeacherId').value;
    if (!teacherId) {
        e.preventDefault();
        alert('Please select a teacher from the list!');
    }
});
</script>

<style>
.student-avatar-small {
    width: 60px;
    height: 60px;
    border-radius: 50%;
    background: linear-gradient(135deg, #36b9cc 0%, #1a8a9c 100%);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 24px;
    font-weight: bold;
    margin: 0 auto;
}

.teacher-item {
    cursor: pointer;
    transition: all 0.3s;
}

.teacher-item:hover {
    background-color: #e8f4fd;
    transform: translateX(5px);
}

.teacher-item.active {
    background-color: var(--primary-color);
    color: white;
}

.teacher-item.active .text-muted {
    color: rgba(255,255,255,0.8) !important;
}

.message-history {
    background-color: #f8f9fc;
    border-radius: 10px;
    padding: 15px;
}

.message-bubble {
    padding: 12px;
    border-radius: 10px;
    max-width: 80%;
}

.parent-message {
    background-color: #e3f2fd;
    margin-left: auto;
    border-bottom-right-radius: 0;
}

.teacher-message {
    background-color: #ffffff;
    margin-right: auto;
    border-bottom-left-radius: 0;
    border: 1px solid #e0e0e0;
}

.message-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: 0.9rem;
}

.message-subject {
    font-size: 0.95rem;
    color: #555;
}

.message-body {
    font-size: 0.95rem;
    line-height: 1.5;
}

#sendBtn:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}
</style>

<?php require_once '../includes/footer.php'; ?>