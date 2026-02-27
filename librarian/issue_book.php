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

// Get all students for dropdown
$students_query = "SELECT s.id, s.student_id, u.full_name 
                   FROM students s
                   JOIN users u ON s.user_id = u.id
                   ORDER BY u.full_name";
$students_stmt = $db->prepare($students_query);
$students_stmt->execute();
$students = $students_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get all available books for dropdown
$books_query = "SELECT * FROM books WHERE available_quantity > 0 ORDER BY title";
$books_stmt = $db->prepare($books_query);
$books_stmt->execute();
$books = $books_stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle form submission
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $student_id = $_POST['student_id'];
    $book_id = $_POST['book_id'];
    $due_date = $_POST['due_date'];
    $notes = $_POST['notes'] ?? '';
    
    // Validation
    if (empty($student_id) || empty($book_id) || empty($due_date)) {
        $error = "Please fill in all required fields.";
    } else {
        try {
            $db->beginTransaction();
            
            // Check if book is available
            $book_check = $db->prepare("SELECT available_quantity FROM books WHERE id = ? FOR UPDATE");
            $book_check->execute([$book_id]);
            $book = $book_check->fetch(PDO::FETCH_ASSOC);
            
            if ($book['available_quantity'] <= 0) {
                throw new Exception("This book is not available for borrowing.");
            }
            
            // Check if student already has this book borrowed
            $borrow_check = $db->prepare("SELECT id FROM book_borrowings WHERE student_id = ? AND book_id = ? AND status = 'Borrowed'");
            $borrow_check->execute([$student_id, $book_id]);
            if ($borrow_check->rowCount() > 0) {
                throw new Exception("Student already has this book borrowed.");
            }
            
            // Create borrowing record
            $query = "INSERT INTO book_borrowings (book_id, student_id, borrow_date, due_date, status, issued_by) 
                      VALUES (?, ?, CURDATE(), ?, 'Borrowed', ?)";
            $stmt = $db->prepare($query);
            $stmt->execute([$book_id, $student_id, $due_date, $user_id]);
            
            // Update book available quantity
            $update = $db->prepare("UPDATE books SET available_quantity = available_quantity - 1 WHERE id = ?");
            $update->execute([$book_id]);
            
            $db->commit();
            $message = "Book issued successfully!";
            
        } catch (Exception $e) {
            $db->rollBack();
            $error = "Error issuing book: " . $e->getMessage();
        }
    }
}

$page_title = "Issue Book";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-hand-holding me-2"></i>Issue Book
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
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0">Issue Book to Student</h5>
                </div>
                <div class="card-body">
                    <form method="POST" id="issueForm">
                        <div class="mb-3">
                            <label class="form-label">Select Student *</label>
                            <select name="student_id" class="form-control" required id="studentSelect">
                                <option value="">-- Choose a student --</option>
                                <?php foreach ($students as $student): ?>
                                <option value="<?php echo $student['id']; ?>">
                                    <?php echo $student['full_name']; ?> (<?php echo $student['student_id']; ?>)
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Select Book *</label>
                            <select name="book_id" class="form-control" required id="bookSelect">
                                <option value="">-- Choose a book --</option>
                                <?php foreach ($books as $book): ?>
                                <option value="<?php echo $book['id']; ?>" data-available="<?php echo $book['available_quantity']; ?>">
                                    <?php echo $book['title']; ?> by <?php echo $book['author'] ?? 'Unknown'; ?> 
                                    (Available: <?php echo $book['available_quantity']; ?>)
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Due Date *</label>
                            <input type="date" name="due_date" class="form-control" 
                                   value="<?php echo date('Y-m-d', strtotime('+14 days')); ?>" 
                                   min="<?php echo date('Y-m-d'); ?>" required>
                            <small class="text-muted">Default: 14 days from today</small>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Notes (Optional)</label>
                            <textarea name="notes" class="form-control" rows="2" 
                                      placeholder="Any additional notes about this issue"></textarea>
                        </div>
                        
                        <div class="alert alert-info" id="bookInfo" style="display: none;">
                            <i class="fas fa-info-circle me-2"></i>
                            <span id="availableInfo"></span>
                        </div>
                        
                        <div class="text-center">
                            <button type="submit" class="btn btn-success btn-lg">
                                <i class="fas fa-hand-holding me-2"></i>Issue Book
                            </button>
                            <a href="dashboard.php" class="btn btn-secondary btn-lg">Cancel</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.getElementById('bookSelect').addEventListener('change', function() {
    const selected = this.options[this.selectedIndex];
    const available = selected.getAttribute('data-available');
    const bookInfo = document.getElementById('bookInfo');
    const availableInfo = document.getElementById('availableInfo');
    
    if (selected.value) {
        bookInfo.style.display = 'block';
        availableInfo.textContent = `Available copies: ${available}`;
    } else {
        bookInfo.style.display = 'none';
    }
});

// Form validation
document.getElementById('issueForm').addEventListener('submit', function(e) {
    const student = document.getElementById('studentSelect').value;
    const book = document.getElementById('bookSelect').value;
    const dueDate = document.querySelector('input[name="due_date"]').value;
    
    if (!student || !book || !dueDate) {
        e.preventDefault();
        alert('Please fill in all required fields.');
    }
});
</script>

<?php require_once '../includes/footer.php'; ?>