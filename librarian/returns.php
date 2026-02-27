<?php
require_once '../config/database.php';
require_once '../includes/header.php';
require_once '../includes/functions.php';

checkRole(['librarian']);

$database = new Database();
$db = $database->getConnection();

// Get filter parameters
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

// Build query for returned books
$query = "SELECT bb.*, b.title, b.book_id, b.author,
          s.student_id, u.full_name as student_name,
          u2.full_name as issued_by_name, u3.full_name as returned_to_name
          FROM book_borrowings bb
          JOIN books b ON bb.book_id = b.id
          JOIN students s ON bb.student_id = s.id
          JOIN users u ON s.user_id = u.id
          LEFT JOIN users u2 ON bb.issued_by = u2.id
          LEFT JOIN users u3 ON bb.returned_to = u3.id
          WHERE bb.status = 'Returned'";

$params = [];

if (!empty($student_filter)) {
    $query .= " AND bb.student_id = :student_id";
    $params[':student_id'] = $student_filter;
}

if (!empty($date_from)) {
    $query .= " AND bb.return_date >= :date_from";
    $params[':date_from'] = $date_from;
}

if (!empty($date_to)) {
    $query .= " AND bb.return_date <= :date_to";
    $params[':date_to'] = $date_to;
}

$query .= " ORDER BY bb.return_date DESC";

$stmt = $db->prepare($query);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->execute();
$returns = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate statistics
$total_returns = count($returns);
$total_fines = array_sum(array_column($returns, 'fine_amount'));

$page_title = "Return History";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-history me-2"></i>Return History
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
        <div class="col-md-6">
            <div class="card stat-card bg-primary text-white">
                <div class="card-body">
                    <div class="stat-title">Total Returns</div>
                    <div class="stat-value"><?php echo $total_returns; ?></div>
                    <i class="fas fa-undo stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card stat-card bg-warning text-white">
                <div class="card-body">
                    <div class="stat-title">Total Fines Collected</div>
                    <div class="stat-value">$<?php echo number_format($total_fines, 2); ?></div>
                    <i class="fas fa-dollar-sign stat-icon"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="card mb-4">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0">Filter Returns</h5>
        </div>
        <div class="card-body">
            <form method="GET" class="row">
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
                <div class="col-md-3 mb-3">
                    <label class="form-label">From Date</label>
                    <input type="date" name="date_from" class="form-control" value="<?php echo $date_from; ?>">
                </div>
                <div class="col-md-3 mb-3">
                    <label class="form-label">To Date</label>
                    <input type="date" name="date_to" class="form-control" value="<?php echo $date_to; ?>">
                </div>
                <div class="col-md-3 mb-3">
                    <label class="form-label">&nbsp;</label>
                    <div>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-search me-2"></i>Apply Filters
                        </button>
                        <a href="returns.php" class="btn btn-secondary">Clear</a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Returns Table -->
    <div class="card">
        <div class="card-header bg-success text-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Return Records</h5>
            <span class="badge bg-light text-dark"><?php echo count($returns); ?> records</span>
        </div>
        <div class="card-body">
            <?php if (count($returns) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Book</th>
                                <th>Student</th>
                                <th>Borrow Date</th>
                                <th>Return Date</th>
                                <th>Days Kept</th>
                                <th>Fine</th>
                                <th>Returned To</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($returns as $return): 
                                $borrow = strtotime($return['borrow_date']);
                                $return_date = strtotime($return['return_date']);
                                $days_kept = floor(($return_date - $borrow) / (60 * 60 * 24));
                            ?>
                            <tr>
                                <td>
                                    <strong><?php echo $return['title']; ?></strong>
                                    <br><small><?php echo $return['book_id']; ?></small>
                                </td>
                                <td>
                                    <?php echo $return['student_name']; ?>
                                    <br><small><?php echo $return['student_id']; ?></small>
                                </td>
                                <td><?php echo date('M d, Y', $borrow); ?></td>
                                <td><?php echo date('M d, Y', $return_date); ?></td>
                                <td><?php echo $days_kept; ?> days</td>
                                <td>
                                    <?php if ($return['fine_amount'] > 0): ?>
                                        <span class="text-danger">$<?php echo number_format($return['fine_amount'], 2); ?></span>
                                    <?php else: ?>
                                        $0.00
                                    <?php endif; ?>
                                </td>
                                <td><?php echo $return['returned_to_name'] ?? 'System'; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-muted text-center py-4">No return records found.</p>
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
</style>

<?php require_once '../includes/footer.php'; ?>