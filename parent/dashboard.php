<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once '../config/database.php';
require_once '../includes/header.php';
require_once '../includes/functions.php';

checkRole(['parent']);

$database = new Database();
$db = $database->getConnection();

// Get parent information
$user_id = $_SESSION['user_id'];
$query = "SELECT p.*, u.full_name, u.email 
          FROM parents p 
          JOIN users u ON p.user_id = u.id 
          WHERE p.user_id = :user_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$parent = $stmt->fetch(PDO::FETCH_ASSOC);

// If parent not found, try to get from session
if (!$parent && isset($_SESSION['parent_db_id'])) {
    $query = "SELECT p.*, u.full_name, u.email 
              FROM parents p 
              JOIN users u ON p.user_id = u.id 
              WHERE p.id = :parent_id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':parent_id', $_SESSION['parent_db_id']);
    $stmt->execute();
    $parent = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Initialize arrays
$children = [];
$child_stats = [];

if ($parent) {
    // Try to find children by parent_id in students table
    $query = "SELECT s.*, u.full_name, u.email,
              c.class_name
              FROM students s
              JOIN users u ON s.user_id = u.id
              LEFT JOIN classes c ON s.class_id = c.id
              WHERE s.parent_id = :parent_id
              ORDER BY u.full_name";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':parent_id', $parent['id']);
    $stmt->execute();
    $children = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // If no children found by parent_id, try by child_id in parents table
    if (empty($children) && !empty($parent['child_id'])) {
        $query = "SELECT s.*, u.full_name, u.email,
                  c.class_name
                  FROM students s
                  JOIN users u ON s.user_id = u.id
                  LEFT JOIN classes c ON s.class_id = c.id
                  WHERE s.id = :child_id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':child_id', $parent['child_id']);
        $stmt->execute();
        $children = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Get statistics for each child
    foreach ($children as $child) {
        $stats = [];
        
        // Attendance stats
        $query = "SELECT 
                    COUNT(*) as total_days,
                    SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) as present,
                    SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) as absent,
                    SUM(CASE WHEN status = 'Late' THEN 1 ELSE 0 END) as late
                  FROM attendance 
                  WHERE student_id = :student_id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':student_id', $child['id']);
        $stmt->execute();
        $attendance = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $stats['attendance_rate'] = ($attendance && $attendance['total_days'] > 0) 
            ? round(($attendance['present'] / $attendance['total_days']) * 100, 1) 
            : 0;
        $stats['total_attendance'] = $attendance['total_days'] ?? 0;
        $stats['present_days'] = $attendance['present'] ?? 0;
        $stats['absent_days'] = $attendance['absent'] ?? 0;
        $stats['late_days'] = $attendance['late'] ?? 0;
        
        // Results stats
        $query = "SELECT 
                    COUNT(*) as total_exams,
                    AVG(er.marks_obtained / e.total_marks * 100) as avg_percentage,
                    SUM(CASE WHEN er.marks_obtained >= e.passing_marks THEN 1 ELSE 0 END) as passed
                  FROM exam_results er
                  JOIN exams e ON er.exam_id = e.id
                  WHERE er.student_id = :student_id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':student_id', $child['id']);
        $stmt->execute();
        $results = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $stats['total_exams'] = $results['total_exams'] ?? 0;
        $stats['avg_percentage'] = $results['avg_percentage'] ? round($results['avg_percentage'], 1) : 0;
        $stats['exams_passed'] = $results['passed'] ?? 0;
        
        // Fee stats
        $query = "SELECT 
                    COUNT(*) as total_fees,
                    SUM(CASE WHEN status = 'Paid' THEN 1 ELSE 0 END) as paid,
                    SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) as pending,
                    SUM(CASE WHEN status = 'Overdue' THEN 1 ELSE 0 END) as overdue
                  FROM payments
                  WHERE student_id = :student_id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':student_id', $child['id']);
        $stmt->execute();
        $fees = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $stats['total_fees'] = $fees['total_fees'] ?? 0;
        $stats['paid_fees'] = $fees['paid'] ?? 0;
        $stats['pending_fees'] = $fees['pending'] ?? 0;
        $stats['overdue_fees'] = $fees['overdue'] ?? 0;
        
        $child_stats[$child['id']] = $stats;
    }
}

// Get unread messages count
$unread_messages = 0;
if ($parent) {
    try {
        $query = "SELECT COUNT(*) as count FROM parent_messages 
                  WHERE parent_id = :parent_id AND is_read = 0";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':parent_id', $parent['id']);
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $unread_messages = $result['count'] ?? 0;
    } catch (Exception $e) {
        $unread_messages = 0;
    }
}

$page_title = "Parent Dashboard";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-users me-2"></i>Parent Dashboard
        </h2>
        <div class="user-info">
            <?php if ($unread_messages > 0): ?>
                <div class="notifications-badge me-3">
                    <i class="fas fa-envelope"></i>
                    <span class="badge bg-danger"><?php echo $unread_messages; ?></span>
                </div>
            <?php endif; ?>
            <span>Welcome, <?php echo isset($_SESSION['full_name']) ? $_SESSION['full_name'] : 'Parent'; ?></span>
            <div class="avatar">
                <?php echo isset($_SESSION['full_name']) ? strtoupper(substr($_SESSION['full_name'], 0, 1)) : 'P'; ?>
            </div>
        </div>
    </div>

    <?php if (!$parent): ?>
        <div class="alert alert-warning">
            <i class="fas fa-exclamation-triangle me-2"></i>
            Parent profile not found. Please contact administrator.
        </div>
    <?php elseif (empty($children)): ?>
        <div class="alert alert-info">
            <i class="fas fa-info-circle me-2"></i>
            No children are linked to your account. Please contact the school administration.
        </div>
    <?php else: ?>

    <!-- Parent Profile Card -->
    <div class="card mb-4">
        <div class="card-body">
            <div class="row">
                <div class="col-md-2 text-center">
                    <div class="parent-avatar-large">
                        <?php echo isset($parent['full_name']) ? strtoupper(substr($parent['full_name'], 0, 2)) : 'PA'; ?>
                    </div>
                </div>
                <div class="col-md-10">
                    <h4><?php echo isset($parent['full_name']) ? $parent['full_name'] : 'Parent'; ?></h4>
                    <div class="row mt-3">
                        <div class="col-md-3">
                            <strong>Parent ID:</strong><br>
                            <span class="text-muted"><?php echo $parent['parent_id'] ?? 'Not assigned'; ?></span>
                        </div>
                        <div class="col-md-3">
                            <strong>Occupation:</strong><br>
                            <span class="text-muted"><?php echo $parent['occupation'] ?? 'Not specified'; ?></span>
                        </div>
                        <div class="col-md-3">
                            <strong>Phone:</strong><br>
                            <span class="text-muted"><?php echo $parent['phone'] ?? 'Not provided'; ?></span>
                        </div>
                        <div class="col-md-3">
                            <strong>Children:</strong><br>
                            <span class="text-muted"><?php echo count($children); ?> registered</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Children Overview -->
    <?php foreach ($children as $index => $child): ?>
        <div class="child-section mb-4">
            <div class="child-header">
                <h4>
                    <i class="fas fa-child me-2"></i>
                    <?php echo isset($child['full_name']) ? $child['full_name'] : 'Child'; ?>
                    <small class="text-muted">(<?php echo $child['student_id'] ?? 'No ID'; ?>)</small>
                    <?php if (!empty($child['class_name'])): ?>
                        <span class="badge bg-info ms-2"><?php echo $child['class_name']; ?></span>
                    <?php endif; ?>
                </h4>
                <div class="child-actions">
                    <a href="performance.php?student_id=<?php echo $child['id']; ?>" class="btn btn-sm btn-primary">
                        <i class="fas fa-chart-line me-1"></i>Performance
                    </a>
                </div>
            </div>

            <!-- Child Statistics Cards -->
            <div class="row">
                <div class="col-md-3">
                    <div class="card stat-card bg-primary text-white">
                        <div class="card-body">
                            <div class="stat-title">Attendance</div>
                            <div class="stat-value"><?php echo isset($child_stats[$child['id']]['attendance_rate']) ? $child_stats[$child['id']]['attendance_rate'] : 0; ?>%</div>
                            <small><?php echo $child_stats[$child['id']]['present_days'] ?? 0; ?>/<?php echo $child_stats[$child['id']]['total_attendance'] ?? 0; ?> days</small>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card stat-card bg-success text-white">
                        <div class="card-body">
                            <div class="stat-title">Average Score</div>
                            <div class="stat-value"><?php echo isset($child_stats[$child['id']]['avg_percentage']) ? $child_stats[$child['id']]['avg_percentage'] : 0; ?>%</div>
                            <small><?php echo $child_stats[$child['id']]['exams_passed'] ?? 0; ?>/<?php echo $child_stats[$child['id']]['total_exams'] ?? 0; ?> exams passed</small>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card stat-card bg-warning text-white">
                        <div class="card-body">
                            <div class="stat-title">Fees Status</div>
                            <div class="stat-value"><?php echo $child_stats[$child['id']]['paid_fees'] ?? 0; ?>/<?php echo $child_stats[$child['id']]['total_fees'] ?? 0; ?></div>
                            <small><?php echo $child_stats[$child['id']]['pending_fees'] ?? 0; ?> pending</small>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card stat-card bg-info text-white">
                        <div class="card-body">
                            <div class="stat-title">Quick Actions</div>
                            <div class="btn-group mt-2">
                                <a href="attendance.php?student_id=<?php echo $child['id']; ?>" class="btn btn-sm btn-light" title="View Attendance">
                                    <i class="fas fa-calendar-alt"></i>
                                </a>
                                <a href="results.php?student_id=<?php echo $child['id']; ?>" class="btn btn-sm btn-light" title="View Results">
                                    <i class="fas fa-file-alt"></i>
                                </a>
                                <a href="fees.php?student_id=<?php echo $child['id']; ?>" class="btn btn-sm btn-light" title="View Fees">
                                    <i class="fas fa-money-bill"></i>
                                </a>
                                <a href="timetable.php?student_id=<?php echo $child['id']; ?>" class="btn btn-sm btn-light" title="View Timetable">
                                    <i class="fas fa-clock"></i>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Recent Activity for this Child -->
            <div class="row mt-3">
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header bg-info text-white">
                            <h6 class="mb-0"><i class="fas fa-file-alt me-2"></i>Recent Results</h6>
                        </div>
                        <div class="card-body">
                            <?php
                            $query = "SELECT er.*, e.exam_name, e.exam_date, e.total_marks, s.subject_name
                                      FROM exam_results er
                                      JOIN exams e ON er.exam_id = e.id
                                      JOIN subjects s ON e.subject_id = s.id
                                      WHERE er.student_id = :student_id
                                      ORDER BY e.exam_date DESC
                                      LIMIT 3";
                            $stmt = $db->prepare($query);
                            $stmt->bindParam(':student_id', $child['id']);
                            $stmt->execute();
                            $recent_results = $stmt->fetchAll(PDO::FETCH_ASSOC);
                            ?>
                            <?php if (count($recent_results) > 0): ?>
                                <div class="table-responsive">
                                    <table class="table table-sm">
                                        <thead>
                                            <tr>
                                                <th>Exam</th>
                                                <th>Subject</th>
                                                <th>Marks</th>
                                                <th>Grade</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($recent_results as $result): ?>
                                            <tr>
                                                <td><?php echo isset($result['exam_name']) ? $result['exam_name'] : 'N/A'; ?></td>
                                                <td><?php echo isset($result['subject_name']) ? $result['subject_name'] : 'N/A'; ?></td>
                                                <td><?php echo isset($result['marks_obtained']) ? $result['marks_obtained'] : 0; ?>/<?php echo isset($result['total_marks']) ? $result['total_marks'] : 0; ?></td>
                                                <td><span class="badge bg-info"><?php echo isset($result['grade']) ? $result['grade'] : 'N/A'; ?></span></td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <p class="text-muted mb-0">No results found.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header bg-success text-white">
                            <h6 class="mb-0"><i class="fas fa-calendar-check me-2"></i>Recent Attendance</h6>
                        </div>
                        <div class="card-body">
                            <?php
                            $query = "SELECT a.*, s.subject_name
                                      FROM attendance a
                                      JOIN subjects s ON a.subject_id = s.id
                                      WHERE a.student_id = :student_id
                                      ORDER BY a.date DESC
                                      LIMIT 5";
                            $stmt = $db->prepare($query);
                            $stmt->bindParam(':student_id', $child['id']);
                            $stmt->execute();
                            $recent_attendance = $stmt->fetchAll(PDO::FETCH_ASSOC);
                            ?>
                            <?php if (count($recent_attendance) > 0): ?>
                                <div class="table-responsive">
                                    <table class="table table-sm">
                                        <thead>
                                            <tr>
                                                <th>Date</th>
                                                <th>Subject</th>
                                                <th>Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($recent_attendance as $att): ?>
                                            <tr>
                                                <td><?php echo isset($att['date']) ? date('M d, Y', strtotime($att['date'])) : 'N/A'; ?></td>
                                                <td><?php echo isset($att['subject_name']) ? $att['subject_name'] : 'N/A'; ?></td>
                                                <td>
                                                    <span class="badge bg-<?php 
                                                        echo isset($att['status']) ? 
                                                            ($att['status'] == 'Present' ? 'success' : 
                                                            ($att['status'] == 'Late' ? 'warning' : 'danger')) : 'secondary'; 
                                                    ?>">
                                                        <?php echo isset($att['status']) ? $att['status'] : 'Unknown'; ?>
                                                    </span>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <p class="text-muted mb-0">No attendance records found.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php if ($index < count($children) - 1): ?>
            <hr class="my-4">
        <?php endif; ?>
    <?php endforeach; ?>

    <!-- Quick Links -->
    <div class="row mt-4">
        <div class="col-md-12">
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0">Quick Links</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-3 mb-2">
                            <a href="performance.php" class="btn btn-outline-info w-100 p-3">
                                <i class="fas fa-chart-line fa-2x mb-2"></i><br>
                                Performance
                            </a>
                        </div>
                        <div class="col-md-3 mb-2">
                            <a href="attendance.php" class="btn btn-outline-success w-100 p-3">
                                <i class="fas fa-calendar-check fa-2x mb-2"></i><br>
                                Attendance
                            </a>
                        </div>
                        <div class="col-md-3 mb-2">
                            <a href="fees.php" class="btn btn-outline-warning w-100 p-3">
                                <i class="fas fa-money-bill fa-2x mb-2"></i><br>
                                Fees
                            </a>
                        </div>
                        <div class="col-md-3 mb-2">
                            <a href="results.php" class="btn btn-outline-primary w-100 p-3">
                                <i class="fas fa-file-alt fa-2x mb-2"></i><br>
                                Results
                            </a>
                        </div>
                    </div>
                    <div class="row mt-2">
                        <div class="col-md-3 mb-2">
                            <a href="timetable.php" class="btn btn-outline-secondary w-100 p-3">
                                <i class="fas fa-clock fa-2x mb-2"></i><br>
                                Timetable
                            </a>
                        </div>
                        <div class="col-md-3 mb-2">
                            <a href="dashboard.php" class="btn btn-outline-primary w-100 p-3">
                                <i class="fas fa-home fa-2x mb-2"></i><br>
                                Dashboard
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php endif; ?>
</div>

<style>
.parent-avatar-large {
    width: 80px;
    height: 80px;
    border-radius: 50%;
    background: linear-gradient(135deg, #f6c23e 0%, #daa20a 100%);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 32px;
    font-weight: bold;
    margin: 0 auto;
}

.child-section {
    background: #f8f9fc;
    border-radius: 15px;
    padding: 20px;
    margin-bottom: 20px;
    border-left: 4px solid var(--primary-color);
    transition: all 0.3s;
}

.child-section:hover {
    transform: translateX(5px);
    box-shadow: 0 10px 30px rgba(0,0,0,0.1);
}

.child-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
    flex-wrap: wrap;
}

.child-header h4 {
    margin: 0;
    color: #333;
}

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
    font-size: 24px;
    font-weight: bold;
}

.stat-card .btn-group .btn-light {
    background: white;
    border: 1px solid #e0e0e0;
    padding: 5px 10px;
    transition: all 0.3s;
}

.stat-card .btn-group .btn-light:hover {
    background: var(--primary-color);
    color: white;
    border-color: var(--primary-color);
    transform: translateY(-2px);
}

.notifications-badge {
    position: relative;
    display: inline-block;
    margin-right: 15px;
}

.notifications-badge .badge {
    position: absolute;
    top: -8px;
    right: -8px;
    font-size: 10px;
    padding: 3px 6px;
}

.btn-outline-primary, .btn-outline-success, .btn-outline-info, .btn-outline-warning, .btn-outline-secondary {
    transition: all 0.3s;
}

.btn-outline-primary:hover, .btn-outline-success:hover, .btn-outline-info:hover, .btn-outline-warning:hover, .btn-outline-secondary:hover {
    transform: translateY(-3px);
    box-shadow: 0 5px 15px rgba(0,0,0,0.2);
}

.table-sm td, .table-sm th {
    padding: 0.5rem;
    font-size: 0.9rem;
}

.card {
    border-radius: 15px;
    border: none;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
}

.card-header {
    border-radius: 15px 15px 0 0 !important;
    font-weight: 600;
}

.badge {
    padding: 5px 10px;
    font-size: 11px;
}

.table-responsive {
    border-radius: 10px;
}
</style>

<?php require_once '../includes/footer.php'; ?>