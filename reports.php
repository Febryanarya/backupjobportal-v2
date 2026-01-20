<?php
// reports.php - User Reports/Statistics dengan Export PDF & Excel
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

$user_id = $_SESSION['user_id'];

// Get user info
try {
    $stmt = $pdo->prepare("SELECT full_name, email, created_at FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user_info = $stmt->fetch();
} catch (PDOException $e) {
    die("System error. Please try again later.");
}

// ============================================
// GET STATISTICS DATA
// ============================================

// Application Statistics
try {
    $app_stmt = $pdo->prepare("SELECT 
        COUNT(*) as total_applications,
        SUM(CASE WHEN status = 'submitted' THEN 1 ELSE 0 END) as submitted,
        SUM(CASE WHEN status = 'in_review' THEN 1 ELSE 0 END) as in_review,
        SUM(CASE WHEN status = 'accepted' THEN 1 ELSE 0 END) as accepted,
        SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending
        FROM applications WHERE user_id = ?");
    $app_stmt->execute([$user_id]);
    $app_stats = $app_stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $app_stats = ['total_applications' => 0, 'submitted' => 0, 'in_review' => 0, 
                  'accepted' => 0, 'rejected' => 0, 'pending' => 0];
}

// Resume Statistics
try {
    $resume_stmt = $pdo->prepare("SELECT 
        COUNT(*) as total_resumes,
        SUM(CASE WHEN is_default = 1 THEN 1 ELSE 0 END) as default_resumes,
        MAX(uploaded_at) as last_upload
        FROM user_resumes WHERE user_id = ?");
    $resume_stmt->execute([$user_id]);
    $resume_stats = $resume_stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $resume_stats = ['total_resumes' => 0, 'default_resumes' => 0, 'last_upload' => null];
}

// Recent Applications (last 5)
try {
    $recent_stmt = $pdo->prepare("SELECT 
        a.*, 
        j.title as job_title,
        c.name as company_name
        FROM applications a
        JOIN jobs j ON a.job_id = j.id
        JOIN companies c ON j.company_id = c.id
        WHERE a.user_id = ?
        ORDER BY a.applied_at DESC
        LIMIT 5");
    $recent_stmt->execute([$user_id]);
    $recent_apps = $recent_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $recent_apps = [];
}

// Monthly Applications Chart Data
try {
    $monthly_stmt = $pdo->prepare("SELECT 
        DATE_FORMAT(applied_at, '%M') as month_name,
        COUNT(*) as count
        FROM applications 
        WHERE user_id = ? AND YEAR(applied_at) = YEAR(CURDATE())
        GROUP BY DATE_FORMAT(applied_at, '%m')
        ORDER BY DATE_FORMAT(applied_at, '%m')");
    $monthly_stmt->execute([$user_id]);
    $monthly_data = $monthly_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $monthly_data = [];
}

// Status Distribution
$status_labels = ['Submitted', 'Pending', 'In Review', 'Accepted', 'Rejected'];
$status_data = [
    $app_stats['submitted'] ?? 0,
    $app_stats['pending'] ?? 0,
    $app_stats['in_review'] ?? 0,
    $app_stats['accepted'] ?? 0,
    $app_stats['rejected'] ?? 0
];

// Success Rate Calculation
$total_apps = $app_stats['total_applications'] ?? 1;
$accepted_apps = $app_stats['accepted'] ?? 0;
$success_rate = $total_apps > 0 ? round(($accepted_apps / $total_apps) * 100, 1) : 0;

// ============================================
// EXPORT FUNCTIONS
// ============================================

// Export to Excel
if (isset($_GET['export']) && $_GET['export'] == 'excel') {
    exportToExcel($user_info, $app_stats, $recent_apps, $resume_stats);
}

// Export to PDF
if (isset($_GET['export']) && $_GET['export'] == 'pdf') {
    exportToPDF($user_info, $app_stats, $recent_apps, $resume_stats, $student_info);
}

function exportToExcel($user_info, $app_stats, $recent_apps, $resume_stats) {
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="job_report_' . date('Ymd_His') . '.xls"');
    
    $html = '<html>';
    $html .= '<head><meta charset="UTF-8"><title>Job Application Report</title></head>';
    $html .= '<body>';
    $html .= '<h2>Job Application Report</h2>';
    $html .= '<h4>User: ' . htmlspecialchars($user_info['full_name']) . '</h4>';
    $html .= '<h5>Generated: ' . date('d F Y H:i:s') . '</h5>';
    
    // Summary Table
    $html .= '<table border="1">';
    $html .= '<tr><th colspan="2">SUMMARY STATISTICS</th></tr>';
    $html .= '<tr><td>Total Applications</td><td>' . ($app_stats['total_applications'] ?? 0) . '</td></tr>';
    $html .= '<tr><td>Accepted</td><td>' . ($app_stats['accepted'] ?? 0) . '</td></tr>';
    $html .= '<tr><td>Rejected</td><td>' . ($app_stats['rejected'] ?? 0) . '</td></tr>';
    $html .= '<tr><td>In Review</td><td>' . ($app_stats['in_review'] ?? 0) . '</td></tr>';
    $html .= '<tr><td>Success Rate</td><td>' . ($app_stats['total_applications'] > 0 ? 
             round((($app_stats['accepted'] ?? 0) / $app_stats['total_applications']) * 100, 1) : 0) . '%</td></tr>';
    $html .= '<tr><td>Total Resumes</td><td>' . ($resume_stats['total_resumes'] ?? 0) . '</td></tr>';
    $html .= '</table>';
    
    // Recent Applications Table
    if (!empty($recent_apps)) {
        $html .= '<br><br><h3>Recent Applications</h3>';
        $html .= '<table border="1">';
        $html .= '<tr><th>No</th><th>Job Title</th><th>Company</th><th>Status</th><th>Applied Date</th></tr>';
        
        foreach ($recent_apps as $index => $app) {
            $html .= '<tr>';
            $html .= '<td>' . ($index + 1) . '</td>';
            $html .= '<td>' . htmlspecialchars($app['job_title']) . '</td>';
            $html .= '<td>' . htmlspecialchars($app['company_name']) . '</td>';
            $html .= '<td>' . htmlspecialchars(ucfirst($app['status'])) . '</td>';
            $html .= '<td>' . date('d M Y', strtotime($app['applied_at'])) . '</td>';
            $html .= '</tr>';
        }
        $html .= '</table>';
    }
    
    $html .= '<br><br><p style="color: #666; font-size: 11px;">';
    $html .= 'Generated by JobPortal v2 - ' . date('Y') . '<br>';
    $html .= 'User: ' . htmlspecialchars($user_info['email']) . '<br>';
    $html .= 'Report ID: ' . uniqid();
    $html .= '</p>';
    
    $html .= '</body></html>';
    
    echo $html;
    exit();
}

function exportToPDF($user_info, $app_stats, $recent_apps, $resume_stats, $student_info) {
    // We'll create a simple HTML that can be printed as PDF
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="job_report_' . date('Ymd_His') . '.pdf"');
    
    $html = '<!DOCTYPE html>
    <html lang="id">
    <head>
        <meta charset="UTF-8">
        <title>Job Application Report - PDF</title>
        <style>
            body { font-family: Arial, sans-serif; margin: 20px; }
            h2 { color: #2c3e50; border-bottom: 2px solid #3498db; padding-bottom: 10px; }
            h3 { color: #34495e; margin-top: 20px; }
            table { width: 100%; border-collapse: collapse; margin: 15px 0; }
            th { background-color: #3498db; color: white; padding: 10px; text-align: left; }
            td { padding: 10px; border: 1px solid #ddd; }
            .summary-box { background-color: #f8f9fa; padding: 15px; border-radius: 5px; margin: 15px 0; }
            .footer { margin-top: 30px; padding-top: 15px; border-top: 1px solid #ddd; color: #666; font-size: 12px; }
            .success-rate { font-weight: bold; color: #27ae60; }
            .rejected { color: #e74c3c; }
            .accepted { color: #27ae60; }
        </style>
    </head>
    <body>';
    
    $html .= '<h2>Job Application Report</h2>';
    $html .= '<div class="summary-box">
                <h4>User Information</h4>
                <p><strong>Name:</strong> ' . htmlspecialchars($user_info['full_name']) . '</p>
                <p><strong>Email:</strong> ' . htmlspecialchars($user_info['email']) . '</p>
                <p><strong>Member Since:</strong> ' . date('d F Y', strtotime($user_info['created_at'])) . '</p>
                <p><strong>Report Date:</strong> ' . date('d F Y H:i:s') . '</p>
              </div>';
    
    // Summary Statistics
    $html .= '<h3>Application Statistics</h3>
              <table>
                <tr>
                    <th>Metric</th>
                    <th>Value</th>
                </tr>
                <tr>
                    <td>Total Applications</td>
                    <td>' . ($app_stats['total_applications'] ?? 0) . '</td>
                </tr>
                <tr>
                    <td>Accepted Applications</td>
                    <td class="accepted">' . ($app_stats['accepted'] ?? 0) . '</td>
                </tr>
                <tr>
                    <td>Rejected Applications</td>
                    <td class="rejected">' . ($app_stats['rejected'] ?? 0) . '</td>
                </tr>
                <tr>
                    <td>Applications In Review</td>
                    <td>' . ($app_stats['in_review'] ?? 0) . '</td>
                </tr>
                <tr>
                    <td>Pending Applications</td>
                    <td>' . ($app_stats['pending'] ?? 0) . '</td>
                </tr>
                <tr>
                    <td><strong>Success Rate</strong></td>
                    <td class="success-rate">' . ($app_stats['total_applications'] > 0 ? 
                     round((($app_stats['accepted'] ?? 0) / $app_stats['total_applications']) * 100, 1) : 0) . '%</td>
                </tr>
              </table>';
    
    // Resume Statistics
    $html .= '<h3>Resume Statistics</h3>
              <table>
                <tr>
                    <th>Metric</th>
                    <th>Value</th>
                </tr>
                <tr>
                    <td>Total Resumes</td>
                    <td>' . ($resume_stats['total_resumes'] ?? 0) . '</td>
                </tr>
                <tr>
                    <td>Default Resumes</td>
                    <td>' . ($resume_stats['default_resumes'] ?? 0) . '</td>
                </tr>
                <tr>
                    <td>Last Upload</td>
                    <td>' . ($resume_stats['last_upload'] ? date('d M Y', strtotime($resume_stats['last_upload'])) : 'Never') . '</td>
                </tr>
              </table>';
    
    // Recent Applications
    if (!empty($recent_apps)) {
        $html .= '<h3>Recent Applications (Last 5)</h3>
                  <table>
                    <tr>
                        <th>No</th>
                        <th>Job Title</th>
                        <th>Company</th>
                        <th>Status</th>
                        <th>Applied Date</th>
                    </tr>';
        
        foreach ($recent_apps as $index => $app) {
            $status_class = '';
            if ($app['status'] == 'accepted') $status_class = 'accepted';
            if ($app['status'] == 'rejected') $status_class = 'rejected';
            
            $html .= '<tr>
                        <td>' . ($index + 1) . '</td>
                        <td>' . htmlspecialchars($app['job_title']) . '</td>
                        <td>' . htmlspecialchars($app['company_name']) . '</td>
                        <td class="' . $status_class . '">' . ucfirst($app['status']) . '</td>
                        <td>' . date('d M Y', strtotime($app['applied_at'])) . '</td>
                      </tr>';
        }
        
        $html .= '</table>';
    }
    
    // Footer
    $html .= '<div class="footer">
                <p><strong>JobPortal v2 - User Report</strong></p>
                <p>Generated by: ' . htmlspecialchars($student_info['nama']) . ' (' . $student_info['nim'] . ')</p>
                <p>Course: ' . $student_info['mata_kuliah'] . ' - UAS</p>
                <p>Report ID: ' . uniqid() . '</p>
                <p>© ' . date('Y') . ' JobPortal v2. All rights reserved.</p>
              </div>';
    
    $html .= '</body></html>';
    
    // For demo purposes, we output HTML that can be printed as PDF
    // In production, you would use TCPDF, FPDF, or DOMPDF library
    echo $html;
    exit();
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
    <title>User Reports - JobPortal v2</title>
    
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
    
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    
    <style nonce="<?php echo $nonce; ?>">
        .report-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 30px 0;
            border-radius: 10px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            transition: transform 0.3s;
            height: 100%;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
        }
        
        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            margin-bottom: 15px;
        }
        
        .stat-number {
            font-size: 32px;
            font-weight: bold;
            margin: 10px 0;
        }
        
        .stat-label {
            color: #6c757d;
            font-size: 14px;
        }
        
        .chart-container {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        
        .recent-apps-table {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        
        .status-badge {
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 12px;
            font-weight: 500;
        }
        
        .status-pending { background: #fef3c7; color: #92400e; }
        .status-submitted { background: #dbeafe; color: #1e40af; }
        .status-in_review { background: #f3e8ff; color: #6b21a8; }
        .status-accepted { background: #d1fae5; color: #065f46; }
        .status-rejected { background: #fee2e2; color: #991b1b; }
        
        .export-buttons {
            position: sticky;
            top: 20px;
            z-index: 100;
        }
        
        .success-rate-circle {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto;
            font-size: 24px;
            font-weight: bold;
        }
        
        .progress-ring {
            width: 120px;
            height: 120px;
            margin: 0 auto 20px;
        }
        
        @media (max-width: 768px) {
            .stat-number {
                font-size: 24px;
            }
            
            .export-buttons {
                position: static;
                margin-bottom: 20px;
            }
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
                <a href="user-dashboard.php" class="btn btn-outline-primary btn-sm me-2">
                    <i class="fas fa-arrow-left me-1"></i> Dashboard
                </a>
                <a href="logout.php" class="btn btn-outline-danger btn-sm">
                    <i class="fas fa-sign-out-alt"></i>
                </a>
            </div>
        </div>
    </nav>
    
    <!-- Report Header -->
    <div class="report-header">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h1 class="mb-2"><i class="fas fa-chart-line me-3"></i>User Reports & Statistics</h1>
                    <p class="mb-0">Analytics dashboard for your job application activities</p>
                </div>
                <div class="col-md-4 text-end">
                    <div class="export-buttons">
                        <div class="btn-group shadow-sm">
                            <a href="?export=excel" class="btn btn-success">
                                <i class="fas fa-file-excel me-2"></i>Excel
                            </a>
                            <a href="?export=pdf" class="btn btn-danger">
                                <i class="fas fa-file-pdf me-2"></i>PDF
                            </a>
                            <button onclick="window.print()" class="btn btn-primary">
                                <i class="fas fa-print me-2"></i>Print
                            </button>
                        </div>
                        <p class="text-light small mt-2 mb-0">Export Date: <?php echo date('d F Y'); ?></p>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="container py-4">
        <!-- Summary Statistics -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon" style="background: #e3f2fd; color: #1976d2;">
                        <i class="fas fa-paper-plane"></i>
                    </div>
                    <div class="stat-number"><?php echo $app_stats['total_applications'] ?? 0; ?></div>
                    <div class="stat-label">Total Applications</div>
                    <small class="text-muted">All-time job applications</small>
                </div>
            </div>
            
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon" style="background: #e8f5e9; color: #388e3c;">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <div class="stat-number"><?php echo $app_stats['accepted'] ?? 0; ?></div>
                    <div class="stat-label">Accepted</div>
                    <small class="text-muted">Successful applications</small>
                </div>
            </div>
            
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon" style="background: #ffebee; color: #d32f2f;">
                        <i class="fas fa-times-circle"></i>
                    </div>
                    <div class="stat-number"><?php echo $app_stats['rejected'] ?? 0; ?></div>
                    <div class="stat-label">Rejected</div>
                    <small class="text-muted">Unsuccessful applications</small>
                </div>
            </div>
            
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon" style="background: #fff3e0; color: #f57c00;">
                        <i class="fas fa-file-alt"></i>
                    </div>
                    <div class="stat-number"><?php echo $resume_stats['total_resumes'] ?? 0; ?></div>
                    <div class="stat-label">Resumes</div>
                    <small class="text-muted">Uploaded CV/Resumes</small>
                </div>
            </div>
        </div>
        
        <!-- Charts and Detailed Stats -->
        <div class="row">
            <!-- Left Column: Charts -->
            <div class="col-lg-8">
                <!-- Status Distribution Chart -->
                <div class="chart-container">
                    <h5 class="mb-3">
                        <i class="fas fa-chart-pie me-2 text-primary"></i>
                        Application Status Distribution
                    </h5>
                    <canvas id="statusChart" height="200"></canvas>
                </div>
                
                <!-- Monthly Applications Chart -->
                <div class="chart-container">
                    <h5 class="mb-3">
                        <i class="fas fa-chart-bar me-2 text-primary"></i>
                        Monthly Applications (<?php echo date('Y'); ?>)
                    </h5>
                    <canvas id="monthlyChart" height="200"></canvas>
                </div>
            </div>
            
            <!-- Right Column: Details and Success Rate -->
            <div class="col-lg-4">
                <!-- Success Rate Card -->
                <div class="stat-card text-center">
                    <h5 class="mb-3">Success Rate</h5>
                    
                    <!-- Progress Ring -->
                    <div class="progress-ring">
                        <canvas id="successRateChart" width="120" height="120"></canvas>
                    </div>
                    
                    <div class="success-rate-circle" style="
                        background: conic-gradient(
                            #10b981 <?php echo $success_rate * 3.6; ?>deg, 
                            #e5e7eb 0deg
                        );
                        color: white;
                        font-size: 24px;
                        margin: -120px auto 20px;
                        position: relative;
                        z-index: 1;
                    ">
                        <div style="
                            width: 100px;
                            height: 100px;
                            background: white;
                            border-radius: 50%;
                            display: flex;
                            align-items: center;
                            justify-content: center;
                        ">
                            <span style="color: #10b981;"><?php echo $success_rate; ?>%</span>
                        </div>
                    </div>
                    
                    <p class="mb-1"><?php echo $accepted_apps; ?> of <?php echo $total_apps; ?> applications</p>
                    <small class="text-muted">Acceptance ratio</small>
                </div>
                
                <!-- Status Breakdown -->
                <div class="chart-container">
                    <h6 class="mb-3">
                        <i class="fas fa-list-ul me-2 text-primary"></i>
                        Status Breakdown
                    </h6>
                    <div class="list-group">
                        <div class="list-group-item d-flex justify-content-between align-items-center">
                            <span><i class="fas fa-paper-plane me-2" style="color: #3b82f6;"></i>Submitted</span>
                            <span class="badge bg-primary rounded-pill"><?php echo $app_stats['submitted'] ?? 0; ?></span>
                        </div>
                        <div class="list-group-item d-flex justify-content-between align-items-center">
                            <span><i class="fas fa-clock me-2" style="color: #f59e0b;"></i>Pending</span>
                            <span class="badge bg-warning rounded-pill"><?php echo $app_stats['pending'] ?? 0; ?></span>
                        </div>
                        <div class="list-group-item d-flex justify-content-between align-items-center">
                            <span><i class="fas fa-search me-2" style="color: #8b5cf6;"></i>In Review</span>
                            <span class="badge bg-purple rounded-pill"><?php echo $app_stats['in_review'] ?? 0; ?></span>
                        </div>
                        <div class="list-group-item d-flex justify-content-between align-items-center">
                            <span><i class="fas fa-check me-2" style="color: #10b981;"></i>Accepted</span>
                            <span class="badge bg-success rounded-pill"><?php echo $app_stats['accepted'] ?? 0; ?></span>
                        </div>
                        <div class="list-group-item d-flex justify-content-between align-items-center">
                            <span><i class="fas fa-times me-2" style="color: #ef4444;"></i>Rejected</span>
                            <span class="badge bg-danger rounded-pill"><?php echo $app_stats['rejected'] ?? 0; ?></span>
                        </div>
                    </div>
                </div>
                
                <!-- Quick Stats -->
                <div class="chart-container">
                    <h6 class="mb-3">
                        <i class="fas fa-bolt me-2 text-primary"></i>
                        Quick Stats
                    </h6>
                    <div class="row">
                        <div class="col-6 mb-3">
                            <div class="text-center p-3 bg-light rounded">
                                <div class="h4 mb-1"><?php echo $resume_stats['default_resumes'] ?? 0; ?></div>
                                <small class="text-muted">Default Resumes</small>
                            </div>
                        </div>
                        <div class="col-6 mb-3">
                            <div class="text-center p-3 bg-light rounded">
                                <div class="h4 mb-1"><?php echo count($recent_apps); ?></div>
                                <small class="text-muted">Recent Apps</small>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="text-center p-3 bg-light rounded">
                                <div class="h4 mb-1">
                                    <?php 
                                    $days_ago = 'N/A';
                                    if ($resume_stats['last_upload']) {
                                        $days = floor((time() - strtotime($resume_stats['last_upload'])) / (60 * 60 * 24));
                                        $days_ago = $days . 'd';
                                    }
                                    echo $days_ago;
                                    ?>
                                </div>
                                <small class="text-muted">Last Resume Upload</small>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="text-center p-3 bg-light rounded">
                                <div class="h4 mb-1">
                                    <?php 
                                    $member_days = floor((time() - strtotime($user_info['created_at'])) / (60 * 60 * 24));
                                    echo $member_days;
                                    ?>
                                </div>
                                <small class="text-muted">Days as Member</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Recent Applications Table -->
        <div class="row mt-4">
            <div class="col-12">
                <div class="recent-apps-table">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="mb-0">
                            <i class="fas fa-history me-2 text-primary"></i>
                            Recent Applications
                        </h5>
                        <a href="applications.php" class="btn btn-sm btn-outline-primary">
                            View All <i class="fas fa-arrow-right ms-1"></i>
                        </a>
                    </div>
                    
                    <?php if (!empty($recent_apps)): ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead class="table-light">
                                    <tr>
                                        <th>#</th>
                                        <th>Job Title</th>
                                        <th>Company</th>
                                        <th>Status</th>
                                        <th>Applied Date</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recent_apps as $index => $app): ?>
                                        <tr>
                                            <td><?php echo $index + 1; ?></td>
                                            <td>
                                                <strong><?php echo htmlspecialchars($app['job_title']); ?></strong>
                                            </td>
                                            <td><?php echo htmlspecialchars($app['company_name']); ?></td>
                                            <td>
                                                <span class="status-badge status-<?php echo $app['status']; ?>">
                                                    <?php echo ucfirst($app['status']); ?>
                                                </span>
                                            </td>
                                            <td><?php echo date('d M Y', strtotime($app['applied_at'])); ?></td>
                                            <td>
                                                <a href="application-detail.php?id=<?php echo $app['id']; ?>" 
                                                   class="btn btn-sm btn-outline-primary">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-5">
                            <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                            <p class="text-muted">No applications yet. Start applying for jobs!</p>
                            <a href="jobs.php" class="btn btn-primary">
                                <i class="fas fa-briefcase me-2"></i>Browse Jobs
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <!-- Student Info Footer -->
        <div class="mt-4 pt-4 border-top">
            <div class="row">
                <div class="col-md-6">
                    <h6>JobPortal v2 - Reports & Analytics</h6>
                    <p class="small text-muted mb-0">
                        Advanced reporting system with export capabilities.
                    </p>
                </div>
                <div class="col-md-6 text-end">
                    <p class="small text-muted mb-0">
                        <i class="fas fa-user-graduate me-1"></i>
                        <?php echo $student_info['nama']; ?> - 
                        <?php echo $student_info['nim']; ?>
                        <br>
                        <?php echo $student_info['mata_kuliah']; ?> - UAS Pertemuan 14
                    </p>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js" 
            integrity="sha384-geWF76RCwLtnZ8qwWowPQNguL3RmwHVBC9FhGdlKrxdiJJigb/j/68SIy3Te4Bkz" 
            crossorigin="anonymous"></script>
    
    <!-- Charts Script -->
    <script nonce="<?php echo $nonce; ?>">
        // Status Distribution Chart
        const statusCtx = document.getElementById('statusChart').getContext('2d');
        const statusChart = new Chart(statusCtx, {
            type: 'doughnut',
            data: {
                labels: <?php echo json_encode($status_labels); ?>,
                datasets: [{
                    data: <?php echo json_encode($status_data); ?>,
                    backgroundColor: [
                        '#3b82f6', // Submitted - Blue
                        '#f59e0b', // Pending - Amber
                        '#8b5cf6', // In Review - Purple
                        '#10b981', // Accepted - Emerald
                        '#ef4444'  // Rejected - Red
                    ],
                    borderWidth: 2,
                    borderColor: '#fff'
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        position: 'bottom',
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                let label = context.label || '';
                                let value = context.raw || 0;
                                let total = context.dataset.data.reduce((a, b) => a + b, 0);
                                let percentage = Math.round((value / total) * 100);
                                return `${label}: ${value} (${percentage}%)`;
                            }
                        }
                    }
                }
            }
        });
        
        // Monthly Applications Chart
        const monthlyCtx = document.getElementById('monthlyChart').getContext('2d');
        const monthlyChart = new Chart(monthlyCtx, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode(array_column($monthly_data, 'month_name')); ?>,
                datasets: [{
                    label: 'Applications',
                    data: <?php echo json_encode(array_column($monthly_data, 'count')); ?>,
                    backgroundColor: 'rgba(59, 130, 246, 0.5)',
                    borderColor: 'rgb(59, 130, 246)',
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            stepSize: 1
                        }
                    }
                }
            }
        });
        
        // Success Rate Gauge Chart
        const successCtx = document.getElementById('successRateChart').getContext('2d');
        const successRate = <?php echo $success_rate; ?>;
        
        // Draw the background circle
        successCtx.beginPath();
        successCtx.arc(60, 60, 50, 0, 2 * Math.PI);
        successCtx.fillStyle = '#e5e7eb';
        successCtx.fill();
        
        // Draw the progress arc
        const progressAngle = (successRate / 100) * 2 * Math.PI;
        successCtx.beginPath();
        successCtx.arc(60, 60, 50, -0.5 * Math.PI, progressAngle - 0.5 * Math.PI);
        successCtx.lineWidth = 10;
        successCtx.strokeStyle = '#10b981';
        successCtx.stroke();
        
        // Draw the center text
        successCtx.font = '16px Arial';
        successCtx.fillStyle = '#374151';
        successCtx.textAlign = 'center';
        successCtx.textBaseline = 'middle';
        successCtx.fillText(`${successRate}%`, 60, 60);
        
        // Print optimization
        document.addEventListener('DOMContentLoaded', function() {
            const printBtn = document.querySelector('button[onclick="window.print()"]');
            printBtn.addEventListener('click', function() {
                // Add print-specific styles
                const style = document.createElement('style');
                style.innerHTML = `
                    @media print {
                        .navbar, .export-buttons, button, a:not(.print-link) { 
                            display: none !important; 
                        }
                        .stat-card, .chart-container, .recent-apps-table {
                            box-shadow: none !important;
                            border: 1px solid #ddd !important;
                            break-inside: avoid;
                        }
                        body { background: white !important; }
                        .report-header { background: #f8f9fa !important; color: black !important; }
                        h1, h2, h3, h4, h5, h6 { color: black !important; }
                    }
                `;
                document.head.appendChild(style);
                
                // Add print header
                const printHeader = document.createElement('div');
                printHeader.className = 'print-header';
                printHeader.innerHTML = `
                    <h2>JobPortal v2 - User Report</h2>
                    <p><strong>User:</strong> <?php echo htmlspecialchars($user_info['full_name']); ?></p>
                    <p><strong>Report Date:</strong> ${new Date().toLocaleDateString('id-ID', {
                        weekday: 'long', year: 'numeric', month: 'long', day: 'numeric'
                    })}</p>
                    <hr>
                `;
                document.body.insertBefore(printHeader, document.body.firstChild);
            });
        });
        
        // Security logging
        console.log('%c📊 Reports System Active', 'color: #3b82f6; font-weight: bold;');
        console.log('User:', '<?php echo htmlspecialchars($user_info['full_name']); ?>');
        console.log('Applications:', <?php echo $app_stats['total_applications'] ?? 0; ?>);
        console.log('Success Rate:', <?php echo $success_rate; ?> + '%');
        console.log('Export Functions:', 'Excel & PDF Ready');
    </script>
</body>
</html>