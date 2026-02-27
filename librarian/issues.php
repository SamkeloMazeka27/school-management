<?php
require_once '../config/database.php';
require_once '../includes/header.php';
require_once '../includes/functions.php';

checkRole(['librarian']);

$database = new Database();
$db = $database->getConnection();

// Get filter parameters
$status = isset($_GET['status']) ? $_GET['status'] : 'Borrowed';
$student_filter = isset($_GET['student_id']) ? $_GET['student_id'] : '';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';

// Get all students for filter
$students_query = "SELECT s.id, s.student_id, u.full_name 
                   FROM students s
                   JOIN users u ON s.user_id = u.id
                   ORDER BY u.full_name";
$students_stmt = $db->prepare($students_query);
$students_stmt->execute();
$students = $students_stmt->fetchAll(PDO::FETCH_ASSOC);

// Build query
$query = "SELECT bb.*, b.title, b.book_id, b.author,
          s.student_id, u.full_name as student_name,
          u2.full_name as issued_by_name, u3.full_name as returned_to_name,
          DATEDIFF(CURDATE(), bb.due_date) as days_overdue
          FROM book_borrowings bb
          JOIN books b ON bb.book_id = b.id
          JOIN students s ON bb.student_id = s.id
          JOIN users u ON s.user_id = u.id
          LEFT JOIN users u2 ON bb.issued_by = u2.id
          LEFT JOIN users u3 ON bb.returned_to = u3.id
          WHERE 1=1";

$params = [];

if (!empty($status)) {
    $query .= " AND bb.status = :status";
    $params[':status'] = $status;
}

if (!empty($student_filter)) {
    $query .= " AND bb.student_id = :student_id";
    $params[':student_id'] = $student_filter;
}

if (!empty($date_from)) {
    $query .= " AND bb.borrow_date >= :date_from";
    $params[':date_from'] = $date_from;
}

if (!empty($date_to)) {
    $query .= " AND bb.borrow_date <= :date_to";
    $params[':date_to'] = $date_to;
}

$query .= " ORDER BY bb.borrow_date DESC";

$stmt = $db->prepare($query);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->execute();
$issues = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate statistics
$total_issues = count($issues);
$overdue_count = 0;
foreach ($issues as $issue) {
    if ($issue['status'] == 'Borrowed' && $issue['days_overdue'] > 0) {
        $overdue_count++;
    }
}

$page_title = "Book Issues";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-hand-holding me-2"></i>Book Issues
        </h2>
        <div class="user-info">
            <span>Welcome, <?php echo $_SESSION['full_name']; ?></span>
            <div class="avatar">
                <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
            </div>
        </div>
    </div>

    <!-- Summary Cards -->
    <div class="row mb-4">
        <div class="col-md-4">
            <div class="card stat-card bg-primary text-white">
                <div class="card-body">
                    <div class="stat-title">Total Issues</div>
                    <div class="stat-value"><?php echo $total_issues; ?></div>
                    <i class="fas fa-book stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card stat-card bg-warning text-white">
                <div class="card-body">
                    <div class="stat-title">Currently Borrowed</div>
                    <div class="stat-value">
                        <?php 
                        $borrowed = array_filter($issues, function($i) { return $i['status'] == 'Borrowed'; });
                        echo count($borrowed);
                        ?>
                    </div>
                    <i class="fas fa-hand-holding stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card stat-card bg-danger text-white">
                <div class="card-body">
                    <div class="stat-title">Overdue</div>
                    <div class="stat-value"><?php echo $overdue_count; ?></div>
                    <i class="fas fa-exclamation-triangle stat-icon"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="card mb-4">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0">Filter Issues</h5>
        </div>
        <div class="card-body">
            <form method="GET" class="row">
                <div class="col-md-2 mb-3">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-control">
                        <option value="Borrowed" <?php echo $status == 'Borrowed' ? 'selected' : ''; ?>>Borrowed</option>
                        <option value="Returned" <?php echo $status == 'Returned' ? 'selected' : ''; ?>>Returned</option>
                        <option value="Overdue" <?php echo $status == 'Overdue' ? 'selected' : ''; ?>>Overdue</option>
                        <option value="">All</option>
                    </select>
                </div>
                <div class="col-md-3 mb-3">
                    <label class="form-label">Student</label>
                    <select name="student_id" class="form-control">
                        <option value="">All Students</option>
                        <?php foreach ($students as $student): ?>
                        <option value="<?php echo $student['id']; ?>" <?php echo $student_filter == $student['id'] ? 'selected' : ''; ?>>
                            <?php echo $student['full_name']; ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2 mb-3">
                    <label class="form-label">From Date</label>
                    <input type="date" name="date_from" class="form-control" value="<?php echo $date_from; ?>">
                </div>
                <div class="col-md-2 mb-3">
                    <label class="form-label">To Date</label>
                    <input type="date" name="date_to" class="form-control" value="<?php echo $date_to; ?>">
                </div>
                <div class="col-md-3 mb-3">
                    <label class="form-label">&nbsp;</label>
                    <div>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-search me-2"></i>Apply Filters
                        </button>
                        <a href="issues.php" class="btn btn-secondary">Clear</a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Issues Table -->
    <div class="card">
        <div class="card-header bg-success text-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Issue Records</h5>
            <span class="badge bg-light text-dark"><?php echo count($issues); ?> records</span>
        </div>
        <div class="card-body">
            <?php if (count($issues) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Book</th>
                                <th>Student</th>
                                <th>Borrow Date</th>
                                <th>Due Date</th>
                                <th>Return Date</th>
                                <th>Status</th>
                                <th>Fine</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($issues as $issue): 
                                $is_overdue = $issue['status'] == 'Borrowed' && $issue['days_overdue'] > 0;
                            ?>
                            <tr class="<?php echo $is_overdue ? 'table-danger' : ($issue['status'] == 'Returned' ? 'table-success' : ''); ?>">
                                <td>
                                    <strong><?php echo $issue['title']; ?></strong>
                                    <br><small><?php echo $issue['book_id']; ?></small>
                                </td>
                                <td>
                                    <?php echo $issue['student_name']; ?>
                                    <br><small><?php echo $issue['student_id']; ?></small>
                                </td>
                                <td><?php echo date('M d, Y', strtotime($issue['borrow_date'])); ?></td>
                                <td>
                                    <?php echo date('M d, Y', strtotime($issue['due_date'])); ?>
                                    <?php if ($is_overdue): ?>
                                        <br><span class="badge bg-danger"><?php echo $issue['days_overdue']; ?> days overdue</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php echo $issue['return_date'] ? date('M d, Y', strtotime($issue['return_date'])) : '-'; ?>
                                </td>
                                <td>
                                    <span class="badge bg-<?php 
                                        echo $issue['status'] == 'Borrowed' ? ($is_overdue ? 'danger' : 'warning') : 'success'; 
                                    ?>">
                                        <?php echo $issue['status']; ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($issue['fine_amount'] > 0): ?>
                                        <span class="text-danger">$<?php echo number_format($issue['fine_amount'], 2); ?></span>
                                    <?php else: ?>
                                        $0.00
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($issue['status'] == 'Borrowed'): ?>
                                        <a href="return_book.php?id=<?php echo $issue['id']; ?>" class="btn btn-sm btn-success">
                                            <i class="fas fa-undo"></i> Return
                                        </a>
                                    <?php endif; ?>
                                    <button class="btn btn-sm btn-info" onclick="viewIssue(<?php echo $issue['id']; ?>)">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-muted text-center py-4">No issue records found.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- View Issue Modal -->
<div class="modal fade" id="viewIssueModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Issue Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="issueDetails">
                Loading...
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
function viewIssue(id) {
    fetch('get_issue.php?id=' + id)
        .then(response => response.json())
        .then(data => {
            let html = `
                <p><strong>Book:</strong> ${data.title} (${data.book_id})</p>
                <p><strong>Student:</strong> ${data.student_name} (${data.student_id})</p>
                <p><strong>Borrow Date:</strong> ${data.borrow_date}</p>
                <p><strong>Due Date:</strong> ${data.due_date}</p>
                <p><strong>Return Date:</strong> ${data.return_date || 'Not returned'}</p>
                <p><strong>Status:</strong> <span class="badge bg-${data.status == 'Borrowed' ? 'warning' : 'success'}">${data.status}</span></p>
                <p><strong>Fine Amount:</strong> $${parseFloat(data.fine_amount || 0).toFixed(2)}</p>
                <p><strong>Issued By:</strong> ${data.issued_by_name || 'System'}</p>
                <p><strong>Returned To:</strong> ${data.returned_to_name || 'Not returned'}</p>
            `;
            document.getElementById('issueDetails').innerHTML = html;
            new bootstrap.Modal(document.getElementById('viewIssueModal')).show();
        });
}
</script>

<?php require_once '../includes/footer.php'; ?>