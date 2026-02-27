<?php
$role = $_SESSION['role'] ?? '';
$current_page = basename($_SERVER['PHP_SELF']);

// Get counts for notifications
$database = new Database();
$db = $database->getConnection();

// Count pending users for admin
$pending_count = 0;
if ($role == 'admin') {
    $count_query = "SELECT COUNT(*) as count FROM users WHERE status = 0";
    $count_stmt = $db->prepare($count_query);
    $count_stmt->execute();
    $pending_count = $count_stmt->fetch(PDO::FETCH_ASSOC)['count'];
}

// Count children for parent
$children_count = 0;
if ($role == 'parent' && isset($_SESSION['user_id'])) {
    try {
        // Get parent ID
        $query = "SELECT id, child_id FROM parents WHERE user_id = :user_id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':user_id', $_SESSION['user_id']);
        $stmt->execute();
        $parent = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($parent) {
            // Count children
            if (!empty($parent['child_id'])) {
                $children_count = 1;
            } else {
                $child_query = "SELECT COUNT(*) as count FROM students WHERE parent_id = :parent_id";
                $child_stmt = $db->prepare($child_query);
                $child_stmt->bindParam(':parent_id', $parent['id']);
                $child_stmt->execute();
                $children_count = $child_stmt->fetch(PDO::FETCH_ASSOC)['count'] ?? 0;
            }
        }
    } catch (Exception $e) {
        $children_count = 0;
    }
}

// Count unread messages for parent
$unread_messages = 0;
if ($role == 'parent' && isset($_SESSION['user_id'])) {
    try {
        $query = "SELECT id FROM parents WHERE user_id = :user_id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':user_id', $_SESSION['user_id']);
        $stmt->execute();
        $parent = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($parent) {
            $msg_query = "SELECT COUNT(*) as count FROM parent_messages 
                          WHERE parent_id = :parent_id AND is_read = 0";
            $msg_stmt = $db->prepare($msg_query);
            $msg_stmt->bindParam(':parent_id', $parent['id']);
            $msg_stmt->execute();
            $unread_messages = $msg_stmt->fetch(PDO::FETCH_ASSOC)['count'] ?? 0;
        }
    } catch (Exception $e) {
        $unread_messages = 0;
    }
}
?>

<!-- Sidebar -->
<div class="sidebar">
    <div class="sidebar-header">
        <h3><i class="fas fa-graduation-cap me-2"></i>SMS</h3>
        <p>Welcome, <?php echo $_SESSION['full_name']; ?></p>
        <span class="badge bg-<?php 
            echo $role == 'admin' ? 'danger' : 
                ($role == 'teacher' ? 'success' : 
                ($role == 'student' ? 'info' : 
                ($role == 'parent' ? 'warning' : 
                ($role == 'accountant' ? 'secondary' : 
                ($role == 'librarian' ? 'primary' : 'dark'))))); 
        ?>"><?php echo ucfirst($role); ?></span>
    </div>
    
    <ul class="nav flex-column">
        <!-- Common Dashboard for all roles -->
        <li class="nav-item">
            <a class="nav-link <?php echo $current_page == 'dashboard.php' ? 'active' : ''; ?>" 
               href="../<?php echo $role; ?>/dashboard.php">
                <i class="fas fa-tachometer-alt me-2"></i>Dashboard
            </a>
        </li>
        
        <!-- ADMIN MENU -->
        <?php if ($role == 'admin'): ?>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'pending_users.php' ? 'active' : ''; ?>" 
                   href="../admin/pending_users.php">
                    <i class="fas fa-user-clock me-2"></i>Pending Approvals
                    <?php if ($pending_count > 0): ?>
                        <span class="badge bg-danger float-end"><?php echo $pending_count; ?></span>
                    <?php endif; ?>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'students.php' ? 'active' : ''; ?>" 
                   href="../admin/students.php">
                    <i class="fas fa-user-graduate me-2"></i>Manage Students
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'teachers.php' ? 'active' : ''; ?>" 
                   href="../admin/teachers.php">
                    <i class="fas fa-chalkboard-teacher me-2"></i>Manage Teachers
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'tutors.php' ? 'active' : ''; ?>" 
                   href="../admin/tutors.php">
                    <i class="fas fa-user-friends me-2"></i>Manage Tutors
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'parents.php' ? 'active' : ''; ?>" 
                   href="../admin/parents.php">
                    <i class="fas fa-users me-2"></i>Manage Parents
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'accountants.php' ? 'active' : ''; ?>" 
                   href="../admin/accountants.php">
                    <i class="fas fa-calculator me-2"></i>Manage Accountants
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'librarians.php' ? 'active' : ''; ?>" 
                   href="../admin/librarians.php">
                    <i class="fas fa-book me-2"></i>Manage Librarians
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'classes.php' ? 'active' : ''; ?>" 
                   href="../admin/classes.php">
                    <i class="fas fa-school me-2"></i>Manage Classes
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'subjects.php' ? 'active' : ''; ?>" 
                   href="../admin/subjects.php">
                    <i class="fas fa-book-open me-2"></i>Manage Subjects
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'fees.php' ? 'active' : ''; ?>" 
                   href="../admin/fees.php">
                    <i class="fas fa-money-bill-wave me-2"></i>Manage Fees
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'reports.php' ? 'active' : ''; ?>" 
                   href="../admin/reports.php">
                    <i class="fas fa-chart-bar me-2"></i>Reports
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'settings.php' ? 'active' : ''; ?>" 
                   href="../admin/settings.php">
                    <i class="fas fa-cog me-2"></i>Settings
                </a>
            </li>
        
        <!-- STUDENT MENU -->
        <?php elseif ($role == 'student'): ?>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'profile.php' ? 'active' : ''; ?>" 
                   href="../student/profile.php">
                    <i class="fas fa-user me-2"></i>My Profile
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'subjects.php' ? 'active' : ''; ?>" 
                   href="../student/subjects.php">
                    <i class="fas fa-book me-2"></i>My Subjects
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'timetable.php' ? 'active' : ''; ?>" 
                   href="../student/timetable.php">
                    <i class="fas fa-clock me-2"></i>Timetable
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'results.php' ? 'active' : ''; ?>" 
                   href="../student/results.php">
                    <i class="fas fa-file-alt me-2"></i>My Results
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'attendance.php' ? 'active' : ''; ?>" 
                   href="../student/attendance.php">
                    <i class="fas fa-calendar-check me-2"></i>Attendance
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'fees.php' ? 'active' : ''; ?>" 
                   href="../student/fees.php">
                    <i class="fas fa-money-bill me-2"></i>Fees Status
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'materials.php' ? 'active' : ''; ?>" 
                   href="../student/materials.php">
                    <i class="fas fa-download me-2"></i>Study Materials
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'library.php' ? 'active' : ''; ?>" 
                   href="../student/library.php">
                    <i class="fas fa-book me-2"></i>Library
                </a>
            </li>
        
        <!-- TEACHER MENU - FIXED -->
        <?php elseif ($role == 'teacher'): ?>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'profile.php' ? 'active' : ''; ?>" 
                   href="../teacher/profile.php">
                    <i class="fas fa-user me-2"></i>My Profile
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'dashboard.php' ? 'active' : ''; ?>" 
                   href="../teacher/dashboard.php">
                    <i class="fas fa-tachometer-alt me-2"></i>My Students
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'classes.php' ? 'active' : ''; ?>" 
                   href="../teacher/classes.php">
                    <i class="fas fa-school me-2"></i>My Classes
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'subjects.php' ? 'active' : ''; ?>" 
                   href="../teacher/subjects.php">
                    <i class="fas fa-book me-2"></i>My Subjects
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'students.php' ? 'active' : ''; ?>" 
                   href="../teacher/students.php">
                    <i class="fas fa-users me-2"></i>All Students
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'attendance.php' ? 'active' : ''; ?>" 
                   href="../teacher/attendance.php">
                    <i class="fas fa-check-circle me-2"></i>Mark Attendance
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'results.php' ? 'active' : ''; ?>" 
                   href="../teacher/results.php">
                    <i class="fas fa-edit me-2"></i>Add Results
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'exams.php' ? 'active' : ''; ?>" 
                   href="../teacher/exams.php">
                    <i class="fas fa-calendar-alt me-2"></i>Manage Exams
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'materials.php' ? 'active' : ''; ?>" 
                   href="../teacher/materials.php">
                    <i class="fas fa-upload me-2"></i>Upload Materials
                </a>
            </li>
        
        <!-- PARENT MENU -->
        <?php elseif ($role == 'parent'): ?>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'dashboard.php' ? 'active' : ''; ?>" 
                   href="../parent/dashboard.php">
                    <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'performance.php' ? 'active' : ''; ?>" 
                   href="../parent/performance.php">
                    <i class="fas fa-chart-line me-2"></i>Child Performance
                    <?php if ($children_count > 0): ?>
                        <span class="badge bg-info float-end"><?php echo $children_count; ?></span>
                    <?php endif; ?>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'attendance.php' ? 'active' : ''; ?>" 
                   href="../parent/attendance.php">
                    <i class="fas fa-calendar-check me-2"></i>Attendance
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'fees.php' ? 'active' : ''; ?>" 
                   href="../parent/fees.php">
                    <i class="fas fa-money-bill me-2"></i>Fees
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'results.php' ? 'active' : ''; ?>" 
                   href="../parent/results.php">
                    <i class="fas fa-file-alt me-2"></i>Results
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'timetable.php' ? 'active' : ''; ?>" 
                   href="../parent/timetable.php">
                    <i class="fas fa-clock me-2"></i>Timetable
                </a>
            </li>
        
        <!-- TUTOR MENU -->
        <?php elseif ($role == 'tutor'): ?>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'profile.php' ? 'active' : ''; ?>" 
                   href="../tutor/profile.php">
                    <i class="fas fa-tachometer-alt me-2"></i>Profile
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'students.php' ? 'active' : ''; ?>" 
                   href="../tutor/students.php">
                    <i class="fas fa-users me-2"></i>My Students
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'sessions.php' ? 'active' : ''; ?>" 
                   href="../tutor/sessions.php">
                    <i class="fas fa-calendar me-2"></i>Tutoring Sessions
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'schedule_session.php' ? 'active' : ''; ?>" 
                   href="../tutor/schedule_session.php">
                    <i class="fas fa-sticky-note me-2"></i>Schedules
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'notes.php' ? 'active' : ''; ?>" 
                   href="../tutor/notes.php">
                    <i class="fas fa-sticky-note me-2"></i>Study Notes
                </a>
            </li>
        
        <!-- ACCOUNTANT MENU -->
        <?php elseif ($role == 'accountant'): ?>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'profile.php' ? 'active' : ''; ?>" 
                   href="../accountant/profile.php">
                    <i class="fas fa-tachometer-alt me-2"></i>profile
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'fees.php' ? 'active' : ''; ?>" 
                   href="../accountant/fees.php">
                    <i class="fas fa-money-bill me-2"></i>Manage Fees
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'payments.php' ? 'active' : ''; ?>" 
                   href="../accountant/payments.php">
                    <i class="fas fa-credit-card me-2"></i>Payments
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'record_payment.php' ? 'active' : ''; ?>" 
                   href="../accountant/record_payment.php">
                    <i class="fas fa-chart-bar me-2"></i>Record payment
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'reports.php' ? 'active' : ''; ?>" 
                   href="../accountant/reports.php">
                    <i class="fas fa-chart-bar me-2"></i>Reports
                </a>
            </li>
        
        <!-- LIBRARIAN MENU -->
        <?php elseif ($role == 'librarian'): ?>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'profile.php' ? 'active' : ''; ?>" 
                   href="../librarian/profile.php">
                    <i class="fas fa-tachometer-alt me-2"></i>Profile
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'books.php' ? 'active' : ''; ?>" 
                   href="../librarian/books.php">
                    <i class="fas fa-book me-2"></i>Manage Books
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'issues.php' ? 'active' : ''; ?>" 
                   href="../librarian/issues.php">
                    <i class="fas fa-hand-holding me-2"></i>Book Issues
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'returns.php' ? 'active' : ''; ?>" 
                   href="../librarian/returns.php">
                    <i class="fas fa-book-open me-2"></i>Returns
                </a>
            </li>
        <?php endif; ?>
        
        <!-- Logout - Common for all roles -->
        <li class="nav-item mt-4">
            <a class="nav-link text-danger" href="../auth/logout.php">
                <i class="fas fa-sign-out-alt me-2"></i>Logout
            </a>
        </li>
    </ul>
</div>

<style>
/* Sidebar Styles */
.sidebar {
    position: fixed;
    top: 0;
    left: 0;
    height: 100vh;
    width: 280px;
    background: linear-gradient(180deg, #2c3e50 0%, #1a252f 100%);
    color: white;
    overflow-y: auto;
    transition: all 0.3s;
    z-index: 1000;
    box-shadow: 2px 0 10px rgba(0,0,0,0.1);
}

.sidebar-header {
    padding: 25px 20px;
    text-align: center;
    border-bottom: 1px solid rgba(255,255,255,0.1);
}

.sidebar-header h3 {
    margin: 0;
    font-size: 1.8rem;
    font-weight: 700;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}

.sidebar-header p {
    margin: 10px 0 5px;
    font-size: 0.9rem;
    opacity: 0.8;
}

.sidebar-header .badge {
    padding: 5px 15px;
    font-size: 0.8rem;
    text-transform: uppercase;
    letter-spacing: 1px;
}

.sidebar .nav {
    padding: 15px 0;
}

.sidebar .nav-item {
    margin: 2px 0;
}

.sidebar .nav-link {
    color: rgba(255,255,255,0.7);
    padding: 12px 25px;
    font-size: 0.95rem;
    transition: all 0.3s;
    border-left: 4px solid transparent;
}

.sidebar .nav-link:hover {
    color: white;
    background: rgba(255,255,255,0.1);
    border-left-color: var(--primary-color);
}

.sidebar .nav-link.active {
    color: white;
    background: rgba(255,255,255,0.15);
    border-left-color: var(--primary-color);
    font-weight: 600;
}

.sidebar .nav-link i {
    width: 25px;
    text-align: center;
    font-size: 1.1rem;
}

.sidebar .nav-link .badge {
    padding: 3px 8px;
    font-size: 0.7rem;
    border-radius: 20px;
}

/* Scrollbar Styling */
.sidebar::-webkit-scrollbar {
    width: 5px;
}

.sidebar::-webkit-scrollbar-track {
    background: rgba(255,255,255,0.1);
}

.sidebar::-webkit-scrollbar-thumb {
    background: rgba(255,255,255,0.3);
    border-radius: 5px;
}

.sidebar::-webkit-scrollbar-thumb:hover {
    background: rgba(255,255,255,0.5);
}

/* Main Content Area */
.main-content {
    margin-left: 280px;
    padding: 20px 30px;
    transition: all 0.3s;
    min-height: 100vh;
    background: #f8f9fc;
}

/* Responsive */
@media (max-width: 768px) {
    .sidebar {
        margin-left: -280px;
    }
    
    .sidebar.active {
        margin-left: 0;
    }
    
    .main-content {
        margin-left: 0;
    }
    
    .main-content.active {
        margin-left: 280px;
    }
}

/* Mobile Toggle Button */
.sidebar-toggle {
    position: fixed;
    top: 15px;
    left: 15px;
    z-index: 1001;
    display: none;
    background: var(--primary-color);
    color: white;
    border: none;
    border-radius: 5px;
    padding: 10px 15px;
    cursor: pointer;
}

@media (max-width: 768px) {
    .sidebar-toggle {
        display: block;
    }
}
</style>

<script>
// Mobile sidebar toggle
document.addEventListener('DOMContentLoaded', function() {
    const toggleBtn = document.createElement('button');
    toggleBtn.className = 'sidebar-toggle';
    toggleBtn.innerHTML = '<i class="fas fa-bars"></i>';
    toggleBtn.onclick = function() {
        document.querySelector('.sidebar').classList.toggle('active');
        document.querySelector('.main-content').classList.toggle('active');
    };
    document.body.appendChild(toggleBtn);
});
</script>