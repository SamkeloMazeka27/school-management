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

// Get student ID from URL if provided
$selected_student = isset($_GET['student_id']) ? $_GET['student_id'] : '';
$selected_fee = isset($_GET['fee_id']) ? $_GET['fee_id'] : '';
$edit_payment_id = isset($_GET['payment_id']) ? $_GET['payment_id'] : '';

// Get all students for dropdown
$students_query = "SELECT s.id, s.student_id, u.full_name 
                   FROM students s
                   JOIN users u ON s.user_id = u.id
                   ORDER BY u.full_name";
$students_stmt = $db->prepare($students_query);
$students_stmt->execute();
$students = $students_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get all fees for dropdown
$fees_query = "SELECT f.*, c.class_name 
               FROM fees f
               LEFT JOIN classes c ON f.class_id = c.id
               ORDER BY f.fee_type";
$fees_stmt = $db->prepare($fees_query);
$fees_stmt->execute();
$fees = $fees_stmt->fetchAll(PDO::FETCH_ASSOC);

// If editing existing payment
$edit_payment = null;
if ($edit_payment_id) {
    $query = "SELECT p.*, s.student_id, u.full_name as student_name, f.fee_type
              FROM payments p
              JOIN students s ON p.student_id = s.id
              JOIN users u ON s.user_id = u.id
              JOIN fees f ON p.fee_id = f.id
              WHERE p.id = :payment_id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':payment_id', $edit_payment_id);
    $stmt->execute();
    $edit_payment = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Handle form submission
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $student_id = $_POST['student_id'];
    $fee_id = $_POST['fee_id'];
    $amount_paid = $_POST['amount_paid'];
    $payment_date = $_POST['payment_date'];
    $payment_method = $_POST['payment_method'];
    $transaction_id = $_POST['transaction_id'] ?? null;
    $status = $_POST['status'] ?? 'Paid';
    $remarks = $_POST['remarks'] ?? null;
    $payment_id = $_POST['payment_id'] ?? null;
    
    // Validation
    if (empty($student_id) || empty($fee_id) || empty($amount_paid) || empty($payment_date)) {
        $error = "Please fill in all required fields.";
    } else {
        try {
            if ($payment_id) {
                // Update existing payment
                $query = "UPDATE payments SET 
                          student_id = :student_id, 
                          fee_id = :fee_id, 
                          amount_paid = :amount_paid, 
                          payment_date = :payment_date, 
                          payment_method = :payment_method, 
                          transaction_id = :transaction_id, 
                          status = :status, 
                          remarks = :remarks 
                          WHERE id = :payment_id";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':payment_id', $payment_id);
                $message = "Payment updated successfully!";
            } else {
                // Insert new payment
                $query = "INSERT INTO payments (student_id, fee_id, amount_paid, payment_date, payment_method, transaction_id, status, remarks, received_by) 
                          VALUES (:student_id, :fee_id, :amount_paid, :payment_date, :payment_method, :transaction_id, :status, :remarks, :received_by)";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':received_by', $user_id);
                $message = "Payment recorded successfully!";
            }
            
            $stmt->bindParam(':student_id', $student_id);
            $stmt->bindParam(':fee_id', $fee_id);
            $stmt->bindParam(':amount_paid', $amount_paid);
            $stmt->bindParam(':payment_date', $payment_date);
            $stmt->bindParam(':payment_method', $payment_method);
            $stmt->bindParam(':transaction_id', $transaction_id);
            $stmt->bindParam(':status', $status);
            $stmt->bindParam(':remarks', $remarks);
            $stmt->execute();
            
            if (!$payment_id) {
                // Redirect to payments page after successful insert
                header('Location: payments.php?success=1');
                exit();
            }
        } catch (Exception $e) {
            $error = "Error saving payment: " . $e->getMessage();
        }
    }
}

$page_title = $edit_payment ? "Edit Payment" : "Record Payment";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-<?php echo $edit_payment ? 'edit' : 'plus-circle'; ?> me-2"></i>
            <?php echo $edit_payment ? 'Edit Payment' : 'Record New Payment'; ?>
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

    <div class="row">
        <div class="col-md-8 mx-auto">
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0">Payment Details</h5>
                </div>
                <div class="card-body">
                    <form method="POST" id="paymentForm">
                        <?php if ($edit_payment): ?>
                            <input type="hidden" name="payment_id" value="<?php echo $edit_payment['id']; ?>">
                        <?php endif; ?>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Select Student *</label>
                                <select name="student_id" class="form-control" required <?php echo $edit_payment ? 'disabled' : ''; ?>>
                                    <option value="">-- Choose a student --</option>
                                    <?php foreach ($students as $student): ?>
                                    <option value="<?php echo $student['id']; ?>" 
                                            <?php echo ($selected_student == $student['id'] || ($edit_payment && $edit_payment['student_id'] == $student['id'])) ? 'selected' : ''; ?>>
                                        <?php echo $student['full_name']; ?> (<?php echo $student['student_id']; ?>)
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if ($edit_payment): ?>
                                    <input type="hidden" name="student_id" value="<?php echo $edit_payment['student_id']; ?>">
                                <?php endif; ?>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Select Fee *</label>
                                <select name="fee_id" class="form-control" required id="feeSelect">
                                    <option value="">-- Choose a fee --</option>
                                    <?php foreach ($fees as $fee): ?>
                                    <option value="<?php echo $fee['id']; ?>" 
                                            data-amount="<?php echo $fee['amount']; ?>"
                                            <?php echo ($selected_fee == $fee['id'] || ($edit_payment && $edit_payment['fee_id'] == $fee['id'])) ? 'selected' : ''; ?>>
                                        <?php echo $fee['fee_type']; ?> - $<?php echo number_format($fee['amount'], 2); ?>
                                        <?php echo $fee['class_name'] ? " ({$fee['class_name']})" : ''; ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Amount Paid ($) *</label>
                                <input type="number" name="amount_paid" id="amountPaid" class="form-control" 
                                       value="<?php echo $edit_payment ? $edit_payment['amount_paid'] : ''; ?>" 
                                       required min="0" step="0.01">
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Payment Date *</label>
                                <input type="date" name="payment_date" class="form-control" 
                                       value="<?php echo $edit_payment ? $edit_payment['payment_date'] : date('Y-m-d'); ?>" 
                                       required>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Payment Method</label>
                                <select name="payment_method" class="form-control">
                                    <option value="Cash" <?php echo ($edit_payment && $edit_payment['payment_method'] == 'Cash') ? 'selected' : ''; ?>>Cash</option>
                                    <option value="Card" <?php echo ($edit_payment && $edit_payment['payment_method'] == 'Card') ? 'selected' : ''; ?>>Card</option>
                                    <option value="Bank Transfer" <?php echo ($edit_payment && $edit_payment['payment_method'] == 'Bank Transfer') ? 'selected' : ''; ?>>Bank Transfer</option>
                                    <option value="Check" <?php echo ($edit_payment && $edit_payment['payment_method'] == 'Check') ? 'selected' : ''; ?>>Check</option>
                                </select>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Status</label>
                                <select name="status" class="form-control">
                                    <option value="Paid" <?php echo (!$edit_payment || $edit_payment['status'] == 'Paid') ? 'selected' : ''; ?>>Paid</option>
                                    <option value="Pending" <?php echo ($edit_payment && $edit_payment['status'] == 'Pending') ? 'selected' : ''; ?>>Pending</option>
                                </select>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Transaction ID (Optional)</label>
                            <input type="text" name="transaction_id" class="form-control" 
                                   value="<?php echo $edit_payment ? $edit_payment['transaction_id'] : ''; ?>" 
                                   placeholder="e.g., Check number, Reference number">
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Remarks (Optional)</label>
                            <textarea name="remarks" class="form-control" rows="3"><?php echo $edit_payment ? $edit_payment['remarks'] : ''; ?></textarea>
                        </div>
                        
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            Please verify all details before submitting. Payment records cannot be deleted after submission.
                        </div>
                        
                        <div class="text-center">
                            <button type="submit" class="btn btn-success btn-lg">
                                <i class="fas fa-save me-2"></i><?php echo $edit_payment ? 'Update Payment' : 'Record Payment'; ?>
                            </button>
                            <a href="payments.php" class="btn btn-secondary btn-lg">Cancel</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.getElementById('feeSelect').addEventListener('change', function() {
    const selected = this.options[this.selectedIndex];
    const amount = selected.getAttribute('data-amount');
    if (amount && !<?php echo $edit_payment ? 'true' : 'false'; ?>) {
        document.getElementById('amountPaid').value = amount;
    }
});

// Form validation
document.getElementById('paymentForm').addEventListener('submit', function(e) {
    const amount = document.getElementById('amountPaid').value;
    if (amount <= 0) {
        e.preventDefault();
        alert('Please enter a valid amount greater than 0.');
    }
});
</script>

<?php require_once '../includes/footer.php'; ?>