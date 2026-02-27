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

// Handle form submission
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $book_id = strtoupper(trim($_POST['book_id']));
    $title = trim($_POST['title']);
    $author = trim($_POST['author']);
    $publisher = trim($_POST['publisher']);
    $isbn = trim($_POST['isbn']);
    $category = trim($_POST['category']);
    $quantity = (int)$_POST['quantity'];
    $shelf_location = trim($_POST['shelf_location']);
    $description = trim($_POST['description']);
    
    // Validation
    if (empty($book_id) || empty($title) || empty($quantity) || $quantity < 1) {
        $error = "Please fill in all required fields.";
    } else {
        try {
            // Check if book ID already exists
            $check = $db->prepare("SELECT id FROM books WHERE book_id = ?");
            $check->execute([$book_id]);
            if ($check->rowCount() > 0) {
                $error = "Book ID already exists. Please use a different ID.";
            } else {
                $query = "INSERT INTO books (book_id, title, author, publisher, isbn, category, quantity, available_quantity, shelf_location, added_date) 
                          VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, CURDATE())";
                $stmt = $db->prepare($query);
                $stmt->execute([$book_id, $title, $author, $publisher, $isbn, $category, $quantity, $quantity, $shelf_location]);
                
                $message = "Book added successfully!";
                
                // Clear form
                $_POST = [];
            }
        } catch (Exception $e) {
            $error = "Error adding book: " . $e->getMessage();
        }
    }
}

// Generate suggested book ID
$suggested_id = 'BK' . date('Y') . str_pad(mt_rand(1, 999), 3, '0', STR_PAD_LEFT);

$page_title = "Add New Book";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-plus-circle me-2"></i>Add New Book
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
                    <h5 class="mb-0">Book Information</h5>
                </div>
                <div class="card-body">
                    <form method="POST" id="addBookForm">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Book ID *</label>
                                <input type="text" name="book_id" class="form-control" 
                                       value="<?php echo $_POST['book_id'] ?? $suggested_id; ?>" required>
                                <small class="text-muted">Unique identifier for the book</small>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">ISBN (Optional)</label>
                                <input type="text" name="isbn" class="form-control" 
                                       value="<?php echo $_POST['isbn'] ?? ''; ?>">
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Title *</label>
                            <input type="text" name="title" class="form-control" 
                                   value="<?php echo $_POST['title'] ?? ''; ?>" required>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Author</label>
                                <input type="text" name="author" class="form-control" 
                                       value="<?php echo $_POST['author'] ?? ''; ?>">
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Publisher</label>
                                <input type="text" name="publisher" class="form-control" 
                                       value="<?php echo $_POST['publisher'] ?? ''; ?>">
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Category</label>
                                <input type="text" name="category" class="form-control" 
                                       value="<?php echo $_POST['category'] ?? ''; ?>" 
                                       placeholder="e.g., Fiction, Science, History">
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Shelf Location</label>
                                <input type="text" name="shelf_location" class="form-control" 
                                       value="<?php echo $_POST['shelf_location'] ?? ''; ?>" 
                                       placeholder="e.g., A1, B2, C3">
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Quantity *</label>
                                <input type="number" name="quantity" class="form-control" 
                                       value="<?php echo $_POST['quantity'] ?? 1; ?>" 
                                       min="1" required>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Description</label>
                            <textarea name="description" class="form-control" rows="3"><?php echo $_POST['description'] ?? ''; ?></textarea>
                        </div>
                        
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            All books are added with available quantity equal to total quantity.
                        </div>
                        
                        <div class="text-center">
                            <button type="submit" class="btn btn-success btn-lg">
                                <i class="fas fa-save me-2"></i>Add Book
                            </button>
                            <a href="books.php" class="btn btn-secondary btn-lg">Cancel</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>