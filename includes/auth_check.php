<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit();
}

// Role-based access control
$current_page = basename($_SERVER['PHP_SELF']);
$user_role = $_SESSION['user_role'];

// Define allowed pages for each role (including dashboard.php)
$allowed_pages = [
    'owner' => [
        'owner_dashboard.php','send_notification.php','admin_dashboard.php', 'post_notice.php', 'fee_message.php', 'search.php',
        'manage_students.php', 'manage_teachers.php', 'manage_subjects.php', 
        'attendance.php', 'marks.php', 'timetable.php', 'bus_service.php', 
        'syllabus.php', 'feedback.php','manage_fee.php' ,'reports.php','notices.php','settings.php'
    ],
    'admin' => [
        'admin_dashboard.php', 'manage_students.php', 'manage_teachers.php', 
        'manage_subjects.php', 'attendance.php', 'marks.php', 'timetable.php', 
        'bus_service.php', 'syllabus.php', 'feedback.php', 'reports.php','notices.php','my_account.php'
    ],
    'teacher' => [
        'teacher_dashboard.php', 'upload_notes.php', 'upload_marks.php', 
        'take_attendance.php', 'leave_request.php', 'notices.php', 'settings.php','notices.php','timetable.php'
    ],
    'student' => [
        'student_dashboard.php', 'view_results.php', 'download_materials.php', 
        'timetable.php', 'bus_request.php', 'feedback.php', 'profile.php','notices.php'
    ]
];

// Allow access to common pages for all roles
$common_pages = ['logout.php', 'change_password.php', 'profile.php'];

// Check if current page is allowed for user's role
if (!in_array($current_page, $common_pages) && !in_array($current_page, $allowed_pages[$user_role])) {
    header("Location: /ems_project/index.php");
    exit();
}
?>