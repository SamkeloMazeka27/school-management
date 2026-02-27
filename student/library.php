<?php
require_once '../config/database.php';
require_once '../includes/header.php';
require_once '../includes/functions.php';

checkRole(['student']);

$database = new Database();
$db = $database->getConnection();

// Get student information
$user_id = $_SESSION['user_id'];
$query = "SELECT s.* FROM students s WHERE s.user_id = :user_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$student = $stmt->fetch(PDO::FETCH_ASSOC);

// Get search parameters
$search = isset($_GET['search']) ? $_GET['search'] : '';
$category = isset($_GET['category']) ? $_GET['category'] : '';

// Get all categories for filter
$query = "SELECT DISTINCT category FROM books WHERE category IS NOT NULL ORDER BY category";
$stmt = $db->prepare($query);
$stmt->execute();
$categories = $stmt->fetchAll(PDO::FETCH_COLUMN);

// Build books query
$query = "SELECT b.*, 
          (SELECT COUNT(*) FROM book_borrowings WHERE book_id = b.id AND status = 'Borrowed') as currently_borrowed
          FROM books b
          WHERE 1=1";

$params = [];

if (!empty($search)) {
    $query .= " AND (b.title LIKE :search OR b.author LIKE :search OR b.isbn LIKE :search)";
    $params[':search'] = "%$search%";
}

if (!empty($category)) {
    $query .= " AND b.category = :category";
    $params[':category'] = $category;
}

$query .= " ORDER BY b.title";

$stmt = $db->prepare($query);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->execute();
$books = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get student's borrowed books
$query = "SELECT bb.*, b.title, b.book_id, b.author,
          DATEDIFF(CURDATE(), bb.due_date) as days_overdue
          FROM book_borrowings bb
          JOIN books b ON bb.book_id = b.id
          WHERE bb.student_id = :student_id AND bb.status = 'Borrowed'
          ORDER BY bb.due_date ASC";
$stmt = $db->prepare($query);
$stmt->bindParam(':student_id', $student['id']);
$stmt->execute();
$borrowed_books = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get borrowing history
$query = "SELECT bb.*, b.title, b.book_id, b.author,
          u.full_name as issued_by_name, u2.full_name as returned_to_name
          FROM book_borrowings bb
          JOIN books b ON bb.book_id = b.id
          LEFT JOIN users u ON bb.issued_by = u.id
          LEFT JOIN users u2 ON bb.returned_to = u2.id
          WHERE bb.student_id = :student_id
          ORDER BY bb.borrow_date DESC
          LIMIT 10";
$stmt = $db->prepare($query);
$stmt->bindParam(':student_id', $student['id']);
$stmt->execute();
$history = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Library";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-book me-2"></i>Library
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
                    <div class="stat-title">Total Books</div>
                    <div class="stat-value"><?php echo count($books); ?></div>
                    <i class="fas fa-book stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-success text-white">
                <div class="card-body">
                    <div class="stat-title">Available Books</div>
                    <div class="stat-value">
                        <?php 
                        $available = array_sum(array_column($books, 'available_quantity'));
                        echo $available;
                        ?>
                    </div>
                    <i class="fas fa-check-circle stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-warning text-white">
                <div class="card-body">
                    <div class="stat-title">Currently Borrowed</div>
                    <div class="stat-value"><?php echo count($borrowed_books); ?></div>
                    <i class="fas fa-hand-holding stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-info text-white">
                <div class="card-body">
                    <div class="stat-title">Categories</div>
                    <div class="stat-value"><?php echo count($categories); ?></div>
                    <i class="fas fa-tags stat-icon"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Currently Borrowed Books -->
    <?php if (count($borrowed_books) > 0): ?>
    <div class="card mb-4">
        <div class="card-header bg-warning text-white">
            <h5 class="mb-0">
                <i class="fas fa-hand-holding me-2"></i>Books You've Borrowed
            </h5>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Book ID</th>
                            <th>Title</th>
                            <th>Author</th>
                            <th>Borrow Date</th>
                            <th>Due Date</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($borrowed_books as $book): 
                            $is_overdue = strtotime($book['due_date']) < time();
                        ?>
                        <tr class="<?php echo $is_overdue ? 'table-danger' : ''; ?>">
                            <td><strong><?php echo $book['book_id']; ?></strong></td>
                            <td><?php echo $book['title']; ?></td>
                            <td><?php echo $book['author']; ?></td>
                            <td><?php echo date('M d, Y', strtotime($book['borrow_date'])); ?></td>
                            <td>
                                <?php echo date('M d, Y', strtotime($book['due_date'])); ?>
                                <?php if ($is_overdue): ?>
                                    <br><span class="badge bg-danger">Overdue by <?php echo $book['days_overdue']; ?> days</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge bg-<?php echo $is_overdue ? 'danger' : 'warning'; ?>">
                                    <?php echo $is_overdue ? 'Overdue' : 'Borrowed'; ?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Search and Filter -->
    <div class="card mb-4">
        <div class="card-body">
            <form method="GET" class="row">
                <div class="col-md-5">
                    <label class="form-label">Search</label>
                    <input type="text" name="search" class="form-control" 
                           placeholder="Search by title, author, or ISBN..." 
                           value="<?php echo htmlspecialchars($search); ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Category</label>
                    <select name="category" class="form-control">
                        <option value="">All Categories</option>
                        <?php foreach ($categories as $cat): ?>
                        <option value="<?php echo $cat; ?>" <?php echo $category == $cat ? 'selected' : ''; ?>>
                            <?php echo $cat; ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">&nbsp;</label>
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="fas fa-search me-2"></i>Search Books
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Books Grid -->
    <div class="row">
        <?php if (count($books) > 0): ?>
            <?php foreach ($books as $book): ?>
            <div class="col-md-4 mb-4">
                <div class="card book-card h-100">
                    <div class="card-body">
                        <div class="book-icon text-center mb-3">
                            <i class="fas fa-book fa-4x text-primary"></i>
                        </div>
                        <h5 class="card-title text-center"><?php echo $book['title']; ?></h5>
                        <p class="card-text text-center text-muted">
                            <small>by <?php echo $book['author'] ?? 'Unknown'; ?></small>
                        </p>
                        <hr>
                        <div class="book-details">
                            <p><strong>Book ID:</strong> <?php echo $book['book_id']; ?></p>
                            <p><strong>Category:</strong> <?php echo $book['category'] ?? 'General'; ?></p>
                            <p><strong>Publisher:</strong> <?php echo $book['publisher'] ?? 'N/A'; ?></p>
                            <p><strong>ISBN:</strong> <?php echo $book['isbn'] ?? 'N/A'; ?></p>
                            <p><strong>Shelf:</strong> <?php echo $book['shelf_location'] ?? 'A1'; ?></p>
                        </div>
                        <div class="book-status text-center mb-3">
                            <?php if ($book['available_quantity'] > 0): ?>
                                <span class="badge bg-success fs-6">
                                    Available (<?php echo $book['available_quantity']; ?>)
                                </span>
                            <?php else: ?>
                                <span class="badge bg-danger fs-6">Not Available</span>
                            <?php endif; ?>
                        </div>
                        <?php if ($book['available_quantity'] > 0): ?>
                            <button class="btn btn-primary w-100 borrow-btn" 
                                    data-book-id="<?php echo $book['id']; ?>"
                                    data-book-title="<?php echo $book['title']; ?>">
                                <i class="fas fa-hand-holding me-2"></i>Borrow Book
                            </button>
                        <?php else: ?>
                            <button class="btn btn-secondary w-100" disabled>
                                <i class="fas fa-times-circle me-2"></i>Unavailable
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="col-12">
                <div class="alert alert-info">
                    <i class="fas fa-info-circle me-2"></i>
                    No books found matching your criteria.
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Borrowing History -->
    <?php if (count($history) > 0): ?>
    <div class="card mt-4">
        <div class="card-header bg-info text-white">
            <h5 class="mb-0">
                <i class="fas fa-history me-2"></i>Borrowing History
            </h5>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Book</th>
                            <th>Borrow Date</th>
                            <th>Return Date</th>
                            <th>Status</th>
                            <th>Fine</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($history as $record): ?>
                        <tr>
                            <td>
                                <strong><?php echo $record['title']; ?></strong>
                                <br><small><?php echo $record['book_id']; ?></small>
                            </td>
                            <td><?php echo date('M d, Y', strtotime($record['borrow_date'])); ?></td>
                            <td>
                                <?php echo $record['return_date'] ? date('M d, Y', strtotime($record['return_date'])) : '-'; ?>
                            </td>
                            <td>
                                <span class="badge bg-<?php 
                                    echo $record['status'] == 'Returned' ? 'success' : 
                                        ($record['status'] == 'Overdue' ? 'danger' : 'warning'); 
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
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- Borrow Confirmation Modal -->
<div class="modal fade" id="borrowModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Confirm Borrow</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to borrow "<span id="bookTitle"></span>"?</p>
                <p class="text-muted small">
                    <i class="fas fa-info-circle me-1"></i>
                    Books must be returned within 14 days. Overdue books incur a fine of $0.50 per day.
                </p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <a href="#" id="confirmBorrowBtn" class="btn btn-primary">
                    <i class="fas fa-check me-2"></i>Confirm Borrow
                </a>
            </div>
        </div>
    </div>
</div>

<script>
document.querySelectorAll('.borrow-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        const bookId = this.dataset.bookId;
        const bookTitle = this.dataset.bookTitle;
        
        document.getElementById('bookTitle').textContent = bookTitle;
        document.getElementById('confirmBorrowBtn').href = 'borrow_book.php?book_id=' + bookId;
        
        new bootstrap.Modal(document.getElementById('borrowModal')).show();
    });
});

// Search as you type (optional)
let searchTimeout;
document.querySelector('input[name="search"]').addEventListener('keyup', function() {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => {
        this.form.submit();
    }, 500);
});
</script>

<style>
.stat-card {
    transition: all 0.3s;
    border: none;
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
}

.stat-card .stat-icon {
    position: absolute;
    right: 20px;
    top: 20px;
    font-size: 48px;
    opacity: 0.3;
}

.book-card {
    transition: all 0.3s;
    border: 1px solid #e0e0e0;
}

.book-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 10px 25px rgba(0,0,0,0.1);
    border-color: var(--primary-color);
}

.book-details p {
    margin-bottom: 5px;
    font-size: 13px;
}

.book-details strong {
    color: #555;
}

.badge {
    padding: 8px 12px;
    font-size: 12px;
}

.table td {
    vertical-align: middle;
}
</style>

<?php require_once '../includes/footer.php'; ?>