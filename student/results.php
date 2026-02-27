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

// Get filter parameters
$semester = isset($_GET['semester']) ? $_GET['semester'] : '';
$academic_year = isset($_GET['academic_year']) ? $_GET['academic_year'] : '';

// Get all exam results with details
$query = "SELECT er.*, e.exam_name, e.exam_date, e.total_marks, e.passing_marks,
          e.academic_year, e.semester,
          sub.subject_name, sub.subject_code,
          u.full_name as entered_by_name
          FROM exam_results er
          JOIN exams e ON er.exam_id = e.id
          JOIN subjects sub ON e.subject_id = sub.id
          LEFT JOIN users u ON er.entered_by = u.id
          WHERE er.student_id = :student_id";

$params = [':student_id' => $student['id']];

if (!empty($semester)) {
    $query .= " AND e.semester = :semester";
    $params[':semester'] = $semester;
}

if (!empty($academic_year)) {
    $query .= " AND e.academic_year = :academic_year";
    $params[':academic_year'] = $academic_year;
}

$query .= " ORDER BY e.exam_date DESC, sub.subject_name";

$stmt = $db->prepare($query);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->execute();
$results = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get available academic years and semesters for filter
$query = "SELECT DISTINCT academic_year, semester FROM exams 
          WHERE id IN (SELECT exam_id FROM exam_results WHERE student_id = ?)
          ORDER BY academic_year DESC, semester";
$stmt = $db->prepare($query);
$stmt->execute([$student['id']]);
$filters = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate statistics
$total_exams = count($results);
$total_marks_obtained = 0;
$total_marks_max = 0;
$passed_exams = 0;
$failed_exams = 0;
$subject_scores = [];

foreach ($results as $result) {
    $total_marks_obtained += $result['marks_obtained'];
    $total_marks_max += $result['total_marks'];
    
    if ($result['marks_obtained'] >= $result['passing_marks']) {
        $passed_exams++;
    } else {
        $failed_exams++;
    }
    
    // Group by subject
    if (!isset($subject_scores[$result['subject_name']])) {
        $subject_scores[$result['subject_name']] = [
            'total' => 0,
            'count' => 0,
            'max' => 0
        ];
    }
    $subject_scores[$result['subject_name']]['total'] += ($result['marks_obtained'] / $result['total_marks']) * 100;
    $subject_scores[$result['subject_name']]['count']++;
}

$overall_percentage = $total_marks_max > 0 ? round(($total_marks_obtained / $total_marks_max) * 100, 2) : 0;

// Group results by academic year and semester
$grouped_results = [];
foreach ($results as $result) {
    $key = $result['academic_year'] . ' - Semester ' . $result['semester'];
    if (!isset($grouped_results[$key])) {
        $grouped_results[$key] = [];
    }
    $grouped_results[$key][] = $result;
}

$page_title = "My Results";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-file-alt me-2"></i>My Exam Results
        </h2>
        <div class="user-info">
            <span>Welcome, <?php echo $_SESSION['full_name']; ?></span>
            <div class="avatar">
                <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
            </div>
        </div>
    </div>

    <!-- Statistics Cards -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card stat-card bg-primary text-white">
                <div class="card-body">
                    <div class="stat-title">Overall Percentage</div>
                    <div class="stat-value"><?php echo $overall_percentage; ?>%</div>
                    <i class="fas fa-chart-pie stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-success text-white">
                <div class="card-body">
                    <div class="stat-title">Exams Passed</div>
                    <div class="stat-value"><?php echo $passed_exams; ?>/<?php echo $total_exams; ?></div>
                    <i class="fas fa-check-circle stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-danger text-white">
                <div class="card-body">
                    <div class="stat-title">Exams Failed</div>
                    <div class="stat-value"><?php echo $failed_exams; ?>/<?php echo $total_exams; ?></div>
                    <i class="fas fa-times-circle stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-info text-white">
                <div class="card-body">
                    <div class="stat-title">Total Marks</div>
                    <div class="stat-value"><?php echo $total_marks_obtained; ?>/<?php echo $total_marks_max; ?></div>
                    <i class="fas fa-star stat-icon"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="card mb-4">
        <div class="card-body">
            <form method="GET" class="row">
                <div class="col-md-4">
                    <label class="form-label">Academic Year</label>
                    <select name="academic_year" class="form-control">
                        <option value="">All Years</option>
                        <?php 
                        $years = array_unique(array_column($filters, 'academic_year'));
                        foreach ($years as $year): 
                        ?>
                        <option value="<?php echo $year; ?>" <?php echo $academic_year == $year ? 'selected' : ''; ?>>
                            <?php echo $year; ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Semester</label>
                    <select name="semester" class="form-control">
                        <option value="">All Semesters</option>
                        <option value="1" <?php echo $semester == '1' ? 'selected' : ''; ?>>Semester 1</option>
                        <option value="2" <?php echo $semester == '2' ? 'selected' : ''; ?>>Semester 2</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">&nbsp;</label>
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="fas fa-filter me-2"></i>Apply Filters
                    </button>
                </div>
            </form>
        </div>
    </div>

    <?php if (count($results) > 0): ?>
        <!-- Subject Performance Chart -->
        <div class="card mb-4">
            <div class="card-header bg-info text-white">
                <h5 class="mb-0">Subject-wise Performance</h5>
            </div>
            <div class="card-body">
                <canvas id="subjectChart" style="height: 300px;"></canvas>
            </div>
        </div>

        <!-- Results by Semester -->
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
                                <td>
                                    <?php echo $result['subject_name']; ?>
                                    <br><small><?php echo $result['subject_code']; ?></small>
                                </td>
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

        <!-- GPA Calculation Card -->
        <div class="card">
            <div class="card-header bg-success text-white">
                <h5 class="mb-0">Grade Summary</h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-6">
                        <h6>Grade Distribution</h6>
                        <?php
                        $grade_counts = [];
                        foreach ($results as $result) {
                            $grade = $result['grade'];
                            if (!isset($grade_counts[$grade])) {
                                $grade_counts[$grade] = 0;
                            }
                            $grade_counts[$grade]++;
                        }
                        ?>
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>Grade</th>
                                        <th>Count</th>
                                        <th>Percentage</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($grade_counts as $grade => $count): ?>
                                    <tr>
                                        <td><span class="badge bg-info"><?php echo $grade; ?></span></td>
                                        <td><?php echo $count; ?></td>
                                        <td><?php echo round(($count / $total_exams) * 100, 1); ?>%</td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <h6>Performance Summary</h6>
                        <table class="table table-sm">
                            <tr>
                                <th>Total Exams:</th>
                                <td><?php echo $total_exams; ?></td>
                            </tr>
                            <tr>
                                <th>Passed:</th>
                                <td class="text-success"><?php echo $passed_exams; ?></td>
                            </tr>
                            <tr>
                                <th>Failed:</th>
                                <td class="text-danger"><?php echo $failed_exams; ?></td>
                            </tr>
                            <tr>
                                <th>Success Rate:</th>
                                <td><?php echo $total_exams > 0 ? round(($passed_exams / $total_exams) * 100, 1) : 0; ?>%</td>
                            </tr>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    <?php else: ?>
        <div class="alert alert-info">
            <i class="fas fa-info-circle me-2"></i>
            No exam results found.
        </div>
    <?php endif; ?>
</div>

<?php if (count($results) > 0): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
// Subject Performance Chart
const ctx = document.getElementById('subjectChart').getContext('2d');
new Chart(ctx, {
    type: 'bar',
    data: {
        labels: [<?php 
            foreach ($subject_scores as $subject => $data) {
                $avg = $data['count'] > 0 ? round($data['total'] / $data['count'], 1) : 0;
                echo "'" . addslashes($subject) . "',";
            }
        ?>],
        datasets: [{
            label: 'Average Score (%)',
            data: [<?php 
                foreach ($subject_scores as $subject => $data) {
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
</script>
<?php endif; ?>

<style>
.stat-card {
    transition: all 0.3s;
    border: none;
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
</style>

<?php require_once '../includes/footer.php'; ?>