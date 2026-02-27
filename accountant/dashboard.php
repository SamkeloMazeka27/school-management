<?php
// accountant/dashboard.php
require_once '../config/database.php';
require_once '../includes/header.php';
require_once '../includes/functions.php';

checkRole(['accountant']);

$database = new Database();
$db = $database->getConnection();

// Get accountant information
$user_id = $_SESSION['user_id'];
$query = "SELECT a.*, u.full_name, u.email 
          FROM accountants a 
          JOIN users u ON a.user_id = u.id 
          WHERE a.user_id = :user_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$accountant = $stmt->fetch(PDO::FETCH_ASSOC);

// Store accountant ID in session if not already set
if (!isset($_SESSION['accountant_db_id']) && $accountant) {
    $_SESSION['accountant_db_id'] = $accountant['id'];
}

$search = isset($_GET['search']) ? $_GET['search'] : '';
$student = null;
$payments = [];
$results = [];
$students = [];

if (!empty($search)) {
    // Search for student by name or ID
    $query = "SELECT s.*, u.full_name, u.email, c.class_name
              FROM students s
              JOIN users u ON s.user_id = u.id
              LEFT JOIN classes c ON s.class_id = c.id
              WHERE u.full_name LIKE :search OR s.student_id LIKE :search
              ORDER BY u.full_name";
    $stmt = $db->prepare($query);
    $stmt->bindValue(':search', "%$search%");
    $stmt->execute();
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// If a specific student is selected
if (isset($_GET['student_id'])) {
    $student_id = $_GET['student_id'];
    
    // Get student details
    $query = "SELECT s.*, u.full_name, u.email, c.class_name
              FROM students s
              JOIN users u ON s.user_id = u.id
              LEFT JOIN classes c ON s.class_id = c.id
              WHERE s.id = :student_id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':student_id', $student_id);
    $stmt->execute();
    $student = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Get payments
    $query = "SELECT p.*, f.fee_type
              FROM payments p
              JOIN fees f ON p.fee_id = f.id
              WHERE p.student_id = :student_id
              ORDER BY p.payment_date DESC";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':student_id', $student_id);
    $stmt->execute();
    $payments = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get results
    $query = "SELECT er.*, e.exam_name, e.exam_date, e.total_marks, sub.subject_name
              FROM exam_results er
              JOIN exams e ON er.exam_id = e.id
              JOIN subjects sub ON e.subject_id = sub.id
              WHERE er.student_id = :student_id
              ORDER BY e.exam_date DESC";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':student_id', $student_id);
    $stmt->execute();
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Get summary statistics
$stats = [];

// Total collections today
$query = "SELECT SUM(amount_paid) as total FROM payments WHERE DATE(payment_date) = CURDATE() AND status = 'Paid'";
$stmt = $db->prepare($query);
$stmt->execute();
$stats['today'] = $stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;

// Total collections this month
$query = "SELECT SUM(amount_paid) as total FROM payments WHERE MONTH(payment_date) = MONTH(CURDATE()) AND YEAR(payment_date) = YEAR(CURDATE()) AND status = 'Paid'";
$stmt = $db->prepare($query);
$stmt->execute();
$stats['month'] = $stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;

// Total pending payments
$query = "SELECT COUNT(*) as count, SUM(amount_paid) as total FROM payments WHERE status = 'Pending'";
$stmt = $db->prepare($query);
$stmt->execute();
$pending = $stmt->fetch(PDO::FETCH_ASSOC);
$stats['pending_count'] = $pending['count'] ?? 0;
$stats['pending_total'] = $pending['total'] ?? 0;

// Total students
$query = "SELECT COUNT(*) as count FROM students";
$stmt = $db->prepare($query);
$stmt->execute();
$stats['students'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'] ?? 0;

$page_title = "Accountant Dashboard";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-calculator me-2"></i>Accountant Dashboard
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
                    <div class="stat-title">Today's Collections</div>
                    <div class="stat-value">$<?php echo number_format($stats['today'], 2); ?></div>
                    <i class="fas fa-calendar-day stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-success text-white">
                <div class="card-body">
                    <div class="stat-title">This Month</div>
                    <div class="stat-value">$<?php echo number_format($stats['month'], 2); ?></div>
                    <i class="fas fa-calendar-alt stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-warning text-white">
                <div class="card-body">
                    <div class="stat-title">Pending Payments</div>
                    <div class="stat-value"><?php echo $stats['pending_count']; ?></div>
                    <small>$<?php echo number_format($stats['pending_total'], 2); ?></small>
                    <i class="fas fa-clock stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-info text-white">
                <div class="card-body">
                    <div class="stat-title">Total Students</div>
                    <div class="stat-value"><?php echo $stats['students']; ?></div>
                    <i class="fas fa-users stat-icon"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Search Bar -->
    <div class="card mb-4">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0">Search Student Records</h5>
        </div>
        <div class="card-body">
            <form method="GET" class="row">
                <div class="col-md-10">
                    <input type="text" name="search" class="form-control form-control-lg" 
                           placeholder="Search by student name or ID..." value="<?php echo htmlspecialchars($search); ?>">
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary btn-lg w-100">
                        <i class="fas fa-search me-2"></i>Search
                    </button>
                </div>
            </form>
        </div>
    </div>

    <?php if (!empty($search) && isset($students)): ?>
        <!-- Search Results -->
        <div class="card mb-4">
            <div class="card-header bg-info text-white">
                <h5 class="mb-0">Search Results</h5>
            </div>
            <div class="card-body">
                <?php if (count($students) > 0): ?>
                    <div class="list-group">
                        <?php foreach ($students as $s): ?>
                        <a href="?student_id=<?php echo $s['id']; ?>" class="list-group-item list-group-item-action">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <strong><?php echo $s['full_name']; ?></strong>
                                    <br>
                                    <small>ID: <?php echo $s['student_id']; ?> | Class: <?php echo $s['class_name'] ?? 'N/A'; ?></small>
                                </div>
                                <span class="badge bg-primary">View Details</span>
                            </div>
                        </a>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="text-muted">No students found matching "<?php echo htmlspecialchars($search); ?>"</p>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($student): ?>
        <!-- Student Details -->
        <div class="card mb-4">
            <div class="card-header bg-success text-white">
                <h5 class="mb-0">Student Information</h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-3">
                        <strong>Name:</strong> <?php echo $student['full_name']; ?>
                    </div>
                    <div class="col-md-3">
                        <strong>Student ID:</strong> <?php echo $student['student_id']; ?>
                    </div>
                    <div class="col-md-3">
                        <strong>Class:</strong> <?php echo $student['class_name'] ?? 'N/A'; ?>
                    </div>
                    <div class="col-md-3">
                        <strong>Email:</strong> <?php echo $student['email']; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Two Column Layout -->
        <div class="row">
            <!-- Fees Column -->
            <div class="col-md-6">
                <div class="card mb-4">
                    <div class="card-header bg-success text-white">
                        <h5 class="mb-0"><i class="fas fa-money-bill me-2"></i>Payment History</h5>
                    </div>
                    <div class="card-body">
                        <?php if (count($payments) > 0): ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Date</th>
                                            <th>Fee Type</th>
                                            <th>Amount</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($payments as $p): ?>
                                        <tr>
                                            <td><?php echo date('M d, Y', strtotime($p['payment_date'])); ?></td>
                                            <td><?php echo $p['fee_type']; ?></td>
                                            <td>$<?php echo number_format($p['amount_paid'], 2); ?></td>
                                            <td>
                                                <span class="badge bg-<?php echo $p['status'] == 'Paid' ? 'success' : 'warning'; ?>">
                                                    <?php echo $p['status']; ?>
                                                </span>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <p class="text-muted">No payment records found.</p>
                        <?php endif; ?>
                        
                        <div class="mt-3">
                            <a href="record_payment.php?student_id=<?php echo $student['id']; ?>" class="btn btn-success">
                                <i class="fas fa-plus-circle me-2"></i>Record New Payment
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Results Column -->
            <div class="col-md-6">
                <div class="card mb-4">
                    <div class="card-header bg-info text-white">
                        <h5 class="mb-0"><i class="fas fa-file-alt me-2"></i>Exam Results</h5>
                    </div>
                    <div class="card-body">
                        <?php if (count($results) > 0): ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Exam</th>
                                            <th>Subject</th>
                                            <th>Marks</th>
                                            <th>Grade</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($results as $r): ?>
                                        <tr>
                                            <td><?php echo $r['exam_name']; ?></td>
                                            <td><?php echo $r['subject_name']; ?></td>
                                            <td><?php echo $r['marks_obtained']; ?>/<?php echo $r['total_marks']; ?></td>
                                            <td><span class="badge bg-info"><?php echo $r['grade']; ?></span></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <p class="text-muted">No exam results found.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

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

.card {
    border-radius: 15px;
    border: none;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
}

.card-header {
    border-radius: 15px 15px 0 0 !important;
    font-weight: 600;
}

.list-group-item {
    transition: all 0.3s;
}

.list-group-item:hover {
    transform: translateX(5px);
    background-color: #f8f9fc;
}

.badge {
    padding: 8px 12px;
    font-size: 12px;
}
</style>

<?php require_once '../includes/footer.php'; ?>