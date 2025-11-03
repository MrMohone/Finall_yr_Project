<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$current_role = $_SESSION['user_role'] ?? '';
$user_name = $_SESSION['user_name'] ?? 'User';
$user_id = $_SESSION['user_id'] ?? '';

// Fetch real notifications and notices from database
require_once '../config.php';

$notifications = [];
$notices = [];
$unread_notifications_count = 0;
$unread_notices_count = 0;

try {
    // Fetch recent notifications (last 5)
    $notification_stmt = $pdo->prepare("
        SELECT n.*, u.full_name as posted_by_name 
        FROM notices n 
        JOIN users u ON n.posted_by = u.id 
        WHERE n.target_audience IN ('All', ?) 
        ORDER BY n.created_at DESC 
        LIMIT 5
    ");
    $notification_stmt->execute([ucfirst($current_role)]);
    $notifications = $notification_stmt->fetchAll();
    
    // Count unread notifications (you can implement read status logic)
    $unread_notifications_count = count($notifications);
    
    // Fetch recent fee messages/notices for the user
    if ($current_role === 'student') {
        $notice_stmt = $pdo->prepare("
            SELECT fm.*, s.student_id, u.full_name as sent_by_name
            FROM fee_messages fm 
            JOIN students s ON fm.student_id = s.id 
            JOIN users u ON fm.sent_by = u.id 
            WHERE s.user_id = ?
            ORDER BY fm.sent_at DESC 
            LIMIT 5
        ");
        $notice_stmt->execute([$user_id]);
        $notices = $notice_stmt->fetchAll();
    } else {
        // For teachers/admins/owners, show general notices
        $notice_stmt = $pdo->prepare("
            SELECT n.*, u.full_name as posted_by_name 
            FROM notices n 
            JOIN users u ON n.posted_by = u.id 
            WHERE n.is_urgent = 1 
            ORDER BY n.created_at DESC 
            LIMIT 5
        ");
        $notice_stmt->execute();
        $notices = $notice_stmt->fetchAll();
    }
    
    $unread_notices_count = count($notices);
    
} catch (PDOException $e) {
    error_log("Header data error: " . $e->getMessage());
    // Continue with empty arrays if there's an error
}
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($page_title) ? $page_title : 'Admas Academy EMS'; ?></title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <!-- Custom CSS -->
    <link href="../assets/css/style.css" rel="stylesheet">
    
    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="../assets/images/favicon.ico">
    
    <style>
        /* Enhanced Header Styles */
        .navbar-brand {
            transition: all 0.3s ease;
        }

        .navbar-brand:hover {
            transform: translateY(-1px);
        }

        .search-input::placeholder {
            color: rgba(255, 255, 255, 0.7) !important;
        }

        .search-input:focus {
            background: rgba(255, 255, 255, 0.15) !important;
            border-color: rgba(255, 255, 255, 0.4) !important;
            box-shadow: 0 0 0 0.2rem rgba(255, 255, 255, 0.25);
            color: white;
        }

        .theme-toggle {
            transition: all 0.3s ease;
            border: 1px solid rgba(255, 255, 255, 0.3);
        }

        .theme-toggle:hover {
            background-color: rgba(255, 255, 255, 0.1);
            transform: scale(1.05);
        }

        /* Search Results Dropdown */
        .search-results-dropdown {
            width: 400px;
            max-height: 500px;
            overflow-y: auto;
            border: none;
            box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
            border-radius: 0.5rem;
        }

        .search-result-item {
            padding: 0.75rem 1rem;
            border-bottom: 1px solid #dee2e6;
            transition: all 0.2s ease;
            cursor: pointer;
            text-decoration: none;
            display: block;
            color: inherit;
        }

        .search-result-item:hover {
            background-color: #f8f9fa;
            text-decoration: none;
            color: inherit;
        }

        .search-result-item:last-child {
            border-bottom: none;
        }

        .search-result-type {
            font-size: 0.7rem;
            padding: 0.2rem 0.5rem;
            border-radius: 0.25rem;
            font-weight: 600;
        }

        .search-result-type.student { background: #e3f2fd; color: #1976d2; }
        .search-result-type.teacher { background: #f3e5f5; color: #7b1fa2; }
        .search-result-type.subject { background: #e8f5e8; color: #388e3c; }
        .search-result-type.notice { background: #fff3e0; color: #f57c00; }

        .no-results {
            padding: 1.5rem;
            text-align: center;
            color: #6c757d;
        }

        .loading-spinner {
            display: inline-block;
            width: 1rem;
            height: 1rem;
            border: 2px solid #f3f3f3;
            border-top: 2px solid #3498db;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        /* Notification and Message Dropdowns */
        .dropdown-notifications,
        .dropdown-messages {
            width: 400px;
            border: none;
            box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
            border-radius: 0.5rem;
        }

        .dropdown-header {
            border-radius: 0.5rem 0.5rem 0 0;
        }

        .avatar {
            width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .avatar-sm {
            width: 32px;
            height: 32px;
        }

        .notification-item,
        .message-item {
            transition: background-color 0.2s ease;
            border: none;
            display: block;
            width: 100%;
            text-align: left;
            background: none;
            border-bottom: 1px solid #dee2e6;
            padding: 0.75rem 1rem;
        }

        .notification-item:hover,
        .message-item:hover {
            background-color: #f8f9fa;
            text-decoration: none;
        }

        .notification-item:last-child,
        .message-item:last-child {
            border-bottom: none;
        }

        /* User Profile Dropdown */
        .dropdown-menu {
            border: none;
            box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
        }

        .dropdown-item {
            padding: 0.75rem 1rem;
            transition: all 0.2s ease;
        }

        .dropdown-item:hover {
            background-color: #e9ecef;
            transform: translateX(5px);
        }

        /* Badge Animations */
        .badge {
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.1); }
            100% { transform: scale(1); }
        }

        /* Notification and Message Status Indicators */
        .notification-urgent { border-left: 4px solid #dc3545; }
        .notification-normal { border-left: 4px solid #28a745; }
        .message-unread { border-left: 4px solid #ffc107; }
        .message-read { border-left: 4px solid #6c757d; }

        /* Mobile Responsive */
        @media (max-width: 768px) {
            .dropdown-notifications,
            .dropdown-messages,
            .search-results-dropdown {
                width: 300px;
                margin-right: -100px;
            }
            
            .navbar-brand span.fw-bold {
                font-size: 1.1rem;
            }
            
            .navbar-brand small {
                font-size: 0.7rem;
            }
        }

        /* Dark Mode Support */
        [data-bs-theme="dark"] .navbar-dark.bg-primary {
            background-color: #1e40af !important;
        }

        [data-bs-theme="dark"] .search-input {
            background: rgba(0, 0, 0, 0.2) !important;
            border-color: rgba(255, 255, 255, 0.1) !important;
            color: white;
        }

        [data-bs-theme="dark"] .dropdown-menu {
            background-color: #374151;
            border: 1px solid #4b5563;
        }

        [data-bs-theme="dark"] .dropdown-header {
            background-color: #4b5563 !important;
            color: white;
        }

        [data-bs-theme="dark"] .dropdown-item {
            color: #e5e7eb;
        }

        [data-bs-theme="dark"] .dropdown-item:hover {
            background-color: #4b5563;
            color: white;
        }

        [data-bs-theme="dark"] .bg-light {
            background-color: #4b5563 !important;
            color: white;
        }

        [data-bs-theme="dark"] .search-result-item:hover {
            background-color: #4a5568;
        }

        [data-bs-theme="dark"] .notification-item:hover,
        [data-bs-theme="dark"] .message-item:hover {
            background-color: #4a5568;
        }

        [data-bs-theme="dark"] .search-result-type.student { background: #1e3a5f; color: #93c5fd; }
        [data-bs-theme="dark"] .search-result-type.teacher { background: #4c1d95; color: #c4b5fd; }
        [data-bs-theme="dark"] .search-result-type.subject { background: #166534; color: #86efac; }
        [data-bs-theme="dark"] .search-result-type.notice { background: #7c2d12; color: #fdba74; }

        /* Smooth transitions */
        .navbar-nav .nav-link,
        .dropdown-item,
        .btn {
            transition: all 0.3s ease;
        }

        /* Hover effects */
        .navbar-nav .nav-link:hover {
            transform: translateY(-1px);
        }

        /* Loading animation for search */
        .search-container.loading .search-input {
            background-image: linear-gradient(45deg, rgba(255,255,255,0.1) 25%, transparent 25%, transparent 50%, rgba(255,255,255,0.1) 50%, rgba(255,255,255,0.1) 75%, transparent 75%, transparent);
            background-size: 1rem 1rem;
            animation: loading 1s linear infinite;
        }

        @keyframes loading {
            0% { background-position: 1rem 0; }
            100% { background-position: 0 0; }
        }

        /* Main content spacing */
        .main-content {
            min-height: calc(100vh - 80px);
            padding-top: 80px;
        }

        /* Notification and message content styling */
        .notification-content,
        .message-content {
            font-size: 0.875rem;
        }

        .notification-time,
        .message-time {
            font-size: 0.75rem;
            color: #6c757d;
        }

        .urgent-badge {
            background-color: #dc3545;
            color: white;
            font-size: 0.7rem;
            padding: 0.2rem 0.5rem;
            border-radius: 0.25rem;
        }
    </style>
</head>
<body>
    <!-- Navigation Header -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm fixed-top">
        <div class="container-fluid">
            <!-- Logo and Brand -->
            <a class="navbar-brand d-flex align-items-center" href="../dashboard.php">
                <div class="bg-white rounded p-1 me-2">
                    <span class="text-primary fw-bold fs-5">AA</span>
                </div>
                <div>
                    <span class="fw-bold fs-4">Admas Academy</span>
                    <small class="d-block fs-6 opacity-75">Education Management System</small>
                </div>
            </a>

            <!-- Mobile Toggle Button -->
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarMain">
                <span class="navbar-toggler-icon"></span>
            </button>

            <!-- Main Navigation -->
            <div class="collapse navbar-collapse" id="navbarMain">
                <!-- Role-based Navigation -->
                <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">
                            <i class="fas fa-rocket me-1"></i>Quick Actions
                        </a>
                        <ul class="dropdown-menu">
                            <?php if ($current_role === 'admin'): ?>
                                <li><a class="dropdown-item" href="../admin/admin_dashboard.php"><i class="fas fa-tachometer-alt me-2"></i>Admin Dashboard</a></li>
                                <li><a class="dropdown-item" href="../admin/manage_students.php"><i class="fas fa-user-graduate me-2"></i>Manage Students</a></li>
                                <li><a class="dropdown-item" href="../admin/manage_subjects.php"><i class="fas fa-book me-2"></i>Manage Subjects</a></li>
                                <li><a class="dropdown-item" href="../admin/manage_teachers.php"><i class="fas fa-chalkboard-teacher me-2"></i>Manage Teachers</a></li>
                                <li><a class="dropdown-item" href="../admin/timetable.php"><i class="fas fa-calendar-alt me-2"></i>Timetable</a></li>
                                <li><hr class="dropdown-divider"></li>
                            <?php endif; ?>
                            
                            <?php if ($current_role === 'owner'): ?>
                                <li><a class="dropdown-item" href="../owner/owner_dashboard.php"><i class="fas fa-crown me-2"></i>Owner Dashboard</a></li>
                                <li><a class="dropdown-item" href="../owner/manage_fee.php"><i class="fas fa-money-bill me-2"></i>Manage Fees</a></li>
                                <li><a class="dropdown-item" href="../owner/post_notice.php"><i class="fas fa-bullhorn me-2"></i>Post Notice</a></li>
                                <li><a class="dropdown-item" href="../owner/reports.php"><i class="fas fa-chart-bar me-2"></i>Reports</a></li>
                                <li><hr class="dropdown-divider"></li>
                            <?php endif; ?>
                            
                            <?php if ($current_role === 'teacher'): ?>
                                <li><a class="dropdown-item" href="../teacher/teacher_dashboard.php"><i class="fas fa-tachometer-alt me-2"></i>Teacher Dashboard</a></li>
                                <li><a class="dropdown-item" href="../teacher/take_attendance.php"><i class="fas fa-clipboard-check me-2"></i>Take Attendance</a></li>
                                <li><a class="dropdown-item" href="../teacher/upload_marks.php"><i class="fas fa-chart-line me-2"></i>Upload Marks</a></li>
                                <li><hr class="dropdown-divider"></li>
                            <?php endif; ?>
                            
                            <?php if ($current_role === 'student'): ?>
                                <li><a class="dropdown-item" href="../student/student_dashboard.php"><i class="fas fa-tachometer-alt me-2"></i>Student Dashboard</a></li>
                                <li><a class="dropdown-item" href="../student/view_results.php"><i class="fas fa-award me-2"></i>View Results</a></li>
                                <li><a class="dropdown-item" href="../student/timetable.php"><i class="fas fa-calendar-alt me-2"></i>Timetable</a></li>
                                <li><hr class="dropdown-divider"></li>
                            <?php endif; ?>
                            
                            <li><a class="dropdown-item" href="#"><i class="fas fa-bell me-2"></i>Notifications</a></li>
                            
                        </ul>
                    </li>
                    
                    <!-- Main Navigation Links -->
                    <?php if ($current_role === 'teacher'): ?>
                        <li class="nav-item">
                            <a class="nav-link" href="../teacher/teacher_dashboard.php">
                                <i class="fas fa-tachometer-alt me-1"></i>Dashboard
                            </a>
                        </li>
                    <?php elseif ($current_role === 'student'): ?>
                        <li class="nav-item">
                            <a class="nav-link" href="../student/student_dashboard.php">
                                <i class="fas fa-tachometer-alt me-1"></i>Dashboard
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>

                <!-- Right Side Navigation -->
                <ul class="navbar-nav ms-auto align-items-center">
                    

                    <!-- Theme Toggle -->
                    <li class="nav-item me-3">
                        <button class="btn btn-outline-light btn-sm theme-toggle" id="themeToggle" title="Toggle Dark Mode">
                            <i class="fas fa-moon"></i>
                        </button>
                    </li>

                    

                    <!-- User Profile -->
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" role="button" data-bs-toggle="dropdown" id="userProfileDropdown">
                            <div class="avatar avatar-sm bg-light rounded-circle d-flex align-items-center justify-content-center me-2">
                                <i class="fas fa-user text-primary"></i>
                            </div>
                            <div class="d-none d-md-block">
                                <span class="fw-semibold"><?php echo htmlspecialchars($user_name); ?></span>
                                <small class="d-block text-light opacity-75 text-capitalize"><?php echo htmlspecialchars($current_role); ?></small>
                            </div>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end shadow">
                            <li>
                                <div class="dropdown-header bg-light">
                                    <div class="d-flex align-items-center">
                                        <div class="avatar bg-primary rounded-circle d-flex align-items-center justify-content-center me-3" style="width: 60px; height: 60px;">
                                            <i class="fas fa-user text-white fs-4"></i>
                                        </div>
                                        <div>
                                            <h6 class="mb-0 fw-bold"><?php echo htmlspecialchars($user_name); ?></h6>
                                            <small class="text-muted text-capitalize"><?php echo htmlspecialchars($current_role); ?></small>
                                            <br>
                                            <small class="text-muted">
                                                Last login: 
                                                <?php
                                                    try {
                                                        $login_stmt = $pdo->prepare("SELECT login_time FROM login_logs WHERE user_id = ? ORDER BY login_time DESC LIMIT 1, 1");
                                                        $login_stmt->execute([$user_id]);
                                                        $last_login = $login_stmt->fetchColumn();
                                                        echo $last_login ? time_elapsed_string($last_login) : 'Today';
                                                    } catch (PDOException $e) {
                                                        echo 'Today';
                                                    }
                                                ?>
                                            </small>
                                        </div>
                                    </div>
                                </div>
                            </li>
                            <li><hr class="dropdown-divider"></li>
                            <?php if ($current_role === 'admin'): ?>
                                <li><a class="dropdown-item" href="../admin/my_account.php"><i class="fas fa-user-cog me-2"></i>My Account</a></li>
                            <?php elseif ($current_role === 'teacher'): ?>
                                <li><a class="dropdown-item" href="../teacher/profile.php"><i class="fas fa-user me-2"></i>My Profile</a></li>
                            <?php elseif ($current_role === 'student'): ?>
                                <li><a class="dropdown-item" href="../student/profile.php"><i class="fas fa-user me-2"></i>My Profile</a></li>
                            <?php else: ?>
                                <li><a class="dropdown-item" href="../profile.php"><i class="fas fa-user me-2"></i>My Profile</a></li>
                            <?php endif; ?>
                            <li><a class="dropdown-item" href="../change_password.php"><i class="fas fa-lock me-2"></i>Change Password</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    

    <!-- Main Content Wrapper -->
    <main class="main-content">
        <div class="container-fluid py-4">

<?php
// Helper function to format time elapsed
function time_elapsed_string($datetime, $full = false) {
    $now = new DateTime;
    $ago = new DateTime($datetime);
    $diff = $now->diff($ago);

    $diff->w = floor($diff->d / 7);
    $diff->d -= $diff->w * 7;

    $string = array(
        'y' => 'year',
        'm' => 'month',
        'w' => 'week',
        'd' => 'day',
        'h' => 'hour',
        'i' => 'minute',
        's' => 'second',
    );
    
    foreach ($string as $k => &$v) {
        if ($diff->$k) {
            $v = $diff->$k . ' ' . $v . ($diff->$k > 1 ? 's' : '');
        } else {
            unset($string[$k]);
        }
    }

    if (!$full) $string = array_slice($string, 0, 1);
    return $string ? implode(', ', $string) . ' ago' : 'just now';
}
?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Enhanced Theme Toggle with Animation
    document.addEventListener('DOMContentLoaded', function() {
        const themeToggle = document.getElementById('themeToggle');
        const currentTheme = localStorage.getItem('theme') || 'light';
        
        document.documentElement.setAttribute('data-bs-theme', currentTheme);
        
        if (themeToggle) {
            themeToggle.addEventListener('click', function() {
                const currentTheme = document.documentElement.getAttribute('data-bs-theme');
                const newTheme = currentTheme === 'light' ? 'dark' : 'light';
                
                // Add transition class for smooth theme change
                document.documentElement.classList.add('theme-transition');
                document.documentElement.setAttribute('data-bs-theme', newTheme);
                localStorage.setItem('theme', newTheme);
                
                updateThemeIcon(newTheme);
                
                // Remove transition class after animation
                setTimeout(() => {
                    document.documentElement.classList.remove('theme-transition');
                }, 300);
            });
            
            updateThemeIcon(currentTheme);
        }
        
        function updateThemeIcon(theme) {
            const icon = themeToggle.querySelector('i');
            if (theme === 'dark') {
                icon.className = 'fas fa-sun';
                themeToggle.title = 'Switch to Light Mode';
            } else {
                icon.className = 'fas fa-moon';
                themeToggle.title = 'Switch to Dark Mode';
            }
        }
        
        // Fix dropdown positioning
        fixDropdownPositioning();
        
        // Notification badge animation
        animateBadges();
        
        // Auto-refresh notifications every 2 minutes
        setInterval(refreshNotifications, 120000);
    });

    // Fix dropdown positioning
    function fixDropdownPositioning() {
        // Ensure dropdowns are properly positioned
        const dropdowns = document.querySelectorAll('.dropdown-menu');
        dropdowns.forEach(dropdown => {
            // Remove any inline styles that might be causing issues
            dropdown.style.position = 'absolute';
            dropdown.style.inset = '0px auto auto 0px';
            dropdown.style.margin = '0px';
            dropdown.style.transform = 'translate(0px, 40px)';
        });
    }

    

    function animateBadges() {
        const badges = document.querySelectorAll('.badge');
        badges.forEach(badge => {
            badge.style.animation = 'pulse 2s infinite';
        });
    }

    // Refresh notifications
    function refreshNotifications() {
        // This would typically make an AJAX call to update notification counts
        console.log('Refreshing notifications...');
        // In a real implementation, you would fetch new notification counts
        // and update the badge numbers
    }

    // Real-time notification updates
    function updateNotificationCount(count) {
        const badge = document.querySelector('#notificationsDropdown .badge');
        if (badge) {
            badge.textContent = count;
            // Add animation for new notifications
            if (count > parseInt(badge.textContent)) {
                badge.classList.add('bg-danger');
                setTimeout(() => badge.classList.remove('bg-danger'), 1000);
            }
        }
    }

    // Fix dropdown positioning on window resize
    window.addEventListener('resize', function() {
        fixDropdownPositioning();
    });

    // Initialize dropdowns properly after page load
    document.addEventListener('DOMContentLoaded', function() {
        // Initialize Bootstrap dropdowns
        var dropdownElementList = [].slice.call(document.querySelectorAll('.dropdown-toggle'))
        var dropdownList = dropdownElementList.map(function (dropdownToggleEl) {
            return new bootstrap.Dropdown(dropdownToggleEl)
        });
    });

    // Mark notifications as read when dropdown is opened
    document.getElementById('notificationsDropdown')?.addEventListener('click', function() {
        // In a real implementation, you would send an AJAX request to mark notifications as read
        console.log('Marking notifications as read...');
    });

    // Mark messages as read when dropdown is opened
    document.getElementById('messagesDropdown')?.addEventListener('click', function() {
        // In a real implementation, you would send an AJAX request to mark messages as read
        console.log('Marking messages as read...');
    });
</script>