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

// Get all fees and payments
$query = "SELECT f.*, 
          p.id as payment_id, p.amount_paid, p.payment_date, p.status as payment_status,
          p.transaction_id, p.payment_method,
          u.full_name as received_by_name
          FROM fees f
          LEFT JOIN payments p ON f.id = p.fee_id AND p.student_id = :student_id
          LEFT JOIN users u ON p.received_by = u.id
          WHERE f.class_id IS NULL OR f.class_id IN (
              SELECT class_id FROM student_subjects ss 
              JOIN subjects sub ON ss.subject_id = sub.id 
              WHERE ss.student_id = :student_id2
          )
          ORDER BY f.due_date ASC";
$stmt = $db->prepare($query);
$stmt->bindParam(':student_id', $student['id']);
$stmt->bindParam(':student_id2', $student['id']);
$stmt->execute();
$fees = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate totals
$total_paid = 0;
$total_pending = 0;
$total_overdue = 0;
$pending_count = 0;
$paid_count = 0;

foreach ($fees as $fee) {
    if ($fee['payment_status'] == 'Paid') {
        $total_paid += $fee['amount_paid'];
        $paid_count++;
    } elseif ($fee['payment_status'] == 'Pending') {
        $total_pending += $fee['amount'];
        $pending_count++;
    } elseif (strtotime($fee['due_date']) < time() && (!$fee['payment_status'] || $fee['payment_status'] == 'Pending')) {
        $total_overdue += $fee['amount'];
    }
}

// Get payment history
$query = "SELECT p.*, f.fee_type, f.amount as original_amount,
          u.full_name as received_by_name
          FROM payments p
          JOIN fees f ON p.fee_id = f.id
          LEFT JOIN users u ON p.received_by = u.id
          WHERE p.student_id = :student_id
          ORDER BY p.payment_date DESC";
$stmt = $db->prepare($query);
$stmt->bindParam(':student_id', $student['id']);
$stmt->execute();
$payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "My Fees";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-money-bill me-2"></i>My Fee Status
        </h2>
        <div class="user-info">
            <span>Welcome, <?php echo $_SESSION['full_name']; ?></span>
            <div class="avatar">
                <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
            </div>
        </div>
    </div>

    <!-- Summary Cards -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card stat-card bg-success text-white">
                <div class="card-body">
                    <div class="stat-title">Total Paid</div>
                    <div class="stat-value">$<?php echo number_format($total_paid, 2); ?></div>
                    <i class="fas fa-check-circle stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-warning text-white">
                <div class="card-body">
                    <div class="stat-title">Pending</div>
                    <div class="stat-value">$<?php echo number_format($total_pending, 2); ?></div>
                    <i class="fas fa-clock stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-danger text-white">
                <div class="card-body">
                    <div class="stat-title">Overdue</div>
                    <div class="stat-value">$<?php echo number_format($total_overdue, 2); ?></div>
                    <i class="fas fa-exclamation-triangle stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-info text-white">
                <div class="card-body">
                    <div class="stat-title">Payment Status</div>
                    <div class="stat-value"><?php echo $paid_count; ?>/<?php echo count($fees); ?></div>
                    <i class="fas fa-receipt stat-icon"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Fee Table -->
    <div class="card mb-4">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0">Fee Breakdown</h5>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Fee Type</th>
                            <th>Amount</th>
                            <th>Due Date</th>
                            <th>Status</th>
                            <th>Payment Date</th>
                            <th>Transaction ID</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($fees as $fee): 
                            $status = $fee['payment_status'] ?? 'Pending';
                            $status_color = $status == 'Paid' ? 'success' : ($status == 'Pending' ? 'warning' : 'danger');
                            
                            // Check if overdue
                            if ($status == 'Pending' && strtotime($fee['due_date']) < time()) {
                                $status = 'Overdue';
                                $status_color = 'danger';
                            }
                        ?>
                        <tr>
                            <td><strong><?php echo $fee['fee_type']; ?></strong></td>
                            <td>$<?php echo number_format($fee['amount'], 2); ?></td>
                            <td><?php echo date('M d, Y', strtotime($fee['due_date'])); ?></td>
                            <td>
                                <span class="badge bg-<?php echo $status_color; ?> fs-6">
                                    <?php echo $status; ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($fee['payment_date']): ?>
                                    <?php echo date('M d, Y', strtotime($fee['payment_date'])); ?>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($fee['transaction_id']): ?>
                                    <small><?php echo $fee['transaction_id']; ?></small>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Payment History -->
    <?php if (count($payments) > 0): ?>
    <div class="card">
        <div class="card-header bg-info text-white">
            <h5 class="mb-0">Payment History</h5>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Fee Type</th>
                            <th>Amount Paid</th>
                            <th>Method</th>
                            <th>Received By</th>
                            <th>Transaction ID</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($payments as $payment): ?>
                        <tr>
                            <td><?php echo date('M d, Y', strtotime($payment['payment_date'])); ?></td>
                            <td><?php echo $payment['fee_type']; ?></td>
                            <td><strong>$<?php echo number_format($payment['amount_paid'], 2); ?></strong></td>
                            <td>
                                <span class="badge bg-secondary"><?php echo $payment['payment_method']; ?></span>
                            </td>
                            <td><?php echo $payment['received_by_name'] ?? 'System'; ?></td>
                            <td><small><?php echo $payment['transaction_id'] ?? '-'; ?></small></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Payment Summary Chart -->
    <div class="card mt-4">
        <div class="card-header bg-success text-white">
            <h5 class="mb-0">Payment Summary</h5>
        </div>
        <div class="card-body">
            <canvas id="paymentChart" style="height: 300px;"></canvas>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
const ctx = document.getElementById('paymentChart').getContext('2d');
new Chart(ctx, {
    type: 'doughnut',
    data: {
        labels: ['Paid ($<?php echo number_format($total_paid, 2); ?>)', 
                 'Pending ($<?php echo number_format($total_pending, 2); ?>)', 
                 'Overdue ($<?php echo number_format($total_overdue, 2); ?>)'],
        datasets: [{
            data: [<?php echo $total_paid; ?>, <?php echo $total_pending; ?>, <?php echo $total_overdue; ?>],
            backgroundColor: ['#1cc88a', '#f6c23e', '#e74a3b'],
            borderWidth: 0
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                position: 'bottom'
            },
            tooltip: {
                callbacks: {
                    label: function(context) {
                        let label = context.label || '';
                        let value = context.raw || 0;
                        let total = context.dataset.data.reduce((a, b) => a + b, 0);
                        let percentage = total > 0 ? Math.round((value / total) * 100) : 0;
                        return label + ': $' + value.toFixed(2) + ' (' + percentage + '%)';
                    }
                }
            }
        }
    }
});
</script>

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
    font-size: 24px;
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

.table td {
    vertical-align: middle;
}
</style>

<?php require_once '../includes/footer.php'; ?>