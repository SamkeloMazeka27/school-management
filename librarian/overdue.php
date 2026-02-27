<?php
require_once '../config/database.php';
require_once '../includes/header.php';
require_once '../includes/functions.php';

checkRole(['librarian']);

$database = new Database();
$db = $database->getConnection();

// Get all overdue books
$query = "SELECT bb.*, b.title, b.book_id, b.author,
          s.student_id, u.full_name as student_name, u.email,
          DATEDIFF(CURDATE(), bb.due_date) as days_overdue,
          (DATEDIFF(CURDATE(), bb.due_date) * 0.50) as calculated_fine
          FROM book_borrowings bb
          JOIN books b ON bb.book_id = b.id
          JOIN students s ON bb.student_id = s.id
          JOIN users u ON s.user_id = u.id
          WHERE bb.status = 'Borrowed' AND bb.due_date < CURDATE()
          ORDER BY days_overdue DESC";

$stmt = $db->prepare($query);
$stmt->execute();
$overdue_books = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate totals
$total_overdue = count($overdue_books);
$total_fines = array_sum(array_column($overdue_books, 'calculated_fine'));

$page_title = "Overdue Books";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-exclamation-triangle me-2"></i>Overdue Books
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
        <div class="col-md-6">
            <div class="card stat-card bg-danger text-white">
                <div class="card-body">
                    <div class="stat-title">Overdue Books</div>
                    <div class="stat-value"><?php echo $total_overdue; ?></div>
                    <i class="fas fa-book stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card stat-card bg-warning text-white">
                <div class="card-body">
                    <div class="stat-title">Total Fines</div>
                    <div class="stat-value">$<?php echo number_format($total_fines, 2); ?></div>
                    <i class="fas fa-dollar-sign stat-icon"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Quick Actions -->
    <div class="mb-3">
        <button class="btn btn-primary" onclick="sendReminders()">
            <i class="fas fa-envelope me-2"></i>Send Reminder Emails
        </button>
    </div>

    <!-- Overdue Books Table -->
    <div class="card">
        <div class="card-header bg-danger text-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Overdue Books List</h5>
            <span class="badge bg-light text-dark"><?php echo count($overdue_books); ?> items</span>
        </div>
        <div class="card-body">
            <?php if (count($overdue_books) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Book</th>
                                <th>Student</th>
                                <th>Borrow Date</th>
                                <th>Due Date</th>
                                <th>Days Overdue</th>
                                <th>Fine</th>
                                <th>Contact</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($overdue_books as $book): ?>
                            <tr>
                                <td>
                                    <strong><?php echo $book['title']; ?></strong>
                                    <br><small><?php echo $book['book_id']; ?></small>
                                </td>
                                <td>
                                    <?php echo $book['student_name']; ?>
                                    <br><small><?php echo $book['student_id']; ?></small>
                                </td>
                                <td><?php echo date('M d, Y', strtotime($book['borrow_date'])); ?></td>
                                <td class="text-danger"><?php echo date('M d, Y', strtotime($book['due_date'])); ?></td>
                                <td>
                                    <span class="badge bg-danger"><?php echo $book['days_overdue']; ?> days</span>
                                </td>
                                <td>
                                    <strong>$<?php echo number_format($book['calculated_fine'], 2); ?></strong>
                                </td>
                                <td>
                                    <a href="mailto:<?php echo $book['email']; ?>" class="btn btn-sm btn-info">
                                        <i class="fas fa-envelope"></i>
                                    </a>
                                </td>
                                <td>
                                    <a href="return_book.php?id=<?php echo $book['id']; ?>" class="btn btn-sm btn-success">
                                        <i class="fas fa-undo"></i> Return
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle me-2"></i>
                    No overdue books! Great job!
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
function sendReminders() {
    if (confirm('Send reminder emails to all students with overdue books?')) {
        alert('Reminder emails sent successfully! (Demo mode)');
    }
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

.table-danger {
    background-color: #f8d7da;
}
</style>

<?php require_once '../includes/footer.php'; ?>