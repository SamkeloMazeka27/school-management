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

// Get subjects enrolled with teacher information
$query = "SELECT s.id as subject_id, s.subject_name, s.subject_code, s.credits,
          t.id as teacher_id, u2.full_name as teacher_name, u2.email as teacher_email,
          c.class_name, c.section
          FROM student_subjects ss
          JOIN subjects s ON ss.subject_id = s.id
          JOIN classes c ON s.class_id = c.id
          LEFT JOIN teachers t ON s.teacher_id = t.id
          LEFT JOIN users u2 ON t.user_id = u2.id
          WHERE ss.student_id = :student_id 
          AND ss.academic_year = :academic_year
          AND ss.semester = :semester";
$stmt = $db->prepare($query);
$stmt->bindParam(':student_id', $student['id']);
$stmt->bindParam(':academic_year', $academic_year);
$stmt->bindParam(':semester', $current_semester);
$stmt->execute();
$subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get timetable for this student's classes
$timetable = [];
$weekly_schedule = [];
$days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

if (!empty($subjects)) {
    $subject_ids = array_column($subjects, 'subject_id');
    $placeholders = implode(',', array_fill(0, count($subject_ids), '?'));
    
    $query = "SELECT t.*, s.subject_name, c.class_name, c.section,
              u2.full_name as teacher_name
              FROM timetable t
              JOIN subjects s ON t.subject_id = s.id
              JOIN classes c ON t.class_id = c.id
              LEFT JOIN teachers te ON t.teacher_id = te.id
              LEFT JOIN users u2 ON te.user_id = u2.id
              WHERE t.subject_id IN ($placeholders)
              AND t.academic_year = ?
              AND t.semester = ?
              ORDER BY FIELD(t.day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'), 
                       t.start_time";
    
    $params = array_merge($subject_ids, [$academic_year, $current_semester]);
    $stmt = $db->prepare($query);
    $stmt->execute($params);
    $timetable = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($days as $day) {
        $weekly_schedule[$day] = [];
    }
    
    foreach ($timetable as $class) {
        $weekly_schedule[$class['day_of_week']][] = $class;
    }
}

// Get upcoming exams
$query = "SELECT e.*, s.subject_name
          FROM exams e
          JOIN subjects s ON e.subject_id = s.id
          WHERE e.class_id = :class_id
          AND e.exam_date >= CURDATE()
          ORDER BY e.exam_date ASC
          LIMIT 5";
$stmt = $db->prepare($query);
$stmt->bindParam(':class_id', $student['class_id']);
$stmt->execute();
$upcoming_exams = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get recent results
$query = "SELECT er.*, e.exam_name, e.exam_date, e.total_marks, s.subject_name
          FROM exam_results er
          JOIN exams e ON er.exam_id = e.id
          JOIN subjects s ON e.subject_id = s.id
          WHERE er.student_id = :student_id
          ORDER BY e.exam_date DESC
          LIMIT 5";
$stmt = $db->prepare($query);
$stmt->bindParam(':student_id', $student['id']);
$stmt->execute();
$recent_results = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get study materials from teachers
$query = "SELECT tm.*, u2.full_name as teacher_name, s.subject_name
          FROM teacher_materials tm
          JOIN subjects s ON tm.subject_id = s.id
          JOIN teachers t ON tm.teacher_id = t.id
          JOIN users u2 ON t.user_id = u2.id
          WHERE tm.class_id = :class_id
          ORDER BY tm.uploaded_date DESC
          LIMIT 5";
$stmt = $db->prepare($query);
$stmt->bindParam(':class_id', $student['class_id']);
$stmt->execute();
$materials = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Student Dashboard";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-user-graduate me-2"></i>Student Dashboard
        </h2>
        <div class="user-info">
            <span>Welcome, <?php echo $_SESSION['full_name']; ?></span>
            <div class="avatar">
                <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
            </div>
        </div>
    </div>

    <!-- Student Info Card -->
    <div class="card mb-4">
        <div class="card-body">
            <div class="row">
                <div class="col-md-2 text-center">
                    <div class="student-avatar-large">
                        <?php echo strtoupper(substr($student['full_name'], 0, 2)); ?>
                    </div>
                </div>
                <div class="col-md-10">
                    <h4><?php echo $student['full_name']; ?></h4>
                    <div class="row mt-3">
                        <div class="col-md-3">
                            <strong>Student ID:</strong><br>
                            <span class="text-muted"><?php echo $student['student_id']; ?></span>
                        </div>
                        <div class="col-md-3">
                            <strong>Course:</strong><br>
                            <span class="text-muted"><?php echo $student['course_name']; ?></span>
                        </div>
                        <div class="col-md-3">
                            <strong>Year Level:</strong><br>
                            <span class="text-muted"><?php echo $student['year_level']; ?></span>
                        </div>
                        <div class="col-md-3">
                            <strong>Semester:</strong><br>
                            <span class="text-muted">Semester <?php echo $current_semester; ?> (<?php echo $academic_year; ?>)</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Teachers and Subjects -->
    <div class="card mb-4">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0"><i class="fas fa-chalkboard-teacher me-2"></i>My Teachers & Subjects</h5>
        </div>
        <div class="card-body">
            <?php if (count($subjects) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Subject Code</th>
                                <th>Subject Name</th>
                                <th>Teacher</th>
                                <th>Email</th>
                                <th>Class</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($subjects as $subject): ?>
                            <tr>
                                <td><strong><?php echo $subject['subject_code']; ?></strong></td>
                                <td><?php echo $subject['subject_name']; ?></td>
                                <td><?php echo $subject['teacher_name'] ?? 'Not assigned'; ?></td>
                                <td><?php echo $subject['teacher_email'] ?? '-'; ?></td>
                                <td><?php echo $subject['class_name'] . ' ' . $subject['section']; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-muted">No subjects assigned for this semester.</p>
            <?php endif; ?>
        </div>
    </div>

    <!-- Timetable -->
    <div class="card mb-4">
        <div class="card-header bg-success text-white">
            <h5 class="mb-0"><i class="fas fa-clock me-2"></i>Weekly Timetable</h5>
        </div>
        <div class="card-body">
            <?php if (!empty($timetable)): ?>
                <div class="table-responsive">
                    <table class="table table-bordered">
                        <thead class="bg-success text-white">
                            <tr>
                                <th style="width: 100px;">Time</th>
                                <?php foreach ($days as $day): ?>
                                <th><?php echo $day; ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $time_slots = [
                                '08:00-09:00', '09:00-10:00', '10:00-11:00', '11:00-12:00',
                                '13:00-14:00', '14:00-15:00', '15:00-16:00', '16:00-17:00'
                            ];
                            
                            foreach ($time_slots as $slot):
                                list($start, $end) = explode('-', $slot);
                                $start_time = date('H:i', strtotime($start));
                            ?>
                            <tr>
                                <td class="bg-light fw-bold"><?php echo $start . ' - ' . $end; ?></td>
                                <?php foreach ($days as $day): 
                                    $found = false;
                                    if (isset($weekly_schedule[$day])) {
                                        foreach ($weekly_schedule[$day] as $class) {
                                            $class_start = date('H:i', strtotime($class['start_time']));
                                            if ($class_start == $start_time) {
                                                echo '<td class="bg-info text-white">';
                                                echo '<strong>' . $class['subject_name'] . '</strong><br>';
                                                echo '<small>' . $class['teacher_name'] . '</small><br>';
                                                echo '<small>Room: ' . $class['room_number'] . '</small>';
                                                echo '</td>';
                                                $found = true;
                                                break;
                                            }
                                        }
                                    }
                                    if (!$found) {
                                        echo '<td class="bg-light">—</td>';
                                    }
                                endforeach; ?>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-muted">No timetable available for this semester.</p>
            <?php endif; ?>
        </div>
    </div>

    <!-- Upcoming Exams and Recent Results -->
    <div class="row">
        <div class="col-md-6">
            <div class="card mb-4">
                <div class="card-header bg-warning text-white">
                    <h5 class="mb-0"><i class="fas fa-calendar-alt me-2"></i>Upcoming Exams</h5>
                </div>
                <div class="card-body">
                    <?php if (count($upcoming_exams) > 0): ?>
                        <div class="list-group">
                            <?php foreach ($upcoming_exams as $exam): ?>
                            <div class="list-group-item">
                                <div class="d-flex justify-content-between">
                                    <h6 class="mb-1"><?php echo $exam['exam_name']; ?></h6>
                                    <small class="text-primary"><?php echo date('M d, Y', strtotime($exam['exam_date'])); ?></small>
                                </div>
                                <p class="mb-1">Subject: <?php echo $exam['subject_name']; ?></p>
                                <small>Total Marks: <?php echo $exam['total_marks']; ?></small>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-muted">No upcoming exams.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <div class="col-md-6">
            <div class="card mb-4">
                <div class="card-header bg-info text-white">
                    <h5 class="mb-0"><i class="fas fa-file-alt me-2"></i>Recent Results</h5>
                </div>
                <div class="card-body">
                    <?php if (count($recent_results) > 0): ?>
                        <div class="list-group">
                            <?php foreach ($recent_results as $result): 
                                $percentage = ($result['marks_obtained'] / $result['total_marks']) * 100;
                            ?>
                            <div class="list-group-item">
                                <div class="d-flex justify-content-between">
                                    <h6 class="mb-1"><?php echo $result['exam_name']; ?></h6>
                                    <span class="badge bg-<?php echo $percentage >= 75 ? 'success' : ($percentage >= 50 ? 'warning' : 'danger'); ?>">
                                        <?php echo round($percentage, 1); ?>%
                                    </span>
                                </div>
                                <p class="mb-1">Subject: <?php echo $result['subject_name']; ?></p>
                                <small>Marks: <?php echo $result['marks_obtained']; ?>/<?php echo $result['total_marks']; ?> | Grade: <?php echo $result['grade']; ?></small>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-muted">No results published yet.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Study Materials -->
    <div class="card mb-4">
        <div class="card-header bg-secondary text-white">
            <h5 class="mb-0"><i class="fas fa-download me-2"></i>Study Materials from Teachers</h5>
        </div>
        <div class="card-body">
            <?php if (count($materials) > 0): ?>
                <div class="row">
                    <?php foreach ($materials as $material): ?>
                    <div class="col-md-4 mb-3">
                        <div class="card material-card">
                            <div class="card-body">
                                <h6 class="card-title"><?php echo $material['title']; ?></h6>
                                <p class="card-text small"><?php echo substr($material['description'], 0, 50); ?>...</p>
                                <p class="small text-muted">
                                    <i class="fas fa-user me-1"></i> <?php echo $material['teacher_name']; ?><br>
                                    <i class="fas fa-book me-1"></i> <?php echo $material['subject_name']; ?>
                                </p>
                                <a href="<?php echo $material['file_path']; ?>" class="btn btn-sm btn-primary" download>
                                    <i class="fas fa-download me-1"></i> Download
                                </a>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="text-muted">No study materials available.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<style>
.student-avatar-large {
    width: 100px;
    height: 100px;
    border-radius: 50%;
    background: linear-gradient(135deg, #36b9cc 0%, #1a8a9c 100%);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 42px;
    font-weight: bold;
    margin: 0 auto;
}

.material-card {
    transition: all 0.3s;
    border: 1px solid #e0e0e0;
}

.material-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 25px rgba(0,0,0,0.1);
    border-color: var(--primary-color);
}

.table td {
    vertical-align: middle;
}

.list-group-item {
    transition: all 0.3s;
}

.list-group-item:hover {
    background-color: #f8f9fc;
    transform: translateX(5px);
}
</style>

<?php require_once '../includes/footer.php'; ?>