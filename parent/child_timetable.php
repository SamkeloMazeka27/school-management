<?php
require_once '../config/database.php';
require_once '../includes/header.php';
require_once '../includes/functions.php';

checkRole(['parent']);

$database = new Database();
$db = $database->getConnection();

// Get parent information
$user_id = $_SESSION['user_id'];
$query = "SELECT p.*, u.full_name 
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

// Get current academic year and semester
$academic_year = date('Y') . '-' . (date('Y') + 1);
$current_semester = (date('m') <= 6) ? 2 : 1;

// Get subjects with teachers
$query = "SELECT s.id as subject_id, s.subject_name, s.subject_code,
          t.id as teacher_id, u2.full_name as teacher_name, u2.email as teacher_email
          FROM student_subjects ss
          JOIN subjects s ON ss.subject_id = s.id
          LEFT JOIN teachers t ON s.teacher_id = t.id
          LEFT JOIN users u2 ON t.user_id = u2.id
          WHERE ss.student_id = :student_id
          AND ss.academic_year = :academic_year
          AND ss.semester = :semester";
$stmt = $db->prepare($query);
$stmt->bindParam(':student_id', $student_id);
$stmt->bindParam(':academic_year', $academic_year);
$stmt->bindParam(':semester', $current_semester);
$stmt->execute();
$subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get timetable
$timetable = [];
$weekly_schedule = [];
$days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

if (!empty($subjects)) {
    $subject_ids = array_column($subjects, 'subject_id');
    $placeholders = implode(',', array_fill(0, count($subject_ids), '?'));
    
    $query = "SELECT t.*, s.subject_name, c.class_name,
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

$page_title = $student['full_name'] . " - Timetable";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-clock me-2"></i><?php echo $student['full_name']; ?>'s Timetable
        </h2>
        <div class="user-info">
            <span>Welcome, <?php echo $_SESSION['full_name']; ?></span>
            <div class="avatar">
                <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
            </div>
        </div>
    </div>

    <!-- Student Info -->
    <div class="card mb-4">
        <div class="card-body">
            <div class="row">
                <div class="col-md-2 text-center">
                    <div class="student-avatar">
                        <?php echo strtoupper(substr($student['full_name'], 0, 2)); ?>
                    </div>
                </div>
                <div class="col-md-10">
                    <h4><?php echo $student['full_name']; ?></h4>
                    <div class="row">
                        <div class="col-md-3">
                            <strong>Student ID:</strong> <?php echo $student['student_id']; ?>
                        </div>
                        <div class="col-md-3">
                            <strong>Class:</strong> <?php echo $student['class_name']; ?>
                        </div>
                        <div class="col-md-3">
                            <strong>Year Level:</strong> <?php echo $student['year_level']; ?>
                        </div>
                        <div class="col-md-3">
                            <strong>Semester:</strong> <?php echo $current_semester; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Timetable -->
    <div class="card">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0">Weekly Timetable - Semester <?php echo $current_semester; ?> (<?php echo $academic_year; ?>)</h5>
        </div>
        <div class="card-body">
            <?php if (!empty($timetable)): ?>
                <div class="table-responsive">
                    <table class="table table-bordered">
                        <thead class="bg-primary text-white">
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

    <!-- Teachers List -->
    <div class="card mt-4">
        <div class="card-header bg-success text-white">
            <h5 class="mb-0"><i class="fas fa-chalkboard-teacher me-2"></i>Subject Teachers</h5>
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
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($subjects as $subject): ?>
                            <tr>
                                <td><strong><?php echo $subject['subject_code']; ?></strong></td>
                                <td><?php echo $subject['subject_name']; ?></td>
                                <td><?php echo $subject['teacher_name'] ?? 'Not assigned'; ?></td>
                                <td><?php echo $subject['teacher_email'] ?? '-'; ?></td>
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
</div>

<style>
.student-avatar {
    width: 80px;
    height: 80px;
    border-radius: 50%;
    background: linear-gradient(135deg, #f6c23e 0%, #daa20a 100%);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 32px;
    font-weight: bold;
    margin: 0 auto;
}

.table td {
    vertical-align: middle;
    height: 80px;
}

.bg-info.text-white {
    padding: 10px;
}
</style>

<?php require_once '../includes/footer.php'; ?>