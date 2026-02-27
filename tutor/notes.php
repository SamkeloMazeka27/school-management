<?php
require_once '../config/database.php';
require_once '../includes/header.php';
require_once '../includes/functions.php';

checkRole(['tutor']);

$database = new Database();
$db = $database->getConnection();

// Get tutor information
$user_id = $_SESSION['user_id'];
$query = "SELECT t.*, u.full_name, s.subject_name
          FROM tutors t 
          JOIN users u ON t.user_id = u.id 
          LEFT JOIN subjects s ON t.subject_id = s.id
          WHERE t.user_id = :user_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$tutor = $stmt->fetch(PDO::FETCH_ASSOC);

// Get all students for this tutor
$students_query = "SELECT s.id, s.student_id, u.full_name 
                   FROM tutor_assignments ta
                   JOIN students s ON ta.student_id = s.id
                   JOIN users u ON s.user_id = u.id
                   WHERE ta.tutor_id = :tutor_id AND ta.status = 'Active'
                   ORDER BY u.full_name";
$students_stmt = $db->prepare($students_query);
$students_stmt->bindParam(':tutor_id', $tutor['id']);
$students_stmt->execute();
$students = $students_stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle note upload
$message = '';
$error = '';

// Create upload directory if it doesn't exist
$upload_dir = '../uploads/tutor_notes/';
if (!file_exists($upload_dir)) {
    mkdir($upload_dir, 0777, true);
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_note'])) {
    $student_id = $_POST['student_id'] ?: null;
    $title = $_POST['title'];
    $content = $_POST['content'];
    
    // Handle file upload if any
    $file_path = null;
    
    if (isset($_FILES['note_file']) && $_FILES['note_file']['error'] == 0) {
        $file = $_FILES['note_file'];
        $file_name = time() . '_' . preg_replace("/[^a-zA-Z0-9.]/", "_", $file['name']);
        $file_path = $upload_dir . $file_name;
        $file_size = $file['size'];
        
        // Check file size (max 5MB)
        if ($file_size > 5 * 1024 * 1024) {
            $error = "File size too large. Maximum size is 5MB.";
        } else {
            // Allowed file types
            $allowed_types = ['pdf', 'doc', 'docx', 'txt', 'jpg', 'jpeg', 'png'];
            $file_type = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            
            if (in_array($file_type, $allowed_types)) {
                if (!move_uploaded_file($file['tmp_name'], $file_path)) {
                    $error = "Failed to upload file.";
                    $file_path = null;
                }
            } else {
                $error = "File type not allowed. Allowed types: " . implode(', ', $allowed_types);
                $file_path = null;
            }
        }
    }
    
    if (empty($error)) {
        try {
            $query = "INSERT INTO teacher_notes (teacher_id, student_id, title, content, file_path, created_at) 
                      VALUES (:teacher_id, :student_id, :title, :content, :file_path, NOW())";
            $stmt = $db->prepare($query);
            $stmt->bindParam(':teacher_id', $tutor['id']);
            $stmt->bindParam(':student_id', $student_id);
            $stmt->bindParam(':title', $title);
            $stmt->bindParam(':content', $content);
            $stmt->bindParam(':file_path', $file_path);
            $stmt->execute();
            
            $message = "Note added successfully!";
        } catch (Exception $e) {
            $error = "Error saving note: " . $e->getMessage();
            // Delete uploaded file if database insert fails
            if ($file_path && file_exists($file_path)) {
                unlink($file_path);
            }
        }
    }
}

// Handle note deletion
if (isset($_GET['delete'])) {
    $note_id = $_GET['delete'];
    try {
        // Get file path before deleting
        $query = "SELECT file_path FROM teacher_notes WHERE id = ? AND teacher_id = ?";
        $stmt = $db->prepare($query);
        $stmt->execute([$note_id, $tutor['id']]);
        $note = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($note) {
            // Delete file if exists
            if ($note['file_path'] && file_exists($note['file_path'])) {
                unlink($note['file_path']);
            }
            
            // Delete from database
            $delete = $db->prepare("DELETE FROM teacher_notes WHERE id = ?");
            $delete->execute([$note_id]);
            $message = "Note deleted successfully!";
        }
    } catch (Exception $e) {
        $error = "Error deleting note: " . $e->getMessage();
    }
}

// Get all notes
$notes_query = "SELECT n.*, u.full_name as student_name, s.student_id
                FROM teacher_notes n
                LEFT JOIN students s ON n.student_id = s.id
                LEFT JOIN users u ON s.user_id = u.id
                WHERE n.teacher_id = :teacher_id
                ORDER BY n.created_at DESC";
$notes_stmt = $db->prepare($notes_query);
$notes_stmt->bindParam(':teacher_id', $tutor['id']);
$notes_stmt->execute();
$notes = $notes_stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Study Notes";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">
            <i class="fas fa-sticky-note me-2"></i>Study Notes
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

    <!-- Add Note Button -->
    <div class="mb-3">
        <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addNoteModal">
            <i class="fas fa-plus-circle me-2"></i>Add New Note
        </button>
    </div>

    <!-- Notes List -->
    <div class="card">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0">My Notes</h5>
        </div>
        <div class="card-body">
            <?php if (count($notes) > 0): ?>
                <div class="row">
                    <?php foreach ($notes as $note): ?>
                    <div class="col-md-6 mb-4">
                        <div class="card h-100 note-card">
                            <div class="card-header bg-info text-white d-flex justify-content-between align-items-center">
                                <h6 class="mb-0"><?php echo $note['title']; ?></h6>
                                <small><?php echo date('M d, Y', strtotime($note['created_at'])); ?></small>
                            </div>
                            <div class="card-body">
                                <?php if ($note['student_name']): ?>
                                    <p class="mb-2">
                                        <strong>Student:</strong> 
                                        <a href="student_profile.php?student_id=<?php echo $note['student_id']; ?>">
                                            <?php echo $note['student_name']; ?> (<?php echo $note['student_id']; ?>)
                                        </a>
                                    </p>
                                <?php else: ?>
                                    <p class="mb-2"><em>General note (all students)</em></p>
                                <?php endif; ?>
                                
                                <p class="card-text"><?php echo nl2br($note['content']); ?></p>
                                
                                <?php if ($note['file_path']): ?>
                                    <a href="<?php echo $note['file_path']; ?>" class="btn btn-sm btn-success" download>
                                        <i class="fas fa-download me-1"></i>Download Attachment
                                    </a>
                                <?php endif; ?>
                            </div>
                            <div class="card-footer bg-white">
                                <button class="btn btn-sm btn-info" onclick="viewNote(<?php echo $note['id']; ?>)">
                                    <i class="fas fa-eye"></i> View
                                </button>
                                <a href="?delete=<?php echo $note['id']; ?>" class="btn btn-sm btn-danger" 
                                   onclick="return confirm('Delete this note?')">
                                    <i class="fas fa-trash"></i> Delete
                                </a>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="text-muted text-center py-4">No notes added yet.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Add Note Modal -->
<div class="modal fade" id="addNoteModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add New Note</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" enctype="multipart/form-data">
                <div class="modal-body">
                    <input type="hidden" name="add_note" value="1">
                    
                    <div class="mb-3">
                        <label class="form-label">Student (Optional)</label>
                        <select name="student_id" class="form-control">
                            <option value="">All Students (General Note)</option>
                            <?php foreach ($students as $student): ?>
                            <option value="<?php echo $student['id']; ?>">
                                <?php echo $student['full_name']; ?> (<?php echo $student['student_id']; ?>)
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted">Leave empty for general notes available to all students</small>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Title *</label>
                        <input type="text" class="form-control" name="title" required 
                               placeholder="e.g., Algebra Tips, Essay Structure">
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Content *</label>
                        <textarea class="form-control" name="content" rows="5" required 
                                  placeholder="Write your notes here..."></textarea>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Attachment (Optional)</label>
                        <input type="file" class="form-control" name="note_file" 
                               accept=".pdf,.doc,.docx,.txt,.jpg,.jpeg,.png">
                        <small class="text-muted">Max size: 5MB. Allowed: PDF, DOC, TXT, Images</small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Note</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- View Note Modal -->
<div class="modal fade" id="viewNoteModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Note Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="noteDetails">
                Loading...
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
function viewNote(id) {
    fetch('get_note.php?id=' + id)
        .then(response => response.json())
        .then(data => {
            let html = `
                <p><strong>Title:</strong> ${data.title}</p>
                <p><strong>Date:</strong> ${data.created_at}</p>
                <p><strong>Student:</strong> ${data.student_name || 'All students'}</p>
                <p><strong>Content:</strong></p>
                <div class="p-3 bg-light rounded">${data.content.replace(/\n/g, '<br>')}</div>
            `;
            if (data.file_path) {
                html += `<p class="mt-3"><a href="${data.file_path}" class="btn btn-sm btn-success" download>Download Attachment</a></p>`;
            }
            document.getElementById('noteDetails').innerHTML = html;
            new bootstrap.Modal(document.getElementById('viewNoteModal')).show();
        });
}
</script>

<style>
.note-card {
    transition: all 0.3s;
    border: none;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
}

.note-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 10px 25px rgba(0,0,0,0.1);
}

.note-card .card-header {
    border-radius: 15px 15px 0 0 !important;
}
</style>

<?php require_once '../includes/footer.php'; ?>