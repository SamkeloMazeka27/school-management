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

// Get filter parameters
$student_filter = isset($_GET['student_id']) ? $_GET['student_id'] : '';
$fee_filter = isset($_GET['fee_id']) ? $_GET['fee_id'] : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';

// Get all students for filter
$students_query = "SELECT s.id, s.student_id, u.full_name 
                   FROM students s
                   JOIN users u ON s.user_id = u.id
                   ORDER BY u.full_name";
$students_stmt = $db->prepare($students_query);
$students_stmt->execute();
$students = $students_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get all fees for filter
$fees_query = "SELECT id, fee_type FROM fees ORDER BY fee_type";
$fees_stmt = $db->prepare($fees_query);
$fees_stmt->execute();
$fees = $fees_stmt->fetchAll(PDO::FETCH_ASSOC);

// Build payments query
$query = "SELECT p.*, s.student_id, u.full_name as student_name, 
          f.fee_type, f.amount as original_amount,
          a2.full_name as received_by_name
          FROM payments p
          JOIN students s ON p.student_id = s.id
          JOIN users u ON s.user_id = u.id
          JOIN fees f ON p.fee_id = f.id
          LEFT JOIN accountants a ON p.received_by = a.user_id
          LEFT JOIN users a2 ON a.user_id = a2.id
          WHERE 1=1";

$params = [];

if (!empty($student_filter)) {
    $query .= " AND p.student_id = :student_id";
    $params[':student_id'] = $student_filter;
}

if (!empty($fee_filter)) {
    $query .= " AND p.fee_id = :fee_id";
    $params[':fee_id'] = $fee_filter;
}

if (!empty($status_filter)) {
    $query .= " AND p.status = :status";
    $params[':status'] = $status_filter;
}

if (!empty($date_from)) {
    $query .= " AND p.payment_date >= :date_from";
    $params[':date_from'] = $date_from;
}

if (!empty($date_to)) {
    $query .= " AND p.payment_date <= :date_to";
    $params[':date_to'] = $date_to;
}

$query .= " ORDER BY p.payment_date DESC";

$stmt = $db->prepare($query);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->execute();
$payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate totals
$total_amount = 0;
$total_paid = 0;
$total_pending = 0;

foreach ($payments as $payment) {
    $total_amount += $payment['amount_paid'];
    if ($payment['status'] == 'Paid') {
        $total_paid += $payment['amount_paid'];
    } else {
        $total_pending += $payment['amount_paid'];
    }
}

$page_title = "Payments";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-credit-card me-2"></i>Payment Records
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
        <div class="col-md-4">
            <div class="card stat-card bg-primary text-white">
                <div class="card-body">
                    <div class="stat-title">Total Payments</div>
                    <div class="stat-value"><?php echo count($payments); ?></div>
                    <i class="fas fa-receipt stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card stat-card bg-success text-white">
                <div class="card-body">
                    <div class="stat-title">Total Amount</div>
                    <div class="stat-value">$<?php echo number_format($total_amount, 2); ?></div>
                    <i class="fas fa-dollar-sign stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card stat-card bg-warning text-white">
                <div class="card-body">
                    <div class="stat-title">Pending Amount</div>
                    <div class="stat-value">$<?php echo number_format($total_pending, 2); ?></div>
                    <i class="fas fa-clock stat-icon"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Quick Action -->
    <div class="mb-3 text-end">
        <a href="record_payment.php" class="btn btn-success">
            <i class="fas fa-plus-circle me-2"></i>Record New Payment
        </a>
    </div>

    <!-- Filters -->
    <div class="card mb-4">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0">Filter Payments</h5>
        </div>
        <div class="card-body">
            <form method="GET" class="row">
                <div class="col-md-3 mb-3">
                    <label class="form-label">Student</label>
                    <select name="student_id" class="form-control">
                        <option value="">All Students</option>
                        <?php foreach ($students as $student): ?>
                        <option value="<?php echo $student['id']; ?>" <?php echo $student_filter == $student['id'] ? 'selected' : ''; ?>>
                            <?php echo $student['full_name']; ?> (<?php echo $student['student_id']; ?>)
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3 mb-3">
                    <label class="form-label">Fee Type</label>
                    <select name="fee_id" class="form-control">
                        <option value="">All Fees</option>
                        <?php foreach ($fees as $fee): ?>
                        <option value="<?php echo $fee['id']; ?>" <?php echo $fee_filter == $fee['id'] ? 'selected' : ''; ?>>
                            <?php echo $fee['fee_type']; ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2 mb-3">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-control">
                        <option value="">All</option>
                        <option value="Paid" <?php echo $status_filter == 'Paid' ? 'selected' : ''; ?>>Paid</option>
                        <option value="Pending" <?php echo $status_filter == 'Pending' ? 'selected' : ''; ?>>Pending</option>
                        <option value="Overdue" <?php echo $status_filter == 'Overdue' ? 'selected' : ''; ?>>Overdue</option>
                    </select>
                </div>
                <div class="col-md-2 mb-3">
                    <label class="form-label">Date From</label>
                    <input type="date" name="date_from" class="form-control" value="<?php echo $date_from; ?>">
                </div>
                <div class="col-md-2 mb-3">
                    <label class="form-label">Date To</label>
                    <input type="date" name="date_to" class="form-control" value="<?php echo $date_to; ?>">
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-search me-2"></i>Apply Filters
                    </button>
                    <a href="payments.php" class="btn btn-secondary">Clear Filters</a>
                </div>
            </form>
        </div>
    </div>

    <!-- Payments Table -->
    <div class="card">
        <div class="card-header bg-success text-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Payment Records</h5>
            <span class="badge bg-light text-dark">Total: $<?php echo number_format($total_amount, 2); ?></span>
        </div>
        <div class="card-body">
            <?php if (count($payments) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Student</th>
                                <th>Fee Type</th>
                                <th>Amount</th>
                                <th>Method</th>
                                <th>Status</th>
                                <th>Received By</th>
                                <th>Transaction ID</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($payments as $payment): ?>
                            <tr>
                                <td><?php echo date('M d, Y', strtotime($payment['payment_date'])); ?></td>
                                <td>
                                    <strong><?php echo $payment['student_name']; ?></strong>
                                    <br><small><?php echo $payment['student_id']; ?></small>
                                </td>
                                <td><?php echo $payment['fee_type']; ?></td>
                                <td><strong>$<?php echo number_format($payment['amount_paid'], 2); ?></strong></td>
                                <td><?php echo $payment['payment_method'] ?? 'Cash'; ?></td>
                                <td>
                                    <span class="badge bg-<?php 
                                        echo $payment['status'] == 'Paid' ? 'success' : 
                                            ($payment['status'] == 'Pending' ? 'warning' : 'danger'); 
                                    ?>">
                                        <?php echo $payment['status']; ?>
                                    </span>
                                </td>
                                <td><?php echo $payment['received_by_name'] ?? 'System'; ?></td>
                                <td><small><?php echo $payment['transaction_id'] ?? '-'; ?></small></td>
                                <td>
                                    <button class="btn btn-sm btn-info" onclick="viewPayment(<?php echo $payment['id']; ?>)">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                    <?php if ($payment['status'] != 'Paid'): ?>
                                    <a href="record_payment.php?payment_id=<?php echo $payment['id']; ?>" class="btn btn-sm btn-success">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-muted text-center py-4">No payment records found.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- View Payment Modal -->
<div class="modal fade" id="viewPaymentModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Payment Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="paymentDetails">
                Loading...
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary" onclick="printReceipt()">Print Receipt</button>
            </div>
        </div>
    </div>
</div>

<script>
function viewPayment(id) {
    fetch('get_payment.php?id=' + id)
        .then(response => response.json())
        .then(data => {
            let html = `
                <p><strong>Payment ID:</strong> ${data.id}</p>
                <p><strong>Date:</strong> ${data.payment_date}</p>
                <p><strong>Student:</strong> ${data.student_name} (${data.student_id})</p>
                <p><strong>Fee Type:</strong> ${data.fee_type}</p>
                <p><strong>Amount:</strong> $${parseFloat(data.amount_paid).toFixed(2)}</p>
                <p><strong>Payment Method:</strong> ${data.payment_method || 'Cash'}</p>
                <p><strong>Status:</strong> <span class="badge bg-${data.status == 'Paid' ? 'success' : 'warning'}">${data.status}</span></p>
                <p><strong>Transaction ID:</strong> ${data.transaction_id || 'N/A'}</p>
                <p><strong>Received By:</strong> ${data.received_by_name || 'System'}</p>
                <p><strong>Remarks:</strong> ${data.remarks || 'No remarks'}</p>
            `;
            document.getElementById('paymentDetails').innerHTML = html;
            new bootstrap.Modal(document.getElementById('viewPaymentModal')).show();
        });
}

function printReceipt() {
    // Implement print functionality
    window.print();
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

.table td {
    vertical-align: middle;
}

.badge {
    padding: 8px 12px;
    font-size: 12px;
}
</style>

<?php require_once '../includes/footer.php'; ?>