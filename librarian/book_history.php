<?php
require_once '../config/database.php';
require_once '../includes/header.php';
require_once '../includes/functions.php';

checkRole(['librarian']);

$database = new Database();
$db = $database->getConnection();

// Get book ID from URL
$book_id = isset($_GET['id']) ? $_GET['id'] : 0;

// Get book details
$query = "SELECT * FROM books WHERE id = :id";
$stmt = $db->prepare($query);
$stmt->bindParam(':id', $book_id);
$stmt->execute();
$book = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$book) {
    $_SESSION['error'] = "Book not found.";
    header('Location: books.php');
    exit();
}

// Get borrowing history for this book
$query = "SELECT bb.*, s.student_id, u.full_name as student_name,
          u2.full_name as issued_by_name, u3.full_name as returned_to_name
          FROM book_borrowings bb
          JOIN students s ON bb.student_id = s.id
          JOIN users u ON s.user_id = u.id
          LEFT JOIN users u2 ON bb.issued_by = u2.id
          LEFT JOIN users u3 ON bb.returned_to = u3.id
          WHERE bb.book_id = :book_id
          ORDER BY bb.borrow_date DESC";

$stmt = $db->prepare($query);
$stmt->bindParam(':book_id', $book_id);
$stmt->execute();
$history = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate statistics
$total_borrowings = count($history);
$current_borrowed = 0;
$total_fines = 0;

foreach ($history as $record) {
    if ($record['status'] == 'Borrowed') {
        $current_borrowed++;
    }
    $total_fines += $record['fine_amount'];
}

$page_title = "Book History";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-history me-2"></i>Book History
        </h2>
        <div class="user-info">
            <span>Welcome, <?php echo $_SESSION['full_name']; ?></span>
            <div class="avatar">
                <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
            </div>
        </div>
    </div>

    <!-- Book Info Card -->
    <div class="card mb-4">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0">Book Information</h5>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-3">
                    <strong>Book ID:</strong> <?php echo $book['book_id']; ?>
                </div>
                <div class="col-md-3">
                    <strong>Title:</strong> <?php echo $book['title']; ?>
                </div>
                <div class="col-md-2">
                    <strong>Author:</strong> <?php echo $book['author'] ?? 'Unknown'; ?>
                </div>
                <div class="col-md-2">
                    <strong>Category:</strong> <?php echo $book['category'] ?? 'General'; ?>
                </div>
                <div class="col-md-2">
                    <strong>Status:</strong>
                    <span class="badge bg-<?php echo $book['available_quantity'] > 0 ? 'success' : 'danger'; ?>">
                        <?php echo $book['available_quantity'] > 0 ? 'Available' : 'Unavailable'; ?>
                    </span>
                </div>
            </div>
        </div>
    </div>

    <!-- Statistics Cards -->
    <div class="row mb-4">
        <div class="col-md-4">
            <div class="card stat-card bg-primary text-white">
                <div class="card-body">
                    <div class="stat-title">Total Borrowings</div>
                    <div class="stat-value"><?php echo $total_borrowings; ?></div>
                    <i class="fas fa-history stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card stat-card bg-warning text-white">
                <div class="card-body">
                    <div class="stat-title">Currently Borrowed</div>
                    <div class="stat-value"><?php echo $current_borrowed; ?></div>
                    <i class="fas fa-hand-holding stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card stat-card bg-info text-white">
                <div class="card-body">
                    <div class="stat-title">Total Fines</div>
                    <div class="stat-value">$<?php echo number_format($total_fines, 2); ?></div>
                    <i class="fas fa-dollar-sign stat-icon"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- History Table -->
    <div class="card">
        <div class="card-header bg-success text-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Borrowing History</h5>
            <span class="badge bg-light text-dark"><?php echo count($history); ?> records</span>
        </div>
        <div class="card-body">
            <?php if (count($history) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Borrow Date</th>
                                <th>Due Date</th>
                                <th>Return Date</th>
                                <th>Status</th>
                                <th>Fine</th>
                                <th>Issued By</th>
                                <th>Returned To</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($history as $record): 
                                $is_overdue = $record['status'] == 'Borrowed' && strtotime($record['due_date']) < time();
                            ?>
                            <tr class="<?php echo $is_overdue ? 'table-danger' : ($record['status'] == 'Returned' ? 'table-success' : ''); ?>">
                                <td>
                                    <strong><?php echo $record['student_name']; ?></strong>
                                    <br><small><?php echo $record['student_id']; ?></small>
                                </td>
                                <td><?php echo date('M d, Y', strtotime($record['borrow_date'])); ?></td>
                                <td>
                                    <?php echo date('M d, Y', strtotime($record['due_date'])); ?>
                                    <?php if ($is_overdue): ?>
                                        <br><span class="badge bg-danger">Overdue</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php echo $record['return_date'] ? date('M d, Y', strtotime($record['return_date'])) : '-'; ?>
                                </td>
                                <td>
                                    <span class="badge bg-<?php 
                                        echo $record['status'] == 'Borrowed' ? ($is_overdue ? 'danger' : 'warning') : 'success'; 
                                    ?>">
                                        <?php echo $record['status']; ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($record['fine_amount'] > 0): ?>
                                        <span class="text-danger">$<?php echo number_format($record['fine_amount'], 2); ?></span>
                                    <?php else: ?>
                                        $0.00
                                    <?php endif; ?>
                                </td>
                                <td><?php echo $record['issued_by_name'] ?? 'System'; ?></td>
                                <td><?php echo $record['returned_to_name'] ?? '-'; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-muted text-center py-4">No borrowing history for this book.</p>
            <?php endif; ?>
        </div>
    </div>

    <!-- Back Button -->
    <div class="text-center mt-3">
        <a href="books.php" class="btn btn-primary">
            <i class="fas fa-arrow-left me-2"></i>Back to Books
        </a>
    </div>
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
</style>

<?php require_once '../includes/footer.php'; ?>