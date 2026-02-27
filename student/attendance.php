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
$stmt->bindParam(':student_id', $student['id']);
$stmt->execute();
$subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Build attendance query with filters
$query = "SELECT a.*, sub.subject_name, sub.subject_code,
          u.full_name as marked_by_name
          FROM attendance a
          JOIN subjects sub ON a.subject_id = sub.id
          LEFT JOIN users u ON a.marked_by = u.id
          WHERE a.student_id = :student_id
          AND MONTH(a.date) = :month
          AND YEAR(a.date) = :year";

if (!empty($subject_filter)) {
    $query .= " AND a.subject_id = :subject_id";
}

$query .= " ORDER BY a.date DESC, sub.subject_name";

$stmt = $db->prepare($query);
$stmt->bindParam(':student_id', $student['id']);
$stmt->bindParam(':month', $month);
$stmt->bindParam(':year', $year);
if (!empty($subject_filter)) {
    $stmt->bindParam(':subject_id', $subject_filter);
}
$stmt->execute();
$attendance = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get attendance statistics
$stats_query = "SELECT 
                  COUNT(*) as total,
                  SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) as present,
                  SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) as absent,
                  SUM(CASE WHEN status = 'Late' THEN 1 ELSE 0 END) as late
                FROM attendance
                WHERE student_id = :student_id";
$stmt = $db->prepare($stats_query);
$stmt->bindParam(':student_id', $student['id']);
$stmt->execute();
$stats = $stmt->fetch(PDO::FETCH_ASSOC);

$attendance_rate = $stats['total'] > 0 
    ? round(($stats['present'] / $stats['total']) * 100, 1) 
    : 0;

// Get monthly trend
$trend_query = "SELECT 
                  DATE_FORMAT(date, '%Y-%m') as month,
                  COUNT(*) as total,
                  SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) as present
                FROM attendance
                WHERE student_id = :student_id
                GROUP BY DATE_FORMAT(date, '%Y-%m')
                ORDER BY month DESC
                LIMIT 6";
$stmt = $db->prepare($trend_query);
$stmt->bindParam(':student_id', $student['id']);
$stmt->execute();
$trend = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "My Attendance";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-calendar-check me-2"></i>My Attendance Record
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
                    <div class="stat-title">Attendance Rate</div>
                    <div class="stat-value"><?php echo $attendance_rate; ?>%</div>
                    <i class="fas fa-chart-line stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-success text-white">
                <div class="card-body">
                    <div class="stat-title">Present</div>
                    <div class="stat-value"><?php echo $stats['present'] ?? 0; ?></div>
                    <i class="fas fa-check-circle stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-warning text-white">
                <div class="card-body">
                    <div class="stat-title">Late</div>
                    <div class="stat-value"><?php echo $stats['late'] ?? 0; ?></div>
                    <i class="fas fa-clock stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-danger text-white">
                <div class="card-body">
                    <div class="stat-title">Absent</div>
                    <div class="stat-value"><?php echo $stats['absent'] ?? 0; ?></div>
                    <i class="fas fa-times-circle stat-icon"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="card mb-4">
        <div class="card-body">
            <form method="GET" class="row">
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

    <!-- Attendance Table -->
    <div class="card">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0">Attendance Records for <?php echo date('F Y', strtotime($year . '-' . $month . '-01')); ?></h5>
        </div>
        <div class="card-body">
            <?php if (count($attendance) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Subject</th>
                                <th>Status</th>
                                <th>Marked By</th>
                                <th>Remarks</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($attendance as $record): ?>
                            <tr>
                                <td><?php echo date('M d, Y', strtotime($record['date'])); ?></td>
                                <td>
                                    <strong><?php echo $record['subject_name']; ?></strong>
                                    <br><small><?php echo $record['subject_code']; ?></small>
                                </td>
                                <td>
                                    <span class="badge bg-<?php echo getStatusBadge($record['status']); ?> fs-6">
                                        <?php echo $record['status']; ?>
                                    </span>
                                </td>
                                <td><?php echo $record['marked_by_name'] ?? 'System'; ?></td>
                                <td><?php echo $record['remarks'] ?? '-'; ?></td>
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

    <!-- Monthly Trend Chart -->
    <?php if (count($trend) > 0): ?>
    <div class="card mt-4">
        <div class="card-header bg-info text-white">
            <h5 class="mb-0">Attendance Trend</h5>
        </div>
        <div class="card-body">
            <canvas id="trendChart" style="height: 300px;"></canvas>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
    const ctx = document.getElementById('trendChart').getContext('2d');
    new Chart(ctx, {
        type: 'line',
        data: {
            labels: [<?php 
                foreach (array_reverse($trend) as $t) {
                    echo "'" . date('M Y', strtotime($t['month'] . '-01')) . "',";
                }
            ?>],
            datasets: [{
                label: 'Attendance Rate (%)',
                data: [<?php 
                    foreach (array_reverse($trend) as $t) {
                        $rate = $t['total'] > 0 ? round(($t['present'] / $t['total']) * 100, 1) : 0;
                        echo $rate . ",";
                    }
                ?>],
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
</div>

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

.badge {
    padding: 8px 12px;
    font-size: 12px;
}
</style>

<?php require_once '../includes/footer.php'; ?>