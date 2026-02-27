<?php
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
$children_data = [];

if ($parent) {
    // Try to get children by parent_id in students table first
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

    // Get detailed data for each child
    foreach ($children as $child) {
        $child_info = [
            'details' => $child,
            'subjects' => [],
            'attendance' => [],
            'attendance_stats' => [],
            'results' => [],
            'results_stats' => [],
            'payments' => [],
            'fee_stats' => [],
            'teachers' => []
        ];
        
        // Get subjects
        $query = "SELECT sub.id, sub.subject_name, sub.subject_code, sub.credits,
                  ss.academic_year, ss.semester
                  FROM student_subjects ss
                  JOIN subjects sub ON ss.subject_id = sub.id
                  WHERE ss.student_id = :student_id
                  ORDER BY sub.subject_name";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':student_id', $child['id']);
        $stmt->execute();
        $child_info['subjects'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get attendance stats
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
        
        $child_info['attendance_stats'] = [
            'total' => $attendance['total_days'] ?? 0,
            'present' => $attendance['present'] ?? 0,
            'absent' => $attendance['absent'] ?? 0,
            'late' => $attendance['late'] ?? 0,
            'rate' => ($attendance['total_days'] ?? 0) > 0 
                ? round(($attendance['present'] / $attendance['total_days']) * 100, 1) 
                : 0
        ];
        
        // Get recent attendance
        $query = "SELECT a.*, sub.subject_name
                  FROM attendance a
                  JOIN subjects sub ON a.subject_id = sub.id
                  WHERE a.student_id = :student_id
                  ORDER BY a.date DESC
                  LIMIT 5";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':student_id', $child['id']);
        $stmt->execute();
        $child_info['attendance'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get results stats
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
        $results_stats = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $child_info['results_stats'] = [
            'total' => $results_stats['total_exams'] ?? 0,
            'avg' => $results_stats['avg_percentage'] ? round($results_stats['avg_percentage'], 1) : 0,
            'passed' => $results_stats['passed'] ?? 0
        ];
        
        // Get recent results
        $query = "SELECT er.*, e.exam_name, e.exam_date, e.total_marks, sub.subject_name
                  FROM exam_results er
                  JOIN exams e ON er.exam_id = e.id
                  JOIN subjects sub ON e.subject_id = sub.id
                  WHERE er.student_id = :student_id
                  ORDER BY e.exam_date DESC
                  LIMIT 3";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':student_id', $child['id']);
        $stmt->execute();
        $child_info['results'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get fee stats
        $query = "SELECT 
                    COUNT(*) as total_fees,
                    SUM(CASE WHEN status = 'Paid' THEN amount_paid ELSE 0 END) as total_paid,
                    SUM(CASE WHEN status != 'Paid' THEN amount_paid ELSE 0 END) as total_pending
                  FROM payments
                  WHERE student_id = :student_id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':student_id', $child['id']);
        $stmt->execute();
        $fee_stats = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $child_info['fee_stats'] = [
            'total' => $fee_stats['total_fees'] ?? 0,
            'paid' => $fee_stats['total_paid'] ?? 0,
            'pending' => $fee_stats['total_pending'] ?? 0
        ];
        
        // Get recent payments
        $query = "SELECT p.*, f.fee_type
                  FROM payments p
                  JOIN fees f ON p.fee_id = f.id
                  WHERE p.student_id = :student_id
                  ORDER BY p.payment_date DESC
                  LIMIT 3";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':student_id', $child['id']);
        $stmt->execute();
        $child_info['payments'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get teachers
        $query = "SELECT DISTINCT t.id, u2.full_name as teacher_name,
                  sub.subject_name
                  FROM teachers t
                  JOIN users u2 ON t.user_id = u2.id
                  JOIN subjects sub ON sub.teacher_id = t.id
                  JOIN student_subjects ss ON sub.id = ss.subject_id
                  WHERE ss.student_id = :student_id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':student_id', $child['id']);
        $stmt->execute();
        $child_info['teachers'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $children_data[$child['id']] = $child_info;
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

$page_title = "My Children";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-users me-2"></i>My Children
        </h2>
        <div class="user-info">
            <?php if ($unread_messages > 0): ?>
                <div class="notifications-badge me-3">
                    <i class="fas fa-envelope"></i>
                    <span class="badge bg-danger"><?php echo $unread_messages; ?></span>
                </div>
            <?php endif; ?>
            <span>Welcome, <?php echo $_SESSION['full_name']; ?></span>
            <div class="avatar">
                <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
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
            No children are linked to your account. 
            <a href="link_child.php" class="alert-link">Click here to link a child</a>
        </div>
    <?php else: ?>

    <!-- Parent Profile Card -->
    <div class="card mb-4">
        <div class="card-body">
            <div class="row">
                <div class="col-md-2 text-center">
                    <div class="parent-avatar-large">
                        <?php echo strtoupper(substr($parent['full_name'], 0, 2)); ?>
                    </div>
                </div>
                <div class="col-md-10">
                    <h4><?php echo $parent['full_name']; ?></h4>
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
    <?php foreach ($children as $index => $child): 
        $data = $children_data[$child['id']];
    ?>
    <div class="child-card-container mb-4">
        <!-- Child Header -->
        <div class="child-header-card">
            <div class="row align-items-center">
                <div class="col-md-1 text-center">
                    <div class="child-avatar">
                        <?php echo strtoupper(substr($child['full_name'], 0, 1)); ?>
                    </div>
                </div>
                <div class="col-md-7">
                    <h4 class="mb-1"><?php echo $child['full_name']; ?></h4>
                    <div class="d-flex flex-wrap gap-3">
                        <span class="badge bg-primary">ID: <?php echo $child['student_id']; ?></span>
                        <span class="badge bg-info"><?php echo $child['class_name'] ?? $child['course_name'] ?? 'No Class'; ?></span>
                        <span class="badge bg-secondary"><?php echo $child['year_level'] ?? 'N/A'; ?></span>
                    </div>
                </div>
                <div class="col-md-4 text-end">
                    <a href="child_dashboard.php?student_id=<?php echo $child['id']; ?>" class="btn btn-primary">
                        <i class="fas fa-chart-line me-2"></i>Full Dashboard
                    </a>
                </div>
            </div>
        </div>

        <!-- Quick Stats -->
        <div class="row mt-3">
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon bg-primary-light">
                        <i class="fas fa-calendar-check text-primary"></i>
                    </div>
                    <div class="stat-content">
                        <div class="stat-label">Attendance</div>
                        <div class="stat-number"><?php echo $data['attendance_stats']['rate']; ?>%</div>
                        <small class="text-muted"><?php echo $data['attendance_stats']['present']; ?>/<?php echo $data['attendance_stats']['total']; ?> days</small>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon bg-success-light">
                        <i class="fas fa-chart-line text-success"></i>
                    </div>
                    <div class="stat-content">
                        <div class="stat-label">Average Score</div>
                        <div class="stat-number"><?php echo $data['results_stats']['avg']; ?>%</div>
                        <small class="text-muted"><?php echo $data['results_stats']['passed']; ?>/<?php echo $data['results_stats']['total']; ?> passed</small>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon bg-warning-light">
                        <i class="fas fa-money-bill text-warning"></i>
                    </div>
                    <div class="stat-content">
                        <div class="stat-label">Fees Paid</div>
                        <div class="stat-number">$<?php echo number_format($data['fee_stats']['paid'], 2); ?></div>
                        <small class="text-muted">Pending: $<?php echo number_format($data['fee_stats']['pending'], 2); ?></small>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon bg-info-light">
                        <i class="fas fa-book text-info"></i>
                    </div>
                    <div class="stat-content">
                        <div class="stat-label">Subjects</div>
                        <div class="stat-number"><?php echo count($data['subjects']); ?></div>
                        <small class="text-muted"><?php echo count($data['teachers']); ?> teachers</small>
                    </div>
                </div>
            </div>
        </div>

        <!-- Quick Info Tabs -->
        <div class="mt-3">
            <ul class="nav nav-pills mb-3" id="child-<?php echo $child['id']; ?>-tab" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" data-bs-toggle="pill" 
                            data-bs-target="#attendance-<?php echo $child['id']; ?>" 
                            type="button" role="tab">
                        <i class="fas fa-calendar-check me-2"></i>Attendance
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" data-bs-toggle="pill" 
                            data-bs-target="#results-<?php echo $child['id']; ?>" 
                            type="button" role="tab">
                        <i class="fas fa-file-alt me-2"></i>Results
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" data-bs-toggle="pill" 
                            data-bs-target="#fees-<?php echo $child['id']; ?>" 
                            type="button" role="tab">
                        <i class="fas fa-money-bill me-2"></i>Fees
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" data-bs-toggle="pill" 
                            data-bs-target="#teachers-<?php echo $child['id']; ?>" 
                            type="button" role="tab">
                        <i class="fas fa-chalkboard-teacher me-2"></i>Teachers
                    </button>
                </li>
            </ul>

            <div class="tab-content p-3 bg-light rounded" id="child-<?php echo $child['id']; ?>-content">
                <!-- Attendance Tab -->
                <div class="tab-pane fade show active" id="attendance-<?php echo $child['id']; ?>" role="tabpanel">
                    <div class="row">
                        <div class="col-md-4">
                            <div class="attendance-summary">
                                <h6>Summary</h6>
                                <table class="table table-sm">
                                    <tr>
                                        <th>Present:</th>
                                        <td class="text-success"><?php echo $data['attendance_stats']['present']; ?></td>
                                    </tr>
                                    <tr>
                                        <th>Late:</th>
                                        <td class="text-warning"><?php echo $data['attendance_stats']['late']; ?></td>
                                    </tr>
                                    <tr>
                                        <th>Absent:</th>
                                        <td class="text-danger"><?php echo $data['attendance_stats']['absent']; ?></td>
                                    </tr>
                                    <tr>
                                        <th>Total Days:</th>
                                        <td><?php echo $data['attendance_stats']['total']; ?></td>
                                    </tr>
                                </table>
                            </div>
                        </div>
                        <div class="col-md-8">
                            <h6>Recent Attendance</h6>
                            <?php if (count($data['attendance']) > 0): ?>
                                <table class="table table-sm">
                                    <thead>
                                        <tr>
                                            <th>Date</th>
                                            <th>Subject</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($data['attendance'] as $a): ?>
                                        <tr>
                                            <td><?php echo date('M d', strtotime($a['date'])); ?></td>
                                            <td><?php echo $a['subject_name']; ?></td>
                                            <td>
                                                <span class="badge bg-<?php echo getStatusBadge($a['status']); ?>">
                                                    <?php echo $a['status']; ?>
                                                </span>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php else: ?>
                                <p class="text-muted">No recent attendance</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Results Tab -->
                <div class="tab-pane fade" id="results-<?php echo $child['id']; ?>" role="tabpanel">
                    <div class="row">
                        <div class="col-md-4">
                            <div class="results-summary">
                                <h6>Summary</h6>
                                <table class="table table-sm">
                                    <tr>
                                        <th>Total Exams:</th>
                                        <td><?php echo $data['results_stats']['total']; ?></td>
                                    </tr>
                                    <tr>
                                        <th>Passed:</th>
                                        <td class="text-success"><?php echo $data['results_stats']['passed']; ?></td>
                                    </tr>
                                    <tr>
                                        <th>Average:</th>
                                        <td><?php echo $data['results_stats']['avg']; ?>%</td>
                                    </tr>
                                </table>
                            </div>
                        </div>
                        <div class="col-md-8">
                            <h6>Recent Results</h6>
                            <?php if (count($data['results']) > 0): ?>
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
                                        <?php foreach ($data['results'] as $r): ?>
                                        <tr>
                                            <td><?php echo $r['exam_name']; ?></td>
                                            <td><?php echo $r['subject_name']; ?></td>
                                            <td><?php echo $r['marks_obtained']; ?>/<?php echo $r['total_marks']; ?></td>
                                            <td><span class="badge bg-info"><?php echo $r['grade']; ?></span></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php else: ?>
                                <p class="text-muted">No recent results</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Fees Tab -->
                <div class="tab-pane fade" id="fees-<?php echo $child['id']; ?>" role="tabpanel">
                    <div class="row">
                        <div class="col-md-4">
                            <div class="fees-summary">
                                <h6>Summary</h6>
                                <table class="table table-sm">
                                    <tr>
                                        <th>Total Paid:</th>
                                        <td class="text-success">$<?php echo number_format($data['fee_stats']['paid'], 2); ?></td>
                                    </tr>
                                    <tr>
                                        <th>Pending:</th>
                                        <td class="text-warning">$<?php echo number_format($data['fee_stats']['pending'], 2); ?></td>
                                    </tr>
                                    <tr>
                                        <th>Transactions:</th>
                                        <td><?php echo $data['fee_stats']['total']; ?></td>
                                    </tr>
                                </table>
                            </div>
                        </div>
                        <div class="col-md-8">
                            <h6>Recent Payments</h6>
                            <?php if (count($data['payments']) > 0): ?>
                                <table class="table table-sm">
                                    <thead>
                                        <tr>
                                            <th>Date</th>
                                            <th>Fee Type</th>
                                            <th>Amount</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($data['payments'] as $p): ?>
                                        <tr>
                                            <td><?php echo date('M d', strtotime($p['payment_date'])); ?></td>
                                            <td><?php echo $p['fee_type']; ?></td>
                                            <td>$<?php echo number_format($p['amount_paid'], 2); ?></td>
                                            <td>
                                                <span class="badge bg-<?php echo getStatusBadge($p['status']); ?>">
                                                    <?php echo $p['status']; ?>
                                                </span>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php else: ?>
                                <p class="text-muted">No recent payments</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Teachers Tab -->
                <div class="tab-pane fade" id="teachers-<?php echo $child['id']; ?>" role="tabpanel">
                    <?php if (count($data['teachers']) > 0): ?>
                        <div class="row">
                            <?php foreach ($data['teachers'] as $teacher): ?>
                            <div class="col-md-6 mb-2">
                                <div class="teacher-card">
                                    <i class="fas fa-user-circle teacher-icon"></i>
                                    <div class="teacher-info">
                                        <strong><?php echo $teacher['teacher_name']; ?></strong>
                                        <br>
                                        <small class="text-muted"><?php echo $teacher['subject_name']; ?></small>
                                    </div>
                                    <button class="btn btn-sm btn-primary ms-auto" 
                                            onclick="contactTeacher(<?php echo $teacher['id']; ?>, <?php echo $child['id']; ?>)">
                                        <i class="fas fa-envelope"></i>
                                    </button>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-muted">No teachers assigned</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Quick Action Buttons -->
        <div class="row mt-3">
            <div class="col-md-12">
                <div class="btn-group w-100" role="group">
                    <a href="child_attendance.php?student_id=<?php echo $child['id']; ?>" class="btn btn-outline-primary">
                        <i class="fas fa-calendar-check me-2"></i>Full Attendance
                    </a>
                    <a href="child_results.php?student_id=<?php echo $child['id']; ?>" class="btn btn-outline-success">
                        <i class="fas fa-file-alt me-2"></i>All Results
                    </a>
                    <a href="child_fees.php?student_id=<?php echo $child['id']; ?>" class="btn btn-outline-warning">
                        <i class="fas fa-money-bill me-2"></i>Fee Details
                    </a>
                    <a href="contact_teacher.php?student_id=<?php echo $child['id']; ?>" class="btn btn-outline-info">
                        <i class="fas fa-envelope me-2"></i>Contact Teachers
                    </a>
                </div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>

    <!-- Quick Links -->
    <div class="row mt-4">
        <div class="col-md-12">
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0">Quick Actions</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-3 mb-2">
                            <a href="all_attendance.php" class="btn btn-outline-info w-100 p-3">
                                <i class="fas fa-calendar-check fa-2x mb-2"></i><br>
                                All Attendance
                            </a>
                        </div>
                        <div class="col-md-3 mb-2">
                            <a href="all_results.php" class="btn btn-outline-success w-100 p-3">
                                <i class="fas fa-file-alt fa-2x mb-2"></i><br>
                                All Results
                            </a>
                        </div>
                        <div class="col-md-3 mb-2">
                            <a href="all_fees.php" class="btn btn-outline-warning w-100 p-3">
                                <i class="fas fa-money-bill fa-2x mb-2"></i><br>
                                All Fees
                            </a>
                        </div>
                        <div class="col-md-3 mb-2">
                            <a href="link_child.php" class="btn btn-outline-primary w-100 p-3">
                                <i class="fas fa-link fa-2x mb-2"></i><br>
                                Link Another Child
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php endif; ?>
</div>

<!-- Contact Teacher Modal -->
<div class="modal fade" id="contactTeacherModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Contact Teacher</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form action="send_message.php" method="POST">
                <div class="modal-body">
                    <input type="hidden" name="teacher_id" id="modalTeacherId">
                    <input type="hidden" name="student_id" id="modalStudentId">
                    <div class="mb-3">
                        <label class="form-label">Subject</label>
                        <input type="text" class="form-control" name="subject" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Message</label>
                        <textarea class="form-control" name="message" rows="4" required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Send Message</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function contactTeacher(teacherId, studentId) {
    document.getElementById('modalTeacherId').value = teacherId;
    document.getElementById('modalStudentId').value = studentId;
    new bootstrap.Modal(document.getElementById('contactTeacherModal')).show();
}
</script>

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

.child-card-container {
    background: white;
    border-radius: 15px;
    padding: 20px;
    box-shadow: 0 5px 20px rgba(0,0,0,0.05);
    border-left: 4px solid var(--primary-color);
    transition: all 0.3s;
}

.child-card-container:hover {
    transform: translateX(5px);
    box-shadow: 0 10px 30px rgba(0,0,0,0.1);
}

.child-header-card {
    border-bottom: 2px solid #e0e0e0;
    padding-bottom: 15px;
    margin-bottom: 15px;
}

.child-avatar {
    width: 50px;
    height: 50px;
    border-radius: 50%;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
    font-weight: bold;
    margin: 0 auto;
}

.stat-card {
    background: #f8f9fc;
    border-radius: 10px;
    padding: 15px;
    display: flex;
    align-items: center;
    gap: 15px;
    transition: all 0.3s;
    height: 100%;
}

.stat-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 8px 20px rgba(0,0,0,0.1);
}

.stat-icon {
    width: 50px;
    height: 50px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 24px;
}

.stat-icon.bg-primary-light {
    background: rgba(78, 115, 223, 0.1);
}
.stat-icon.bg-success-light {
    background: rgba(40, 167, 69, 0.1);
}
.stat-icon.bg-warning-light {
    background: rgba(255, 193, 7, 0.1);
}
.stat-icon.bg-info-light {
    background: rgba(23, 162, 184, 0.1);
}

.stat-content {
    flex: 1;
}

.stat-label {
    font-size: 12px;
    color: #666;
    margin-bottom: 3px;
}

.stat-number {
    font-size: 20px;
    font-weight: bold;
    color: #333;
    line-height: 1.2;
}

.teacher-card {
    background: white;
    border: 1px solid #e0e0e0;
    border-radius: 8px;
    padding: 10px;
    display: flex;
    align-items: center;
    gap: 10px;
    transition: all 0.3s;
}

.teacher-card:hover {
    background: #f8f9fc;
    border-color: var(--primary-color);
}

.teacher-icon {
    font-size: 32px;
    color: var(--primary-color);
}

.teacher-info {
    flex: 1;
}

.nav-pills .nav-link {
    color: #555;
    background: white;
    margin-right: 5px;
    border: 1px solid #e0e0e0;
}

.nav-pills .nav-link.active {
    background: var(--primary-color);
    color: white;
    border-color: var(--primary-color);
}

.tab-content {
    background: white;
    border: 1px solid #e0e0e0;
    border-radius: 8px;
}

.btn-group .btn {
    transition: all 0.3s;
}

.btn-group .btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(0,0,0,0.1);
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

.table-sm td, .table-sm th {
    padding: 0.5rem;
    font-size: 0.9rem;
}

.badge {
    padding: 5px 10px;
    font-size: 11px;
}
</style>

<?php require_once '../includes/footer.php'; ?>