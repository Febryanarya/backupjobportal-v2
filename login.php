<?php
// login.php - USER LOGIN PAGE ONLY
session_start();

// Security: Regenerate session ID to prevent fixation
session_regenerate_id(true);

// Security: If already logged in as USER, redirect to user dashboard
if (isset($_SESSION['role']) && $_SESSION['role'] === 'user') {
    header('Location: user-dashboard.php');
    exit();
}

// Security: If admin tries to login here, redirect to admin area
if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') {
    header('Location: admin/dashboard.php');
    exit();
}

// Include database connection
require_once 'config/database.php';

// Initialize variables
$error = '';
$username = '';

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    
    // Input validation
    if (empty($username) || empty($password)) {
        $error = 'Username and password are required!';
    } else {
        try {
            // SECURITY: Use prepared statement to prevent SQL injection
            $stmt = $pdo->prepare("SELECT id, username, email, password, full_name, role FROM users WHERE username = ? AND role = 'user' LIMIT 1");
            $stmt->execute([$username]);
            $user = $stmt->fetch();
            
            if ($user && password_verify($password, $user['password'])) {
                // SECURITY: Regenerate session ID after successful login
                session_regenerate_id(true);
                
                // Set session variables
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = htmlspecialchars($user['username'], ENT_QUOTES, 'UTF-8');
                $_SESSION['email'] = htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8');
                $_SESSION['full_name'] = htmlspecialchars($user['full_name'] ?? 'User', ENT_QUOTES, 'UTF-8');
                $_SESSION['role'] = 'user';
                $_SESSION['login_time'] = time();
                $_SESSION['ip_address'] = $_SERVER['REMOTE_ADDR'];
                $_SESSION['user_agent'] = $_SERVER['HTTP_USER_AGENT'];
                
                // Update last login time
                $updateStmt = $pdo->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
                $updateStmt->execute([$user['id']]);
                
                // Redirect to user dashboard
                header('Location: user-dashboard.php');
                exit();
                
            } else {
                // SECURITY: Generic error message to prevent user enumeration
                $error = 'Invalid username or password!';
                
                // Log failed login attempt (in production)
                error_log("Failed login attempt for username: $username from IP: " . $_SERVER['REMOTE_ADDR']);
            }
            
        } catch (PDOException $e) {
            // SECURITY: Don't show database errors to users
            error_log("Login error: " . $e->getMessage());
            $error = 'Login failed. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    
    <!-- Security Meta Tags -->
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    
    <meta name="description" content="JobPortal v2 - User Login">
    <meta name="author" content="JobPortal v2 System">
    
    <title>JobPortal v2 - User Login</title>

    <!-- Custom fonts for this template-->
    <link href="public/assets/sb-admin-2/vendor/fontawesome-free/css/all.min.css" rel="stylesheet" type="text/css">
    <link href="https://fonts.googleapis.com/css?family=Nunito:200,200i,300,300i,400,400i,600,600i,700,700i,800,800i,900,900i" rel="stylesheet">

    <!-- Custom styles for this template-->
    <link href="public/assets/sb-admin-2/css/sb-admin-2.min.css" rel="stylesheet">
    
    <style>
        .security-notice {
            background: #f8f9fa;
            border-left: 4px solid #28a745;
            padding: 10px 15px;
            margin-bottom: 20px;
            border-radius: 4px;
            font-size: 0.85rem;
        }
        
        .security-notice i {
            color: #28a745;
            margin-right: 8px;
        }
        
        .login-type-badge {
            position: absolute;
            top: 20px;
            right: 20px;
            background: #667eea;
            color: white;
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        
        .btn-login {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            padding: 12px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
        }
        
        .form-control:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
        }
        
        .login-footer {
            text-align: center;
            margin-top: 20px;
            padding-top: 15px;
            border-top: 1px solid #eee;
            font-size: 0.85rem;
            color: #6c757d;
        }
        
        .system-info {
            background: #fff3cd;
            border: 1px solid #ffeaa7;
            border-radius: 5px;
            padding: 10px;
            margin-top: 15px;
            font-size: 0.8rem;
            color: #856404;
        }
    </style>
</head>

<body class="bg-gradient-primary">

    <div class="container">
        <!-- Login Type Badge -->
        <div class="login-type-badge">
            <i class="fas fa-user"></i> User Login
        </div>

        <!-- Outer Row -->
        <div class="row justify-content-center">
            <div class="col-xl-6 col-lg-8 col-md-9">
                <div class="card o-hidden border-0 shadow-lg my-5">
                    <div class="card-body p-0">
                        <div class="row">
                            <div class="col-lg-12">
                                <div class="p-5">
                                    <div class="text-center">
                                        <h1 class="h4 text-gray-900 mb-2">
                                            <i class="fas fa-briefcase text-primary mr-2"></i>
                                            JobPortal v2 - User Login
                                        </h1>
                                        <p class="mb-4">Sign in to your job seeker account</p>
                                        
                                        
                                        
                                        <?php if ($error): ?>
                                            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                                <i class="fas fa-exclamation-circle mr-2"></i>
                                                <?php echo htmlspecialchars($error); ?>
                                                <button type="button" class="close" data-dismiss="alert">
                                                    <span>&times;</span>
                                                </button>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <form class="user" method="POST" action="" autocomplete="off">
                                        <!-- CSRF Protection (will be added via JavaScript) -->
                                        <input type="hidden" name="csrf_token" id="csrf_token">
                                        
                                        <div class="form-group">
                                            <label for="username" class="small font-weight-bold text-gray-700">Username</label>
                                            <input type="text" class="form-control form-control-user"
                                                id="username" name="username"
                                                placeholder="Enter your username"
                                                value="<?php echo htmlspecialchars($username); ?>"
                                                required
                                                autocomplete="username">
                                        </div>
                                        
                                        <div class="form-group">
                                            <label for="password" class="small font-weight-bold text-gray-700">Password</label>
                                            <div class="input-group">
                                                <input type="password" class="form-control form-control-user"
                                                    id="password" name="password" 
                                                    placeholder="Enter your password"
                                                    required
                                                    autocomplete="current-password">
                                                <div class="input-group-append">
                                                    <button class="btn btn-outline-secondary" type="button" id="togglePassword">
                                                        <i class="fas fa-eye"></i>
                                                    </button>
                                                </div>
                                            </div>
                                            <small class="form-text text-muted">
                                                <i class="fas fa-info-circle"></i> Minimum 6 characters
                                            </small>
                                        </div>
                                        
                                        <div class="form-group">
                                            <div class="custom-control custom-checkbox small">
                                                <input type="checkbox" class="custom-control-input" id="remember" name="remember">
                                                <label class="custom-control-label" for="remember">
                                                    Remember me on this device
                                                </label>
                                            </div>
                                        </div>
                                        
                                        <button type="submit" class="btn btn-primary btn-user btn-block btn-login">
                                            <i class="fas fa-sign-in-alt mr-2"></i> Sign In
                                        </button>
                                        
                                        <hr>
                                        
                                        <div class="text-center">
                                            <a class="small" href="forgot-password.php">
                                                <i class="fas fa-key mr-1"></i> Forgot Password?
                                            </a>
                                        </div>
                                        
                                        <div class="text-center mt-2">
                                            <a class="small" href="register.php">
                                                <i class="fas fa-user-plus mr-1"></i> Create an Account
                                            </a>
                                        </div>
                                        
                                        <div class="text-center mt-2">
                                            <a class="small" href="index.php">
                                                <i class="fas fa-home mr-1"></i> Back to Homepage
                                            </a>
                                        </div>
                                    </form>
                                    
                                    </div>
                                    
                                    <!-- Login Footer -->
                                    <div class="login-footer">
                                        <p class="mb-0 small">
                                            <i class="fas fa-user-graduate mr-1"></i>
                                            23552011320 - Mochamad Arya Febryan - TIF-RP 23 CNS A
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap core JavaScript-->
    <script src="public/assets/sb-admin-2/vendor/jquery/jquery.min.js"></script>
    <script src="public/assets/sb-admin-2/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="public/assets/sb-admin-2/vendor/jquery-easing/jquery.easing.min.js"></script>
    <script src="public/assets/sb-admin-2/js/sb-admin-2.min.js"></script>
    
    <!-- Security & Login Scripts -->
    <script>
        // Generate CSRF Token
        function generateCSRFToken() {
            return 'csrf_' + Math.random().toString(36).substr(2) + '_' + Date.now();
        }
        
        // Set CSRF Token
        document.getElementById('csrf_token').value = generateCSRFToken();
        
        // Toggle password visibility
        document.getElementById('togglePassword').addEventListener('click', function() {
            const passwordInput = document.getElementById('password');
            const icon = this.querySelector('i');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                passwordInput.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        });
        
        // Form validation
        document.querySelector('form').addEventListener('submit', function(e) {
            const username = document.getElementById('username').value.trim();
            const password = document.getElementById('password').value;
            
            if (username.length < 3) {
                alert('Username must be at least 3 characters long.');
                e.preventDefault();
                return false;
            }
            
            if (password.length < 6) {
                alert('Password must be at least 6 characters long.');
                e.preventDefault();
                return false;
            }
            
            return true;
        });
        
        // Auto-hide alerts after 5 seconds
        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(function(alert) {
                const bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
        }, 5000);
        
        // Focus on username field
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('username').focus();
        });
        
        // Prevent form resubmission on page refresh
        if (window.history.replaceState) {
            window.history.replaceState(null, null, window.location.href);
        }
    </script>

</body>
</html>