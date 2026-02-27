<?php
require_once '../config/database.php';
require_once '../includes/header.php';

checkRole(['accountant']);

$database = new Database();
$db = $database->getConnection();

// Get accountant information
$user_id = $_SESSION['user_id'];
$query = "SELECT a.*, u.full_name 
          FROM accountants a 
          JOIN users u ON a.user_id = u.id 
          WHERE a.user_id = :user_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$accountant = $stmt->fetch(PDO::FETCH_ASSOC);

// Get search parameters
$search = isset($_GET['search']) ? $_GET['search'] : '';
$class_filter = isset($_GET['class']) ? $_GET['class'] : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';

// Get all classes for filter
$query = "SELECT DISTINCT c.id, c.class_name, c.section 
          FROM classes c
          ORDER BY c.class_name, c.section";
$stmt = $db->prepare($query);
$stmt->execute();
$classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Build query for students with payment info
$query = "SELECT s.id, s.student_id, 
          u.full_name, u.email,
          c.class_name, c.section,
          (SELECT COUNT(*) FROM payments WHERE student_id = s.id) as total_payments,
          (SELECT SUM(amount_paid) FROM payments WHERE student_id = s.id AND status = 'Paid') as total_paid,
          (SELECT SUM(amount_paid) FROM payments WHERE student_id = s.id AND status = 'Pending') as total_pending,
          (SELECT SUM(amount_paid) FROM payments WHERE student_id = s.id AND status = 'Overdue') as total_overdue,
          (SELECT MAX(payment_date) FROM payments WHERE student_id = s.id) as last_payment
          FROM students s
          JOIN users u ON s.user_id = u.id
          LEFT JOIN classes c ON s.class_id = c.id
          WHERE 1=1";

$params = [];

if (!empty($search)) {
    $query .= " AND (u.full_name LIKE :search OR s.student_id LIKE :search OR u.email LIKE :search)";
    $params[':search'] = "%$search%";
}

if (!empty($class_filter)) {
    $query .= " AND s.class_id = :class_id";
    $params[':class_id'] = $class_filter;
}

$query .= " ORDER BY u.full_name";

$stmt = $db->prepare($query);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->execute();
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get selected student details
$selected_student_id = isset($_GET['student_id']) ? $_GET['student_id'] : null;
$selected_student = null;
$payments = [];
$fee_summary = [];

if ($selected_student_id) {
    // Get student details
    foreach ($students as $student) {
        if ($student['id'] == $selected_student_id) {
            $selected_student = $student;
            break;
        }
    }
    
    // Get all payments for this student
    $query = "SELECT p.*, f.fee_type, f.amount as fee_amount, f.due_date,
              u.full_name as received_by_name
              FROM payments p
              JOIN fees f ON p.fee_id = f.id
              LEFT JOIN users u ON p.received_by = u.id
              WHERE p.student_id = :student_id
              ORDER BY p.payment_date DESC";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':student_id', $selected_student_id);
    $stmt->execute();
    $payments = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get fee summary by type
    $query = "SELECT f.fee_type, 
              COUNT(*) as total_count,
              SUM(CASE WHEN p.status = 'Paid' THEN 1 ELSE 0 END) as paid_count,
              SUM(CASE WHEN p.status = 'Paid' THEN p.amount_paid ELSE 0 END) as paid_amount,
              SUM(CASE WHEN p.status = 'Pending' THEN 1 ELSE 0 END) as pending_count,
              SUM(CASE WHEN p.status = 'Pending' THEN p.amount_paid ELSE 0 END) as pending_amount
              FROM fees f
              LEFT JOIN payments p ON f.id = p.fee_id AND p.student_id = :student_id
              GROUP BY f.id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':student_id', $selected_student_id);
    $stmt->execute();
    $fee_summary = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$page_title = "Student Payments";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-money-bill me-2"></i>Student Payments
        </h2>
        <div class="user-info">
            <span>Welcome, <?php echo $_SESSION['full_name']; ?></span>
            <div class="avatar">
                <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
            </div>
        </div>
    </div>

    <!-- Search and Filter -->
    <div class="row mb-4">
        <div class="col-md-12">
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0"><i class="fas fa-search me-2"></i>Search Students</h5>
                </div>
                <div class="card-body">
                    <form method="GET" action="" class="row">
                        <div class="col-md-5">
                            <input type="text" name="search" class="form-control" 
                                   placeholder="Search by name, ID, or email..." 
                                   value="<?php echo htmlspecialchars($search); ?>">
                        </div>
                        <div class="col-md-3">
                            <select name="class" class="form-control">
                                <option value="">All Classes</option>
                                <?php foreach ($classes as $class): ?>
                                <option value="<?php echo $class['id']; ?>" <?php echo $class_filter == $class['id'] ? 'selected' : ''; ?>>
                                    <?php echo $class['class_name'] . ' ' . $class['section']; ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-primary w-100">
                                <i class="fas fa-search me-2"></i>Search
                            </button>
                        </div>
                        <div class="col-md-2">
                            <a href="?" class="btn btn-secondary w-100">
                                <i class="fas fa-redo me-2"></i>Reset
                            </a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Students List -->
    <div class="row">
        <div class="col-md-<?php echo $selected_student ? '5' : '12'; ?>">
            <div class="table-container">
                <div class="table-header">
                    <h3 class="table-title">
                        <i class="fas fa-users me-2"></i>
                        Students (<?php echo count($students); ?>)
                    </h3>
                    <span class="badge bg-info">Click on a student to view details</span>
                </div>

                <?php if (count($students) > 0): ?>
                <div class="table-responsive" style="max-height: 500px; overflow-y: auto;">
                    <table class="table table-hover">
                        <thead class="sticky-top bg-white">
                            <tr>
                                <th>Student ID</th>
                                <th>Name</th>
                                <th>Class</th>
                                <th>Total Paid</th>
                                <th>Pending</th>
                                <th>Last Payment</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($students as $student): ?>
                            <tr class="<?php echo $selected_student_id == $student['id'] ? 'table-primary' : ''; ?>">
                                <td><strong><?php echo $student['student_id']; ?></strong></td>
                                <td><?php echo $student['full_name']; ?></td>
                                <td><?php echo $student['class_name'] . ' ' . $student['section']; ?></td>
                                <td class="text-success">
                                    $<?php echo number_format($student['total_paid'] ?? 0, 2); ?>
                                </td>
                                <td>
                                    <?php if (($student['total_pending'] ?? 0) > 0): ?>
                                        <span class="text-warning">$<?php echo number_format($student['total_pending'], 2); ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php echo $student['last_payment'] ? date('M d, Y', strtotime($student['last_payment'])) : 'Never'; ?>
                                </td>
                                <td>
                                    <a href="?student_id=<?php echo $student['id']; ?>&search=<?php echo urlencode($search); ?>&class=<?php echo $class_filter; ?>" 
                                       class="btn btn-sm btn-primary">
                                        <i class="fas fa-eye"></i> View
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                    <p class="text-muted text-center py-4">No students found.</p>
                <?php endif; ?>
            </div>
        </div>

        <!-- Student Payment Details -->
        <?php if ($selected_student): ?>
        <div class="col-md-7">
            <!-- Student Summary -->
            <div class="stat-card info mb-4">
                <div class="row">
                    <div class="col-md-4">
                        <strong>Student:</strong> <?php echo $selected_student['full_name']; ?>
                    </div>
                    <div class="col-md-3">
                        <strong>ID:</strong> <?php echo $selected_student['student_id']; ?>
                    </div>
                    <div class="col-md-3">
                        <strong>Class:</strong> <?php echo $selected_student['class_name'] . ' ' . $selected_student['section']; ?>
                    </div>
                    <div class="col-md-2">
                        <strong>Email:</strong> <?php echo $selected_student['email']; ?>
                    </div>
                </div>
            </div>

            <!-- Payment Summary Cards -->
            <div class="row mb-4">
                <div class="col-md-4">
                    <div class="stat-card success">
                        <div class="stat-title">Total Paid</div>
                        <div class="stat-value">$<?php echo number_format($selected_student['total_paid'] ?? 0, 2); ?></div>
                        <i class="fas fa-check-circle stat-icon"></i>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="stat-card warning">
                        <div class="stat-title">Pending</div>
                        <div class="stat-value">$<?php echo number_format($selected_student['total_pending'] ?? 0, 2); ?></div>
                        <i class="fas fa-clock stat-icon"></i>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="stat-card danger">
                        <div class="stat-title">Overdue</div>
                        <div class="stat-value">$<?php echo number_format($selected_student['total_overdue'] ?? 0, 2); ?></div>
                        <i class="fas fa-exclamation-triangle stat-icon"></i>
                    </div>
                </div>
            </div>

            <!-- Fee Summary Table -->
            <div class="table-container mb-4">
                <h5 class="mb-3">Fee Summary by Type</h5>
                <table class="table table-sm">
                    <thead>
                        <tr>
                            <th>Fee Type</th>
                            <th>Paid</th>
                            <th>Pending</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($fee_summary as $fee): ?>
                        <tr>
                            <td><strong><?php echo $fee['fee_type']; ?></strong></td>
                            <td class="text-success">$<?php echo number_format($fee['paid_amount'] ?? 0, 2); ?></td>
                            <td class="text-warning">$<?php echo number_format($fee['pending_amount'] ?? 0, 2); ?></td>
                            <td>
                                <?php if ($fee['pending_amount'] > 0): ?>
                                    <span class="badge bg-warning">Pending</span>
                                <?php else: ?>
                                    <span class="badge bg-success">Fully Paid</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Payment History -->
            <div class="table-container">
                <div class="table-header">
                    <h5 class="mb-0">Payment History</h5>
                    <a href="record_payment.php?student_id=<?php echo $selected_student_id; ?>" class="btn btn-sm btn-success">
                        <i class="fas fa-plus-circle me-1"></i>Record Payment
                    </a>
                </div>
                
                <?php if (count($payments) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Fee Type</th>
                                <th>Amount</th>
                                <th>Method</th>
                                <th>Status</th>
                                <th>Received By</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($payments as $payment): ?>
                            <tr>
                                <td><?php echo date('M d, Y', strtotime($payment['payment_date'])); ?></td>
                                <td><?php echo $payment['fee_type']; ?></td>
                                <td><strong>$<?php echo number_format($payment['amount_paid'], 2); ?></strong></td>
                                <td><?php echo $payment['payment_method']; ?></td>
                                <td>
                                    <span class="badge bg-<?php 
                                        echo $payment['status'] == 'Paid' ? 'success' : 
                                            ($payment['status'] == 'Pending' ? 'warning' : 'danger'); 
                                    ?>">
                                        <?php echo $payment['status']; ?>
                                    </span>
                                </td>
                                <td><?php echo $payment['received_by_name'] ?? 'System'; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                    <p class="text-muted text-center py-3">No payment records found.</p>
                <?php endif; ?>
            </div>

            <!-- Quick Actions -->
            <div class="row mt-3">
                <div class="col-md-6">
                    <a href="print_statement.php?student_id=<?php echo $selected_student_id; ?>" class="btn btn-outline-info w-100">
                        <i class="fas fa-print me-2"></i>Print Statement
                    </a>
                </div>
                <div class="col-md-6">
                    <a href="email_statement.php?student_id=<?php echo $selected_student_id; ?>" class="btn btn-outline-primary w-100">
                        <i class="fas fa-envelope me-2"></i>Email Statement
                    </a>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<style>
.sticky-top {
    position: sticky;
    top: 0;
    z-index: 10;
}

.table-responsive {
    border-radius: 10px;
}

.table-primary {
    background-color: #e8f4fd !important;
}

.stat-card {
    margin-bottom: 0;
}

.btn-group .btn {
    margin-right: 5px;
}

.card-header {
    font-weight: 600;
}
</style>

<?php require_once '../includes/footer.php'; ?>