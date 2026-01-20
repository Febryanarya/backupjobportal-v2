<?php
// applications.php - Riwayat Lamaran User dengan Keamanan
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

// Get user ID
$user_id = $_SESSION['user_id'];

// Get filter parameters
$status = $_GET['status'] ?? '';
$search = $_GET['search'] ?? '';
$page = max(1, intval($_GET['page'] ?? 1));
$limit = 10;
$offset = ($page - 1) * $limit;

// Build query
$where = ["a.user_id = ?"];
$params = [$user_id];

if (!empty($status)) {
    $where[] = "a.status = ?";
    $params[] = $status;
}

if (!empty($search)) {
    $where[] = "(j.title LIKE ? OR c.name LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
}

$where_sql = implode(' AND ', $where);

// Get total count
try {
    $count_sql = "SELECT COUNT(*) as total FROM applications a
                  JOIN jobs j ON a.job_id = j.id
                  JOIN companies c ON j.company_id = c.id
                  WHERE $where_sql";
    $stmt = $pdo->prepare($count_sql);
    $stmt->execute($params);
    $total = $stmt->fetch()['total'];
    $total_pages = ceil($total / $limit);
} catch (PDOException $e) {
    $total = 0;
    $total_pages = 1;
}

// Get applications
try {
    $sql = "SELECT a.*, j.title, j.location, j.salary_min, j.salary_max, j.type,
                   c.name as company_name, c.logo as company_logo
            FROM applications a
            JOIN jobs j ON a.job_id = j.id
            JOIN companies c ON j.company_id = c.id
            WHERE $where_sql
            ORDER BY a.applied_at DESC
            LIMIT ? OFFSET ?";
    
    $stmt = $pdo->prepare($sql);
    $final_params = array_merge($params, [$limit, $offset]);
    $stmt->execute($final_params);
    $applications = $stmt->fetchAll();
} catch (PDOException $e) {
    $applications = [];
}

// Get application statistics
try {
    $stats_sql = "SELECT 
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status = 'reviewed' THEN 1 ELSE 0 END) as reviewed,
        SUM(CASE WHEN status = 'accepted' THEN 1 ELSE 0 END) as accepted,
        SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected,
        COUNT(*) as total
        FROM applications WHERE user_id = ?";
    
    $stmt = $pdo->prepare($stats_sql);
    $stmt->execute([$user_id]);
    $stats = $stmt->fetch();
} catch (PDOException $e) {
    $stats = ['total' => 0, 'pending' => 0, 'reviewed' => 0, 'accepted' => 0, 'rejected' => 0];
}

$nonce = base64_encode(random_bytes(16));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Riwayat Lamaran - JobPortal v2</title>
    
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
        .application-card {
            border: 1px solid #dee2e6;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 15px;
            transition: all 0.3s;
            background: white;
        }
        
        .application-card:hover {
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            border-color: #2563eb;
        }
        
        .status-badge {
            padding: 5px 15px;
            border-radius: 20px;
            font-weight: 500;
            font-size: 0.85rem;
        }
        
        .status-pending { background: #fef3c7; color: #92400e; }
        .status-reviewed { background: #dbeafe; color: #1e40af; }
        .status-accepted { background: #d1fae5; color: #065f46; }
        .status-rejected { background: #fee2e2; color: #991b1b; }
        
        .stat-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            text-align: center;
            box-shadow: 0 3px 10px rgba(0,0,0,0.05);
            border-top: 4px solid #2563eb;
        }
        
        .stat-number {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 5px;
        }
        
        .filter-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 3px 10px rgba(0,0,0,0.05);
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
            margin-bottom: 20px;
        }
        
        .timeline-item::before {
            content: '';
            position: absolute;
            left: -20px;
            top: 5px;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: #2563eb;
        }
        
        .empty-state {
            text-align: center;
            padding: 60px 20px;
        }
        
        .empty-state i {
            font-size: 4rem;
            color: #6c757d;
            margin-bottom: 20px;
        }
        
        .security-banner {
            background: linear-gradient(135deg, #1e293b, #0f172a);
            color: white;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        
        @media (max-width: 768px) {
            .stat-card {
                margin-bottom: 15px;
            }
        }
    </style>
</head>
<body class="bg-light">
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm">
        <div class="container">
            <a class="navbar-brand" href="user-dashboard.php">
                <i class="fas fa-briefcase text-primary"></i> JobPortal
            </a>
            <div>
                <a href="user-dashboard.php" class="btn btn-outline-primary btn-sm me-2">
                    <i class="fas fa-arrow-left me-1"></i> Dashboard
                </a>
                <a href="logout.php" class="btn btn-outline-danger btn-sm">
                    <i class="fas fa-sign-out-alt"></i>
                </a>
            </div>
        </div>
    </nav>
    
    <div class="container py-4">
        <!-- Security Banner -->
        <div class="security-banner">
            <div class="d-flex align-items-center">
                <i class="fas fa-shield-alt fa-lg me-3"></i>
                <div>
                    <strong>Riwayat Lamaran Aman</strong>
                    <div class="small">Semua data lamaran Anda dienkripsi dan hanya dapat diakses oleh Anda.</div>
                </div>
            </div>
        </div>
        
        <!-- Page Header -->
        <div class="row mb-4">
            <div class="col-12">
                <h2 class="mb-3">
                    <i class="fas fa-file-alt text-primary me-2"></i>
                    Riwayat Lamaran Saya
                </h2>
                <p class="text-muted">
                    Lacak status semua lamaran yang telah Anda kirim
                </p>
            </div>
        </div>
        
        <!-- Statistics -->
        <div class="row mb-4">
            <div class="col-md-3 col-6 mb-3">
                <div class="stat-card" style="border-color: #2563eb;">
                    <div class="stat-number" style="color: #2563eb;"><?php echo $stats['total']; ?></div>
                    <h6>Total Lamaran</h6>
                </div>
            </div>
            <div class="col-md-3 col-6 mb-3">
                <div class="stat-card" style="border-color: #f59e0b;">
                    <div class="stat-number" style="color: #f59e0b;"><?php echo $stats['pending']; ?></div>
                    <h6>Dalam Review</h6>
                </div>
            </div>
            <div class="col-md-3 col-6 mb-3">
                <div class="stat-card" style="border-color: #10b981;">
                    <div class="stat-number" style="color: #10b981;"><?php echo $stats['accepted']; ?></div>
                    <h6>Diterima</h6>
                </div>
            </div>
            <div class="col-md-3 col-6 mb-3">
                <div class="stat-card" style="border-color: #ef4444;">
                    <div class="stat-number" style="color: #ef4444;"><?php echo $stats['rejected']; ?></div>
                    <h6>Ditolak</h6>
                </div>
            </div>
        </div>
        
        <!-- Filters -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="filter-card">
                    <form method="GET" action="" class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Filter Status</label>
                            <select class="form-select" name="status">
                                <option value="">Semua Status</option>
                                <option value="pending" <?php echo $status == 'pending' ? 'selected' : ''; ?>>Dalam Review</option>
                                <option value="reviewed" <?php echo $status == 'reviewed' ? 'selected' : ''; ?>>Telah Direview</option>
                                <option value="accepted" <?php echo $status == 'accepted' ? 'selected' : ''; ?>>Diterima</option>
                                <option value="rejected" <?php echo $status == 'rejected' ? 'selected' : ''; ?>>Ditolak</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Cari Pekerjaan/Perusahaan</label>
                            <input type="text" class="form-control" name="search" 
                                   value="<?php echo htmlspecialchars($search); ?>"
                                   placeholder="Nama pekerjaan atau perusahaan...">
                        </div>
                        <div class="col-md-2 d-flex align-items-end">
                            <button type="submit" class="btn btn-primary w-100">
                                <i class="fas fa-filter me-2"></i>Filter
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        
        <!-- Applications List -->
        <div class="row">
            <div class="col-12">
                <?php if (empty($applications)): ?>
                    <div class="empty-state">
                        <i class="fas fa-file-alt"></i>
                        <h4 class="mb-3">Belum ada lamaran</h4>
                        <p class="text-muted mb-4">
                            <?php if ($status || $search): ?>
                                Tidak ada lamaran yang sesuai dengan filter yang dipilih.
                            <?php else: ?>
                                Mulai cari lowongan dan kirim lamaran pertama Anda.
                            <?php endif; ?>
                        </p>
                        <a href="jobs.php" class="btn btn-primary">
                            <i class="fas fa-search me-2"></i>Cari Lowongan
                        </a>
                    </div>
                <?php else: ?>
                    <!-- Results Info -->
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div>
                            <strong><?php echo number_format($total); ?></strong> lamaran ditemukan
                        </div>
                        <div class="text-muted">
                            Halaman <?php echo $page; ?> dari <?php echo $total_pages; ?>
                        </div>
                    </div>
                    
                    <!-- Applications -->
                    <?php foreach($applications as $app): ?>
                        <div class="application-card">
                            <div class="row align-items-center">
                                <div class="col-md-8">
                                    <h5 class="mb-2"><?php echo htmlspecialchars($app['title']); ?></h5>
                                    <p class="text-muted mb-2">
                                        <i class="fas fa-building me-1"></i>
                                        <?php echo htmlspecialchars($app['company_name']); ?>
                                        <span class="mx-2">•</span>
                                        <i class="fas fa-map-marker-alt me-1"></i>
                                        <?php echo htmlspecialchars($app['location']); ?>
                                    </p>
                                    <div class="d-flex flex-wrap gap-2 mb-3">
                                        <span class="badge bg-light text-dark">
                                            <i class="fas fa-money-bill-wave me-1"></i>
                                            Rp <?php echo number_format($app['salary_min'], 0, ',', '.'); ?> - 
                                            Rp <?php echo number_format($app['salary_max'], 0, ',', '.'); ?>
                                        </span>
                                        <span class="badge bg-light text-dark">
                                            <i class="fas fa-briefcase me-1"></i>
                                            <?php echo htmlspecialchars($app['type']); ?>
                                        </span>
                                    </div>
                                    <div class="timeline">
                                        <div class="timeline-item">
                                            <small class="text-muted">
                                                <i class="fas fa-paper-plane me-1"></i>
                                                Lamaran dikirim: <?php echo date('d M Y', strtotime($app['applied_at'])); ?>
                                            </small>
                                        </div>
                                        <?php if ($app['status'] == 'reviewed' && $app['reviewed_at']): ?>
                                            <div class="timeline-item">
                                                <small class="text-muted">
                                                    <i class="fas fa-eye me-1"></i>
                                                    Direview: <?php echo date('d M Y', strtotime($app['reviewed_at'])); ?>
                                                </small>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (in_array($app['status'], ['accepted', 'rejected']) && $app['updated_at']): ?>
                                            <div class="timeline-item">
                                                <small class="text-muted">
                                                    <i class="fas fa-flag me-1"></i>
                                                    Keputusan: <?php echo date('d M Y', strtotime($app['updated_at'])); ?>
                                                </small>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="col-md-4 text-md-end">
                                    <div class="mb-3">
                                        <span class="status-badge status-<?php echo $app['status']; ?>">
                                            <?php 
                                            $status_text = [
                                                'pending' => 'Dalam Review',
                                                'reviewed' => 'Telah Direview',
                                                'accepted' => 'Diterima',
                                                'rejected' => 'Ditolak'
                                            ];
                                            echo $status_text[$app['status']] ?? $app['status'];
                                            ?>
                                        </span>
                                    </div>
                                    <div class="btn-group">
                                        <a href="application-detail.php?id=<?php echo $app['id']; ?>" 
                                           class="btn btn-outline-primary btn-sm">
                                            <i class="fas fa-eye me-1"></i>Detail
                                        </a>
                                        <a href="job-detail.php?id=<?php echo $app['job_id']; ?>" 
                                           class="btn btn-outline-secondary btn-sm">
                                            <i class="fas fa-external-link-alt me-1"></i>Lowongan
                                        </a>
                                    </div>
                                    <?php if ($app['status'] == 'pending'): ?>
                                        <div class="mt-2">
                                            <small class="text-muted">
                                                Estimasi: 7-14 hari kerja
                                            </small>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    
                    <!-- Pagination -->
                    <?php if ($total_pages > 1): ?>
                        <nav aria-label="Page navigation" class="mt-4">
                            <ul class="pagination justify-content-center">
                                <?php if ($page > 1): ?>
                                    <li class="page-item">
                                        <a class="page-link" 
                                           href="?<?php echo build_query_string($page - 1); ?>">
                                            <i class="fas fa-chevron-left"></i>
                                        </a>
                                    </li>
                                <?php endif; ?>
                                
                                <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                                    <li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>">
                                        <a class="page-link" 
                                           href="?<?php echo build_query_string($i); ?>">
                                            <?php echo $i; ?>
                                        </a>
                                    </li>
                                <?php endfor; ?>
                                
                                <?php if ($page < $total_pages): ?>
                                    <li class="page-item">
                                        <a class="page-link" 
                                           href="?<?php echo build_query_string($page + 1); ?>">
                                            <i class="fas fa-chevron-right"></i>
                                        </a>
                                    </li>
                                <?php endif; ?>
                            </ul>
                        </nav>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Tips Section -->
        <div class="row mt-5">
            <div class="col-12">
                <div class="card border-0 bg-light">
                    <div class="card-body">
                        <h5 class="mb-3">
                            <i class="fas fa-lightbulb text-warning me-2"></i>
                            Tips Meningkatkan Peluang Diterima
                        </h5>
                        <div class="row">
                            <div class="col-md-3">
                                <div class="d-flex align-items-start mb-3">
                                    <i class="fas fa-check-circle text-success mt-1 me-2"></i>
                                    <div>
                                        <h6 class="mb-1">Custom CV</h6>
                                        <p class="small text-muted mb-0">Sesuaikan CV dengan lowongan</p>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="d-flex align-items-start mb-3">
                                    <i class="fas fa-check-circle text-success mt-1 me-2"></i>
                                    <div>
                                        <h6 class="mb-1">Surat Lamaran</h6>
                                        <p class="small text-muted mb-0">Tulis yang personal dan relevan</p>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="d-flex align-items-start mb-3">
                                    <i class="fas fa-check-circle text-success mt-1 me-2"></i>
                                    <div>
                                        <h6 class="mb-1">Follow Up</h6>
                                        <p class="small text-muted mb-0">Kirim email follow up setelah 1 minggu</p>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="d-flex align-items-start mb-3">
                                    <i class="fas fa-check-circle text-success mt-1 me-2"></i>
                                    <div>
                                        <h6 class="mb-1">Portfolio</h6>
                                        <p class="small text-muted mb-0">Lampirkan portfolio jika relevan</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Student Info Footer -->
        <footer class="mt-5 pt-4 border-top">
            <div class="row">
                <div class="col-md-6">
                    <h6>JobPortal v2 - Riwayat Lamaran</h6>
                    <p class="text-muted small">
                        Sistem pelacakan lamaran kerja dengan keamanan data terjamin.
                    </p>
                </div>
                <div class="col-md-6 text-end">
                    <p class="small text-muted">
                        <i class="fas fa-user-graduate me-1"></i>
                        <?php echo $student_info['nama']; ?> - 
                        <?php echo $student_info['nim']; ?>
                        <br>
                        <?php echo $student_info['mata_kuliah']; ?> - UAS <?php echo $student_info['tahun']; ?>
                    </p>
                </div>
            </div>
        </footer>
    </div>
    
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js" 
            integrity="sha384-geWF76RCwLtnZ8qwWowPQNguL3RmwHVBC9FhGdlKrxdiJJigb/j/68SIy3Te4Bkz" 
            crossorigin="anonymous"></script>
    
    <script nonce="<?php echo $nonce; ?>">
        // Auto-submit form on status change
        document.querySelector('select[name="status"]').addEventListener('change', function() {
            this.form.submit();
        });
        
        // Export applications (placeholder)
        document.getElementById('exportBtn')?.addEventListener('click', function() {
            alert('Fitur ekspor data akan segera tersedia.');
        });
        
        // Print applications
        document.getElementById('printBtn')?.addEventListener('click', function() {
            window.print();
        });
        
        // Session activity tracking
        let lastActivity = Date.now();
        const SESSION_TIMEOUT = 30 * 60 * 1000; // 30 minutes
        
        document.addEventListener('mousemove', () => lastActivity = Date.now());
        document.addEventListener('keypress', () => lastActivity = Date.now());
        
        setInterval(() => {
            if (Date.now() - lastActivity > SESSION_TIMEOUT) {
                if (confirm('Sesi Anda telah berakhir. Lanjutkan sesi?')) {
                    fetch('keep-alive.php')
                        .then(() => lastActivity = Date.now());
                } else {
                    window.location.href = 'logout.php';
                }
            }
        }, 60000);
        
        // Security logging
        console.log('%c📄 Applications Security Active', 'color: #10b981; font-weight: bold;');
        console.log('Total Applications:', <?php echo $stats['total']; ?>);
        console.log('Filter Status:', '<?php echo $status ?: "All"; ?>');
    </script>
</body>
</html>

<?php
// Helper function for pagination
function build_query_string($page) {
    $params = $_GET;
    $params['page'] = $page;
    return http_build_query($params);
}
?>