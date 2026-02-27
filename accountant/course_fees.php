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

// Get all courses/classes
$classes_query = "SELECT c.*, 
                  (SELECT COUNT(*) FROM students WHERE class_id = c.id) as student_count
                  FROM classes c
                  ORDER BY c.class_name";
$classes_stmt = $db->prepare($classes_query);
$classes_stmt->execute();
$classes = $classes_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get current academic year
$academic_year = date('Y') . '-' . (date('Y') + 1);
$current_semester = (date('m') <= 6) ? 2 : 1;

// Handle fee creation
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['create_course_fee'])) {
        $class_id = $_POST['class_id'];
        $fee_type = $_POST['fee_type'];
        $amount = $_POST['amount'];
        $due_date = $_POST['due_date'];
        $semester = $_POST['semester'];
        $description = $_POST['description'];
        
        try {
            $query = "INSERT INTO fees (fee_type, amount, class_id, due_date, description, academic_year, semester, created_by) 
                      VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $db->prepare($query);
            $stmt->execute([$fee_type, $amount, $class_id, $due_date, $description, $academic_year, $semester, $user_id]);
            $message = "Course fee created successfully!";
        } catch (Exception $e) {
            $error = "Error creating fee: " . $e->getMessage();
        }
    } elseif (isset($_POST['generate_invoices'])) {
        $fee_id = $_POST['fee_id'];
        
        try {
            // Get fee details
            $fee_query = "SELECT * FROM fees WHERE id = ?";
            $fee_stmt = $db->prepare($fee_query);
            $fee_stmt->execute([$fee_id]);
            $fee = $fee_stmt->fetch(PDO::FETCH_ASSOC);
            
            // Get all students in this class
            $students_query = "SELECT s.id, s.student_id, u.full_name, u.email
                              FROM students s
                              JOIN users u ON s.user_id = u.id
                              WHERE s.class_id = ?";
            $students_stmt = $db->prepare($students_query);
            $students_stmt->execute([$fee['class_id']]);
            $students = $students_stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $db->beginTransaction();
            
            // Create payment records for each student
            $insert_query = "INSERT INTO payments (student_id, fee_id, amount_paid, payment_date, status, created_at) 
                            VALUES (?, ?, 0, NULL, 'Pending', NOW())";
            $insert_stmt = $db->prepare($insert_query);
            
            foreach ($students as $student) {
                // Check if already exists
                $check_query = "SELECT id FROM payments WHERE student_id = ? AND fee_id = ?";
                $check_stmt = $db->prepare($check_query);
                $check_stmt->execute([$student['id'], $fee_id]);
                
                if ($check_stmt->rowCount() == 0) {
                    $insert_stmt->execute([$student['id'], $fee_id]);
                }
            }
            
            $db->commit();
            $message = "Invoices generated for " . count($students) . " students!";
        } catch (Exception $e) {
            $db->rollBack();
            $error = "Error generating invoices: " . $e->getMessage();
        }
    }
}

// Get all course fees
$fees_query = "SELECT f.*, c.class_name,
               (SELECT COUNT(*) FROM payments WHERE fee_id = f.id) as payment_count,
               (SELECT COUNT(*) FROM payments WHERE fee_id = f.id AND status = 'Paid') as paid_count,
               (SELECT SUM(amount_paid) FROM payments WHERE fee_id = f.id AND status = 'Paid') as total_collected
               FROM fees f
               JOIN classes c ON f.class_id = c.id
               WHERE f.class_id IS NOT NULL
               ORDER BY f.created_at DESC";
$fees_stmt = $db->prepare($fees_query);
$fees_stmt->execute();
$course_fees = $fees_stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Course Fees Management";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-money-bill-wave me-2"></i>Course Fees Management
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

    <!-- Create Course Fee Button -->
    <div class="mb-3">
        <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#createFeeModal">
            <i class="fas fa-plus-circle me-2"></i>Create New Course Fee
        </button>
    </div>

    <!-- Course Fees List -->
    <div class="card">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0">Course Fees (<?php echo $academic_year; ?>)</h5>
        </div>
        <div class="card-body">
            <?php if (count($course_fees) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Course</th>
                                <th>Fee Type</th>
                                <th>Amount</th>
                                <th>Due Date</th>
                                <th>Semester</th>
                                <th>Payments</th>
                                <th>Collected</th>
                                <th>Collection Rate</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($course_fees as $fee): 
                                $collection_rate = $fee['payment_count'] > 0 
                                    ? round(($fee['paid_count'] / $fee['payment_count']) * 100, 1) 
                                    : 0;
                            ?>
                            <tr>
                                <td><strong><?php echo $fee['class_name']; ?></strong></td>
                                <td><?php echo $fee['fee_type']; ?></td>
                                <td>$<?php echo number_format($fee['amount'], 2); ?></td>
                                <td><?php echo date('M d, Y', strtotime($fee['due_date'])); ?></td>
                                <td>Semester <?php echo $fee['semester']; ?></td>
                                <td>
                                    <span class="badge bg-info"><?php echo $fee['paid_count']; ?>/<?php echo $fee['payment_count']; ?></span>
                                </td>
                                <td>$<?php echo number_format($fee['total_collected'] ?? 0, 2); ?></td>
                                <td>
                                    <div class="progress" style="height: 20px;">
                                        <div class="progress-bar bg-<?php echo $collection_rate >= 75 ? 'success' : ($collection_rate >= 50 ? 'warning' : 'danger'); ?>" 
                                             style="width: <?php echo $collection_rate; ?>%;">
                                            <?php echo $collection_rate; ?>%
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="fee_id" value="<?php echo $fee['id']; ?>">
                                        <button type="submit" name="generate_invoices" class="btn btn-sm btn-success" 
                                                onclick="return confirm('Generate invoices for all students in this course?')">
                                            <i class="fas fa-file-invoice"></i> Generate Invoices
                                        </button>
                                    </form>
                                    <a href="course_payments.php?fee_id=<?php echo $fee['id']; ?>" class="btn btn-sm btn-info">
                                        <i class="fas fa-eye"></i> View
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-muted">No course fees created yet.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Create Fee Modal -->
<div class="modal fade" id="createFeeModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Create Course Fee</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="create_course_fee" value="1">
                    
                    <div class="mb-3">
                        <label class="form-label">Select Course *</label>
                        <select name="class_id" class="form-control" required>
                            <option value="">-- Choose Course --</option>
                            <?php foreach ($classes as $class): ?>
                            <option value="<?php echo $class['id']; ?>">
                                <?php echo $class['class_name']; ?> (<?php echo $class['student_count']; ?> students)
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Fee Type *</label>
                        <input type="text" name="fee_type" class="form-control" required 
                               placeholder="e.g., Tuition Fee, Laboratory Fee">
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Amount ($) *</label>
                        <input type="number" name="amount" class="form-control" required min="0" step="0.01">
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Due Date *</label>
                        <input type="date" name="due_date" class="form-control" required 
                               value="<?php echo date('Y-m-d', strtotime('+30 days')); ?>">
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Semester</label>
                        <select name="semester" class="form-control">
                            <option value="1">Semester 1</option>
                            <option value="2" <?php echo $current_semester == 2 ? 'selected' : ''; ?>>Semester 2</option>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create Fee</button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
.progress {
    background-color: #e9ecef;
    border-radius: 10px;
    overflow: hidden;
    min-width: 100px;
}

.table td {
    vertical-align: middle;
}

.badge {
    padding: 5px 10px;
    font-size: 11px;
}
</style>

<?php require_once '../includes/footer.php'; ?>