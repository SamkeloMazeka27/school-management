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

// Get classes for this teacher
$classes_query = "SELECT DISTINCT c.id, c.class_name, c.section 
                  FROM classes c
                  JOIN subjects s ON c.id = s.class_id
                  WHERE s.teacher_id = :teacher_id
                  ORDER BY c.class_name, c.section";
$classes_stmt = $db->prepare($classes_query);
$classes_stmt->bindParam(':teacher_id', $teacher['id']);
$classes_stmt->execute();
$classes = $classes_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get subjects for this teacher
$subjects_query = "SELECT id, subject_name, subject_code FROM subjects WHERE teacher_id = :teacher_id ORDER BY subject_name";
$subjects_stmt = $db->prepare($subjects_query);
$subjects_stmt->bindParam(':teacher_id', $teacher['id']);
$subjects_stmt->execute();
$subjects = $subjects_stmt->fetchAll(PDO::FETCH_ASSOC);

$selected_class = isset($_GET['class_id']) ? $_GET['class_id'] : '';
$selected_subject = isset($_GET['subject_id']) ? $_GET['subject_id'] : '';
$attendance_date = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d');

$students = [];
$message = '';
$error = '';

// Handle attendance submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_attendance'])) {
    $class_id = $_POST['class_id'];
    $subject_id = $_POST['subject_id'];
    $date = $_POST['date'];
    $student_ids = $_POST['student_id'] ?? [];
    $statuses = $_POST['status'] ?? [];
    
    try {
        $db->beginTransaction();
        
        // Delete existing attendance for this class/subject/date
        $delete = $db->prepare("DELETE FROM attendance WHERE class_id = ? AND subject_id = ? AND date = ?");
        $delete->execute([$class_id, $subject_id, $date]);
        
        // Insert new attendance records
        $insert = $db->prepare("INSERT INTO attendance (student_id, class_id, subject_id, date, status, remarks, marked_by) 
                                VALUES (?, ?, ?, ?, ?, ?, ?)");
        
        foreach ($student_ids as $index => $student_id) {
            if (!empty($student_id) && isset($statuses[$index])) {
                $remarks = $_POST['remarks'][$index] ?? '';
                $insert->execute([$student_id, $class_id, $subject_id, $date, $statuses[$index], $remarks, $user_id]);
            }
        }
        
        $db->commit();
        $message = "Attendance saved successfully!";
    } catch (Exception $e) {
        $db->rollBack();
        $error = "Error saving attendance: " . $e->getMessage();
    }
}

// Load students for selected class
if (!empty($selected_class) && !empty($selected_subject)) {
    $query = "SELECT s.id, s.student_id, u.full_name 
              FROM students s
              JOIN users u ON s.user_id = u.id
              JOIN student_subjects ss ON s.id = ss.student_id
              WHERE ss.subject_id = :subject_id
              ORDER BY u.full_name";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':subject_id', $selected_subject);
    $stmt->execute();
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get existing attendance for this date
    if (!empty($students)) {
        $attendance_query = "SELECT student_id, status, remarks FROM attendance 
                            WHERE class_id = ? AND subject_id = ? AND date = ?";
        $attendance_stmt = $db->prepare($attendance_query);
        $attendance_stmt->execute([$selected_class, $selected_subject, $attendance_date]);
        $existing_attendance = [];
        while ($row = $attendance_stmt->fetch(PDO::FETCH_ASSOC)) {
            $existing_attendance[$row['student_id']] = $row;
        }
    }
}

$page_title = "Mark Attendance";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-check-circle me-2"></i>Mark Attendance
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

    <!-- Selection Form -->
    <div class="card mb-4">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0">Select Class and Subject</h5>
        </div>
        <div class="card-body">
            <form method="GET" class="row">
                <div class="col-md-4">
                    <label class="form-label">Class</label>
                    <select name="class_id" class="form-control" required>
                        <option value="">Select Class</option>
                        <?php foreach ($classes as $class): ?>
                        <option value="<?php echo $class['id']; ?>" <?php echo $selected_class == $class['id'] ? 'selected' : ''; ?>>
                            <?php echo $class['class_name'] . ' ' . $class['section']; ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Subject</label>
                    <select name="subject_id" class="form-control" required>
                        <option value="">Select Subject</option>
                        <?php foreach ($subjects as $subject): ?>
                        <option value="<?php echo $subject['id']; ?>" <?php echo $selected_subject == $subject['id'] ? 'selected' : ''; ?>>
                            <?php echo $subject['subject_name']; ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Date</label>
                    <input type="date" name="date" class="form-control" value="<?php echo $attendance_date; ?>" required>
                </div>
                <div class="col-md-12 mt-3">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-search me-2"></i>Load Students
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Attendance Form -->
    <?php if (!empty($students)): ?>
    <div class="card">
        <div class="card-header bg-success text-white">
            <h5 class="mb-0">Mark Attendance for <?php echo date('F d, Y', strtotime($attendance_date)); ?></h5>
        </div>
        <div class="card-body">
            <form method="POST" id="attendanceForm">
                <input type="hidden" name="class_id" value="<?php echo $selected_class; ?>">
                <input type="hidden" name="subject_id" value="<?php echo $selected_subject; ?>">
                <input type="hidden" name="date" value="<?php echo $attendance_date; ?>">
                <input type="hidden" name="save_attendance" value="1">
                
                <div class="table-responsive">
                    <table class="table table-bordered">
                        <thead class="bg-light">
                            <tr>
                                <th>#</th>
                                <th>Student ID</th>
                                <th>Student Name</th>
                                <th>Status</th>
                                <th>Remarks</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($students as $index => $student): 
                                $existing = $existing_attendance[$student['id']] ?? null;
                            ?>
                            <tr>
                                <td><?php echo $index + 1; ?></td>
                                <td><?php echo $student['student_id']; ?></td>
                                <td><?php echo $student['full_name']; ?></td>
                                <td>
                                    <input type="hidden" name="student_id[]" value="<?php echo $student['id']; ?>">
                                    <select name="status[]" class="form-control status-select" style="width: 120px;">
                                        <option value="Present" <?php echo ($existing && $existing['status'] == 'Present') ? 'selected' : ''; ?>>Present</option>
                                        <option value="Absent" <?php echo ($existing && $existing['status'] == 'Absent') ? 'selected' : ''; ?>>Absent</option>
                                        <option value="Late" <?php echo ($existing && $existing['status'] == 'Late') ? 'selected' : ''; ?>>Late</option>
                                    </select>
                                </td>
                                <td>
                                    <input type="text" name="remarks[]" class="form-control" 
                                           value="<?php echo $existing['remarks'] ?? ''; ?>" placeholder="Optional remarks">
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <div class="row mt-3">
                    <div class="col-md-6">
                        <button type="button" class="btn btn-secondary" onclick="markAll('Present')">
                            <i class="fas fa-check-circle me-2"></i>Mark All Present
                        </button>
                        <button type="button" class="btn btn-warning" onclick="markAll('Late')">
                            <i class="fas fa-clock me-2"></i>Mark All Late
                        </button>
                        <button type="button" class="btn btn-danger" onclick="markAll('Absent')">
                            <i class="fas fa-times-circle me-2"></i>Mark All Absent
                        </button>
                    </div>
                    <div class="col-md-6 text-end">
                        <button type="submit" class="btn btn-success">
                            <i class="fas fa-save me-2"></i>Save Attendance
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <script>
    function markAll(status) {
        const selects = document.querySelectorAll('.status-select');
        selects.forEach(select => {
            select.value = status;
        });
    }
    </script>
    <?php elseif ($selected_class && $selected_subject): ?>
        <div class="alert alert-warning">
            <i class="fas fa-exclamation-triangle me-2"></i>
            No students found for this class and subject.
        </div>
    <?php endif; ?>
</div>

<?php require_once '../includes/footer.php'; ?>