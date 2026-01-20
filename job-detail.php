<?php
// job-detail.php - Detail Lowongan dengan Keamanan dan Resume Upload
session_start();

// ============================================
// KEAMANAN INFORMASI
// ============================================

// Validasi session user
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'user') {
    header('Location: login.php');
    exit();
}

// Security headers
header("X-Frame-Options: DENY");
header("X-XSS-Protection: 1; mode=block");

// Include database
require_once 'config/database.php';

// STUDENT INFORMATION
$student_info = [
    'nim' => '23552011320',
    'nama' => 'Mochamad Arya Febryan',
    'kelas' => 'TIF-RP 23 CNS A',
    'mata_kuliah' => 'Pemrograman Web 1 - UAS',
    'tahun' => date('Y')
];

// Get job ID
$job_id = intval($_GET['id'] ?? 0);
if ($job_id <= 0) {
    header('Location: jobs.php');
    exit();
}

// Get job details
try {
    $stmt = $pdo->prepare("SELECT j.*, c.name as company_name, c.logo as company_logo, 
                                  c.description as company_desc, c.website as company_website,
                                  c.address as company_address, c.email as company_email
                           FROM jobs j 
                           JOIN companies c ON j.company_id = c.id 
                           WHERE j.id = ? AND j.status = 'active'");
    $stmt->execute([$job_id]);
    $job = $stmt->fetch();
    
    if (!$job) {
        header('Location: jobs.php');
        exit();
    }
} catch (PDOException $e) {
    header('Location: jobs.php');
    exit();
}

// Check if user already applied
$user_id = $_SESSION['user_id'];
try {
    $stmt = $pdo->prepare("SELECT id, status, applied_at, resume_id FROM applications 
                          WHERE user_id = ? AND job_id = ? LIMIT 1");
    $stmt->execute([$user_id, $job_id]);
    $application = $stmt->fetch();
} catch (PDOException $e) {
    $application = null;
}

// Get user's resumes for dropdown
$resumes_stmt = $pdo->prepare("SELECT * FROM user_resumes WHERE user_id = ? ORDER BY is_default DESC");
$resumes_stmt->execute([$user_id]);
$user_resumes = $resumes_stmt->fetchAll(PDO::FETCH_ASSOC);

// Check if user has resume
$has_resume = count($user_resumes) > 0;

// Process application
$error = '';
$success = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['apply'])) {
    // CSRF protection
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $error = 'Token keamanan tidak valid';
    } else {
        $cover_letter = trim($_POST['cover_letter'] ?? '');
        $resume_id = $_POST['resume_id'] ?? null;
        
        if (empty($cover_letter) || strlen($cover_letter) < 50) {
            $error = 'Surat lamaran minimal 50 karakter';
        } elseif ($application) {
            $error = 'Anda sudah melamar pekerjaan ini';
        } elseif (!$has_resume && empty($resume_id)) {
            $error = 'Silakan upload resume terlebih dahulu atau pilih resume yang tersedia';
        } else {
            try {
                // Get resume path if selected
                $resume_path = null;
                if ($resume_id) {
                    $resume_stmt = $pdo->prepare("SELECT file_path FROM user_resumes WHERE id = ? AND user_id = ?");
                    $resume_stmt->execute([$resume_id, $user_id]);
                    $resume_data = $resume_stmt->fetch();
                    
                    if ($resume_data) {
                        $resume_path = $resume_data['file_path'];
                    }
                }
                
                // Start transaction
                $pdo->beginTransaction();
                
                // Insert application with resume info
                $stmt = $pdo->prepare("INSERT INTO applications (user_id, job_id, cover_letter, resume_id, resume_path, status, applied_at) 
                                      VALUES (?, ?, ?, ?, ?, 'pending', NOW())");
                $stmt->execute([$user_id, $job_id, $cover_letter, $resume_id, $resume_path]);
                
                // Update applicant count
                $stmt = $pdo->prepare("UPDATE jobs SET applicants = applicants + 1 WHERE id = ?");
                $stmt->execute([$job_id]);
                
                $pdo->commit();
                
                $success = 'Lamaran berhasil dikirim!';
                $application = [
                    'id' => $pdo->lastInsertId(), 
                    'status' => 'pending', 
                    'applied_at' => date('Y-m-d H:i:s'),
                    'resume_id' => $resume_id
                ];
                
                // Log application
                $log_entry = date('Y-m-d H:i:s') . " | User: $user_id | Job: $job_id | Action: Application_Submitted | Resume: $resume_id" . PHP_EOL;
                @file_put_contents(__DIR__ . '/logs/applications.log', $log_entry, FILE_APPEND | LOCK_EX);
                
            } catch (PDOException $e) {
                $pdo->rollBack();
                $error = 'Gagal mengirim lamaran. Silakan coba lagi.';
                error_log("Application error: " . $e->getMessage());
            }
        }
    }
}

// Generate CSRF token
$csrf_token = bin2hex(random_bytes(32));
$_SESSION['csrf_token'] = $csrf_token;

$nonce = base64_encode(random_bytes(16));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($job['title']); ?> - JobPortal v2</title>
    
    <!-- Bootstrap CSS dengan SRI -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" 
          rel="stylesheet" 
          integrity="sha384-9ndCyUaIbzAi2FUVXJi0CjmCapSmO7SnpJef0486qhLnuZ2cdeRhO02iuK6FUUVM" 
          crossorigin="anonymous">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" 
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" 
          integrity="sha512-iecdLmaskl7CVkqkXNQ/ZH/XLlvWZOJyj7Yy7tcenmpD1ypASozpmT/E0iPtmFIB46ZmdtAc9eNBvH0H/ZpiBw==" 
          crossorigin="anonymous">
    
    <style nonce="<?php echo $nonce; ?>">
        .job-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 40px 0;
            border-radius: 0 0 20px 20px;
            margin-bottom: 30px;
        }
        
        .company-logo {
            width: 100px;
            height: 100px;
            border-radius: 10px;
            background: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 40px;
            color: #667eea;
            margin-bottom: 20px;
        }
        
        .job-detail-card {
            border: 1px solid #dee2e6;
            border-radius: 10px;
            padding: 25px;
            margin-bottom: 20px;
            background: white;
        }
        
        .job-info-item {
            display: flex;
            align-items: center;
            margin-bottom: 10px;
        }
        
        .job-info-item i {
            width: 20px;
            margin-right: 10px;
            color: #667eea;
        }
        
        .status-badge {
            padding: 5px 15px;
            border-radius: 20px;
            font-weight: 500;
        }
        
        .status-pending { background: #fef3c7; color: #92400e; }
        .status-accepted { background: #d1fae5; color: #065f46; }
        .status-rejected { background: #fee2e2; color: #991b1b; }
        
        .security-note {
            background: #f8f9fa;
            border-left: 4px solid #28a745;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
        }
        
        textarea {
            min-height: 150px;
            resize: vertical;
        }
        
        .company-card {
            border: 2px solid #e9ecef;
            border-radius: 10px;
            padding: 20px;
            background: #f8f9fa;
        }
        
        .resume-option {
            border: 1px solid #dee2e6;
            border-radius: 8px;
            padding: 12px;
            margin-bottom: 10px;
            cursor: pointer;
            transition: all 0.2s;
        }
        
        .resume-option:hover {
            border-color: #667eea;
            background-color: #f8f9ff;
        }
        
        .resume-option.selected {
            border-color: #667eea;
            background-color: #eef2ff;
            border-width: 2px;
        }
        
        .resume-radio {
            margin-right: 10px;
        }
        
        .resume-info {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .default-badge {
            background: #28a745;
            color: white;
            padding: 3px 8px;
            border-radius: 3px;
            font-size: 0.8em;
        }
        
        .resume-file-icon {
            font-size: 20px;
            margin-right: 10px;
            color: #dc3545;
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-light bg-white shadow-sm">
        <div class="container">
            <a class="navbar-brand" href="user-dashboard.php">
                <i class="fas fa-briefcase text-primary"></i> JobPortal
            </a>
            <div>
                <a href="jobs.php" class="btn btn-outline-primary btn-sm me-2">
                    <i class="fas fa-arrow-left me-1"></i>Kembali
                </a>
                <a href="logout.php" class="btn btn-outline-danger btn-sm">
                    <i class="fas fa-sign-out-alt"></i>
                </a>
            </div>
        </div>
    </nav>
    
    <!-- Job Header -->
    <div class="job-header">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-md-2 text-center">
                    <div class="company-logo">
                        <?php if ($job['company_logo']): ?>
                            <img src="<?php echo htmlspecialchars($job['company_logo']); ?>" 
                                 alt="<?php echo htmlspecialchars($job['company_name']); ?>"
                                 style="max-width: 100%; max-height: 100%;">
                        <?php else: ?>
                            <i class="fas fa-building"></i>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="col-md-8">
                    <h1 class="mb-2"><?php echo htmlspecialchars($job['title']); ?></h1>
                    <h4 class="mb-3"><?php echo htmlspecialchars($job['company_name']); ?></h4>
                    <div class="d-flex flex-wrap gap-3">
                        <span class="badge bg-light text-dark">
                            <i class="fas fa-map-marker-alt me-1"></i>
                            <?php echo htmlspecialchars($job['location']); ?>
                        </span>
                        <span class="badge bg-light text-dark">
                            <i class="fas fa-money-bill-wave me-1"></i>
                            Rp <?php echo number_format($job['salary_min'], 0, ',', '.'); ?> - 
                            Rp <?php echo number_format($job['salary_max'], 0, ',', '.'); ?>
                        </span>
                        <span class="badge bg-light text-dark">
                            <i class="fas fa-briefcase me-1"></i>
                            <?php echo htmlspecialchars($job['type']); ?>
                        </span>
                        <span class="badge bg-light text-dark">
                            <i class="fas fa-users me-1"></i>
                            <?php echo $job['applicants']; ?> pelamar
                        </span>
                    </div>
                </div>
                <div class="col-md-2 text-end">
                    <?php if ($application): ?>
                        <span class="status-badge status-<?php echo $application['status']; ?>">
                            <?php 
                            $status_text = [
                                'pending' => 'Dalam Review',
                                'accepted' => 'Diterima',
                                'rejected' => 'Ditolak'
                            ];
                            echo $status_text[$application['status']] ?? $application['status'];
                            ?>
                        </span>
                        <small class="d-block text-light mt-1">
                            <?php echo date('d M Y', strtotime($application['applied_at'])); ?>
                        </small>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <div class="container py-4">
        <!-- Security Note -->
        <div class="security-note">
            <i class="fas fa-shield-alt text-success me-2"></i>
            <strong>Keamanan Data:</strong> Semua informasi yang Anda kirim dienkripsi dan dilindungi. 
            Perusahaan hanya dapat melihat informasi yang Anda izinkan.
        </div>
        
        <!-- Messages -->
        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        
        <div class="row">
            <!-- Job Details -->
            <div class="col-lg-8">
                <div class="job-detail-card">
                    <h4 class="mb-3">
                        <i class="fas fa-info-circle text-primary me-2"></i>
                        Deskripsi Pekerjaan
                    </h4>
                    <div class="job-description">
                        <?php echo nl2br(htmlspecialchars($job['description'])); ?>
                    </div>
                </div>
                
                <div class="job-detail-card">
                    <h4 class="mb-3">
                        <i class="fas fa-tasks text-primary me-2"></i>
                        Persyaratan
                    </h4>
                    <div class="job-requirements">
                        <?php echo nl2br(htmlspecialchars($job['requirements'])); ?>
                    </div>
                </div>
                
                <div class="job-detail-card">
                    <h4 class="mb-3">
                        <i class="fas fa-graduation-cap text-primary me-2"></i>
                        Kualifikasi
                    </h4>
                    <div class="job-qualifications">
                        <?php echo nl2br(htmlspecialchars($job['qualifications'])); ?>
                    </div>
                </div>
                
                <!-- Application Form -->
                <?php if (!$application): ?>
                    <div class="job-detail-card">
                        <h4 class="mb-3">
                            <i class="fas fa-paper-plane text-primary me-2"></i>
                            Kirim Lamaran
                        </h4>
                        
                        <form method="POST" action="" id="applyForm">
                            <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                            
                            <!-- Resume Selection -->
                            <?php if ($has_resume): ?>
                                <div class="mb-4">
                                    <label class="form-label">
                                        <i class="fas fa-file-alt me-1"></i>
                                        Pilih Resume yang Akan Dikirim
                                    </label>
                                    
                                    <?php foreach ($user_resumes as $resume): ?>
                                        <div class="resume-option" onclick="selectResume(<?php echo $resume['id']; ?>)">
                                            <div class="form-check mb-0">
                                                <input class="form-check-input resume-radio" 
                                                       type="radio" 
                                                       name="resume_id" 
                                                       id="resume_<?php echo $resume['id']; ?>" 
                                                       value="<?php echo $resume['id']; ?>"
                                                       <?php echo $resume['is_default'] == 1 ? 'checked' : ''; ?>
                                                       required>
                                                <label class="form-check-label w-100" for="resume_<?php echo $resume['id']; ?>">
                                                    <div class="resume-info">
                                                        <div>
                                                            <i class="fas fa-file-pdf resume-file-icon"></i>
                                                            <strong><?php echo htmlspecialchars($resume['file_name']); ?></strong>
                                                            <?php if ($resume['is_default'] == 1): ?>
                                                                <span class="default-badge ms-2">Default</span>
                                                            <?php endif; ?>
                                                        </div>
                                                        <div class="text-muted small">
                                                            <i class="fas fa-calendar me-1"></i>
                                                            <?php echo date('d M Y', strtotime($resume['uploaded_at'])); ?>
                                                        </div>
                                                    </div>
                                                </label>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                    
                                    <div class="mt-2 text-end">
                                        <a href="resume-upload.php" target="_blank" class="btn btn-sm btn-outline-primary">
                                            <i class="fas fa-plus me-1"></i> Upload Resume Baru
                                        </a>
                                    </div>
                                </div>
                            <?php else: ?>
                                <div class="alert alert-warning">
                                    <i class="fas fa-exclamation-triangle me-2"></i>
                                    <strong>Anda belum memiliki resume!</strong> 
                                    Silakan upload resume terlebih dahulu sebelum melamar pekerjaan.
                                    <div class="mt-2">
                                        <a href="resume-upload.php" class="btn btn-sm btn-primary">
                                            <i class="fas fa-upload me-1"></i> Upload Resume Sekarang
                                        </a>
                                    </div>
                                </div>
                            <?php endif; ?>
                            
                            <!-- Cover Letter -->
                            <div class="mb-4">
                                <label class="form-label">Surat Lamaran (Cover Letter)</label>
                                <textarea class="form-control" name="cover_letter" 
                                          id="cover_letter"
                                          placeholder="Tuliskan mengapa Anda cocok untuk posisi ini..."
                                          required minlength="50" maxlength="2000"><?php 
                                    echo htmlspecialchars($_POST['cover_letter'] ?? ''); 
                                ?></textarea>
                                <div class="form-text d-flex justify-content-between">
                                    <span>Minimal 50 karakter. Jelaskan keahlian dan pengalaman Anda.</span>
                                    <span id="charCount">0/2000 karakter</span>
                                </div>
                            </div>
                            
                            <!-- Confirmation -->
                            <div class="mb-4">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="confirmData" required>
                                    <label class="form-check-label" for="confirmData">
                                        Saya menyatakan bahwa data yang saya berikan adalah benar dan 
                                        saya bersedia jika dilakukan verifikasi.
                                    </label>
                                </div>
                            </div>
                            
                            <!-- Submit Button -->
                            <?php if ($has_resume): ?>
                                <button type="submit" name="apply" class="btn btn-primary btn-lg w-100" id="submitBtn">
                                    <i class="fas fa-paper-plane me-2"></i>Kirim Lamaran
                                </button>
                            <?php else: ?>
                                <button type="button" class="btn btn-secondary btn-lg w-100" disabled>
                                    <i class="fas fa-exclamation-circle me-2"></i>Upload Resume Dahulu
                                </button>
                            <?php endif; ?>
                        </form>
                    </div>
                <?php else: ?>
                    <div class="job-detail-card text-center">
                        <i class="fas fa-check-circle fa-3x text-success mb-3"></i>
                        <h4>Lamaran Telah Dikirim</h4>
                        <p class="text-muted">
                            Anda telah melamar pekerjaan ini pada 
                            <?php echo date('d F Y H:i', strtotime($application['applied_at'])); ?>
                        </p>
                        
                        <?php if ($application['resume_id']): ?>
                            <?php 
                            $resume_stmt = $pdo->prepare("SELECT file_name FROM user_resumes WHERE id = ?");
                            $resume_stmt->execute([$application['resume_id']]);
                            $used_resume = $resume_stmt->fetch();
                            ?>
                            <div class="alert alert-info d-inline-block">
                                <i class="fas fa-file-alt me-2"></i>
                                Resume yang dikirim: <strong><?php echo htmlspecialchars($used_resume['file_name'] ?? 'Tidak diketahui'); ?></strong>
                            </div>
                        <?php endif; ?>
                        
                        <a href="applications.php" class="btn btn-outline-primary mt-2">
                            <i class="fas fa-list me-2"></i>Lihat Semua Lamaran
                        </a>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- Company Info & Details -->
            <div class="col-lg-4">
                <!-- Company Card -->
                <div class="company-card mb-4">
                    <h5 class="mb-3">
                        <i class="fas fa-building text-primary me-2"></i>
                        Tentang Perusahaan
                    </h5>
                    <p class="text-muted"><?php echo htmlspecialchars($job['company_name']); ?></p>
                    
                    <?php if ($job['company_desc']): ?>
                        <p><?php echo nl2br(htmlspecialchars(substr($job['company_desc'], 0, 200))); ?>...</p>
                    <?php endif; ?>
                    
                    <div class="mt-3">
                        <?php if ($job['company_website']): ?>
                            <div class="job-info-item">
                                <i class="fas fa-globe"></i>
                                <a href="<?php echo htmlspecialchars($job['company_website']); ?>" 
                                   target="_blank" rel="noopener noreferrer">
                                    <?php echo parse_url($job['company_website'], PHP_URL_HOST); ?>
                                </a>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($job['company_email']): ?>
                            <div class="job-info-item">
                                <i class="fas fa-envelope"></i>
                                <span><?php echo htmlspecialchars($job['company_email']); ?></span>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($job['company_address']): ?>
                            <div class="job-info-item">
                                <i class="fas fa-map-marker-alt"></i>
                                <span><?php echo htmlspecialchars($job['company_address']); ?></span>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Job Details -->
                <div class="job-detail-card">
                    <h5 class="mb-3">
                        <i class="fas fa-info-circle text-primary me-2"></i>
                        Detail Pekerjaan
                    </h5>
                    
                    <div class="job-info-item">
                        <i class="fas fa-briefcase"></i>
                        <div>
                            <strong>Jenis Pekerjaan</strong>
                            <div><?php echo htmlspecialchars($job['type']); ?></div>
                        </div>
                    </div>
                    
                    <div class="job-info-item">
                        <i class="fas fa-map-marker-alt"></i>
                        <div>
                            <strong>Lokasi</strong>
                            <div><?php echo htmlspecialchars($job['location']); ?></div>
                        </div>
                    </div>
                    
                    <div class="job-info-item">
                        <i class="fas fa-money-bill-wave"></i>
                        <div>
                            <strong>Gaji</strong>
                            <div>
                                Rp <?php echo number_format($job['salary_min'], 0, ',', '.'); ?> - 
                                Rp <?php echo number_format($job['salary_max'], 0, ',', '.'); ?>
                            </div>
                        </div>
                    </div>
                    
                    <div class="job-info-item">
                        <i class="fas fa-calendar"></i>
                        <div>
                            <strong>Tanggal Posting</strong>
                            <div><?php echo date('d F Y', strtotime($job['created_at'])); ?></div>
                        </div>
                    </div>
                    
                    <div class="job-info-item">
                        <i class="fas fa-clock"></i>
                        <div>
                            <strong>Tenggat Waktu</strong>
                            <div>
                                <?php if ($job['deadline']): ?>
                                    <?php echo date('d F Y', strtotime($job['deadline'])); ?>
                                <?php else: ?>
                                    Tidak ditentukan
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    
                    <div class="job-info-item">
                        <i class="fas fa-users"></i>
                        <div>
                            <strong>Pelamar</strong>
                            <div><?php echo $job['applicants']; ?> orang</div>
                        </div>
                    </div>
                </div>
                
                <!-- Resume Info -->
                <div class="job-detail-card bg-light">
                    <h6>
                        <i class="fas fa-file-alt text-primary me-2"></i>
                        Status Resume Anda
                    </h6>
                    <div class="d-flex align-items-center mb-2">
                        <div class="me-2">
                            <?php if ($has_resume): ?>
                                <i class="fas fa-check-circle text-success fa-lg"></i>
                            <?php else: ?>
                                <i class="fas fa-times-circle text-danger fa-lg"></i>
                            <?php endif; ?>
                        </div>
                        <div>
                            <strong>
                                <?php echo $has_resume ? 'Resume tersedia' : 'Belum ada resume'; ?>
                            </strong>
                            <div class="small text-muted">
                                <?php echo $has_resume ? count($user_resumes) . ' resume tersimpan' : 'Upload resume untuk melamar'; ?>
                            </div>
                        </div>
                    </div>
                    <a href="resume-upload.php" class="btn btn-sm btn-outline-primary w-100">
                        <i class="fas fa-cog me-1"></i> Kelola Resume
                    </a>
                </div>
                
                <!-- Student Info -->
                <div class="job-detail-card bg-dark text-white">
                    <h6 class="mb-2">
                        <i class="fas fa-user-graduate me-2"></i>
                        Informasi Mahasiswa
                    </h6>
                    <p class="small mb-1"><?php echo $student_info['nama']; ?></p>
                    <p class="small mb-1">NIM: <?php echo $student_info['nim']; ?></p>
                    <p class="small mb-0"><?php echo $student_info['mata_kuliah']; ?></p>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Footer -->
    <footer class="bg-dark text-white py-4 mt-5">
        <div class="container">
            <div class="row">
                <div class="col-md-6">
                    <h6>JobPortal v2</h6>
                    <p class="small mb-0">Sistem pencarian kerja dengan implementasi keamanan informasi.</p>
                </div>
                <div class="col-md-6 text-end">
                    <p class="small mb-0">
                        &copy; <?php echo date('Y'); ?> - 
                        <?php echo $student_info['nama']; ?> - 
                        UAS Pemrograman Web 1
                    </p>
                </div>
            </div>
        </div>
    </footer>
    
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js" 
            integrity="sha384-geWF76RCwLtnZ8qwWowPQNguL3RmwHVBC9FhGdlKrxdiJJigb/j/68SIy3Te4Bkz" 
            crossorigin="anonymous"></script>
    
    <!-- Application Scripts -->
    <script nonce="<?php echo $nonce; ?>">
        // Form validation
        document.getElementById('applyForm')?.addEventListener('submit', function(e) {
            const coverLetter = this.querySelector('textarea[name="cover_letter"]');
            const confirmBox = this.querySelector('#confirmData');
            const resumeSelected = this.querySelector('input[name="resume_id"]:checked');
            
            if (!coverLetter || coverLetter.value.length < 50) {
                e.preventDefault();
                alert('Surat lamaran minimal 50 karakter.');
                return false;
            }
            
            if (!confirmBox.checked) {
                e.preventDefault();
                alert('Anda harus menyetujui pernyataan data.');
                return false;
            }
            
            if (!resumeSelected) {
                e.preventDefault();
                alert('Silakan pilih resume yang akan dikirim.');
                return false;
            }
            
            // Show loading
            const submitBtn = this.querySelector('button[type="submit"]');
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Mengirim...';
            submitBtn.disabled = true;
            
            return true;
        });
        
        // Character counter for cover letter
        const textarea = document.querySelector('textarea[name="cover_letter"]');
        if (textarea) {
            const counter = document.getElementById('charCount');
            
            textarea.addEventListener('input', function() {
                counter.textContent = this.value.length + '/2000 karakter';
                
                // Change color if near limit
                if (this.value.length > 1900) {
                    counter.style.color = '#dc3545';
                } else if (this.value.length > 1500) {
                    counter.style.color = '#ffc107';
                } else {
                    counter.style.color = '#6c757d';
                }
            });
            
            // Trigger initial count
            textarea.dispatchEvent(new Event('input'));
        }
        
        // Select resume with visual feedback
        function selectResume(resumeId) {
            // Uncheck all radio buttons
            document.querySelectorAll('input[name="resume_id"]').forEach(radio => {
                radio.checked = false;
            });
            
            // Check the selected one
            const selectedRadio = document.getElementById('resume_' + resumeId);
            selectedRadio.checked = true;
            
            // Update visual selection
            document.querySelectorAll('.resume-option').forEach(option => {
                option.classList.remove('selected');
            });
            
            selectedRadio.closest('.resume-option').classList.add('selected');
            
            // Auto-scroll to confirm section
            document.getElementById('confirmData')?.scrollIntoView({ 
                behavior: 'smooth', 
                block: 'center' 
            });
        }
        
        // Initialize resume selection on page load
        document.addEventListener('DOMContentLoaded', function() {
            // Find checked resume and mark as selected
            const checkedRadio = document.querySelector('input[name="resume_id"]:checked');
            if (checkedRadio) {
                checkedRadio.closest('.resume-option').classList.add('selected');
            }
            
            // Auto-select first resume if none selected
            const firstRadio = document.querySelector('input[name="resume_id"]');
            if (firstRadio && !checkedRadio) {
                firstRadio.checked = true;
                firstRadio.closest('.resume-option').classList.add('selected');
            }
        });
        
        // Security logging
        console.log('%c🔐 Job Detail Security Active', 'color: #10b981; font-weight: bold;');
        console.log('Job ID:', <?php echo $job_id; ?>);
        console.log('Company:', '<?php echo htmlspecialchars($job['company_name']); ?>');
        console.log('CSRF Token:', 'Generated');
        console.log('User Resumes:', <?php echo count($user_resumes); ?>);
        
        // Prevent copy-paste of email (basic protection)
        document.addEventListener('copy', function(e) {
            if (e.target.tagName === 'A' && e.target.href.includes('mailto:')) {
                e.preventDefault();
                alert('Email perusahaan dilindungi dari penyalinan otomatis.');
            }
        });
    </script>
</body>
</html>