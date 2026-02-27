<?php
require_once '../config/database.php';
require_once '../includes/header.php';

checkRole(['admin']);

$database = new Database();
$db = $database->getConnection();

$message = '';
$error = '';

// Handle CRUD Operations
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add':
                // Get and validate form data
                $username = trim($_POST['username'] ?? '');
                $password = md5($_POST['password'] ?? '');
                $email = trim($_POST['email'] ?? '');
                $full_name = trim($_POST['full_name'] ?? '');
                $student_id = trim($_POST['student_id'] ?? '');
                $class_id = !empty($_POST['class_id']) ? $_POST['class_id'] : null;
                $parent_id = !empty($_POST['parent_id']) ? $_POST['parent_id'] : null;
                $admission_date = $_POST['admission_date'] ?? date('Y-m-d');
                $address = trim($_POST['address'] ?? '');
                $phone = trim($_POST['phone'] ?? '');
                $date_of_birth = $_POST['date_of_birth'] ?? null;
                $gender = $_POST['gender'] ?? '';
                $status = isset($_POST['status']) ? 1 : 0;

                try {
                    $db->beginTransaction();

                    // Check if username exists
                    $check = $db->prepare("SELECT id FROM users WHERE username = ?");
                    $check->execute([$username]);
                    if ($check->rowCount() > 0) {
                        throw new Exception("Username already exists!");
                    }

                    // Check if email exists
                    $check = $db->prepare("SELECT id FROM users WHERE email = ?");
                    $check->execute([$email]);
                    if ($check->rowCount() > 0) {
                        throw new Exception("Email already exists!");
                    }

                    // Insert into users table
                    $query = "INSERT INTO users (username, password, email, full_name, role, status) 
                              VALUES (:username, :password, :email, :full_name, 'student', :status)";
                    $stmt = $db->prepare($query);
                    $stmt->bindParam(':username', $username);
                    $stmt->bindParam(':password', $password);
                    $stmt->bindParam(':email', $email);
                    $stmt->bindParam(':full_name', $full_name);
                    $stmt->bindParam(':status', $status);
                    $stmt->execute();
                    
                    $user_id = $db->lastInsertId();

                    // Insert into students table
                    $query = "INSERT INTO students (user_id, student_id, class_id, parent_id, admission_date, 
                              address, phone, date_of_birth, gender) 
                              VALUES (:user_id, :student_id, :class_id, :parent_id, :admission_date, 
                              :address, :phone, :date_of_birth, :gender)";
                    $stmt = $db->prepare($query);
                    $stmt->bindParam(':user_id', $user_id);
                    $stmt->bindParam(':student_id', $student_id);
                    $stmt->bindParam(':class_id', $class_id);
                    $stmt->bindParam(':parent_id', $parent_id);
                    $stmt->bindParam(':admission_date', $admission_date);
                    $stmt->bindParam(':address', $address);
                    $stmt->bindParam(':phone', $phone);
                    $stmt->bindParam(':date_of_birth', $date_of_birth);
                    $stmt->bindParam(':gender', $gender);
                    $stmt->execute();

                    $db->commit();
                    $message = "Student added successfully!";
                } catch (Exception $e) {
                    $db->rollBack();
                    $error = "Error adding student: " . $e->getMessage();
                }
                break;

            case 'edit':
                $id = $_POST['id'] ?? '';
                $full_name = trim($_POST['full_name'] ?? '');
                $email = trim($_POST['email'] ?? '');
                $class_id = !empty($_POST['class_id']) ? $_POST['class_id'] : null;
                $parent_id = !empty($_POST['parent_id']) ? $_POST['parent_id'] : null;
                $address = trim($_POST['address'] ?? '');
                $phone = trim($_POST['phone'] ?? '');
                $status = isset($_POST['status']) ? 1 : 0;
                
                try {
                    $db->beginTransaction();

                    // Get user_id
                    $query = "SELECT user_id FROM students WHERE id = :id";
                    $stmt = $db->prepare($query);
                    $stmt->bindParam(':id', $id);
                    $stmt->execute();
                    $student = $stmt->fetch(PDO::FETCH_ASSOC);
                    $user_id = $student['user_id'];

                    // Update users table
                    $query = "UPDATE users SET full_name = :full_name, email = :email, status = :status 
                              WHERE id = :user_id";
                    $stmt = $db->prepare($query);
                    $stmt->bindParam(':full_name', $full_name);
                    $stmt->bindParam(':email', $email);
                    $stmt->bindParam(':status', $status);
                    $stmt->bindParam(':user_id', $user_id);
                    $stmt->execute();

                    // Update students table
                    $query = "UPDATE students SET class_id = :class_id, parent_id = :parent_id, 
                              address = :address, phone = :phone WHERE id = :id";
                    $stmt = $db->prepare($query);
                    $stmt->bindParam(':class_id', $class_id);
                    $stmt->bindParam(':parent_id', $parent_id);
                    $stmt->bindParam(':address', $address);
                    $stmt->bindParam(':phone', $phone);
                    $stmt->bindParam(':id', $id);
                    $stmt->execute();

                    $db->commit();
                    $message = "Student updated successfully!";
                } catch (Exception $e) {
                    $db->rollBack();
                    $error = "Error updating student: " . $e->getMessage();
                }
                break;

            case 'delete':
                $id = $_POST['id'] ?? '';
                try {
                    // Get user_id first
                    $query = "SELECT user_id FROM students WHERE id = :id";
                    $stmt = $db->prepare($query);
                    $stmt->bindParam(':id', $id);
                    $stmt->execute();
                    $student = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($student) {
                        // Delete from users table (will cascade to students)
                        $query = "DELETE FROM users WHERE id = :user_id";
                        $stmt = $db->prepare($query);
                        $stmt->bindParam(':user_id', $student['user_id']);
                        $stmt->execute();
                        $message = "Student deleted successfully!";
                    }
                } catch (Exception $e) {
                    $error = "Error deleting student: " . $e->getMessage();
                }
                break;

            case 'bulk_delete':
                $ids = $_POST['ids'] ?? [];
                if (!empty($ids)) {
                    try {
                        $db->beginTransaction();
                        foreach ($ids as $id) {
                            $query = "SELECT user_id FROM students WHERE id = :id";
                            $stmt = $db->prepare($query);
                            $stmt->bindParam(':id', $id);
                            $stmt->execute();
                            $student = $stmt->fetch(PDO::FETCH_ASSOC);
                            
                            if ($student) {
                                $query = "DELETE FROM users WHERE id = :user_id";
                                $stmt = $db->prepare($query);
                                $stmt->bindParam(':user_id', $student['user_id']);
                                $stmt->execute();
                            }
                        }
                        $db->commit();
                        $message = "Selected students deleted successfully!";
                    } catch (Exception $e) {
                        $db->rollBack();
                        $error = "Error deleting students: " . $e->getMessage();
                    }
                }
                break;

            case 'toggle_status':
                $id = $_POST['id'] ?? '';
                $status = $_POST['status'] ?? 0;
                try {
                    $query = "SELECT user_id FROM students WHERE id = :id";
                    $stmt = $db->prepare($query);
                    $stmt->bindParam(':id', $id);
                    $stmt->execute();
                    $student = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($student) {
                        $query = "UPDATE users SET status = :status WHERE id = :user_id";
                        $stmt = $db->prepare($query);
                        $stmt->bindParam(':status', $status);
                        $stmt->bindParam(':user_id', $student['user_id']);
                        $stmt->execute();
                        echo json_encode(['success' => true]);
                        exit;
                    }
                } catch (Exception $e) {
                    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
                    exit;
                }
                break;
        }
    }
}

// Get all students with their details
$query = "SELECT s.*, u.full_name, u.email, u.username, u.status,
          c.class_name, c.section, p.full_name as parent_name 
          FROM students s 
          JOIN users u ON s.user_id = u.id 
          LEFT JOIN classes c ON s.class_id = c.id 
          LEFT JOIN parents pa ON s.parent_id = pa.id 
          LEFT JOIN users p ON pa.user_id = p.id 
          ORDER BY s.id DESC";
$stmt = $db->prepare($query);
$stmt->execute();
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get classes for dropdown
$query = "SELECT * FROM classes ORDER BY class_name, section";
$stmt = $db->prepare($query);
$stmt->execute();
$classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get parents for dropdown
$query = "SELECT p.*, u.full_name FROM parents p JOIN users u ON p.user_id = u.id ORDER BY u.full_name";
$stmt = $db->prepare($query);
$stmt->execute();
$parents = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Manage Students";
?>

<?php require_once '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-nav">
        <h2 class="page-title">Manage Students</h2>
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

    <!-- Action Buttons -->
    <div class="row mb-3">
        <div class="col-md-6">
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addStudentModal">
                <i class="fas fa-plus-circle me-2"></i>Add New Student
            </button>
            <button type="button" class="btn btn-secondary" id="bulkDeleteBtn" style="display:none;">
                <i class="fas fa-trash me-2"></i>Delete Selected
            </button>
        </div>
        <div class="col-md-6">
            <div class="search-box">
                <i class="fas fa-search"></i>
                <input type="text" class="form-control" id="searchInput" placeholder="Search students by name, ID, email...">
            </div>
        </div>
    </div>

    <!-- Students Table -->
    <div class="table-container">
        <div class="table-header">
            <h3 class="table-title">Student List</h3>
            <div class="btn-group">
                <button class="btn btn-sm btn-outline-secondary" onclick="exportTableToCSV()">
                    <i class="fas fa-download me-1"></i>Export
                </button>
                <button class="btn btn-sm btn-outline-secondary" onclick="printTable()">
                    <i class="fas fa-print me-1"></i>Print
                </button>
            </div>
        </div>
        
        <div class="table-responsive">
            <table class="table table-hover datatable" id="studentsTable">
                <thead>
                    <tr>
                        <th><input type="checkbox" id="selectAll"></th>
                        <th>Student ID</th>
                        <th>Full Name</th>
                        <th>Username</th>
                        <th>Email</th>
                        <th>Class</th>
                        <th>Parent</th>
                        <th>Phone</th>
                        <th>Gender</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($students as $student): ?>
                    <tr>
                        <td><input type="checkbox" class="studentCheckbox" value="<?php echo $student['id']; ?>"></td>
                        <td><strong><?php echo htmlspecialchars($student['student_id']); ?></strong></td>
                        <td><?php echo htmlspecialchars($student['full_name']); ?></td>
                        <td><?php echo htmlspecialchars($student['username']); ?></td>
                        <td><?php echo htmlspecialchars($student['email']); ?></td>
                        <td>
                            <?php if ($student['class_name']): ?>
                                <span class="badge bg-info">
                                    <?php echo $student['class_name'] . ' ' . $student['section']; ?>
                                </span>
                            <?php else: ?>
                                <span class="badge bg-secondary">Not Assigned</span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo htmlspecialchars($student['parent_name'] ?? 'Not Assigned'); ?></td>
                        <td><?php echo htmlspecialchars($student['phone']); ?></td>
                        <td><?php echo htmlspecialchars($student['gender']); ?></td>
                        <td>
                            <div class="form-check form-switch">
                                <input class="form-check-input status-toggle" type="checkbox" 
                                       data-student-id="<?php echo $student['id']; ?>"
                                       <?php echo $student['status'] ? 'checked' : ''; ?>>
                            </div>
                        </td>
                        <td>
                            <button class="btn btn-sm btn-info" onclick="editStudent(<?php echo htmlspecialchars(json_encode($student)); ?>)">
                                <i class="fas fa-edit"></i>
                            </button>
                            <button class="btn btn-sm btn-danger" onclick="deleteStudent(<?php echo $student['id']; ?>)">
                                <i class="fas fa-trash"></i>
                            </button>
                            <button class="btn btn-sm btn-success" onclick="viewStudent(<?php echo $student['id']; ?>)">
                                <i class="fas fa-eye"></i>
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Add Student Modal -->
<div class="modal fade" id="addStudentModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add New Student</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="" id="addStudentForm">
                <div class="modal-body">
                    <input type="hidden" name="action" value="add">
                    
                    <ul class="nav nav-tabs mb-3" id="studentTab" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active" id="account-tab" data-bs-toggle="tab" data-bs-target="#account" type="button">Account Information</button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="personal-tab" data-bs-toggle="tab" data-bs-target="#personal" type="button">Personal Information</button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="academic-tab" data-bs-toggle="tab" data-bs-target="#academic" type="button">Academic Information</button>
                        </li>
                    </ul>
                    
                    <div class="tab-content">
                        <!-- Account Information Tab -->
                        <div class="tab-pane fade show active" id="account">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Username *</label>
                                    <input type="text" class="form-control" name="username" required>
                                    <small class="text-muted">Unique username for login</small>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Password *</label>
                                    <input type="password" class="form-control" name="password" required>
                                    <small class="text-muted">Minimum 6 characters</small>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Email *</label>
                                    <input type="email" class="form-control" name="email" required>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Full Name *</label>
                                    <input type="text" class="form-control" name="full_name" required>
                                </div>
                                <div class="col-md-12 mb-3">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="status" checked>
                                        <label class="form-check-label">Active Account</label>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Personal Information Tab -->
                        <div class="tab-pane fade" id="personal">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Student ID *</label>
                                    <input type="text" class="form-control" name="student_id" required>
                                    <small class="text-muted">Format: STU-YYYY-XXXX</small>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Date of Birth</label>
                                    <input type="date" class="form-control" name="date_of_birth">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Gender</label>
                                    <select class="form-control" name="gender">
                                        <option value="">Select Gender</option>
                                        <option value="Male">Male</option>
                                        <option value="Female">Female</option>
                                        <option value="Other">Other</option>
                                    </select>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Phone</label>
                                    <input type="text" class="form-control" name="phone" placeholder="+1234567890">
                                </div>
                                <div class="col-md-12 mb-3">
                                    <label class="form-label">Address</label>
                                    <textarea class="form-control" name="address" rows="2"></textarea>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Academic Information Tab -->
                        <div class="tab-pane fade" id="academic">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Class</label>
                                    <select class="form-control" name="class_id">
                                        <option value="">Select Class</option>
                                        <?php foreach ($classes as $class): ?>
                                            <option value="<?php echo $class['id']; ?>">
                                                <?php echo $class['class_name'] . ' ' . $class['section']; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Parent/Guardian</label>
                                    <select class="form-control" name="parent_id">
                                        <option value="">Select Parent</option>
                                        <?php foreach ($parents as $parent): ?>
                                            <option value="<?php echo $parent['id']; ?>">
                                                <?php echo $parent['full_name']; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Admission Date</label>
                                    <input type="date" class="form-control" name="admission_date" value="<?php echo date('Y-m-d'); ?>">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add Student</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Student Modal -->
<div class="modal fade" id="editStudentModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit Student</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="" id="editStudentForm">
                <div class="modal-body">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="id" id="edit_id">
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Full Name *</label>
                            <input type="text" class="form-control" name="full_name" id="edit_full_name" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Email *</label>
                            <input type="email" class="form-control" name="email" id="edit_email" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Class</label>
                            <select class="form-control" name="class_id" id="edit_class_id">
                                <option value="">Select Class</option>
                                <?php foreach ($classes as $class): ?>
                                    <option value="<?php echo $class['id']; ?>">
                                        <?php echo $class['class_name'] . ' ' . $class['section']; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Parent</label>
                            <select class="form-control" name="parent_id" id="edit_parent_id">
                                <option value="">Select Parent</option>
                                <?php foreach ($parents as $parent): ?>
                                    <option value="<?php echo $parent['id']; ?>">
                                        <?php echo $parent['full_name']; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Phone</label>
                            <input type="text" class="form-control" name="phone" id="edit_phone">
                        </div>
                        <div class="col-md-12 mb-3">
                            <label class="form-label">Address</label>
                            <textarea class="form-control" name="address" id="edit_address" rows="2"></textarea>
                        </div>
                        <div class="col-md-12 mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="status" id="edit_status">
                                <label class="form-check-label">Active Account</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Update Student</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div class="modal fade" id="deleteStudentModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Confirm Delete</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to delete this student? This action cannot be undone and will remove all associated records.</p>
            </div>
            <div class="modal-footer">
                <form method="POST" action="">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" id="delete_id">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Delete</button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- View Student Modal -->
<div class="modal fade" id="viewStudentModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title">Student Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="studentDetails">
                <!-- Content will be loaded via AJAX -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
// Edit student function
function editStudent(student) {
    document.getElementById('edit_id').value = student.id;
    document.getElementById('edit_full_name').value = student.full_name;
    document.getElementById('edit_email').value = student.email;
    document.getElementById('edit_class_id').value = student.class_id || '';
    document.getElementById('edit_parent_id').value = student.parent_id || '';
    document.getElementById('edit_phone').value = student.phone || '';
    document.getElementById('edit_address').value = student.address || '';
    document.getElementById('edit_status').checked = student.status == 1;
    
    new bootstrap.Modal(document.getElementById('editStudentModal')).show();
}

// Delete student function
function deleteStudent(id) {
    document.getElementById('delete_id').value = id;
    new bootstrap.Modal(document.getElementById('deleteStudentModal')).show();
}

// View student function
function viewStudent(id) {
    fetch(`get_student.php?id=${id}`)
        .then(response => response.text())
        .then(data => {
            document.getElementById('studentDetails').innerHTML = data;
            new bootstrap.Modal(document.getElementById('viewStudentModal')).show();
        });
}

// Status toggle with AJAX
document.querySelectorAll('.status-toggle').forEach(toggle => {
    toggle.addEventListener('change', function() {
        const studentId = this.dataset.studentId;
        const status = this.checked ? 1 : 0;
        
        fetch('students.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: `action=toggle_status&id=${studentId}&status=${status}`
        })
        .then(response => response.json())
        .then(data => {
            if (!data.success) {
                alert('Error updating status');
                this.checked = !this.checked;
            }
        });
    });
});

// Select all checkboxes
document.getElementById('selectAll').addEventListener('change', function() {
    document.querySelectorAll('.studentCheckbox').forEach(checkbox => {
        checkbox.checked = this.checked;
    });
    toggleBulkDelete();
});

// Toggle bulk delete button
document.querySelectorAll('.studentCheckbox').forEach(checkbox => {
    checkbox.addEventListener('change', toggleBulkDelete);
});

function toggleBulkDelete() {
    const checked = document.querySelectorAll('.studentCheckbox:checked').length;
    document.getElementById('bulkDeleteBtn').style.display = checked > 0 ? 'inline-block' : 'none';
}

// Bulk delete
document.getElementById('bulkDeleteBtn').addEventListener('click', function() {
    const checkedIds = [];
    document.querySelectorAll('.studentCheckbox:checked').forEach(checkbox => {
        checkedIds.push(checkbox.value);
    });
    
    if (checkedIds.length > 0 && confirm(`Delete ${checkedIds.length} students?`)) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `<input type="hidden" name="action" value="bulk_delete">
                          <input type="hidden" name="ids" value='${JSON.stringify(checkedIds)}'>`;
        document.body.appendChild(form);
        form.submit();
    }
});

// Export to CSV
function exportTableToCSV() {
    const rows = [];
    document.querySelectorAll('#studentsTable tbody tr').forEach(row => {
        const rowData = [];
        row.querySelectorAll('td').forEach((cell, index) => {
            if (index > 0) { // Skip checkbox column
                rowData.push(cell.innerText);
            }
        });
        rows.push(rowData.join(','));
    });
    
    const csv = 'Student ID,Full Name,Username,Email,Class,Parent,Phone,Gender,Status\n' + rows.join('\n');
    const blob = new Blob([csv], { type: 'text/csv' });
    const url = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = 'students.csv';
    a.click();
}

// Print table
function printTable() {
    const printWindow = window.open('', '_blank');
    printWindow.document.write(`
        <html>
            <head>
                <title>Students List</title>
                <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
            </head>
            <body>
                <div class="container mt-4">
                    <h2 class="text-center mb-4">Students List</h2>
                    ${document.getElementById('studentsTable').outerHTML}
                </div>
            </body>
        </html>
    `);
    printWindow.document.close();
    printWindow.print();
}

// Search functionality
document.getElementById('searchInput').addEventListener('keyup', function() {
    const searchValue = this.value.toLowerCase();
    document.querySelectorAll('#studentsTable tbody tr').forEach(row => {
        const text = row.textContent.toLowerCase();
        row.style.display = text.includes(searchValue) ? '' : 'none';
    });
});
</script>

<?php require_once '../includes/footer.php'; ?>