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

// Get classes and subjects for dropdowns
$classes_query = "SELECT DISTINCT c.id, c.class_name, c.section 
                  FROM classes c
                  JOIN subjects s ON c.id = s.class_id
                  WHERE s.teacher_id = :teacher_id
                  ORDER BY c.class_name, c.section";
$classes_stmt = $db->prepare($classes_query);
$classes_stmt->bindParam(':teacher_id', $teacher['id']);
$classes_stmt->execute();
$classes = $classes_stmt->fetchAll(PDO::FETCH_ASSOC);

$subjects_query = "SELECT id, subject_name, subject_code FROM subjects WHERE teacher_id = :teacher_id ORDER BY subject_name";
$subjects_stmt = $db->prepare($subjects_query);
$subjects_stmt->bindParam(':teacher_id', $teacher['id']);
$subjects_stmt->execute();
$subjects = $subjects_stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle exam creation
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['create_exam'])) {
        $exam_name = $_POST['exam_name'];
        $class_id = $_POST['class_id'];
        $subject_id = $_POST['subject_id'];
        $exam_date = $_POST['exam_date'];
        $total_marks = $_POST['total_marks'];
        $passing_marks = $_POST['passing_marks'];
        $academic_year = date('Y') . '-' . (date('Y') + 1);
        $semester = $_POST['semester'];
        
        try {
            $query = "INSERT INTO exams (exam_name, class_id, subject_id, exam_date, total_marks, 
                      passing_marks, academic_year, semester, created_by) 
                      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $db->prepare($query);
            $stmt->execute([$exam_name, $class_id, $subject_id, $exam_date, $total_marks, 
                           $passing_marks, $academic_year, $semester, $user_id]);
            $message = "Exam created successfully!";
        } catch (Exception $e) {
            $error = "Error creating exam: " . $e->getMessage();
        }
    } elseif (isset($_POST['delete_exam'])) {
        $exam_id = $_POST['exam_id'];
        try {
            $query = "DELETE FROM exams WHERE id = ? AND created_by = ?";
            $stmt = $db->prepare($query);
            $stmt->execute([$exam_id, $user_id]);
            $message = "Exam deleted successfully!";
        } catch (Exception $e) {
            $error = "Error deleting exam: " . $e->getMessage();
        }
    }
}

// Get all exams
$exams_query = "SELECT e.*, s.subject_name, c.class_name, c.section,
                (SELECT COUNT(*) FROM exam_results WHERE exam_id = e.id) as results_count
                FROM exams e
                JOIN subjects s ON e.subject_id = s.id
                JOIN classes c ON e.class_id = c.id
                WHERE e.created_by = :user_id
                ORDER BY e.exam_date DESC";
$exams_stmt = $db->prepare($exams_query);
$exams_stmt->bindParam(':user_id', $user_id);
$exams_stmt->execute();
$exams = $exams_stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Manage Exams";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-calendar-alt me-2"></i>Manage Exams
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

    <!-- Create Exam Button -->
    <div class="mb-3">
        <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#createExamModal">
            <i class="fas fa-plus-circle me-2"></i>Create New Exam
        </button>
    </div>

    <!-- Exams List -->
    <div class="card">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0">My Exams</h5>
        </div>
        <div class="card-body">
            <?php if (count($exams) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Exam Name</th>
                                <th>Class</th>
                                <th>Subject</th>
                                <th>Date</th>
                                <th>Marks</th>
                                <th>Passing</th>
                                <th>Results</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($exams as $exam): ?>
                            <tr>
                                <td><strong><?php echo $exam['exam_name']; ?></strong></td>
                                <td><?php echo $exam['class_name'] . ' ' . $exam['section']; ?></td>
                                <td><?php echo $exam['subject_name']; ?></td>
                                <td><?php echo date('M d, Y', strtotime($exam['exam_date'])); ?></td>
                                <td><?php echo $exam['total_marks']; ?></td>
                                <td><?php echo $exam['passing_marks']; ?></td>
                                <td>
                                    <span class="badge bg-<?php echo $exam['results_count'] > 0 ? 'success' : 'warning'; ?>">
                                        <?php echo $exam['results_count']; ?> students
                                    </span>
                                </td>
                                <td>
                                    <a href="add_result.php?exam_id=<?php echo $exam['id']; ?>" class="btn btn-sm btn-success" title="Add Results">
                                        <i class="fas fa-plus-circle"></i>
                                    </a>
                                    <a href="view_results.php?exam_id=<?php echo $exam['id']; ?>" class="btn btn-sm btn-info" title="View Results">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <form method="POST" style="display: inline;" onsubmit="return confirm('Delete this exam?');">
                                        <input type="hidden" name="exam_id" value="<?php echo $exam['id']; ?>">
                                        <button type="submit" name="delete_exam" class="btn btn-sm btn-danger" title="Delete">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-muted text-center py-4">No exams created yet.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Create Exam Modal -->
<div class="modal fade" id="createExamModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Create New Exam</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="create_exam" value="1">
                    
                    <div class="mb-3">
                        <label class="form-label">Exam Name</label>
                        <input type="text" class="form-control" name="exam_name" required 
                               placeholder="e.g., Midterm Exam, Final Exam">
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Class</label>
                        <select class="form-control" name="class_id" required>
                            <option value="">Select Class</option>
                            <?php foreach ($classes as $class): ?>
                            <option value="<?php echo $class['id']; ?>">
                                <?php echo $class['class_name'] . ' ' . $class['section']; ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Subject</label>
                        <select class="form-control" name="subject_id" required>
                            <option value="">Select Subject</option>
                            <?php foreach ($subjects as $subject): ?>
                            <option value="<?php echo $subject['id']; ?>">
                                <?php echo $subject['subject_name']; ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Exam Date</label>
                        <input type="date" class="form-control" name="exam_date" required 
                               value="<?php echo date('Y-m-d'); ?>">
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Total Marks</label>
                            <input type="number" class="form-control" name="total_marks" required min="1" value="100">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Passing Marks</label>
                            <input type="number" class="form-control" name="passing_marks" required min="0" value="40">
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Semester</label>
                        <select class="form-control" name="semester">
                            <option value="1">Semester 1</option>
                            <option value="2">Semester 2</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create Exam</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>