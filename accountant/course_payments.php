<?php
require_once '../config/database.php';
require_once '../includes/header.php';
require_once '../includes/functions.php';

checkRole(['accountant']);

$database = new Database();
$db = $database->getConnection();

$fee_id = isset($_GET['fee_id']) ? $_GET['fee_id'] : 0;

// Get fee details
$fee_query = "SELECT f.*, c.class_name 
              FROM fees f
              JOIN classes c ON f.class_id = c.id
              WHERE f.id = ?";
$fee_stmt = $db->prepare($fee_query);
$fee_stmt->execute([$fee_id]);
$fee = $fee_stmt->fetch(PDO::FETCH_ASSOC);

if (!$fee) {
    header('Location: course_fees.php');
    exit();
}

// Get all students with their payment status
$query = "SELECT s.id, s.student_id, u.full_name, u.email,
          p.id as payment_id, p.amount_paid, p.payment_date, p.status, p.transaction_id,
          p.payment_method, p.received_by
          FROM students s
          JOIN users u ON s.user_id = u.id
          LEFT JOIN payments p ON s.id = p.student_id AND p.fee_id = ?
          WHERE s.class_id = ?
          ORDER BY u.full_name";
$stmt = $db->prepare($query);
$stmt->execute([$fee_id, $fee['class_id']]);
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate statistics
$total_students = count($students);
$paid_count = 0;
$pending_count = 0;
$total_collected = 0;

foreach ($students as $student) {
    if ($student['status'] == 'Paid') {
        $paid_count++;
        $total_collected += $student['amount_paid'];
    } else {
        $pending_count++;
    }
}

$collection_rate = $total_students > 0 ? round(($paid_count / $total_students) * 100, 1) : 0;

$page_title = "Course Payments";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-file-invoice me-2"></i>Course Payments: <?php echo $fee['class_name']; ?>
        </h2>
        <div class="user-info">
            <span>Welcome, <?php echo $_SESSION['full_name']; ?></span>
            <div class="avatar">
                <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
            </div>
        </div>
    </div>

    <!-- Fee Info -->
    <div class="card mb-4">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0">Fee Information</h5>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-3">
                    <strong>Fee Type:</strong> <?php echo $fee['fee_type']; ?>
                </div>
                <div class="col-md-2">
                    <strong>Amount:</strong> $<?php echo number_format($fee['amount'], 2); ?>
                </div>
                <div class="col-md-2">
                    <strong>Due Date:</strong> <?php echo date('M d, Y', strtotime($fee['due_date'])); ?>
                </div>
                <div class="col-md-2">
                    <strong>Semester:</strong> <?php echo $fee['semester']; ?>
                </div>
                <div class="col-md-3">
                    <strong>Academic Year:</strong> <?php echo $fee['academic_year']; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Statistics Cards -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card stat-card bg-primary text-white">
                <div class="card-body">
                    <div class="stat-title">Total Students</div>
                    <div class="stat-value"><?php echo $total_students; ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-success text-white">
                <div class="card-body">
                    <div class="stat-title">Paid</div>
                    <div class="stat-value"><?php echo $paid_count; ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-warning text-white">
                <div class="card-body">
                    <div class="stat-title">Pending</div>
                    <div class="stat-value"><?php echo $pending_count; ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-info text-white">
                <div class="card-body">
                    <div class="stat-title">Collection Rate</div>
                    <div class="stat-value"><?php echo $collection_rate; ?>%</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Students Payment Table -->
    <div class="card">
        <div class="card-header bg-success text-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Student Payments</h5>
            <span class="badge bg-light text-dark">Total Collected: $<?php echo number_format($total_collected, 2); ?></span>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Student ID</th>
                            <th>Student Name</th>
                            <th>Amount</th>
                            <th>Payment Date</th>
                            <th>Method</th>
                            <th>Status</th>
                            <th>Transaction ID</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($students as $student): ?>
                        <tr>
                            <td><?php echo $student['student_id']; ?></td>
                            <td><strong><?php echo $student['full_name']; ?></strong></td>
                            <td>
                                <?php if ($student['status'] == 'Paid'): ?>
                                    $<?php echo number_format($student['amount_paid'], 2); ?>
                                <?php else: ?>
                                    $<?php echo number_format($fee['amount'], 2); ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php echo $student['payment_date'] ? date('M d, Y', strtotime($student['payment_date'])) : '-'; ?>
                            </td>
                            <td><?php echo $student['payment_method'] ?? '-'; ?></td>
                            <td>
                                <span class="badge bg-<?php 
                                    echo $student['status'] == 'Paid' ? 'success' : 
                                        ($student['status'] == 'Pending' ? 'warning' : 'secondary'); 
                                ?>">
                                    <?php echo $student['status'] ?? 'Pending'; ?>
                                </span>
                            </td>
                            <td><small><?php echo $student['transaction_id'] ?? '-'; ?></small></td>
                            <td>
                                <?php if ($student['status'] != 'Paid'): ?>
                                    <a href="record_payment.php?student_id=<?php echo $student['id']; ?>&fee_id=<?php echo $fee_id; ?>" 
                                       class="btn btn-sm btn-success">
                                        <i class="fas fa-dollar-sign"></i> Record Payment
                                    </a>
                                <?php else: ?>
                                    <button class="btn btn-sm btn-info" onclick="viewReceipt(<?php echo $student['payment_id']; ?>)">
                                        <i class="fas fa-receipt"></i> Receipt
                                    </button>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<style>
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
</style>

<?php require_once '../includes/footer.php'; ?>