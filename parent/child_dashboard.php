<?php
require_once '../config/database.php';
require_once '../includes/header.php';
require_once '../includes/functions.php';

checkRole(['parent']);

$database = new Database();
$db = $database->getConnection();

// Get parent information
$user_id = $_SESSION['user_id'];
$query = "SELECT p.*, u.full_name 
          FROM parents p 
          JOIN users u ON p.user_id = u.id 
          WHERE p.user_id = :user_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$parent = $stmt->fetch(PDO::FETCH_ASSOC);

// Get student ID from URL
$student_id = isset($_GET['student_id']) ? $_GET['student_id'] : 0;

// Verify this student belongs to the parent
$query = "SELECT s.*, u.full_name, u.email,
          c.class_name
          FROM students s
          JOIN users u ON s.user_id = u.id
          LEFT JOIN classes c ON s.class_id = c.id
          WHERE s.id = :student_id AND (s.parent_id = :parent_id OR s.id = :parent_child_id)";
$stmt = $db->prepare($query);
$stmt->bindParam(':student_id', $student_id);
$stmt->bindParam(':parent_id', $parent['id']);
$stmt->bindParam(':parent_child_id', $parent['child_id']);
$stmt->execute();
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    header('Location: dashboard.php');
    exit();
}

// Get subjects
$query = "SELECT sub.id, sub.subject_name, sub.subject_code, sub.credits,
          t.id as teacher_id, u2.full_name as teacher_name
          FROM student_subjects ss
          JOIN subjects sub ON ss.subject_id = sub.id
          LEFT JOIN teachers t ON sub.teacher_id = t.id
          LEFT JOIN users u2 ON t.user_id = u2.id
          WHERE ss.student_id = :student_id
          ORDER BY sub.subject_name";
$stmt = $db->prepare($query);
$stmt->bindParam(':student_id', $student_id);
$stmt->execute();
$subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get attendance summary
$query = "SELECT 
            MONTH(date) as month,
            YEAR(date) as year,
            COUNT(*) as total,
            SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) as present,
            SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) as absent,
            SUM(CASE WHEN status = 'Late' THEN 1 ELSE 0 END) as late
          FROM attendance
          WHERE student_id = :student_id
          GROUP BY YEAR(date), MONTH(date)
          ORDER BY year DESC, month DESC";
$stmt = $db->prepare($query);
$stmt->bindParam(':student_id', $student_id);
$stmt->execute();
$attendance_summary = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get recent attendance
$query = "SELECT a.*, sub.subject_name
          FROM attendance a
          JOIN subjects sub ON a.subject_id = sub.id
          WHERE a.student_id = :student_id
          ORDER BY a.date DESC
          LIMIT 20";
$stmt = $db->prepare($query);
$stmt->bindParam(':student_id', $student_id);
$stmt->execute();
$recent_attendance = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get exam results
$query = "SELECT er.*, e.exam_name, e.exam_date, e.total_marks, e.passing_marks,
          sub.subject_name
          FROM exam_results er
          JOIN exams e ON er.exam_id = e.id
          JOIN subjects sub ON e.subject_id = sub.id
          WHERE er.student_id = :student_id
          ORDER BY e.exam_date DESC";
$stmt = $db->prepare($query);
$stmt->bindParam(':student_id', $student_id);
$stmt->execute();
$results = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get fee payments
$query = "SELECT p.*, f.fee_type, f.amount, f.due_date
          FROM payments p
          JOIN fees f ON p.fee_id = f.id
          WHERE p.student_id = :student_id
          ORDER BY p.payment_date DESC";
$stmt = $db->prepare($query);
$stmt->bindParam(':student_id', $student_id);
$stmt->execute();
$payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get teachers for contact
$teachers = [];
foreach ($subjects as $subject) {
    if ($subject['teacher_id'] && !isset($teachers[$subject['teacher_id']])) {
        $teachers[$subject['teacher_id']] = [
            'id' => $subject['teacher_id'],
            'name' => $subject['teacher_name'],
            'subject' => $subject['subject_name']
        ];
    }
}

// Calculate statistics
$total_attendance = count($recent_attendance);
$present_count = 0;
foreach ($recent_attendance as $a) {
    if ($a['status'] == 'Present') $present_count++;
}
$attendance_rate = $total_attendance > 0 ? round(($present_count / $total_attendance) * 100, 1) : 0;

$total_exams = count($results);
$total_passed = 0;
$total_percentage = 0;
foreach ($results as $r) {
    $percentage = ($r['marks_obtained'] / $r['total_marks']) * 100;
    $total_percentage += $percentage;
    if ($r['marks_obtained'] >= $r['passing_marks']) $total_passed++;
}
$avg_percentage = $total_exams > 0 ? round($total_percentage / $total_exams, 1) : 0;

$total_paid = 0;
$total_pending = 0;
foreach ($payments as $p) {
    if ($p['status'] == 'Paid') {
        $total_paid += $p['amount_paid'];
    } else {
        $total_pending += $p['amount_paid'];
    }
}

$page_title = $student['full_name'] . " - Dashboard";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-child me-2"></i><?php echo $student['full_name']; ?>'s Dashboard
        </h2>
        <div class="user-info">
            <span>Welcome, <?php echo $_SESSION['full_name']; ?></span>
            <div class="avatar">
                <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
            </div>
        </div>
    </div>

    <!-- Student Info Card -->
    <div class="card mb-4">
        <div class="card-body">
            <div class="row">
                <div class="col-md-2 text-center">
                    <div class="student-avatar-large">
                        <?php echo strtoupper(substr($student['full_name'], 0, 2)); ?>
                    </div>
                </div>
                <div class="col-md-10">
                    <h4><?php echo $student['full_name']; ?></h4>
                    <div class="row mt-3">
                        <div class="col-md-3">
                            <strong>Student ID:</strong><br>
                            <span class="text-muted"><?php echo $student['student_id']; ?></span>
                        </div>
                        <div class="col-md-3">
                            <strong>Class/Course:</strong><br>
                            <span class="text-muted"><?php echo $student['class_name'] ?? $student['course_name'] ?? 'Not assigned'; ?></span>
                        </div>
                        <div class="col-md-3">
                            <strong>Year Level:</strong><br>
                            <span class="text-muted"><?php echo $student['year_level'] ?? 'Not specified'; ?></span>
                        </div>
                        <div class="col-md-3">
                            <strong>Email:</strong><br>
                            <span class="text-muted"><?php echo $student['email']; ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Statistics Cards -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card stat-card bg-primary text-white">
                <div class="card-body">
                    <div class="stat-title">Attendance Rate</div>
                    <div class="stat-value"><?php echo $attendance_rate; ?>%</div>
                    <i class="fas fa-calendar-check stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-success text-white">
                <div class="card-body">
                    <div class="stat-title">Average Score</div>
                    <div class="stat-value"><?php echo $avg_percentage; ?>%</div>
                    <i class="fas fa-chart-line stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-info text-white">
                <div class="card-body">
                    <div class="stat-title">Exams Passed</div>
                    <div class="stat-value"><?php echo $total_passed; ?>/<?php echo $total_exams; ?></div>
                    <i class="fas fa-check-circle stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-warning text-white">
                <div class="card-body">
                    <div class="stat-title">Fees Paid</div>
                    <div class="stat-value">$<?php echo number_format($total_paid, 2); ?></div>
                    <i class="fas fa-money-bill stat-icon"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Tabs Navigation -->
    <ul class="nav nav-tabs mb-4" id="childTabs" role="tablist">
        <li class="nav-item">
            <a class="nav-link active" data-bs-toggle="tab" href="#subjects">
                <i class="fas fa-book me-2"></i>Subjects
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" data-bs-toggle="tab" href="#attendance">
                <i class="fas fa-calendar-check me-2"></i>Attendance
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" data-bs-toggle="tab" href="#results">
                <i class="fas fa-file-alt me-2"></i>Results
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" data-bs-toggle="tab" href="#fees">
                <i class="fas fa-money-bill me-2"></i>Fees
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" data-bs-toggle="tab" href="#teachers">
                <i class="fas fa-chalkboard-teacher me-2"></i>Teachers
            </a>
        </li>
    </ul>

    <!-- Tab Content -->
    <div class="tab-content p-3 bg-white rounded border">
        <!-- Subjects Tab -->
        <div class="tab-pane fade show active" id="subjects">
            <h5 class="mb-3">Enrolled Subjects</h5>
            <?php if (count($subjects) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Subject Code</th>
                                <th>Subject Name</th>
                                <th>Credits</th>
                                <th>Teacher</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($subjects as $subject): ?>
                            <tr>
                                <td><strong><?php echo $subject['subject_code']; ?></strong></td>
                                <td><?php echo $subject['subject_name']; ?></td>
                                <td><?php echo $subject['credits']; ?></td>
                                <td><?php echo $subject['teacher_name'] ?? 'Not assigned'; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-muted">No subjects enrolled.</p>
            <?php endif; ?>
        </div>

        <!-- Attendance Tab -->
        <div class="tab-pane fade" id="attendance">
            <h5 class="mb-3">Attendance Records</h5>
            
            <!-- Monthly Summary -->
            <?php if (count($attendance_summary) > 0): ?>
                <h6 class="mb-3">Monthly Summary</h6>
                <div class="table-responsive mb-4">
                    <table class="table table-bordered">
                        <thead class="bg-light">
                            <tr>
                                <th>Month</th>
                                <th>Present</th>
                                <th>Absent</th>
                                <th>Late</th>
                                <th>Rate</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($attendance_summary as $summary): ?>
                            <tr>
                                <td><strong><?php echo date('F Y', mktime(0, 0, 0, $summary['month'], 1, $summary['year'])); ?></strong></td>
                                <td class="text-success"><?php echo $summary['present']; ?></td>
                                <td class="text-danger"><?php echo $summary['absent']; ?></td>
                                <td class="text-warning"><?php echo $summary['late']; ?></td>
                                <td>
                                    <?php $rate = $summary['total'] > 0 ? round(($summary['present'] / $summary['total']) * 100, 1) : 0; ?>
                                    <div class="progress" style="height: 20px;">
                                        <div class="progress-bar bg-<?php echo $rate >= 75 ? 'success' : ($rate >= 60 ? 'warning' : 'danger'); ?>" 
                                             style="width: <?php echo $rate; ?>%;">
                                            <?php echo $rate; ?>%
                                        </div>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <!-- Detailed Records -->
            <h6 class="mb-3">Recent Attendance</h6>
            <?php if (count($recent_attendance) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Subject</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_attendance as $a): ?>
                            <tr>
                                <td><?php echo date('M d, Y', strtotime($a['date'])); ?></td>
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
                </div>
            <?php else: ?>
                <p class="text-muted">No attendance records found.</p>
            <?php endif; ?>
        </div>

        <!-- Results Tab -->
        <div class="tab-pane fade" id="results">
            <h5 class="mb-3">Exam Results</h5>
            <?php if (count($results) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Exam</th>
                                <th>Subject</th>
                                <th>Date</th>
                                <th>Marks</th>
                                <th>Percentage</th>
                                <th>Grade</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($results as $r): 
                                $percentage = round(($r['marks_obtained'] / $r['total_marks']) * 100, 1);
                                $status = $r['marks_obtained'] >= $r['passing_marks'] ? 'Passed' : 'Failed';
                            ?>
                            <tr>
                                <td><?php echo $r['exam_name']; ?></td>
                                <td><?php echo $r['subject_name']; ?></td>
                                <td><?php echo date('M d, Y', strtotime($r['exam_date'])); ?></td>
                                <td><?php echo $r['marks_obtained']; ?>/<?php echo $r['total_marks']; ?></td>
                                <td>
                                    <div class="progress" style="height: 20px;">
                                        <div class="progress-bar bg-<?php echo $percentage >= 75 ? 'success' : ($percentage >= 50 ? 'warning' : 'danger'); ?>" 
                                             style="width: <?php echo $percentage; ?>%;">
                                            <?php echo $percentage; ?>%
                                        </div>
                                    </div>
                                </td>
                                <td><span class="badge bg-info"><?php echo $r['grade']; ?></span></td>
                                <td>
                                    <span class="badge bg-<?php echo $status == 'Passed' ? 'success' : 'danger'; ?>">
                                        <?php echo $status; ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-muted">No exam results found.</p>
            <?php endif; ?>
        </div>

        <!-- Fees Tab -->
        <div class="tab-pane fade" id="fees">
            <h5 class="mb-3">Fee Payments</h5>
            
            <!-- Summary Cards -->
            <div class="row mb-4">
                <div class="col-md-6">
                    <div class="card bg-success text-white">
                        <div class="card-body">
                            <h6>Total Paid</h6>
                            <h3>$<?php echo number_format($total_paid, 2); ?></h3>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card bg-warning text-white">
                        <div class="card-body">
                            <h6>Pending/Overdue</h6>
                            <h3>$<?php echo number_format($total_pending, 2); ?></h3>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Payment History -->
            <?php if (count($payments) > 0): ?>
                <h6 class="mb-3">Payment History</h6>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Fee Type</th>
                                <th>Amount</th>
                                <th>Method</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($payments as $p): ?>
                            <tr>
                                <td><?php echo date('M d, Y', strtotime($p['payment_date'])); ?></td>
                                <td><?php echo $p['fee_type']; ?></td>
                                <td><strong>$<?php echo number_format($p['amount_paid'], 2); ?></strong></td>
                                <td><?php echo $p['payment_method'] ?? '-'; ?></td>
                                <td>
                                    <span class="badge bg-<?php echo getStatusBadge($p['status']); ?>">
                                        <?php echo $p['status']; ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-muted">No payment records found.</p>
            <?php endif; ?>
        </div>

        <!-- Teachers Tab -->
        <div class="tab-pane fade" id="teachers">
            <h5 class="mb-3">Subject Teachers</h5>
            <?php if (count($teachers) > 0): ?>
                <div class="row">
                    <?php foreach ($teachers as $teacher): ?>
                    <div class="col-md-6 mb-3">
                        <div class="card">
                            <div class="card-body">
                                <h6 class="card-title"><?php echo $teacher['name']; ?></h6>
                                <p class="card-text">
                                    <strong>Subject:</strong> <?php echo $teacher['subject']; ?><br>
                                </p>
                                <button class="btn btn-sm btn-primary" onclick="contactTeacher(<?php echo $teacher['id']; ?>)">
                                    <i class="fas fa-envelope me-1"></i>Contact Teacher
                                </button>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="text-muted">No teachers assigned.</p>
            <?php endif; ?>
        </div>
    </div>

    <!-- Quick Actions -->
    <div class="row mt-4">
        <div class="col-md-12">
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0">Quick Actions</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-3 mb-2">
                            <a href="child_attendance.php?student_id=<?php echo $student_id; ?>" class="btn btn-outline-info w-100 p-3">
                                <i class="fas fa-calendar-check fa-2x mb-2"></i><br>
                                Full Attendance
                            </a>
                        </div>
                        <div class="col-md-3 mb-2">
                            <a href="child_results.php?student_id=<?php echo $student_id; ?>" class="btn btn-outline-success w-100 p-3">
                                <i class="fas fa-file-alt fa-2x mb-2"></i><br>
                                All Results
                            </a>
                        </div>
                        <div class="col-md-3 mb-2">
                            <a href="child_fees.php?student_id=<?php echo $student_id; ?>" class="btn btn-outline-warning w-100 p-3">
                                <i class="fas fa-money-bill fa-2x mb-2"></i><br>
                                Fee Details
                            </a>
                        </div>
                        <div class="col-md-3 mb-2">
                            <a href="contact_teacher.php?student_id=<?php echo $student_id; ?>" class="btn btn-outline-primary w-100 p-3">
                                <i class="fas fa-envelope fa-2x mb-2"></i><br>
                                Message Teacher
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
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
                    <input type="hidden" name="teacher_id" id="teacherId">
                    <input type="hidden" name="student_id" value="<?php echo $student_id; ?>">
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
function contactTeacher(teacherId) {
    document.getElementById('teacherId').value = teacherId;
    new bootstrap.Modal(document.getElementById('contactTeacherModal')).show();
}
</script>

<style>
.student-avatar-large {
    width: 80px;
    height: 80px;
    border-radius: 50%;
    background: linear-gradient(135deg, #36b9cc 0%, #1a8a9c 100%);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 32px;
    font-weight: bold;
    margin: 0 auto;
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
    font-size: 28px;
    font-weight: bold;
}

.stat-card .stat-icon {
    position: absolute;
    right: 20px;
    top: 20px;
    font-size: 48px;
    opacity: 0.3;
}

.nav-tabs .nav-link {
    color: #555;
    font-weight: 600;
}

.nav-tabs .nav-link.active {
    color: var(--primary-color);
    border-bottom: 3px solid var(--primary-color);
}

.tab-content {
    min-height: 400px;
}

.progress {
    background-color: #e9ecef;
    border-radius: 10px;
    overflow: hidden;
}

.table td {
    vertical-align: middle;
}
</style>

<?php require_once '../includes/footer.php'; ?>