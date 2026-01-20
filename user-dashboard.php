<?php
// user-dashboard.php - Dashboard Pencari Kerja dengan Keamanan
session_start();

// ============================================
// KEAMANAN INFORMASI (ISO 27001 Controls)
// ============================================

// A.9.1 - Access control - Validasi session
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'user') {
    header('Location: ../login.php');
    exit();
}

// A.13.1 - Network security management
header("X-Frame-Options: DENY");
header("X-XSS-Protection: 1; mode=block");
header("X-Content-Type-Options: nosniff");

// A.16.1 - Management of information security incidents
$log_entry = date('Y-m-d H:i:s') . " | User: " . $_SESSION['user_id'] . 
             " | IP: " . $_SERVER['REMOTE_ADDR'] . 
             " | Action: User_Dashboard_Access" . PHP_EOL;
@file_put_contents(__DIR__ . '/../logs/security.log', $log_entry, FILE_APPEND | LOCK_EX);

// Include database connection
require_once '../config/database.php';

// STUDENT INFORMATION (UAS Requirements)
$student_info = [
    'nim' => '23552011320',
    'nama' => 'Mochamad Arya Febryan',
    'kelas' => 'TIF-RP 23 CNS A',
    'mata_kuliah' => 'Pemrograman Web 1 - UAS',
    'tahun' => date('Y')
];

// Get user data
$user_id = $_SESSION['user_id'];
try {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'user'");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch();
    
    if (!$user) {
        session_destroy();
        header('Location: ../login.php');
        exit();
    }
} catch (PDOException $e) {
    error_log("User data error: " . $e->getMessage());
    die("System error. Please try again later.");
}

// Get user applications count
try {
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM applications WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $app_count = $stmt->fetch()['total'];
} catch (PDOException $e) {
    $app_count = 0;
}

// Get recent jobs
try {
    $stmt = $pdo->prepare("SELECT j.*, c.name as company_name FROM jobs j 
                          JOIN companies c ON j.company_id = c.id 
                          WHERE j.status = 'active' 
                          ORDER BY j.created_at DESC LIMIT 5");
    $stmt->execute();
    $recent_jobs = $stmt->fetchAll();
} catch (PDOException $e) {
    $recent_jobs = [];
}

// Get user applications
try {
    $stmt = $pdo->prepare("SELECT a.*, j.title, j.company_id, c.name as company_name 
                          FROM applications a 
                          JOIN jobs j ON a.job_id = j.id 
                          JOIN companies c ON j.company_id = c.id 
                          WHERE a.user_id = ? 
                          ORDER BY a.applied_at DESC LIMIT 5");
    $stmt->execute([$user_id]);
    $applications = $stmt->fetchAll();
} catch (PDOException $e) {
    $applications = [];
}

// Get user statistics for reports card
try {
    $stats_stmt = $pdo->prepare("SELECT 
        COUNT(*) as total_apps,
        SUM(CASE WHEN status = 'accepted' THEN 1 ELSE 0 END) as accepted,
        SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected
        FROM applications WHERE user_id = ?");
    $stats_stmt->execute([$user_id]);
    $app_stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $app_stats = ['total_apps' => 0, 'accepted' => 0, 'rejected' => 0];
}

// Get resume statistics
try {
    $resume_stmt = $pdo->prepare("SELECT COUNT(*) as resume_count FROM user_resumes WHERE user_id = ?");
    $resume_stmt->execute([$user_id]);
    $resume_count = $resume_stmt->fetchColumn();
} catch (PDOException $e) {
    $resume_count = 0;
}

// Security: Nonce for inline scripts
$nonce = base64_encode(random_bytes(16));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    
    <!-- Security Meta Tags -->
    <meta http-equiv="Content-Security-Policy" content="default-src 'self'; script-src 'self' 'nonce-<?php echo $nonce; ?>' https://cdn.jsdelivr.net; style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; img-src 'self' data: https:;">
    
    <title>Dashboard - JobPortal v2</title>
    
    <!-- Bootstrap 5 dengan SRI -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" 
          rel="stylesheet" 
          integrity="sha384-9ndCyUaIbzAi2FUVXJi0CjmCapSmO7SnpJef0486qhLnuZ2cdeRhO02iuK6FUUVM" 
          crossorigin="anonymous">
    
    <!-- Font Awesome dengan SRI -->
    <link rel="stylesheet" 
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" 
          integrity="sha512-iecdLmaskl7CVkqkXNQ/ZH/XLlvWZOJyj7Yy7tcenmpD1ypASozpmT/E0iPtmFIB46ZmdtAc9eNBvH0H/ZpiBw==" 
          crossorigin="anonymous" 
          referrerpolicy="no-referrer">
    
    <!-- Chart.js untuk statistik -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    
    <style nonce="<?php echo $nonce; ?>">
        :root {
            --primary: #2563eb;
            --secondary: #3b82f6;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --dark: #1e293b;
            --light: #f8fafc;
        }
        
        body {
            background-color: #f5f7fb;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        /* Security Badge */
        .security-badge {
            position: fixed;
            bottom: 20px;
            right: 20px;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            padding: 8px 15px;
            border-radius: 25px;
            font-size: 0.75rem;
            font-weight: 500;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
            z-index: 1000;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        /* Sidebar */
        .sidebar {
            background: white;
            min-height: 100vh;
            box-shadow: 0 0 20px rgba(0,0,0,0.05);
            position: fixed;
            width: 250px;
        }
        
        .main-content {
            margin-left: 250px;
            padding: 20px;
        }
        
        .user-avatar {
            width: 70px;
            height: 70px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 28px;
            font-weight: bold;
            margin: 0 auto 15px;
        }
        
        /* Navigation */
        .nav-link {
            color: var(--dark);
            padding: 12px 20px;
            border-radius: 8px;
            margin: 5px 10px;
            transition: all 0.3s;
        }
        
        .nav-link:hover, .nav-link.active {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
        }
        
        /* Cards */
        .stat-card {
            background: white;
            border-radius: 10px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            border-left: 4px solid var(--primary);
            transition: transform 0.3s;
            height: 100%;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
        }
        
        .stat-number {
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--primary);
            margin-bottom: 10px;
        }
        
        .job-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 15px;
            border: 1px solid #e5e7eb;
            transition: all 0.3s;
        }
        
        .job-card:hover {
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            border-color: var(--primary);
        }
        
        /* Application Status */
        .status-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 500;
        }
        
        .status-pending { background: #fef3c7; color: #92400e; }
        .status-reviewed { background: #dbeafe; color: #1e40af; }
        .status-accepted { background: #d1fae5; color: #065f46; }
        .status-rejected { background: #fee2e2; color: #991b1b; }
        
        /* Security Alerts */
        .security-alert {
            background: linear-gradient(135deg, #1e293b, #0f172a);
            color: white;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 20px;
            border-left: 4px solid var(--success);
        }
        
        /* Reports Card Styling */
        .reports-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 8px 25px rgba(102, 126, 234, 0.3);
            transition: all 0.3s;
            height: 100%;
        }
        
        .reports-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 12px 30px rgba(102, 126, 234, 0.4);
        }
        
        .reports-icon {
            width: 50px;
            height: 50px;
            background: rgba(255, 255, 255, 0.2);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            margin-bottom: 15px;
        }
        
        .export-badge {
            background: rgba(255, 255, 255, 0.2);
            padding: 3px 10px;
            border-radius: 15px;
            font-size: 0.75rem;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            margin-top: 10px;
        }
        
        @media (max-width: 768px) {
            .sidebar {
                position: static;
                width: 100%;
                min-height: auto;
            }
            
            .main-content {
                margin-left: 0;
            }
            
            .security-badge {
                display: none;
            }
            
            .reports-card {
                padding: 15px;
            }
        }
    </style>
</head>
<body>
    <!-- Security Badge -->
    <div class="security-badge">
        <i class="fas fa-shield-alt"></i>
        <span>Session Active • <?php echo date('H:i'); ?></span>
    </div>

    <!-- Sidebar -->
    <div class="sidebar">
        <div class="text-center p-4">
            <div class="user-avatar">
                <?php 
                $initials = '';
                $name_parts = explode(' ', $user['full_name'] ?? 'User');
                foreach ($name_parts as $part) {
                    $initials .= strtoupper(substr($part, 0, 1));
                    if (strlen($initials) >= 2) break;
                }
                echo $initials ?: 'U';
                ?>
            </div>
            <h6 class="mb-1 fw-bold"><?php echo htmlspecialchars($user['full_name'] ?? 'User'); ?></h6>
            <small class="text-muted"><?php echo htmlspecialchars($user['email']); ?></small>
            
            <!-- Student Info (UAS) -->
            <div class="mt-3 p-3 bg-light rounded">
                <small class="d-block"><strong>NIM:</strong> <?php echo $student_info['nim']; ?></small>
                <small class="d-block"><strong>Mata Kuliah:</strong> <?php echo $student_info['mata_kuliah']; ?></small>
            </div>
        </div>
        
        <nav class="nav flex-column mt-2">
            <a href="user-dashboard.php" class="nav-link active">
                <i class="fas fa-home me-2"></i> Dashboard
            </a>
            <a href="profile.php" class="nav-link">
                <i class="fas fa-user me-2"></i> Profil Saya
            </a>
            <a href="jobs.php" class="nav-link">
                <i class="fas fa-search me-2"></i> Cari Lowongan
            </a>
            <a href="applications.php" class="nav-link">
                <i class="fas fa-file-alt me-2"></i> Lamaran Saya
            </a>
            <a href="reports.php" class="nav-link">
                <i class="fas fa-chart-bar me-2"></i> Reports
            </a>
            <a href="settings.php" class="nav-link">
                <i class="fas fa-cog me-2"></i> Pengaturan
            </a>
            <a href="../logout.php" class="nav-link text-danger mt-4">
                <i class="fas fa-sign-out-alt me-2"></i> Logout
            </a>
        </nav>
    </div>
    
    <!-- Main Content -->
    <div class="main-content">
        <!-- Header -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h3 class="mb-1">Dashboard Pencari Kerja</h3>
                <p class="text-muted mb-0">Selamat datang kembali, <strong><?php echo htmlspecialchars($user['full_name'] ?? 'User'); ?></strong></p>
            </div>
            <div class="d-flex align-items-center">
                <span class="me-3">
                    <i class="fas fa-clock text-muted me-1"></i>
                    <?php echo date('d F Y, H:i'); ?>
                </span>
                <div class="dropdown">
                    <button class="btn btn-outline-primary dropdown-toggle" type="button" 
                            data-bs-toggle="dropdown">
                        <i class="fas fa-cog"></i>
                    </button>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item" href="profile.php">
                            <i class="fas fa-user-edit me-2"></i>Edit Profil
                        </a></li>
                        <li><a class="dropdown-item" href="settings.php">
                            <i class="fas fa-shield-alt me-2"></i>Keamanan
                        </a></li>
                        <li><a class="dropdown-item" href="reports.php">
                            <i class="fas fa-chart-bar me-2"></i>Reports
                        </a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item text-danger" href="../logout.php">
                            <i class="fas fa-sign-out-alt me-2"></i>Logout
                        </a></li>
                    </ul>
                </div>
            </div>
        </div>
        
        <!-- Security Alert -->
        <div class="security-alert">
            <div class="d-flex align-items-center">
                <i class="fas fa-shield-alt fa-2x me-3"></i>
                <div>
                    <h6 class="mb-1">Keamanan Aktif</h6>
                    <p class="mb-0 small">Sesi Anda dienkripsi dengan 256-bit SSL. Terakhir login: 
                    <?php echo date('d/m/Y H:i', strtotime($user['last_login'] ?? 'now')); ?></p>
                </div>
            </div>
        </div>
        
        <!-- Stats Row -->
        <div class="row mb-4">
            <div class="col-md-3 mb-3">
                <div class="stat-card">
                    <div class="stat-number"><?php echo $app_count; ?></div>
                    <h6>Total Lamaran</h6>
                    <p class="text-muted small">Semua lamaran yang dikirim</p>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="stat-card" style="border-color: var(--warning);">
                    <div class="stat-number" style="color: var(--warning);">
                        <?php 
                        $pending = array_filter($applications, fn($app) => $app['status'] === 'pending');
                        echo count($pending);
                        ?>
                    </div>
                    <h6>Dalam Review</h6>
                    <p class="text-muted small">Menunggu respons perusahaan</p>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="stat-card" style="border-color: var(--success);">
                    <div class="stat-number" style="color: var(--success);">
                        <?php 
                        $accepted = array_filter($applications, fn($app) => $app['status'] === 'accepted');
                        echo count($accepted);
                        ?>
                    </div>
                    <h6>Diterima</h6>
                    <p class="text-muted small">Lamaran diterima</p>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="reports-card">
                    <div class="reports-icon">
                        <i class="fas fa-chart-bar"></i>
                    </div>
                    <h5 class="mb-2">Reports & Analytics</h5>
                    <p class="mb-2 small opacity-75">
                        Detailed statistics with export capabilities
                    </p>
                    <div class="export-badge">
                        <i class="fas fa-file-excel"></i>
                        <i class="fas fa-file-pdf"></i>
                        Export Ready
                    </div>
                    <a href="reports.php" class="btn btn-light btn-sm mt-3">
                        <i class="fas fa-chart-bar me-1"></i> View Reports
                    </a>
                </div>
            </div>
        </div>
        
        <!-- Recent Applications & Jobs -->
        <div class="row">
            <!-- Recent Applications -->
            <div class="col-md-8">
                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-header bg-white">
                        <div class="d-flex justify-content-between align-items-center">
                            <h5 class="mb-0">
                                <i class="fas fa-history text-primary me-2"></i>
                                Lamaran Terakhir
                            </h5>
                            <a href="reports.php" class="btn btn-outline-primary btn-sm">
                                <i class="fas fa-chart-line me-1"></i> Analytics
                            </a>
                        </div>
                    </div>
                    <div class="card-body">
                        <?php if (empty($applications)): ?>
                            <div class="text-center py-4">
                                <i class="fas fa-file-alt fa-3x text-muted mb-3"></i>
                                <h5>Belum ada lamaran</h5>
                                <p class="text-muted mb-3">Mulai cari lowongan dan kirim lamaran pertama Anda</p>
                                <a href="jobs.php" class="btn btn-primary">
                                    <i class="fas fa-search me-2"></i>Cari Lowongan
                                </a>
                            </div>
                        <?php else: ?>
                            <?php foreach($applications as $app): ?>
                                <div class="job-card">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <h6 class="mb-1"><?php echo htmlspecialchars($app['title']); ?></h6>
                                            <p class="text-muted mb-1">
                                                <i class="fas fa-building me-1"></i>
                                                <?php echo htmlspecialchars($app['company_name']); ?>
                                            </p>
                                            <small class="text-muted">
                                                <i class="fas fa-calendar me-1"></i>
                                                <?php echo date('d M Y', strtotime($app['applied_at'])); ?>
                                            </small>
                                        </div>
                                        <span class="status-badge status-<?php echo $app['status']; ?>">
                                            <?php 
                                            $status_text = [
                                                'pending' => 'Dalam Review',
                                                'reviewed' => 'Direview',
                                                'accepted' => 'Diterima',
                                                'rejected' => 'Ditolak'
                                            ];
                                            echo $status_text[$app['status']] ?? $app['status'];
                                            ?>
                                        </span>
                                    </div>
                                    <div class="mt-2">
                                        <a href="application-detail.php?id=<?php echo $app['id']; ?>" 
                                           class="btn btn-sm btn-outline-primary">
                                            <i class="fas fa-eye me-1"></i>Detail
                                        </a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                            <div class="text-center mt-3">
                                <a href="applications.php" class="btn btn-outline-primary">
                                    Lihat Semua Lamaran
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- Recommended Jobs -->
            <div class="col-md-4">
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white">
                        <h5 class="mb-0">
                            <i class="fas fa-star text-warning me-2"></i>
                            Lowongan Terbaru
                        </h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($recent_jobs)): ?>
                            <p class="text-muted text-center py-3">Tidak ada lowongan saat ini</p>
                        <?php else: ?>
                            <?php foreach($recent_jobs as $job): ?>
                                <div class="mb-3 pb-3 border-bottom">
                                    <h6 class="mb-1"><?php echo htmlspecialchars($job['title']); ?></h6>
                                    <p class="text-muted small mb-1">
                                        <i class="fas fa-building me-1"></i>
                                        <?php echo htmlspecialchars($job['company_name']); ?>
                                    </p>
                                    <p class="text-muted small mb-2">
                                        <i class="fas fa-map-marker-alt me-1"></i>
                                        <?php echo htmlspecialchars($job['location']); ?>
                                        <br>
                                        <i class="fas fa-money-bill-wave me-1"></i>
                                        Rp <?php echo number_format($job['salary_min'], 0, ',', '.'); ?> - 
                                        Rp <?php echo number_format($job['salary_max'], 0, ',', '.'); ?>
                                    </p>
                                    <a href="job-detail.php?id=<?php echo $job['id']; ?>" 
                                       class="btn btn-sm btn-outline-primary">
                                        Lihat Detail
                                    </a>
                                </div>
                            <?php endforeach; ?>
                            <div class="text-center">
                                <a href="jobs.php" class="btn btn-primary btn-sm">
                                    <i class="fas fa-search me-1"></i>Cari Semua Lowongan
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Quick Stats Card -->
                <div class="card border-0 shadow-sm mt-4">
                    <div class="card-header bg-white">
                        <h6 class="mb-0">
                            <i class="fas fa-chart-pie me-2 text-primary"></i>
                            Quick Stats
                        </h6>
                    </div>
                    <div class="card-body">
                        <div class="row text-center">
                            <div class="col-6 mb-3">
                                <div class="p-3 bg-light rounded">
                                    <div class="h4 mb-1 text-success"><?php echo $app_stats['accepted'] ?? 0; ?></div>
                                    <small class="text-muted">Accepted</small>
                                </div>
                            </div>
                            <div class="col-6 mb-3">
                                <div class="p-3 bg-light rounded">
                                    <div class="h4 mb-1 text-danger"><?php echo $app_stats['rejected'] ?? 0; ?></div>
                                    <small class="text-muted">Rejected</small>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="p-3 bg-light rounded">
                                    <div class="h4 mb-1 text-primary"><?php echo $resume_count; ?></div>
                                    <small class="text-muted">Resumes</small>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="p-3 bg-light rounded">
                                    <?php 
                                    $success_rate = ($app_stats['total_apps'] ?? 0) > 0 
                                        ? round((($app_stats['accepted'] ?? 0) / $app_stats['total_apps']) * 100, 1) 
                                        : 0;
                                    ?>
                                    <div class="h4 mb-1 text-warning"><?php echo $success_rate; ?>%</div>
                                    <small class="text-muted">Success Rate</small>
                                </div>
                            </div>
                        </div>
                        <div class="text-center mt-3">
                            <a href="reports.php" class="btn btn-sm btn-outline-primary w-100">
                                <i class="fas fa-chart-line me-1"></i> View Full Analytics
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Activity Chart -->
        <div class="row mt-4">
            <div class="col-12">
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white">
                        <div class="d-flex justify-content-between align-items-center">
                            <h5 class="mb-0">
                                <i class="fas fa-chart-line text-primary me-2"></i>
                                Aktivitas Lamaran (30 Hari Terakhir)
                            </h5>
                            <div class="btn-group">
                                <a href="reports.php?export=excel" class="btn btn-sm btn-success">
                                    <i class="fas fa-file-excel me-1"></i> Excel
                                </a>
                                <a href="reports.php?export=pdf" class="btn btn-sm btn-danger">
                                    <i class="fas fa-file-pdf me-1"></i> PDF
                                </a>
                            </div>
                        </div>
                    </div>
                    <div class="card-body">
                        <canvas id="activityChart" height="100"></canvas>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Quick Actions -->
        <div class="row mt-4">
            <div class="col-12">
                <div class="card border-0 shadow-sm">
                    <div class="card-body">
                        <h5 class="mb-3">Aksi Cepat</h5>
                        <div class="row">
                            <div class="col-md-3 col-6 text-center mb-3">
                                <a href="jobs.php" class="text-decoration-none">
                                    <div class="p-4 rounded bg-light hover-shadow">
                                        <i class="fas fa-search fa-2x text-primary mb-2"></i>
                                        <h6>Cari Lowongan</h6>
                                    </div>
                                </a>
                            </div>
                            <div class="col-md-3 col-6 text-center mb-3">
                                <a href="profile.php" class="text-decoration-none">
                                    <div class="p-4 rounded bg-light hover-shadow">
                                        <i class="fas fa-user-edit fa-2x text-success mb-2"></i>
                                        <h6>Update Profil</h6>
                                    </div>
                                </a>
                            </div>
                            <div class="col-md-3 col-6 text-center mb-3">
                                <a href="reports.php" class="text-decoration-none">
                                    <div class="p-4 rounded bg-light hover-shadow">
                                        <i class="fas fa-chart-bar fa-2x text-warning mb-2"></i>
                                        <h6>View Reports</h6>
                                    </div>
                                </a>
                            </div>
                            <div class="col-md-3 col-6 text-center mb-3">
                                <a href="../logout.php" class="text-decoration-none">
                                    <div class="p-4 rounded bg-light hover-shadow">
                                        <i class="fas fa-sign-out-alt fa-2x text-danger mb-2"></i>
                                        <h6>Logout</h6>
                                    </div>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Student Info Footer -->
        <div class="row mt-4">
            <div class="col-12">
                <div class="card border-0 bg-dark text-white">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col-md-8">
                                <h6 class="mb-2">
                                    <i class="fas fa-user-graduate me-2"></i>
                                    Informasi Mahasiswa - UAS Pemrograman Web 1
                                </h6>
                                <p class="mb-0 small">
                                    <strong><?php echo $student_info['nama']; ?></strong> | 
                                    NIM: <?php echo $student_info['nim']; ?> | 
                                    Kelas: <?php echo $student_info['kelas']; ?>
                                </p>
                                <p class="mb-0 small mt-1">
                                    <i class="fas fa-chart-line me-1"></i>
                                    Fitur Reports: Export Excel & PDF (Pertemuan 14)
                                </p>
                            </div>
                            <div class="col-md-4 text-end">
                                <div class="d-inline-flex align-items-center bg-primary bg-opacity-25 px-3 py-2 rounded">
                                    <i class="fas fa-shield-alt me-2"></i>
                                    <small>Secure Dashboard v2.0</small>
                                </div>
                                <div class="mt-2">
                                    <small class="text-muted">Reports System Active</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS dengan SRI -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js" 
            integrity="sha384-geWF76RCwLtnZ8qwWowPQNguL3RmwHVBC9FhGdlKrxdiJJigb/j/68SIy3Te4Bkz" 
            crossorigin="anonymous"></script>
    
    <!-- Security & Dashboard Scripts -->
    <script nonce="<?php echo $nonce; ?>">
        // Activity Chart
        document.addEventListener('DOMContentLoaded', function() {
            const ctx = document.getElementById('activityChart').getContext('2d');
            
            // Sample data - in real app, fetch from API
            const activityChart = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: ['Week 1', 'Week 2', 'Week 3', 'Week 4'],
                    datasets: [{
                        label: 'Lamaran Dikirim',
                        data: [2, 5, 3, 7],
                        borderColor: '#2563eb',
                        backgroundColor: 'rgba(37, 99, 235, 0.1)',
                        tension: 0.3,
                        fill: true
                    }]
                },
                options: {
                    responsive: true,
                    plugins: {
                        legend: {
                            position: 'top',
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                stepSize: 2
                            }
                        }
                    }
                }
            });
            
            // Session security check
            let lastActivity = Date.now();
            const SESSION_TIMEOUT = 30 * 60 * 1000; // 30 minutes
            
            document.addEventListener('mousemove', () => lastActivity = Date.now());
            document.addEventListener('keypress', () => lastActivity = Date.now());
            
            setInterval(() => {
                if (Date.now() - lastActivity > SESSION_TIMEOUT) {
                    alert('Sesi telah berakhir karena tidak ada aktivitas.');
                    window.location.href = '../logout.php';
                }
            }, 60000); // Check every minute
            
            // Update security badge time
            setInterval(() => {
                const now = new Date();
                const timeStr = now.getHours().toString().padStart(2, '0') + ':' + 
                               now.getMinutes().toString().padStart(2, '0');
                document.querySelector('.security-badge span').textContent = 
                    `Session Active • ${timeStr}`;
            }, 60000);
            
            // Log dashboard activity
            console.log('%c🔐 Dashboard Security Active', 'color: #10b981; font-weight: bold;');
            console.log('User ID:', '<?php echo $user_id; ?>');
            console.log('Session Started:', '<?php echo date('H:i:s'); ?>');
            console.log('Reports System:', 'Integrated with Excel/PDF Export');
        });
        
        // Prevent right-click (optional security)
        document.addEventListener('contextmenu', function(e) {
            if (e.target.tagName === 'CANVAS') {
                e.preventDefault();
            }
        });
        
        // Reports card animation
        const reportsCard = document.querySelector('.reports-card');
        if (reportsCard) {
            reportsCard.addEventListener('mouseenter', function() {
                this.style.transform = 'translateY(-8px) scale(1.02)';
            });
            
            reportsCard.addEventListener('mouseleave', function() {
                this.style.transform = 'translateY(0) scale(1)';
            });
        }
        
        // Export buttons animation
        document.querySelectorAll('.btn-group a').forEach(btn => {
            btn.addEventListener('click', function(e) {
                // Add loading animation
                const originalHTML = this.innerHTML;
                this.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Processing...';
                this.disabled = true;
                
                // Simulate processing delay
                setTimeout(() => {
                    this.innerHTML = originalHTML;
                    this.disabled = false;
                    console.log('Export initiated:', this.href);
                }, 1500);
            });
        });
    </script>
</body>
</html>