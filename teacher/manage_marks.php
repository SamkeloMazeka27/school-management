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
$subjects_query = "SELECT s.*, c.class_name, c.section 
                   FROM subjects s
                   JOIN classes c ON s.class_id = c.id
                   WHERE s.teacher_id = :teacher_id
                   ORDER BY c.class_name, s.subject_name";
$subjects_stmt = $db->prepare($subjects_query);
$subjects_stmt->bindParam(':teacher_id', $teacher['id']);
$subjects_stmt->execute();
$subjects = $subjects_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get current academic year
$academic_year = date('Y') . '-' . (date('Y') + 1);

// Handle exam creation
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['create_exam'])) {
        $subject_id = $_POST['subject_id'];
        $exam_name = $_POST['exam_name'];
        $exam_date = $_POST['exam_date'];
        $total_marks = $_POST['total_marks'];
        $passing_marks = $_POST['passing_marks'];
        $semester = $_POST['semester'];
        $description = $_POST['description'];
        
        // Get class_id from subject
        $class_query = "SELECT class_id FROM subjects WHERE id = ?";
        $class_stmt = $db->prepare($class_query);
        $class_stmt->execute([$subject_id]);
        $class_id = $class_stmt->fetchColumn();
        
        try {
            $query = "INSERT INTO exams (exam_name, class_id, subject_id, exam_date, total_marks, passing_marks, academic_year, semester, description, created_by) 
                      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $db->prepare($query);
            $stmt->execute([$exam_name, $class_id, $subject_id, $exam_date, $total_marks, $passing_marks, $academic_year, $semester, $description, $user_id]);
            $message = "Exam created successfully!";
        } catch (Exception $e) {
            $error = "Error creating exam: " . $e->getMessage();
        }
    } elseif (isset($_POST['add_results'])) {
        $exam_id = $_POST['exam_id'];
        $student_ids = $_POST['student_id'];
        $marks = $_POST['marks'];
        $remarks = $_POST['remarks'];
        
        try {
            $db->beginTransaction();
            
            // Get exam details for grade calculation
            $exam_query = "SELECT * FROM exams WHERE id = ?";
            $exam_stmt = $db->prepare($exam_query);
            $exam_stmt->execute([$exam_id]);
            $exam = $exam_stmt->fetch(PDO::FETCH_ASSOC);
            
            // Delete existing results
            $delete = $db->prepare("DELETE FROM exam_results WHERE exam_id = ?");
            $delete->execute([$exam_id]);
            
            // Insert new results
            $insert = $db->prepare("INSERT INTO exam_results (exam_id, student_id, marks_obtained, grade, remarks, entered_by) 
                                    VALUES (?, ?, ?, ?, ?, ?)");
            
            foreach ($student_ids as $index => $student_id) {
                if (!empty($marks[$index])) {
                    $mark = floatval($marks[$index]);
                    $percentage = ($mark / $exam['total_marks']) * 100;
                    $grade = calculateGrade($percentage);
                    
                    $insert->execute([$exam_id, $student_id, $mark, $grade, $remarks[$index], $user_id]);
                }
            }
            
            $db->commit();
            $message = "Results added successfully!";
        } catch (Exception $e) {
            $db->rollBack();
            $error = "Error adding results: " . $e->getMessage();
        }
    }
}

// Get selected exam for adding results
$selected_exam = isset($_GET['exam_id']) ? $_GET['exam_id'] : null;
$exam_details = null;
$students_list = [];

if ($selected_exam) {
    $exam_query = "SELECT e.*, s.subject_name, c.class_name, c.section 
                   FROM exams e
                   JOIN subjects s ON e.subject_id = s.id
                   JOIN classes c ON e.class_id = c.id
                   WHERE e.id = ?";
    $exam_stmt = $db->prepare($exam_query);
    $exam_stmt->execute([$selected_exam]);
    $exam_details = $exam_stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($exam_details) {
        // Get students in this class
        $students_query = "SELECT s.id, s.student_id, u.full_name 
                          FROM students s
                          JOIN users u ON s.user_id = u.id
                          WHERE s.class_id = ?
                          ORDER BY u.full_name";
        $students_stmt = $db->prepare($students_query);
        $students_stmt->execute([$exam_details['class_id']]);
        $students_list = $students_stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get existing results
        $results_query = "SELECT * FROM exam_results WHERE exam_id = ?";
        $results_stmt = $db->prepare($results_query);
        $results_stmt->execute([$selected_exam]);
        $existing_results = [];
        while ($row = $results_stmt->fetch(PDO::FETCH_ASSOC)) {
            $existing_results[$row['student_id']] = $row;
        }
    }
}

// Get all exams created by this teacher
$exams_query = "SELECT e.*, s.subject_name, c.class_name, c.section,
                (SELECT COUNT(*) FROM exam_results WHERE exam_id = e.id) as results_count
                FROM exams e
                JOIN subjects s ON e.subject_id = s.id
                JOIN classes c ON e.class_id = c.id
                WHERE e.created_by = ?
                ORDER BY e.exam_date DESC";
$exams_stmt = $db->prepare($exams_query);
$exams_stmt->execute([$user_id]);
$exams = $exams_stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Manage Exams & Marks";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-file-alt me-2"></i>Manage Exams & Marks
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

    <!-- Tabs -->
    <ul class="nav nav-tabs mb-4" id="marksTabs" role="tablist">
        <li class="nav-item">
            <a class="nav-link active" data-bs-toggle="tab" href="#exams">
                <i class="fas fa-list me-2"></i>My Exams
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" data-bs-toggle="tab" href="#create">
                <i class="fas fa-plus-circle me-2"></i>Create New Exam
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" data-bs-toggle="tab" href="#results">
                <i class="fas fa-edit me-2"></i>Add Results
            </a>
        </li>
    </ul>

    <div class="tab-content">
        <!-- Exams List Tab -->
        <div class="tab-pane fade show active" id="exams">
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
                                            <a href="?exam_id=<?php echo $exam['id']; ?>" class="btn btn-sm btn-success">
                                                <i class="fas fa-plus-circle"></i> Add Results
                                            </a>
                                            <a href="view_results.php?exam_id=<?php echo $exam['id']; ?>" class="btn btn-sm btn-info">
                                                <i class="fas fa-eye"></i> View
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p class="text-muted">No exams created yet.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Create Exam Tab -->
        <div class="tab-pane fade" id="create">
            <div class="card">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0">Create New Exam</h5>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="create_exam" value="1">
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Subject/Class *</label>
                                <select name="subject_id" class="form-control" required>
                                    <option value="">Select Subject</option>
                                    <?php foreach ($subjects as $subject): ?>
                                    <option value="<?php echo $subject['id']; ?>">
                                        <?php echo $subject['subject_name']; ?> - <?php echo $subject['class_name'] . ' ' . $subject['section']; ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Exam Name *</label>
                                <input type="text" name="exam_name" class="form-control" required 
                                       placeholder="e.g., Midterm Exam, Final Exam">
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Exam Date *</label>
                                <input type="date" name="exam_date" class="form-control" required>
                            </div>
                            
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Total Marks *</label>
                                <input type="number" name="total_marks" class="form-control" required min="1" value="100">
                            </div>
                            
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Passing Marks *</label>
                                <input type="number" name="passing_marks" class="form-control" required min="0" value="40">
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Semester</label>
                                <select name="semester" class="form-control">
                                    <option value="1">Semester 1</option>
                                    <option value="2">Semester 2</option>
                                </select>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Academic Year</label>
                                <input type="text" class="form-control" value="<?php echo $academic_year; ?>" readonly>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Description (Optional)</label>
                            <textarea name="description" class="form-control" rows="3"></textarea>
                        </div>
                        
                        <button type="submit" class="btn btn-success">
                            <i class="fas fa-save me-2"></i>Create Exam
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Add Results Tab -->
        <div class="tab-pane fade" id="results">
            <?php if ($selected_exam && $exam_details): ?>
            <div class="card">
                <div class="card-header bg-info text-white">
                    <h5 class="mb-0">Add Results for: <?php echo $exam_details['exam_name']; ?></h5>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="add_results" value="1">
                        <input type="hidden" name="exam_id" value="<?php echo $selected_exam; ?>">
                        
                        <div class="table-responsive">
                            <table class="table table-bordered">
                                <thead class="bg-light">
                                    <tr>
                                        <th>#</th>
                                        <th>Student ID</th>
                                        <th>Student Name</th>
                                        <th>Marks Obtained (Max: <?php echo $exam_details['total_marks']; ?>)</th>
                                        <th>Remarks</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($students_list as $index => $student): 
                                        $existing = isset($existing_results[$student['id']]) ? $existing_results[$student['id']] : null;
                                    ?>
                                    <tr>
                                        <td><?php echo $index + 1; ?></td>
                                        <td><?php echo $student['student_id']; ?></td>
                                        <td><?php echo $student['full_name']; ?></td>
                                        <td>
                                            <input type="hidden" name="student_id[]" value="<?php echo $student['id']; ?>">
                                            <input type="number" name="marks[]" class="form-control marks-input" 
                                                   value="<?php echo $existing['marks_obtained'] ?? ''; ?>" 
                                                   min="0" max="<?php echo $exam_details['total_marks']; ?>" required>
                                        </td>
                                        <td>
                                            <input type="text" name="remarks[]" class="form-control" 
                                                   value="<?php echo $existing['remarks'] ?? ''; ?>">
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <div class="text-center mt-3">
                            <button type="submit" class="btn btn-success btn-lg">
                                <i class="fas fa-save me-2"></i>Save Results
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            <?php else: ?>
            <div class="alert alert-info">
                <i class="fas fa-info-circle me-2"></i>
                Select an exam from the list above to add results.
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<style>
.marks-input {
    width: 120px;
}

.table td {
    vertical-align: middle;
}

.nav-tabs .nav-link {
    color: #555;
    font-weight: 600;
}

.nav-tabs .nav-link.active {
    color: var(--primary-color);
    border-bottom: 3px solid var(--primary-color);
}
</style>

<?php require_once '../includes/footer.php'; ?>