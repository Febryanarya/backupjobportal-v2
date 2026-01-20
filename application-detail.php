<?php
// application-detail.php - Detail Satu Lamaran dengan Keamanan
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
header("X-Content-Type-Options: nosniff");
header("X-Frame-Options: DENY");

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

// Get application ID
$application_id = intval($_GET['id'] ?? 0);
if ($application_id <= 0) {
    header('Location: applications.php');
    exit();
}

$user_id = $_SESSION['user_id'];

// Get application details with security check (user can only see their own applications)
try {
    $db = Database::getInstance();
    $conn = $db->getConnection();
    
    $sql = "SELECT a.*, j.*, c.name as company_name, c.logo as company_logo, 
                   c.description as company_desc, c.email as company_email,
                   c.phone as company_phone, c.website as company_website
            FROM applications a
            JOIN jobs j ON a.job_id = j.id
            JOIN companies c ON j.company_id = c.id
            WHERE a.id = ? AND a.user_id = ?";
    
    $stmt = $conn->prepare($sql);
    $stmt->execute([$application_id, $user_id]);
    $application = $stmt->fetch();
    
    if (!$application) {
        // Log unauthorized access attempt
        $log_entry = date('Y-m-d H:i:s') . " | User: $user_id | Attempted: $application_id | Action: Unauthorized_Access" . PHP_EOL;
        @file_put_contents(__DIR__ . '/../logs/security.log', $log_entry, FILE_APPEND | LOCK_EX);
        
        header('Location: applications.php');
        exit();
    }
} catch (PDOException $e) {
    header('Location: applications.php');
    exit();
}

// Process withdrawal request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['withdraw_application'])) {
    // CSRF protection
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $error = 'Token keamanan tidak valid.';
    } else {
        $reason = trim($_POST['withdrawal_reason'] ?? '');
        
        if (empty($reason) || strlen($reason) < 10) {
            $error = 'Alasan penarikan minimal 10 karakter.';
        } elseif ($application['status'] === 'accepted') {
            $error = 'Tidak dapat menarik lamaran yang sudah diterima.';
        } elseif ($application['status'] === 'rejected') {
            $error = 'Lamaran sudah ditolak.';
        } else {
            try {
                $conn->beginTransaction();
                
                // Update application status
                $stmt = $conn->prepare("UPDATE applications SET 
                    status = 'withdrawn', 
                    withdrawal_reason = ?,
                    updated_at = NOW() 
                    WHERE id = ? AND user_id = ?");
                
                $stmt->execute([$reason, $application_id, $user_id]);
                
                // Update job applicant count
                $stmt = $conn->prepare("UPDATE jobs SET applicants = applicants - 1 WHERE id = ?");
                $stmt->execute([$application['job_id']]);
                
                $conn->commit();
                
                $success = 'Lamaran berhasil ditarik.';
                $application['status'] = 'withdrawn';
                
                // Log withdrawal
                $log_entry = date('Y-m-d H:i:s') . " | User: $user_id | App: $application_id | Action: Application_Withdrawn" . PHP_EOL;
                @file_put_contents(__DIR__ . '/../logs/applications.log', $log_entry, FILE_APPEND | LOCK_EX);
                
            } catch (PDOException $e) {
                $conn->rollBack();
                $error = 'Gagal menarik lamaran. Silakan coba lagi.';
                error_log("Withdrawal error: " . $e->getMessage());
            }
        }
    }
}

// Generate CSRF token
$csrf_token = bin2hex(random_bytes(32));
$_SESSION['csrf_token'] = $csrf_token;

// Format dates
$applied_date = date('d F Y', strtotime($application['applied_at']));
$applied_time = date('H:i', strtotime($application['applied_at']));

// Status information
$status_info = [
    'pending' => [
        'title' => 'Dalam Review',
        'description' => 'Lamaran Anda sedang ditinjau oleh perusahaan.',
        'icon' => 'fas fa-clock',
        'color' => 'warning',
        'timeline' => 'Perkiraan waktu: 7-14 hari kerja'
    ],
    'reviewed' => [
        'title' => 'Telah Direview',
        'description' => 'Lamaran Anda telah ditinjau. Menunggu keputusan final.',
        'icon' => 'fas fa-eye',
        'color' => 'info',
        'timeline' => 'Proses seleksi tahap akhir'
    ],
    'accepted' => [
        'title' => 'Diterima',
        'description' => 'Selamat! Lamaran Anda diterima.',
        'icon' => 'fas fa-check-circle',
        'color' => 'success',
        'timeline' => 'Perusahaan akan menghubungi Anda'
    ],
    'rejected' => [
        'title' => 'Ditolak',
        'description' => 'Lamaran Anda tidak diterima untuk posisi ini.',
        'icon' => 'fas fa-times-circle',
        'color' => 'danger',
        'timeline' => 'Coba lamaran lainnya'
    ],
    'withdrawn' => [
        'title' => 'Ditarik',
        'description' => 'Anda telah menarik lamaran ini.',
        'icon' => 'fas fa-undo',
        'color' => 'secondary',
        'timeline' => 'Lamaran ditutup'
    ]
];

$current_status = $status_info[$application['status']] ?? $status_info['pending'];

$nonce = base64_encode(random_bytes(16));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Lamaran - JobPortal v2</title>
    
    <!-- Bootstrap CSS -->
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
        .application-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 40px 0;
            border-radius: 0 0 20px 20px;
            margin-bottom: 30px;
        }
        
        .status-card {
            background: white;
            border-radius: 10px;
            padding: 25px;
            margin-bottom: 20px;
            border-left: 4px solid var(--status-color);
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        
        .status-icon {
            width: 70px;
            height: 70px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 30px;
            margin-bottom: 20px;
            color: white;
        }
        
        .detail-card {
            background: white;
            border-radius: 10px;
            padding: 25px;
            margin-bottom: 20px;
            border: 1px solid #e5e7eb;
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
            background: #e9ecef;
        }
        
        .timeline-item {
            position: relative;
            margin-bottom: 25px;
            padding-left: 20px;
        }
        
        .timeline-item::before {
            content: '';
            position: absolute;
            left: -10px;
            top: 5px;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: #2563eb;
            border: 2px solid white;
            box-shadow: 0 0 0 3px #2563eb;
        }
        
        .timeline-item.completed::before {
            background: #10b981;
            box-shadow: 0 0 0 3px #10b981;
        }
        
        .timeline-item.current::before {
            background: #f59e0b;
            box-shadow: 0 0 0 3px #f59e0b;
            animation: pulse 2s infinite;
        }
        
        .cover-letter {
            background: #f8fafc;
            border-radius: 10px;
            padding: 20px;
            border: 1px solid #e5e7eb;
            white-space: pre-line;
            line-height: 1.6;
        }
        
        .security-badge {
            position: fixed;
            bottom: 20px;
            right: 20px;
            background: linear-gradient(135deg, #2563eb, #3b82f6);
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
        
        .withdrawal-modal .modal-content {
            border: 2px solid #ef4444;
        }
        
        @keyframes pulse {
            0% { transform: scale(1); opacity: 1; }
            50% { transform: scale(1.1); opacity: 0.8; }
            100% { transform: scale(1); opacity: 1; }
        }
        
        @media (max-width: 768px) {
            .application-header {
                padding: 30px 0;
            }
            
            .security-badge {
                display: none;
            }
        }
    </style>
    
    <!-- Define CSS variables for status colors -->
    <style nonce="<?php echo $nonce; ?>">
        :root {
            --status-color: <?php 
                echo [
                    'pending' => '#f59e0b',
                    'reviewed' => '#3b82f6', 
                    'accepted' => '#10b981',
                    'rejected' => '#ef4444',
                    'withdrawn' => '#6b7280'
                ][$application['status']] ?? '#f59e0b'; 
            ?>;
        }
    </style>
</head>
<body class="bg-light">
    <!-- Security Badge -->
    <div class="security-badge">
        <i class="fas fa-shield-alt"></i>
        <span>Application ID: <?php echo str_pad($application_id, 6, '0', STR_PAD_LEFT); ?></span>
    </div>

    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm">
        <div class="container">
            <a class="navbar-brand" href="user-dashboard.php">
                <i class="fas fa-briefcase text-primary"></i> JobPortal
            </a>
            <div>
                <a href="applications.php" class="btn btn-outline-primary btn-sm me-2">
                    <i class="fas fa-arrow-left me-1"></i> Kembali
                </a>
                <a href="logout.php" class="btn btn-outline-danger btn-sm">
                    <i class="fas fa-sign-out-alt"></i>
                </a>
            </div>
        </div>
    </nav>
    
    <!-- Application Header -->
    <div class="application-header">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h1 class="mb-3"><?php echo htmlspecialchars($application['title']); ?></h1>
                    <h4 class="mb-3">
                        <i class="fas fa-building me-2"></i>
                        <?php echo htmlspecialchars($application['company_name']); ?>
                    </h4>
                    <div class="d-flex flex-wrap gap-3">
                        <span class="badge bg-light text-dark">
                            <i class="fas fa-map-marker-alt me-1"></i>
                            <?php echo htmlspecialchars($application['location']); ?>
                        </span>
                        <span class="badge bg-light text-dark">
                            <i class="fas fa-money-bill-wave me-1"></i>
                            Rp <?php echo number_format($application['salary_min'], 0, ',', '.'); ?> - 
                            Rp <?php echo number_format($application['salary_max'], 0, ',', '.'); ?>
                        </span>
                        <span class="badge bg-light text-dark">
                            <i class="fas fa-briefcase me-1"></i>
                            <?php echo htmlspecialchars($application['type']); ?>
                        </span>
                    </div>
                </div>
                <div class="col-md-4 text-md-end">
                    <div class="bg-white text-dark d-inline-block px-3 py-2 rounded">
                        <small class="text-muted d-block">ID Lamaran</small>
                        <strong>#<?php echo str_pad($application_id, 6, '0', STR_PAD_LEFT); ?></strong>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="container py-4">
        <!-- Messages -->
        <?php if (isset($error)): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <i class="fas fa-exclamation-circle me-2"></i>
                <?php echo htmlspecialchars($error); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if (isset($success)): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <i class="fas fa-check-circle me-2"></i>
                <?php echo htmlspecialchars($success); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <div class="row">
            <!-- Left Column: Status & Timeline -->
            <div class="col-lg-4">
                <!-- Status Card -->
                <div class="status-card">
                    <div class="status-icon" style="background: var(--status-color);">
                        <i class="<?php echo $current_status['icon']; ?>"></i>
                    </div>
                    <h4 class="mb-2"><?php echo $current_status['title']; ?></h4>
                    <p class="text-muted mb-3"><?php echo $current_status['description']; ?></p>
                    <div class="d-flex justify-content-between align-items-center">
                        <small class="text-muted">
                            <i class="fas fa-clock me-1"></i>
                            <?php echo $current_status['timeline']; ?>
                        </small>
                        <span class="badge bg-<?php echo $current_status['color']; ?>">
                            <?php echo strtoupper($application['status']); ?>
                        </span>
                    </div>
                </div>
                
                <!-- Application Timeline -->
                <div class="detail-card">
                    <h5 class="mb-4">
                        <i class="fas fa-stream me-2"></i>
                        Timeline Lamaran
                    </h5>
                    
                    <div class="timeline">
                        <!-- Applied -->
                        <div class="timeline-item completed">
                            <h6 class="mb-1">Lamaran Dikirim</h6>
                            <p class="text-muted mb-1">
                                <?php echo $applied_date; ?> pukul <?php echo $applied_time; ?>
                            </p>
                            <small class="text-success">
                                <i class="fas fa-check-circle me-1"></i>
                                Selesai
                            </small>
                        </div>
                        
                        <!-- Reviewed -->
                        <?php if (in_array($application['status'], ['reviewed', 'accepted', 'rejected'])): ?>
                            <div class="timeline-item completed">
                                <h6 class="mb-1">Lamaran Direview</h6>
                                <p class="text-muted mb-1">
                                    <?php echo $application['reviewed_at'] ? 
                                        date('d F Y', strtotime($application['reviewed_at'])) : 
                                        'Dalam proses'; ?>
                                </p>
                                <small class="text-success">
                                    <i class="fas fa-check-circle me-1"></i>
                                    Selesai
                                </small>
                            </div>
                        <?php else: ?>
                            <div class="timeline-item <?php echo $application['status'] === 'pending' ? 'current' : ''; ?>">
                                <h6 class="mb-1">Proses Review</h6>
                                <p class="text-muted mb-1">Sedang ditinjau oleh perusahaan</p>
                                <small class="text-<?php echo $application['status'] === 'pending' ? 'warning' : 'muted'; ?>">
                                    <i class="fas fa-<?php echo $application['status'] === 'pending' ? 'spinner fa-spin' : 'clock'; ?> me-1"></i>
                                    <?php echo $application['status'] === 'pending' ? 'Sedang Berlangsung' : 'Menunggu'; ?>
                                </small>
                            </div>
                        <?php endif; ?>
                        
                        <!-- Decision -->
                        <?php if (in_array($application['status'], ['accepted', 'rejected', 'withdrawn'])): ?>
                            <div class="timeline-item completed">
                                <h6 class="mb-1">Keputusan Final</h6>
                                <p class="text-muted mb-1">
                                    <?php echo date('d F Y', strtotime($application['updated_at'])); ?>
                                </p>
                                <small class="text-success">
                                    <i class="fas fa-check-circle me-1"></i>
                                    Selesai - <?php echo strtoupper($application['status']); ?>
                                </small>
                            </div>
                        <?php else: ?>
                            <div class="timeline-item <?php echo $application['status'] === 'reviewed' ? 'current' : ''; ?>">
                                <h6 class="mb-1">Menunggu Keputusan</h6>
                                <p class="text-muted mb-1">Keputusan final dari perusahaan</p>
                                <small class="text-<?php echo $application['status'] === 'reviewed' ? 'warning' : 'muted'; ?>">
                                    <i class="fas fa-<?php echo $application['status'] === 'reviewed' ? 'spinner fa-spin' : 'clock'; ?> me-1"></i>
                                    <?php echo $application['status'] === 'reviewed' ? 'Sedang Berlangsung' : 'Menunggu'; ?>
                                </small>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Quick Actions -->
                <div class="detail-card">
                    <h5 class="mb-3">
                        <i class="fas fa-bolt me-2"></i>
                        Aksi Cepat
                    </h5>
                    
                    <div class="d-grid gap-2">
                        <a href="job-detail.php?id=<?php echo $application['job_id']; ?>" 
                           class="btn btn-outline-primary">
                            <i class="fas fa-external-link-alt me-2"></i>Lihat Lowongan
                        </a>
                        
                        <?php if (!in_array($application['status'], ['accepted', 'rejected', 'withdrawn'])): ?>
                            <button type="button" class="btn btn-outline-danger" 
                                    data-bs-toggle="modal" data-bs-target="#withdrawalModal">
                                <i class="fas fa-undo me-2"></i>Tarik Lamaran
                            </button>
                        <?php endif; ?>
                        
                        <button type="button" class="btn btn-outline-secondary" onclick="window.print()">
                            <i class="fas fa-print me-2"></i>Cetak Detail
                        </button>
                    </div>
                </div>
                
                <!-- Security Info -->
                <div class="detail-card bg-dark text-white">
                    <h6 class="mb-3">
                        <i class="fas fa-shield-alt me-2"></i>
                        Informasi Keamanan
                    </h6>
                    <ul class="small mb-0 ps-3">
                        <li>Lamaran ini dilindungi enkripsi</li>
                        <li>Hanya Anda dan perusahaan yang dapat melihat</li>
                        <li>Data disimpan secara aman</li>
                        <li>ID Unik: <?php echo str_pad($application_id, 6, '0', STR_PAD_LEFT); ?></li>
                    </ul>
                </div>
            </div>
            
            <!-- Right Column: Application Details -->
            <div class="col-lg-8">
                <!-- Cover Letter -->
                <div class="detail-card">
                    <h5 class="mb-4">
                        <i class="fas fa-envelope-open-text me-2"></i>
                        Surat Lamaran Anda
                    </h5>
                    
                    <div class="cover-letter">
                        <?php if (!empty($application['cover_letter'])): ?>
                            <?php echo nl2br(htmlspecialchars($application['cover_letter'])); ?>
                        <?php else: ?>
                            <div class="text-center py-4">
                                <i class="fas fa-envelope fa-3x text-muted mb-3"></i>
                                <p class="text-muted">Tidak ada surat lamaran yang disertakan.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="mt-3 text-end">
                        <small class="text-muted">
                            <i class="fas fa-info-circle me-1"></i>
                            Dikirim pada <?php echo $applied_date; ?> pukul <?php echo $applied_time; ?>
                        </small>
                    </div>
                </div>
                
                <!-- Job Details -->
                <div class="detail-card">
                    <h5 class="mb-4">
                        <i class="fas fa-briefcase me-2"></i>
                        Detail Pekerjaan
                    </h5>
                    
                    <div class="row mb-4">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <small class="text-muted d-block">Posisi</small>
                                <strong><?php echo htmlspecialchars($application['title']); ?></strong>
                            </div>
                            <div class="mb-3">
                                <small class="text-muted d-block">Perusahaan</small>
                                <strong><?php echo htmlspecialchars($application['company_name']); ?></strong>
                            </div>
                            <div class="mb-3">
                                <small class="text-muted d-block">Lokasi</small>
                                <strong><?php echo htmlspecialchars($application['location']); ?></strong>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <small class="text-muted d-block">Jenis Pekerjaan</small>
                                <strong><?php echo htmlspecialchars($application['type']); ?></strong>
                            </div>
                            <div class="mb-3">
                                <small class="text-muted d-block">Gaji</small>
                                <strong>
                                    Rp <?php echo number_format($application['salary_min'], 0, ',', '.'); ?> - 
                                    Rp <?php echo number_format($application['salary_max'], 0, ',', '.'); ?>
                                </strong>
                            </div>
                            <div class="mb-3">
                                <small class="text-muted d-block">Kategori</small>
                                <strong><?php echo htmlspecialchars($application['category'] ?? 'Tidak ditentukan'); ?></strong>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <small class="text-muted d-block">Deskripsi Pekerjaan</small>
                        <div class="mt-2">
                            <?php echo nl2br(htmlspecialchars($application['description'])); ?>
                        </div>
                    </div>
                    
                    <?php if (!empty($application['requirements'])): ?>
                        <div class="mb-3">
                            <small class="text-muted d-block">Persyaratan</small>
                            <div class="mt-2">
                                <?php echo nl2br(htmlspecialchars($application['requirements'])); ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- Company Information -->
                <div class="detail-card">
                    <h5 class="mb-4">
                        <i class="fas fa-building me-2"></i>
                        Informasi Perusahaan
                    </h5>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <small class="text-muted d-block">Nama Perusahaan</small>
                                <strong><?php echo htmlspecialchars($application['company_name']); ?></strong>
                            </div>
                            
                            <?php if (!empty($application['company_email'])): ?>
                                <div class="mb-3">
                                    <small class="text-muted d-block">Email</small>
                                    <strong><?php echo htmlspecialchars($application['company_email']); ?></strong>
                                </div>
                            <?php endif; ?>
                            
                            <?php if (!empty($application['company_phone'])): ?>
                                <div class="mb-3">
                                    <small class="text-muted d-block">Telepon</small>
                                    <strong><?php echo htmlspecialchars($application['company_phone']); ?></strong>
                                </div>
                            <?php endif; ?>
                        </div>
                        
                        <div class="col-md-6">
                            <?php if (!empty($application['company_website'])): ?>
                                <div class="mb-3">
                                    <small class="text-muted d-block">Website</small>
                                    <a href="<?php echo htmlspecialchars($application['company_website']); ?>" 
                                       target="_blank" rel="noopener noreferrer" class="text-decoration-none">
                                        <strong><?php echo parse_url($application['company_website'], PHP_URL_HOST); ?></strong>
                                        <i class="fas fa-external-link-alt ms-1 fa-sm"></i>
                                    </a>
                                </div>
                            <?php endif; ?>
                            
                            <?php if (!empty($application['company_desc'])): ?>
                                <div class="mb-3">
                                    <small class="text-muted d-block">Deskripsi Perusahaan</small>
                                    <div class="mt-2 small">
                                        <?php echo nl2br(htmlspecialchars(substr($application['company_desc'], 0, 200))); ?>...
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <!-- Application Metadata -->
                <div class="detail-card bg-light">
                    <div class="row">
                        <div class="col-md-4">
                            <small class="text-muted d-block">ID Lamaran</small>
                            <strong>#<?php echo str_pad($application_id, 6, '0', STR_PAD_LEFT); ?></strong>
                        </div>
                        <div class="col-md-4">
                            <small class="text-muted d-block">Tanggal Kirim</small>
                            <strong><?php echo $applied_date; ?></strong>
                        </div>
                        <div class="col-md-4">
                            <small class="text-muted d-block">Terakhir Diupdate</small>
                            <strong><?php echo date('d F Y', strtotime($application['updated_at'])); ?></strong>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Student Info Footer -->
        <div class="mt-4 pt-4 border-top">
            <div class="row">
                <div class="col-md-6">
                    <h6>JobPortal v2 - Detail Lamaran</h6>
                    <p class="small text-muted mb-0">
                        Sistem pelacakan lamaran kerja dengan keamanan terintegrasi.
                    </p>
                </div>
                <div class="col-md-6 text-end">
                    <p class="small text-muted mb-0">
                        <i class="fas fa-user-graduate me-1"></i>
                        <?php echo $student_info['nama']; ?> - 
                        <?php echo $student_info['nim']; ?>
                        <br>
                        <?php echo $student_info['mata_kuliah']; ?> - UAS <?php echo $student_info['tahun']; ?>
                    </p>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Withdrawal Modal -->
    <div class="modal fade withdrawal-modal" id="withdrawalModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header border-danger">
                    <h5 class="modal-title text-danger">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        Tarik Lamaran
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger">
                        <i class="fas fa-info-circle me-2"></i>
                        <strong>Perhatian:</strong> Tindakan ini tidak dapat dibatalkan. 
                        Anda tidak dapat melamar lagi untuk posisi ini.
                    </div>
                    
                    <form method="POST" action="" id="withdrawalForm">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                        
                        <div class="mb-3">
                            <label class="form-label">Alasan Penarikan *</label>
                            <textarea class="form-control" name="withdrawal_reason" 
                                      rows="4" placeholder="Jelaskan alasan Anda menarik lamaran..."
                                      required minlength="10" maxlength="500"></textarea>
                            <small class="text-muted">Minimal 10 karakter</small>
                        </div>
                        
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" id="confirmWithdrawal" required>
                            <label class="form-check-label text-danger" for="confirmWithdrawal">
                                Saya mengerti bahwa tindakan ini permanen dan tidak dapat dibatalkan
                            </label>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="fas fa-times me-2"></i>Batal
                    </button>
                    <button type="submit" form="withdrawalForm" name="withdraw_application" 
                            class="btn btn-danger">
                        <i class="fas fa-undo me-2"></i>Tarik Lamaran
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js" 
            integrity="sha384-geWF76RCwLtnZ8qwWowPQNguL3RmwHVBC9FhGdlKrxdiJJigb/j/68SIy3Te4Bkz" 
            crossorigin="anonymous"></script>
    
    <!-- Application Scripts -->
    <script nonce="<?php echo $nonce; ?>">
        document.addEventListener('DOMContentLoaded', function() {
            // Update security badge with timer
            let startTime = Date.now();
            
            setInterval(() => {
                const elapsed = Math.floor((Date.now() - startTime) / 1000);
                const hours = Math.floor(elapsed / 3600);
                const minutes = Math.floor((elapsed % 3600) / 60);
                const seconds = elapsed % 60;
                
                const timeStr = `${hours.toString().padStart(2, '0')}:${minutes.toString().padStart(2, '0')}:${seconds.toString().padStart(2, '0')}`;
                
                const badge = document.querySelector('.security-badge');
                if (badge) {
                    badge.innerHTML = `
                        <i class="fas fa-shield-alt"></i>
                        <span>ID: <?php echo str_pad($application_id, 6, '0', STR_PAD_LEFT); ?> • ${timeStr}</span>
                    `;
                }
            }, 1000);
            
            // Withdrawal form validation
            document.getElementById('withdrawalForm')?.addEventListener('submit', function(e) {
                const reason = this.querySelector('textarea[name="withdrawal_reason"]');
                const confirmBox = this.querySelector('#confirmWithdrawal');
                
                if (!reason || reason.value.length < 10) {
                    e.preventDefault();
                    alert('Alasan penarikan minimal 10 karakter.');
                    return false;
                }
                
                if (!confirmBox.checked) {
                    e.preventDefault();
                    alert('Anda harus mengonfirmasi tindakan ini.');
                    return false;
                }
                
                if (!confirm('Yakin ingin menarik lamaran? Tindakan ini tidak dapat dibatalkan.')) {
                    e.preventDefault();
                    return false;
                }
                
                return true;
            });
            
            // Print styling
            const originalTitle = document.title;
            window.addEventListener('beforeprint', () => {
                document.title = `Detail Lamaran #${<?php echo $application_id; ?>} - <?php echo htmlspecialchars($application['title']); ?>`;
            });
            
            window.addEventListener('afterprint', () => {
                document.title = originalTitle;
            });
            
            // Copy application ID
            document.getElementById('copyAppId')?.addEventListener('click', function() {
                const appId = '<?php echo str_pad($application_id, 6, '0', STR_PAD_LEFT); ?>';
                navigator.clipboard.writeText(appId).then(() => {
                    alert('ID Lamaran disalin: ' + appId);
                });
            });
            
            // Session timeout warning
            let lastActivity = Date.now();
            const SESSION_TIMEOUT = 30 * 60 * 1000; // 30 minutes
            
            document.addEventListener('mousemove', () => lastActivity = Date.now());
            document.addEventListener('keypress', () => lastActivity = Date.now());
            
            setInterval(() => {
                if (Date.now() - lastActivity > SESSION_TIMEOUT) {
                    if (confirm('Sesi Anda telah berakhir. Lanjutkan sesi?')) {
                        fetch('keep-alive.php')
                            .then(() => lastActivity = Date.now());
                    }
                }
            }, 60000);
            
            // Security logging
            console.log('%c📄 Application Detail Security Active', 'color: #10b981; font-weight: bold;');
            console.log('Application ID:', <?php echo $application_id; ?>);
            console.log('Job Title:', '<?php echo htmlspecialchars($application['title']); ?>');
            console.log('Status:', '<?php echo $application['status']; ?>');
            console.log('Security Hash:', '<?php echo md5($application_id . $_SESSION['user_id']); ?>');
            
            // Auto-dismiss alerts
            setTimeout(() => {
                document.querySelectorAll('.alert').forEach(alert => {
                    const bsAlert = new bootstrap.Alert(alert);
                    bsAlert.close();
                });
            }, 5000);
        });
        
        // Prevent right-click on sensitive data (optional)
        document.addEventListener('contextmenu', function(e) {
            if (e.target.classList.contains('cover-letter') || 
                e.target.closest('.cover-letter')) {
                e.preventDefault();
                alert('Konten dilindungi dari penyalinan.');
            }
        });
    </script>
</body>
</html>