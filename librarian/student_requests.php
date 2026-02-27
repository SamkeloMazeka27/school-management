<?php
require_once '../config/database.php';
require_once '../includes/header.php';
require_once '../includes/functions.php';

checkRole(['librarian']);

$database = new Database();
$db = $database->getConnection();

// Get pending book requests
$query = "SELECT lr.*, u.full_name as student_name, s.student_id,
          b.title, b.book_id, b.author
          FROM librarian_requests lr
          JOIN students s ON lr.student_id = s.id
          JOIN users u ON s.user_id = u.id
          JOIN books b ON lr.book_id = b.id
          WHERE lr.status = 'Pending'
          ORDER BY lr.request_date ASC";
$stmt = $db->prepare($query);
$stmt->execute();
$pending_requests = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get approved requests waiting for collection
$query = "SELECT lr.*, u.full_name as student_name, s.student_id,
          b.title, b.book_id, b.author
          FROM librarian_requests lr
          JOIN students s ON lr.student_id = s.id
          JOIN users u ON s.user_id = u.id
          JOIN books b ON lr.book_id = b.id
          WHERE lr.status = 'Approved'
          ORDER BY lr.processed_date DESC";
$stmt = $db->prepare($query);
$stmt->execute();
$approved_requests = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get currently borrowed books
$query = "SELECT bb.*, u.full_name as student_name, s.student_id,
          b.title, b.book_id, b.author,
          DATEDIFF(CURDATE(), bb.due_date) as days_overdue
          FROM book_borrowings bb
          JOIN students s ON bb.student_id = s.id
          JOIN users u ON s.user_id = u.id
          JOIN books b ON bb.book_id = b.id
          WHERE bb.status = 'Borrowed'
          ORDER BY bb.due_date ASC";
$stmt = $db->prepare($query);
$stmt->execute();
$borrowed_books = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Student Library Requests";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-book me-2"></i>Student Library Requests
        </h2>
        <div class="user-info">
            <span>Welcome, <?php echo $_SESSION['full_name']; ?></span>
            <div class="avatar">
                <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
            </div>
        </div>
    </div>

    <!-- Pending Requests -->
    <div class="card mb-4">
        <div class="card-header bg-warning text-white">
            <h5 class="mb-0">Pending Requests (<?php echo count($pending_requests); ?>)</h5>
        </div>
        <div class="card-body">
            <?php if (count($pending_requests) > 0): ?>
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Student</th>
                            <th>Book</th>
                            <th>Request Date</th>
                            <th>Notes</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pending_requests as $request): ?>
                        <tr>
                            <td>
                                <strong><?php echo $request['student_name']; ?></strong>
                                <br><small><?php echo $request['student_id']; ?></small>
                            </td>
                            <td>
                                <strong><?php echo $request['title']; ?></strong>
                                <br><small><?php echo $request['book_id']; ?> by <?php echo $request['author']; ?></small>
                            </td>
                            <td><?php echo date('M d, Y', strtotime($request['request_date'])); ?></td>
                            <td><?php echo $request['notes'] ?: '-'; ?></td>
                            <td>
                                <button class="btn btn-sm btn-success" onclick="approveRequest(<?php echo $request['id']; ?>)">
                                    <i class="fas fa-check me-1"></i>Approve
                                </button>
                                <button class="btn btn-sm btn-danger" onclick="rejectRequest(<?php echo $request['id']; ?>)">
                                    <i class="fas fa-times me-1"></i>Reject
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="text-muted">No pending requests.</p>
            <?php endif; ?>
        </div>
    </div>

    <!-- Approved for Collection -->
    <div class="card mb-4">
        <div class="card-header bg-info text-white">
            <h5 class="mb-0">Awaiting Collection (<?php echo count($approved_requests); ?>)</h5>
        </div>
        <div class="card-body">
            <?php if (count($approved_requests) > 0): ?>
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Student</th>
                            <th>Book</th>
                            <th>Approved Date</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($approved_requests as $request): ?>
                        <tr>
                            <td>
                                <strong><?php echo $request['student_name']; ?></strong>
                                <br><small><?php echo $request['student_id']; ?></small>
                            </td>
                            <td>
                                <strong><?php echo $request['title']; ?></strong>
                                <br><small><?php echo $request['book_id']; ?></small>
                            </td>
                            <td><?php echo date('M d, Y', strtotime($request['processed_date'])); ?></td>
                            <td>
                                <button class="btn btn-sm btn-success" onclick="markCollected(<?php echo $request['id']; ?>)">
                                    <i class="fas fa-hand-holding me-1"></i>Mark Collected
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="text-muted">No books awaiting collection.</p>
            <?php endif; ?>
        </div>
    </div>

    <!-- Currently Borrowed -->
    <div class="card mb-4">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0">Currently Borrowed (<?php echo count($borrowed_books); ?>)</h5>
        </div>
        <div class="card-body">
            <?php if (count($borrowed_books) > 0): ?>
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Student</th>
                            <th>Book</th>
                            <th>Borrow Date</th>
                            <th>Due Date</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($borrowed_books as $book): 
                            $is_overdue = $book['days_overdue'] > 0;
                        ?>
                        <tr class="<?php echo $is_overdue ? 'table-danger' : ''; ?>">
                            <td>
                                <strong><?php echo $book['student_name']; ?></strong>
                                <br><small><?php echo $book['student_id']; ?></small>
                            </td>
                            <td>
                                <strong><?php echo $book['title']; ?></strong>
                                <br><small><?php echo $book['book_id']; ?></small>
                            </td>
                            <td><?php echo date('M d, Y', strtotime($book['borrow_date'])); ?></td>
                            <td>
                                <?php echo date('M d, Y', strtotime($book['due_date'])); ?>
                                <?php if ($is_overdue): ?>
                                    <br><span class="badge bg-danger"><?php echo $book['days_overdue']; ?> days overdue</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge bg-<?php echo $is_overdue ? 'danger' : 'warning'; ?>">
                                    <?php echo $is_overdue ? 'Overdue' : 'Borrowed'; ?>
                                </span>
                            </td>
                            <td>
                                <button class="btn btn-sm btn-success" onclick="returnBook(<?php echo $book['id']; ?>)">
                                    <i class="fas fa-undo me-1"></i>Return
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="text-muted">No books currently borrowed.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
function approveRequest(requestId) {
    if (confirm('Approve this book request?')) {
        window.location.href = 'process_request.php?id=' + requestId + '&action=approve';
    }
}

function rejectRequest(requestId) {
    if (confirm('Reject this book request?')) {
        window.location.href = 'process_request.php?id=' + requestId + '&action=reject';
    }
}

function markCollected(requestId) {
    if (confirm('Mark this book as collected by the student?')) {
        window.location.href = 'process_request.php?id=' + requestId + '&action=collect';
    }
}

function returnBook(borrowingId) {
    if (confirm('Mark this book as returned?')) {
        window.location.href = 'return_book.php?id=' + borrowingId;
    }
}
</script>

<?php require_once '../includes/footer.php'; ?>