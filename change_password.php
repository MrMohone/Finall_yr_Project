<?php
require_once 'config.php';
require_once 'includes/auth_check.php';

$page_title = "Change Password";

// Initialize variables
$error = '';
$success = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    
    // Validate inputs
    if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
        $error = "All fields are required!";
    } elseif (strlen($new_password) < 6) {
        $error = "New password must be at least 6 characters long!";
    } elseif ($new_password !== $confirm_password) {
        $error = "New password and confirm password do not match!";
    } else {
        try {
            // Get current user password
            $stmt = $pdo->prepare("SELECT password FROM users WHERE id = ?");
            $stmt->execute([$_SESSION['user_id']]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($user && password_verify($current_password, $user['password'])) {
                // Current password is correct, update to new password
                $new_password_hash = password_hash($new_password, PASSWORD_DEFAULT);
                $update_stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
                $update_stmt->execute([$new_password_hash, $_SESSION['user_id']]);
                
                $success = "Password changed successfully!";
                
                // Clear form fields
                $current_password = '';
                $new_password = '';
                $confirm_password = '';
            } else {
                $error = "Current password is incorrect!";
            }
        } catch(PDOException $e) {
            $error = "Error changing password: " . $e->getMessage();
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?> - Admas Academy</title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <!-- Custom CSS -->
    <link href="assets/css/style.css" rel="stylesheet">
    
    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="assets/images/favicon.ico">
    
    <style>
        .bg-gradient-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
    </style>
</head>
<body>
    <!-- Navigation Header -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm">
        <div class="container-fluid">
            <!-- Logo and Brand -->
            <a class="navbar-brand d-flex align-items-center" href="dashboard.php">
                <div class="bg-white rounded p-1 me-2">
                    <span class="text-primary fw-bold fs-5">AA</span>
                </div>
                <div>
                    <span class="fw-bold fs-4">Admas Academy</span>
                    <small class="d-block fs-6 opacity-75">Education Management System</small>
                </div>
            </a>
        </div>
    </nav>

    <!-- Main Content Wrapper -->
    <main class="main-content">
        <div class="container-fluid py-4">

<div class="row">
    <!-- Page Header -->
    <div class="col-12 mb-4">
        <div class="card bg-gradient-primary shadow">
            <div class="card-body">
                <h3 class="card-title mb-1">
                    <i class="fas fa-lock me-2"></i>Change Password
                </h3>
                <p class="card-text opacity-75 mb-0">
                    Update your account password for better security
                </p>
            </div>
        </div>
    </div>
</div>

<?php if ($error): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <i class="fas fa-exclamation-triangle me-2"></i><?php echo $error; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<?php if ($success): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="fas fa-check-circle me-2"></i><?php echo $success; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<!-- Change Password Form -->
<div class="row">
    <div class="col-lg-8 mx-auto">
        <div class="card shadow">
            <div class="card-header bg-white py-3">
                <h6 class="m-0 font-weight-bold text-primary">
                    <i class="fas fa-key me-2"></i>Password Information
                </h6>
            </div>
            <div class="card-body">
                <form method="POST" id="passwordForm">
                    <div class="mb-3">
                        <label class="form-label">
                            <i class="fas fa-lock me-1"></i>Current Password <span class="text-danger">*</span>
                        </label>
                        <div class="input-group">
                            <input type="password" class="form-control" name="current_password" id="current_password" required>
                            <button type="button" class="btn btn-outline-secondary" onclick="togglePassword('current_password')">
                                <i class="fas fa-eye" id="toggleCurrent"></i>
                            </button>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">
                            <i class="fas fa-key me-1"></i>New Password <span class="text-danger">*</span>
                        </label>
                        <div class="input-group">
                            <input type="password" class="form-control" name="new_password" id="new_password" required>
                            <button type="button" class="btn btn-outline-secondary" onclick="togglePassword('new_password')">
                                <i class="fas fa-eye" id="toggleNew"></i>
                            </button>
                        </div>
                        <small class="form-text text-muted">
                            <i class="fas fa-info-circle me-1"></i>Must be at least 6 characters long
                        </small>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">
                            <i class="fas fa-check-double me-1"></i>Confirm New Password <span class="text-danger">*</span>
                        </label>
                        <div class="input-group">
                            <input type="password" class="form-control" name="confirm_password" id="confirm_password" required>
                            <button type="button" class="btn btn-outline-secondary" onclick="togglePassword('confirm_password')">
                                <i class="fas fa-eye" id="toggleConfirm"></i>
                            </button>
                        </div>
                    </div>

                    <div class="alert alert-info">
                        <i class="fas fa-shield-alt me-2"></i>
                        <strong>Password Security Tips:</strong>
                        <ul class="mb-0 mt-2">
                            <li>Use at least 8 characters</li>
                            <li>Include uppercase and lowercase letters</li>
                            <li>Add numbers and special characters</li>
                            <li>Don't use personal information</li>
                        </ul>
                    </div>

                    <div class="d-flex justify-content-between align-items-center">
                        <a href="<?php 
                            $role = $_SESSION['user_role'];
                            if ($role === 'owner') {
                                echo 'owner/owner_dashboard.php';
                            } elseif ($role === 'admin') {
                                echo 'admin/admin_dashboard.php';
                            } elseif ($role === 'teacher') {
                                echo 'teacher/teacher_dashboard.php';
                            } elseif ($role === 'student') {
                                echo 'student/student_dashboard.php';
                            } else {
                                echo 'dashboard.php';
                            }
                        ?>" class="btn btn-secondary">
                            <i class="fas fa-arrow-left me-1"></i>Back to Dashboard
                        </a>
                        <button type="submit" name="change_password" class="btn btn-primary">
                            <i class="fas fa-save me-1"></i>Change Password
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
// Toggle password visibility
function togglePassword(inputId) {
    const input = document.getElementById(inputId);
    const toggle = document.getElementById('toggle' + inputId.replace('_', '').replace(/(?:^|_)([a-z])/g, (_, letter) => letter.toUpperCase()));
    
    if (input.type === 'password') {
        input.type = 'text';
        toggle.classList.remove('fa-eye');
        toggle.classList.add('fa-eye-slash');
    } else {
        input.type = 'password';
        toggle.classList.remove('fa-eye-slash');
        toggle.classList.add('fa-eye');
    }
}

// Form validation
document.getElementById('passwordForm').addEventListener('submit', function(e) {
    const currentPassword = document.getElementById('current_password').value;
    const newPassword = document.getElementById('new_password').value;
    const confirmPassword = document.getElementById('confirm_password').value;
    
    // Check if all fields are filled
    if (!currentPassword || !newPassword || !confirmPassword) {
        e.preventDefault();
        alert('Please fill in all fields.');
        return false;
    }
    
    // Check password length
    if (newPassword.length < 6) {
        e.preventDefault();
        alert('New password must be at least 6 characters long.');
        return false;
    }
    
    // Check if passwords match
    if (newPassword !== confirmPassword) {
        e.preventDefault();
        alert('New password and confirm password do not match.');
        return false;
    }
    
    // Check if new password is different from current
    if (currentPassword === newPassword) {
        e.preventDefault();
        alert('New password must be different from current password.');
        return false;
    }
});

// Strength indicator (optional enhancement)
document.getElementById('new_password').addEventListener('input', function() {
    const password = this.value;
    const strength = getPasswordStrength(password);
    
    // Optional: Display strength indicator
    const strengthText = ['Weak', 'Fair', 'Good', 'Strong'];
    console.log('Password strength:', strengthText[strength]);
});

function getPasswordStrength(password) {
    let strength = 0;
    
    if (password.length >= 8) strength++;
    if (/[a-z]/.test(password)) strength++;
    if (/[A-Z]/.test(password)) strength++;
    if (/[0-9]/.test(password)) strength++;
    if (/[^A-Za-z0-9]/.test(password)) strength++;
    
    return Math.min(strength, 3);
}
</script>

        </div>
        </div>
    </main>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

