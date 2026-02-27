<?php
require_once '../config/database.php';
require_once '../includes/header.php';
require_once '../includes/functions.php';

checkRole(['student']);

$database = new Database();
$db = $database->getConnection();

// Get student information
$user_id = $_SESSION['user_id'];
$query = "SELECT s.* FROM students s WHERE s.user_id = :user_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$student = $stmt->fetch(PDO::FETCH_ASSOC);

// Get filter parameters
$subject_filter = isset($_GET['subject']) ? $_GET['subject'] : '';
$type_filter = isset($_GET['type']) ? $_GET['type'] : '';

// Get all subjects for filter
$query = "SELECT DISTINCT sub.id, sub.subject_name, sub.subject_code
          FROM student_subjects ss
          JOIN subjects sub ON ss.subject_id = sub.id
          WHERE ss.student_id = :student_id
          ORDER BY sub.subject_name";
$stmt = $db->prepare($query);
$stmt->bindParam(':student_id', $student['id']);
$stmt->execute();
$subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get study materials
$query = "SELECT sm.*, sub.subject_name, sub.subject_code,
          c.class_name, u.full_name as uploaded_by_name
          FROM study_materials sm
          JOIN subjects sub ON sm.subject_id = sub.id
          LEFT JOIN classes c ON sm.class_id = c.id
          LEFT JOIN users u ON sm.uploaded_by = u.id
          WHERE sm.class_id IN (
              SELECT DISTINCT sub.class_id 
              FROM student_subjects ss
              JOIN subjects sub ON ss.subject_id = sub.id
              WHERE ss.student_id = :student_id
          )";

if (!empty($subject_filter)) {
    $query .= " AND sm.subject_id = :subject_id";
}

$query .= " ORDER BY sm.uploaded_date DESC";

$stmt = $db->prepare($query);
$stmt->bindParam(':student_id', $student['id']);
if (!empty($subject_filter)) {
    $stmt->bindParam(':subject_id', $subject_filter);
}
$stmt->execute();
$materials = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Group materials by subject
$grouped_materials = [];
foreach ($materials as $material) {
    $subject = $material['subject_name'];
    if (!isset($grouped_materials[$subject])) {
        $grouped_materials[$subject] = [];
    }
    $grouped_materials[$subject][] = $material;
}

// Get file type statistics
$file_types = [];
foreach ($materials as $material) {
    $ext = strtoupper(pathinfo($material['file_path'], PATHINFO_EXTENSION));
    if (!isset($file_types[$ext])) {
        $file_types[$ext] = 0;
    }
    $file_types[$ext]++;
}

$page_title = "Study Materials";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-download me-2"></i>Study Materials
        </h2>
        <div class="user-info">
            <span>Welcome, <?php echo $_SESSION['full_name']; ?></span>
            <div class="avatar">
                <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
            </div>
        </div>
    </div>

    <!-- Statistics Cards -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card stat-card bg-primary text-white">
                <div class="card-body">
                    <div class="stat-title">Total Materials</div>
                    <div class="stat-value"><?php echo count($materials); ?></div>
                    <i class="fas fa-file stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-success text-white">
                <div class="card-body">
                    <div class="stat-title">Subjects</div>
                    <div class="stat-value"><?php echo count($grouped_materials); ?></div>
                    <i class="fas fa-book stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-info text-white">
                <div class="card-body">
                    <div class="stat-title">Recent Uploads</div>
                    <div class="stat-value">
                        <?php 
                        $recent = array_filter($materials, function($m) {
                            return strtotime($m['uploaded_date']) > strtotime('-7 days');
                        });
                        echo count($recent);
                        ?>
                    </div>
                    <i class="fas fa-clock stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card bg-warning text-white">
                <div class="card-body">
                    <div class="stat-title">File Types</div>
                    <div class="stat-value"><?php echo count($file_types); ?></div>
                    <i class="fas fa-file-alt stat-icon"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="card mb-4">
        <div class="card-body">
            <form method="GET" class="row">
                <div class="col-md-4">
                    <label class="form-label">Filter by Subject</label>
                    <select name="subject" class="form-control" onchange="this.form.submit()">
                        <option value="">All Subjects</option>
                        <?php foreach ($subjects as $subject): ?>
                        <option value="<?php echo $subject['id']; ?>" 
                                <?php echo $subject_filter == $subject['id'] ? 'selected' : ''; ?>>
                            <?php echo $subject['subject_name']; ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Search</label>
                    <input type="text" name="search" class="form-control" placeholder="Search materials..." 
                           value="<?php echo isset($_GET['search']) ? htmlspecialchars($_GET['search']) : ''; ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">&nbsp;</label>
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="fas fa-search me-2"></i>Apply Filters
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- File Type Legend -->
    <div class="card mb-4">
        <div class="card-body">
            <h6 class="mb-3">File Types Legend:</h6>
            <div class="d-flex flex-wrap gap-3">
                <span><i class="fas fa-file-pdf text-danger me-2"></i>PDF</span>
                <span><i class="fas fa-file-word text-primary me-2"></i>DOC/DOCX</span>
                <span><i class="fas fa-file-powerpoint text-warning me-2"></i>PPT/PPTX</span>
                <span><i class="fas fa-file-excel text-success me-2"></i>XLS/XLSX</span>
                <span><i class="fas fa-file-image text-info me-2"></i>Image</span>
                <span><i class="fas fa-file-archive text-secondary me-2"></i>ZIP/RAR</span>
                <span><i class="fas fa-file text-muted me-2"></i>Other</span>
            </div>
        </div>
    </div>

    <!-- Materials by Subject -->
    <?php if (count($materials) > 0): ?>
        <?php foreach ($grouped_materials as $subject_name => $subject_materials): ?>
        <div class="card mb-4">
            <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
                <h5 class="mb-0">
                    <i class="fas fa-book me-2"></i><?php echo $subject_name; ?>
                </h5>
                <span class="badge bg-light text-dark"><?php echo count($subject_materials); ?> materials</span>
            </div>
            <div class="card-body">
                <div class="row">
                    <?php foreach ($subject_materials as $material): 
                        $file_ext = strtoupper(pathinfo($material['file_path'], PATHINFO_EXTENSION));
                        $file_icon = 'fa-file';
                        $file_color = 'text-muted';
                        
                        // Set icon based on file type
                        switch(strtolower($file_ext)) {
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
                    <div class="col-md-6 mb-3">
                        <div class="material-card card h-100">
                            <div class="card-body">
                                <div class="d-flex">
                                    <div class="material-icon me-3">
                                        <i class="fas <?php echo $file_icon; ?> fa-3x <?php echo $file_color; ?>"></i>
                                    </div>
                                    <div class="material-info flex-grow-1">
                                        <h6 class="mb-1"><?php echo $material['title']; ?></h6>
                                        <p class="text-muted small mb-2">
                                            <?php echo substr($material['description'], 0, 100) . '...'; ?>
                                        </p>
                                        <div class="material-meta small">
                                            <span class="me-3">
                                                <i class="fas fa-calendar me-1"></i>
                                                <?php echo date('M d, Y', strtotime($material['uploaded_date'])); ?>
                                            </span>
                                            <span class="me-3">
                                                <i class="fas fa-user me-1"></i>
                                                <?php echo $material['uploaded_by_name'] ?? 'Teacher'; ?>
                                            </span>
                                            <span>
                                                <i class="fas fa-file me-1"></i>
                                                <?php echo $file_ext; ?>
                                            </span>
                                        </div>
                                    </div>
                                    <div class="material-actions">
                                        <a href="<?php echo $material['file_path']; ?>" class="btn btn-sm btn-success" download>
                                            <i class="fas fa-download"></i>
                                        </a>
                                        <button class="btn btn-sm btn-info" onclick="previewMaterial(<?php echo $material['id']; ?>)">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    <?php else: ?>
        <div class="alert alert-info">
            <i class="fas fa-info-circle me-2"></i>
            No study materials available for your enrolled subjects.
        </div>
    <?php endif; ?>

    <!-- Recent Uploads Timeline -->
    <?php if (count($recent) > 0): ?>
    <div class="card mt-4">
        <div class="card-header bg-info text-white">
            <h5 class="mb-0">Recent Uploads (Last 7 Days)</h5>
        </div>
        <div class="card-body">
            <div class="timeline">
                <?php foreach (array_slice($recent, 0, 5) as $material): ?>
                <div class="timeline-item">
                    <div class="timeline-date">
                        <?php echo date('M d', strtotime($material['uploaded_date'])); ?>
                    </div>
                    <div class="timeline-content">
                        <strong><?php echo $material['title']; ?></strong>
                        <br>
                        <small class="text-muted">
                            <?php echo $material['subject_name']; ?> - 
                            Uploaded by <?php echo $material['uploaded_by_name'] ?? 'Teacher'; ?>
                        </small>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- Preview Modal -->
<div class="modal fade" id="previewModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Material Preview</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="previewContent">
                <div class="text-center">
                    <i class="fas fa-spinner fa-spin fa-3x"></i>
                    <p>Loading preview...</p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <a href="#" id="downloadBtn" class="btn btn-success">
                    <i class="fas fa-download me-2"></i>Download
                </a>
            </div>
        </div>
    </div>
</div>

<script>
function previewMaterial(id) {
    const modal = new bootstrap.Modal(document.getElementById('previewModal'));
    const previewContent = document.getElementById('previewContent');
    const downloadBtn = document.getElementById('downloadBtn');
    
    // Show loading
    previewContent.innerHTML = '<div class="text-center"><i class="fas fa-spinner fa-spin fa-3x"></i><p>Loading preview...</p></div>';
    
    // Fetch material details
    fetch('get_material.php?id=' + id)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const fileExt = data.file_path.split('.').pop().toLowerCase();
                let previewHtml = '';
                
                // Show appropriate preview based on file type
                if (['jpg', 'jpeg', 'png', 'gif'].includes(fileExt)) {
                    previewHtml = `<img src="${data.file_path}" class="img-fluid" alt="${data.title}">`;
                } else if (fileExt === 'pdf') {
                    previewHtml = `<embed src="${data.file_path}" type="application/pdf" width="100%" height="500px">`;
                } else {
                    previewHtml = `
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            Preview not available for this file type. Click download to view.
                        </div>
                        <div class="text-center">
                            <i class="fas fa-file fa-5x text-muted"></i>
                            <h5 class="mt-3">${data.title}</h5>
                            <p class="text-muted">${data.description}</p>
                        </div>
                    `;
                }
                
                previewContent.innerHTML = previewHtml;
                downloadBtn.href = data.file_path;
            } else {
                previewContent.innerHTML = '<div class="alert alert-danger">Failed to load material.</div>';
            }
        })
        .catch(error => {
            previewContent.innerHTML = '<div class="alert alert-danger">Error loading preview.</div>';
        });
    
    modal.show();
}

// Search functionality
document.querySelector('input[name="search"]').addEventListener('keyup', function() {
    const searchTerm = this.value.toLowerCase();
    const materialCards = document.querySelectorAll('.material-card');
    
    materialCards.forEach(card => {
        const title = card.querySelector('h6').textContent.toLowerCase();
        const description = card.querySelector('p').textContent.toLowerCase();
        
        if (title.includes(searchTerm) || description.includes(searchTerm)) {
            card.closest('.col-md-6').style.display = 'block';
        } else {
            card.closest('.col-md-6').style.display = 'none';
        }
    });
});
</script>

<style>
.stat-card {
    transition: all 0.3s;
    border: none;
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

.material-card {
    transition: all 0.3s;
    border: 1px solid #e0e0e0;
}

.material-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 25px rgba(0,0,0,0.1);
    border-color: var(--primary-color);
}

.material-icon {
    width: 50px;
    text-align: center;
}

.material-info h6 {
    color: #333;
    margin-bottom: 5px;
}

.material-meta {
    color: #666;
}

.material-actions {
    display: flex;
    gap: 5px;
    align-items: center;
}

.timeline {
    position: relative;
    padding-left: 30px;
}

.timeline::before {
    content: '';
    position: absolute;
    left: 10px;
    top: 0;
    bottom: 0;
    width: 2px;
    background: var(--primary-color);
    opacity: 0.3;
}

.timeline-item {
    position: relative;
    margin-bottom: 20px;
    padding-left: 20px;
}

.timeline-item::before {
    content: '';
    position: absolute;
    left: -6px;
    top: 5px;
    width: 12px;
    height: 12px;
    border-radius: 50%;
    background: var(--primary-color);
    border: 2px solid white;
}

.timeline-date {
    font-size: 12px;
    color: #666;
    margin-bottom: 3px;
}

.timeline-content {
    background: #f8f9fc;
    padding: 10px;
    border-radius: 8px;
    border-left: 3px solid var(--primary-color);
}

.badge {
    padding: 5px 10px;
    font-size: 12px;
}

@media (max-width: 768px) {
    .material-actions {
        flex-direction: column;
    }
    
    .material-actions .btn {
        width: 100%;
    }
}
</style>

<?php require_once '../includes/footer.php'; ?>