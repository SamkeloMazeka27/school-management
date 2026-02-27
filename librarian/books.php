<?php
require_once '../config/database.php';
require_once '../includes/header.php';
require_once '../includes/functions.php';

checkRole(['librarian']);

$database = new Database();
$db = $database->getConnection();

// Get librarian information
$user_id = $_SESSION['user_id'];
$query = "SELECT l.*, u.full_name FROM librarians l JOIN users u ON l.user_id = u.id WHERE l.user_id = :user_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$librarian = $stmt->fetch(PDO::FETCH_ASSOC);

// Handle book deletion
$message = '';
$error = '';

if (isset($_GET['delete'])) {
    $book_id = $_GET['delete'];
    try {
        // Check if book has any borrowings
        $check = $db->prepare("SELECT COUNT(*) as count FROM book_borrowings WHERE book_id = ?");
        $check->execute([$book_id]);
        $borrow_count = $check->fetch(PDO::FETCH_ASSOC)['count'];
        
        if ($borrow_count > 0) {
            $error = "Cannot delete book with borrowing history.";
        } else {
            $query = "DELETE FROM books WHERE id = ?";
            $stmt = $db->prepare($query);
            $stmt->execute([$book_id]);
            $message = "Book deleted successfully!";
        }
    } catch (Exception $e) {
        $error = "Error deleting book: " . $e->getMessage();
    }
}

// Get filter and search parameters
$search = isset($_GET['search']) ? $_GET['search'] : '';
$category = isset($_GET['category']) ? $_GET['category'] : '';
$status = isset($_GET['status']) ? $_GET['status'] : '';

// Get all categories for filter
$categories_query = "SELECT DISTINCT category FROM books WHERE category IS NOT NULL ORDER BY category";
$categories_stmt = $db->prepare($categories_query);
$categories_stmt->execute();
$categories = $categories_stmt->fetchAll(PDO::FETCH_COLUMN);

// Build books query
$query = "SELECT b.*, 
          (SELECT COUNT(*) FROM book_borrowings WHERE book_id = b.id) as total_borrowings,
          (SELECT COUNT(*) FROM book_borrowings WHERE book_id = b.id AND status = 'Borrowed') as currently_borrowed
          FROM books b
          WHERE 1=1";

$params = [];

if (!empty($search)) {
    $query .= " AND (b.title LIKE :search OR b.author LIKE :search OR b.isbn LIKE :search OR b.book_id LIKE :search)";
    $params[':search'] = "%$search%";
}

if (!empty($category)) {
    $query .= " AND b.category = :category";
    $params[':category'] = $category;
}

if ($status == 'available') {
    $query .= " AND b.available_quantity > 0";
} elseif ($status == 'unavailable') {
    $query .= " AND b.available_quantity = 0";
} elseif ($status == 'borrowed') {
    $query .= " AND b.available_quantity < b.quantity";
}

$query .= " ORDER BY b.title";

$stmt = $db->prepare($query);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->execute();
$books = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get summary statistics
$total_books = count($books);
$total_copies = array_sum(array_column($books, 'quantity'));
$available_copies = array_sum(array_column($books, 'available_quantity'));
$borrowed_copies = $total_copies - $available_copies;

$page_title = "Manage Books";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-book me-2"></i>Manage Books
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

    <!-- Summary Cards -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card stat-card bg-primary text-white">
                <div class="card-body">
                    <div class="stat-title">Total Titles</div>
                    <div class="stat-value"><?php echo $total_books; ?></div>
                    <i class="fas fa-book stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-success text-white">
                <div class="card-body">
                    <div class="stat-title">Total Copies</div>
                    <div class="stat-value"><?php echo $total_copies; ?></div>
                    <i class="fas fa-copy stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-info text-white">
                <div class="card-body">
                    <div class="stat-title">Available</div>
                    <div class="stat-value"><?php echo $available_copies; ?></div>
                    <i class="fas fa-check-circle stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-warning text-white">
                <div class="card-body">
                    <div class="stat-title">Borrowed</div>
                    <div class="stat-value"><?php echo $borrowed_copies; ?></div>
                    <i class="fas fa-hand-holding stat-icon"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Add Book Button -->
    <div class="mb-3">
        <a href="add_book.php" class="btn btn-success">
            <i class="fas fa-plus-circle me-2"></i>Add New Book
        </a>
    </div>

    <!-- Filters -->
    <div class="card mb-4">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0">Filter Books</h5>
        </div>
        <div class="card-body">
            <form method="GET" class="row">
                <div class="col-md-4 mb-3">
                    <label class="form-label">Search</label>
                    <input type="text" name="search" class="form-control" 
                           placeholder="Search by title, author, ISBN..." 
                           value="<?php echo htmlspecialchars($search); ?>">
                </div>
                <div class="col-md-3 mb-3">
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
                <div class="col-md-3 mb-3">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-control">
                        <option value="">All Books</option>
                        <option value="available" <?php echo $status == 'available' ? 'selected' : ''; ?>>Available Only</option>
                        <option value="borrowed" <?php echo $status == 'borrowed' ? 'selected' : ''; ?>>Borrowed Only</option>
                        <option value="unavailable" <?php echo $status == 'unavailable' ? 'selected' : ''; ?>>Unavailable</option>
                    </select>
                </div>
                <div class="col-md-2 mb-3">
                    <label class="form-label">&nbsp;</label>
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="fas fa-search me-2"></i>Filter
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Books Table -->
    <div class="card">
        <div class="card-header bg-success text-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Book List</h5>
            <span class="badge bg-light text-dark"><?php echo count($books); ?> titles</span>
        </div>
        <div class="card-body">
            <?php if (count($books) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Book ID</th>
                                <th>Title</th>
                                <th>Author</th>
                                <th>Category</th>
                                <th>ISBN</th>
                                <th>Copies</th>
                                <th>Available</th>
                                <th>Borrowed</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($books as $book): ?>
                            <tr>
                                <td><strong><?php echo $book['book_id']; ?></strong></td>
                                <td><?php echo $book['title']; ?></td>
                                <td><?php echo $book['author'] ?? 'Unknown'; ?></td>
                                <td><?php echo $book['category'] ?? 'General'; ?></td>
                                <td><small><?php echo $book['isbn'] ?? 'N/A'; ?></small></td>
                                <td><?php echo $book['quantity']; ?></td>
                                <td>
                                    <span class="badge bg-<?php echo $book['available_quantity'] > 0 ? 'success' : 'danger'; ?>">
                                        <?php echo $book['available_quantity']; ?>
                                    </span>
                                </td>
                                <td><?php echo $book['currently_borrowed']; ?></td>
                                <td>
                                    <a href="edit_book.php?id=<?php echo $book['id']; ?>" class="btn btn-sm btn-info" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <a href="?delete=<?php echo $book['id']; ?>" class="btn btn-sm btn-danger" 
                                       onclick="return confirm('Delete this book?')" title="Delete">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                    <a href="book_history.php?id=<?php echo $book['id']; ?>" class="btn btn-sm btn-secondary" title="History">
                                        <i class="fas fa-history"></i>
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-muted text-center py-4">No books found.</p>
            <?php endif; ?>
        </div>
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

.table td {
    vertical-align: middle;
}

.badge {
    padding: 5px 10px;
    font-size: 11px;
}
</style>

<?php require_once '../includes/footer.php'; ?>