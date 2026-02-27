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

// Handle fee creation/update/deletion
$message = '';
$error = '';

// Get all classes for filter
$classes_query = "SELECT * FROM classes ORDER BY class_name";
$classes_stmt = $db->prepare($classes_query);
$classes_stmt->execute();
$classes = $classes_stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['add_fee'])) {
        $fee_type = $_POST['fee_type'];
        $amount = $_POST['amount'];
        $class_id = !empty($_POST['class_id']) ? $_POST['class_id'] : null;
        $due_date = $_POST['due_date'];
        $description = $_POST['description'];
        $academic_year = date('Y') . '-' . (date('Y') + 1);
        $semester = $_POST['semester'] ?? 1;
        
        try {
            $query = "INSERT INTO fees (fee_type, amount, class_id, due_date, description, academic_year, semester) 
                      VALUES (?, ?, ?, ?, ?, ?, ?)";
            $stmt = $db->prepare($query);
            $stmt->execute([$fee_type, $amount, $class_id, $due_date, $description, $academic_year, $semester]);
            $message = "Fee added successfully!";
        } catch (Exception $e) {
            $error = "Error adding fee: " . $e->getMessage();
        }
    } elseif (isset($_POST['update_fee'])) {
        $fee_id = $_POST['fee_id'];
        $fee_type = $_POST['fee_type'];
        $amount = $_POST['amount'];
        $class_id = !empty($_POST['class_id']) ? $_POST['class_id'] : null;
        $due_date = $_POST['due_date'];
        $description = $_POST['description'];
        $semester = $_POST['semester'] ?? 1;
        
        try {
            $query = "UPDATE fees SET fee_type = ?, amount = ?, class_id = ?, due_date = ?, description = ?, semester = ? WHERE id = ?";
            $stmt = $db->prepare($query);
            $stmt->execute([$fee_type, $amount, $class_id, $due_date, $description, $semester, $fee_id]);
            $message = "Fee updated successfully!";
        } catch (Exception $e) {
            $error = "Error updating fee: " . $e->getMessage();
        }
    } elseif (isset($_POST['delete_fee'])) {
        $fee_id = $_POST['fee_id'];
        
        try {
            // Check if fee has payments
            $check = $db->prepare("SELECT COUNT(*) as count FROM payments WHERE fee_id = ?");
            $check->execute([$fee_id]);
            $payment_count = $check->fetch(PDO::FETCH_ASSOC)['count'];
            
            if ($payment_count > 0) {
                $error = "Cannot delete fee with existing payments.";
            } else {
                $query = "DELETE FROM fees WHERE id = ?";
                $stmt = $db->prepare($query);
                $stmt->execute([$fee_id]);
                $message = "Fee deleted successfully!";
            }
        } catch (Exception $e) {
            $error = "Error deleting fee: " . $e->getMessage();
        }
    }
}

// Get filter parameters
$class_filter = isset($_GET['class']) ? $_GET['class'] : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';

// Build query for fees
$query = "SELECT f.*, c.class_name,
          (SELECT COUNT(*) FROM payments WHERE fee_id = f.id) as payment_count,
          (SELECT SUM(amount_paid) FROM payments WHERE fee_id = f.id AND status = 'Paid') as total_collected
          FROM fees f
          LEFT JOIN classes c ON f.class_id = c.id
          WHERE 1=1";

$params = [];

if (!empty($class_filter)) {
    $query .= " AND f.class_id = :class_id";
    $params[':class_id'] = $class_filter;
}

$query .= " ORDER BY f.due_date DESC";

$stmt = $db->prepare($query);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->execute();
$fees = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Manage Fees";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-money-bill me-2"></i>Manage Fees
        </h2>
        <div class="user-info">
            <span>Welcome, <?php echo $_SESSION['full_name']; ?></span>
            <div class="avatar">
                <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
            </div>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-success"><?php echo $message; ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-danger"><?php echo $error; ?></div>
    <?php endif; ?>

    <!-- Add Fee Button -->
    <div class="mb-3">
        <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addFeeModal">
            <i class="fas fa-plus-circle me-2"></i>Add New Fee
        </button>
    </div>

    <!-- Filters -->
    <div class="card mb-4">
        <div class="card-body">
            <form method="GET" class="row">
                <div class="col-md-4">
                    <label class="form-label">Filter by Class</label>
                    <select name="class" class="form-control">
                        <option value="">All Classes</option>
                        <?php foreach ($classes as $class): ?>
                        <option value="<?php echo $class['id']; ?>" <?php echo $class_filter == $class['id'] ? 'selected' : ''; ?>>
                            <?php echo $class['class_name']; ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">&nbsp;</label>
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="fas fa-filter me-2"></i>Apply Filter
                    </button>
                </div>
                <div class="col-md-4">
                    <label class="form-label">&nbsp;</label>
                    <a href="fees.php" class="btn btn-secondary w-100">Clear Filter</a>
                </div>
            </form>
        </div>
    </div>

    <!-- Fees Table -->
    <div class="card">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0">Fee List</h5>
        </div>
        <div class="card-body">
            <?php if (count($fees) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Fee Type</th>
                                <th>Amount</th>
                                <th>Class</th>
                                <th>Due Date</th>
                                <th>Semester</th>
                                <th>Payments</th>
                                <th>Collected</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($fees as $fee): 
                                $status = strtotime($fee['due_date']) < time() ? 'Overdue' : 'Active';
                                $status_color = $status == 'Overdue' ? 'danger' : 'success';
                            ?>
                            <tr>
                                <td><strong><?php echo $fee['fee_type']; ?></strong></td>
                                <td>$<?php echo number_format($fee['amount'], 2); ?></td>
                                <td><?php echo $fee['class_name'] ?? 'All Classes'; ?></td>
                                <td>
                                    <?php echo date('M d, Y', strtotime($fee['due_date'])); ?>
                                    <br><span class="badge bg-<?php echo $status_color; ?>"><?php echo $status; ?></span>
                                </td>
                                <td>Semester <?php echo $fee['semester']; ?></td>
                                <td>
                                    <span class="badge bg-info"><?php echo $fee['payment_count']; ?> payments</span>
                                </td>
                                <td>$<?php echo number_format($fee['total_collected'] ?? 0, 2); ?></td>
                                <td>
                                    <button class="btn btn-sm btn-info" onclick="editFee(<?php echo htmlspecialchars(json_encode($fee)); ?>)">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <button class="btn btn-sm btn-danger" onclick="deleteFee(<?php echo $fee['id']; ?>)">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                    <a href="payments.php?fee_id=<?php echo $fee['id']; ?>" class="btn btn-sm btn-success">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-muted text-center py-4">No fees found.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Add Fee Modal -->
<div class="modal fade" id="addFeeModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add New Fee</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="add_fee" value="1">
                    
                    <div class="mb-3">
                        <label class="form-label">Fee Type *</label>
                        <input type="text" class="form-control" name="fee_type" required 
                               placeholder="e.g., Tuition Fee, Laboratory Fee">
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Amount ($) *</label>
                        <input type="number" class="form-control" name="amount" required min="0" step="0.01">
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Class (Optional)</label>
                        <select class="form-control" name="class_id">
                            <option value="">All Classes</option>
                            <?php foreach ($classes as $class): ?>
                            <option value="<?php echo $class['id']; ?>">
                                <?php echo $class['class_name']; ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Due Date *</label>
                        <input type="date" class="form-control" name="due_date" required 
                               value="<?php echo date('Y-m-d', strtotime('+30 days')); ?>">
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Semester</label>
                        <select class="form-control" name="semester">
                            <option value="1">Semester 1</option>
                            <option value="2">Semester 2</option>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea class="form-control" name="description" rows="3" 
                                  placeholder="Additional details about this fee..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add Fee</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Fee Modal -->
<div class="modal fade" id="editFeeModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit Fee</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="update_fee" value="1">
                    <input type="hidden" name="fee_id" id="edit_fee_id">
                    
                    <div class="mb-3">
                        <label class="form-label">Fee Type *</label>
                        <input type="text" class="form-control" name="fee_type" id="edit_fee_type" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Amount ($) *</label>
                        <input type="number" class="form-control" name="amount" id="edit_amount" required min="0" step="0.01">
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Class (Optional)</label>
                        <select class="form-control" name="class_id" id="edit_class_id">
                            <option value="">All Classes</option>
                            <?php foreach ($classes as $class): ?>
                            <option value="<?php echo $class['id']; ?>">
                                <?php echo $class['class_name']; ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Due Date *</label>
                        <input type="date" class="form-control" name="due_date" id="edit_due_date" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Semester</label>
                        <select class="form-control" name="semester" id="edit_semester">
                            <option value="1">Semester 1</option>
                            <option value="2">Semester 2</option>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea class="form-control" name="description" id="edit_description" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Update Fee</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div class="modal fade" id="deleteFeeModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Confirm Delete</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to delete this fee? This action cannot be undone.</p>
                <p class="text-danger"><small>Note: Fees with existing payments cannot be deleted.</small></p>
            </div>
            <div class="modal-footer">
                <form method="POST">
                    <input type="hidden" name="delete_fee" value="1">
                    <input type="hidden" name="fee_id" id="delete_fee_id">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Delete</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
function editFee(fee) {
    document.getElementById('edit_fee_id').value = fee.id;
    document.getElementById('edit_fee_type').value = fee.fee_type;
    document.getElementById('edit_amount').value = fee.amount;
    document.getElementById('edit_class_id').value = fee.class_id || '';
    document.getElementById('edit_due_date').value = fee.due_date;
    document.getElementById('edit_semester').value = fee.semester || '1';
    document.getElementById('edit_description').value = fee.description || '';
    
    new bootstrap.Modal(document.getElementById('editFeeModal')).show();
}

function deleteFee(id) {
    document.getElementById('delete_fee_id').value = id;
    new bootstrap.Modal(document.getElementById('deleteFeeModal')).show();
}
</script>

<?php require_once '../includes/footer.php'; ?>