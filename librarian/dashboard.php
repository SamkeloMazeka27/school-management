<?php
// librarian/dashboard.php
require_once '../config/database.php';
require_once '../includes/header.php';
require_once '../includes/functions.php';

checkRole(['librarian']);

$database = new Database();
$db = $database->getConnection();

// Get librarian info
$user_id = $_SESSION['user_id'];
$query = "SELECT l.*, u.full_name, u.email 
          FROM librarians l 
          JOIN users u ON l.user_id = u.id 
          WHERE l.user_id = :user_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$librarian = $stmt->fetch(PDO::FETCH_ASSOC);

// Store librarian ID in session if not already set
if (!isset($_SESSION['librarian_db_id']) && $librarian) {
    $_SESSION['librarian_db_id'] = $librarian['id'];
}

// Get statistics
$stats = [
    'total_books' => $db->query("SELECT COUNT(*) FROM books")->fetchColumn(),
    'available_books' => $db->query("SELECT SUM(available_quantity) FROM books")->fetchColumn(),
    'borrowed_books' => $db->query("SELECT COUNT(*) FROM book_borrowings WHERE status = 'Borrowed'")->fetchColumn(),
    'overdue_books' => $db->query("SELECT COUNT(*) FROM book_borrowings WHERE status = 'Borrowed' AND due_date < CURDATE()")->fetchColumn(),
    'total_students' => $db->query("SELECT COUNT(*) FROM students")->fetchColumn(),
    'total_borrowings' => $db->query("SELECT COUNT(*) FROM book_borrowings")->fetchColumn()
];

// Get current borrowings
$query = "SELECT bb.*, b.title, b.book_id, s2.full_name as student_name, s.student_id,
          DATEDIFF(CURDATE(), bb.due_date) as days_overdue
          FROM book_borrowings bb
          JOIN books b ON bb.book_id = b.id
          JOIN students s ON bb.student_id = s.id
          JOIN users s2 ON s.user_id = s2.id
          WHERE bb.status = 'Borrowed'
          ORDER BY bb.due_date ASC
          LIMIT 10";
$stmt = $db->prepare($query);
$stmt->execute();
$borrowings = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get available books
$query = "SELECT * FROM books WHERE available_quantity > 0 ORDER BY title LIMIT 10";
$stmt = $db->prepare($query);
$stmt->execute();
$available_books = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get recent returns
$query = "SELECT bb.*, b.title, b.book_id, s2.full_name as student_name, s.student_id
          FROM book_borrowings bb
          JOIN books b ON bb.book_id = b.id
          JOIN students s ON bb.student_id = s.id
          JOIN users s2 ON s.user_id = s2.id
          WHERE bb.status = 'Returned'
          ORDER BY bb.return_date DESC
          LIMIT 5";
$stmt = $db->prepare($query);
$stmt->execute();
$recent_returns = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Librarian Dashboard";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-book me-2"></i>Library Management Dashboard
        </h2>
        <div class="user-info">
            <span>Welcome, <?php echo $_SESSION['full_name']; ?></span>
            <div class="avatar">
                <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
            </div>
        </div>
    </div>

    <!-- Stats Row -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card stat-card bg-primary text-white">
                <div class="card-body">
                    <div class="stat-title">Total Books</div>
                    <div class="stat-value"><?php echo $stats['total_books']; ?></div>
                    <i class="fas fa-book stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-success text-white">
                <div class="card-body">
                    <div class="stat-title">Available</div>
                    <div class="stat-value"><?php echo $stats['available_books']; ?></div>
                    <i class="fas fa-check-circle stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-warning text-white">
                <div class="card-body">
                    <div class="stat-title">Borrowed</div>
                    <div class="stat-value"><?php echo $stats['borrowed_books']; ?></div>
                    <i class="fas fa-hand-holding stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-danger text-white">
                <div class="card-body">
                    <div class="stat-title">Overdue</div>
                    <div class="stat-value"><?php echo $stats['overdue_books']; ?></div>
                    <i class="fas fa-exclamation-triangle stat-icon"></i>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <!-- Current Borrowings -->
        <div class="col-md-6">
            <div class="card mb-4">
                <div class="card-header bg-warning text-white">
                    <h5 class="mb-0"><i class="fas fa-hand-holding me-2"></i>Current Borrowings</h5>
                </div>
                <div class="card-body">
                    <?php if (count($borrowings) > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Book</th>
                                        <th>Student</th>
                                        <th>Due Date</th>
                                        <th>Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($borrowings as $b): 
                                        $is_overdue = strtotime($b['due_date']) < time();
                                    ?>
                                    <tr class="<?php echo $is_overdue ? 'table-danger' : ''; ?>">
                                        <td>
                                            <strong><?php echo $b['title']; ?></strong>
                                            <br><small><?php echo $b['book_id']; ?></small>
                                        </td>
                                        <td>
                                            <?php echo $b['student_name']; ?>
                                            <br><small><?php echo $b['student_id']; ?></small>
                                        </td>
                                        <td>
                                            <?php echo date('M d, Y', strtotime($b['due_date'])); ?>
                                            <?php if ($is_overdue): ?>
                                                <br><span class="badge bg-danger"><?php echo $b['days_overdue']; ?> days overdue</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge bg-<?php echo $is_overdue ? 'danger' : 'warning'; ?>">
                                                <?php echo $is_overdue ? 'Overdue' : 'Borrowed'; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <button class="btn btn-sm btn-success" onclick="returnBook(<?php echo $b['id']; ?>)">
                                                <i class="fas fa-undo"></i> Return
                                            </button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="text-end mt-2">
                            <a href="issues.php" class="btn btn-sm btn-primary">View All Borrowings</a>
                        </div>
                    <?php else: ?>
                        <p class="text-muted">No books currently borrowed.</p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Recent Returns -->
            <div class="card mb-4">
                <div class="card-header bg-info text-white">
                    <h5 class="mb-0"><i class="fas fa-history me-2"></i>Recent Returns</h5>
                </div>
                <div class="card-body">
                    <?php if (count($recent_returns) > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Book</th>
                                        <th>Student</th>
                                        <th>Return Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recent_returns as $return): ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo $return['title']; ?></strong>
                                            <br><small><?php echo $return['book_id']; ?></small>
                                        </td>
                                        <td><?php echo $return['student_name']; ?></td>
                                        <td><?php echo date('M d, Y', strtotime($return['return_date'])); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="text-end mt-2">
                            <a href="returns.php" class="btn btn-sm btn-primary">View All Returns</a>
                        </div>
                    <?php else: ?>
                        <p class="text-muted">No recent returns.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Available Books -->
        <div class="col-md-6">
            <div class="card mb-4">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0"><i class="fas fa-book-open me-2"></i>Available Books</h5>
                </div>
                <div class="card-body">
                    <?php if (count($available_books) > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Book ID</th>
                                        <th>Title</th>
                                        <th>Author</th>
                                        <th>Category</th>
                                        <th>Available</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($available_books as $book): ?>
                                    <tr>
                                        <td><?php echo $book['book_id']; ?></td>
                                        <td><strong><?php echo $book['title']; ?></strong></td>
                                        <td><?php echo $book['author']; ?></td>
                                        <td><?php echo $book['category'] ?? 'General'; ?></td>
                                        <td>
                                            <span class="badge bg-success"><?php echo $book['available_quantity']; ?></span>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="text-end mt-2">
                            <a href="books.php" class="btn btn-sm btn-primary">View All Books</a>
                        </div>
                    <?php else: ?>
                        <p class="text-muted">No books available.</p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Library Statistics -->
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0"><i class="fas fa-chart-pie me-2"></i>Library Statistics</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <strong>Total Students:</strong>
                                <span class="float-end"><?php echo $stats['total_students']; ?></span>
                            </div>
                            <div class="mb-3">
                                <strong>Total Borrowings:</strong>
                                <span class="float-end"><?php echo $stats['total_borrowings']; ?></span>
                            </div>
                            <div class="mb-3">
                                <strong>Currently Borrowed:</strong>
                                <span class="float-end"><?php echo $stats['borrowed_books']; ?></span>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <strong>Available Books:</strong>
                                <span class="float-end"><?php echo $stats['available_books']; ?></span>
                            </div>
                            <div class="mb-3">
                                <strong>Overdue Books:</strong>
                                <span class="float-end text-danger"><?php echo $stats['overdue_books']; ?></span>
                            </div>
                            <div class="mb-3">
                                <strong>Collection Rate:</strong>
                                <span class="float-end">
                                    <?php 
                                    $total = $stats['total_books'];
                                    $borrowed = $stats['borrowed_books'];
                                    $rate = $total > 0 ? round(($borrowed / $total) * 100, 1) : 0;
                                    echo $rate; ?>%
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Quick Actions -->
    <div class="row mt-4">
        <div class="col-md-12">
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0">Quick Actions</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-2 mb-2">
                            <a href="add_book.php" class="btn btn-outline-primary w-100 p-3">
                                <i class="fas fa-plus-circle fa-2x mb-2"></i><br>
                                Add New Book
                            </a>
                        </div>
                        <div class="col-md-2 mb-2">
                            <a href="issue_book.php" class="btn btn-outline-success w-100 p-3">
                                <i class="fas fa-hand-holding fa-2x mb-2"></i><br>
                                Issue Book
                            </a>
                        </div>
                        <div class="col-md-2 mb-2">
                            <a href="return_book.php" class="btn btn-outline-warning w-100 p-3">
                                <i class="fas fa-undo fa-2x mb-2"></i><br>
                                Return Book
                            </a>
                        </div>
                        <div class="col-md-2 mb-2">
                            <a href="books.php" class="btn btn-outline-info w-100 p-3">
                                <i class="fas fa-book fa-2x mb-2"></i><br>
                                Manage Books
                            </a>
                        </div>
                        <div class="col-md-2 mb-2">
                            <a href="issues.php" class="btn btn-outline-secondary w-100 p-3">
                                <i class="fas fa-hand-holding fa-2x mb-2"></i><br>
                                All Issues
                            </a>
                        </div>
                        <div class="col-md-2 mb-2">
                            <a href="overdue.php" class="btn btn-outline-danger w-100 p-3">
                                <i class="fas fa-exclamation-triangle fa-2x mb-2"></i><br>
                                Overdue Books
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function returnBook(borrowingId) {
    if (confirm('Mark this book as returned?')) {
        window.location.href = 'return_book.php?id=' + borrowingId;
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

.table td {
    vertical-align: middle;
}

.badge {
    padding: 5px 10px;
    font-size: 11px;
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

.btn-outline-primary, .btn-outline-success, .btn-outline-warning, .btn-outline-info, .btn-outline-secondary, .btn-outline-danger {
    transition: all 0.3s;
}

.btn-outline-primary:hover, .btn-outline-success:hover, .btn-outline-warning:hover, .btn-outline-info:hover, .btn-outline-secondary:hover, .btn-outline-danger:hover {
    transform: translateY(-3px);
    box-shadow: 0 5px 15px rgba(0,0,0,0.2);
}
</style>

<?php require_once '../includes/footer.php'; ?>