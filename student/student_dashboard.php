<?php
require_once '../config.php';
require_once '../includes/auth_check.php';

// Ensure only students can access
if (!has_role(['student'])) {
    redirect('../index.php');
}

$page_title = "Student Dashboard - Admas Academy";

// Initialize variables
$error = '';
$success = '';

// Get student information
$student_id = $_SESSION['user_id'];
try {
    $student_stmt = $pdo->prepare("
        SELECT s.*, u.full_name, u.email, u.phone, sec.section_name, sec.grade_level 
        FROM students s 
        JOIN users u ON s.user_id = u.id 
        LEFT JOIN sections sec ON s.section_id = sec.id 
        WHERE s.user_id = ?
    ");
    $student_stmt->execute([$student_id]);
    $student = $student_stmt->fetch();
    
    if (!$student) {
        $error = "Student profile not found!";
    }
} catch(PDOException $e) {
    $error = "Error loading student information: " . $e->getMessage();
}

// Get student statistics and data
try {
    // Today's classes
    $today = date('l');
    $today_classes_stmt = $pdo->prepare("
        SELECT t.*, s.subject_name, s.subject_code, te.teacher_id, u.full_name as teacher_name
        FROM timetable t 
        JOIN subjects s ON t.subject_id = s.id 
        LEFT JOIN teachers te ON t.teacher_id = te.id 
        LEFT JOIN users u ON te.user_id = u.id 
        WHERE t.grade_level = ? AND t.day_of_week = ?
        ORDER BY t.start_time
    ");
    $today_classes_stmt->execute([$student['grade_level'], $today]);
    $today_classes = $today_classes_stmt->fetchAll();
    
    // Recent announcements
    $announcements_stmt = $pdo->prepare("
        SELECT n.*, u.full_name as posted_by_name 
        FROM notices n 
        JOIN users u ON n.posted_by = u.id 
        WHERE n.target_audience IN ('All', 'Students')
        ORDER BY n.created_at DESC 
        LIMIT 5
    ");
    $announcements_stmt->execute();
    $recent_announcements = $announcements_stmt->fetchAll();
    
    // Upcoming assignments (from study materials)
    $assignments_stmt = $pdo->prepare("
        SELECT sm.*, s.subject_name, s.subject_code
        FROM study_materials sm 
        JOIN subjects s ON sm.subject_id = s.id 
        WHERE sm.file_type = 'Homework' 
        ORDER BY sm.uploaded_at DESC 
        LIMIT 5
    ");
    $assignments_stmt->execute();
    $upcoming_assignments = $assignments_stmt->fetchAll();
    
    // Recent marks
    $marks_stmt = $pdo->prepare("
        SELECT m.*, s.subject_name, s.subject_code
        FROM marks m 
        JOIN subjects s ON m.subject_id = s.id 
        WHERE m.student_id = ? 
        ORDER BY m.created_at DESC 
        LIMIT 5
    ");
    $marks_stmt->execute([$student['id']]);
    $recent_marks = $marks_stmt->fetchAll();
    
    // Study materials count
    $materials_count_stmt = $pdo->prepare("
        SELECT COUNT(*) as total_materials 
        FROM study_materials sm 
        JOIN section_subjects ss ON sm.subject_id = ss.subject_id 
        WHERE ss.section_id = ?
    ");
    $materials_count_stmt->execute([$student['section_id']]);
    $total_materials = $materials_count_stmt->fetchColumn();
    
    // Attendance summary
    $attendance_stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total_days,
            SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) as present_days,
            SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) as absent_days,
            SUM(CASE WHEN status = 'Late' THEN 1 ELSE 0 END) as late_days
        FROM attendance 
        WHERE student_id = ? AND date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
    ");
    $attendance_stmt->execute([$student['id']]);
    $attendance_summary = $attendance_stmt->fetch();
    
    // Fee status
    $fee_stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total_fees,
            SUM(CASE WHEN status = 'Paid' THEN 1 ELSE 0 END) as paid_fees,
            SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) as pending_fees,
            SUM(CASE WHEN status = 'Overdue' THEN 1 ELSE 0 END) as overdue_fees
        FROM fee_messages 
        WHERE student_id = ?
    ");
    $fee_stmt->execute([$student['id']]);
    $fee_status = $fee_stmt->fetch();
    
    // Today's date for display
    $today_date = date('Y-m-d');
    
} catch(PDOException $e) {
    error_log("Student dashboard error: " . $e->getMessage());
    $error = "Error loading dashboard data: " . $e->getMessage();
}

require_once '../includes/header.php';
?>

<style>
.student-dashboard {
    
    min-height: 100vh;
    padding-top: 20px;
}

.dashboard-card {
    border: none;
    border-radius: 20px;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
    transition: all 0.3s ease;
    backdrop-filter: blur(10px);
    background: rgba(255, 255, 255, 0.95);
    margin-bottom: 25px;
}

.dashboard-card:hover {
    transform: translateY(-8px);
    box-shadow: 0 20px 40px rgba(0, 0, 0, 0.15);
}

.stat-card {
    border-radius: 15px;
    border: none;
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
}

.stat-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: linear-gradient(90deg, var(--gradient-start), var(--gradient-end));
}

.stat-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 15px 30px rgba(0, 0, 0, 0.1);
}

.quick-action-card {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
   
    border: none;
    border-radius: 20px;
    transition: all 0.3s ease;
}

.quick-action-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 15px 30px rgba(102, 126, 234, 0.4);
}

.welcome-card {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border: none;
    border-radius: 20px;
    color: white;
    position: relative;
    overflow: hidden;
}

.student-avatar {
    width: 80px;
    height: 80px;
    background: rgba(255, 255, 255, 0.2);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    border: 3px solid rgba(255, 255, 255, 0.3);
}

.glass-effect {
    background: rgba(255, 255, 255, 0.1);
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.2);
}

.class-item {
    border-left: 4px solid #3498db;
    padding-left: 15px;
    margin-bottom: 15px;
    transition: all 0.3s ease;
    border-radius: 10px;
    background: rgba(52, 152, 219, 0.05);
}

.class-item:hover {
    background: rgba(52, 152, 219, 0.1);
    transform: translateX(5px);
}

.announcement-item {
    border-left: 4px solid #e74c3c;
    padding-left: 15px;
    margin-bottom: 15px;
    transition: all 0.3s ease;
    border-radius: 10px;
    background: rgba(231, 76, 60, 0.05);
}

.announcement-item:hover {
    background: rgba(231, 76, 60, 0.1);
    transform: translateX(5px);
}

.assignment-item {
    border-left: 4px solid #f39c12;
    padding-left: 15px;
    margin-bottom: 15px;
    transition: all 0.3s ease;
    border-radius: 10px;
    background: rgba(243, 156, 18, 0.05);
}

.assignment-item:hover {
    background: rgba(243, 156, 18, 0.1);
    transform: translateX(5px);
}

.mark-item {
    border-left: 4px solid #27ae60;
    padding-left: 15px;
    margin-bottom: 15px;
    transition: all 0.3s ease;
    border-radius: 10px;
    background: rgba(39, 174, 96, 0.05);
}

.mark-item:hover {
    background: rgba(39, 174, 96, 0.1);
    transform: translateX(5px);
}

.action-btn {
    border: none;
    border-radius: 12px;
    padding: 12px 20px;
    font-weight: 600;
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    gap: 10px;
    width: 100%;
    margin-bottom: 10px;
    text-decoration: none;
    color: inherit;
}

.action-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(0, 0, 0, 0.15);
    color: inherit;
    text-decoration: none;
}

.feature-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 15px;
    margin-top: 20px;
}

.feature-item {
    background: rgba(255, 255, 255, 0.1);
    padding: 15px;
    border-radius: 10px;
    text-align: center;
    transition: all 0.3s ease;
    text-decoration: none;
    color: white;
}

.feature-item:hover {
    background: rgba(255, 255, 255, 0.2);
    transform: translateY(-3px);
    color: white;
    text-decoration: none;
}

.empty-state {
    text-align: center;
    padding: 40px 20px;
    color: #6c757d;
}

.attendance-ring {
    width: 100px;
    height: 100px;
    margin: 0 auto;
}

.progress-ring-circle {
    transform: rotate(-90deg);
    transform-origin: 50% 50%;
    transition: stroke-dashoffset 0.35s;
}

/* Animation classes */
.fade-in-up {
    animation: fadeInUp 0.6s ease;
}

@keyframes fadeInUp {
    from {
        opacity: 0;
        transform: translateY(30px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.bounce-in {
    animation: bounceIn 0.8s ease;
}

@keyframes bounceIn {
    0% {
        opacity: 0;
        transform: scale(0.3);
    }
    50% {
        opacity: 1;
        transform: scale(1.05);
    }
    70% {
        transform: scale(0.9);
    }
    100% {
        opacity: 1;
        transform: scale(1);
    }
}

/* Responsive adjustments */
@media (max-width: 768px) {
    .welcome-card .row {
        text-align: center;
    }
    
    .student-avatar {
        margin: 0 auto 15px auto;
    }
    
    .feature-grid {
        grid-template-columns: repeat(2, 1fr);
    }
    
    .attendance-ring {
        width: 80px;
        height: 80px;
    }
}

/* Badge styles */
.badge-pulse {
    animation: pulse 2s infinite;
}

@keyframes pulse {
    0% { transform: scale(1); }
    50% { transform: scale(1.05); }
    100% { transform: scale(1); }
}

/* Status indicators */
.status-present { color: #28a745; }
.status-absent { color: #dc3545; }
.status-late { color: #ffc107; }
.status-pending { color: #6c757d; }
.status-paid { color: #28a745; }
.status-overdue { color: #dc3545; }
</style>

<div class="student-dashboard">
    <div class="container-fluid py-4">
        <!-- Welcome Section -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card welcome-card bounce-in">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col-md-8">
                                <div class="d-flex align-items-center">
                                    <div class="student-avatar me-4">
                                        <i class="fas fa-user-graduate fa-2x text-white"></i>
                                    </div>
                                    <div>
                                        <h2 class="card-title mb-1">Welcome back, <?php echo htmlspecialchars($student['full_name']); ?>! 🎓</h2>
                                        <p class="card-text mb-0 opacity-75">
                                            <?php echo $student['section_name'] ? htmlspecialchars($student['section_name']) : 'No Section Assigned'; ?> • 
                                            Grade <?php echo htmlspecialchars($student['grade_level']); ?>
                                            <span class="badge bg-light text-dark ms-2"><?php echo htmlspecialchars($student['student_id']); ?></span>
                                        </p>
                                        <small class="opacity-75">
                                            <i class="fas fa-calendar me-1"></i>
                                            <?php echo date('l, F j, Y'); ?> | 
                                            <i class="fas fa-clock me-1"></i>
                                            <span class="clock-display"></span>
                                        </small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4 text-end">
                                <div class="row text-center">
                                    <div class="col-4">
                                        <div class="glass-effect rounded p-2 mb-2">
                                            <h4 class="mb-0"><?php echo count($today_classes); ?></h4>
                                            <small>Today's Classes</small>
                                        </div>
                                    </div>
                                    <div class="col-4">
                                        <div class="glass-effect rounded p-2 mb-2">
                                            <h4 class="mb-0"><?php echo $total_materials; ?></h4>
                                            <small>Study Materials</small>
                                        </div>
                                    </div>
                                    <div class="col-4">
                                        <div class="glass-effect rounded p-2 mb-2">
                                            <h4 class="mb-0"><?php echo count($upcoming_assignments); ?></h4>
                                            <small>Assignments</small>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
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

        <!-- Quick Stats -->
        <div class="row mb-4">
            <!-- Attendance Summary -->
            <div class="col-xl-3 col-md-6 mb-4">
                <div class="card stat-card fade-in-up" style="--gradient-start: #3498db; --gradient-end: #2ecc71;">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="flex-grow-1">
                                <h6 class="card-title text-muted mb-2">Attendance (30 days)</h6>
                                <?php if ($attendance_summary && $attendance_summary['total_days'] > 0): ?>
                                    <?php 
                                    $attendance_rate = ($attendance_summary['present_days'] / $attendance_summary['total_days']) * 100;
                                    $attendance_rate = round($attendance_rate, 1);
                                    ?>
                                    <h3 class="mb-0 text-primary"><?php echo $attendance_rate; ?>%</h3>
                                    <small class="text-muted">
                                        <?php echo $attendance_summary['present_days']; ?> present days
                                    </small>
                                <?php else: ?>
                                    <h3 class="mb-0 text-primary">N/A</h3>
                                    <small class="text-muted">No attendance data</small>
                                <?php endif; ?>
                            </div>
                            <div class="flex-shrink-0">
                                <i class="fas fa-calendar-check fa-2x text-primary opacity-25"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Study Materials -->
            <div class="col-xl-3 col-md-6 mb-4">
                <div class="card stat-card fade-in-up" style="--gradient-start: #e74c3c; --gradient-end: #e67e22;">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="flex-grow-1">
                                <h6 class="card-title text-muted mb-2">Study Materials</h6>
                                <h3 class="mb-0 text-danger"><?php echo $total_materials; ?></h3>
                                <small class="text-muted">Available resources</small>
                            </div>
                            <div class="flex-shrink-0">
                                <i class="fas fa-book fa-2x text-danger opacity-25"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Assignments -->
            <div class="col-xl-3 col-md-6 mb-4">
                <div class="card stat-card fade-in-up" style="--gradient-start: #9b59b6; --gradient-end: #8e44ad;">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="flex-grow-1">
                                <h6 class="card-title text-muted mb-2">Assignments</h6>
                                <h3 class="mb-0 text-info"><?php echo count($upcoming_assignments); ?></h3>
                                <small class="text-muted">Pending work</small>
                            </div>
                            <div class="flex-shrink-0">
                                <i class="fas fa-tasks fa-2x text-info opacity-25"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Fee Status -->
            <div class="col-xl-3 col-md-6 mb-4">
                <div class="card stat-card fade-in-up" style="--gradient-start: #f39c12; --gradient-end: #d35400;">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="flex-grow-1">
                                <h6 class="card-title text-muted mb-2">Fee Status</h6>
                                <?php if ($fee_status && $fee_status['total_fees'] > 0): ?>
                                    <h3 class="mb-0 text-warning">
                                        <?php echo $fee_status['paid_fees']; ?>/<?php echo $fee_status['total_fees']; ?>
                                    </h3>
                                    <small class="text-muted">Payments completed</small>
                                <?php else: ?>
                                    <h3 class="mb-0 text-warning">0/0</h3>
                                    <small class="text-muted">No fee records</small>
                                <?php endif; ?>
                            </div>
                            <div class="flex-shrink-0">
                                <i class="fas fa-money-bill-wave fa-2x text-warning opacity-25"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main Content Row -->
        <div class="row">
            <!-- Left Column - Quick Actions & Today's Classes -->
            <div class="col-lg-4">
                <!-- Quick Actions -->
                <div class="card quick-action-card mb-4 fade-in-up">
                    <div class="card-body">
                        <h6 class="card-title text-white mb-3"><i class="fas fa-bolt me-2"></i>Quick Actions</h6>
                        
                        <a href="view_results.php" class="btn btn-light action-btn">
                            <i class="fas fa-chart-line text-primary"></i>
                            <span>View Results</span>
                        </a>
                        
                        <a href="download_materials.php" class="btn btn-light action-btn">
                            <i class="fas fa-download text-success"></i>
                            <span>Study Materials</span>
                        </a>
                        
                        <a href="timetable.php" class="btn btn-light action-btn">
                            <i class="fas fa-calendar-alt text-info"></i>
                            <span>Class Timetable</span>
                        </a>
                        
                        <a href="feedback.php" class="btn btn-light action-btn">
                            <i class="fas fa-comments text-warning"></i>
                            <span>Give Feedback</span>
                        </a>
                        
                        <a href="bus_request.php" class="btn btn-light action-btn">
                            <i class="fas fa-bus text-danger"></i>
                            <span>Bus Service</span>
                        </a>
                    </div>
                </div>

                <!-- Today's Classes -->
                <div class="card dashboard-card mb-4 fade-in-up">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <h6 class="mb-0"><i class="fas fa-calendar-day me-2 text-primary"></i>Today's Classes</h6>
                        <span class="badge bg-primary badge-pulse"><?php echo date('l'); ?></span>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($today_classes)): ?>
                            <?php foreach ($today_classes as $class): ?>
                                <div class="class-item">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <h6 class="mb-1"><?php echo htmlspecialchars($class['subject_name']); ?></h6>
                                            <p class="mb-1 text-muted small">
                                                <i class="fas fa-clock me-1"></i>
                                                <?php echo date('g:i A', strtotime($class['start_time'])); ?> - <?php echo date('g:i A', strtotime($class['end_time'])); ?>
                                                <?php if ($class['teacher_name']): ?>
                                                    <br><i class="fas fa-user me-1"></i><?php echo htmlspecialchars($class['teacher_name']); ?>
                                                <?php endif; ?>
                                            </p>
                                        </div>
                                        <div class="text-end">
                                            <span class="badge bg-info"><?php echo $class['classroom']; ?></span>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-calendar-times fa-2x mb-3"></i>
                                <p>No classes scheduled for today</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Middle Column - Recent Marks & Assignments -->
            <div class="col-lg-4">
                <!-- Recent Marks -->
                <div class="card dashboard-card mb-4 fade-in-up">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <h6 class="mb-0"><i class="fas fa-chart-line me-2 text-success"></i>Recent Marks</h6>
                        <a href="view_results.php" class="btn btn-sm btn-outline-success">View All</a>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($recent_marks)): ?>
                            <?php foreach ($recent_marks as $mark): ?>
                                <div class="mark-item">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <h6 class="mb-1"><?php echo htmlspecialchars($mark['subject_name']); ?></h6>
                                            <p class="mb-1 text-muted small">
                                                <?php echo htmlspecialchars($mark['assessment_type']); ?> • 
                                                <?php echo date('M j', strtotime($mark['created_at'])); ?>
                                            </p>
                                        </div>
                                        <div class="text-end">
                                            <h5 class="mb-0 text-success">
                                                <?php echo $mark['marks_obtained']; ?>/<?php echo $mark['total_marks']; ?>
                                            </h5>
                                            <small class="text-muted">
                                                <?php echo $mark['grade']; ?>
                                            </small>
                                        </div>
                                    </div>
                                    <?php if ($mark['remarks']): ?>
                                        <small class="text-muted">
                                            <i class="fas fa-comment me-1"></i><?php echo htmlspecialchars($mark['remarks']); ?>
                                        </small>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-chart-line fa-2x mb-3"></i>
                                <p>No marks available yet</p>
                                <small class="text-muted">Your marks will appear here once recorded</small>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Upcoming Assignments -->
                <div class="card dashboard-card fade-in-up">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <h6 class="mb-0"><i class="fas fa-tasks me-2 text-warning"></i>Upcoming Assignments</h6>
                        <a href="download_materials.php" class="btn btn-sm btn-outline-warning">View All</a>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($upcoming_assignments)): ?>
                            <?php foreach ($upcoming_assignments as $assignment): ?>
                                <div class="assignment-item">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <h6 class="mb-1"><?php echo htmlspecialchars($assignment['title']); ?></h6>
                                            <p class="mb-1 text-muted small">
                                                <i class="fas fa-book me-1"></i><?php echo $assignment['subject_name']; ?>
                                                <?php if ($assignment['description']): ?>
                                                    <br><?php echo substr(htmlspecialchars($assignment['description']), 0, 60); ?>...
                                                <?php endif; ?>
                                            </p>
                                        </div>
                                        <div class="text-end">
                                            <small class="text-muted">
                                                <?php echo date('M j', strtotime($assignment['uploaded_at'])); ?>
                                            </small>
                                            <br>
                                            <span class="badge bg-warning">Assignment</span>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-tasks fa-2x mb-3"></i>
                                <p>No assignments due</p>
                                <small class="text-muted">Great job! You're all caught up</small>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Right Column - Announcements & Quick Links -->
            <div class="col-lg-4">
                <!-- Recent Announcements -->
                <div class="card dashboard-card mb-4 fade-in-up">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <h6 class="mb-0"><i class="fas fa-bullhorn me-2 text-danger"></i>Recent Announcements</h6>
                        <a href="../notices.php" class="btn btn-sm btn-outline-danger">View All</a>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($recent_announcements)): ?>
                            <?php foreach ($recent_announcements as $announcement): ?>
                                <div class="announcement-item">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <h6 class="mb-1"><?php echo htmlspecialchars($announcement['title']); ?></h6>
                                            <p class="mb-1 text-muted small">
                                                <?php echo substr(htmlspecialchars($announcement['content']), 0, 80); ?>...
                                            </p>
                                            <small class="text-muted">
                                                <i class="fas fa-user me-1"></i><?php echo $announcement['posted_by_name']; ?>
                                            </small>
                                        </div>
                                        <div class="text-end">
                                            <small class="text-muted">
                                                <?php echo format_date($announcement['created_at']); ?>
                                            </small>
                                            <?php if ($announcement['is_urgent']): ?>
                                                <br>
                                                <span class="badge bg-danger mt-1">Urgent</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-bell-slash fa-2x mb-3"></i>
                                <p>No recent announcements</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Quick Links -->
                <div class="card dashboard-card fade-in-up">
    <div class="card-header text-white" style="background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);">
        <h6 class="mb-0"><i class="fas fa-link me-2"></i>Quick Links</h6>
    </div>
    <div class="card-body" style="background: linear-gradient(135deg, #f0f8ff 0%, #e6f3ff 100%);">
        <div class="feature-grid">
            <a href="profile.php" class="feature-item" style="background: rgba(79, 172, 254, 0.1); color: #1e88e5;">
                <i class="fas fa-user fa-2x mb-2"></i>
                <div>My Profile</div>
            </a>
            <a href="timetable.php" class="feature-item" style="background: rgba(79, 172, 254, 0.1); color: #1e88e5;">
                <i class="fas fa-calendar fa-2x mb-2"></i>
                <div>Timetable</div>
            </a>
            <a href="download_materials.php" class="feature-item" style="background: rgba(79, 172, 254, 0.1); color: #1e88e5;">
                <i class="fas fa-book fa-2x mb-2"></i>
                <div>Materials</div>
            </a>
            <a href="view_results.php" class="feature-item" style="background: rgba(79, 172, 254, 0.1); color: #1e88e5;">
                <i class="fas fa-chart-bar fa-2x mb-2"></i>
                <div>Results</div>
            </a>
            <a href="feedback.php" class="feature-item" style="background: rgba(79, 172, 254, 0.1); color: #1e88e5;">
                <i class="fas fa-comment fa-2x mb-2"></i>
                <div>Feedback</div>
            </a>
            <a href="bus_request.php" class="feature-item" style="background: rgba(79, 172, 254, 0.1); color: #1e88e5;">
                <i class="fas fa-bus fa-2x mb-2"></i>
                <div>Transport</div>
            </a>
        </div>
        
        <div class="mt-3 pt-3 border-top border-blue-200">
            <div class="row text-center">
                <div class="col-6">
                    <a href="../change_password.php" class="text-decoration-none" style="color: #1e88e5;">
                        <i class="fas fa-lock me-1"></i>Change Password
                    </a>
                </div>
                <div class="col-6">
                    <a href="../settings.php" class="text-decoration-none" style="color: #1e88e5;">
                        <i class="fas fa-cog me-1"></i>Settings
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
            </div>
        </div>

        <!-- Additional Features Section -->
        <div class="row mt-4">
            <div class="col-12">
                <div class="card dashboard-card fade-in-up academic-overview-card">
    <div class="card-body">
        <h5 class="card-title mb-4 academic-title"><i class="fas fa-graduation-cap me-2"></i>Academic Overview</h5>
        <div class="row">
            <div class="col-md-3 text-center">
                <div class="academic-item subjects-item">
                    <i class="fas fa-book-open fa-3x mb-3"></i>
                    <h5 class="academic-count"><?php echo count($subjects); ?></h5>
                    <small class="academic-label">Subjects</small>
                </div>
            </div>
            <div class="col-md-3 text-center">
                <div class="academic-item grades-item">
                    <i class="fas fa-trophy fa-3x mb-3"></i>
                    <h5 class="academic-count"><?php echo count($recent_marks); ?></h5>
                    <small class="academic-label">Recent Grades</small>
                </div>
            </div>
            <div class="col-md-3 text-center">
                <div class="academic-item attendance-item">
                    <i class="fas fa-calendar-check fa-3x mb-3"></i>
                    <h5 class="academic-count"><?php echo $attendance_summary ? $attendance_summary['present_days'] : 0; ?></h5>
                    <small class="academic-label">Days Present</small>
                </div>
            </div>
            <div class="col-md-3 text-center">
                <div class="academic-item resources-item">
                    <i class="fas fa-star fa-3x mb-3"></i>
                    <h5 class="academic-count"><?php echo $total_materials; ?></h5>
                    <small class="academic-label">Learning Resources</small>
                </div>
            </div>
        </div>
    </div>
</div>
            </div>
        </div>
    </div>
</div>

<script>
// Student Dashboard Functionality
document.addEventListener('DOMContentLoaded', function() {
    initializeDashboard();
    updateClock();
    setInterval(updateClock, 1000);
});

function initializeDashboard() {
    // Add animation to cards on scroll
    const observerOptions = {
        threshold: 0.1,
        rootMargin: '0px 0px -50px 0px'
    };

    const observer = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                entry.target.style.opacity = '1';
                entry.target.style.transform = 'translateY(0)';
            }
        });
    }, observerOptions);

    // Observe all dashboard cards
    document.querySelectorAll('.dashboard-card, .stat-card').forEach(card => {
        card.style.opacity = '0';
        card.style.transform = 'translateY(20px)';
        card.style.transition = 'all 0.6s ease';
        observer.observe(card);
    });

    // Initialize any charts or additional features
    initializeAttendanceChart();
}

function initializeAttendanceChart() {
    // This would initialize an attendance chart if needed
    // Currently using simple percentage display
}

function updateClock() {
    const now = new Date();
    const timeString = now.toLocaleTimeString('en-US', { 
        hour12: true,
        hour: 'numeric',
        minute: '2-digit',
        second: '2-digit'
    });
    
    document.querySelectorAll('.clock-display').forEach(element => {
        element.textContent = timeString;
    });
}

// Auto-refresh dashboard every 2 minutes
setTimeout(() => {
    window.location.reload();
}, 120000);

// Keyboard shortcuts for students
document.addEventListener('keydown', function(e) {
    if (e.ctrlKey) {
        switch(e.key) {
            case '1': e.preventDefault(); window.location.href = 'view_results.php'; break;
            case '2': e.preventDefault(); window.location.href = 'download_materials.php'; break;
            case '3': e.preventDefault(); window.location.href = 'timetable.php'; break;
            case '4': e.preventDefault(); window.location.href = 'feedback.php'; break;
        }
    }
});

// Mark announcement as read
function markAsRead(announcementId) {
    // In a real implementation, you would send an AJAX request to mark the announcement as read
    console.log('Marking announcement as read:', announcementId);
    
    // Show visual feedback
    const announcementElement = document.querySelector(`[data-announcement-id="${announcementId}"]`);
    if (announcementElement) {
        announcementElement.style.opacity = '0.7';
        showToast('Announcement marked as read', 'success');
    }
}

// Toast notification function
function showToast(message, type = 'info') {
    const toast = document.createElement('div');
    toast.className = `alert alert-${type} alert-dismissible fade show position-fixed`;
    toast.style.cssText = 'top: 20px; right: 20px; z-index: 1050; min-width: 300px;';
    
    const icons = {
        'success': 'fa-check-circle',
        'warning': 'fa-exclamation-triangle',
        'danger': 'fa-exclamation-circle',
        'info': 'fa-info-circle'
    };
    
    toast.innerHTML = `
        <i class="fas ${icons[type] || 'fa-info-circle'} me-2"></i>
        ${message}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    `;
    
    document.body.appendChild(toast);
    
    setTimeout(() => {
        if (toast.parentNode) {
            toast.remove();
        }
    }, 5000);
}

// Quick status check
function checkStatus() {
    // This could check for new announcements, assignments, etc.
    showToast('All systems up to date!', 'success');
}

// Initialize tooltips
document.addEventListener('DOMContentLoaded', function() {
    const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    const tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl);
    });
});
</script>

<?php require_once '../includes/footer.php'; ?>