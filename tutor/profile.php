<?php
require_once '../config/database.php';
require_once '../includes/header.php';
require_once '../includes/functions.php';

checkRole(['tutor']);

$database = new Database();
$db = $database->getConnection();

// Get tutor information
$user_id = $_SESSION['user_id'];
$query = "SELECT t.*, u.full_name, u.email, u.username, s.subject_name
          FROM tutors t 
          JOIN users u ON t.user_id = u.id 
          LEFT JOIN subjects s ON t.subject_id = s.id
          WHERE t.user_id = :user_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$tutor = $stmt->fetch(PDO::FETCH_ASSOC);

// Handle profile update
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $phone = $_POST['phone'] ?? '';
    $qualification = $_POST['qualification'] ?? '';
    $specialization = $_POST['specialization'] ?? '';
    
    try {
        $query = "UPDATE tutors SET phone = ?, qualification = ?, specialization = ? WHERE id = ?";
        $stmt = $db->prepare($query);
        $stmt->execute([$phone, $qualification, $specialization, $tutor['id']]);
        $message = "Profile updated successfully!";
        
        // Refresh tutor data
        $stmt = $db->prepare("SELECT t.*, u.full_name, u.email, u.username, s.subject_name FROM tutors t JOIN users u ON t.user_id = u.id LEFT JOIN subjects s ON t.subject_id = s.id WHERE t.id = ?");
        $stmt->execute([$tutor['id']]);
        $tutor = $stmt->fetch(PDO::FETCH_ASSOC);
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
                        <?php echo strtoupper(substr($tutor['full_name'], 0, 2)); ?>
                    </div>
                    <h4><?php echo $tutor['full_name']; ?></h4>
                    <p class="text-muted">Tutor ID: <?php echo $tutor['tutor_id']; ?></p>
                    <p class="text-muted">Subject: <?php echo $tutor['subject_name'] ?? 'Not assigned'; ?></p>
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
                                <input type="text" class="form-control" value="<?php echo $tutor['full_name']; ?>" readonly>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Username</label>
                                <input type="text" class="form-control" value="<?php echo $tutor['username']; ?>" readonly>
                            </div>
                        </div>
                        
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label">Email</label>
                                <input type="email" class="form-control" value="<?php echo $tutor['email']; ?>" readonly>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Phone</label>
                                <input type="text" class="form-control" name="phone" value="<?php echo $tutor['phone'] ?? ''; ?>">
                            </div>
                        </div>
                        
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label">Qualification</label>
                                <input type="text" class="form-control" name="qualification" value="<?php echo $tutor['qualification'] ?? ''; ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Specialization</label>
                                <input type="text" class="form-control" name="specialization" value="<?php echo $tutor['specialization'] ?? ''; ?>">
                            </div>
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
    background: linear-gradient(135deg, #4e73df 0%, #224abe 100%);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 48px;
    font-weight: bold;
    margin: 0 auto;
}
</style>

<?php require_once '../includes/footer.php'; ?>