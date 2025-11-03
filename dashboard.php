<?php
require_once 'config.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

// Get user role and redirect to appropriate dashboard
$user_role = $_SESSION['user_role'];

switch ($user_role) {
    case 'owner':
        header("Location: owner/owner_dashboard.php");
        break;
    case 'admin':
        header("Location: admin/admin_dashboard.php");
        break;
    case 'teacher':
        header("Location: teacher/teacher_dashboard.php");
        break;
    case 'student':
        header("Location: student/student_dashboard.php");
        break;
    default:
        // Invalid role, logout user
        session_destroy();
        header("Location: index.php");
        break;
}
exit();
?>