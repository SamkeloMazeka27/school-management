<?php
require_once '../config/database.php';
require_once '../includes/header.php';
require_once '../includes/functions.php';

checkRole(['librarian']);

$database = new Database();
$db = $database->getConnection();

// Get search parameters
$query = isset($_GET['q']) ? $_GET['q'] : '';
$category = isset($_GET['category']) ? $_GET['category'] : '';
$availability = isset($_GET['availability']) ? $_GET['availability'] : '';

// Get all categories for filter
$categories_query = "SELECT DISTINCT category FROM books WHERE category IS NOT NULL ORDER BY category";
$categories_stmt = $db->prepare($categories_query);
$categories_stmt->execute();
$categories = $categories_stmt->fetchAll(PDO::FETCH_COLUMN);

// Build search query
$search_query = "SELECT b.*, 
                 (SELECT COUNT(*) FROM book_borrowings WHERE book_id = b.id AND status = 'Borrowed') as currently_borrowed
                 FROM books b
                 WHERE 1=1";

$params = [];

if (!empty($query)) {
    $search_query .= " AND (b.title LIKE :search 
                           OR b.author LIKE :search 
                           OR b.isbn LIKE :search 
                           OR b.book_id LIKE :search
                           OR b.publisher LIKE :search)";
    $params[':search'] = "%$query%";
}

if (!empty($category)) {
    $search_query .= " AND b.category = :category";
    $params[':category'] = $category;
}

if ($availability == 'available') {
    $search_query .= " AND b.available_quantity > 0";
} elseif ($availability == 'unavailable') {
    $search_query .= " AND b.available_quantity = 0";
}

$search_query .= " ORDER BY b.title";

$stmt = $db->prepare($search_query);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->execute();
$results = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Search Books";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-search me-2"></i>Search Books
        </h2>
        <div class="user-info">
            <span>Welcome, <?php echo $_SESSION['full_name']; ?></span>
            <div class="avatar">
                <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
            </div>
        </div>
    </div>

    <!-- Search Form -->
    <div class="card mb-4">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0">Search Criteria</h5>
        </div>
        <div class="card-body">
            <form method="GET" class="row">
                <div class="col-md-5 mb-3">
                    <label class="form-label">Search Term</label>
                    <input type="text" name="q" class="form-control form-control-lg" 
                           placeholder="Search by title, author, ISBN, ID..." 
                           value="<?php echo htmlspecialchars($query); ?>">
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
                <div class="col-md-2 mb-3">
                    <label class="form-label">Availability</label>
                    <select name="availability" class="form-control">
                        <option value="">All</option>
                        <option value="available" <?php echo $availability == 'available' ? 'selected' : ''; ?>>Available</option>
                        <option value="unavailable" <?php echo $availability == 'unavailable' ? 'selected' : ''; ?>>Unavailable</option>
                    </select>
                </div>
                <div class="col-md-2 mb-3">
                    <label class="form-label">&nbsp;</label>
                    <button type="submit" class="btn btn-primary btn-lg w-100">
                        <i class="fas fa-search me-2"></i>Search
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Search Results -->
    <div class="card">
        <div class="card-header bg-success text-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Search Results</h5>
            <span class="badge bg-light text-dark"><?php echo count($results); ?> books found</span>
        </div>
        <div class="card-body">
            <?php if (count($results) > 0): ?>
                <div class="row">
                    <?php foreach ($results as $book): ?>
                    <div class="col-md-6 mb-3">
                        <div class="card book-card h-100">
                            <div class="card-body">
                                <div class="d-flex">
                                    <div class="book-icon me-3">
                                        <i class="fas fa-book fa-3x text-primary"></i>
                                    </div>
                                    <div class="book-details flex-grow-1">
                                        <h5 class="card-title"><?php echo $book['title']; ?></h5>
                                        <p class="card-text text-muted">
                                            <small>by <?php echo $book['author'] ?? 'Unknown'; ?></small>
                                        </p>
                                        <div class="row mt-2">
                                            <div class="col-md-6">
                                                <p class="mb-1"><strong>Book ID:</strong> <?php echo $book['book_id']; ?></p>
                                                <p class="mb-1"><strong>Category:</strong> <?php echo $book['category'] ?? 'General'; ?></p>
                                            </div>
                                            <div class="col-md-6">
                                                <p class="mb-1"><strong>ISBN:</strong> <?php echo $book['isbn'] ?? 'N/A'; ?></p>
                                                <p class="mb-1"><strong>Shelf:</strong> <?php echo $book['shelf_location'] ?? 'A1'; ?></p>
                                            </div>
                                        </div>
                                        <div class="mt-2">
                                            <span class="badge bg-<?php echo $book['available_quantity'] > 0 ? 'success' : 'danger'; ?>">
                                                Available: <?php echo $book['available_quantity']; ?>/<?php echo $book['quantity']; ?>
                                            </span>
                                            <span class="badge bg-info ms-2">
                                                Borrowed: <?php echo $book['currently_borrowed']; ?>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="card-footer bg-white">
                                <?php if ($book['available_quantity'] > 0): ?>
                                    <a href="issue_book.php?book_id=<?php echo $book['id']; ?>" class="btn btn-sm btn-success">
                                        <i class="fas fa-hand-holding me-1"></i>Issue
                                    </a>
                                <?php endif; ?>
                                <a href="book_history.php?id=<?php echo $book['id']; ?>" class="btn btn-sm btn-info">
                                    <i class="fas fa-history me-1"></i>History
                                </a>
                                <a href="edit_book.php?id=<?php echo $book['id']; ?>" class="btn btn-sm btn-primary">
                                    <i class="fas fa-edit me-1"></i>Edit
                                </a>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php elseif (!empty($query) || !empty($category) || !empty($availability)): ?>
                <p class="text-muted text-center py-4">No books found matching your criteria.</p>
            <?php else: ?>
                <p class="text-muted text-center py-4">Enter search criteria to find books.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<style>
.book-card {
    transition: all 0.3s;
    border: 1px solid #e0e0e0;
}

.book-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 25px rgba(0,0,0,0.1);
    border-color: var(--primary-color);
}

.book-icon {
    width: 60px;
    text-align: center;
}

.book-details p {
    margin-bottom: 5px;
    font-size: 13px;
}

.badge {
    padding: 5px 10px;
    font-size: 11px;
}

.card-footer {
    border-top: 1px solid #e0e0e0;
}
</style>

<?php require_once '../includes/footer.php'; ?>