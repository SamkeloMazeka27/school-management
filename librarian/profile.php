<?php
require_once '../config/database.php';
require_once '../includes/header.php';
require_once '../includes/functions.php';

checkRole(['librarian']);

$database = new Database();
$db = $database->getConnection();

// Get librarian information
$user_id = $_SESSION['user_id'];
$query = "SELECT l.*, u.full_name, u.email, u.username 
          FROM librarians l 
          JOIN users u ON l.user_id = u.id 
          WHERE l.user_id = :user_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$librarian = $stmt->fetch(PDO::FETCH_ASSOC);

// Store librarian ID in session if not already set
if (!isset($_SESSION['librarian_db_id']) && $librarian) {
    $_SESSION['librarian_db_id'] = $librarian['id'];
}

// Handle profile update
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $phone = $_POST['phone'] ?? '';
    $qualification = $_POST['qualification'] ?? '';
    
    try {
        $query = "UPDATE librarians SET phone = ?, qualification = ? WHERE id = ?";
        $stmt = $db->prepare($query);
        $stmt->execute([$phone, $qualification, $librarian['id']]);
        $message = "Profile updated successfully!";
        
        // Refresh librarian data
        $stmt = $db->prepare("SELECT l.*, u.full_name, u.email, u.username FROM librarians l JOIN users u ON l.user_id = u.id WHERE l.id = ?");
        $stmt->execute([$librarian['id']]);
        $librarian = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        $error = "Error updating profile: " . $e->getMessage();
    }
}

$page_title = "My Profile";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-user me-2"></i>My Profile
        </h2>
        <div class="user-info">
            <span>Welcome, <?php echo $_SESSION['full_name']; ?></span>
            <div class="avatar">
                <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
            </div>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-success"><?php echo $message; ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-danger"><?php echo $error; ?></div>
    <?php endif; ?>

    <div class="row">
        <div class="col-md-4">
            <div class="card text-center">
                <div class="card-body">
                    <div class="profile-avatar-large mb-3">
                        <?php echo strtoupper(substr($librarian['full_name'], 0, 2)); ?>
                    </div>
                    <h4><?php echo $librarian['full_name']; ?></h4>
                    <p class="text-muted">Librarian ID: <?php echo $librarian['librarian_id']; ?></p>
                    <p class="text-muted"><?php echo $librarian['qualification'] ?? 'Qualification not set'; ?></p>
                </div>
            </div>
        </div>
        
        <div class="col-md-8">
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0">Edit Profile Information</h5>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label">Full Name</label>
                                <input type="text" class="form-control" value="<?php echo $librarian['full_name']; ?>" readonly>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Username</label>
                                <input type="text" class="form-control" value="<?php echo $librarian['username']; ?>" readonly>
                            </div>
                        </div>
                        
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label">Email</label>
                                <input type="email" class="form-control" value="<?php echo $librarian['email']; ?>" readonly>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Phone</label>
                                <input type="text" class="form-control" name="phone" value="<?php echo $librarian['phone'] ?? ''; ?>">
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Qualification</label>
                            <input type="text" class="form-control" name="qualification" value="<?php echo $librarian['qualification'] ?? ''; ?>" 
                                   placeholder="e.g., B.Lib, M.Lib, Diploma in Library Science">
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Hire Date</label>
                            <input type="text" class="form-control" value="<?php echo $librarian['hire_date'] ? date('F d, Y', strtotime($librarian['hire_date'])) : 'Not set'; ?>" readonly>
                        </div>
                        
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-2"></i>Save Changes
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.profile-avatar-large {
    width: 120px;
    height: 120px;
    border-radius: 50%;
    background: linear-gradient(135deg, #36b9cc 0%, #1a8a9c 100%);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 48px;
    font-weight: bold;
    margin: 0 auto;
}

.form-label {
    font-weight: 600;
    color: #555;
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
</style>

<?php require_once '../includes/footer.php'; ?>