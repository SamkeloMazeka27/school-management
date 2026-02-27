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

// Get filter parameters
$month = isset($_GET['month']) ? $_GET['month'] : date('m');
$year = isset($_GET['year']) ? $_GET['year'] : date('Y');
$subject_filter = isset($_GET['subject']) ? $_GET['subject'] : '';

// Get all subjects for filter
$query = "SELECT DISTINCT sub.id, sub.subject_name
          FROM attendance a
          JOIN subjects sub ON a.subject_id = sub.id
          WHERE a.student_id = :student_id
          ORDER BY sub.subject_name";
$stmt = $db->prepare($query);
$stmt->bindParam(':student_id', $student_id);
$stmt->execute();
$subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get attendance statistics
$stats_query = "SELECT 
                  COUNT(*) as total_days,
                  SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) as present,
                  SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) as absent,
                  SUM(CASE WHEN status = 'Late' THEN 1 ELSE 0 END) as late
                FROM attendance
                WHERE student_id = :student_id";
$stmt = $db->prepare($stats_query);
$stmt->bindParam(':student_id', $student_id);
$stmt->execute();
$stats = $stmt->fetch(PDO::FETCH_ASSOC);

$attendance_rate = $stats['total_days'] > 0 
    ? round(($stats['present'] / $stats['total_days']) * 100, 1) 
    : 0;

// Get monthly attendance for chart
$monthly_query = "SELECT 
                    MONTH(date) as month,
                    YEAR(date) as year,
                    COUNT(*) as total,
                    SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) as present
                  FROM attendance
                  WHERE student_id = :student_id
                  GROUP BY YEAR(date), MONTH(date)
                  ORDER BY year DESC, month DESC
                  LIMIT 6";
$stmt = $db->prepare($monthly_query);
$stmt->bindParam(':student_id', $student_id);
$stmt->execute();
$monthly_stats = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get detailed attendance records
$query = "SELECT a.*, sub.subject_name, sub.subject_code,
          u2.full_name as marked_by_name
          FROM attendance a
          JOIN subjects sub ON a.subject_id = sub.id
          LEFT JOIN users u2 ON a.marked_by = u2.id
          WHERE a.student_id = :student_id";

if ($month && $year) {
    $query .= " AND MONTH(a.date) = :month AND YEAR(a.date) = :year";
}

if (!empty($subject_filter)) {
    $query .= " AND a.subject_id = :subject_id";
}

$query .= " ORDER BY a.date DESC, sub.subject_name";

$stmt = $db->prepare($query);
$stmt->bindParam(':student_id', $student_id);
if ($month && $year) {
    $stmt->bindParam(':month', $month);
    $stmt->bindParam(':year', $year);
}
if (!empty($subject_filter)) {
    $stmt->bindParam(':subject_id', $subject_filter);
}
$stmt->execute();
$attendance = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = $student['full_name'] . " - Attendance";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-calendar-check me-2"></i><?php echo $student['full_name']; ?>'s Attendance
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
                            <strong>Attendance Rate:</strong> 
                            <span class="badge bg-<?php echo $attendance_rate >= 75 ? 'success' : ($attendance_rate >= 60 ? 'warning' : 'danger'); ?> fs-6">
                                <?php echo $attendance_rate; ?>%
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
                    <div class="stat-title">Total Days</div>
                    <div class="stat-value"><?php echo $stats['total_days'] ?? 0; ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-success text-white">
                <div class="card-body">
                    <div class="stat-title">Present</div>
                    <div class="stat-value"><?php echo $stats['present'] ?? 0; ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-warning text-white">
                <div class="card-body">
                    <div class="stat-title">Late</div>
                    <div class="stat-value"><?php echo $stats['late'] ?? 0; ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-danger text-white">
                <div class="card-body">
                    <div class="stat-title">Absent</div>
                    <div class="stat-value"><?php echo $stats['absent'] ?? 0; ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="card mb-4">
        <div class="card-body">
            <form method="GET" class="row">
                <input type="hidden" name="student_id" value="<?php echo $student_id; ?>">
                
                <div class="col-md-3">
                    <label class="form-label">Month</label>
                    <select name="month" class="form-control">
                        <?php for ($i = 1; $i <= 12; $i++): ?>
                        <option value="<?php echo str_pad($i, 2, '0', STR_PAD_LEFT); ?>" 
                                <?php echo $month == str_pad($i, 2, '0', STR_PAD_LEFT) ? 'selected' : ''; ?>>
                            <?php echo date('F', mktime(0, 0, 0, $i, 1)); ?>
                        </option>
                        <?php endfor; ?>
                    </select>
                </div>
                
                <div class="col-md-3">
                    <label class="form-label">Year</label>
                    <select name="year" class="form-control">
                        <?php for ($i = date('Y'); $i >= date('Y') - 3; $i--): ?>
                        <option value="<?php echo $i; ?>" <?php echo $year == $i ? 'selected' : ''; ?>>
                            <?php echo $i; ?>
                        </option>
                        <?php endfor; ?>
                    </select>
                </div>
                
                <div class="col-md-4">
                    <label class="form-label">Subject</label>
                    <select name="subject" class="form-control">
                        <option value="">All Subjects</option>
                        <?php foreach ($subjects as $subject): ?>
                        <option value="<?php echo $subject['id']; ?>" 
                                <?php echo $subject_filter == $subject['id'] ? 'selected' : ''; ?>>
                            <?php echo $subject['subject_name']; ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="col-md-2">
                    <label class="form-label">&nbsp;</label>
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="fas fa-filter me-2"></i>Filter
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Monthly Trend Chart -->
    <?php if (count($monthly_stats) > 0): ?>
    <div class="card mb-4">
        <div class="card-header bg-info text-white">
            <h5 class="mb-0">Attendance Trend</h5>
        </div>
        <div class="card-body">
            <canvas id="trendChart" style="height: 300px;"></canvas>
        </div>
    </div>
    <?php endif; ?>

    <!-- Attendance Table -->
    <div class="card">
        <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Attendance Records for <?php echo date('F Y', strtotime($year . '-' . $month . '-01')); ?></h5>
            <span class="badge bg-light text-dark">Total: <?php echo count($attendance); ?> records</span>
        </div>
        <div class="card-body">
            <?php if (count($attendance) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Day</th>
                                <th>Subject</th>
                                <th>Status</th>
                                <th>Marked By</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($attendance as $record): ?>
                            <tr>
                                <td><?php echo date('M d, Y', strtotime($record['date'])); ?></td>
                                <td><?php echo date('l', strtotime($record['date'])); ?></td>
                                <td>
                                    <strong><?php echo $record['subject_name']; ?></strong>
                                    <br><small><?php echo $record['subject_code']; ?></small>
                                </td>
                                <td>
                                    <span class="badge bg-<?php 
                                        echo $record['status'] == 'Present' ? 'success' : 
                                            ($record['status'] == 'Late' ? 'warning' : 'danger'); 
                                    ?> fs-6 p-2">
                                        <?php echo $record['status']; ?>
                                    </span>
                                </td>
                                <td><?php echo $record['marked_by_name'] ?? 'System'; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="alert alert-info">
                    <i class="fas fa-info-circle me-2"></i>
                    No attendance records found for the selected period.
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if (count($monthly_stats) > 0): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
const ctx = document.getElementById('trendChart').getContext('2d');
const monthlyData = <?php echo json_encode(array_reverse($monthly_stats)); ?>;
const labels = monthlyData.map(d => {
    const date = new Date(d.year, d.month - 1, 1);
    return date.toLocaleString('default', { month: 'short', year: 'numeric' });
});
const rates = monthlyData.map(d => ((d.present / d.total) * 100).toFixed(1));

new Chart(ctx, {
    type: 'line',
    data: {
        labels: labels,
        datasets: [{
            label: 'Attendance Rate (%)',
            data: rates,
            backgroundColor: 'rgba(78, 115, 223, 0.2)',
            borderColor: 'rgba(78, 115, 223, 1)',
            borderWidth: 2,
            tension: 0.3,
            fill: true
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

.badge {
    padding: 8px 12px;
    font-size: 12px;
}
</style>

<?php require_once '../includes/footer.php'; ?>