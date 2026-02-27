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

// Get classes for this teacher
$classes_query = "SELECT DISTINCT c.id, c.class_name, c.section 
                  FROM classes c
                  JOIN subjects s ON c.id = s.class_id
                  WHERE s.teacher_id = :teacher_id
                  ORDER BY c.class_name, c.section";
$classes_stmt = $db->prepare($classes_query);
$classes_stmt->bindParam(':teacher_id', $teacher['id']);
$classes_stmt->execute();
$classes = $classes_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get subjects for this teacher
$subjects_query = "SELECT id, subject_name, subject_code FROM subjects WHERE teacher_id = :teacher_id ORDER BY subject_name";
$subjects_stmt = $db->prepare($subjects_query);
$subjects_stmt->bindParam(':teacher_id', $teacher['id']);
$subjects_stmt->execute();
$subjects = $subjects_stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle file upload
$message = '';
$error = '';

// Create upload directory if it doesn't exist
$upload_dir = '../uploads/study_materials/';
if (!file_exists($upload_dir)) {
    mkdir($upload_dir, 0777, true);
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['upload_material'])) {
    $title = $_POST['title'];
    $description = $_POST['description'];
    $class_id = $_POST['class_id'] ?: null;
    $subject_id = $_POST['subject_id'] ?: null;
    
    // Handle file upload
    if (isset($_FILES['material_file']) && $_FILES['material_file']['error'] == 0) {
        $file = $_FILES['material_file'];
        $file_name = time() . '_' . preg_replace("/[^a-zA-Z0-9.]/", "_", $file['name']);
        $file_path = $upload_dir . $file_name;
        $file_type = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $file_size = $file['size'];
        
        // Check file size (max 10MB)
        if ($file_size > 10 * 1024 * 1024) {
            $error = "File size too large. Maximum size is 10MB.";
        } else {
            // Allowed file types
            $allowed_types = ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'txt', 'jpg', 'jpeg', 'png', 'zip'];
            if (in_array($file_type, $allowed_types)) {
                if (move_uploaded_file($file['tmp_name'], $file_path)) {
                    try {
                        $query = "INSERT INTO study_materials (title, description, file_path, file_type, class_id, subject_id, uploaded_by) 
                                  VALUES (?, ?, ?, ?, ?, ?, ?)";
                        $stmt = $db->prepare($query);
                        $stmt->execute([$title, $description, $file_path, $file_type, $class_id, $subject_id, $user_id]);
                        $message = "Material uploaded successfully!";
                    } catch (Exception $e) {
                        $error = "Database error: " . $e->getMessage();
                        // Delete uploaded file if database insert fails
                        unlink($file_path);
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
        $query = "SELECT file_path FROM study_materials WHERE id = ? AND uploaded_by = ?";
        $stmt = $db->prepare($query);
        $stmt->execute([$material_id, $user_id]);
        $material = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($material) {
            // Delete file from server
            if (file_exists($material['file_path'])) {
                unlink($material['file_path']);
            }
            
            // Delete from database
            $delete = $db->prepare("DELETE FROM study_materials WHERE id = ?");
            $delete->execute([$material_id]);
            $message = "Material deleted successfully!";
        }
    } catch (Exception $e) {
        $error = "Error deleting material: " . $e->getMessage();
    }
}

// Get uploaded materials
$materials_query = "SELECT sm.*, c.class_name, c.section, sub.subject_name
                    FROM study_materials sm
                    LEFT JOIN classes c ON sm.class_id = c.id
                    LEFT JOIN subjects sub ON sm.subject_id = sub.id
                    WHERE sm.uploaded_by = :user_id
                    ORDER BY sm.uploaded_date DESC";
$materials_stmt = $db->prepare($materials_query);
$materials_stmt->bindParam(':user_id', $user_id);
$materials_stmt->execute();
$materials = $materials_stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Study Materials";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-upload me-2"></i>Study Materials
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
                        <label class="form-label">Title *</label>
                        <input type="text" class="form-control" name="title" required 
                               placeholder="e.g., Chapter 1 Notes, Lecture Slides">
                    </div>
                    
                    <div class="col-md-6 mb-3">
                        <label class="form-label">File *</label>
                        <input type="file" class="form-control" name="material_file" required 
                               accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.txt,.jpg,.jpeg,.png,.zip">
                        <small class="text-muted">Max size: 10MB. Allowed: PDF, DOC, PPT, XLS, TXT, Images, ZIP</small>
                    </div>
                </div>
                
                <div class="mb-3">
                    <label class="form-label">Description</label>
                    <textarea class="form-control" name="description" rows="3" 
                              placeholder="Brief description of the material"></textarea>
                </div>
                
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Class (Optional)</label>
                        <select class="form-control" name="class_id">
                            <option value="">All Classes</option>
                            <?php foreach ($classes as $class): ?>
                            <option value="<?php echo $class['id']; ?>">
                                <?php echo $class['class_name'] . ' ' . $class['section']; ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Subject (Optional)</label>
                        <select class="form-control" name="subject_id">
                            <option value="">All Subjects</option>
                            <?php foreach ($subjects as $subject): ?>
                            <option value="<?php echo $subject['id']; ?>">
                                <?php echo $subject['subject_name']; ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <button type="submit" class="btn btn-success">
                    <i class="fas fa-upload me-2"></i>Upload Material
                </button>
            </form>
        </div>
    </div>

    <!-- Materials List -->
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
                                <th>Description</th>
                                <th>Class/Subject</th>
                                <th>File Type</th>
                                <th>Uploaded</th>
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
                                    case 'gif':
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
                                <td><strong><?php echo $material['title']; ?></strong></td>
                                <td><?php echo substr($material['description'], 0, 50) . '...'; ?></td>
                                <td>
                                    <?php if ($material['class_name']): ?>
                                        <span class="badge bg-info"><?php echo $material['class_name'] . ' ' . $material['section']; ?></span>
                                    <?php endif; ?>
                                    <?php if ($material['subject_name']): ?>
                                        <span class="badge bg-success"><?php echo $material['subject_name']; ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <i class="fas <?php echo $file_icon . ' ' . $file_color; ?> me-2"></i>
                                    <?php echo strtoupper($material['file_type']); ?>
                                </td>
                                <td><?php echo date('M d, Y', strtotime($material['uploaded_date'])); ?></td>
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