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

// Get search parameter
$search = isset($_GET['search']) ? $_GET['search'] : '';
$class_filter = isset($_GET['class']) ? $_GET['class'] : '';

// Get all classes for filter
$query = "SELECT DISTINCT c.id, c.class_name, c.section 
          FROM classes c
          WHERE c.id IN (SELECT DISTINCT class_id FROM subjects WHERE teacher_id = :teacher_id)
          ORDER BY c.class_name, c.section";
$stmt = $db->prepare($query);
$stmt->bindParam(':teacher_id', $teacher['id']);
$stmt->execute();
$classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Build query for students
$query = "SELECT s.*, u.full_name, u.email,
          c.class_name, c.section,
          (SELECT COUNT(*) FROM attendance WHERE student_id = s.id AND status = 'Present') as present_count,
          (SELECT COUNT(*) FROM attendance WHERE student_id = s.id) as total_attendance,
          (SELECT AVG(marks_obtained / total_marks * 100) 
           FROM exam_results er 
           JOIN exams e ON er.exam_id = e.id 
           WHERE er.student_id = s.id) as avg_score
          FROM students s
          JOIN users u ON s.user_id = u.id
          LEFT JOIN classes c ON s.class_id = c.id
          WHERE s.id IN (
              SELECT DISTINCT ss.student_id 
              FROM student_subjects ss
              JOIN subjects sub ON ss.subject_id = sub.id
              WHERE sub.teacher_id = :teacher_id
          )";

$params = [':teacher_id' => $teacher['id']];

if (!empty($search)) {
    $query .= " AND (u.full_name LIKE :search OR s.student_id LIKE :search OR u.email LIKE :search)";
    $params[':search'] = "%$search%";
}

if (!empty($class_filter)) {
    $query .= " AND s.class_id = :class_id";
    $params[':class_id'] = $class_filter;
}

$query .= " ORDER BY u.full_name";

$stmt = $db->prepare($query);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->execute();
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "All Students";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-users me-2"></i>All Students
        </h2>
        <div class="user-info">
            <span>Welcome, <?php echo $_SESSION['full_name']; ?></span>
            <div class="avatar">
                <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
            </div>
        </div>
    </div>

    <!-- Search and Filter -->
    <div class="card mb-4">
        <div class="card-body">
            <form method="GET" class="row">
                <div class="col-md-5">
                    <input type="text" name="search" class="form-control" 
                           placeholder="Search by name, ID, or email..." 
                           value="<?php echo htmlspecialchars($search); ?>">
                </div>
                <div class="col-md-4">
                    <select name="class" class="form-control">
                        <option value="">All Classes</option>
                        <?php foreach ($classes as $class): ?>
                        <option value="<?php echo $class['id']; ?>" <?php echo $class_filter == $class['id'] ? 'selected' : ''; ?>>
                            <?php echo $class['class_name'] . ' ' . $class['section']; ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="fas fa-search me-2"></i>Search
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Students Table -->
    <div class="card">
        <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Students List (<?php echo count($students); ?>)</h5>
            <button class="btn btn-sm btn-light" onclick="exportToCSV()">
                <i class="fas fa-download me-1"></i>Export
            </button>
        </div>
        <div class="card-body">
            <?php if (count($students) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover" id="studentsTable">
                        <thead>
                            <tr>
                                <th>Student ID</th>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Class</th>
                                <th>Attendance</th>
                                <th>Avg Score</th>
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
                                <td><?php echo $student['class_name'] . ' ' . $student['section']; ?></td>
                                <td>
                                    <div class="progress" style="height: 20px;">
                                        <div class="progress-bar bg-<?php echo $attendance_rate >= 75 ? 'success' : 'warning'; ?>" 
                                             style="width: <?php echo $attendance_rate; ?>%;">
                                            <?php echo $attendance_rate; ?>%
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <?php if ($student['avg_score']): ?>
                                        <span class="badge bg-info"><?php echo round($student['avg_score'], 1); ?>%</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">N/A</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="student_profile.php?id=<?php echo $student['id']; ?>" class="btn btn-sm btn-primary" title="View Profile">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <a href="mark_attendance.php?student_id=<?php echo $student['id']; ?>" class="btn btn-sm btn-success" title="Mark Attendance">
                                        <i class="fas fa-check-circle"></i>
                                    </a>
                                    <a href="add_result.php?student_id=<?php echo $student['id']; ?>" class="btn btn-sm btn-info" title="Add Result">
                                        <i class="fas fa-plus-circle"></i>
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-muted text-center py-4">No students found.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
function exportToCSV() {
    let csv = [];
    let rows = document.querySelectorAll('#studentsTable tr');
    
    for (let i = 0; i < rows.length; i++) {
        let row = [], cols = rows[i].querySelectorAll('td, th');
        
        for (let j = 0; j < cols.length - 1; j++) {
            let data = cols[j].innerText.replace(/,/g, ' ');
            row.push('"' + data + '"');
        }
        
        csv.push(row.join(','));
    }
    
    let csvContent = csv.join('\n');
    let blob = new Blob([csvContent], { type: 'text/csv' });
    let url = window.URL.createObjectURL(blob);
    let a = document.createElement('a');
    
    a.href = url;
    a.download = 'students_list.csv';
    a.click();
}
</script>

<?php require_once '../includes/footer.php'; ?>