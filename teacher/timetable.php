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

// Get current academic year and semester
$academic_year = date('Y') . '-' . (date('Y') + 1);
$current_semester = (date('m') <= 6) ? 2 : 1;

// Handle form submission for adding timetable entry
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['add_timetable'])) {
        $subject_id = $_POST['subject_id'];
        $day_of_week = $_POST['day_of_week'];
        $start_time = $_POST['start_time'];
        $end_time = $_POST['end_time'];
        $room_number = $_POST['room_number'];
        $semester = $_POST['semester'];
        
        // Get class_id from subject
        $class_query = "SELECT class_id FROM subjects WHERE id = ?";
        $class_stmt = $db->prepare($class_query);
        $class_stmt->execute([$subject_id]);
        $class_id = $class_stmt->fetchColumn();
        
        try {
            // Check for conflicts
            $check_query = "SELECT COUNT(*) FROM timetable 
                           WHERE teacher_id = :teacher_id 
                           AND day_of_week = :day_of_week 
                           AND (
                               (start_time <= :start_time AND end_time > :start_time)
                               OR (start_time < :end_time AND end_time >= :end_time)
                               OR (:start_time <= start_time AND :end_time > start_time)
                           )";
            $check_stmt = $db->prepare($check_query);
            $check_stmt->bindParam(':teacher_id', $teacher['id']);
            $check_stmt->bindParam(':day_of_week', $day_of_week);
            $check_stmt->bindParam(':start_time', $start_time);
            $check_stmt->bindParam(':end_time', $end_time);
            $check_stmt->execute();
            
            if ($check_stmt->fetchColumn() > 0) {
                $error = "You already have a class scheduled at this time!";
            } else {
                $insert_query = "INSERT INTO timetable (class_id, subject_id, teacher_id, day_of_week, start_time, end_time, room_number, academic_year, semester, created_by) 
                                VALUES (:class_id, :subject_id, :teacher_id, :day_of_week, :start_time, :end_time, :room_number, :academic_year, :semester, :created_by)";
                $insert_stmt = $db->prepare($insert_query);
                $insert_stmt->bindParam(':class_id', $class_id);
                $insert_stmt->bindParam(':subject_id', $subject_id);
                $insert_stmt->bindParam(':teacher_id', $teacher['id']);
                $insert_stmt->bindParam(':day_of_week', $day_of_week);
                $insert_stmt->bindParam(':start_time', $start_time);
                $insert_stmt->bindParam(':end_time', $end_time);
                $insert_stmt->bindParam(':room_number', $room_number);
                $insert_stmt->bindParam(':academic_year', $academic_year);
                $insert_stmt->bindParam(':semester', $semester);
                $insert_stmt->bindParam(':created_by', $user_id);
                $insert_stmt->execute();
                
                $message = "Timetable entry added successfully!";
            }
        } catch (Exception $e) {
            $error = "Error adding timetable: " . $e->getMessage();
        }
    } elseif (isset($_POST['delete_timetable'])) {
        $timetable_id = $_POST['timetable_id'];
        
        try {
            $delete_query = "DELETE FROM timetable WHERE id = ? AND teacher_id = ?";
            $delete_stmt = $db->prepare($delete_query);
            $delete_stmt->execute([$timetable_id, $teacher['id']]);
            $message = "Timetable entry deleted successfully!";
        } catch (Exception $e) {
            $error = "Error deleting timetable: " . $e->getMessage();
        }
    }
}

// Get existing timetable entries
$timetable_query = "SELECT t.*, s.subject_name, c.class_name, c.section
                    FROM timetable t
                    JOIN subjects s ON t.subject_id = s.id
                    JOIN classes c ON t.class_id = c.id
                    WHERE t.teacher_id = :teacher_id AND t.academic_year = :academic_year
                    ORDER BY FIELD(t.day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'), t.start_time";
$timetable_stmt = $db->prepare($timetable_query);
$timetable_stmt->bindParam(':teacher_id', $teacher['id']);
$timetable_stmt->bindParam(':academic_year', $academic_year);
$timetable_stmt->execute();
$timetable_entries = $timetable_stmt->fetchAll(PDO::FETCH_ASSOC);

// Group by day
$days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
$schedule = [];
foreach ($days as $day) {
    $schedule[$day] = [];
}

foreach ($timetable_entries as $entry) {
    $schedule[$entry['day_of_week']][] = $entry;
}

$page_title = "Manage Timetable";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-clock me-2"></i>Manage Timetable - <?php echo $academic_year; ?>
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

    <!-- Add Timetable Entry Button -->
    <div class="mb-3">
        <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addTimetableModal">
            <i class="fas fa-plus-circle me-2"></i>Add Timetable Entry
        </button>
    </div>

    <!-- Semester Selector -->
    <div class="card mb-4">
        <div class="card-body">
            <div class="btn-group" role="group">
                <a href="?semester=1" class="btn <?php echo (!isset($_GET['semester']) || $_GET['semester'] == 1) ? 'btn-primary' : 'btn-outline-primary'; ?>">
                    Semester 1
                </a>
                <a href="?semester=2" class="btn <?php echo (isset($_GET['semester']) && $_GET['semester'] == 2) ? 'btn-primary' : 'btn-outline-primary'; ?>">
                    Semester 2
                </a>
            </div>
        </div>
    </div>

    <!-- Timetable Display -->
    <div class="card">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0">My Teaching Timetable</h5>
        </div>
        <div class="card-body">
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
                                if (isset($schedule[$day])) {
                                    foreach ($schedule[$day] as $entry) {
                                        $entry_start = date('H:i', strtotime($entry['start_time']));
                                        if ($entry_start == $start_time) {
                                            echo '<td class="bg-info text-white timetable-cell">';
                                            echo '<strong>' . $entry['subject_name'] . '</strong><br>';
                                            echo '<small>' . $entry['class_name'] . ' ' . $entry['section'] . '</small><br>';
                                            echo '<small>Room: ' . $entry['room_number'] . '</small>';
                                            echo '<br><button class="btn btn-sm btn-danger mt-1" onclick="deleteEntry(' . $entry['id'] . ')">';
                                            echo '<i class="fas fa-trash"></i></button>';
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
</div>

<!-- Add Timetable Modal -->
<div class="modal fade" id="addTimetableModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add Timetable Entry</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="add_timetable" value="1">
                    
                    <div class="mb-3">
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
                    
                    <div class="mb-3">
                        <label class="form-label">Day *</label>
                        <select name="day_of_week" class="form-control" required>
                            <option value="Monday">Monday</option>
                            <option value="Tuesday">Tuesday</option>
                            <option value="Wednesday">Wednesday</option>
                            <option value="Thursday">Thursday</option>
                            <option value="Friday">Friday</option>
                            <option value="Saturday">Saturday</option>
                        </select>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Start Time *</label>
                            <input type="time" name="start_time" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">End Time *</label>
                            <input type="time" name="end_time" class="form-control" required>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Room Number *</label>
                        <input type="text" name="room_number" class="form-control" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Semester</label>
                        <select name="semester" class="form-control">
                            <option value="1">Semester 1</option>
                            <option value="2">Semester 2</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add Entry</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function deleteEntry(id) {
    if (confirm('Delete this timetable entry?')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `<input type="hidden" name="delete_timetable" value="1">
                         <input type="hidden" name="timetable_id" value="${id}">`;
        document.body.appendChild(form);
        form.submit();
    }
}
</script>

<style>
.timetable-cell {
    position: relative;
    padding: 10px;
}

.timetable-cell .btn-danger {
    opacity: 0;
    transition: opacity 0.3s;
}

.timetable-cell:hover .btn-danger {
    opacity: 1;
}

.table td {
    vertical-align: middle;
    height: 100px;
}
</style>

<?php require_once '../includes/footer.php'; ?>