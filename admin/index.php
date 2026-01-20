<?php
// admin/index.php - ADMIN LOGIN ONLY
session_start();

// Redirect jika sudah login admin
if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') {
    header('Location: dashboard.php');
    exit();
}

// Process admin login
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');
    
    // Hardcoded admin credentials (ubah sebelum deploy!)
    $admin_user = 'admin';
    $admin_pass = 'Admin@JobPortal2024'; // GANTI INI!
    
    if ($username === $admin_user && $password === $admin_pass) {
        $_SESSION['user_id'] = 1;
        $_SESSION['username'] = 'admin';
        $_SESSION['role'] = 'admin';
        $_SESSION['full_name'] = 'System Administrator';
        header('Location: dashboard.php');
        exit();
    } else {
        $error = 'Invalid admin credentials!';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>JobPortal v2 - Admin Login</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { 
            font-family: 'Segoe UI', sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .admin-login-box {
            background: white;
            padding: 40px;
            border-radius: 15px;
            box-shadow: 0 15px 35px rgba(0,0,0,0.2);
            width: 100%;
            max-width: 400px;
        }
        .admin-logo {
            text-align: center;
            margin-bottom: 30px;
        }
        .admin-logo h1 {
            color: #667eea;
            font-size: 24px;
            margin-bottom: 5px;
        }
        .admin-logo p {
            color: #666;
            font-size: 14px;
        }
        .form-group { margin-bottom: 20px; }
        .form-control {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 14px;
            transition: border 0.3s;
        }
        .form-control:focus {
            border-color: #667eea;
            outline: none;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }
        .btn-admin {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            padding: 12px;
            width: 100%;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: transform 0.2s;
        }
        .btn-admin:hover {
            transform: translateY(-2px);
        }
        .alert {
            padding: 10px 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
        }
        .alert-danger {
            background: #fee;
            color: #c33;
            border: 1px solid #fcc;
        }
        .security-note {
            margin-top: 20px;
            padding-top: 15px;
            border-top: 1px solid #eee;
            text-align: center;
            font-size: 12px;
            color: #888;
        }
        .security-note i {
            color: #28a745;
            margin-right: 5px;
        }
    </style>
</head>
<body>
    <div class="admin-login-box">
        <div class="admin-logo">
            <h1>🔒 Admin Portal</h1>
            <p>JobPortal v2 - System Administration</p>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-triangle"></i> <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>
        
        <form method="POST" action="">
            <div class="form-group">
                <input type="text" class="form-control" name="username" 
                       placeholder="Admin Username" required autofocus>
            </div>
            <div class="form-group">
                <input type="password" class="form-control" name="password" 
                       placeholder="Admin Password" required>
            </div>
            <button type="submit" class="btn-admin">
                <i class="fas fa-sign-in-alt"></i> Login as Administrator
            </button>
        </form>
        
        <div class="security-note">
            <i class="fas fa-shield-alt"></i> Restricted Access • Authorized Personnel Only
        </div>
    </div>
</body>
</html>