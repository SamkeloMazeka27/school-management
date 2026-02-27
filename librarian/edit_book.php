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

// Handle form submission
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $title = trim($_POST['title']);
    $author = trim($_POST['author']);
    $publisher = trim($_POST['publisher']);
    $isbn = trim($_POST['isbn']);
    $category = trim($_POST['category']);
    $quantity = (int)$_POST['quantity'];
    $available_quantity = (int)$_POST['available_quantity'];
    $shelf_location = trim($_POST['shelf_location']);
    $description = trim($_POST['description']);
    
    // Validation
    if (empty($title) || $quantity < 0 || $available_quantity < 0) {
        $error = "Please fill in all required fields with valid values.";
    } elseif ($available_quantity > $quantity) {
        $error = "Available quantity cannot exceed total quantity.";
    } else {
        try {
            $query = "UPDATE books SET 
                      title = :title, 
                      author = :author, 
                      publisher = :publisher, 
                      isbn = :isbn, 
                      category = :category, 
                      quantity = :quantity, 
                      available_quantity = :available_quantity, 
                      shelf_location = :shelf_location
                      WHERE id = :id";
            $stmt = $db->prepare($query);
            $stmt->bindParam(':title', $title);
            $stmt->bindParam(':author', $author);
            $stmt->bindParam(':publisher', $publisher);
            $stmt->bindParam(':isbn', $isbn);
            $stmt->bindParam(':category', $category);
            $stmt->bindParam(':quantity', $quantity);
            $stmt->bindParam(':available_quantity', $available_quantity);
            $stmt->bindParam(':shelf_location', $shelf_location);
            $stmt->bindParam(':id', $book_id);
            $stmt->execute();
            
            $message = "Book updated successfully!";
            
            // Refresh book data
            $stmt = $db->prepare("SELECT * FROM books WHERE id = ?");
            $stmt->execute([$book_id]);
            $book = $stmt->fetch(PDO::FETCH_ASSOC);
            
        } catch (Exception $e) {
            $error = "Error updating book: " . $e->getMessage();
        }
    }
}

$page_title = "Edit Book";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-edit me-2"></i>Edit Book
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
                    <h5 class="mb-0">Edit Book: <?php echo $book['title']; ?></h5>
                </div>
                <div class="card-body">
                    <form method="POST" id="editBookForm">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Book ID</label>
                                <input type="text" class="form-control" value="<?php echo $book['book_id']; ?>" readonly>
                                <small class="text-muted">Book ID cannot be changed</small>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">ISBN</label>
                                <input type="text" name="isbn" class="form-control" value="<?php echo $book['isbn'] ?? ''; ?>">
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Title *</label>
                            <input type="text" name="title" class="form-control" value="<?php echo $book['title']; ?>" required>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Author</label>
                                <input type="text" name="author" class="form-control" value="<?php echo $book['author'] ?? ''; ?>">
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Publisher</label>
                                <input type="text" name="publisher" class="form-control" value="<?php echo $book['publisher'] ?? ''; ?>">
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Category</label>
                                <input type="text" name="category" class="form-control" value="<?php echo $book['category'] ?? ''; ?>">
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Shelf Location</label>
                                <input type="text" name="shelf_location" class="form-control" value="<?php echo $book['shelf_location'] ?? ''; ?>">
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Total Quantity *</label>
                                <input type="number" name="quantity" class="form-control" value="<?php echo $book['quantity']; ?>" min="0" required>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Available Quantity *</label>
                                <input type="number" name="available_quantity" class="form-control" value="<?php echo $book['available_quantity']; ?>" min="0" max="<?php echo $book['quantity']; ?>" required>
                                <small class="text-muted">Cannot exceed total quantity</small>
                            </div>
                        </div>
                        
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            Currently borrowed: <strong><?php echo $book['quantity'] - $book['available_quantity']; ?></strong> copies
                        </div>
                        
                        <div class="text-center">
                            <button type="submit" class="btn btn-success btn-lg">
                                <i class="fas fa-save me-2"></i>Update Book
                            </button>
                            <a href="books.php" class="btn btn-secondary btn-lg">Cancel</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.querySelector('input[name="quantity"]').addEventListener('change', function() {
    const maxAvailable = this.value;
    const availableInput = document.querySelector('input[name="available_quantity"]');
    availableInput.max = maxAvailable;
    if (parseInt(availableInput.value) > parseInt(maxAvailable)) {
        availableInput.value = maxAvailable;
    }
});
</script>

<?php require_once '../includes/footer.php'; ?>