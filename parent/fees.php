<?php
require_once '../config/database.php';
require_once '../includes/header.php';
require_once '../includes/functions.php';

checkRole(['parent']);

$database = new Database();
$db = $database->getConnection();

// Get parent information
$user_id = $_SESSION['user_id'];
$query = "SELECT p.* FROM parents p WHERE p.user_id = :user_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$parent = $stmt->fetch(PDO::FETCH_ASSOC);

// Get all children
$query = "SELECT s.*, u.full_name, u.email,
          c.class_name
          FROM students s
          JOIN users u ON s.user_id = u.id
          LEFT JOIN classes c ON s.class_id = c.id
          WHERE s.parent_id = :parent_id OR s.id = :child_id
          ORDER BY u.full_name";
$stmt = $db->prepare($query);
$stmt->bindParam(':parent_id', $parent['id']);
$stmt->bindParam(':child_id', $parent['child_id']);
$stmt->execute();
$children = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate total fees across all children
$total_paid_all = 0;
$total_pending_all = 0;

$page_title = "All Children Fees";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-money-bill me-2"></i>All Children Fees
        </h2>
        <div class="user-info">
            <span>Welcome, <?php echo $_SESSION['full_name']; ?></span>
            <div class="avatar">
                <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
            </div>
        </div>
    </div>

    <?php if (count($children) > 0): ?>
        <?php foreach ($children as $child): 
            // Get fees for this child
            $query = "SELECT f.*, 
                      p.id as payment_id, p.amount_paid, p.payment_date, p.status as payment_status
                      FROM fees f
                      LEFT JOIN payments p ON f.id = p.fee_id AND p.student_id = :student_id
                      WHERE f.class_id IS NULL OR f.class_id IN (
                          SELECT class_id FROM students WHERE id = :student_id2
                      )
                      ORDER BY f.due_date ASC";
            $stmt = $db->prepare($query);
            $stmt->bindParam(':student_id', $child['id']);
            $stmt->bindParam(':student_id2', $child['id']);
            $stmt->execute();
            $fees = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Calculate totals for this child
            $paid = 0;
            $pending = 0;
            foreach ($fees as $fee) {
                if ($fee['payment_status'] == 'Paid') {
                    $paid += $fee['amount_paid'];
                } else {
                    $pending += $fee['amount'];
                }
            }
            $total_paid_all += $paid;
            $total_pending_all += $pending;
        ?>
        <div class="card mb-4">
            <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
                <h5 class="mb-0">
                    <i class="fas fa-child me-2"></i><?php echo $child['full_name']; ?> 
                    <small>(<?php echo $child['student_id']; ?>)</small>
                </h5>
                <div>
                    <span class="badge bg-success me-2">Paid: $<?php echo number_format($paid, 2); ?></span>
                    <span class="badge bg-warning">Pending: $<?php echo number_format($pending, 2); ?></span>
                </div>
                <a href="child_fees.php?student_id=<?php echo $child['id']; ?>" class="btn btn-sm btn-light">
                    View Details
                </a>
            </div>
            <div class="card-body">
                <?php if (count($fees) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>Fee Type</th>
                                <th>Amount</th>
                                <th>Due Date</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach (array_slice($fees, 0, 3) as $fee): 
                                $status = $fee['payment_status'] ?? 'Pending';
                                if ($status == 'Pending' && strtotime($fee['due_date']) < time()) {
                                    $status = 'Overdue';
                                }
                            ?>
                            <tr>
                                <td><?php echo $fee['fee_type']; ?></td>
                                <td>$<?php echo number_format($fee['amount'], 2); ?></td>
                                <td><?php echo date('M d, Y', strtotime($fee['due_date'])); ?></td>
                                <td>
                                    <span class="badge bg-<?php 
                                        echo $status == 'Paid' ? 'success' : 
                                            ($status == 'Pending' ? 'warning' : 'danger'); 
                                    ?>">
                                        <?php echo $status; ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php if (count($fees) > 3): ?>
                    <p class="text-muted small mt-2">And <?php echo count($fees) - 3; ?> more items...</p>
                    <?php endif; ?>
                </div>
                <?php else: ?>
                <p class="text-muted">No fee records found.</p>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>

        <!-- Overall Summary -->
        <div class="card">
            <div class="card-header bg-info text-white">
                <h5 class="mb-0">Overall Summary</h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-6">
                        <div class="card bg-success text-white">
                            <div class="card-body text-center">
                                <h6>Total Paid (All Children)</h6>
                                <h3>$<?php echo number_format($total_paid_all, 2); ?></h3>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card bg-warning text-white">
                            <div class="card-body text-center">
                                <h6>Total Pending (All Children)</h6>
                                <h3>$<?php echo number_format($total_pending_all, 2); ?></h3>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    <?php else: ?>
        <div class="alert alert-info">
            <i class="fas fa-info-circle me-2"></i>
            No children found.
        </div>
    <?php endif; ?>
</div>

<?php require_once '../includes/footer.php'; ?>