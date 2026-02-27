<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once '../config/database.php';

$database = new Database();
$db = $database->getConnection();

$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $login = trim($_POST['login'] ?? ''); // Can be username OR ID number
    $password = md5($_POST['password'] ?? '');
    
    try {
        // Check if user exists with username OR various ID fields
        $query = "SELECT u.*, 
                  s.id as student_db_id, s.student_id as student_code,
                  t.id as teacher_db_id, t.teacher_id as teacher_code,
                  tu.id as tutor_db_id, tu.tutor_id as tutor_code,
                  p.id as parent_db_id, p.parent_id as parent_code,
                  a.id as accountant_db_id, a.accountant_id as accountant_code,
                  l.id as librarian_db_id, l.librarian_id as librarian_code
                  FROM users u 
                  LEFT JOIN students s ON u.id = s.user_id
                  LEFT JOIN teachers t ON u.id = t.user_id
                  LEFT JOIN tutors tu ON u.id = tu.user_id
                  LEFT JOIN parents p ON u.id = p.user_id
                  LEFT JOIN accountants a ON u.id = a.user_id
                  LEFT JOIN librarians l ON u.id = l.user_id
                  WHERE (u.username = :login1 
                         OR s.student_id = :login2 
                         OR t.teacher_id = :login3 
                         OR tu.tutor_id = :login4 
                         OR p.parent_id = :login5 
                         OR a.accountant_id = :login6 
                         OR l.librarian_id = :login7)
                  AND u.password = :password 
                  AND u.status = 1";
        
        $stmt = $db->prepare($query);
        $stmt->bindParam(':login1', $login);
        $stmt->bindParam(':login2', $login);
        $stmt->bindParam(':login3', $login);
        $stmt->bindParam(':login4', $login);
        $stmt->bindParam(':login5', $login);
        $stmt->bindParam(':login6', $login);
        $stmt->bindParam(':login7', $login);
        $stmt->bindParam(':password', $password);
        $stmt->execute();
        
        if ($stmt->rowCount() > 0) {
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            session_start();
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['role'] = $user['role'];
            
            // Store role-specific ID
            switch($user['role']) {
                case 'student':
                    $_SESSION['student_db_id'] = $user['student_db_id'];
                    $_SESSION['student_code'] = $user['student_code'];
                    header('Location: ../student/dashboard.php');
                    break;
                case 'teacher':
                    $_SESSION['teacher_db_id'] = $user['teacher_db_id'];
                    $_SESSION['teacher_code'] = $user['teacher_code'];
                    header('Location: ../teacher/dashboard.php');
                    break;
                case 'tutor':
                    $_SESSION['tutor_db_id'] = $user['tutor_db_id'];
                    $_SESSION['tutor_code'] = $user['tutor_code'];
                    header('Location: ../tutor/dashboard.php');
                    break;
                case 'parent':
                    $_SESSION['parent_db_id'] = $user['parent_db_id'];
                    $_SESSION['parent_code'] = $user['parent_code'];
                    header('Location: ../parent/dashboard.php');
                    break;
                case 'accountant':
                    $_SESSION['accountant_db_id'] = $user['accountant_db_id'];
                    $_SESSION['accountant_code'] = $user['accountant_code'];
                    header('Location: ../accountant/dashboard.php');
                    break;
                case 'librarian':
                    $_SESSION['librarian_db_id'] = $user['librarian_db_id'];
                    $_SESSION['librarian_code'] = $user['librarian_code'];
                    header('Location: ../librarian/dashboard.php');
                    break;
                case 'admin':
                    header('Location: ../admin/dashboard.php');
                    break;
            }
            exit();
        } else {
            // Check if the login exists but password is wrong
            $check_query = "SELECT u.username FROM users u 
                           LEFT JOIN students s ON u.id = s.user_id
                           LEFT JOIN teachers t ON u.id = t.user_id
                           LEFT JOIN tutors tu ON u.id = tu.user_id
                           LEFT JOIN parents p ON u.id = p.user_id
                           LEFT JOIN accountants a ON u.id = a.user_id
                           LEFT JOIN librarians l ON u.id = l.user_id
                           WHERE (u.username = :login1 
                                  OR s.student_id = :login2 
                                  OR t.teacher_id = :login3 
                                  OR tu.tutor_id = :login4 
                                  OR p.parent_id = :login5 
                                  OR a.accountant_id = :login6 
                                  OR l.librarian_id = :login7)";
            $check_stmt = $db->prepare($check_query);
            $check_stmt->bindParam(':login1', $login);
            $check_stmt->bindParam(':login2', $login);
            $check_stmt->bindParam(':login3', $login);
            $check_stmt->bindParam(':login4', $login);
            $check_stmt->bindParam(':login5', $login);
            $check_stmt->bindParam(':login6', $login);
            $check_stmt->bindParam(':login7', $login);
            $check_stmt->execute();
            
            if ($check_stmt->rowCount() > 0) {
                $error = "Invalid password! Please try again.";
            } else {
                $error = "Invalid username or ID number!";
            }
        }
    } catch (Exception $e) {
        $error = "Database error: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - School Management System</title>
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
            display: flex; 
            justify-content: center; 
            align-items: center; 
            min-height: 100vh; 
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            margin: 0;
            padding: 20px;
        }
        
        .login-container {
            width: 100%;
            max-width: 420px;
        }
        
        .login-box {
            background: white;
            padding: 40px;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            animation: slideIn 0.5s ease;
        }

        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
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
            font-size: 14px;
        }
        
        .form-group {
            margin-bottom: 20px;
            position: relative;
        }
        
        .form-group i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #999;
            z-index: 1;
        }
        
        .form-control {
            width: 100%;
            padding: 14px 15px 14px 45px;
            border: 2px solid #e0e0e0;
            border-radius: 12px;
            font-size: 15px;
            transition: all 0.3s;
            box-sizing: border-box;
        }
        
        .form-control:focus {
            border-color: var(--primary-color);
            outline: none;
            box-shadow: 0 0 0 3px rgba(78, 115, 223, 0.1);
        }

        .btn-login {
            width: 100%;
            padding: 14px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 12px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            margin-top: 15px;
        }
        
        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.4);
        }

        .btn-login i {
            margin-right: 8px;
        }
        
        .error {
            color: #721c24;
            margin-bottom: 20px;
            padding: 15px 20px;
            background: #f8d7da;
            border: 1px solid #f5c6cb;
            border-radius: 12px;
            font-size: 14px;
        }
        
        .info-text {
            font-size: 13px;
            color: #666;
            margin-top: 5px;
            margin-bottom: 15px;
            display: block;
            text-align: center;
        }
        
        .register-link {
            text-align: center;
            margin-top: 25px;
            padding-top: 20px;
            border-top: 2px solid #e0e0e0;
        }

        .register-link a {
            color: var(--primary-color);
            text-decoration: none;
            font-weight: 600;
            font-size: 15px;
        }

        .register-link a:hover {
            text-decoration: underline;
        }

        .register-link i {
            margin-right: 8px;
            color: var(--success-color);
        }

        .demo-info {
            margin-top: 20px;
            padding: 15px;
            background: #f8f9fc;
            border-radius: 12px;
            font-size: 13px;
            text-align: center;
            border-left: 4px solid var(--primary-color);
        }

        .demo-info strong {
            color: var(--primary-color);
        }

        .demo-badge {
            display: inline-block;
            background: #e7f3fe;
            color: var(--primary-color);
            padding: 3px 8px;
            border-radius: 20px;
            font-size: 11px;
            margin-left: 5px;
        }

        .login-tip {
            background: #e8f4fd;
            border-radius: 10px;
            padding: 12px;
            margin-bottom: 20px;
            font-size: 13px;
            border-left: 4px solid var(--info-color);
        }

        .login-tip i {
            color: var(--info-color);
            margin-right: 8px;
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-box">
            <h2><i class="fas fa-graduation-cap me-2"></i>School Management System</h2>
            <p class="subtitle">Login with your username or ID number</p>
            
            <!-- Login Tip -->
            <div class="login-tip">
                <i class="fas fa-info-circle"></i>
                You can login using your <strong>username</strong> or your <strong>ID number</strong> 
                (e.g., STU2024001, TCH2024001, etc.)
            </div>
            
            <?php if ($error): ?>
                <div class="error">
                    <i class="fas fa-exclamation-circle me-2"></i><?php echo $error; ?>
                </div>
            <?php endif; ?>
            
            <form method="POST" action="" id="loginForm">
                <div class="form-group">
                    <i class="fas fa-user"></i>
                    <input type="text" name="login" class="form-control" 
                           placeholder="Username or ID number" 
                           value="<?php echo isset($_POST['login']) ? htmlspecialchars($_POST['login']) : ''; ?>"
                           required autofocus>
                </div>
                
                <div class="form-group">
                    <i class="fas fa-lock"></i>
                    <input type="password" name="password" class="form-control" placeholder="Password" required>
                </div>
                
                <button type="submit" class="btn-login">
                    <i class="fas fa-sign-in-alt"></i>Login
                </button>
            </form>

            <div class="info-text">
                <i class="fas fa-question-circle me-1"></i>
                Forgot your password? Contact the administrator.
            </div>

            <div class="register-link">
                <a href="register.php">
                    <i class="fas fa-user-plus"></i>
                    Don't have an account? Register here
                </a>
            </div>

            <div class="demo-info">
                <strong>Demo Credentials:</strong><br>
                
                <div class="mt-2">
                    <strong>Admin:</strong> admin / admin123 
                    <span class="demo-badge">Username</span>
                </div>
                
                <div class="mt-1">
                    <strong>Student:</strong> student / student123 
                    <span class="demo-badge">Username</span>
                    <span class="demo-badge">OR</span> 
                    <span class="demo-badge">STU202400001</span>
                </div>
                
                <div class="mt-1">
                    <strong>Teacher:</strong> teacher / teacher123 
                    <span class="demo-badge">Username</span>
                    <span class="demo-badge">OR</span> 
                    <span class="demo-badge">TCH202400001</span>
                </div>
                
                <div class="mt-1">
                    <strong>Parent:</strong> parent / parent123 
                    <span class="demo-badge">Username</span>
                    <span class="demo-badge">OR</span> 
                    <span class="demo-badge">PAR202400001</span>
                </div>
                
                <div class="mt-2 text-muted small">
                    (Register to create your own account)
                </div>
            </div>
        </div>
    </div>

    <script>
    // Form validation
    document.getElementById('loginForm').addEventListener('submit', function(e) {
        const login = document.querySelector('input[name="login"]').value.trim();
        const password = document.querySelector('input[name="password"]').value.trim();
        
        if (login === '') {
            e.preventDefault();
            alert('Please enter your username or ID number!');
            return false;
        }
        
        if (password === '') {
            e.preventDefault();
            alert('Please enter your password!');
            return false;
        }
        
        return true;
    });

    // Auto-focus on login field
    document.querySelector('input[name="login"]').focus();
    </script>
</body>
</html>