<?php
require_once '../config/database.php';
require_once '../includes/header.php';
require_once '../includes/functions.php';

checkRole(['accountant']);

$database = new Database();
$db = $database->getConnection();

// Get accountant information
$user_id = $_SESSION['user_id'];
$query = "SELECT a.*, u.full_name FROM accountants a JOIN users u ON a.user_id = u.id WHERE a.user_id = :user_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$accountant = $stmt->fetch(PDO::FETCH_ASSOC);

// Get report parameters
$report_type = isset($_GET['report_type']) ? $_GET['report_type'] : 'monthly';
$year = isset($_GET['year']) ? $_GET['year'] : date('Y');
$month = isset($_GET['month']) ? $_GET['month'] : date('m');
$class_filter = isset($_GET['class_id']) ? $_GET['class_id'] : '';

// Get all classes for filter
$classes_query = "SELECT * FROM classes ORDER BY class_name";
$classes_stmt = $db->prepare($classes_query);
$classes_stmt->execute();
$classes = $classes_stmt->fetchAll(PDO::FETCH_ASSOC);

// Initialize report data
$report_data = [];
$total_collected = 0;
$total_pending = 0;
$chart_labels = [];
$chart_data = [];

switch ($report_type) {
    case 'monthly':
        // Monthly report for selected year
        for ($m = 1; $m <= 12; $m++) {
            $month_name = date('F', mktime(0, 0, 0, $m, 1));
            
            $query = "SELECT 
                        COUNT(*) as payment_count,
                        SUM(CASE WHEN status = 'Paid' THEN amount_paid ELSE 0 END) as collected,
                        SUM(CASE WHEN status = 'Pending' THEN amount_paid ELSE 0 END) as pending
                      FROM payments 
                      WHERE MONTH(payment_date) = :month AND YEAR(payment_date) = :year";
            
            $params = [':month' => $m, ':year' => $year];
            
            if (!empty($class_filter)) {
                $query .= " AND student_id IN (SELECT id FROM students WHERE class_id = :class_id)";
                $params[':class_id'] = $class_filter;
            }
            
            $stmt = $db->prepare($query);
            foreach ($params as $key => $value) {
                $stmt->bindValue($key, $value);
            }
            $stmt->execute();
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            $report_data[$month_name] = [
                'count' => $result['payment_count'] ?? 0,
                'collected' => $result['collected'] ?? 0,
                'pending' => $result['pending'] ?? 0
            ];
            
            $chart_labels[] = $month_name;
            $chart_data[] = $result['collected'] ?? 0;
            $total_collected += $result['collected'] ?? 0;
            $total_pending += $result['pending'] ?? 0;
        }
        break;
        
    case 'class':
        // Report by class
        $query = "SELECT c.id, c.class_name, 
                  COUNT(DISTINCT s.id) as student_count,
                  COUNT(p.id) as payment_count,
                  SUM(CASE WHEN p.status = 'Paid' THEN p.amount_paid ELSE 0 END) as collected,
                  SUM(CASE WHEN p.status = 'Pending' THEN p.amount_paid ELSE 0 END) as pending
                  FROM classes c
                  LEFT JOIN students s ON c.id = s.class_id
                  LEFT JOIN payments p ON s.id = p.student_id AND YEAR(p.payment_date) = :year
                  GROUP BY c.id
                  ORDER BY c.class_name";
        
        $stmt = $db->prepare($query);
        $stmt->bindParam(':year', $year);
        $stmt->execute();
        $report_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($report_data as $data) {
            $chart_labels[] = $data['class_name'];
            $chart_data[] = $data['collected'];
            $total_collected += $data['collected'];
            $total_pending += $data['pending'];
        }
        break;
        
    case 'student':
        // Top paying students
        $query = "SELECT s.id, s.student_id, u.full_name,
                  COUNT(p.id) as payment_count,
                  SUM(CASE WHEN p.status = 'Paid' THEN p.amount_paid ELSE 0 END) as total_paid,
                  SUM(CASE WHEN p.status = 'Pending' THEN p.amount_paid ELSE 0 END) as total_pending
                  FROM students s
                  JOIN users u ON s.user_id = u.id
                  LEFT JOIN payments p ON s.id = p.student_id AND YEAR(p.payment_date) = :year
                  GROUP BY s.id
                  HAVING total_paid > 0 OR total_pending > 0
                  ORDER BY total_paid DESC
                  LIMIT 20";
        
        $stmt = $db->prepare($query);
        $stmt->bindParam(':year', $year);
        $stmt->execute();
        $report_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach (array_slice($report_data, 0, 10) as $data) {
            $chart_labels[] = $data['full_name'];
            $chart_data[] = $data['total_paid'];
            $total_collected += $data['total_paid'];
            $total_pending += $data['total_pending'];
        }
        break;
        
    case 'fee':
        // Report by fee type
        $query = "SELECT f.id, f.fee_type,
                  COUNT(p.id) as payment_count,
                  SUM(CASE WHEN p.status = 'Paid' THEN p.amount_paid ELSE 0 END) as collected,
                  SUM(CASE WHEN p.status = 'Pending' THEN p.amount_paid ELSE 0 END) as pending
                  FROM fees f
                  LEFT JOIN payments p ON f.id = p.fee_id AND YEAR(p.payment_date) = :year
                  GROUP BY f.id
                  ORDER BY collected DESC";
        
        $stmt = $db->prepare($query);
        $stmt->bindParam(':year', $year);
        $stmt->execute();
        $report_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($report_data as $data) {
            $chart_labels[] = $data['fee_type'];
            $chart_data[] = $data['collected'];
            $total_collected += $data['collected'];
            $total_pending += $data['pending'];
        }
        break;
}

$page_title = "Financial Reports";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-chart-bar me-2"></i>Financial Reports
        </h2>
        <div class="user-info">
            <span>Welcome, <?php echo $_SESSION['full_name']; ?></span>
            <div class="avatar">
                <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
            </div>
        </div>
    </div>

    <!-- Report Controls -->
    <div class="card mb-4">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0">Generate Report</h5>
        </div>
        <div class="card-body">
            <form method="GET" class="row">
                <div class="col-md-3">
                    <label class="form-label">Report Type</label>
                    <select name="report_type" class="form-control">
                        <option value="monthly" <?php echo $report_type == 'monthly' ? 'selected' : ''; ?>>Monthly Summary</option>
                        <option value="class" <?php echo $report_type == 'class' ? 'selected' : ''; ?>>By Class</option>
                        <option value="student" <?php echo $report_type == 'student' ? 'selected' : ''; ?>>Top Students</option>
                        <option value="fee" <?php echo $report_type == 'fee' ? 'selected' : ''; ?>>By Fee Type</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Year</label>
                    <select name="year" class="form-control">
                        <?php for ($y = date('Y'); $y >= date('Y') - 3; $y--): ?>
                        <option value="<?php echo $y; ?>" <?php echo $year == $y ? 'selected' : ''; ?>>
                            <?php echo $y; ?>
                        </option>
                        <?php endfor; ?>
                    </select>
                </div>
                <?php if ($report_type == 'monthly'): ?>
                <div class="col-md-3">
                    <label class="form-label">Filter by Class</label>
                    <select name="class_id" class="form-control">
                        <option value="">All Classes</option>
                        <?php foreach ($classes as $class): ?>
                        <option value="<?php echo $class['id']; ?>" <?php echo $class_filter == $class['id'] ? 'selected' : ''; ?>>
                            <?php echo $class['class_name']; ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <div class="col-md-2">
                    <label class="form-label">&nbsp;</label>
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="fas fa-sync-alt me-2"></i>Generate
                    </button>
                </div>
                <div class="col-md-2">
                    <label class="form-label">&nbsp;</label>
                    <button type="button" class="btn btn-success w-100" onclick="exportToPDF()">
                        <i class="fas fa-download me-2"></i>Export
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Summary Cards -->
    <div class="row mb-4">
        <div class="col-md-4">
            <div class="card stat-card bg-primary text-white">
                <div class="card-body">
                    <div class="stat-title">Total Collected</div>
                    <div class="stat-value">$<?php echo number_format($total_collected, 2); ?></div>
                    <i class="fas fa-dollar-sign stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card stat-card bg-warning text-white">
                <div class="card-body">
                    <div class="stat-title">Total Pending</div>
                    <div class="stat-value">$<?php echo number_format($total_pending, 2); ?></div>
                    <i class="fas fa-clock stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card stat-card bg-success text-white">
                <div class="card-body">
                    <div class="stat-title">Collection Rate</div>
                    <div class="stat-value">
                        <?php 
                        $total = $total_collected + $total_pending;
                        $rate = $total > 0 ? round(($total_collected / $total) * 100, 1) : 0;
                        echo $rate; ?>%
                    </div>
                    <i class="fas fa-chart-pie stat-icon"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Chart -->
    <div class="card mb-4">
        <div class="card-header bg-info text-white">
            <h5 class="mb-0">
                <?php 
                switch($report_type) {
                    case 'monthly': echo "Monthly Collections - $year"; break;
                    case 'class': echo "Collections by Class - $year"; break;
                    case 'student': echo "Top Students by Payment - $year"; break;
                    case 'fee': echo "Collections by Fee Type - $year"; break;
                }
                ?>
            </h5>
        </div>
        <div class="card-body">
            <canvas id="reportChart" style="height: 400px;"></canvas>
        </div>
    </div>

    <!-- Report Table -->
    <div class="card">
        <div class="card-header bg-success text-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Detailed Report</h5>
            <span class="badge bg-light text-dark"><?php echo count($report_data); ?> records</span>
        </div>
        <div class="card-body">
            <?php if (count($report_data) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <?php if ($report_type == 'monthly'): ?>
                                    <th>Month</th>
                                    <th>Payments</th>
                                    <th>Collected</th>
                                    <th>Pending</th>
                                    <th>Collection Rate</th>
                                <?php elseif ($report_type == 'class'): ?>
                                    <th>Class</th>
                                    <th>Students</th>
                                    <th>Payments</th>
                                    <th>Collected</th>
                                    <th>Pending</th>
                                    <th>Average per Student</th>
                                <?php elseif ($report_type == 'student'): ?>
                                    <th>Student ID</th>
                                    <th>Student Name</th>
                                    <th>Payments</th>
                                    <th>Total Paid</th>
                                    <th>Pending</th>
                                <?php elseif ($report_type == 'fee'): ?>
                                    <th>Fee Type</th>
                                    <th>Payments</th>
                                    <th>Collected</th>
                                    <th>Pending</th>
                                    <th>Collection Rate</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($report_type == 'monthly'): ?>
                                <?php foreach ($report_data as $month => $data): ?>
                                <tr>
                                    <td><strong><?php echo $month; ?></strong></td>
                                    <td><?php echo $data['count']; ?></td>
                                    <td>$<?php echo number_format($data['collected'], 2); ?></td>
                                    <td>$<?php echo number_format($data['pending'], 2); ?></td>
                                    <td>
                                        <?php 
                                        $month_total = $data['collected'] + $data['pending'];
                                        $month_rate = $month_total > 0 ? round(($data['collected'] / $month_total) * 100, 1) : 0;
                                        ?>
                                        <div class="progress" style="height: 20px;">
                                            <div class="progress-bar bg-success" style="width: <?php echo $month_rate; ?>%;">
                                                <?php echo $month_rate; ?>%
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                
                            <?php elseif ($report_type == 'class'): ?>
                                <?php foreach ($report_data as $data): ?>
                                <tr>
                                    <td><strong><?php echo $data['class_name']; ?></strong></td>
                                    <td><?php echo $data['student_count']; ?></td>
                                    <td><?php echo $data['payment_count']; ?></td>
                                    <td>$<?php echo number_format($data['collected'], 2); ?></td>
                                    <td>$<?php echo number_format($data['pending'], 2); ?></td>
                                    <td>
                                        $<?php 
                                        $avg = $data['student_count'] > 0 ? $data['collected'] / $data['student_count'] : 0;
                                        echo number_format($avg, 2);
                                        ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                
                            <?php elseif ($report_type == 'student'): ?>
                                <?php foreach ($report_data as $data): ?>
                                <tr>
                                    <td><?php echo $data['student_id']; ?></td>
                                    <td><strong><?php echo $data['full_name']; ?></strong></td>
                                    <td><?php echo $data['payment_count']; ?></td>
                                    <td>$<?php echo number_format($data['total_paid'], 2); ?></td>
                                    <td>$<?php echo number_format($data['total_pending'], 2); ?></td>
                                </tr>
                                <?php endforeach; ?>
                                
                            <?php elseif ($report_type == 'fee'): ?>
                                <?php foreach ($report_data as $data): ?>
                                <?php 
                                $fee_total = $data['collected'] + $data['pending'];
                                $fee_rate = $fee_total > 0 ? round(($data['collected'] / $fee_total) * 100, 1) : 0;
                                ?>
                                <tr>
                                    <td><strong><?php echo $data['fee_type']; ?></strong></td>
                                    <td><?php echo $data['payment_count']; ?></td>
                                    <td>$<?php echo number_format($data['collected'], 2); ?></td>
                                    <td>$<?php echo number_format($data['pending'], 2); ?></td>
                                    <td>
                                        <div class="progress" style="height: 20px;">
                                            <div class="progress-bar bg-success" style="width: <?php echo $fee_rate; ?>%;">
                                                <?php echo $fee_rate; ?>%
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                        <?php if ($report_type == 'monthly'): ?>
                        <tfoot class="bg-light">
                            <tr>
                                <th><strong>TOTAL</strong></th>
                                <th><?php echo array_sum(array_column($report_data, 'count')); ?></th>
                                <th>$<?php echo number_format($total_collected, 2); ?></th>
                                <th>$<?php echo number_format($total_pending, 2); ?></th>
                                <th><?php echo $total > 0 ? round(($total_collected / $total) * 100, 1) : 0; ?>%</th>
                            </tr>
                        </tfoot>
                        <?php endif; ?>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-muted text-center py-4">No data available for the selected criteria.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
// Create chart
const ctx = document.getElementById('reportChart').getContext('2d');
new Chart(ctx, {
    type: 'bar',
    data: {
        labels: <?php echo json_encode($chart_labels); ?>,
        datasets: [{
            label: 'Amount Collected ($)',
            data: <?php echo json_encode($chart_data); ?>,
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
                ticks: {
                    callback: function(value) {
                        return '$' + value.toLocaleString();
                    }
                }
            }
        },
        plugins: {
            tooltip: {
                callbacks: {
                    label: function(context) {
                        return 'Amount: $' + context.raw.toLocaleString();
                    }
                }
            }
        }
    }
});

function exportToPDF() {
    // Simple CSV export instead of PDF
    let csv = [];
    let rows = document.querySelectorAll('table tr');
    
    for (let i = 0; i < rows.length; i++) {
        let row = [], cols = rows[i].querySelectorAll('td, th');
        
        for (let j = 0; j < cols.length; j++) {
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
    a.download = 'financial_report_<?php echo $report_type; ?>_<?php echo $year; ?>.csv';
    a.click();
}
</script>

<style>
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

.stat-card .stat-title {
    font-size: 14px;
    opacity: 0.9;
    margin-bottom: 5px;
}

.stat-card .stat-value {
    font-size: 28px;
    font-weight: bold;
    line-height: 1.2;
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
}

.table td, .table th {
    vertical-align: middle;
}

tfoot {
    font-weight: bold;
}
</style>

<?php require_once '../includes/footer.php'; ?>