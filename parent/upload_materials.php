<?php
require_once '../config/database.php';
require_once '../includes/header.php';
require_once '../includes/functions.php';

checkRole(['teacher']);

$database = new Database();
$db = $database->getConnection();

// Get teacher information
$user_id = $_SESSION['user_id'];
$query = "SELECT t.*, u.full_name FROM teachers t JOIN users u ON t.user_id = u.id WHERE t.user_id = :user_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$teacher = $stmt->fetch(PDO::FETCH_ASSOC);

// Get subjects taught by this teacher
$subjects_query = "SELECT s.*, c.class_name, c.section 
                   FROM subjects s
                   JOIN classes c ON s.class_id = c.id
                   WHERE s.teacher_id = :teacher_id
                   ORDER BY c.class_name, s.subject_name";
$subjects_stmt = $db->prepare($subjects_query);
$subjects_stmt->bindParam(':teacher_id', $teacher['id']);
$subjects_stmt->execute();
$subjects = $subjects_stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle file upload
$message = '';
$error = '';

// Create upload directory if it doesn't exist
$upload_dir = '../uploads/teacher_materials/';
if (!file_exists($upload_dir)) {
    mkdir($upload_dir, 0777, true);
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['upload_material'])) {
    $title = $_POST['title'];
    $description = $_POST['description'];
    $subject_id = $_POST['subject_id'];
    $class_id = $_POST['class_id'];
    
    // Handle file upload
    if (isset($_FILES['material_file']) && $_FILES['material_file']['error'] == 0) {
        $file = $_FILES['material_file'];
        $file_name = time() . '_' . preg_replace("/[^a-zA-Z0-9.]/", "_", $file['name']);
        $file_path = $upload_dir . $file_name;
        $file_type = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $file_size = $file['size'];
        
        // Check file size (max 20MB)
        if ($file_size > 20 * 1024 * 1024) {
            $error = "File size too large. Maximum size is 20MB.";
        } else {
            // Allowed file types
            $allowed_types = ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'txt', 'jpg', 'jpeg', 'png', 'zip', 'rar'];
            if (in_array($file_type, $allowed_types)) {
                if (move_uploaded_file($file['tmp_name'], $file_path)) {
                    try {
                        $query = "INSERT INTO teacher_materials (teacher_id, subject_id, class_id, title, description, file_path, file_type) 
                                  VALUES (?, ?, ?, ?, ?, ?, ?)";
                        $stmt = $db->prepare($query);
                        $stmt->execute([$teacher['id'], $subject_id, $class_id, $title, $description, $file_path, $file_type]);
                        $message = "Material uploaded successfully!";
                    } catch (Exception $e) {
                        $error = "Database error: " . $e->getMessage();
                        // Delete uploaded file if database insert fails
                        if (file_exists($file_path)) {
                            unlink($file_path);
                        }
                    }
                } else {
                    $error = "Failed to upload file.";
                }
            } else {
                $error = "File type not allowed. Allowed types: " . implode(', ', $allowed_types);
            }
        }
    } else {
        $error = "Please select a file to upload.";
    }
}

// Handle material deletion
if (isset($_GET['delete'])) {
    $material_id = $_GET['delete'];
    try {
        // Get file path before deleting
        $query = "SELECT file_path FROM teacher_materials WHERE id = ? AND teacher_id = ?";
        $stmt = $db->prepare($query);
        $stmt->execute([$material_id, $teacher['id']]);
        $material = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($material) {
            // Delete file from server
            if (file_exists($material['file_path'])) {
                unlink($material['file_path']);
            }
            
            // Delete from database
            $delete = $db->prepare("DELETE FROM teacher_materials WHERE id = ?");
            $delete->execute([$material_id]);
            $message = "Material deleted successfully!";
        }
    } catch (Exception $e) {
        $error = "Error deleting material: " . $e->getMessage();
    }
}

// Get uploaded materials
$materials_query = "SELECT tm.*, s.subject_name, c.class_name, c.section
                    FROM teacher_materials tm
                    JOIN subjects s ON tm.subject_id = s.id
                    JOIN classes c ON tm.class_id = c.id
                    WHERE tm.teacher_id = :teacher_id
                    ORDER BY tm.uploaded_date DESC";
$materials_stmt = $db->prepare($materials_query);
$materials_stmt->bindParam(':teacher_id', $teacher['id']);
$materials_stmt->execute();
$materials = $materials_stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Upload Materials";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-upload me-2"></i>Upload Study Materials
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

    <!-- Upload Form -->
    <div class="card mb-4">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0">Upload New Material</h5>
        </div>
        <div class="card-body">
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="upload_material" value="1">
                
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Subject *</label>
                        <select name="subject_id" class="form-control" required>
                            <option value="">Select Subject</option>
                            <?php foreach ($subjects as $subject): ?>
                            <option value="<?php echo $subject['id']; ?>">
                                <?php echo $subject['subject_name']; ?> - <?php echo $subject['class_name'] . ' ' . $subject['section']; ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Class</label>
                        <select name="class_id" class="form-control" required>
                            <option value="">Select Class</option>
                            <?php 
                            $unique_classes = [];
                            foreach ($subjects as $subject) {
                                if (!isset($unique_classes[$subject['class_id']])) {
                                    $unique_classes[$subject['class_id']] = $subject['class_name'] . ' ' . $subject['section'];
                                }
                            }
                            foreach ($unique_classes as $class_id => $class_name): 
                            ?>
                            <option value="<?php echo $class_id; ?>"><?php echo $class_name; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div class="mb-3">
                    <label class="form-label">Title *</label>
                    <input type="text" name="title" class="form-control" required 
                           placeholder="e.g., Chapter 1 Notes, Lecture Slides, Assignment">
                </div>
                
                <div class="mb-3">
                    <label class="form-label">Description</label>
                    <textarea name="description" class="form-control" rows="3" 
                              placeholder="Brief description of the material"></textarea>
                </div>
                
                <div class="mb-3">
                    <label class="form-label">File *</label>
                    <input type="file" name="material_file" class="form-control" required 
                           accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.txt,.jpg,.jpeg,.png,.zip,.rar">
                    <small class="text-muted">
                        Max size: 20MB. Allowed: PDF, DOC, PPT, XLS, TXT, Images, ZIP, RAR
                    </small>
                </div>
                
                <button type="submit" class="btn btn-success">
                    <i class="fas fa-upload me-2"></i>Upload Material
                </button>
            </form>
        </div>
    </div>

    <!-- Uploaded Materials -->
    <div class="card">
        <div class="card-header bg-info text-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0">My Uploaded Materials</h5>
            <span class="badge bg-light text-dark">Total: <?php echo count($materials); ?></span>
        </div>
        <div class="card-body">
            <?php if (count($materials) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Title</th>
                                <th>Subject</th>
                                <th>Class</th>
                                <th>Type</th>
                                <th>Uploaded</th>
                                <th>Downloads</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($materials as $material): 
                                $file_icon = 'fa-file';
                                $file_color = 'text-secondary';
                                
                                switch($material['file_type']) {
                                    case 'pdf':
                                        $file_icon = 'fa-file-pdf';
                                        $file_color = 'text-danger';
                                        break;
                                    case 'doc':
                                    case 'docx':
                                        $file_icon = 'fa-file-word';
                                        $file_color = 'text-primary';
                                        break;
                                    case 'ppt':
                                    case 'pptx':
                                        $file_icon = 'fa-file-powerpoint';
                                        $file_color = 'text-warning';
                                        break;
                                    case 'xls':
                                    case 'xlsx':
                                        $file_icon = 'fa-file-excel';
                                        $file_color = 'text-success';
                                        break;
                                    case 'jpg':
                                    case 'jpeg':
                                    case 'png':
                                        $file_icon = 'fa-file-image';
                                        $file_color = 'text-info';
                                        break;
                                    case 'zip':
                                    case 'rar':
                                        $file_icon = 'fa-file-archive';
                                        $file_color = 'text-secondary';
                                        break;
                                }
                            ?>
                            <tr>
                                <td>
                                    <i class="fas <?php echo $file_icon . ' ' . $file_color; ?> me-2"></i>
                                    <strong><?php echo $material['title']; ?></strong>
                                    <br><small><?php echo substr($material['description'], 0, 50); ?>...</small>
                                </td>
                                <td><?php echo $material['subject_name']; ?></td>
                                <td><?php echo $material['class_name'] . ' ' . $material['section']; ?></td>
                                <td><?php echo strtoupper($material['file_type']); ?></td>
                                <td><?php echo date('M d, Y', strtotime($material['uploaded_date'])); ?></td>
                                <td>
                                    <span class="badge bg-info">0</span>
                                </td>
                                <td>
                                    <a href="<?php echo $material['file_path']; ?>" class="btn btn-sm btn-success" download>
                                        <i class="fas fa-download"></i>
                                    </a>
                                    <a href="?delete=<?php echo $material['id']; ?>" class="btn btn-sm btn-danger" 
                                       onclick="return confirm('Delete this material?')">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-muted text-center py-4">No materials uploaded yet.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>