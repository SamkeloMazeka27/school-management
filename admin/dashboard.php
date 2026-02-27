<?php
require_once '../config/database.php';
require_once '../includes/header.php';

checkRole(['admin']);

$database = new Database();
$db = $database->getConnection();

// Get comprehensive statistics
$stats = [];

// Total Students
$query = "SELECT COUNT(*) as total FROM students";
$stmt = $db->prepare($query);
$stmt->execute();
$stats['students'] = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Total Teachers
$query = "SELECT COUNT(*) as total FROM teachers";
$stmt = $db->prepare($query);
$stmt->execute();
$stats['teachers'] = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Total Tutors
$query = "SELECT COUNT(*) as total FROM tutors";
$stmt = $db->prepare($query);
$stmt->execute();
$stats['tutors'] = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Total Parents
$query = "SELECT COUNT(*) as total FROM parents";
$stmt = $db->prepare($query);
$stmt->execute();
$stats['parents'] = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Total Classes
$query = "SELECT COUNT(*) as total FROM classes";
$stmt = $db->prepare($query);
$stmt->execute();
$stats['classes'] = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Total Subjects
$query = "SELECT COUNT(*) as total FROM subjects";
$stmt = $db->prepare($query);
$stmt->execute();
$stats['subjects'] = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Total Users
$query = "SELECT COUNT(*) as total FROM users";
$stmt = $db->prepare($query);
$stmt->execute();
$stats['users'] = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Pending Users
$query = "SELECT COUNT(*) as total FROM users WHERE status = 0";
$stmt = $db->prepare($query);
$stmt->execute();
$stats['pending'] = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Recent Users
$query = "SELECT u.*, 
          s.student_id, t.teacher_id, p.parent_id 
          FROM users u 
          LEFT JOIN students s ON u.id = s.user_id
          LEFT JOIN teachers t ON u.id = t.user_id
          LEFT JOIN parents p ON u.id = p.user_id
          ORDER BY u.created_at DESC LIMIT 10";
$stmt = $db->prepare($query);
$stmt->execute();
$recent_users = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Class distribution
$query = "SELECT c.class_name, c.section, COUNT(s.id) as student_count 
          FROM classes c 
          LEFT JOIN students s ON c.id = s.class_id 
          GROUP BY c.id 
          ORDER BY c.class_name, c.section";
$stmt = $db->prepare($query);
$stmt->execute();
$class_distribution = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Monthly registrations (last 6 months)
$query = "SELECT DATE_FORMAT(created_at, '%Y-%m') as month, COUNT(*) as count 
          FROM users 
          WHERE created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
          GROUP BY DATE_FORMAT(created_at, '%Y-%m')
          ORDER BY month DESC";
$stmt = $db->prepare($query);
$stmt->execute();
$monthly_users = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Admin Dashboard";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-tachometer-alt me-2"></i>Admin Dashboard
        </h2>
        <div class="user-info">
            <span>Welcome, <?php echo $_SESSION['full_name']; ?></span>
            <div class="avatar">
                <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
            </div>
        </div>
    </div>

    <!-- Statistics Cards -->
    <div class="row">
        <div class="col-md-3">
            <div class="stat-card primary">
                <div class="stat-title">Total Students</div>
                <div class="stat-value"><?php echo $stats['students']; ?></div>
                <i class="fas fa-user-graduate stat-icon"></i>
                <a href="students.php" class="stretched-link"></a>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card success">
                <div class="stat-title">Total Teachers</div>
                <div class="stat-value"><?php echo $stats['teachers']; ?></div>
                <i class="fas fa-chalkboard-teacher stat-icon"></i>
                <a href="teachers.php" class="stretched-link"></a>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card info">
                <div class="stat-title">Total Classes</div>
                <div class="stat-value"><?php echo $stats['classes']; ?></div>
                <i class="fas fa-school stat-icon"></i>
                <a href="classes.php" class="stretched-link"></a>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card warning">
                <div class="stat-title">Total Parents</div>
                <div class="stat-value"><?php echo $stats['parents']; ?></div>
                <i class="fas fa-users stat-icon"></i>
                <a href="parents.php" class="stretched-link"></a>
            </div>
        </div>
    </div>

    <div class="row mt-3">
        <div class="col-md-3">
            <div class="stat-card secondary">
                <div class="stat-title">Total Subjects</div>
                <div class="stat-value"><?php echo $stats['subjects']; ?></div>
                <i class="fas fa-book stat-icon"></i>
                <a href="subjects.php" class="stretched-link"></a>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card dark">
                <div class="stat-title">Total Users</div>
                <div class="stat-value"><?php echo $stats['users']; ?></div>
                <i class="fas fa-users-cog stat-icon"></i>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card danger">
                <div class="stat-title">Pending Approval</div>
                <div class="stat-value"><?php echo $stats['pending']; ?></div>
                <i class="fas fa-clock stat-icon"></i>
                <a href="pending_users.php" class="stretched-link"></a>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card purple">
                <div class="stat-title">Total Tutors</div>
                <div class="stat-value"><?php echo $stats['tutors']; ?></div>
                <i class="fas fa-user-friends stat-icon"></i>
                <a href="tutors.php" class="stretched-link"></a>
            </div>
        </div>
    </div>

    <!-- Charts Row -->
    <div class="row mt-4">
        <div class="col-md-8">
            <div class="table-container">
                <div class="table-header">
                    <h3 class="table-title">Monthly Registrations</h3>
                </div>
                <canvas id="monthlyChart" style="height: 300px;"></canvas>
            </div>
        </div>
        <div class="col-md-4">
            <div class="table-container">
                <div class="table-header">
                    <h3 class="table-title">User Distribution</h3>
                </div>
                <canvas id="userChart" style="height: 300px;"></canvas>
            </div>
        </div>
    </div>

    <!-- Quick Actions -->
    <div class="row mt-4">
        <div class="col-md-12">
            <div class="table-container">
                <div class="table-header">
                    <h3 class="table-title">Quick Actions</h3>
                </div>
                <div class="row">
                    <div class="col-md-2 mb-3">
                        <a href="students.php" class="btn btn-outline-primary w-100 p-3">
                            <i class="fas fa-user-plus fa-2x mb-2"></i><br>
                            Add Student
                        </a>
                    </div>
                    <div class="col-md-2 mb-3">
                        <a href="teachers.php" class="btn btn-outline-success w-100 p-3">
                            <i class="fas fa-chalkboard-teacher fa-2x mb-2"></i><br>
                            Add Teacher
                        </a>
                    </div>
                    <div class="col-md-2 mb-3">
                        <a href="classes.php" class="btn btn-outline-info w-100 p-3">
                            <i class="fas fa-school fa-2x mb-2"></i><br>
                            Add Class
                        </a>
                    </div>
                    <div class="col-md-2 mb-3">
                        <a href="subjects.php" class="btn btn-outline-warning w-100 p-3">
                            <i class="fas fa-book fa-2x mb-2"></i><br>
                            Add Subject
                        </a>
                    </div>
                    <div class="col-md-2 mb-3">
                        <a href="reports.php" class="btn btn-outline-danger w-100 p-3">
                            <i class="fas fa-chart-bar fa-2x mb-2"></i><br>
                            View Reports
                        </a>
                    </div>
                    <div class="col-md-2 mb-3">
                        <a href="pending_users.php" class="btn btn-outline-secondary w-100 p-3">
                            <i class="fas fa-user-clock fa-2x mb-2"></i><br>
                            Pending (<?php echo $stats['pending']; ?>)
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Recent Users Table -->
    <div class="row mt-4">
        <div class="col-md-12">
            <div class="table-container">
                <div class="table-header">
                    <h3 class="table-title">Recently Registered Users</h3>
                    <a href="users.php" class="btn btn-primary btn-sm">View All</a>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Full Name</th>
                                <th>Username</th>
                                <th>Email</th>
                                <th>Role</th>
                                <th>ID</th>
                                <th>Status</th>
                                <th>Registered</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_users as $user): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($user['full_name']); ?></td>
                                <td><?php echo htmlspecialchars($user['username']); ?></td>
                                <td><?php echo htmlspecialchars($user['email']); ?></td>
                                <td>
                                    <span class="badge bg-<?php 
                                        echo $user['role'] == 'admin' ? 'danger' : 
                                            ($user['role'] == 'teacher' ? 'success' : 
                                            ($user['role'] == 'student' ? 'info' : 
                                            ($user['role'] == 'parent' ? 'warning' : 'secondary'))); 
                                    ?>">
                                        <?php echo ucfirst($user['role']); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php 
                                    if ($user['role'] == 'student') echo $user['student_id'] ?? '-';
                                    elseif ($user['role'] == 'teacher') echo $user['teacher_id'] ?? '-';
                                    elseif ($user['role'] == 'parent') echo $user['parent_id'] ?? '-';
                                    else echo '-';
                                    ?>
                                </td>
                                <td>
                                    <?php if ($user['status'] == 1): ?>
                                        <span class="badge bg-success">Active</span>
                                    <?php elseif ($user['status'] == 0): ?>
                                        <span class="badge bg-warning">Pending</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger">Inactive</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo date('M d, Y', strtotime($user['created_at'])); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
// Monthly Registrations Chart
const monthlyCtx = document.getElementById('monthlyChart').getContext('2d');
new Chart(monthlyCtx, {
    type: 'line',
    data: {
        labels: [<?php 
            foreach (array_reverse($monthly_users) as $month) {
                echo "'" . date('M Y', strtotime($month['month'] . '-01')) . "',";
            }
        ?>],
        datasets: [{
            label: 'New Registrations',
            data: [<?php 
                foreach (array_reverse($monthly_users) as $month) {
                    echo $month['count'] . ",";
                }
            ?>],
            backgroundColor: 'rgba(78, 115, 223, 0.2)',
            borderColor: 'rgba(78, 115, 223, 1)',
            borderWidth: 2,
            tension: 0.3,
            fill: true
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
            y: {
                beginAtZero: true,
                ticks: {
                    stepSize: 1
                }
            }
        }
    }
});

// User Distribution Chart
const userCtx = document.getElementById('userChart').getContext('2d');
new Chart(userCtx, {
    type: 'doughnut',
    data: {
        labels: ['Students', 'Teachers', 'Parents', 'Others'],
        datasets: [{
            data: [
                <?php echo $stats['students']; ?>,
                <?php echo $stats['teachers']; ?>,
                <?php echo $stats['parents']; ?>,
                <?php echo $stats['users'] - ($stats['students'] + $stats['teachers'] + $stats['parents']); ?>
            ],
            backgroundColor: [
                '#4e73df',
                '#1cc88a',
                '#f6c23e',
                '#858796'
            ],
            borderWidth: 0
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                position: 'bottom'
            }
        }
    }
});
</script>

<style>
.stat-card.purple {
    background: linear-gradient(135deg, #6f42c1 0%, #6610f2 100%);
    color: white;
}
.stat-card.purple .stat-title,
.stat-card.purple .stat-value {
    color: white;
}
.stat-card.purple .stat-icon {
    color: rgba(255,255,255,0.3);
}
</style>

<?php require_once '../includes/footer.php'; ?>