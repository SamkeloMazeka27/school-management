<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once '../config/database.php';

$database = new Database();
$db = $database->getConnection();

$success = '';
$error = '';

// Get all courses for dropdown
$courses_query = "SELECT * FROM classes ORDER BY class_name";
$courses_stmt = $db->prepare($courses_query);
$courses_stmt->execute();
$courses = $courses_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get all subjects for tutor dropdown
$subjects_query = "SELECT * FROM subjects ORDER BY subject_name";
$subjects_stmt = $db->prepare($subjects_query);
$subjects_stmt->execute();
$subjects = $subjects_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get all students for parent linking (for dropdown)
$students_query = "SELECT s.id, s.student_id, u.full_name 
                   FROM students s 
                   JOIN users u ON s.user_id = u.id 
                   ORDER BY u.full_name";
$students_stmt = $db->prepare($students_query);
$students_stmt->execute();
$students = $students_stmt->fetchAll(PDO::FETCH_ASSOC);

// Year levels
$year_levels = ['1st Year', '2nd Year', '3rd Year', '4th Year', '5th Year'];

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $email = trim($_POST['email'] ?? '');
    $full_name = trim($_POST['full_name'] ?? '');
    $role = $_POST['role'] ?? '';
    $phone = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');
    
    // Student specific fields
    $course_id = $_POST['course_id'] ?? '';
    $year_level = $_POST['year_level'] ?? '';
    $date_of_birth = $_POST['date_of_birth'] ?? '';
    $gender = $_POST['gender'] ?? '';
    
    // Teacher specific fields
    $teacher_course_id = $_POST['teacher_course_id'] ?? '';
    $qualification = $_POST['qualification'] ?? '';
    $experience = $_POST['experience'] ?? 0;
    
    // Parent specific fields - IMPROVED
    $child_name = trim($_POST['child_name'] ?? '');
    $child_id_input = trim($_POST['child_id_input'] ?? '');
    $child_selection_method = $_POST['child_selection_method'] ?? 'name';
    $occupation = $_POST['occupation'] ?? '';
    $emergency_contact = $_POST['emergency_contact'] ?? '';
    
    // Tutor specific fields
    $tutor_subject_id = $_POST['tutor_subject_id'] ?? '';
    $tutor_specialization = $_POST['tutor_specialization'] ?? '';
    
    // Accountant specific fields
    $accountant_qualification = $_POST['accountant_qualification'] ?? '';
    
    // Librarian specific fields
    $librarian_qualification = $_POST['librarian_qualification'] ?? '';
    
    // Validation
    if (empty($username) || empty($password) || empty($email) || empty($full_name) || empty($role)) {
        $error = "Please fill in all required fields!";
    } elseif ($password !== $confirm_password) {
        $error = "Passwords do not match!";
    } elseif (strlen($password) < 6) {
        $error = "Password must be at least 6 characters long!";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid email format!";
    } else {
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
                throw new Exception("Email already registered!");
            }
            
            // Insert into users table
            $query = "INSERT INTO users (username, password, email, full_name, role, status) 
                      VALUES (:username, :password, :email, :full_name, :role, 1)";
            $stmt = $db->prepare($query);
            $hashed_password = md5($password);
            $stmt->bindParam(':username', $username);
            $stmt->bindParam(':password', $hashed_password);
            $stmt->bindParam(':email', $email);
            $stmt->bindParam(':full_name', $full_name);
            $stmt->bindParam(':role', $role);
            $stmt->execute();
            
            $user_id = $db->lastInsertId();
            
            // Role-specific inserts
            switch ($role) {
                case 'student':
                    // Generate unique student ID
                    do {
                        $student_id = 'STU' . date('Y') . str_pad(mt_rand(1, 99999), 5, '0', STR_PAD_LEFT);
                        $check = $db->prepare("SELECT id FROM students WHERE student_id = ?");
                        $check->execute([$student_id]);
                    } while ($check->rowCount() > 0);
                    
                    // Get course name
                    $course_name = '';
                    foreach ($courses as $course) {
                        if ($course['id'] == $course_id) {
                            $course_name = $course['class_name'];
                            break;
                        }
                    }
                    
                    $class_info = $course_name . ' - ' . $year_level;
                    
                    $query = "INSERT INTO students (user_id, student_id, class_id, course_name, year_level, phone, address, date_of_birth, gender) 
                              VALUES (:user_id, :student_id, :class_id, :course_name, :year_level, :phone, :address, :date_of_birth, :gender)";
                    $stmt = $db->prepare($query);
                    $stmt->bindParam(':user_id', $user_id);
                    $stmt->bindParam(':student_id', $student_id);
                    $stmt->bindParam(':class_id', $class_info);
                    $stmt->bindParam(':course_name', $course_name);
                    $stmt->bindParam(':year_level', $year_level);
                    $stmt->bindParam(':phone', $phone);
                    $stmt->bindParam(':address', $address);
                    $stmt->bindParam(':date_of_birth', $date_of_birth);
                    $stmt->bindParam(':gender', $gender);
                    $stmt->execute();
                    break;
                    
                case 'teacher':
                    do {
                        $teacher_id = 'TCH' . date('Y') . str_pad(mt_rand(1, 99999), 5, '0', STR_PAD_LEFT);
                        $check = $db->prepare("SELECT id FROM teachers WHERE teacher_id = ?");
                        $check->execute([$teacher_id]);
                    } while ($check->rowCount() > 0);
                    
                    $query = "INSERT INTO teachers (user_id, teacher_id, qualification, experience, course_id, phone, hire_date) 
                              VALUES (:user_id, :teacher_id, :qualification, :experience, :course_id, :phone, CURDATE())";
                    $stmt = $db->prepare($query);
                    $stmt->bindParam(':user_id', $user_id);
                    $stmt->bindParam(':teacher_id', $teacher_id);
                    $stmt->bindParam(':qualification', $qualification);
                    $stmt->bindParam(':experience', $experience);
                    $stmt->bindParam(':course_id', $teacher_course_id);
                    $stmt->bindParam(':phone', $phone);
                    $stmt->execute();
                    break;
                    
                case 'parent':
                    do {
                        $parent_id = 'PAR' . date('Y') . str_pad(mt_rand(1, 99999), 5, '0', STR_PAD_LEFT);
                        $check = $db->prepare("SELECT id FROM parents WHERE parent_id = ?");
                        $check->execute([$parent_id]);
                    } while ($check->rowCount() > 0);
                    
                    // IMPROVED: Find child by name OR ID
                    $child_id = null;
                    $child_found = false;
                    $child_name_found = '';
                    
                    if ($child_selection_method == 'id' && !empty($child_id_input)) {
                        // Search by student ID
                        $query = "SELECT s.id, u.full_name FROM students s 
                                  JOIN users u ON s.user_id = u.id 
                                  WHERE s.student_id = :student_id OR s.id = :id";
                        $stmt = $db->prepare($query);
                        $stmt->bindParam(':student_id', $child_id_input);
                        $stmt->bindParam(':id', $child_id_input);
                        $stmt->execute();
                        
                        if ($stmt->rowCount() > 0) {
                            $child = $stmt->fetch(PDO::FETCH_ASSOC);
                            $child_id = $child['id'];
                            $child_name_found = $child['full_name'];
                            $child_found = true;
                        } else {
                            // Try to find by ID as string in student_id field
                            $query = "SELECT s.id, u.full_name FROM students s 
                                      JOIN users u ON s.user_id = u.id 
                                      WHERE s.student_id LIKE :search";
                            $search_term = "%$child_id_input%";
                            $stmt = $db->prepare($query);
                            $stmt->bindParam(':search', $search_term);
                            $stmt->execute();
                            
                            if ($stmt->rowCount() > 0) {
                                $child = $stmt->fetch(PDO::FETCH_ASSOC);
                                $child_id = $child['id'];
                                $child_name_found = $child['full_name'];
                                $child_found = true;
                            }
                        }
                    } elseif ($child_selection_method == 'name' && !empty($child_name)) {
                        // Search by name (exact match first, then partial)
                        $query = "SELECT s.id, u.full_name FROM students s 
                                  JOIN users u ON s.user_id = u.id 
                                  WHERE u.full_name = :full_name";
                        $stmt = $db->prepare($query);
                        $stmt->bindParam(':full_name', $child_name);
                        $stmt->execute();
                        
                        if ($stmt->rowCount() > 0) {
                            $child = $stmt->fetch(PDO::FETCH_ASSOC);
                            $child_id = $child['id'];
                            $child_name_found = $child['full_name'];
                            $child_found = true;
                        } else {
                            // Try partial match
                            $query = "SELECT s.id, u.full_name FROM students s 
                                      JOIN users u ON s.user_id = u.id 
                                      WHERE u.full_name LIKE :search";
                            $search_term = "%$child_name%";
                            $stmt = $db->prepare($query);
                            $stmt->bindParam(':search', $search_term);
                            $stmt->execute();
                            
                            if ($stmt->rowCount() == 1) {
                                // Only link if exactly one match
                                $child = $stmt->fetch(PDO::FETCH_ASSOC);
                                $child_id = $child['id'];
                                $child_name_found = $child['full_name'];
                                $child_found = true;
                            } elseif ($stmt->rowCount() > 1) {
                                // Multiple matches - don't auto-link, but store in session for later
                                $_SESSION['pending_parent_link'] = [
                                    'parent_name' => $full_name,
                                    'search_name' => $child_name,
                                    'matches' => $stmt->fetchAll(PDO::FETCH_ASSOC)
                                ];
                                // We'll still create the parent account but without child link
                            }
                        }
                    }
                    
                    $query = "INSERT INTO parents (user_id, parent_id, occupation, child_id, phone, address, emergency_contact) 
                              VALUES (:user_id, :parent_id, :occupation, :child_id, :phone, :address, :emergency_contact)";
                    $stmt = $db->prepare($query);
                    $stmt->bindParam(':user_id', $user_id);
                    $stmt->bindParam(':parent_id', $parent_id);
                    $stmt->bindParam(':occupation', $occupation);
                    $stmt->bindParam(':child_id', $child_id);
                    $stmt->bindParam(':phone', $phone);
                    $stmt->bindParam(':address', $address);
                    $stmt->bindParam(':emergency_contact', $emergency_contact);
                    $stmt->execute();
                    
                    // If child was found, also update the student's parent_id
                    if ($child_id) {
                        $update = $db->prepare("UPDATE students SET parent_id = :parent_id WHERE id = :child_id");
                        $update->bindParam(':parent_id', $db->lastInsertId());
                        $update->bindParam(':child_id', $child_id);
                        $update->execute();
                    }
                    break;
                    
                case 'tutor':
                    do {
                        $tutor_id = 'TUT' . date('Y') . str_pad(mt_rand(1, 99999), 5, '0', STR_PAD_LEFT);
                        $check = $db->prepare("SELECT id FROM tutors WHERE tutor_id = ?");
                        $check->execute([$tutor_id]);
                    } while ($check->rowCount() > 0);
                    
                    $query = "INSERT INTO tutors (user_id, tutor_id, qualification, specialization, subject_id, phone, hire_date) 
                              VALUES (:user_id, :tutor_id, :qualification, :specialization, :subject_id, :phone, CURDATE())";
                    $stmt = $db->prepare($query);
                    $stmt->bindParam(':user_id', $user_id);
                    $stmt->bindParam(':tutor_id', $tutor_id);
                    $stmt->bindParam(':qualification', $qualification);
                    $stmt->bindParam(':specialization', $tutor_specialization);
                    $stmt->bindParam(':subject_id', $tutor_subject_id);
                    $stmt->bindParam(':phone', $phone);
                    $stmt->execute();
                    break;
                    
                case 'accountant':
                    do {
                        $accountant_id = 'ACC' . date('Y') . str_pad(mt_rand(1, 99999), 5, '0', STR_PAD_LEFT);
                        $check = $db->prepare("SELECT id FROM accountants WHERE accountant_id = ?");
                        $check->execute([$accountant_id]);
                    } while ($check->rowCount() > 0);
                    
                    $query = "INSERT INTO accountants (user_id, accountant_id, qualification, phone, hire_date) 
                              VALUES (:user_id, :accountant_id, :qualification, :phone, CURDATE())";
                    $stmt = $db->prepare($query);
                    $stmt->bindParam(':user_id', $user_id);
                    $stmt->bindParam(':accountant_id', $accountant_id);
                    $stmt->bindParam(':qualification', $accountant_qualification);
                    $stmt->bindParam(':phone', $phone);
                    $stmt->execute();
                    break;
                    
                case 'librarian':
                    do {
                        $librarian_id = 'LIB' . date('Y') . str_pad(mt_rand(1, 99999), 5, '0', STR_PAD_LEFT);
                        $check = $db->prepare("SELECT id FROM librarians WHERE librarian_id = ?");
                        $check->execute([$librarian_id]);
                    } while ($check->rowCount() > 0);
                    
                    $query = "INSERT INTO librarians (user_id, librarian_id, qualification, phone, hire_date) 
                              VALUES (:user_id, :librarian_id, :qualification, :phone, CURDATE())";
                    $stmt = $db->prepare($query);
                    $stmt->bindParam(':user_id', $user_id);
                    $stmt->bindParam(':librarian_id', $librarian_id);
                    $stmt->bindParam(':qualification', $librarian_qualification);
                    $stmt->bindParam(':phone', $phone);
                    $stmt->execute();
                    break;
            }
            
            $db->commit();
            
            // Auto-login
            session_start();
            $_SESSION['user_id'] = $user_id;
            $_SESSION['username'] = $username;
            $_SESSION['full_name'] = $full_name;
            $_SESSION['role'] = $role;
            
            // Redirect based on role
            switch($role) {
                case 'student': header('Location: ../student/dashboard.php'); break;
                case 'teacher': header('Location: ../teacher/dashboard.php'); break;
                case 'parent': 
                    if (isset($_SESSION['pending_parent_link'])) {
                        header('Location: ../parent/link_child.php?pending=1');
                    } else {
                        header('Location: ../parent/dashboard.php');
                    }
                    break;
                case 'tutor': header('Location: ../tutor/dashboard.php'); break;
                case 'accountant': header('Location: ../accountant/dashboard.php'); break;
                case 'librarian': header('Location: ../librarian/dashboard.php'); break;
            }
            exit();
            
        } catch (Exception $e) {
            $db->rollBack();
            $error = "Registration failed: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - School Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-color: #4e73df;
            --success-color: #1cc88a;
            --info-color: #36b9cc;
            --warning-color: #f6c23e;
            --danger-color: #e74a3b;
        }

        body { 
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            font-family: 'Segoe UI', sans-serif;
            margin: 0;
            padding: 20px;
            min-height: 100vh;
        }
        
        .register-container {
            max-width: 800px;
            margin: 0 auto;
        }
        
        .register-box {
            background: white;
            padding: 40px;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
        }

        h2 {
            text-align: center;
            color: #333;
            margin-bottom: 10px;
            font-weight: 700;
        }

        .subtitle {
            text-align: center;
            color: #666;
            margin-bottom: 30px;
        }

        .role-selector {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px;
            margin-bottom: 20px;
        }

        .role-card {
            cursor: pointer;
            text-align: center;
            padding: 15px 5px;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            transition: all 0.3s;
        }

        .role-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 20px rgba(0,0,0,0.1);
            border-color: var(--primary-color);
        }

        .role-card.active {
            border-color: var(--primary-color);
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .role-card i {
            font-size: 24px;
            margin-bottom: 5px;
        }

        .role-specific-fields {
            display: none;
            padding: 20px;
            background: #f8f9fc;
            border-radius: 10px;
            margin-top: 20px;
            border-left: 4px solid var(--primary-color);
        }

        .form-group {
            margin-bottom: 15px;
        }

        .form-label {
            font-weight: 600;
            color: #555;
        }

        .btn-register {
            width: 100%;
            padding: 15px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 18px;
            font-weight: 600;
            cursor: pointer;
            margin-top: 20px;
        }
        
        .btn-register:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.4);
        }

        .login-link {
            text-align: center;
            margin-top: 20px;
        }

        .login-link a {
            color: var(--primary-color);
            text-decoration: none;
        }

        .required:after {
            content: " *";
            color: red;
        }

        .info-text {
            font-size: 12px;
            color: #666;
            margin-top: 5px;
        }

        .child-search-method {
            display: flex;
            gap: 20px;
            margin-bottom: 15px;
            padding: 10px;
            background: #e8f4fd;
            border-radius: 8px;
        }

        .method-option {
            display: flex;
            align-items: center;
            gap: 5px;
        }
    </style>
</head>
<body>
    <div class="register-container">
        <div class="register-box">
            <h2><i class="fas fa-graduation-cap me-2"></i>School Management System</h2>
            <p class="subtitle">Register as Student, Teacher, Parent, Tutor, Accountant, or Librarian</p>
            
            <?php if ($error): ?>
                <div class="alert alert-danger"><?php echo $error; ?></div>
            <?php endif; ?>

            <form method="POST" id="registerForm">
                <!-- Role Selection -->
                <div class="role-selector">
                    <div class="role-card" onclick="selectRole('student')">
                        <i class="fas fa-user-graduate"></i>
                        <div>Student</div>
                    </div>
                    <div class="role-card" onclick="selectRole('teacher')">
                        <i class="fas fa-chalkboard-teacher"></i>
                        <div>Teacher</div>
                    </div>
                    <div class="role-card" onclick="selectRole('parent')">
                        <i class="fas fa-users"></i>
                        <div>Parent</div>
                    </div>
                    <div class="role-card" onclick="selectRole('tutor')">
                        <i class="fas fa-user-friends"></i>
                        <div>Tutor</div>
                    </div>
                    <div class="role-card" onclick="selectRole('accountant')">
                        <i class="fas fa-calculator"></i>
                        <div>Accountant</div>
                    </div>
                    <div class="role-card" onclick="selectRole('librarian')">
                        <i class="fas fa-book"></i>
                        <div>Librarian</div>
                    </div>
                </div>

                <input type="hidden" name="role" id="selectedRole" required>

                <!-- Common Fields -->
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label required">Full Name</label>
                            <input type="text" class="form-control" name="full_name" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label required">Username</label>
                            <input type="text" class="form-control" name="username" required>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label required">Email</label>
                            <input type="email" class="form-control" name="email" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label">Phone</label>
                            <input type="text" class="form-control" name="phone">
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label required">Password</label>
                            <input type="password" class="form-control" name="password" id="password" required minlength="6">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label required">Confirm Password</label>
                            <input type="password" class="form-control" name="confirm_password" id="confirm_password" required>
                        </div>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Address</label>
                    <textarea class="form-control" name="address" rows="2"></textarea>
                </div>

                <!-- Student Specific Fields -->
                <div class="role-specific-fields" id="studentFields">
                    <h5 class="mb-3">Student Information</h5>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label required">Select Course</label>
                                <select class="form-control" name="course_id" id="studentCourse">
                                    <option value="">Choose your course...</option>
                                    <?php foreach ($courses as $course): ?>
                                    <option value="<?php echo $course['id']; ?>">
                                        <?php echo $course['class_name']; ?> (<?php echo $course['course_code'] ?? ''; ?>)
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label required">Year Level</label>
                                <select class="form-control" name="year_level" id="studentYear">
                                    <option value="">Select year...</option>
                                    <?php foreach ($year_levels as $year): ?>
                                    <option value="<?php echo $year; ?>"><?php echo $year; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Date of Birth</label>
                                <input type="date" class="form-control" name="date_of_birth">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Gender</label>
                                <select class="form-control" name="gender">
                                    <option value="">Select...</option>
                                    <option value="Male">Male</option>
                                    <option value="Female">Female</option>
                                    <option value="Other">Other</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Teacher Specific Fields -->
                <div class="role-specific-fields" id="teacherFields">
                    <h5 class="mb-3">Teacher Information</h5>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label required">Course You Teach</label>
                                <select class="form-control" name="teacher_course_id" id="teacherCourse">
                                    <option value="">Select course...</option>
                                    <?php foreach ($courses as $course): ?>
                                    <option value="<?php echo $course['id']; ?>">
                                        <?php echo $course['class_name']; ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Qualification</label>
                                <input type="text" class="form-control" name="qualification" placeholder="e.g., M.Ed, B.Sc">
                            </div>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Years of Experience</label>
                        <input type="number" class="form-control" name="experience" min="0">
                    </div>
                </div>

                <!-- Parent Specific Fields - IMPROVED -->
                <div class="role-specific-fields" id="parentFields">
                    <h5 class="mb-3">Parent Information</h5>
                    
                    <div class="child-search-method">
                        <div class="method-option">
                            <input type="radio" name="child_selection_method" id="methodName" value="name" checked>
                            <label for="methodName">Search by Name</label>
                        </div>
                        <div class="method-option">
                            <input type="radio" name="child_selection_method" id="methodId" value="id">
                            <label for="methodId">Search by Student ID</label>
                        </div>
                    </div>
                    
                    <div id="searchByName">
                        <div class="form-group">
                            <label class="form-label">Your Child's Full Name</label>
                            <input type="text" class="form-control" name="child_name" id="childName" 
                                   placeholder="Enter your child's full name">
                            <small class="info-text">We'll try to find an exact match. If multiple matches found, you can choose later.</small>
                        </div>
                    </div>
                    
                    <div id="searchById" style="display: none;">
                        <div class="form-group">
                            <label class="form-label">Your Child's Student ID</label>
                            <input type="text" class="form-control" name="child_id_input" id="childId" 
                                   placeholder="e.g., STU202400001">
                            <small class="info-text">Enter the student ID (e.g., STU202400001)</small>
                        </div>
                        
                        <?php if (count($students) > 0): ?>
                        <div class="form-group">
                            <label class="form-label">Or select from list</label>
                            <select class="form-control" name="child_id_select" id="childIdSelect">
                                <option value="">-- Select a child --</option>
                                <?php foreach ($students as $student): ?>
                                <option value="<?php echo $student['id']; ?>" data-student-id="<?php echo $student['student_id']; ?>">
                                    <?php echo $student['full_name']; ?> (<?php echo $student['student_id']; ?>)
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Occupation</label>
                                <input type="text" class="form-control" name="occupation">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Emergency Contact</label>
                                <input type="text" class="form-control" name="emergency_contact">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tutor Specific Fields -->
                <div class="role-specific-fields" id="tutorFields">
                    <h5 class="mb-3">Tutor Information</h5>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label required">Subject You Tutor</label>
                                <select class="form-control" name="tutor_subject_id" id="tutorSubject">
                                    <option value="">Select subject...</option>
                                    <?php foreach ($subjects as $subject): ?>
                                    <option value="<?php echo $subject['id']; ?>">
                                        <?php echo $subject['subject_name']; ?> (<?php echo $subject['subject_code']; ?>)
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Specialization</label>
                                <input type="text" class="form-control" name="tutor_specialization" placeholder="e.g., Mathematics, Programming">
                            </div>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Qualification</label>
                        <input type="text" class="form-control" name="qualification">
                    </div>
                </div>

                <!-- Accountant Specific Fields -->
                <div class="role-specific-fields" id="accountantFields">
                    <h5 class="mb-3">Accountant Information</h5>
                    <div class="form-group">
                        <label class="form-label">Qualification</label>
                        <input type="text" class="form-control" name="accountant_qualification" placeholder="e.g., B.Com, MBA">
                    </div>
                </div>

                <!-- Librarian Specific Fields -->
                <div class="role-specific-fields" id="librarianFields">
                    <h5 class="mb-3">Librarian Information</h5>
                    <div class="form-group">
                        <label class="form-label">Qualification</label>
                        <input type="text" class="form-control" name="librarian_qualification" placeholder="e.g., B.Lib, M.Lib">
                    </div>
                </div>

                <button type="submit" class="btn-register">
                    <i class="fas fa-user-plus me-2"></i>Register & Login
                </button>

                <div class="login-link">
                    Already have an account? <a href="login.php">Login here</a>
                </div>
            </form>
        </div>
    </div>

    <script>
    function selectRole(role) {
        document.getElementById('selectedRole').value = role;
        
        document.querySelectorAll('.role-card').forEach(card => {
            card.classList.remove('active');
        });
        event.currentTarget.classList.add('active');
        
        document.querySelectorAll('.role-specific-fields').forEach(field => {
            field.style.display = 'none';
        });
        
        document.getElementById(role + 'Fields').style.display = 'block';
    }

    // Toggle between name and ID search for parent
    document.querySelectorAll('input[name="child_selection_method"]').forEach(radio => {
        radio.addEventListener('change', function() {
            if (this.value === 'name') {
                document.getElementById('searchByName').style.display = 'block';
                document.getElementById('searchById').style.display = 'none';
                document.getElementById('childName').required = false;
                document.getElementById('childId').required = false;
            } else {
                document.getElementById('searchByName').style.display = 'none';
                document.getElementById('searchById').style.display = 'block';
                document.getElementById('childName').required = false;
                document.getElementById('childId').required = false;
            }
        });
    });

    // Handle select change to populate ID field
    const childIdSelect = document.getElementById('childIdSelect');
    if (childIdSelect) {
        childIdSelect.addEventListener('change', function() {
            const selectedOption = this.options[this.selectedIndex];
            if (selectedOption.value) {
                document.getElementById('childId').value = selectedOption.getAttribute('data-student-id') || selectedOption.value;
            }
        });
    }

    document.getElementById('registerForm').addEventListener('submit', function(e) {
        const role = document.getElementById('selectedRole').value;
        if (!role) {
            e.preventDefault();
            alert('Please select your role!');
            return;
        }
        
        const password = document.getElementById('password').value;
        const confirm = document.getElementById('confirm_password').value;
        
        if (password !== confirm) {
            e.preventDefault();
            alert('Passwords do not match!');
            return;
        }
        
        // Role-specific validation
        if (role === 'student') {
            const course = document.getElementById('studentCourse').value;
            const year = document.getElementById('studentYear').value;
            if (!course) {
                e.preventDefault();
                alert('Please select your course!');
                return;
            }
            if (!year) {
                e.preventDefault();
                alert('Please select your year level!');
                return;
            }
        }
        
        if (role === 'teacher') {
            const course = document.getElementById('teacherCourse').value;
            if (!course) {
                e.preventDefault();
                alert('Please select the course you teach!');
                return;
            }
        }
        
        if (role === 'tutor') {
            const subject = document.getElementById('tutorSubject').value;
            if (!subject) {
                e.preventDefault();
                alert('Please select the subject you tutor!');
                return;
            }
        }
        
        // Parent validation - at least one search method should have input
        if (role === 'parent') {
            const method = document.querySelector('input[name="child_selection_method"]:checked').value;
            if (method === 'name') {
                const childName = document.getElementById('childName').value.trim();
                if (!childName) {
                    e.preventDefault();
                    alert('Please enter your child\'s name!');
                    return;
                }
            } else {
                const childId = document.getElementById('childId').value.trim();
                if (!childId) {
                    e.preventDefault();
                    alert('Please enter your child\'s ID!');
                    return;
                }
            }
        }
    });
    </script>
</body>
</html>