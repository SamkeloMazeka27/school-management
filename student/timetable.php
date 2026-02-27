
<?php
require_once '../config/database.php';
require_once '../includes/header.php';
require_once '../includes/functions.php';

checkRole(['student']);

$database = new Database();
$db = $database->getConnection();

// Get student information
$user_id = $_SESSION['user_id'];
$query = "SELECT s.* FROM students s WHERE s.user_id = :user_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$student = $stmt->fetch(PDO::FETCH_ASSOC);

// Get timetable for student's classes
$query = "SELECT t.*, sub.subject_name, sub.subject_code,
          c.class_name, u.full_name as teacher_name
          FROM timetable t
          JOIN subjects sub ON t.subject_id = sub.id
          JOIN classes c ON t.class_id = c.id
          LEFT JOIN teachers te ON t.teacher_id = te.id
          LEFT JOIN users u ON te.user_id = u.id
          WHERE t.class_id IN (
              SELECT DISTINCT sub.class_id 
              FROM student_subjects ss
              JOIN subjects sub ON ss.subject_id = sub.id
              WHERE ss.student_id = :student_id
          )
          ORDER BY FIELD(t.day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'), 
                   t.start_time";
$stmt = $db->prepare($query);
$stmt->bindParam(':student_id', $student['id']);
$stmt->execute();
$timetable = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Group by day
$days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
$schedule = [];
foreach ($days as $day) {
    $schedule[$day] = [];
}

foreach ($timetable as $class) {
    $schedule[$class['day_of_week']][] = $class;
}

$page_title = "My Timetable";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-clock me-2"></i>My Class Timetable
        </h2>
        <div class="user-info">
            <span>Welcome, <?php echo $_SESSION['full_name']; ?></span>
            <div class="avatar">
                <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
            </div>
        </div>
    </div>

    <!-- Day selector for mobile -->
    <div class="btn-group mb-3 d-md-none" role="group">
        <?php foreach ($days as $index => $day): ?>
        <button type="button" class="btn btn-outline-primary day-btn" data-day="<?php echo $day; ?>">
            <?php echo substr($day, 0, 3); ?>
        </button>
        <?php endforeach; ?>
    </div>

    <!-- Desktop timetable view -->
    <div class="card d-none d-md-block">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered timetable-table">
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
                        ?>
                        <tr>
                            <td class="bg-light fw-bold"><?php echo $start . ' - ' . $end; ?></td>
                            <?php foreach ($days as $day): 
                                $found = false;
                                if (isset($schedule[$day])) {
                                    foreach ($schedule[$day] as $class) {
                                        $class_start = date('H:i', strtotime($class['start_time']));
                                        $class_end = date('H:i', strtotime($class['end_time']));
                                        if ($class_start == $start && $class_end == $end) {
                                            echo '<td class="bg-info text-white timetable-cell" data-subject="' . $class['subject_name'] . '">';
                                            echo '<strong>' . $class['subject_name'] . '</strong><br>';
                                            echo '<small>' . $class['room_number'] . '</small><br>';
                                            echo '<small>' . ($class['teacher_name'] ?? 'TBA') . '</small>';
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
        </div>
    </div>

    <!-- Mobile timetable view -->
    <div class="d-md-none">
        <?php foreach ($days as $day): ?>
        <div class="card mb-3 day-schedule" id="day-<?php echo $day; ?>" style="display: none;">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><?php echo $day; ?></h5>
            </div>
            <div class="card-body">
                <?php if (isset($schedule[$day]) && count($schedule[$day]) > 0): ?>
                    <?php foreach ($schedule[$day] as $class): ?>
                    <div class="class-card mb-2 p-3 border rounded">
                        <h6 class="mb-1"><?php echo $class['subject_name']; ?></h6>
                        <p class="mb-1">
                            <i class="fas fa-clock me-2"></i>
                            <?php echo date('h:i A', strtotime($class['start_time'])) . ' - ' . date('h:i A', strtotime($class['end_time'])); ?>
                        </p>
                        <p class="mb-1">
                            <i class="fas fa-door-open me-2"></i>Room: <?php echo $class['room_number']; ?>
                        </p>
                        <p class="mb-0">
                            <i class="fas fa-user me-2"></i><?php echo $class['teacher_name'] ?? 'TBA'; ?>
                        </p>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="text-muted text-center">No classes scheduled</p>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Legend -->
    <div class="card mt-3">
        <div class="card-body">
            <h6>Quick Info:</h6>
            <div class="d-flex flex-wrap gap-3">
                <span><i class="fas fa-circle text-info me-2"></i>Class Session</span>
                <span><i class="fas fa-door-open me-2"></i>Room Number</span>
                <span><i class="fas fa-user me-2"></i>Teacher</span>
            </div>
        </div>
    </div>
</div>

<script>
// Mobile day selector
document.querySelectorAll('.day-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        const day = this.dataset.day;
        
        // Hide all schedules
        document.querySelectorAll('.day-schedule').forEach(schedule => {
            schedule.style.display = 'none';
        });
        
        // Show selected day
        document.getElementById('day-' + day).style.display = 'block';
        
        // Update active button
        document.querySelectorAll('.day-btn').forEach(b => {
            b.classList.remove('active');
        });
        this.classList.add('active');
    });
});

// Show first day by default on mobile
if (window.innerWidth < 768) {
    const firstDay = document.querySelector('.day-btn');
    if (firstDay) {
        firstDay.click();
    }
}

// Add tooltips to timetable cells
document.querySelectorAll('.timetable-cell').forEach(cell => {
    cell.setAttribute('data-bs-toggle', 'tooltip');
    cell.setAttribute('data-bs-placement', 'top');
    cell.setAttribute('title', cell.dataset.subject);
});
</script>

<style>
.timetable-table th {
    text-align: center;
    vertical-align: middle;
}

.timetable-table td {
    text-align: center;
    vertical-align: middle;
    height: 80px;
}

.timetable-cell {
    cursor: pointer;
    transition: all 0.3s;
}

.timetable-cell:hover {
    transform: scale(1.02);
    box-shadow: 0 5px 15px rgba(0,0,0,0.2);
    z-index: 10;
    position: relative;
}

.class-card {
    background: #f8f9fc;
    transition: all 0.3s;
}

.class-card:hover {
    transform: translateX(5px);
    box-shadow: 0 5px 15px rgba(0,0,0,0.1);
    border-left: 4px solid var(--primary-color) !important;
}

.day-btn.active {
    background-color: var(--primary-color);
    color: white;
    border-color: var(--primary-color);
}
</style>

<?php require_once '../includes/footer.php'; ?>