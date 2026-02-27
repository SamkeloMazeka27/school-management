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

// Get subjects taught by this teacher
$subjects_query = "SELECT id, subject_name, subject_code FROM subjects WHERE teacher_id = :teacher_id ORDER BY subject_name";
$subjects_stmt = $db->prepare($subjects_query);
$subjects_stmt->bindParam(':teacher_id', $teacher['id']);
$subjects_stmt->execute();
$subjects = $subjects_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get exams created by this teacher
$exams_query = "SELECT e.*, s.subject_name, c.class_name, c.section
                FROM exams e
                JOIN subjects s ON e.subject_id = s.id
                JOIN classes c ON e.class_id = c.id
                WHERE e.created_by = :user_id
                ORDER BY e.exam_date DESC";
$exams_stmt = $db->prepare($exams_query);
$exams_stmt->bindParam(':user_id', $user_id);
$exams_stmt->execute();
$exams = $exams_stmt->fetchAll(PDO::FETCH_ASSOC);

$selected_exam = isset($_GET['exam_id']) ? $_GET['exam_id'] : '';
$students = [];
$results_data = [];
$message = '';
$error = '';

// Handle result submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_results'])) {
    $exam_id = $_POST['exam_id'];
    $student_ids = $_POST['student_id'] ?? [];
    $marks = $_POST['marks'] ?? [];
    $remarks = $_POST['remarks'] ?? [];
    
    try {
        $db->beginTransaction();
        
        // Get exam details for grade calculation
        $exam_query = "SELECT * FROM exams WHERE id = ?";
        $exam_stmt = $db->prepare($exam_query);
        $exam_stmt->execute([$exam_id]);
        $exam = $exam_stmt->fetch(PDO::FETCH_ASSOC);
        
        // Delete existing results for this exam
        $delete = $db->prepare("DELETE FROM exam_results WHERE exam_id = ?");
        $delete->execute([$exam_id]);
        
        // Insert new results
        $insert = $db->prepare("INSERT INTO exam_results (exam_id, student_id, marks_obtained, grade, remarks, entered_by) 
                                VALUES (?, ?, ?, ?, ?, ?)");
        
        foreach ($student_ids as $index => $student_id) {
            if (!empty($student_id) && isset($marks[$index]) && $marks[$index] !== '') {
                $mark = floatval($marks[$index]);
                $percentage = ($mark / $exam['total_marks']) * 100;
                $grade = calculateGrade($percentage);
                
                $remark = $remarks[$index] ?? '';
                $insert->execute([$exam_id, $student_id, $mark, $grade, $remark, $user_id]);
            }
        }
        
        $db->commit();
        $message = "Results saved successfully!";
        
        // Refresh data
        $exams_stmt->execute();
        $exams = $exams_stmt->fetchAll(PDO::FETCH_ASSOC);
        
    } catch (Exception $e) {
        $db->rollBack();
        $error = "Error saving results: " . $e->getMessage();
    }
}

// Load students for selected exam
if (!empty($selected_exam)) {
    // Get exam details
    $exam_details_query = "SELECT e.*, s.subject_name, c.class_name, c.section 
                           FROM exams e
                           JOIN subjects s ON e.subject_id = s.id
                           JOIN classes c ON e.class_id = c.id
                           WHERE e.id = ?";
    $exam_details_stmt = $db->prepare($exam_details_query);
    $exam_details_stmt->execute([$selected_exam]);
    $exam_details = $exam_details_stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($exam_details) {
        // Get students enrolled in this subject
        $students_query = "SELECT s.id, s.student_id, u.full_name 
                          FROM students s
                          JOIN users u ON s.user_id = u.id
                          JOIN student_subjects ss ON s.id = ss.student_id
                          WHERE ss.subject_id = :subject_id
                          ORDER BY u.full_name";
        $students_stmt = $db->prepare($students_query);
        $students_stmt->bindParam(':subject_id', $exam_details['subject_id']);
        $students_stmt->execute();
        $students = $students_stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get existing results
        if (!empty($students)) {
            $results_query = "SELECT student_id, marks_obtained, grade, remarks FROM exam_results WHERE exam_id = ?";
            $results_stmt = $db->prepare($results_query);
            $results_stmt->execute([$selected_exam]);
            while ($row = $results_stmt->fetch(PDO::FETCH_ASSOC)) {
                $results_data[$row['student_id']] = $row;
            }
        }
    }
}

$page_title = "Add Results";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-edit me-2"></i>Add Exam Results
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

    <!-- Exam Selection -->
    <div class="card mb-4">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0">Select Exam</h5>
        </div>
        <div class="card-body">
            <form method="GET" class="row">
                <div class="col-md-10">
                    <select name="exam_id" class="form-control" required>
                        <option value="">-- Select an exam --</option>
                        <?php foreach ($exams as $exam): ?>
                        <option value="<?php echo $exam['id']; ?>" <?php echo $selected_exam == $exam['id'] ? 'selected' : ''; ?>>
                            <?php echo $exam['exam_name']; ?> - <?php echo $exam['subject_name']; ?> 
                            (<?php echo $exam['class_name'] . ' ' . $exam['section']; ?>) - 
                            <?php echo date('M d, Y', strtotime($exam['exam_date'])); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="fas fa-search me-2"></i>Load
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Create New Exam Button -->
    <div class="mb-3 text-end">
        <a href="create_exam.php" class="btn btn-success">
            <i class="fas fa-plus-circle me-2"></i>Create New Exam
        </a>
    </div>

    <!-- Results Entry Form -->
    <?php if (!empty($selected_exam) && isset($exam_details)): ?>
    <div class="card">
        <div class="card-header bg-success text-white">
            <h5 class="mb-0">
                <?php echo $exam_details['exam_name']; ?> - 
                <?php echo $exam_details['subject_name']; ?> 
                (Total Marks: <?php echo $exam_details['total_marks']; ?>)
            </h5>
        </div>
        <div class="card-body">
            <?php if (count($students) > 0): ?>
            <form method="POST" id="resultsForm">
                <input type="hidden" name="exam_id" value="<?php echo $selected_exam; ?>">
                <input type="hidden" name="save_results" value="1">
                
                <div class="table-responsive">
                    <table class="table table-bordered">
                        <thead class="bg-light">
                            <tr>
                                <th>#</th>
                                <th>Student ID</th>
                                <th>Student Name</th>
                                <th>Marks Obtained (Max: <?php echo $exam_details['total_marks']; ?>)</th>
                                <th>Grade</th>
                                <th>Remarks</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($students as $index => $student): 
                                $existing = $results_data[$student['id']] ?? null;
                            ?>
                            <tr>
                                <td><?php echo $index + 1; ?></td>
                                <td><?php echo $student['student_id']; ?></td>
                                <td><?php echo $student['full_name']; ?></td>
                                <td>
                                    <input type="hidden" name="student_id[]" value="<?php echo $student['id']; ?>">
                                    <input type="number" name="marks[]" class="form-control marks-input" 
                                           value="<?php echo $existing['marks_obtained'] ?? ''; ?>" 
                                           min="0" max="<?php echo $exam_details['total_marks']; ?>" 
                                           step="0.01" required
                                           onchange="updateGrade(this, <?php echo $exam_details['total_marks']; ?>)">
                                </td>
                                <td>
                                    <span class="grade-badge badge bg-secondary" id="grade_<?php echo $index; ?>">
                                        <?php echo $existing['grade'] ?? '—'; ?>
                                    </span>
                                </td>
                                <td>
                                    <input type="text" name="remarks[]" class="form-control" 
                                           value="<?php echo $existing['remarks'] ?? ''; ?>" 
                                           placeholder="Optional">
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <div class="row mt-3">
                    <div class="col-md-12 text-end">
                        <button type="submit" class="btn btn-success">
                            <i class="fas fa-save me-2"></i>Save Results
                        </button>
                    </div>
                </div>
            </form>
            <?php else: ?>
                <p class="text-muted">No students enrolled in this subject.</p>
            <?php endif; ?>
        </div>
    </div>

    <script>
    function updateGrade(input, totalMarks) {
        const row = input.closest('tr');
        const gradeSpan = row.querySelector('.grade-badge');
        const marks = parseFloat(input.value) || 0;
        
        if (marks === 0) {
            gradeSpan.textContent = '—';
            gradeSpan.className = 'grade-badge badge bg-secondary';
            return;
        }
        
        const percentage = (marks / totalMarks) * 100;
        let grade = '';
        let color = '';
        
        if (percentage >= 90) { grade = 'A+'; color = 'success'; }
        else if (percentage >= 80) { grade = 'A'; color = 'success'; }
        else if (percentage >= 70) { grade = 'B+'; color = 'info'; }
        else if (percentage >= 60) { grade = 'B'; color = 'info'; }
        else if (percentage >= 50) { grade = 'C'; color = 'warning'; }
        else if (percentage >= 40) { grade = 'D'; color = 'warning'; }
        else { grade = 'F'; color = 'danger'; }
        
        gradeSpan.textContent = grade;
        gradeSpan.className = 'grade-badge badge bg-' + color;
    }
    </script>
    <?php endif; ?>
</div>

<?php require_once '../includes/footer.php'; ?>