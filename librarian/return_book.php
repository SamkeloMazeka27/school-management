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

// Get borrowing ID from URL
$borrowing_id = isset($_GET['id']) ? $_GET['id'] : 0;

// Get borrowing details
$query = "SELECT bb.*, b.title, b.book_id, b.quantity, b.available_quantity,
          s.student_id, u.full_name as student_name
          FROM book_borrowings bb
          JOIN books b ON bb.book_id = b.id
          JOIN students s ON bb.student_id = s.id
          JOIN users u ON s.user_id = u.id
          WHERE bb.id = :id AND bb.status = 'Borrowed'";
$stmt = $db->prepare($query);
$stmt->bindParam(':id', $borrowing_id);
$stmt->execute();
$borrowing = $stmt->fetch(PDO::FETCH_ASSOC);

// Handle return submission
$message = '';
$error = '';
$fine_amount = 0;

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['return_book'])) {
    $borrowing_id = $_POST['borrowing_id'];
    $fine = $_POST['fine_amount'] ?? 0;
    $condition = $_POST['condition'] ?? 'Good';
    $notes = $_POST['notes'] ?? '';
    
    try {
        $db->beginTransaction();
        
        // Calculate fine if overdue
        $due_date = $_POST['due_date'];
        $return_date = date('Y-m-d');
        $days_overdue = 0;
        
        if (strtotime($return_date) > strtotime($due_date)) {
            $days_overdue = floor((strtotime($return_date) - strtotime($due_date)) / (60 * 60 * 24));
            $fine = $days_overdue * 0.50; // $0.50 per day overdue
        }
        
        // Update borrowing record
        $update = $db->prepare("UPDATE book_borrowings 
                                SET status = 'Returned', return_date = CURDATE(), fine_amount = ?, returned_to = ? 
                                WHERE id = ?");
        $update->execute([$fine, $user_id, $borrowing_id]);
        
        // Update book available quantity
        $book_update = $db->prepare("UPDATE books SET available_quantity = available_quantity + 1 WHERE id = ?");
        $book_update->execute([$borrowing['book_id']]);
        
        $db->commit();
        
        $_SESSION['success'] = "Book returned successfully! Fine amount: $" . number_format($fine, 2);
        header('Location: issues.php');
        exit();
        
    } catch (Exception $e) {
        $db->rollBack();
        $error = "Error returning book: " . $e->getMessage();
    }
}

// Calculate fine if overdue
if ($borrowing) {
    $today = time();
    $due = strtotime($borrowing['due_date']);
    if ($today > $due) {
        $days_overdue = floor(($today - $due) / (60 * 60 * 24));
        $fine_amount = $days_overdue * 0.50;
    }
}

$page_title = "Return Book";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-undo me-2"></i>Return Book
        </h2>
        <div class="user-info">
            <span>Welcome, <?php echo $_SESSION['full_name']; ?></span>
            <div class="avatar">
                <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
            </div>
        </div>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger"><?php echo $error; ?></div>
    <?php endif; ?>

    <?php if (!$borrowing): ?>
        <div class="alert alert-warning">
            <i class="fas fa-exclamation-triangle me-2"></i>
            No active borrowing found with this ID.
        </div>
        <div class="text-center">
            <a href="issues.php" class="btn btn-primary">Back to Issues</a>
        </div>
    <?php else: ?>

    <div class="row">
        <div class="col-md-8 mx-auto">
            <div class="card">
                <div class="card-header bg-warning text-white">
                    <h5 class="mb-0">Return Book: <?php echo $borrowing['title']; ?></h5>
                </div>
                <div class="card-body">
                    <!-- Book Details -->
                    <div class="row mb-4">
                        <div class="col-md-6">
                            <table class="table table-bordered">
                                <tr>
                                    <th>Book ID:</th>
                                    <td><?php echo $borrowing['book_id']; ?></td>
                                </tr>
                                <tr>
                                    <th>Title:</th>
                                    <td><?php echo $borrowing['title']; ?></td>
                                </tr>
                                <tr>
                                    <th>Student:</th>
                                    <td><?php echo $borrowing['student_name']; ?> (<?php echo $borrowing['student_id']; ?>)</td>
                                </tr>
                            </table>
                        </div>
                        <div class="col-md-6">
                            <table class="table table-bordered">
                                <tr>
                                    <th>Borrow Date:</th>
                                    <td><?php echo date('M d, Y', strtotime($borrowing['borrow_date'])); ?></td>
                                </tr>
                                <tr>
                                    <th>Due Date:</th>
                                    <td class="<?php echo strtotime($borrowing['due_date']) < time() ? 'text-danger' : ''; ?>">
                                        <?php echo date('M d, Y', strtotime($borrowing['due_date'])); ?>
                                    </td>
                                </tr>
                                <tr>
                                    <th>Return Date:</th>
                                    <td class="text-success"><?php echo date('M d, Y'); ?></td>
                                </tr>
                            </table>
                        </div>
                    </div>
                    
                    <!-- Fine Calculation -->
                    <?php if ($fine_amount > 0): ?>
                    <div class="alert alert-danger">
                        <h6><i class="fas fa-exclamation-triangle me-2"></i>Overdue Fine</h6>
                        <p class="mb-0">
                            This book is <strong><?php echo $days_overdue; ?> days</strong> overdue.
                            Fine amount: <strong>$<?php echo number_format($fine_amount, 2); ?></strong>
                            ( $0.50 per day )
                        </p>
                    </div>
                    <?php endif; ?>
                    
                    <form method="POST">
                        <input type="hidden" name="return_book" value="1">
                        <input type="hidden" name="borrowing_id" value="<?php echo $borrowing['id']; ?>">
                        <input type="hidden" name="due_date" value="<?php echo $borrowing['due_date']; ?>">
                        <input type="hidden" name="fine_amount" value="<?php echo $fine_amount; ?>">
                        
                        <div class="mb-3">
                            <label class="form-label">Book Condition</label>
                            <select name="condition" class="form-control">
                                <option value="Good">Good</option>
                                <option value="Fair">Fair</option>
                                <option value="Poor">Poor</option>
                                <option value="Damaged">Damaged</option>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Return Notes</label>
                            <textarea name="notes" class="form-control" rows="2" 
                                      placeholder="Any notes about the book condition"></textarea>
                        </div>
                        
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            Returning this book will update the available quantity and mark it as returned.
                        </div>
                        
                        <div class="text-center">
                            <button type="submit" class="btn btn-success btn-lg" 
                                    onclick="return confirm('Confirm return of this book?')">
                                <i class="fas fa-undo me-2"></i>Confirm Return
                            </button>
                            <a href="issues.php" class="btn btn-secondary btn-lg">Cancel</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php require_once '../includes/footer.php'; ?>