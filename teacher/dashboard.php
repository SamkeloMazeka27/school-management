<?php
// teacher/dashboard.php
require_once '../config/database.php';
require_once '../includes/header.php';
require_once '../includes/functions.php';

checkRole(['teacher']);

$database = new Database();
$db = $database->getConnection();

// Get teacher information with their course
$user_id = $_SESSION['user_id'];
$query = "SELECT t.*, u.full_name, u.email, 
          c.id as course_id, c.class_name as course_name, c.course_code
          FROM teachers t
          JOIN users u ON t.user_id = u.id
          LEFT JOIN classes c ON t.course_id = c.id
          WHERE t.user_id = :user_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$teacher = $stmt->fetch(PDO::FETCH_ASSOC);

// Get current academic year and semester
$academic_year = date('Y') . '-' . (date('Y') + 1);
$current_semester = (date('m') <= 6) ? 2 : 1;

// Get students enrolled in the same course as the teacher teaches
$students = [];
if ($teacher && !empty($teacher['course_id'])) {
    // Method 1: Students with matching class_id
    $query = "SELECT s.id, s.student_id, u.full_name, u.email,
              s.year_level, s.phone,
              (SELECT COUNT(*) FROM attendance WHERE student_id = s.id AND status = 'Present') as present_count,
              (SELECT COUNT(*) FROM attendance WHERE student_id = s.id) as total_attendance,
              (SELECT AVG(marks_obtained / total_marks * 100) 
               FROM exam_results er 
               JOIN exams e ON er.exam_id = e.id 
               WHERE er.student_id = s.id) as avg_score
              FROM students s
              JOIN users u ON s.user_id = u.id
              WHERE s.class_id = :course_id
              ORDER BY u.full_name";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':course_id', $teacher['course_id']);
    $stmt->execute();
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // If no students found by class_id, try by course_name
    if (count($students) == 0 && !empty($teacher['course_name'])) {
        $query = "SELECT s.id, s.student_id, u.full_name, u.email,
                  s.year_level, s.phone,
                  (SELECT COUNT(*) FROM attendance WHERE student_id = s.id AND status = 'Present') as present_count,
                  (SELECT COUNT(*) FROM attendance WHERE student_id = s.id) as total_attendance,
                  (SELECT AVG(marks_obtained / total_marks * 100) 
                   FROM exam_results er 
                   JOIN exams e ON er.exam_id = e.id 
                   WHERE er.student_id = s.id) as avg_score
                  FROM students s
                  JOIN users u ON s.user_id = u.id
                  WHERE s.course_name LIKE :course_name
                  ORDER BY u.full_name";
        $search_term = '%' . $teacher['course_name'] . '%';
        $stmt = $db->prepare($query);
        $stmt->bindParam(':course_name', $search_term);
        $stmt->execute();
        $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

// Get subjects taught by this teacher
$subjects = [];
if ($teacher && !empty($teacher['course_id'])) {
    $subjects_query = "SELECT s.*, 
                       (SELECT COUNT(*) FROM student_subjects WHERE subject_id = s.id) as enrolled_students
                       FROM subjects s
                       WHERE s.teacher_id = :teacher_id AND s.class_id = :course_id
                       ORDER BY s.subject_name";
    $subjects_stmt = $db->prepare($subjects_query);
    $subjects_stmt->bindParam(':teacher_id', $teacher['id']);
    $subjects_stmt->bindParam(':course_id', $teacher['course_id']);
    $subjects_stmt->execute();
    $subjects = $subjects_stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Get upcoming exams for this course
$upcoming_exams = [];
if ($teacher && !empty($teacher['course_id'])) {
    $exams_query = "SELECT e.*, s.subject_name,
                    (SELECT COUNT(*) FROM exam_results WHERE exam_id = e.id) as results_count
                    FROM exams e
                    JOIN subjects s ON e.subject_id = s.id
                    WHERE e.class_id = :course_id
                    AND e.exam_date >= CURDATE()
                    ORDER BY e.exam_date ASC
                    LIMIT 5";
    $exams_stmt = $db->prepare($exams_query);
    $exams_stmt->bindParam(':course_id', $teacher['course_id']);
    $exams_stmt->execute();
    $upcoming_exams = $exams_stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Get course information
$course_info = null;
if ($teacher && !empty($teacher['course_id'])) {
    $course_query = "SELECT c.*, 
                    (SELECT COUNT(*) FROM students WHERE class_id = c.id) as total_students,
                    (SELECT COUNT(*) FROM subjects WHERE class_id = c.id) as total_subjects
                    FROM classes c
                    WHERE c.id = :course_id";
    $course_stmt = $db->prepare($course_query);
    $course_stmt->bindParam(':course_id', $teacher['course_id']);
    $course_stmt->execute();
    $course_info = $course_stmt->fetch(PDO::FETCH_ASSOC);
}

$page_title = "Teacher Dashboard";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-chalkboard-teacher me-2"></i>Teacher Dashboard
        </h2>
        <div class="user-info">
            <span>Welcome, <?php echo $_SESSION['full_name']; ?></span>
            <div class="avatar">
                <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
            </div>
        </div>
    </div>

    <?php if (!$teacher): ?>
        <div class="alert alert-danger">
            <i class="fas fa-exclamation-triangle me-2"></i>
            Teacher profile not found!
        </div>
    <?php elseif (empty($teacher['course_id'])): ?>
        <div class="alert alert-warning">
            <i class="fas fa-exclamation-triangle me-2"></i>
            <strong>You haven't been assigned to teach any course yet!</strong>
            <p class="mt-2 mb-0">Please contact the administrator to assign you to a course.</p>
        </div>
    <?php else: ?>

    <!-- Teacher Info Cards -->
    <div class="row mb-4">
        <div class="col-md-4">
            <div class="card stat-card bg-primary text-white">
                <div class="card-body">
                    <div class="stat-title">My Course</div>
                    <div class="stat-value"><?php echo $course_info['class_name'] ?? $teacher['course_name']; ?></div>
                    <small><?php echo $course_info['course_code'] ?? $teacher['course_code']; ?></small>
                    <i class="fas fa-school stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card stat-card bg-success text-white">
                <div class="card-body">
                    <div class="stat-title">Students in Course</div>
                    <div class="stat-value"><?php echo count($students); ?></div>
                    <i class="fas fa-users stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card stat-card bg-info text-white">
                <div class="card-body">
                    <div class="stat-title">Subjects</div>
                    <div class="stat-value"><?php echo count($subjects); ?></div>
                    <i class="fas fa-book stat-icon"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- My Students - Automatically linked by course -->
    <div class="card mb-4">
        <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0"><i class="fas fa-users me-2"></i>My Students - <?php echo $course_info['class_name'] ?? $teacher['course_name']; ?></h5>
            <span class="badge bg-light text-dark"><?php echo count($students); ?> students</span>
        </div>
        <div class="card-body">
            <?php if (count($students) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Student ID</th>
                                <th>Student Name</th>
                                <th>Email</th>
                                <th>Year Level</th>
                                <th>Attendance</th>
                                <th>Average Score</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($students as $student): 
                                $attendance_rate = $student['total_attendance'] > 0 
                                    ? round(($student['present_count'] / $student['total_attendance']) * 100, 1) 
                                    : 0;
                            ?>
                            <tr>
                                <td><strong><?php echo $student['student_id']; ?></strong></td>
                                <td><?php echo $student['full_name']; ?></td>
                                <td><?php echo $student['email']; ?></td>
                                <td><?php echo $student['year_level'] ?? 'N/A'; ?></td>
                                <td>
                                    <div class="progress" style="height: 20px;">
                                        <div class="progress-bar bg-<?php echo $attendance_rate >= 75 ? 'success' : ($attendance_rate >= 60 ? 'warning' : 'danger'); ?>" 
                                             style="width: <?php echo $attendance_rate; ?>%;">
                                            <?php echo $attendance_rate; ?>%
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <?php if ($student['avg_score']): ?>
                                        <span class="badge bg-<?php echo $student['avg_score'] >= 75 ? 'success' : ($student['avg_score'] >= 50 ? 'warning' : 'danger'); ?>">
                                            <?php echo round($student['avg_score'], 1); ?>%
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">No exams</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="btn-group" role="group">
                                        <a href="student_profile.php?student_id=<?php echo $student['id']; ?>" class="btn btn-sm btn-info" title="View Profile">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                        <a href="mark_attendance.php?student_id=<?php echo $student['id']; ?>" class="btn btn-sm btn-success" title="Mark Attendance">
                                            <i class="fas fa-check-circle"></i>
                                        </a>
                                        <a href="add_result.php?student_id=<?php echo $student['id']; ?>" class="btn btn-sm btn-primary" title="Add Result">
                                            <i class="fas fa-plus-circle"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="alert alert-info">
                    <i class="fas fa-info-circle me-2"></i>
                    <strong>No students found in your course yet.</strong>
                    <p class="mt-2 mb-0">Students will automatically appear here when they register for <?php echo $course_info['class_name'] ?? $teacher['course_name']; ?>.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Subjects Taught -->
    <div class="card mb-4">
        <div class="card-header bg-info text-white">
            <h5 class="mb-0"><i class="fas fa-book me-2"></i>Subjects I Teach</h5>
        </div>
        <div class="card-body">
            <?php if (count($subjects) > 0): ?>
                <div class="row">
                    <?php foreach ($subjects as $subject): ?>
                    <div class="col-md-4 mb-3">
                        <div class="card subject-card">
                            <div class="card-body">
                                <h6 class="card-title"><?php echo $subject['subject_name']; ?></h6>
                                <p class="card-text small">
                                    Code: <?php echo $subject['subject_code']; ?><br>
                                    Credits: <?php echo $subject['credits']; ?><br>
                                    Students: <?php echo $subject['enrolled_students'] ?? 0; ?>
                                </p>
                                <a href="subject_materials.php?subject_id=<?php echo $subject['id']; ?>" class="btn btn-sm btn-primary">
                                    <i class="fas fa-folder"></i> Materials
                                </a>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="text-muted">No subjects assigned to you for this course.</p>
            <?php endif; ?>
        </div>
    </div>

    <!-- Upcoming Exams -->
    <div class="card mb-4">
        <div class="card-header bg-warning text-white">
            <h5 class="mb-0"><i class="fas fa-calendar-alt me-2"></i>Upcoming Exams</h5>
        </div>
        <div class="card-body">
            <?php if (count($upcoming_exams) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Exam Name</th>
                                <th>Subject</th>
                                <th>Date</th>
                                <th>Total Marks</th>
                                <th>Results</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($upcoming_exams as $exam): ?>
                            <tr>
                                <td><strong><?php echo $exam['exam_name']; ?></strong></td>
                                <td><?php echo $exam['subject_name']; ?></td>
                                <td><?php echo date('M d, Y', strtotime($exam['exam_date'])); ?></td>
                                <td><?php echo $exam['total_marks']; ?></td>
                                <td>
                                    <span class="badge bg-<?php echo ($exam['results_count'] ?? 0) > 0 ? 'success' : 'warning'; ?>">
                                        <?php echo $exam['results_count'] ?? 0; ?> entered
                                    </span>
                                </td>
                                <td>
                                    <a href="add_results.php?exam_id=<?php echo $exam['id']; ?>" class="btn btn-sm btn-primary">
                                        <i class="fas fa-edit"></i> Enter Results
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-muted">No upcoming exams.</p>
            <?php endif; ?>
            <div class="mt-3">
                <a href="create_exam.php" class="btn btn-success">
                    <i class="fas fa-plus-circle"></i> Create New Exam
                </a>
            </div>
        </div>
    </div>

    <?php endif; ?>
</div>

<style>
.stat-card {
    transition: all 0.3s;
    border: none;
    position: relative;
    overflow: hidden;
}

.stat-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 10px 25px rgba(0,0,0,0.2);
}

.stat-card .stat-title {
    font-size: 14px;
    opacity: 0.9;
    margin-bottom: 5px;
}

.stat-card .stat-value {
    font-size: 28px;
    font-weight: bold;
    line-height: 1.2;
}

.stat-card .stat-icon {
    position: absolute;
    right: 20px;
    top: 20px;
    font-size: 48px;
    opacity: 0.3;
}

.subject-card {
    transition: all 0.3s;
    border: 1px solid #e0e0e0;
}

.subject-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 25px rgba(0,0,0,0.1);
    border-color: var(--primary-color);
}

.progress {
    background-color: #e9ecef;
    border-radius: 10px;
    overflow: hidden;
    min-width: 100px;
}

.table td {
    vertical-align: middle;
}

.btn-group .btn {
    margin-right: 2px;
}

.btn-group .btn:last-child {
    margin-right: 0;
}
</style>

<?php require_once '../includes/footer.php'; ?>