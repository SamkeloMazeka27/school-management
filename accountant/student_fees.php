<?php
require_once '../config/database.php';
require_once '../includes/header.php';
require_once '../includes/functions.php';

checkRole(['accountant']);

$database = new Database();
$db = $database->getConnection();

// Get all students for dropdown
$query = "SELECT s.id, s.student_id, u.full_name, c.class_name
          FROM students s
          JOIN users u ON s.user_id = u.id
          LEFT JOIN classes c ON s.class_id = c.id
          ORDER BY u.full_name";
$stmt = $db->prepare($query);
$stmt->execute();
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get selected student
$selected_student_id = isset($_GET['student_id']) ? $_GET['student_id'] : null;
$student = null;
$payments = [];
$fees = [];

if ($selected_student_id) {
    // Get student info
    foreach ($students as $s) {
        if ($s['id'] == $selected_student_id) {
            $student = $s;
            break;
        }
    }
    
    // Get fees for this student
    $query = "SELECT f.*, 
              p.id as payment_id, p.amount_paid, p.payment_date, p.status as payment_status,
              p.transaction_id, p.payment_method
              FROM fees f
              LEFT JOIN payments p ON f.id = p.fee_id AND p.student_id = :student_id
              WHERE f.class_id IS NULL OR f.class_id IN (
                  SELECT class_id FROM students WHERE id = :student_id2
              )
              ORDER BY f.due_date";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':student_id', $selected_student_id);
    $stmt->bindParam(':student_id2', $selected_student_id);
    $stmt->execute();
    $fees = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get payment history
    $query = "SELECT p.*, f.fee_type
              FROM payments p
              JOIN fees f ON p.fee_id = f.id
              WHERE p.student_id = :student_id
              ORDER BY p.payment_date DESC";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':student_id', $selected_student_id);
    $stmt->execute();
    $payments = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$page_title = "Student Fees";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-money-bill me-2"></i>Student Fees Management
        </h2>
        <div class="user-info">
            <span>Welcome, <?php echo $_SESSION['full_name']; ?></span>
            <div class="avatar">
                <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
            </div>
        </div>
    </div>

    <!-- Student Selection -->
    <div class="card mb-4">
        <div class="card-body">
            <form method="GET" class="row">
                <div class="col-md-8">
                    <select name="student_id" class="form-control" required>
                        <option value="">Select a student...</option>
                        <?php foreach ($students as $s): ?>
                        <option value="<?php echo $s['id']; ?>" <?php echo $selected_student_id == $s['id'] ? 'selected' : ''; ?>>
                            <?php echo $s['full_name']; ?> (<?php echo $s['student_id']; ?>) - <?php echo $s['class_name']; ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="fas fa-search me-2"></i>View Fees
                    </button>
                </div>
            </form>
        </div>
    </div>

    <?php if ($student): ?>
    <div class="card mb-4">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0"><?php echo $student['full_name']; ?> - Fee Status</h5>
        </div>
        <div class="card-body">
            <div class="row mb-4">
                <div class="col-md-3">
                    <div class="card bg-success text-white">
                        <div class="card-body">
                            <h6>Total Paid</h6>
                            <h3>
                                $<?php 
                                $total_paid = 0;
                                foreach ($payments as $p) {
                                    if ($p['status'] == 'Paid') $total_paid += $p['amount_paid'];
                                }
                                echo number_format($total_paid, 2);
                                ?>
                            </h3>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card bg-warning text-white">
                        <div class="card-body">
                            <h6>Pending</h6>
                            <h3>
                                $<?php 
                                $total_pending = 0;
                                foreach ($fees as $f) {
                                    if (!$f['payment_status'] || $f['payment_status'] == 'Pending') {
                                        $total_pending += $f['amount'];
                                    }
                                }
                                echo number_format($total_pending, 2);
                                ?>
                            </h3>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card bg-danger text-white">
                        <div class="card-body">
                            <h6>Overdue</h6>
                            <h3>
                                $<?php 
                                $total_overdue = 0;
                                foreach ($fees as $f) {
                                    if ((!$f['payment_status'] || $f['payment_status'] == 'Pending') && strtotime($f['due_date']) < time()) {
                                        $total_overdue += $f['amount'];
                                    }
                                }
                                echo number_format($total_overdue, 2);
                                ?>
                            </h3>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card bg-info text-white">
                        <div class="card-body">
                            <h6>Payment Status</h6>
                            <h3>
                                <?php 
                                $paid_count = 0;
                                foreach ($fees as $f) {
                                    if ($f['payment_status'] == 'Paid') $paid_count++;
                                }
                                echo $paid_count . '/' . count($fees);
                                ?>
                            </h3>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Fee Table -->
            <h6 class="mb-3">Fee Breakdown</h6>
            <table class="table table-bordered">
                <thead>
                    <tr>
                        <th>Fee Type</th>
                        <th>Amount</th>
                        <th>Due Date</th>
                        <th>Status</th>
                        <th>Payment Date</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($fees as $fee): 
                        $status = $fee['payment_status'] ?? 'Pending';
                        if ($status == 'Pending' && strtotime($fee['due_date']) < time()) {
                            $status = 'Overdue';
                        }
                    ?>
                    <tr>
                        <td><strong><?php echo $fee['fee_type']; ?></strong></td>
                        <td>$<?php echo number_format($fee['amount'], 2); ?></td>
                        <td><?php echo date('M d, Y', strtotime($fee['due_date'])); ?></td>
                        <td>
                            <span class="badge bg-<?php echo getStatusBadge($status); ?>">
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
                            <?php if ($status != 'Paid'): ?>
                                <button class="btn btn-sm btn-success" onclick="recordPayment(<?php echo $fee['id']; ?>, <?php echo $selected_student_id; ?>)">
                                    <i class="fas fa-plus me-1"></i>Record Payment
                                </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <!-- Send Notice Button -->
            <div class="mt-4">
                <button class="btn btn-primary" onclick="sendNotice(<?php echo $selected_student_id; ?>)">
                    <i class="fas fa-bell me-2"></i>Send Payment Reminder
                </button>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<script>
function recordPayment(feeId, studentId) {
    window.location.href = 'record_payment.php?fee_id=' + feeId + '&student_id=' + studentId;
}

function sendNotice(studentId) {
    window.location.href = 'send_notice.php?student_id=' + studentId;
}
</script>

<?php require_once '../includes/footer.php'; ?>