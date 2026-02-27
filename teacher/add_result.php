<?php
require_once '../config/database.php';
require_once '../includes/header.php';

checkRole(['teacher', 'admin']);

$database = new Database();
$db = $database->getConnection();

$message = '';
$error = '';

// Get teacher's information
$user_id = $_SESSION['user_id'];
$query = "SELECT * FROM teachers WHERE user_id = :user_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$teacher = $stmt->fetch(PDO::FETCH_ASSOC);

// Get classes taught by this teacher
$query = "SELECT c.* FROM classes c 
          WHERE c.teacher_id = :teacher_id 
          ORDER BY c.class_name, c.section";
$stmt = $db->prepare($query);
$stmt->bindParam(':teacher_id', $teacher['id']);
$stmt->execute();
$classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get subjects taught by this teacher
$query = "SELECT s.* FROM subjects s 
          WHERE s.teacher_id = :teacher_id 
          ORDER BY s.subject_name";
$stmt = $db->prepare($query);
$stmt->bindParam(':teacher_id', $teacher['id']);
$stmt->execute();
$subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle exam creation and result submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        if ($_POST['action'] == 'create_exam') {
            // Create new exam
            $exam_name = $_POST['exam_name'];
            $class_id = $_POST['class_id'];
            $subject_id = $_POST['subject_id'];
            $exam_date = $_POST['exam_date'];
            $total_marks = $_POST['total_marks'];
            $passing_marks = $_POST['passing_marks'];
            $academic_year = date('Y') . '-' . (date('Y') + 1);
            $semester = $_POST['semester'];

            try {
                $query = "INSERT INTO exams (exam_name, class_id, subject_id, exam_date, 
                          total_marks, passing_marks, academic_year, semester, created_by) 
                          VALUES (:exam_name, :class_id, :subject_id, :exam_date, 
                          :total_marks, :passing_marks, :academic_year, :semester, :created_by)";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':exam_name', $exam_name);
                $stmt->bindParam(':class_id', $class_id);
                $stmt->bindParam(':subject_id', $subject_id);
                $stmt->bindParam(':exam_date', $exam_date);
                $stmt->bindParam(':total_marks', $total_marks);
                $stmt->bindParam(':passing_marks', $passing_marks);
                $stmt->bindParam(':academic_year', $academic_year);
                $stmt->bindParam(':semester', $semester);
                $stmt->bindParam(':created_by', $user_id);
                $stmt->execute();
                
                $message = "Exam created successfully! Now you can add results.";
            } catch (Exception $e) {
                $error = "Error creating exam: " . $e->getMessage();
            }
        }
        elseif ($_POST['action'] == 'add_results') {
            // Add results for multiple students
            $exam_id = $_POST['exam_id'];
            $student_ids = $_POST['student_id'];
            $marks_obtained = $_POST['marks_obtained'];
            
            try {
                $db->beginTransaction();
                
                foreach ($student_ids as $index => $student_id) {
                    if (!empty($marks_obtained[$index])) {
                        // Calculate grade based on marks
                        $marks = $marks_obtained[$index];
                        $exam_data = $db->prepare("SELECT total_marks FROM exams WHERE id = ?");
                        $exam_data->execute([$exam_id]);
                        $total = $exam_data->fetchColumn();
                        
                        $percentage = ($marks / $total) * 100;
                        if ($percentage >= 90) $grade = 'A+';
                        elseif ($percentage >= 80) $grade = 'A';
                        elseif ($percentage >= 70) $grade = 'B+';
                        elseif ($percentage >= 60) $grade = 'B';
                        elseif ($percentage >= 50) $grade = 'C';
                        elseif ($percentage >= 40) $grade = 'D';
                        else $grade = 'F';
                        
                        // Check if result already exists
                        $check = $db->prepare("SELECT id FROM exam_results WHERE exam_id = ? AND student_id = ?");
                        $check->execute([$exam_id, $student_id]);
                        
                        if ($check->rowCount() > 0) {
                            // Update existing result
                            $query = "UPDATE exam_results SET marks_obtained = ?, grade = ?, 
                                      entered_by = ? WHERE exam_id = ? AND student_id = ?";
                            $stmt = $db->prepare($query);
                            $stmt->execute([$marks, $grade, $user_id, $exam_id, $student_id]);
                        } else {
                            // Insert new result
                            $query = "INSERT INTO exam_results (exam_id, student_id, marks_obtained, grade, entered_by) 
                                      VALUES (?, ?, ?, ?, ?)";
                            $stmt = $db->prepare($query);
                            $stmt->execute([$exam_id, $student_id, $marks, $grade, $user_id]);
                        }
                    }
                }
                
                $db->commit();
                $message = "Results saved successfully!";
            } catch (Exception $e) {
                $db->rollBack();
                $error = "Error saving results: " . $e->getMessage();
            }
        }
    }
}

// Get selected exam for adding results
$selected_exam = null;
$students_list = [];
if (isset($_GET['exam_id'])) {
    $exam_id = $_GET['exam_id'];
    
    // Get exam details
    $query = "SELECT e.*, c.class_name, c.section, s.subject_name 
              FROM exams e
              JOIN classes c ON e.class_id = c.id
              JOIN subjects s ON e.subject_id = s.id
              WHERE e.id = :exam_id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':exam_id', $exam_id);
    $stmt->execute();
    $selected_exam = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($selected_exam) {
        // Get students in this class
        $query = "SELECT s.*, u.full_name 
                  FROM students s
                  JOIN users u ON s.user_id = u.id
                  WHERE s.class_id = :class_id
                  ORDER BY u.full_name";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':class_id', $selected_exam['class_id']);
        $stmt->execute();
        $students_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get existing results for these students
        foreach ($students_list as &$student) {
            $query = "SELECT * FROM exam_results 
                      WHERE exam_id = :exam_id AND student_id = :student_id";
            $stmt = $db->prepare($query);
            $stmt->bindParam(':exam_id', $exam_id);
            $stmt->bindParam(':student_id', $student['id']);
            $stmt->execute();
            $student['result'] = $stmt->fetch(PDO::FETCH_ASSOC);
        }
    }
}

// Get all exams created by this teacher
$query = "SELECT e.*, c.class_name, c.section, s.subject_name,
          (SELECT COUNT(*) FROM exam_results WHERE exam_id = e.id) as results_count
          FROM exams e
          JOIN classes c ON e.class_id = c.id
          JOIN subjects s ON e.subject_id = s.id
          WHERE e.created_by = :user_id
          ORDER BY e.created_at DESC";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$exams = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Add Results";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-file-alt me-2"></i>Manage Exam Results
        </h2>
        <div class="user-info">
            <span>Welcome, <?php echo $_SESSION['full_name']; ?></span>
            <div class="avatar">
                <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
            </div>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="fas fa-check-circle me-2"></i><?php echo $message; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="fas fa-exclamation-circle me-2"></i><?php echo $error; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Create Exam Form -->
    <div class="table-container mb-4">
        <div class="table-header">
            <h3 class="table-title">
                <i class="fas fa-plus-circle me-2"></i>Create New Exam
            </h3>
            <button class="btn btn-primary btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#createExamForm">
                <i class="fas fa-plus me-1"></i>New Exam
            </button>
        </div>
        
        <div class="collapse" id="createExamForm">
            <div class="card card-body border-0">
                <form method="POST" action="">
                    <input type="hidden" name="action" value="create_exam">
                    
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Exam Name *</label>
                            <input type="text" class="form-control" name="exam_name" required 
                                   placeholder="e.g., Midterm Exam, Final Exam">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Class *</label>
                            <select class="form-control" name="class_id" required>
                                <option value="">Select Class</option>
                                <?php foreach ($classes as $class): ?>
                                    <option value="<?php echo $class['id']; ?>">
                                        <?php echo $class['class_name'] . ' ' . $class['section']; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Subject *</label>
                            <select class="form-control" name="subject_id" required>
                                <option value="">Select Subject</option>
                                <?php foreach ($subjects as $subject): ?>
                                    <option value="<?php echo $subject['id']; ?>">
                                        <?php echo $subject['subject_name']; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Exam Date *</label>
                            <input type="date" class="form-control" name="exam_date" required 
                                   value="<?php echo date('Y-m-d'); ?>">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Total Marks *</label>
                            <input type="number" class="form-control" name="total_marks" required 
                                   min="1" value="100">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Passing Marks</label>
                            <input type="number" class="form-control" name="passing_marks" 
                                   min="0" value="40">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Semester</label>
                            <select class="form-control" name="semester">
                                <option value="1st Semester">1st Semester</option>
                                <option value="2nd Semester">2nd Semester</option>
                                <option value="Summer">Summer</option>
                            </select>
                        </div>
                    </div>

                    <div class="text-end">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-2"></i>Create Exam
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Existing Exams List -->
    <div class="table-container mb-4">
        <div class="table-header">
            <h3 class="table-title">
                <i class="fas fa-list me-2"></i>Your Exams
            </h3>
        </div>
        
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
                            <td>
                                <span class="badge bg-<?php echo $exam['results_count'] > 0 ? 'success' : 'warning'; ?>">
                                    <?php echo $exam['results_count']; ?> students
                                </span>
                            </td>
                            <td>
                                <a href="?exam_id=<?php echo $exam['id']; ?>" class="btn btn-sm btn-primary">
                                    <i class="fas fa-edit me-1"></i>Add Results
                                </a>
                                <a href="view_results.php?exam_id=<?php echo $exam['id']; ?>" class="btn btn-sm btn-info">
                                    <i class="fas fa-eye me-1"></i>View
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p class="text-muted text-center py-3">No exams created yet. Click "New Exam" to create one.</p>
        <?php endif; ?>
    </div>

    <!-- Add Results Form -->
    <?php if ($selected_exam): ?>
    <div class="table-container">
        <div class="table-header">
            <h3 class="table-title">
                <i class="fas fa-pen me-2"></i>Add Results for: <?php echo $selected_exam['exam_name']; ?>
            </h3>
            <span class="badge bg-info"><?php echo $selected_exam['class_name'] . ' ' . $selected_exam['section']; ?> - <?php echo $selected_exam['subject_name']; ?></span>
        </div>

        <form method="POST" action="" id="resultsForm">
            <input type="hidden" name="action" value="add_results">
            <input type="hidden" name="exam_id" value="<?php echo $selected_exam['id']; ?>">
            
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>Student ID</th>
                            <th>Student Name</th>
                            <th>Marks Obtained (Max: <?php echo $selected_exam['total_marks']; ?>)</th>
                            <th>Grade</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($students_list as $index => $student): ?>
                        <tr>
                            <td><?php echo $index + 1; ?></td>
                            <td><?php echo $student['student_id']; ?></td>
                            <td><?php echo $student['full_name']; ?></td>
                            <td>
                                <input type="hidden" name="student_id[]" value="<?php echo $student['id']; ?>">
                                <input type="number" name="marks_obtained[]" 
                                       class="form-control form-control-sm marks-input" 
                                       min="0" max="<?php echo $selected_exam['total_marks']; ?>"
                                       value="<?php echo $student['result']['marks_obtained'] ?? ''; ?>"
                                       onchange="calculateGrade(this, <?php echo $selected_exam['total_marks']; ?>)"
                                       style="width: 120px;">
                            </td>
                            <td>
                                <span class="grade-badge badge bg-secondary" id="grade_<?php echo $index; ?>">
                                    <?php echo $student['result']['grade'] ?? 'Not set'; ?>
                                </span>
                            </td>
                            <td>
                                <?php if (isset($student['result']['id'])): ?>
                                    <span class="badge bg-success">Saved</span>
                                <?php else: ?>
                                    <span class="badge bg-warning">Pending</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="row mt-3">
                <div class="col-md-6">
                    <button type="button" class="btn btn-secondary" onclick="fillAllMarks(<?php echo $selected_exam['total_marks']; ?>)">
                        <i class="fas fa-magic me-2"></i>Fill Sample Marks
                    </button>
                    <button type="button" class="btn btn-info" onclick="clearAllMarks()">
                        <i class="fas fa-eraser me-2"></i>Clear All
                    </button>
                </div>
                <div class="col-md-6 text-end">
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-save me-2"></i>Save All Results
                    </button>
                    <a href="?exam_id=<?php echo $selected_exam['id']; ?>" class="btn btn-secondary">
                        <i class="fas fa-sync me-2"></i>Refresh
                    </a>
                </div>
            </div>
        </form>
    </div>
    <?php endif; ?>
</div>

<script>
function calculateGrade(input, totalMarks) {
    const marks = parseInt(input.value) || 0;
    const row = input.closest('tr');
    const gradeSpan = row.querySelector('.grade-badge');
    
    if (marks === 0) {
        gradeSpan.textContent = 'Not set';
        gradeSpan.className = 'grade-badge badge bg-secondary';
        return;
    }
    
    const percentage = (marks / totalMarks) * 100;
    let grade = '';
    let color = '';
    
    if (percentage >= 90) {
        grade = 'A+';
        color = 'success';
    } else if (percentage >= 80) {
        grade = 'A';
        color = 'success';
    } else if (percentage >= 70) {
        grade = 'B+';
        color = 'info';
    } else if (percentage >= 60) {
        grade = 'B';
        color = 'info';
    } else if (percentage >= 50) {
        grade = 'C';
        color = 'warning';
    } else if (percentage >= 40) {
        grade = 'D';
        color = 'warning';
    } else {
        grade = 'F';
        color = 'danger';
    }
    
    gradeSpan.textContent = grade;
    gradeSpan.className = 'grade-badge badge bg-' + color;
}

function fillAllMarks(totalMarks) {
    const inputs = document.querySelectorAll('.marks-input');
    inputs.forEach(input => {
        const randomMarks = Math.floor(Math.random() * (totalMarks - 20)) + 20; // Random marks between 20 and total
        input.value = randomMarks;
        calculateGrade(input, totalMarks);
    });
}

function clearAllMarks() {
    const inputs = document.querySelectorAll('.marks-input');
    inputs.forEach(input => {
        input.value = '';
        calculateGrade(input, 100);
    });
}

// Auto-save functionality (optional)
let timeout = null;
document.querySelectorAll('.marks-input').forEach(input => {
    input.addEventListener('keyup', function() {
        clearTimeout(timeout);
        timeout = setTimeout(function() {
            // Could implement auto-save here
            console.log('Auto-save would trigger here');
        }, 2000);
    });
});
</script>

<style>
.marks-input {
    transition: all 0.3s;
}

.marks-input:focus {
    transform: scale(1.05);
    box-shadow: 0 0 10px rgba(78, 115, 223, 0.3);
}

.grade-badge {
    font-size: 14px;
    padding: 5px 10px;
    min-width: 60px;
    display: inline-block;
    text-align: center;
}
</style>

<?php require_once '../includes/footer.php'; ?>