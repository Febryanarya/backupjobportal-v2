<?php
// index.php - LANDING PAGE JOB PORTAL
session_start();

// Jika sudah login, redirect ke dashboard
if (isset($_SESSION['user_id'])) {
    if ($_SESSION['role'] === 'admin') {
        header('Location: admin/dashboard.php');
    } else {
        header('Location: public');
    }
    exit();
}
?>
<!DOCTYPE html>
<html lang="id" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    
    <meta name="description" content="JobPortal - Temukan lowongan kerja terbaik di perusahaan ternama">
    <meta name="keywords" content="lowongan kerja, karir, pekerjaan, rekrutmen, job portal">
    
    <title>JobPortal - Temukan Karir Impian Anda</title>
    
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --primary: #2563eb;
            --secondary: #3b82f6;
            --success: #10b981;
            --warning: #f59e0b;
            --dark: #1e293b;
            --light: #f8fafc;
        }
        
        body {
            font-family: 'Poppins', sans-serif;
            color: var(--dark);
        }
        
        /* Navbar */
        .navbar {
            background: white;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .navbar-brand {
            font-weight: 700;
            font-size: 1.8rem;
            color: var(--primary);
        }
        
        .navbar-brand span {
            color: var(--warning);
        }
        
        /* Hero Section */
        .hero-section {
            background: linear-gradient(rgba(37, 99, 235, 0.9), rgba(59, 130, 246, 0.9)),
                        url('https://images.unsplash.com/photo-1486406146926-c627a92ad1ab?ixlib=rb-4.0.3&auto=format&fit=crop&w=1200&q=80');
            background-size: cover;
            background-position: center;
            color: white;
            padding: 150px 0 100px;
        }
        
        .hero-title {
            font-size: 3.5rem;
            font-weight: 700;
            margin-bottom: 1rem;
        }
        
        /* Job Categories */
        .category-card {
            background: white;
            border-radius: 10px;
            padding: 25px;
            text-align: center;
            border: 1px solid #e5e7eb;
            transition: all 0.3s ease;
            height: 100%;
        }
        
        .category-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0,0,0,0.1);
            border-color: var(--primary);
        }
        
        .category-icon {
            width: 60px;
            height: 60px;
            background: var(--primary);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            color: white;
            font-size: 1.5rem;
        }
        
        /* Job Cards */
        .job-card {
            background: white;
            border-radius: 10px;
            padding: 25px;
            margin-bottom: 20px;
            border: 1px solid #e5e7eb;
            transition: all 0.3s ease;
        }
        
        .job-card:hover {
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            border-color: var(--primary);
        }
        
        .job-type {
            padding: 3px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
        }
        
        .job-type.fulltime {
            background: #d1fae5;
            color: #065f46;
        }
        
        .job-type.parttime {
            background: #fef3c7;
            color: #92400e;
        }
        
        /* Statistics */
        .stat-box {
            text-align: center;
            padding: 30px;
            background: white;
            border-radius: 10px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        
        .stat-number {
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--primary);
            margin-bottom: 10px;
        }
        
        /* CTA Section */
        .cta-section {
            background: linear-gradient(135deg, var(--dark) 0%, #0f172a 100%);
            color: white;
            padding: 80px 0;
        }
        
        /* Footer */
        footer {
            background: #1e293b;
            color: white;
            padding: 50px 0 20px;
        }
        
        .footer-links a {
            color: #cbd5e1;
            text-decoration: none;
            transition: color 0.3s;
        }
        
        .footer-links a:hover {
            color: white;
        }
        
        @media (max-width: 768px) {
            .hero-title {
                font-size: 2.5rem;
            }
            
            .hero-section {
                padding: 120px 0 60px;
                text-align: center;
            }
        }
    </style>
</head>
<body>
    <!-- Navigation Bar -->
    <nav class="navbar navbar-expand-lg navbar-light sticky-top">
        <div class="container">
            <a class="navbar-brand" href="index.php">
                <i class="fas fa-briefcase me-2"></i>Job<span>Portal</span>
            </a>
            
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="#categories">Kategori</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#jobs">Lowongan</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#perusahaan">Perusahaan</a>
                    </li>
                    <li class="nav-item ms-2">
                        <a href="login.php" class="btn btn-outline-primary">
                            <i class="fas fa-sign-in-alt me-1"></i>Login
                        </a>
                    </li>
                    <li class="nav-item ms-2">
                        <a href="register.php" class="btn btn-primary">
                            <i class="fas fa-user-plus me-1"></i>Daftar
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Hero Section -->
    <section class="hero-section">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-lg-7">
                    <h1 class="hero-title">
                        Temukan Karir Impian<br>
                        <span class="text-warning">Anda Disini</span>
                    </h1>
                    <p class="lead mb-4">
                        Ribuan lowongan kerja dari perusahaan terpercaya menunggu Anda. 
                        Bergabunglah dengan komunitas pencari kerja terbesar di Indonesia.
                    </p>
                    <div class="mt-4">
                        <a href="register.php" class="btn btn-light btn-lg px-4 py-3 me-3">
                            <i class="fas fa-user-plus me-2"></i>Daftar Gratis
                        </a>
                        <a href="#jobs" class="btn btn-outline-light btn-lg px-4 py-3">
                            <i class="fas fa-search me-2"></i>Cari Lowongan
                        </a>
                    </div>
                    
                    <!-- Quick Stats -->
                    <div class="row mt-5">
                        <div class="col-md-4 mb-3">
                            <div class="d-flex align-items-center">
                                <i class="fas fa-briefcase text-warning fs-3 me-3"></i>
                                <div>
                                    <h4 class="mb-0">1,250+</h4>
                                    <small>Lowongan Aktif</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <div class="d-flex align-items-center">
                                <i class="fas fa-building text-info fs-3 me-3"></i>
                                <div>
                                    <h4 class="mb-0">500+</h4>
                                    <small>Perusahaan</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <div class="d-flex align-items-center">
                                <i class="fas fa-users text-success fs-3 me-3"></i>
                                <div>
                                    <h4 class="mb-0">12,500+</h4>
                                    <small>Member Aktif</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-5 text-center d-none d-lg-block">
                    <img src="https://cdn-icons-png.flaticon.com/512/3208/3208720.png" 
                         alt="Job Search" 
                         class="img-fluid"
                         style="max-width: 100%; height: auto;">
                </div>
            </div>
        </div>
    </section>

    <!-- Job Categories -->
    <section id="categories" class="py-5 bg-light">
        <div class="container">
            <div class="row mb-5">
                <div class="col-12 text-center">
                    <h2 class="display-5 fw-bold mb-3">Kategori Pekerjaan</h2>
                    <p class="lead text-muted">Temukan pekerjaan sesuai bidang keahlian Anda</p>
                </div>
            </div>
            
            <div class="row g-4">
                <div class="col-md-3 col-sm-6">
                    <div class="category-card">
                        <div class="category-icon">
                            <i class="fas fa-code"></i>
                        </div>
                        <h5>Teknologi</h5>
                        <p class="text-muted small mb-0">350+ lowongan</p>
                    </div>
                </div>
                
                <div class="col-md-3 col-sm-6">
                    <div class="category-card">
                        <div class="category-icon" style="background: var(--success);">
                            <i class="fas fa-chart-line"></i>
                        </div>
                        <h5>Keuangan</h5>
                        <p class="text-muted small mb-0">280+ lowongan</p>
                    </div>
                </div>
                
                <div class="col-md-3 col-sm-6">
                    <div class="category-card">
                        <div class="category-icon" style="background: var(--warning);">
                            <i class="fas fa-stethoscope"></i>
                        </div>
                        <h5>Kesehatan</h5>
                        <p class="text-muted small mb-0">190+ lowongan</p>
                    </div>
                </div>
                
                <div class="col-md-3 col-sm-6">
                    <div class="category-card">
                        <div class="category-icon" style="background: #8b5cf6;">
                            <i class="fas fa-graduation-cap"></i>
                        </div>
                        <h5>Pendidikan</h5>
                        <p class="text-muted small mb-0">220+ lowongan</p>
                    </div>
                </div>
            </div>
            
            <div class="row g-4 mt-3">
                <div class="col-md-3 col-sm-6">
                    <div class="category-card">
                        <div class="category-icon" style="background: #ef4444;">
                            <i class="fas fa-shopping-bag"></i>
                        </div>
                        <h5>Marketing</h5>
                        <p class="text-muted small mb-0">310+ lowongan</p>
                    </div>
                </div>
                
                <div class="col-md-3 col-sm-6">
                    <div class="category-card">
                        <div class="category-icon" style="background: #06b6d4;">
                            <i class="fas fa-cogs"></i>
                        </div>
                        <h5>Engineering</h5>
                        <p class="text-muted small mb-0">270+ lowongan</p>
                    </div>
                </div>
                
                <div class="col-md-3 col-sm-6">
                    <div class="category-card">
                        <div class="category-icon" style="background: #f97316;">
                            <i class="fas fa-hammer"></i>
                        </div>
                        <h5>Konstruksi</h5>
                        <p class="text-muted small mb-0">180+ lowongan</p>
                    </div>
                </div>
                
                <div class="col-md-3 col-sm-6">
                    <div class="category-card">
                        <div class="category-icon" style="background: #ec4899;">
                            <i class="fas fa-paint-brush"></i>
                        </div>
                        <h5>Desain</h5>
                        <p class="text-muted small mb-0">240+ lowongan</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Featured Jobs -->
    <section id="jobs" class="py-5 bg-white">
        <div class="container">
            <div class="row mb-5">
                <div class="col-12 text-center">
                    <h2 class="display-5 fw-bold mb-3">Lowongan Terbaru</h2>
                    <p class="lead text-muted">Rekomendasi pekerjaan untuk Anda</p>
                </div>
            </div>
            
            <div class="row">
                <!-- Job 1 -->
                <div class="col-lg-6 mb-4">
                    <div class="job-card">
                        <div class="d-flex justify-content-between align-items-start mb-3">
                            <div>
                                <h4 class="mb-1">Full Stack Developer</h4>
                                <p class="text-muted mb-2">PT. Tech Solutions Indonesia</p>
                            </div>
                            <span class="job-type fulltime">Full Time</span>
                        </div>
                        <p class="text-muted mb-3">
                            Membangun aplikasi web modern dengan React.js dan Node.js. 
                            Pengalaman 2+ tahun.
                        </p>
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <span class="badge bg-light text-dark me-2">
                                    <i class="fas fa-map-marker-alt me-1"></i> Jakarta
                                </span>
                                <span class="badge bg-light text-dark">
                                    <i class="fas fa-money-bill-wave me-1"></i> Rp 12-18 Jt
                                </span>
                            </div>
                            <small class="text-muted">Posted 2 days ago</small>
                        </div>
                    </div>
                </div>
                
                <!-- Job 2 -->
                <div class="col-lg-6 mb-4">
                    <div class="job-card">
                        <div class="d-flex justify-content-between align-items-start mb-3">
                            <div>
                                <h4 class="mb-1">Digital Marketing Specialist</h4>
                                <p class="text-muted mb-2">PT. Digital Growth</p>
                            </div>
                            <span class="job-type fulltime">Full Time</span>
                        </div>
                        <p class="text-muted mb-3">
                            Mengelola kampanye digital marketing dan sosial media. 
                            Pengalaman SEO dan Google Ads.
                        </p>
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <span class="badge bg-light text-dark me-2">
                                    <i class="fas fa-map-marker-alt me-1"></i> Bandung
                                </span>
                                <span class="badge bg-light text-dark">
                                    <i class="fas fa-money-bill-wave me-1"></i> Rp 8-12 Jt
                                </span>
                            </div>
                            <small class="text-muted">Posted 1 day ago</small>
                        </div>
                    </div>
                </div>
                
                <!-- Job 3 -->
                <div class="col-lg-6 mb-4">
                    <div class="job-card">
                        <div class="d-flex justify-content-between align-items-start mb-3">
                            <div>
                                <h4 class="mb-1">Data Analyst</h4>
                                <p class="text-muted mb-2">PT. Fintech Indonesia</p>
                            </div>
                            <span class="job-type fulltime">Full Time</span>
                        </div>
                        <p class="text-muted mb-3">
                            Analisis data keuangan dan membuat laporan dashboard. 
                            Menguasai SQL dan Python.
                        </p>
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <span class="badge bg-light text-dark me-2">
                                    <i class="fas fa-map-marker-alt me-1"></i> Surabaya
                                </span>
                                <span class="badge bg-light text-dark">
                                    <i class="fas fa-money-bill-wave me-1"></i> Rp 10-15 Jt
                                </span>
                            </div>
                            <small class="text-muted">Posted 3 days ago</small>
                        </div>
                    </div>
                </div>
                
                <!-- Job 4 -->
                <div class="col-lg-6 mb-4">
                    <div class="job-card">
                        <div class="d-flex justify-content-between align-items-start mb-3">
                            <div>
                                <h4 class="mb-1">Graphic Designer</h4>
                                <p class="text-muted mb-2">PT. Creative Media</p>
                            </div>
                            <span class="job-type parttime">Part Time</span>
                        </div>
                        <p class="text-muted mb-3">
                            Mendesain konten visual untuk sosial media dan website. 
                            Menguasai Adobe Creative Suite.
                        </p>
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <span class="badge bg-light text-dark me-2">
                                    <i class="fas fa-map-marker-alt me-1"></i> Remote
                                </span>
                                <span class="badge bg-light text-dark">
                                    <i class="fas fa-money-bill-wave me-1"></i> Rp 5-8 Jt
                                </span>
                            </div>
                            <small class="text-muted">Posted 5 days ago</small>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="text-center mt-4">
                <a href="login.php" class="btn btn-primary btn-lg px-5">
                    <i class="fas fa-search me-2"></i>Lihat Semua Lowongan
                </a>
            </div>
        </div>
    </section>

    <!-- Statistics -->
    <section id="statistics" class="py-5 bg-light">
        <div class="container">
            <div class="row">
                <div class="col-md-3 col-sm-6 mb-4">
                    <div class="stat-box">
                        <div class="stat-number">1,250+</div>
                        <h5>Lowongan Aktif</h5>
                        <p class="text-muted small">Update real-time</p>
                    </div>
                </div>
                
                <div class="col-md-3 col-sm-6 mb-4">
                    <div class="stat-box">
                        <div class="stat-number">500+</div>
                        <h5>Perusahaan</h5>
                        <p class="text-muted small">Perusahaan terverifikasi</p>
                    </div>
                </div>
                
                <div class="col-md-3 col-sm-6 mb-4">
                    <div class="stat-box">
                        <div class="stat-number">12,500+</div>
                        <h5>Anggota</h5>
                        <p class="text-muted small">Komunitas profesional</p>
                    </div>
                </div>
                
                <div class="col-md-3 col-sm-6 mb-4">
                    <div class="stat-box">
                        <div class="stat-number">85%</div>
                        <h5>Success Rate</h5>
                        <p class="text-muted small">Rata-rata kepuasan</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- CTA Section -->
    <section class="cta-section">
        <div class="container">
            <div class="row justify-content-center text-center">
                <div class="col-lg-8">
                    <h2 class="display-5 fw-bold mb-4">Siap Mencari Pekerjaan Impian?</h2>
                    <p class="lead mb-5">
                        Bergabunglah dengan ribuan profesional yang telah menemukan karir 
                        terbaik melalui JobPortal. Gratis untuk bergabung!
                    </p>
                    <div class="d-flex flex-wrap justify-content-center gap-3">
                        <a href="register.php" class="btn btn-light btn-lg px-5 py-3">
                            <i class="fas fa-user-plus me-2"></i>Daftar Sekarang
                        </a>
                        <a href="login.php" class="btn btn-outline-light btn-lg px-5 py-3">
                            <i class="fas fa-sign-in-alt me-2"></i>Masuk Akun
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Footer -->
    <footer>
        <div class="container">
            <div class="row">
                <div class="col-lg-4 mb-4">
                    <h4 class="mb-4">
                        <i class="fas fa-briefcase me-2"></i>JobPortal
                    </h4>
                    <p>
                        Platform pencarian kerja terpercaya di Indonesia. 
                        Menghubungkan talenta terbaik dengan perusahaan impian.
                    </p>
                </div>
                
                <div class="col-lg-2 col-md-6 mb-4">
                    <h5 class="mb-3">Tautan Cepat</h5>
                    <div class="footer-links">
                        <p><a href="#categories">Kategori</a></p>
                        <p><a href="#jobs">Lowongan</a></p>
                        <p><a href="#perusahaan">Perusahaan</a></p>
                        <p><a href="login.php">Login</a></p>
                    </div>
                </div>
                
                <div class="col-lg-3 col-md-6 mb-4">
                    <h5 class="mb-3">Kontak</h5>
                    <div class="footer-links">
                        <p><i class="fas fa-envelope me-2"></i> info@jobportal.com</p>
                        <p><i class="fas fa-phone me-2"></i> (021) 1234-5678</p>
                        <p><i class="fas fa-map-marker-alt me-2"></i> Jakarta, Indonesia</p>
                    </div>
                </div>
                
                <div class="col-lg-3 col-md-6 mb-4">
                    <h5 class="mb-3">Ikuti Kami</h5>
                    <div class="d-flex gap-3">
                        <a href="#" class="btn btn-outline-light">
                            <i class="fab fa-facebook-f"></i>
                        </a>
                        <a href="#" class="btn btn-outline-light">
                            <i class="fab fa-twitter"></i>
                        </a>
                        <a href="#" class="btn btn-outline-light">
                            <i class="fab fa-linkedin-in"></i>
                        </a>
                        <a href="#" class="btn btn-outline-light">
                            <i class="fab fa-instagram"></i>
                        </a>
                    </div>
                </div>
            </div>
            
            <hr class="border-light">
            
            <div class="text-center pt-3">
                <p class="mb-0">&copy; <?php echo date('Y'); ?> JobPortal. All rights reserved.</p>
                <p class="mb-0 small">
                                            <i class="fas fa-user-graduate mr-1"></i>
                                            23552011320 - Mochamad Arya Febryan - TIF-RP 23 CNS A
                                        </p>
            </div>
        </div>
    </footer>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // Smooth scroll
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                e.preventDefault();
                const target = document.querySelector(this.getAttribute('href'));
                if (target) {
                    target.scrollIntoView({
                        behavior: 'smooth'
                    });
                }
            });
        });
        
        // Simple job search (placeholder)
        document.addEventListener('DOMContentLoaded', function() {
            console.log('JobPortal v2 - Ready');
        });
    </script>
</body>
</html>