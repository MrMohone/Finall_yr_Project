<?php
session_start();
require_once '../config.php';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = clean_input($_POST['email']);
    $password = $_POST['password'];
    
    try {
        // Check if user exists
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? AND status = 'active'");
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($user && password_verify($password, $user['password'])) {
            // Login successful
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_email'] = $user['email'];
            $_SESSION['user_name'] = $user['full_name'];
            $_SESSION['user_role'] = $user['role'];
            $_SESSION['profile_picture'] = $user['profile_picture'];
            
            // Log login attempt
            $log_stmt = $pdo->prepare("INSERT INTO login_logs (user_id, ip_address, user_agent, success) VALUES (?, ?, ?, 1)");
            $log_stmt->execute([
                $user['id'],
                $_SERVER['REMOTE_ADDR'],
                $_SERVER['HTTP_USER_AGENT']
            ]);
            
            // Redirect to dashboard
            header("Location: ../dashboard.php");
            exit();
        } else {
            $error = "Invalid email or password!";
            
            // Log failed attempt
            if ($user) {
                $log_stmt = $pdo->prepare("INSERT INTO login_logs (user_id, ip_address, user_agent, success) VALUES (?, ?, ?, 0)");
                $log_stmt->execute([
                    $user['id'],
                    $_SERVER['REMOTE_ADDR'],
                    $_SERVER['HTTP_USER_AGENT']
                ]);
            }
        }
    } catch (PDOException $e) {
        $error = "Database error: " . $e->getMessage();
    }
}

// Redirect if already logged in
if (isset($_SESSION['user_id'])) {
    header("Location: ../dashboard.php");
    exit();
}
?>

<!DOCTYPE html>
<html lang="en" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Admas Academy EMS</title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <!-- Custom CSS -->
    <link href="../assets/css/style.css" rel="stylesheet">
    
    <style>
        .login-container {
            min-height: 100vh;
            background: radial-gradient(circle at 10% 20%, rgba(234, 249, 249, 0.67) 0.1%, rgba(239, 249, 251, 0.63) 90.1%);
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            overflow: hidden;
        }

        /* Animated background elements */
        .login-container::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -20%;
            width: 500px;
            height: 500px;
            background: linear-gradient(45deg, rgba(5, 101, 255, 0.1) 0%, rgba(0, 82, 212, 0.1) 100%);
            border-radius: 50%;
            animation: float 6s ease-in-out infinite;
        }

        .login-container::after {
            content: '';
            position: absolute;
            bottom: -30%;
            left: -10%;
            width: 400px;
            height: 400px;
            background: linear-gradient(45deg, rgba(5, 101, 255, 0.08) 0%, rgba(0, 82, 212, 0.08) 100%);
            border-radius: 50%;
            animation: float 8s ease-in-out infinite reverse;
        }

        @keyframes float {
            0%, 100% { transform: translateY(0) rotate(0deg); }
            50% { transform: translateY(-20px) rotate(180deg); }
        }
        
        .login-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 20px;
            box-shadow: 
                0 8px 32px rgba(5, 101, 255, 0.15),
                0 2px 8px rgba(5, 101, 255, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.3);
            position: relative;
            z-index: 10;
            transition: all 0.3s ease;
        }

        .login-card:hover {
            transform: translateY(-5px);
            box-shadow: 
                0 12px 40px rgba(5, 101, 255, 0.2),
                0 4px 12px rgba(5, 101, 255, 0.15);
        }
        
        .login-header {
            text-align: center;
            padding: 2.5rem 2rem 1.5rem;
            background: linear-gradient(135deg, #0565ff 0%, #004fd4 100%);
            border-radius: 20px 20px 0 0;
            color: white;
            position: relative;
            overflow: hidden;
        }

        .login-header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><defs><pattern id="grid" width="10" height="10" patternUnits="userSpaceOnUse"><path d="M 10 0 L 0 0 0 10" fill="none" stroke="rgba(255,255,255,0.1)" stroke-width="1"/></pattern></defs><rect width="100" height="100" fill="url(%23grid)"/></svg>');
        }
        
        .school-logo {
            width: 80px;
            height: 80px;
            margin-bottom: 1rem;
            border: 3px solid rgba(255, 255, 255, 0.3);
            padding: 5px;
            background: rgba(255, 255, 255, 0.2);
            backdrop-filter: blur(10px);
        }
        
        .role-badge {
            font-size: 0.8rem;
            padding: 0.4rem 1rem;
            background: rgba(255, 255, 255, 0.2);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.3);
        }
        
        .form-control {
            border-radius: 12px;
            padding: 0.75rem 1rem;
            border: 2px solid #e9ecef;
            transition: all 0.3s ease;
            background: rgba(255, 255, 255, 0.9);
        }
        
        .form-control:focus {
            border-color: #0565ff;
            box-shadow: 0 0 0 0.3rem rgba(5, 101, 255, 0.15);
            background: rgba(255, 255, 255, 1);
            transform: translateY(-2px);
        }
        
        .btn-login {
            background: linear-gradient(135deg, #0565ff 0%, #004fd4 100%);
            border: none;
            border-radius: 12px;
            padding: 0.85rem;
            font-weight: 600;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .btn-login::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
            transition: left 0.5s;
        }

        .btn-login:hover::before {
            left: 100%;
        }
        
        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(5, 101, 255, 0.4);
        }
        
        .login-footer {
            text-align: center;
            padding: 1.5rem 2rem 2rem;
            border-top: 1px solid rgba(0, 0, 0, 0.1);
            margin-top: 1rem;
            background: rgba(255, 255, 255, 0.5);
            border-radius: 0 0 20px 20px;
        }
        
        .demo-accounts {
            background: linear-gradient(135deg, rgba(5, 101, 255, 0.1) 0%, rgba(0, 82, 212, 0.1) 100%);
            border-radius: 15px;
            padding: 1.5rem;
            margin-top: 1.5rem;
            border: 1px solid rgba(5, 101, 255, 0.2);
            backdrop-filter: blur(10px);
        }
        
        .demo-account {
            cursor: pointer;
            transition: all 0.3s ease;
            border-radius: 12px;
            padding: 0.75rem;
            margin-bottom: 0.5rem;
            border: 1px solid transparent;
        }
        
        .demo-account:hover {
            background: rgba(5, 101, 255, 0.15);
            border-color: rgba(5, 101, 255, 0.3);
            transform: translateX(8px);
            box-shadow: 0 4px 15px rgba(5, 101, 255, 0.2);
        }
        
        .demo-account:last-child {
            margin-bottom: 0;
        }

        .theme-toggle-btn {
            position: fixed;
            top: 25px;
            right: 25px;
            z-index: 1000;
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.3);
            border-radius: 12px;
            width: 50px;
            height: 50px;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s ease;
        }

        .theme-toggle-btn:hover {
            transform: scale(1.1) rotate(15deg);
            box-shadow: 0 5px 20px rgba(5, 101, 255, 0.15);
        }

        /* Form label styling with new color */
        .form-label {
            color: #0565ff;
            font-weight: 600;
        }

        .form-label i {
            color: #0565ff;
        }

        /* Links with new color */
        .text-primary {
            color: #0565ff !important;
        }

        .btn-outline-primary {
            border-color: #0565ff;
            color: #0565ff;
        }

        .btn-outline-primary:hover {
            background-color: #0565ff;
            border-color: #0565ff;
            color: white;
        }

        /* Alert enhancements with new color */
        .alert-info {
            background: rgba(5, 101, 255, 0.1);
            border: 1px solid rgba(5, 101, 255, 0.2);
            color: #0565ff;
        }

        /* Floating particles */
        .particle {
            position: absolute;
            background: rgba(5, 101, 255, 0.1);
            border-radius: 50%;
            animation: float-particle 15s infinite linear;
        }

        @keyframes float-particle {
            0% { transform: translateY(0) rotate(0deg); opacity: 0; }
            10% { opacity: 1; }
            90% { opacity: 1; }
            100% { transform: translateY(-100vh) rotate(360deg); opacity: 0; }
        }

        /* Demo account icons with new color scheme */
        .avatar.bg-primary {
            background: linear-gradient(135deg, #0565ff, #004fd4) !important;
        }

        .avatar.bg-success {
            background: linear-gradient(135deg, #10b981, #059669) !important;
        }

        .avatar.bg-warning {
            background: linear-gradient(135deg, #f59e0b, #d97706) !important;
        }

        .avatar.bg-info {
            background: linear-gradient(135deg, #06b6d4, #0891b2) !important;
        }
    </style>
</head>
<body>
    <!-- Theme Toggle -->
    <button class="btn btn-outline-primary theme-toggle-btn" id="themeToggle" title="Toggle Dark Mode">
        <i class="fas fa-moon"></i>
    </button>

    <!-- Floating Particles -->
    <div id="particles-container"></div>

    <div class="login-container">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-md-6 col-lg-5">
                    <div class="login-card">
                        <!-- Login Header -->
                        <div class="login-header">
                            <img src="../assets/images/logo.png" alt="Admas Academy" class="school-logo rounded-circle">
                            <h3 class="fw-bold mb-2">Admas Academy</h3>
                            <p class="mb-3 opacity-75">Education Management System</p>
                            <span class="badge role-badge">Secure Login Portal</span>
                        </div>

                        <!-- Login Form -->
                        <div class="card-body p-4">
                            <?php if ($error): ?>
                                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                    <i class="fas fa-exclamation-circle me-2"></i>
                                    <?php echo $error; ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                </div>
                            <?php endif; ?>

                            <?php if ($success): ?>
                                <div class="alert alert-success alert-dismissible fade show" role="alert">
                                    <i class="fas fa-check-circle me-2"></i>
                                    <?php echo $success; ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                </div>
                            <?php endif; ?>

                            <form method="POST" action="">
                                <div class="mb-4">
                                    <label for="email" class="form-label fw-semibold">
                                        <i class="fas fa-envelope me-2"></i>Email Address
                                    </label>
                                    <input type="email" class="form-control" id="email" name="email" 
                                           placeholder="Enter your email" required 
                                           value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>">
                                </div>

                                <div class="mb-4">
                                    <label for="password" class="form-label fw-semibold">
                                        <i class="fas fa-lock me-2"></i>Password
                                    </label>
                                    <div class="input-group">
                                        <input type="password" class="form-control" id="password" name="password" 
                                               placeholder="Enter your password" required>
                                        <button type="button" class="btn btn-outline-primary" id="togglePassword">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                    </div>
                                </div>

                                <div class="mb-4 form-check">
                                    <input type="checkbox" class="form-check-input" id="remember" name="remember">
                                    <label class="form-check-label text-dark" for="remember">Remember me</label>
                                    <a href="forgot_password.php" class="float-end text-decoration-none">Forgot Password?</a>
                                </div>

                                <button type="submit" class="btn btn-login w-100 text-white mb-4">
                                    <i class="fas fa-sign-in-alt me-2"></i>Sign In to Dashboard
                                </button>
                            </form>

                            <!-- Demo Accounts -->
                            <div class="demo-accounts">
                                <h6 class="text-center mb-3 fw-bold">
                                    <i class="fas fa-users me-2"></i>Demo Accounts
                                </h6>
                                
                                <div class="demo-account" onclick="fillDemo('owner@admas.edu.et', 'password')">
                                    <div class="d-flex align-items-center">
                                        <div class="avatar bg-primary rounded-circle d-flex align-items-center justify-content-center me-3" 
                                             style="width: 45px; height: 45px;">
                                            <i class="fas fa-crown text-white"></i>
                                        </div>
                                        <div class="flex-grow-1">
                                            <div class="fw-semibold text-dark">System Owner</div>
                                            <small class="text-muted">owner@admas.edu.et</small>
                                        </div>
                                        <i class="fas fa-chevron-right text-primary"></i>
                                    </div>
                                </div>
                                
                                <div class="demo-account" onclick="fillDemo('admin@admas.edu.et', 'password')">
                                    <div class="d-flex align-items-center">
                                        <div class="avatar bg-success rounded-circle d-flex align-items-center justify-content-center me-3" 
                                             style="width: 45px; height: 45px;">
                                            <i class="fas fa-user-shield text-white"></i>
                                        </div>
                                        <div class="flex-grow-1">
                                            <div class="fw-semibold text-dark">Administrator</div>
                                            <small class="text-muted">admin@admas.edu.et</small>
                                        </div>
                                        <i class="fas fa-chevron-right text-success"></i>
                                    </div>
                                </div>
                                
                                <div class="demo-account" onclick="fillDemo('teacher@admas.edu.et', 'password')">
                                    <div class="d-flex align-items-center">
                                        <div class="avatar bg-warning rounded-circle d-flex align-items-center justify-content-center me-3" 
                                             style="width: 45px; height: 45px;">
                                            <i class="fas fa-chalkboard-teacher text-white"></i>
                                        </div>
                                        <div class="flex-grow-1">
                                            <div class="fw-semibold text-dark">Demo Teacher</div>
                                            <small class="text-muted">teacher@admas.edu.et</small>
                                        </div>
                                        <i class="fas fa-chevron-right text-warning"></i>
                                    </div>
                                </div>
                                
                                <div class="demo-account" onclick="fillDemo('student@admas.edu.et', 'password')">
                                    <div class="d-flex align-items-center">
                                        <div class="avatar bg-info rounded-circle d-flex align-items-center justify-content-center me-3" 
                                             style="width: 45px; height: 45px;">
                                            <i class="fas fa-user-graduate text-white"></i>
                                        </div>
                                        <div class="flex-grow-1">
                                            <div class="fw-semibold text-dark">Demo Student</div>
                                            <small class="text-muted">student@admas.edu.et</small>
                                        </div>
                                        <i class="fas fa-chevron-right text-info"></i>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Footer -->
                        <div class="login-footer">
                            <p class="mb-2 text-dark fw-medium">
                                &copy; <?php echo date('Y'); ?> Admas Academy
                            </p>
                            <small class="text-muted">Empowering Education Through Technology</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // Theme Toggle
        document.getElementById('themeToggle').addEventListener('click', function() {
            const currentTheme = document.documentElement.getAttribute('data-bs-theme');
            const newTheme = currentTheme === 'light' ? 'dark' : 'light';
            document.documentElement.setAttribute('data-bs-theme', newTheme);
            
            const icon = this.querySelector('i');
            if (newTheme === 'dark') {
                icon.className = 'fas fa-sun';
                this.classList.remove('btn-outline-primary');
                this.classList.add('btn-outline-warning');
            } else {
                icon.className = 'fas fa-moon';
                this.classList.remove('btn-outline-warning');
                this.classList.add('btn-outline-primary');
            }
            
            localStorage.setItem('theme', newTheme);
        });

        // Password Toggle
        document.getElementById('togglePassword').addEventListener('click', function() {
            const passwordInput = document.getElementById('password');
            const icon = this.querySelector('i');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                icon.className = 'fas fa-eye-slash';
            } else {
                passwordInput.type = 'password';
                icon.className = 'fas fa-eye';
            }
        });

        // Demo Account Filler
        function fillDemo(email, password) {
            document.getElementById('email').value = email;
            document.getElementById('password').value = password;
            
            // Show notification
            const alertDiv = document.createElement('div');
            alertDiv.className = 'alert alert-info alert-dismissible fade show mt-3';
            alertDiv.innerHTML = `
                <i class="fas fa-info-circle me-2"></i>
                <strong>Demo credentials filled!</strong> Click "Sign In to Dashboard" to continue.
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            `;
            document.querySelector('form').prepend(alertDiv);

            // Scroll to top to show the alert
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        // Set initial theme
        const savedTheme = localStorage.getItem('theme') || 'light';
        document.documentElement.setAttribute('data-bs-theme', savedTheme);
        
        const themeBtn = document.getElementById('themeToggle');
        const themeIcon = themeBtn.querySelector('i');
        if (savedTheme === 'dark') {
            themeIcon.className = 'fas fa-sun';
            themeBtn.classList.remove('btn-outline-primary');
            themeBtn.classList.add('btn-outline-warning');
        }

        // Create floating particles
        function createParticles() {
            const container = document.getElementById('particles-container');
            for (let i = 0; i < 15; i++) {
                const particle = document.createElement('div');
                particle.className = 'particle';
                
                const size = Math.random() * 20 + 5;
                const left = Math.random() * 100;
                const animationDuration = Math.random() * 20 + 10;
                const animationDelay = Math.random() * 5;
                
                particle.style.width = `${size}px`;
                particle.style.height = `${size}px`;
                particle.style.left = `${left}%`;
                particle.style.animationDuration = `${animationDuration}s`;
                particle.style.animationDelay = `${animationDelay}s`;
                
                container.appendChild(particle);
            }
        }

        // Initialize particles
        createParticles();
    </script>
</body>
</html>