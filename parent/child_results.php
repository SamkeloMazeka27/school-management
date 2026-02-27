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

// Get all exam results with detailed information
$query = "SELECT er.*, e.exam_name, e.exam_date, e.total_marks, e.passing_marks,
          e.academic_year, e.semester,
          s.subject_name, s.subject_code,
          u2.full_name as teacher_name
          FROM exam_results er
          JOIN exams e ON er.exam_id = e.id
          JOIN subjects s ON e.subject_id = s.id
          LEFT JOIN teachers t ON s.teacher_id = t.id
          LEFT JOIN users u2 ON t.user_id = u2.id
          WHERE er.student_id = :student_id
          ORDER BY e.exam_date DESC, e.semester DESC";
$stmt = $db->prepare($query);
$stmt->bindParam(':student_id', $student_id);
$stmt->execute();
$results = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Group results by academic year and semester
$grouped_results = [];
$statistics = [
    'total_exams' => 0,
    'passed' => 0,
    'failed' => 0,
    'average' => 0,
    'total_marks' => 0,
    'obtained_marks' => 0
];

foreach ($results as $result) {
    $key = $result['academic_year'] . ' - Semester ' . $result['semester'];
    if (!isset($grouped_results[$key])) {
        $grouped_results[$key] = [];
    }
    $grouped_results[$key][] = $result;
    
    $statistics['total_exams']++;
    $statistics['obtained_marks'] += $result['marks_obtained'];
    $statistics['total_marks'] += $result['total_marks'];
    
    if ($result['marks_obtained'] >= $result['passing_marks']) {
        $statistics['passed']++;
    } else {
        $statistics['failed']++;
    }
}

$statistics['average'] = $statistics['total_marks'] > 0 
    ? round(($statistics['obtained_marks'] / $statistics['total_marks']) * 100, 1) 
    : 0;

$page_title = $student['full_name'] . " - Results";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-file-alt me-2"></i><?php echo $student['full_name']; ?>'s Results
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
                            <strong>Overall Average:</strong> 
                            <span class="badge bg-<?php 
                                echo $statistics['average'] >= 75 ? 'success' : 
                                    ($statistics['average'] >= 50 ? 'warning' : 'danger'); 
                            ?> fs-6">
                                <?php echo $statistics['average']; ?>%
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Statistics Cards -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card stat-card bg-primary text-white">
                <div class="card-body">
                    <div class="stat-title">Total Exams</div>
                    <div class="stat-value"><?php echo $statistics['total_exams']; ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-success text-white">
                <div class="card-body">
                    <div class="stat-title">Passed</div>
                    <div class="stat-value"><?php echo $statistics['passed']; ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-danger text-white">
                <div class="card-body">
                    <div class="stat-title">Failed</div>
                    <div class="stat-value"><?php echo $statistics['failed']; ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-info text-white">
                <div class="card-body">
                    <div class="stat-title">Success Rate</div>
                    <div class="stat-value">
                        <?php echo $statistics['total_exams'] > 0 
                            ? round(($statistics['passed'] / $statistics['total_exams']) * 100, 1) 
                            : 0; ?>%
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Results by Semester -->
    <?php if (count($results) > 0): ?>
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
                                <th>Teacher</th>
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
                                <td>
                                    <?php echo $result['subject_name']; ?>
                                    <br><small><?php echo $result['subject_code']; ?></small>
                                </td>
                                <td><?php echo date('M d, Y', strtotime($result['exam_date'])); ?></td>
                                <td><?php echo $result['teacher_name'] ?? 'N/A'; ?></td>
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
                                    ?> fs-6">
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

    <!-- Performance Chart -->
    <?php if (count($results) > 0): ?>
    <div class="card mt-4">
        <div class="card-header bg-success text-white">
            <h5 class="mb-0">Performance Trend</h5>
        </div>
        <div class="card-body">
            <canvas id="performanceChart" style="height: 300px;"></canvas>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php if (count($results) > 0): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
const ctx = document.getElementById('performanceChart').getContext('2d');
const results = <?php echo json_encode(array_reverse($results)); ?>;
const labels = results.map(r => r.exam_name + ' (' + r.subject_code + ')');
const percentages = results.map(r => (r.marks_obtained / r.total_marks * 100).toFixed(1));

new Chart(ctx, {
    type: 'line',
    data: {
        labels: labels,
        datasets: [{
            label: 'Score (%)',
            data: percentages,
            backgroundColor: 'rgba(78, 115, 223, 0.2)',
            borderColor: 'rgba(78, 115, 223, 1)',
            borderWidth: 2,
            tension: 0.3,
            fill: true,
            pointBackgroundColor: percentages.map(p => 
                p >= 75 ? '#1cc88a' : (p >= 50 ? '#f6c23e' : '#e74a3b')
            )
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
            tooltip: {
                callbacks: {
                    label: function(context) {
                        return 'Score: ' + context.raw + '%';
                    }
                }
            }
        }
    }
});
</script>
<?php endif; ?>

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

.stat-card {
    transition: all 0.3s;
    border: none;
    text-align: center;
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
</style>

<?php require_once '../includes/footer.php'; ?>