<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once '../config/database.php';
require_once '../includes/header.php';
require_once '../includes/functions.php';

checkRole(['parent']);

$database = new Database();
$db = $database->getConnection();

// Get parent information
$user_id = $_SESSION['user_id'];
$query = "SELECT p.*, u.full_name, u.email 
          FROM parents p 
          JOIN users u ON p.user_id = u.id 
          WHERE p.user_id = :user_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$parent = $stmt->fetch(PDO::FETCH_ASSOC);

// If parent not found, try to get from session
if (!$parent && isset($_SESSION['parent_db_id'])) {
    $query = "SELECT p.*, u.full_name, u.email 
              FROM parents p 
              JOIN users u ON p.user_id = u.id 
              WHERE p.id = :parent_id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':parent_id', $_SESSION['parent_db_id']);
    $stmt->execute();
    $parent = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Get the parent's child/children
$children = [];
$student = null;
$student_id = 0;

if ($parent) {
    // First try to get child by direct child_id
    if (!empty($parent['child_id'])) {
        $query = "SELECT s.*, u.full_name, u.email,
                  c.class_name
                  FROM students s
                  JOIN users u ON s.user_id = u.id
                  LEFT JOIN classes c ON s.class_id = c.id
                  WHERE s.id = :child_id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':child_id', $parent['child_id']);
        $stmt->execute();
        $children = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // If no child found by direct ID, try to find by parent_id in students table
    if (empty($children)) {
        $query = "SELECT s.*, u.full_name, u.email,
                  c.class_name
                  FROM students s
                  JOIN users u ON s.user_id = u.id
                  LEFT JOIN classes c ON s.class_id = c.id
                  WHERE s.parent_id = :parent_id
                  ORDER BY u.full_name";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':parent_id', $parent['id']);
        $stmt->execute();
        $children = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // If we have children, get the first one (or the only one)
    if (!empty($children)) {
        $student = $children[0]; // Get the first child
        $student_id = $student['id'];
    }
}

// Get subjects for the child
$subjects = [];
if ($student) {
    $query = "SELECT sub.id, sub.subject_name, sub.subject_code, sub.credits,
              ss.academic_year, ss.semester,
              t.id as teacher_id, u2.full_name as teacher_name
              FROM student_subjects ss
              JOIN subjects sub ON ss.subject_id = sub.id
              LEFT JOIN teachers t ON sub.teacher_id = t.id
              LEFT JOIN users u2 ON t.user_id = u2.id
              WHERE ss.student_id = :student_id
              ORDER BY sub.subject_name";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':student_id', $student_id);
    $stmt->execute();
    $subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Get all exam results for the child
$exam_results = [];
if ($student) {
    $query = "SELECT er.*, e.exam_name, e.exam_date, e.total_marks, e.passing_marks,
              e.academic_year, e.semester,
              s.subject_name, s.subject_code
              FROM exam_results er
              JOIN exams e ON er.exam_id = e.id
              JOIN subjects s ON e.subject_id = s.id
              WHERE er.student_id = :student_id
              ORDER BY e.exam_date DESC";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':student_id', $student_id);
    $stmt->execute();
    $exam_results = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Get attendance summary
$attendance_summary = [];
if ($student) {
    $query = "SELECT 
                MONTH(date) as month,
                YEAR(date) as year,
                COUNT(*) as total_days,
                SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) as present,
                SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) as absent,
                SUM(CASE WHEN status = 'Late' THEN 1 ELSE 0 END) as late
              FROM attendance
              WHERE student_id = :student_id
              GROUP BY YEAR(date), MONTH(date)
              ORDER BY year DESC, month DESC
              LIMIT 6";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':student_id', $student_id);
    $stmt->execute();
    $attendance_summary = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Calculate performance statistics
$total_exams = count($exam_results);
$total_marks_obtained = 0;
$total_marks_max = 0;
$passed_exams = 0;
$failed_exams = 0;
$subject_performance = [];

foreach ($exam_results as $result) {
    $total_marks_obtained += $result['marks_obtained'];
    $total_marks_max += $result['total_marks'];
    
    if ($result['marks_obtained'] >= $result['passing_marks']) {
        $passed_exams++;
    } else {
        $failed_exams++;
    }
    
    // Subject-wise performance
    $subject = $result['subject_name'];
    if (!isset($subject_performance[$subject])) {
        $subject_performance[$subject] = [
            'total' => 0,
            'count' => 0,
            'max' => 0
        ];
    }
    $subject_performance[$subject]['total'] += ($result['marks_obtained'] / $result['total_marks']) * 100;
    $subject_performance[$subject]['count']++;
}

$overall_percentage = $total_marks_max > 0 ? round(($total_marks_obtained / $total_marks_max) * 100, 2) : 0;

// Group results by academic year and semester
$grouped_results = [];
foreach ($exam_results as $result) {
    $key = $result['academic_year'] . ' - Semester ' . $result['semester'];
    if (!isset($grouped_results[$key])) {
        $grouped_results[$key] = [];
    }
    $grouped_results[$key][] = $result;
}

$page_title = "Child Performance";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-chart-line me-2"></i>Child Performance
        </h2>
        <div class="user-info">
            <span>Welcome, <?php echo $_SESSION['full_name']; ?></span>
            <div class="avatar">
                <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
            </div>
        </div>
    </div>

    <?php if (!$parent): ?>
        <div class="alert alert-warning">
            <i class="fas fa-exclamation-triangle me-2"></i>
            Parent profile not found. Please contact administrator.
        </div>
    <?php elseif (empty($children)): ?>
        <div class="alert alert-info">
            <i class="fas fa-info-circle me-2"></i>
            No children are linked to your account. Please contact the school administration.
        </div>
    <?php elseif (count($children) > 1): ?>
        <!-- Multiple children - show tabs -->
        <div class="card mb-4">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0">Select Child</h5>
            </div>
            <div class="card-body">
                <div class="btn-group w-100" role="group">
                    <?php foreach ($children as $child): ?>
                    <a href="performance.php?student_id=<?php echo $child['id']; ?>" 
                       class="btn btn-<?php echo ($student_id == $child['id']) ? 'primary' : 'outline-primary'; ?>">
                        <i class="fas fa-child me-2"></i><?php echo $child['full_name']; ?>
                    </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($student): ?>

    <!-- Student Profile Card -->
    <div class="card mb-4">
        <div class="card-body">
            <div class="row">
                <div class="col-md-2 text-center">
                    <div class="student-avatar-large">
                        <?php echo strtoupper(substr($student['full_name'], 0, 2)); ?>
                    </div>
                </div>
                <div class="col-md-10">
                    <h3><?php echo $student['full_name']; ?>'s Performance</h3>
                    <div class="row mt-3">
                        <div class="col-md-3">
                            <strong>Student ID:</strong><br>
                            <span class="text-muted"><?php echo $student['student_id']; ?></span>
                        </div>
                        <div class="col-md-3">
                            <strong>Class:</strong><br>
                            <span class="text-muted"><?php echo $student['class_name'] ?? $student['course_name'] ?? 'Not assigned'; ?></span>
                        </div>
                        <div class="col-md-3">
                            <strong>Year Level:</strong><br>
                            <span class="text-muted"><?php echo $student['year_level'] ?? 'Not specified'; ?></span>
                        </div>
                        <div class="col-md-3">
                            <strong>Email:</strong><br>
                            <span class="text-muted"><?php echo $student['email']; ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Performance Summary Cards -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card stat-card bg-primary text-white">
                <div class="card-body">
                    <div class="stat-value"><?php echo $overall_percentage; ?>%</div>
                    <div class="stat-title">Overall Average</div>
                    <i class="fas fa-chart-pie stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-success text-white">
                <div class="card-body">
                    <div class="stat-value"><?php echo $passed_exams; ?>/<?php echo $total_exams; ?></div>
                    <div class="stat-title">Exams Passed</div>
                    <i class="fas fa-check-circle stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-danger text-white">
                <div class="card-body">
                    <div class="stat-value"><?php echo $failed_exams; ?>/<?php echo $total_exams; ?></div>
                    <div class="stat-title">Exams Failed</div>
                    <i class="fas fa-times-circle stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-info text-white">
                <div class="card-body">
                    <div class="stat-value"><?php echo count($subjects); ?></div>
                    <div class="stat-title">Subjects</div>
                    <i class="fas fa-book stat-icon"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Performance Charts -->
    <div class="row mb-4">
        <div class="col-md-8">
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0">Subject Performance</h5>
                </div>
                <div class="card-body">
                    <canvas id="subjectChart" style="height: 300px;"></canvas>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0">Grade Distribution</h5>
                </div>
                <div class="card-body">
                    <canvas id="gradeChart" style="height: 300px;"></canvas>
                </div>
            </div>
        </div>
    </div>

    <!-- Subject-wise Performance Table -->
    <div class="card mb-4">
        <div class="card-header bg-info text-white">
            <h5 class="mb-0">Subject-wise Performance</h5>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Subject</th>
                            <th>Teacher</th>
                            <th>Exams Taken</th>
                            <th>Average Score</th>
                            <th>Performance</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($subjects as $subject): 
                            $avg = 0;
                            $count = 0;
                            foreach ($exam_results as $result) {
                                if ($result['subject_name'] == $subject['subject_name']) {
                                    $avg += ($result['marks_obtained'] / $result['total_marks']) * 100;
                                    $count++;
                                }
                            }
                            $subject_avg = $count > 0 ? round($avg / $count, 1) : 0;
                        ?>
                        <tr>
                            <td><strong><?php echo $subject['subject_name']; ?></strong></td>
                            <td><?php echo $subject['teacher_name'] ?? 'Not assigned'; ?></td>
                            <td><?php echo $count; ?></td>
                            <td><?php echo $subject_avg; ?>%</td>
                            <td>
                                <div class="progress" style="height: 20px;">
                                    <div class="progress-bar bg-<?php 
                                        echo $subject_avg >= 75 ? 'success' : 
                                            ($subject_avg >= 50 ? 'warning' : 'danger'); 
                                    ?>" style="width: <?php echo $subject_avg; ?>%;">
                                        <?php echo $subject_avg; ?>%
                                    </div>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Detailed Results by Semester -->
    <?php if (count($grouped_results) > 0): ?>
        <?php foreach ($grouped_results as $period => $period_results): ?>
        <div class="card mb-4">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><?php echo $period; ?></h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Exam</th>
                                <th>Subject</th>
                                <th>Date</th>
                                <th>Marks</th>
                                <th>Percentage</th>
                                <th>Grade</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($period_results as $result): 
                                $percentage = round(($result['marks_obtained'] / $result['total_marks']) * 100, 1);
                                $status = $result['marks_obtained'] >= $result['passing_marks'] ? 'Passed' : 'Failed';
                            ?>
                            <tr>
                                <td><strong><?php echo $result['exam_name']; ?></strong></td>
                                <td><?php echo $result['subject_name']; ?></td>
                                <td><?php echo date('M d, Y', strtotime($result['exam_date'])); ?></td>
                                <td><?php echo $result['marks_obtained']; ?>/<?php echo $result['total_marks']; ?></td>
                                <td>
                                    <div class="progress" style="height: 20px;">
                                        <div class="progress-bar bg-<?php 
                                            echo $percentage >= 75 ? 'success' : 
                                                ($percentage >= 50 ? 'warning' : 'danger'); 
                                        ?>" style="width: <?php echo $percentage; ?>%;">
                                            <?php echo $percentage; ?>%
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge bg-<?php 
                                        echo $result['grade'] == 'A+' || $result['grade'] == 'A' ? 'success' : 
                                            ($result['grade'] == 'B+' || $result['grade'] == 'B' ? 'info' : 
                                            ($result['grade'] == 'C' ? 'warning' : 'danger')); 
                                    ?> fs-6 p-2">
                                        <?php echo $result['grade']; ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge bg-<?php echo $status == 'Passed' ? 'success' : 'danger'; ?>">
                                        <?php echo $status; ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    <?php else: ?>
        <div class="alert alert-info">
            <i class="fas fa-info-circle me-2"></i>
            No exam results found for this student.
        </div>
    <?php endif; ?>

    <!-- Back to Dashboard -->
    <div class="text-center mt-3">
        <a href="dashboard.php" class="btn btn-primary">
            <i class="fas fa-arrow-left me-2"></i>Back to Dashboard
        </a>
    </div>

    <?php endif; ?>
</div>

<?php if ($student && count($subject_performance) > 0): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
// Subject Performance Chart
const ctx1 = document.getElementById('subjectChart').getContext('2d');
new Chart(ctx1, {
    type: 'bar',
    data: {
        labels: [<?php 
            foreach ($subject_performance as $subject => $data) {
                $avg = $data['count'] > 0 ? round($data['total'] / $data['count'], 1) : 0;
                echo "'" . addslashes($subject) . "',";
            }
        ?>],
        datasets: [{
            label: 'Average Score (%)',
            data: [<?php 
                foreach ($subject_performance as $subject => $data) {
                    $avg = $data['count'] > 0 ? round($data['total'] / $data['count'], 1) : 0;
                    echo $avg . ",";
                }
            ?>],
            backgroundColor: 'rgba(78, 115, 223, 0.8)',
            borderColor: 'rgba(78, 115, 223, 1)',
            borderWidth: 1
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
            y: {
                beginAtZero: true,
                max: 100,
                ticks: {
                    callback: function(value) {
                        return value + '%';
                    }
                }
            }
        },
        plugins: {
            legend: {
                display: false
            }
        }
    }
});

// Grade Distribution Chart
const ctx2 = document.getElementById('gradeChart').getContext('2d');
const gradeCounts = {};
<?php foreach ($exam_results as $result): ?>
    gradeCounts['<?php echo $result['grade']; ?>'] = (gradeCounts['<?php echo $result['grade']; ?>'] || 0) + 1;
<?php endforeach; ?>

new Chart(ctx2, {
    type: 'doughnut',
    data: {
        labels: Object.keys(gradeCounts),
        datasets: [{
            data: Object.values(gradeCounts),
            backgroundColor: [
                '#1cc88a', '#4e73df', '#36b9cc', '#f6c23e', '#e74a3b', '#858796'
            ],
            borderWidth: 0
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                position: 'bottom'
            }
        }
    }
});
</script>
<?php endif; ?>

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

.stat-card .stat-value {
    font-size: 28px;
    font-weight: bold;
    line-height: 1.2;
}

.stat-card .stat-title {
    font-size: 14px;
    opacity: 0.9;
}

.stat-card .stat-icon {
    position: absolute;
    right: 20px;
    top: 20px;
    font-size: 48px;
    opacity: 0.3;
}

.progress {
    background-color: #e9ecef;
    border-radius: 10px;
    overflow: hidden;
    min-width: 100px;
}

.badge {
    padding: 8px 12px;
    font-size: 12px;
}

.table td {
    vertical-align: middle;
}

.card {
    border-radius: 15px;
    border: none;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
}

.card-header {
    border-radius: 15px 15px 0 0 !important;
    font-weight: 600;
}

.btn-group .btn {
    padding: 12px;
    font-weight: 600;
}
</style>

<?php require_once '../includes/footer.php'; ?>