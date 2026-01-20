<?php
// jobs.php - Halaman Pencarian Lowongan dengan Keamanan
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

// Get search parameters
$search = $_GET['search'] ?? '';
$category = $_GET['category'] ?? '';
$location = $_GET['location'] ?? '';
$page = max(1, intval($_GET['page'] ?? 1));
$limit = 10;
$offset = ($page - 1) * $limit;

// Build query
$where = ["j.status = 'active'"];
$params = [];

if (!empty($search)) {
    $where[] = "(j.title LIKE ? OR j.description LIKE ? OR c.name LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
}

if (!empty($category)) {
    $where[] = "j.category = ?";
    $params[] = $category;
}

if (!empty($location)) {
    $where[] = "j.location LIKE ?";
    $params[] = "%$location%";
}

$where_sql = implode(' AND ', $where);

// Get total count
try {
    $count_sql = "SELECT COUNT(*) as total FROM jobs j 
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

// Get jobs
try {
    $jobs_sql = "SELECT j.*, c.name as company_name, c.logo as company_logo 
                 FROM jobs j 
                 JOIN companies c ON j.company_id = c.id 
                 WHERE $where_sql 
                 ORDER BY j.created_at DESC 
                 LIMIT ? OFFSET ?";
    
    $stmt = $pdo->prepare($jobs_sql);
    $final_params = array_merge($params, [$limit, $offset]);
    $stmt->execute($final_params);
    $jobs = $stmt->fetchAll();
} catch (PDOException $e) {
    $jobs = [];
}

// Get categories for filter
try {
    $cat_stmt = $pdo->query("SELECT DISTINCT category FROM jobs WHERE category IS NOT NULL ORDER BY category");
    $categories = $cat_stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
    $categories = [];
}

// Get locations for filter
try {
    $loc_stmt = $pdo->query("SELECT DISTINCT location FROM jobs WHERE location IS NOT NULL ORDER BY location");
    $locations = $loc_stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
    $locations = [];
}

$nonce = base64_encode(random_bytes(16));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cari Lowongan - JobPortal v2</title>
    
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
        .job-card {
            border: 1px solid #dee2e6;
            border-radius: 10px;
            transition: all 0.3s;
            margin-bottom: 20px;
        }
        
        .job-card:hover {
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            border-color: #2563eb;
        }
        
        .job-type {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
        }
        
        .job-type-fulltime { background: #d1fae5; color: #065f46; }
        .job-type-parttime { background: #fef3c7; color: #92400e; }
        .job-type-internship { background: #dbeafe; color: #1e40af; }
        
        .filter-card {
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            padding: 20px;
            position: sticky;
            top: 20px;
        }
        
        .pagination .page-link {
            border-radius: 5px;
            margin: 0 2px;
        }
        
        .search-highlight {
            background-color: #fff3cd;
            padding: 2px 4px;
            border-radius: 3px;
        }
        
        .security-banner {
            background: linear-gradient(135deg, #1e293b, #0f172a);
            color: white;
            padding: 10px 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 0.9rem;
        }
        
        @media (max-width: 768px) {
            .filter-card {
                position: static;
                margin-bottom: 20px;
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
            <div class="d-flex align-items-center">
                <a href="user-dashboard.php" class="btn btn-outline-primary btn-sm me-2">
                    <i class="fas fa-arrow-left"></i> Dashboard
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
                    <strong>Cari Lowongan dengan Aman</strong>
                    <div class="small">Data pribadi Anda terlindungi dengan enkripsi 256-bit</div>
                </div>
            </div>
        </div>
        
        <!-- Page Header -->
        <div class="row mb-4">
            <div class="col-12">
                <h2 class="mb-3">
                    <i class="fas fa-search text-primary me-2"></i>
                    Cari Lowongan Kerja
                </h2>
                <p class="text-muted">
                    Temukan pekerjaan impian Anda dari <?php echo number_format($total); ?> lowongan tersedia
                </p>
            </div>
        </div>
        
        <!-- Search & Filters -->
        <div class="row">
            <!-- Filters -->
            <div class="col-lg-3">
                <div class="filter-card">
                    <h5 class="mb-3">
                        <i class="fas fa-filter text-primary me-2"></i>
                        Filter Pencarian
                    </h5>
                    
                    <form method="GET" action="" id="searchForm">
                        <div class="mb-3">
                            <label class="form-label">Kata Kunci</label>
                            <input type="text" class="form-control" name="search" 
                                   value="<?php echo htmlspecialchars($search); ?>"
                                   placeholder="Posisi, perusahaan, skill...">
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Kategori</label>
                            <select class="form-select" name="category">
                                <option value="">Semua Kategori</option>
                                <?php foreach($categories as $cat): ?>
                                    <option value="<?php echo htmlspecialchars($cat); ?>"
                                        <?php echo ($category == $cat) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($cat); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Lokasi</label>
                            <select class="form-select" name="location">
                                <option value="">Semua Lokasi</option>
                                <?php foreach($locations as $loc): ?>
                                    <option value="<?php echo htmlspecialchars($loc); ?>"
                                        <?php echo ($location == $loc) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($loc); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <button type="submit" class="btn btn-primary w-100 mb-2">
                            <i class="fas fa-search me-2"></i>Cari Lowongan
                        </button>
                        
                        <a href="jobs.php" class="btn btn-outline-secondary w-100">
                            <i class="fas fa-redo me-2"></i>Reset Filter
                        </a>
                    </form>
                    
                    <!-- Student Info -->
                    <div class="mt-4 pt-3 border-top">
                        <small class="text-muted">
                            <i class="fas fa-user-graduate me-1"></i>
                            <?php echo $student_info['nama']; ?> - 
                            <?php echo $student_info['mata_kuliah']; ?>
                        </small>
                    </div>
                </div>
            </div>
            
            <!-- Job Results -->
            <div class="col-lg-9">
                <?php if (empty($jobs) && ($search || $category || $location)): ?>
                    <div class="card border-0 shadow-sm">
                        <div class="card-body text-center py-5">
                            <i class="fas fa-search fa-3x text-muted mb-3"></i>
                            <h4>Tidak ada lowongan ditemukan</h4>
                            <p class="text-muted mb-3">
                                Coba gunakan kata kunci yang berbeda atau hapus filter
                            </p>
                            <a href="jobs.php" class="btn btn-primary">
                                <i class="fas fa-redo me-2"></i>Tampilkan Semua Lowongan
                            </a>
                        </div>
                    </div>
                <?php elseif (empty($jobs)): ?>
                    <div class="card border-0 shadow-sm">
                        <div class="card-body text-center py-5">
                            <i class="fas fa-briefcase fa-3x text-muted mb-3"></i>
                            <h4>Belum ada lowongan tersedia</h4>
                            <p class="text-muted">Coba lagi nanti</p>
                        </div>
                    </div>
                <?php else: ?>
                    <!-- Results Info -->
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div>
                            <strong><?php echo number_format($total); ?></strong> lowongan ditemukan
                            <?php if ($search): ?>
                                untuk "<strong><?php echo htmlspecialchars($search); ?></strong>"
                            <?php endif; ?>
                        </div>
                        <div class="text-muted">
                            Halaman <?php echo $page; ?> dari <?php echo $total_pages; ?>
                        </div>
                    </div>
                    
                    <!-- Job List -->
                    <?php foreach($jobs as $job): ?>
                        <div class="card job-card">
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-9">
                                        <h5 class="card-title">
                                            <a href="job-detail.php?id=<?php echo $job['id']; ?>" 
                                               class="text-decoration-none text-dark">
                                                <?php 
                                                if ($search) {
                                                    echo highlight_search($job['title'], $search);
                                                } else {
                                                    echo htmlspecialchars($job['title']);
                                                }
                                                ?>
                                            </a>
                                        </h5>
                                        <p class="card-text">
                                            <i class="fas fa-building text-muted me-1"></i>
                                            <?php echo htmlspecialchars($job['company_name']); ?>
                                        </p>
                                        <div class="mb-2">
                                            <span class="badge bg-light text-dark me-2">
                                                <i class="fas fa-map-marker-alt me-1"></i>
                                                <?php echo htmlspecialchars($job['location']); ?>
                                            </span>
                                            <span class="badge bg-light text-dark me-2">
                                                <i class="fas fa-money-bill-wave me-1"></i>
                                                Rp <?php echo number_format($job['salary_min'], 0, ',', '.'); ?> - 
                                                Rp <?php echo number_format($job['salary_max'], 0, ',', '.'); ?>
                                            </span>
                                            <span class="job-type job-type-<?php echo strtolower($job['type']); ?>">
                                                <?php echo htmlspecialchars($job['type']); ?>
                                            </span>
                                        </div>
                                        <p class="card-text text-muted small">
                                            <?php 
                                            $desc = strip_tags($job['description']);
                                            echo strlen($desc) > 150 ? substr($desc, 0, 150) . '...' : $desc;
                                            ?>
                                        </p>
                                        <small class="text-muted">
                                            <i class="fas fa-clock me-1"></i>
                                            Diposting <?php echo time_ago($job['created_at']); ?>
                                        </small>
                                    </div>
                                    <div class="col-md-3 text-md-end">
                                        <a href="job-detail.php?id=<?php echo $job['id']; ?>" 
                                           class="btn btn-primary mb-2">
                                            <i class="fas fa-eye me-1"></i>Lihat Detail
                                        </a>
                                        <br>
                                        <small class="text-muted">
                                            <i class="fas fa-users me-1"></i>
                                            <?php echo $job['applicants']; ?> pelamar
                                        </small>
                                    </div>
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
        
        <!-- Footer -->
        <footer class="mt-5 pt-4 border-top">
            <div class="row">
                <div class="col-md-6">
                    <h6>JobPortal v2</h6>
                    <p class="text-muted small">
                        Sistem pencarian lowongan kerja dengan keamanan terintegrasi.
                    </p>
                </div>
                <div class="col-md-6 text-end">
                    <p class="small text-muted">
                        <i class="fas fa-user-graduate me-1"></i>
                        <?php echo $student_info['nama']; ?> - 
                        <?php echo $student_info['nim']; ?>
                        <br>
                        <?php echo $student_info['mata_kuliah']; ?> - <?php echo $student_info['tahun']; ?>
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
        // Form auto-submit on filter change
        document.querySelectorAll('#searchForm select').forEach(select => {
            select.addEventListener('change', function() {
                document.getElementById('searchForm').submit();
            });
        });
        
        // Prevent multiple form submissions
        document.getElementById('searchForm').addEventListener('submit', function(e) {
            const submitBtn = this.querySelector('button[type="submit"]');
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Mencari...';
            submitBtn.disabled = true;
        });
        
        // Session timeout warning
        let warningShown = false;
        const WARNING_TIME = 25 * 60 * 1000; // 25 minutes
        const TIMEOUT_TIME = 30 * 60 * 1000; // 30 minutes
        
        setTimeout(() => {
            if (!warningShown) {
                warningShown = true;
                if (confirm('Sesi Anda akan segera berakhir. Lanjutkan sesi?')) {
                    // Send keep-alive request
                    fetch('keep-alive.php', { method: 'POST' })
                        .then(() => {
                            warningShown = false;
                            setTimeout(showTimeoutWarning, WARNING_TIME);
                        });
                }
            }
        }, WARNING_TIME);
        
        // Log security event
        console.log('🔍 Job search initiated with filters:', {
            search: '<?php echo $search; ?>',
            category: '<?php echo $category; ?>',
            location: '<?php echo $location; ?>'
        });
    </script>
</body>
</html>

<?php
// Helper functions
function highlight_search($text, $search) {
    $search = preg_quote($search, '/');
    return preg_replace("/($search)/i", '<span class="search-highlight">$1</span>', htmlspecialchars($text));
}

function time_ago($date) {
    $time = strtotime($date);
    $now = time();
    $diff = $now - $time;
    
    if ($diff < 60) return 'baru saja';
    if ($diff < 3600) return floor($diff/60) . ' menit lalu';
    if ($diff < 86400) return floor($diff/3600) . ' jam lalu';
    if ($diff < 604800) return floor($diff/86400) . ' hari lalu';
    return date('d M Y', $time);
}

function build_query_string($page) {
    $params = $_GET;
    $params['page'] = $page;
    return http_build_query($params);
}
?>