<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once '../config/database.php';
require_once '../includes/header.php';

checkRole(['admin']);

$database = new Database();
$db = $database->getConnection();

$message = '';
$error = '';

// Handle approval/rejection
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    $user_id = $_POST['user_id'] ?? 0;
    
    if ($_POST['action'] == 'approve') {
        try {
            $query = "UPDATE users SET status = 1 WHERE id = :id";
            $stmt = $db->prepare($query);
            $stmt->bindParam(':id', $user_id);
            if ($stmt->execute()) {
                $message = "User approved successfully! They can now login.";
            }
        } catch (Exception $e) {
            $error = "Error approving user: " . $e->getMessage();
        }
    } elseif ($_POST['action'] == 'reject') {
        try {
            // First get user details to show in message
            $query = "SELECT username, full_name FROM users WHERE id = :id";
            $stmt = $db->prepare($query);
            $stmt->bindParam(':id', $user_id);
            $stmt->execute();
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Delete the user
            $query = "DELETE FROM users WHERE id = :id";
            $stmt = $db->prepare($query);
            $stmt->bindParam(':id', $user_id);
            if ($stmt->execute()) {
                $message = "User " . $user['username'] . " has been rejected and deleted.";
            }
        } catch (Exception $e) {
            $error = "Error rejecting user: " . $e->getMessage();
        }
    }
}

// Get pending users
$query = "SELECT u.*, 
          s.student_id, t.teacher_id, tu.tutor_id, p.parent_id, a.accountant_id, l.librarian_id
          FROM users u 
          LEFT JOIN students s ON u.id = s.user_id
          LEFT JOIN teachers t ON u.id = t.user_id
          LEFT JOIN tutors tu ON u.id = tu.user_id
          LEFT JOIN parents p ON u.id = p.user_id
          LEFT JOIN accountants a ON u.id = a.user_id
          LEFT JOIN librarians l ON u.id = l.user_id
          WHERE u.status = 0 
          ORDER BY u.created_at DESC";
$stmt = $db->prepare($query);
$stmt->execute();
$pending_users = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Pending Approvals";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-user-clock me-2"></i>Pending User Approvals
        </h2>
        <div class="user-info">
            <span>Welcome, <?php echo $_SESSION['full_name']; ?></span>
            <div class="avatar">
                <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
            </div>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="fas fa-check-circle me-2"></i><?php echo $message; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="fas fa-exclamation-circle me-2"></i><?php echo $error; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="table-container">
        <div class="table-header">
            <h3 class="table-title">
                <i class="fas fa-users me-2"></i>Users Awaiting Approval
            </h3>
            <span class="badge bg-warning fs-6">
                <i class="fas fa-clock me-1"></i><?php echo count($pending_users); ?> Pending
            </span>
        </div>

        <?php if (empty($pending_users)): ?>
            <div class="alert alert-info text-center py-4">
                <i class="fas fa-check-circle fa-3x mb-3 text-success"></i>
                <h5>No Pending Approvals</h5>
                <p class="mb-0">All user registrations have been processed.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover datatable">
                    <thead>
                        <tr>
                            <th>Full Name</th>
                            <th>Username</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>ID Number</th>
                            <th>Registered</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pending_users as $user): ?>
                        <tr>
                            <td>
                                <strong><?php echo htmlspecialchars($user['full_name']); ?></strong>
                            </td>
                            <td><?php echo htmlspecialchars($user['username']); ?></td>
                            <td>
                                <a href="mailto:<?php echo htmlspecialchars($user['email']); ?>">
                                    <?php echo htmlspecialchars($user['email']); ?>
                                </a>
                            </td>
                            <td>
                                <span class="badge bg-<?php 
                                    echo $user['role'] == 'student' ? 'info' : 
                                        ($user['role'] == 'teacher' ? 'success' : 
                                        ($user['role'] == 'tutor' ? 'primary' :
                                        ($user['role'] == 'parent' ? 'warning' : 
                                        ($user['role'] == 'accountant' ? 'secondary' : 'dark')))); 
                                ?> fs-6">
                                    <i class="fas fa-<?php 
                                        echo $user['role'] == 'student' ? 'user-graduate' : 
                                            ($user['role'] == 'teacher' ? 'chalkboard-teacher' : 
                                            ($user['role'] == 'tutor' ? 'user-friends' :
                                            ($user['role'] == 'parent' ? 'users' : 
                                            ($user['role'] == 'accountant' ? 'calculator' : 'book')))); 
                                    ?> me-1"></i>
                                    <?php echo ucfirst($user['role']); ?>
                                </span>
                            </td>
                            <td>
                                <code>
                                <?php 
                                if ($user['role'] == 'student') echo $user['student_id'] ?? 'N/A';
                                elseif ($user['role'] == 'teacher') echo $user['teacher_id'] ?? 'N/A';
                                elseif ($user['role'] == 'tutor') echo $user['tutor_id'] ?? 'N/A';
                                elseif ($user['role'] == 'parent') echo $user['parent_id'] ?? 'N/A';
                                elseif ($user['role'] == 'accountant') echo $user['accountant_id'] ?? 'N/A';
                                elseif ($user['role'] == 'librarian') echo $user['librarian_id'] ?? 'N/A';
                                else echo '-';
                                ?>
                                </code>
                            </td>
                            <td>
                                <i class="fas fa-calendar-alt me-1 text-muted"></i>
                                <?php echo date('M d, Y', strtotime($user['created_at'])); ?>
                                <br>
                                <small class="text-muted">
                                    <?php echo date('h:i A', strtotime($user['created_at'])); ?>
                                </small>
                            </td>
                            <td>
                                <div class="btn-group" role="group">
                                    <form method="POST" style="display: inline;" class="me-1">
                                        <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                        <button type="submit" name="action" value="approve" 
                                                class="btn btn-success btn-sm" 
                                                onclick="return confirm('Approve <?php echo addslashes($user['full_name']); ?>? They will be able to login immediately.')"
                                                title="Approve User">
                                            <i class="fas fa-check me-1"></i>Approve
                                        </button>
                                    </form>
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                        <button type="submit" name="action" value="reject" 
                                                class="btn btn-danger btn-sm"
                                                onclick="return confirm('Reject and delete <?php echo addslashes($user['full_name']); ?>? This action cannot be undone.')"
                                                title="Reject User">
                                            <i class="fas fa-times me-1"></i>Reject
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <!-- Quick Stats -->
    <div class="row mt-4">
        <div class="col-md-3">
            <div class="stat-card info">
                <div class="stat-title">Total Pending</div>
                <div class="stat-value"><?php echo count($pending_users); ?></div>
                <i class="fas fa-clock stat-icon"></i>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card success">
                <div class="stat-title">Total Approved</div>
                <div class="stat-value">
                    <?php
                    $stmt = $db->query("SELECT COUNT(*) FROM users WHERE status = 1");
                    echo $stmt->fetchColumn();
                    ?>
                </div>
                <i class="fas fa-check-circle stat-icon"></i>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card primary">
                <div class="stat-title">Total Users</div>
                <div class="stat-value">
                    <?php
                    $stmt = $db->query("SELECT COUNT(*) FROM users");
                    echo $stmt->fetchColumn();
                    ?>
                </div>
                <i class="fas fa-users stat-icon"></i>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card warning">
                <div class="stat-title">Today's Registrations</div>
                <div class="stat-value">
                    <?php
                    $stmt = $db->query("SELECT COUNT(*) FROM users WHERE DATE(created_at) = CURDATE()");
                    echo $stmt->fetchColumn();
                    ?>
                </div>
                <i class="fas fa-calendar-day stat-icon"></i>
            </div>
        </div>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>