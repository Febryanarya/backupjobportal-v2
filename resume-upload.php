<?php
session_start();
require_once 'config/database.php';

// Cek login
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$message = '';
$error = '';

// Handle file upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['resume'])) {
    $file = $_FILES['resume'];
    
    // Validasi file
    $allowed_types = ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
    $max_size = 5 * 1024 * 1024; // 5MB
    
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error = "Error uploading file. Code: " . $file['error'];
    } elseif (!in_array($file['type'], $allowed_types)) {
        $error = "Only PDF and DOC/DOCX files are allowed.";
    } elseif ($file['size'] > $max_size) {
        $error = "File size too large. Maximum 5MB.";
    } else {
        // Generate unique filename
        $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
        $new_filename = 'resume_' . $user_id . '_' . time() . '.' . $extension;
        $upload_path = 'uploads/resumes/' . $new_filename;
        
        // Create directory if not exists
        if (!is_dir('uploads/resumes')) {
            mkdir('uploads/resumes', 0777, true);
        }
        
        if (move_uploaded_file($file['tmp_name'], $upload_path)) {
            // Save to database
            $stmt = $pdo->prepare("INSERT INTO user_resumes (user_id, file_name, file_path, file_size, file_type, is_default) 
                                   VALUES (?, ?, ?, ?, ?, ?)");
            
            // Set as default if first resume
            $is_default = 0;
            $check_stmt = $pdo->prepare("SELECT COUNT(*) FROM user_resumes WHERE user_id = ?");
            $check_stmt->execute([$user_id]);
            $count = $check_stmt->fetchColumn();
            
            if ($count == 0) {
                $is_default = 1;
            }
            
            $stmt->execute([
                $user_id,
                $file['name'],
                $upload_path,
                $file['size'],
                $file['type'],
                $is_default
            ]);
            
            $message = "Resume uploaded successfully!";
            
            // Update user's default resume in users table
            if ($is_default == 1) {
                $update_stmt = $pdo->prepare("UPDATE users SET resume_path = ? WHERE id = ?");
                $update_stmt->execute([$upload_path, $user_id]);
            }
        } else {
            $error = "Failed to upload file. Please try again.";
        }
    }
}

// Get user's resumes
$resumes_stmt = $pdo->prepare("SELECT * FROM user_resumes WHERE user_id = ? ORDER BY is_default DESC, uploaded_at DESC");
$resumes_stmt->execute([$user_id]);
$resumes = $resumes_stmt->fetchAll(PDO::FETCH_ASSOC);

// Set default resume
if (isset($_POST['set_default'])) {
    $resume_id = $_POST['resume_id'];
    
    // Reset all to non-default
    $reset_stmt = $pdo->prepare("UPDATE user_resumes SET is_default = 0 WHERE user_id = ?");
    $reset_stmt->execute([$user_id]);
    
    // Set selected as default
    $set_stmt = $pdo->prepare("UPDATE user_resumes SET is_default = 1 WHERE id = ? AND user_id = ?");
    $set_stmt->execute([$resume_id, $user_id]);
    
    // Update users table
    $get_path_stmt = $pdo->prepare("SELECT file_path FROM user_resumes WHERE id = ?");
    $get_path_stmt->execute([$resume_id]);
    $resume_path = $get_path_stmt->fetchColumn();
    
    $update_user_stmt = $pdo->prepare("UPDATE users SET resume_path = ? WHERE id = ?");
    $update_user_stmt->execute([$resume_path, $user_id]);
    
    header("Location: resume-upload.php?success=default_updated");
    exit();
}

// Delete resume
if (isset($_GET['delete'])) {
    $delete_id = $_GET['delete'];
    
    // Get file path first
    $get_stmt = $pdo->prepare("SELECT file_path, is_default FROM user_resumes WHERE id = ? AND user_id = ?");
    $get_stmt->execute([$delete_id, $user_id]);
    $resume_data = $get_stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($resume_data) {
        // Delete file
        if (file_exists($resume_data['file_path'])) {
            unlink($resume_data['file_path']);
        }
        
        // Delete from database
        $del_stmt = $pdo->prepare("DELETE FROM user_resumes WHERE id = ? AND user_id = ?");
        $del_stmt->execute([$delete_id, $user_id]);
        
        // If deleted resume was default, set another as default
        if ($resume_data['is_default'] == 1) {
            $new_default_stmt = $pdo->prepare("SELECT id FROM user_resumes WHERE user_id = ? LIMIT 1");
            $new_default_stmt->execute([$user_id]);
            $new_default_id = $new_default_stmt->fetchColumn();
            
            if ($new_default_id) {
                $update_default_stmt = $pdo->prepare("UPDATE user_resumes SET is_default = 1 WHERE id = ?");
                $update_default_stmt->execute([$new_default_id]);
                
                // Update users table
                $get_new_path = $pdo->prepare("SELECT file_path FROM user_resumes WHERE id = ?");
                $get_new_path->execute([$new_default_id]);
                $new_path = $get_new_path->fetchColumn();
                
                $update_user_stmt = $pdo->prepare("UPDATE users SET resume_path = ? WHERE id = ?");
                $update_user_stmt->execute([$new_path, $user_id]);
            } else {
                // No resumes left, clear from users table
                $clear_stmt = $pdo->prepare("UPDATE users SET resume_path = NULL WHERE id = ?");
                $clear_stmt->execute([$user_id]);
            }
        }
        
        header("Location: resume-upload.php?success=deleted");
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Upload Resume - Job Portal</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .resume-container {
            max-width: 800px;
            margin: 0 auto;
            padding: 20px;
        }
        .upload-box {
            border: 2px dashed #007bff;
            padding: 40px;
            text-align: center;
            border-radius: 10px;
            margin-bottom: 30px;
            background: #f8f9fa;
        }
        .resume-list {
            margin-top: 30px;
        }
        .resume-item {
            border: 1px solid #ddd;
            padding: 15px;
            margin-bottom: 10px;
            border-radius: 5px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .resume-info {
            flex: 1;
        }
        .resume-actions {
            display: flex;
            gap: 10px;
        }
        .default-badge {
            background: #28a745;
            color: white;
            padding: 3px 8px;
            border-radius: 3px;
            font-size: 0.8em;
        }
        .file-icon {
            font-size: 24px;
            margin-right: 10px;
        }
        .progress-bar {
            height: 20px;
            background: #e9ecef;
            border-radius: 10px;
            margin: 10px 0;
            overflow: hidden;
        }
        .progress-fill {
            height: 100%;
            background: #007bff;
            transition: width 0.3s;
        }
    </style>
</head>
<body>
    <?php include 'includes/header.php'; ?>
    
    <div class="container resume-container">
        <h1><i class="fas fa-file-upload"></i> Manage Your Resumes</h1>
        <p class="lead">Upload and manage your CV/resume files. You can have multiple resumes.</p>
        
        <?php if ($message): ?>
            <div class="alert alert-success"><?php echo $message; ?></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <?php if (isset($_GET['success'])): ?>
            <div class="alert alert-success">
                <?php 
                if ($_GET['success'] == 'default_updated') echo "Default resume updated!";
                if ($_GET['success'] == 'deleted') echo "Resume deleted successfully!";
                ?>
            </div>
        <?php endif; ?>
        
        <!-- Upload Form -->
        <div class="upload-box">
            <h3><i class="fas fa-cloud-upload-alt"></i> Upload New Resume</h3>
            <p>Supported formats: PDF, DOC, DOCX (Max 5MB)</p>
            
            <form action="" method="POST" enctype="multipart/form-data" id="uploadForm">
                <div class="form-group">
                    <input type="file" name="resume" id="resume" class="form-control-file" required accept=".pdf,.doc,.docx">
                    <small class="form-text text-muted">Choose your resume file</small>
                </div>
                
                <div class="progress-bar" id="progressBar" style="display:none;">
                    <div class="progress-fill" id="progressFill"></div>
                </div>
                
                <button type="submit" class="btn btn-primary btn-lg">
                    <i class="fas fa-upload"></i> Upload Resume
                </button>
            </form>
        </div>
        
        <!-- Resume List -->
        <div class="resume-list">
            <h3><i class="fas fa-folder-open"></i> Your Resumes (<?php echo count($resumes); ?>)</h3>
            
            <?php if (count($resumes) > 0): ?>
                <div class="alert alert-info">
                    <i class="fas fa-info-circle"></i> <strong>Default Resume:</strong> Will be used when applying to jobs unless you choose another.
                </div>
                
                <?php foreach ($resumes as $resume): ?>
                    <div class="resume-item">
                        <div class="resume-info">
                            <div>
                                <i class="fas fa-file-pdf file-icon text-danger"></i>
                                <strong><?php echo htmlspecialchars($resume['file_name']); ?></strong>
                                <?php if ($resume['is_default'] == 1): ?>
                                    <span class="default-badge ml-2">Default</span>
                                <?php endif; ?>
                            </div>
                            <div class="text-muted">
                                <small>
                                    Uploaded: <?php echo date('d M Y, H:i', strtotime($resume['uploaded_at'])); ?> | 
                                    Size: <?php echo round($resume['file_size'] / 1024, 2); ?> KB | 
                                    Type: <?php echo strtoupper(pathinfo($resume['file_name'], PATHINFO_EXTENSION)); ?>
                                </small>
                            </div>
                        </div>
                        
                        <div class="resume-actions">
                            <?php if ($resume['is_default'] == 0): ?>
                                <form action="" method="POST" style="display:inline;">
                                    <input type="hidden" name="resume_id" value="<?php echo $resume['id']; ?>">
                                    <button type="submit" name="set_default" class="btn btn-sm btn-outline-primary">
                                        <i class="fas fa-star"></i> Set as Default
                                    </button>
                                </form>
                            <?php endif; ?>
                            
                            <a href="<?php echo $resume['file_path']; ?>" target="_blank" class="btn btn-sm btn-outline-success">
                                <i class="fas fa-eye"></i> View
                            </a>
                            
                            <a href="<?php echo $resume['file_path']; ?>" download class="btn btn-sm btn-outline-secondary">
                                <i class="fas fa-download"></i> Download
                            </a>
                            
                            <a href="?delete=<?php echo $resume['id']; ?>" 
                               class="btn btn-sm btn-outline-danger"
                               onclick="return confirm('Delete this resume?')">
                                <i class="fas fa-trash"></i> Delete
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="alert alert-warning">
                    <i class="fas fa-exclamation-triangle"></i> You haven't uploaded any resumes yet. Upload one to apply for jobs!
                </div>
            <?php endif; ?>
        </div>
        
        <!-- Navigation -->
        <div class="mt-4">
            <a href="profile.php" class="btn btn-outline-primary">
                <i class="fas fa-user"></i> Back to Profile
            </a>
            <a href="jobs.php" class="btn btn-primary">
                <i class="fas fa-briefcase"></i> Browse Jobs
            </a>
        </div>
    </div>
    
    <?php include 'includes/footer.php'; ?>
    
    <script>
        // File upload progress simulation
        document.getElementById('uploadForm').addEventListener('submit', function(e) {
            const fileInput = document.getElementById('resume');
            if (fileInput.files.length > 0) {
                const progressBar = document.getElementById('progressBar');
                const progressFill = document.getElementById('progressFill');
                
                progressBar.style.display = 'block';
                progressFill.style.width = '0%';
                
                // Simulate progress
                let width = 0;
                const interval = setInterval(() => {
                    width += 10;
                    progressFill.style.width = width + '%';
                    
                    if (width >= 90) {
                        clearInterval(interval);
                    }
                }, 100);
            }
        });
    </script>
</body>
</html>