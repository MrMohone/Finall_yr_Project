<?php
require_once '../config.php';
require_once '../includes/auth_check.php';

// Ensure only teachers can access
if (!has_role(['teacher'])) {
    redirect('../index.php');
}

$page_title = "Teacher Dashboard - Admas Academy";

// Initialize variables
$error = '';
$success = '';

// Handle homework assignment form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['assign_homework'])) {
    $subject_id = clean_input($_POST['subject_id']);
    $section_id = clean_input($_POST['section_id']);
    $title = clean_input($_POST['title']);
    $description = clean_input($_POST['description']);
    $due_date = clean_input($_POST['due_date']);
    $max_marks = clean_input($_POST['max_marks']);
    
    try {
        // Create homework as a study material
        $stmt = $pdo->prepare("
            INSERT INTO study_materials (title, description, file_path, file_type, subject_id, uploaded_by, uploaded_at) 
            VALUES (?, ?, 'homework', 'Homework', ?, ?, NOW())
        ");
        $stmt->execute([$title, $description, $subject_id, $_SESSION['user_id']]);
        
        $success = "Homework assigned successfully!";
    } catch(PDOException $e) {
        $error = "Error assigning homework: " . $e->getMessage();
    }
}

// Get teacher information
$teacher_id = $_SESSION['user_id'];
try {
    $teacher_stmt = $pdo->prepare("SELECT t.*, u.full_name, u.email, u.phone FROM teachers t JOIN users u ON t.user_id = u.id WHERE t.user_id = ?");
    $teacher_stmt->execute([$teacher_id]);
    $teacher = $teacher_stmt->fetch();
    
    if (!$teacher) {
        $error = "Teacher profile not found!";
    }
} catch(PDOException $e) {
    $error = "Error loading teacher information: " . $e->getMessage();
}

// Get teacher statistics and data
try {
    // Today's classes count
    $today = date('l');
    $today_classes_stmt = $pdo->prepare("
        SELECT COUNT(*) as today_classes 
        FROM timetable t 
        JOIN subjects s ON t.subject_id = s.id 
        WHERE t.teacher_id = ? AND t.day_of_week = ?
    ");
    $today_classes_stmt->execute([$teacher['id'], $today]);
    $today_classes = $today_classes_stmt->fetchColumn();
    
    // Total students count
    $students_stmt = $pdo->prepare("
        SELECT COUNT(DISTINCT s.id) as total_students 
        FROM students s 
        JOIN section_subjects ss ON s.section_id = ss.section_id 
        WHERE ss.teacher_id = ?
    ");
    $students_stmt->execute([$teacher['id']]);
    $total_students = $students_stmt->fetchColumn();
    
    // Subjects count
    $subjects_stmt = $pdo->prepare("
        SELECT COUNT(DISTINCT subject_id) as total_subjects 
        FROM section_subjects 
        WHERE teacher_id = ?
    ");
    $subjects_stmt->execute([$teacher['id']]);
    $total_subjects = $subjects_stmt->fetchAll();
    
    // Get teacher's subjects for homework assignment
    $teacher_subjects = $pdo->prepare("
        SELECT DISTINCT s.id, s.subject_name, s.subject_code 
        FROM section_subjects ss 
        JOIN subjects s ON ss.subject_id = s.id 
        WHERE ss.teacher_id = ?
    ");
    $teacher_subjects->execute([$teacher['id']]);
    $subjects = $teacher_subjects->fetchAll();
    
    // Get sections for homework assignment
    $teacher_sections = $pdo->prepare("
        SELECT DISTINCT sec.id, sec.section_name, sec.grade_level 
        FROM section_subjects ss 
        JOIN sections sec ON ss.section_id = sec.id 
        WHERE ss.teacher_id = ?
    ");
    $teacher_sections->execute([$teacher['id']]);
    $sections = $teacher_sections->fetchAll();
    
    // Today's attendance summary
    $today_date = date('Y-m-d');
    $attendance_stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total_records,
            SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) as present,
            SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) as absent,
            SUM(CASE WHEN status = 'Late' THEN 1 ELSE 0 END) as late
        FROM attendance 
        WHERE recorded_by = ? AND date = ?
    ");
    $attendance_stmt->execute([$teacher['id'], $today_date]);
    $today_attendance = $attendance_stmt->fetch();
    
    // Recent notices
    $notices_stmt = $pdo->prepare("
        SELECT n.*, u.full_name as posted_by_name 
        FROM notices n 
        JOIN users u ON n.posted_by = u.id 
        WHERE n.target_audience IN ('All', 'Teachers')
        ORDER BY n.created_at DESC 
        LIMIT 5
    ");
    $notices_stmt->execute();
    $recent_notices = $notices_stmt->fetchAll();
    
    // Upcoming classes (next 2 days)
    $tomorrow = date('l', strtotime('+1 day'));
    $day_after = date('l', strtotime('+2 days'));
    
    $upcoming_stmt = $pdo->prepare("
        SELECT t.*, s.subject_name, s.subject_code, sec.section_name
        FROM timetable t 
        JOIN subjects s ON t.subject_id = s.id 
        JOIN sections sec ON t.grade_level = sec.grade_level
        WHERE t.teacher_id = ? AND t.day_of_week IN (?, ?)
        ORDER BY FIELD(t.day_of_week, ?, ?), t.start_time
        LIMIT 6
    ");
    $upcoming_stmt->execute([$teacher['id'], $tomorrow, $day_after, $tomorrow, $day_after]);
    $upcoming_classes = $upcoming_stmt->fetchAll();
    
    // Recent study materials (including homework)
    $materials_stmt = $pdo->prepare("
        SELECT sm.*, s.subject_name 
        FROM study_materials sm 
        JOIN subjects s ON sm.subject_id = s.id 
        WHERE sm.uploaded_by = ? 
        ORDER BY sm.uploaded_at DESC 
        LIMIT 4
    ");
    $materials_stmt->execute([$teacher['id']]);
    $recent_materials = $materials_stmt->fetchAll();
    
    // Pending leave requests
    $leave_stmt = $pdo->prepare("
        SELECT COUNT(*) as pending_requests 
        FROM leave_requests 
        WHERE teacher_id = ? AND status = 'Pending'
    ");
    $leave_stmt->execute([$teacher['id']]);
    $pending_leave = $leave_stmt->fetchColumn();
    
} catch(PDOException $e) {
    error_log("Teacher dashboard error: " . $e->getMessage());
    $error = "Error loading dashboard data: " . $e->getMessage();
}

require_once '../includes/header.php';
?>

<style>
.teacher-dashboard {
    
    min-height: 100vh;
    padding-top: 20px; /* Add padding to account for fixed header */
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
    color: white;
    border: none;
    border-radius: 20px;
    transition: all 0.3s ease;
}

.quick-action-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 15px 30px rgba(102, 126, 234, 0.4);
}

.homework-section {
    background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
    border-radius: 20px;
    padding: 25px;
    color: white;
    margin-bottom: 25px;
}

.homework-btn {
    background: rgba(255, 255, 255, 0.2);
    border: 2px dashed rgba(255, 255, 255, 0.3);
    color: white;
    padding: 20px;
    border-radius: 15px;
    transition: all 0.3s ease;
    text-align: center;
    cursor: pointer;
    margin-bottom: 15px;
}

.homework-btn:hover {
    background: rgba(255, 255, 255, 0.3);
    border-color: rgba(255, 255, 255, 0.5);
    transform: translateY(-3px);
}

.glass-effect {
    background: rgba(255, 255, 255, 0.1);
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.2);
}

.class-schedule-item {
    border-left: 4px solid #3498db;
    padding-left: 15px;
    margin-bottom: 15px;
    transition: all 0.3s ease;
    border-radius: 10px;
    background: rgba(52, 152, 219, 0.05);
}

.class-schedule-item:hover {
    background: rgba(52, 152, 219, 0.1);
    transform: translateX(5px);
}

.notice-item {
    border-left: 4px solid #e74c3c;
    padding-left: 15px;
    margin-bottom: 15px;
    transition: all 0.3s ease;
    border-radius: 10px;
    background: rgba(231, 76, 60, 0.05);
}

.notice-item:hover {
    background: rgba(231, 76, 60, 0.1);
    transform: translateX(5px);
}

.material-item {
    border-radius: 12px;
    padding: 15px;
    margin-bottom: 15px;
    background: rgba(46, 204, 113, 0.05);
    border-left: 4px solid #2ecc71;
    transition: all 0.3s ease;
}

.material-item:hover {
    background: rgba(46, 204, 113, 0.1);
    transform: translateX(5px);
}

.welcome-card {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border: none;
    border-radius: 20px;
    color: white;
    position: relative;
    overflow: hidden;
}

.teacher-avatar {
    width: 80px;
    height: 80px;
    background: rgba(255, 255, 255, 0.2);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    border: 3px solid rgba(255, 255, 255, 0.3);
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
}

.action-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(0, 0, 0, 0.15);
}

.feature-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 15px;
    margin-top: 20px;
}

.feature-item {
    background: rgba(255, 255, 255, 0.1);
    padding: 15px;
    border-radius: 10px;
    text-align: center;
    transition: all 0.3s ease;
}

.feature-item:hover {
    background: rgba(255, 255, 255, 0.2);
    transform: translateY(-3px);
}

.empty-state {
    text-align: center;
    padding: 40px 20px;
    color: #6c757d;
}

/* Modal Styles */
.modal-content {
    border-radius: 20px;
    border: none;
}

.modal-header {
    border-radius: 20px 20px 0 0;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
}

.btn-close-white {
    filter: invert(1);
}

/* Responsive adjustments */
@media (max-width: 768px) {
    .welcome-card .row {
        text-align: center;
    }
    
    .teacher-avatar {
        margin: 0 auto 15px auto;
    }
    
    .feature-grid {
        grid-template-columns: repeat(2, 1fr);
    }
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
</style>

<div class="teacher-dashboard">
    <div class="container-fluid py-4">
        <!-- Welcome Section -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card welcome-card bounce-in">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col-md-8">
                                <div class="d-flex align-items-center">
                                    <div class="teacher-avatar me-4">
                                        <i class="fas fa-chalkboard-teacher fa-2x text-white"></i>
                                    </div>
                                    <div>
                                        <h2 class="card-title mb-1">Welcome back, <?php echo htmlspecialchars($teacher['full_name']); ?>! 👋</h2>
                                        <p class="card-text mb-0 opacity-75">
                                            <?php echo $teacher['department']; ?> Department • 
                                            <span class="badge bg-light text-dark"><?php echo $teacher['teacher_id']; ?></span>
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
                                            <h4 class="mb-0"><?php echo $today_classes; ?></h4>
                                            <small>Today's Classes</small>
                                        </div>
                                    </div>
                                    <div class="col-4">
                                        <div class="glass-effect rounded p-2 mb-2">
                                            <h4 class="mb-0"><?php echo $total_students; ?></h4>
                                            <small>Students</small>
                                        </div>
                                    </div>
                                    <div class="col-4">
                                        <div class="glass-effect rounded p-2 mb-2">
                                            <h4 class="mb-0"><?php echo count($subjects); ?></h4>
                                            <small>Subjects</small>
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

        <!-- Homework Assignment Section -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="homework-section fade-in-up">
                    <div class="row align-items-center">
                        <div class="col-md-8">
                            <h4 class="mb-2"><i class="fas fa-tasks me-2"></i>Assign Homework</h4>
                            <p class="mb-0 opacity-75">Create and assign homework to your students</p>
                        </div>
                        <div class="col-md-4 text-end">
                            <button class="btn btn-light btn-lg px-4" data-bs-toggle="modal" data-bs-target="#homeworkModal">
                                <i class="fas fa-plus me-2"></i>Assign Homework
                            </button>
                        </div>
                    </div>
                    
                    <!-- Quick Homework Features -->
                    <div class="feature-grid mt-3">
                        <div class="feature-item" data-bs-toggle="modal" data-bs-target="#homeworkModal" style="cursor: pointer;">
                            <i class="fas fa-edit fa-2x mb-2"></i>
                            <div>Create Assignment</div>
                        </div>
                        <div class="feature-item" onclick="window.location.href='upload_notes.php'">
                            <i class="fas fa-file-pdf fa-2x mb-2"></i>
                            <div>Upload Materials</div>
                        </div>
                        <div class="feature-item" onclick="window.location.href='upload_marks.php'">
                            <i class="fas fa-chart-line fa-2x mb-2"></i>
                            <div>Grade Homework</div>
                        </div>
                        <div class="feature-item" onclick="window.location.href='#'">
                            <i class="fas fa-history fa-2x mb-2"></i>
                            <div>View Submissions</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Quick Stats -->
        <div class="row mb-4">
            <div class="col-xl-3 col-md-6 mb-4">
                <div class="card stat-card fade-in-up" style="--gradient-start: #3498db; --gradient-end: #2ecc71;">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="flex-grow-1">
                                <h6 class="card-title text-muted mb-2">Today's Classes</h6>
                                <h3 class="mb-0 text-primary"><?php echo $today_classes; ?></h3>
                                <small class="text-muted">Scheduled for today</small>
                            </div>
                            <div class="flex-shrink-0">
                                <i class="fas fa-calendar-day fa-2x text-primary opacity-25"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xl-3 col-md-6 mb-4">
                <div class="card stat-card fade-in-up" style="--gradient-start: #e74c3c; --gradient-end: #e67e22;">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="flex-grow-1">
                                <h6 class="card-title text-muted mb-2">Total Students</h6>
                                <h3 class="mb-0 text-danger"><?php echo $total_students; ?></h3>
                                <small class="text-muted">Across all classes</small>
                            </div>
                            <div class="flex-shrink-0">
                                <i class="fas fa-user-graduate fa-2x text-danger opacity-25"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xl-3 col-md-6 mb-4">
                <div class="card stat-card fade-in-up" style="--gradient-start: #9b59b6; --gradient-end: #8e44ad;">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="flex-grow-1">
                                <h6 class="card-title text-muted mb-2">Subjects</h6>
                                <h3 class="mb-0 text-info"><?php echo count($subjects); ?></h3>
                                <small class="text-muted">Teaching assignments</small>
                            </div>
                            <div class="flex-shrink-0">
                                <i class="fas fa-book fa-2x text-info opacity-25"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xl-3 col-md-6 mb-4">
                <div class="card stat-card fade-in-up" style="--gradient-start: #f39c12; --gradient-end: #d35400;">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="flex-grow-1">
                                <h6 class="card-title text-muted mb-2">Pending Leave</h6>
                                <h3 class="mb-0 text-warning"><?php echo $pending_leave; ?></h3>
                                <small class="text-muted">Requests awaiting approval</small>
                            </div>
                            <div class="flex-shrink-0">
                                <i class="fas fa-clipboard-list fa-2x text-warning opacity-25"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main Content Row -->
        <div class="row">
            <!-- Left Column - Quick Actions & Upcoming Classes -->
            <div class="col-lg-4">
                <!-- Quick Actions -->
                <div class="card quick-action-card mb-4 fade-in-up">
                    <div class="card-body">
                        <h6 class="card-title text-white mb-3"><i class="fas fa-bolt me-2"></i>Quick Actions</h6>
                        
                        <button class="btn btn-light action-btn" data-bs-toggle="modal" data-bs-target="#homeworkModal">
                            <i class="fas fa-tasks text-primary"></i>
                            <span>Assign Homework</span>
                        </button>
                        
                        <a href="take_attendance.php" class="btn btn-light action-btn">
                            <i class="fas fa-clipboard-check text-success"></i>
                            <span>Take Attendance</span>
                        </a>
                        
                       
                        
                        <a href="upload_notes.php" class="btn btn-light action-btn">
                            <i class="fas fa-cloud-upload-alt text-warning"></i>
                            <span>Upload Notes</span>
                        </a>
                        
                        <a href="leave_request.php" class="btn btn-light action-btn">
                            <i class="fas fa-calendar-plus text-danger"></i>
                            <span>Leave Request</span>
                        </a>
                    </div>
                </div>

                <!-- Today's Attendance Summary -->
                <div class="card dashboard-card mb-4 fade-in-up">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <h6 class="mb-0"><i class="fas fa-chart-bar me-2 text-primary"></i>Today's Attendance</h6>
                        <span class="badge bg-primary">Live</span>
                    </div>
                    <div class="card-body">
                        <?php if ($today_attendance && $today_attendance['total_records'] > 0): ?>
                            <div class="row text-center">
                                <div class="col-4">
                                    <h5 class="text-success mb-1"><?php echo $today_attendance['present']; ?></h5>
                                    <small class="text-muted">Present</small>
                                </div>
                                <div class="col-4">
                                    <h5 class="text-danger mb-1"><?php echo $today_attendance['absent']; ?></h5>
                                    <small class="text-muted">Absent</small>
                                </div>
                                <div class="col-4">
                                    <h5 class="text-warning mb-1"><?php echo $today_attendance['late']; ?></h5>
                                    <small class="text-muted">Late</small>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-clipboard-list fa-2x mb-3"></i>
                                <p>No attendance recorded today</p>
                                <a href="take_attendance.php" class="btn btn-primary btn-sm">Take Attendance</a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Middle Column - Upcoming Classes & Recent Materials -->
            <div class="col-lg-4">
                <!-- Upcoming Classes -->
                <div class="card dashboard-card mb-4 fade-in-up">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <h6 class="mb-0"><i class="fas fa-calendar-alt me-2 text-success"></i>Upcoming Classes</h6>
                        <a href="timetable.php" class="btn btn-sm btn-outline-success">View All</a>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($upcoming_classes)): ?>
                            <?php foreach ($upcoming_classes as $class): ?>
                                <div class="class-schedule-item">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <h6 class="mb-1"><?php echo htmlspecialchars($class['subject_name']); ?></h6>
                                            <p class="mb-1 text-muted small">
                                                <i class="fas fa-door-open me-1"></i><?php echo $class['section_name']; ?>
                                                <br>
                                                <i class="fas fa-clock me-1"></i><?php echo date('g:i A', strtotime($class['start_time'])); ?> - <?php echo date('g:i A', strtotime($class['end_time'])); ?>
                                            </p>
                                        </div>
                                        <div class="text-end">
                                            <span class="badge bg-info"><?php echo $class['day_of_week']; ?></span>
                                            <br>
                                            <small class="text-muted"><?php echo $class['classroom']; ?></small>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-calendar-times fa-2x mb-3"></i>
                                <p>No upcoming classes</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Recent Study Materials -->
                <div class="card dashboard-card fade-in-up">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <h6 class="mb-0"><i class="fas fa-book me-2 text-info"></i>Recent Materials</h6>
                        <a href="upload_notes.php" class="btn btn-sm btn-outline-info">Upload New</a>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($recent_materials)): ?>
                            <?php foreach ($recent_materials as $material): ?>
                                <div class="material-item">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <h6 class="mb-1"><?php echo htmlspecialchars($material['title']); ?></h6>
                                            <p class="mb-1 text-muted small">
                                                <i class="fas fa-book me-1"></i><?php echo $material['subject_name']; ?>
                                                <?php if ($material['description']): ?>
                                                    <br><?php echo substr(htmlspecialchars($material['description']), 0, 50); ?>...
                                                <?php endif; ?>
                                            </p>
                                        </div>
                                        <div class="text-end">
                                            <small class="text-muted">
                                                <?php echo date('M j', strtotime($material['uploaded_at'])); ?>
                                            </small>
                                            <br>
                                            <span class="badge bg-secondary"><?php echo $material['file_type']; ?></span>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-cloud-upload-alt fa-2x mb-3"></i>
                                <p>No study materials uploaded yet</p>
                                <a href="upload_notes.php" class="btn btn-info btn-sm">Upload First Material</a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Right Column - Notices & Quick Actions -->
            <div class="col-lg-4">
                <!-- Recent Notices -->
                <div class="card dashboard-card mb-4 fade-in-up">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <h6 class="mb-0"><i class="fas fa-bullhorn me-2 text-warning"></i>Recent Notices</h6>
                        <a href="notices.php" class="btn btn-sm btn-outline-warning">View All</a>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($recent_notices)): ?>
                            <?php foreach ($recent_notices as $notice): ?>
                                <div class="notice-item">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <h6 class="mb-1"><?php echo htmlspecialchars($notice['title']); ?></h6>
                                            <p class="mb-1 text-muted small">
                                                <?php echo substr(htmlspecialchars($notice['content']), 0, 80); ?>...
                                            </p>
                                            <small class="text-muted">
                                                <i class="fas fa-user me-1"></i><?php echo $notice['posted_by_name']; ?>
                                            </small>
                                        </div>
                                        <div class="text-end">
                                            <small class="text-muted">
                                                <?php echo format_date($notice['created_at']); ?>
                                            </small>
                                            <?php if ($notice['is_urgent']): ?>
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
                                <p>No recent notices</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Quick Homework Card -->
<div class="card dashboard-card fade-in-up" style="background: linear-gradient(135deg, #e2e3f5 0%, #d6d8f0 100%);">
    <div class="card-header bg-white">
        <h6 class="mb-0"><i class="fas fa-tasks me-2 text-primary"></i>Quick Homework</h6>
    </div>
    <div class="card-body">
        <div class="homework-btn" data-bs-toggle="modal" data-bs-target="#homeworkModal" style="background: rgba(255, 255, 255, 0.6);">
            <i class="fas fa-tasks fa-3x mb-3 text-primary"></i>
            <h5 class="text-dark">Assign Homework</h5>
            <p class="mb-0 small opacity-75 text-dark">Click here to create and assign homework to your students</p>
        </div>
        
        <div class="mt-3">
            <div class="row text-center">
                <div class="col-4">
                    <div class="feature-item" data-bs-toggle="modal" data-bs-target="#homeworkModal" style="cursor: pointer; background: rgba(255, 255, 255, 0.6);">
                        <i class="fas fa-edit text-primary"></i>
                        <div class="small mt-1 text-dark">Create</div>
                    </div>
                </div>
                <div class="col-4">
                    <a href="upload_notes.php" class="text-decoration-none">
                        <div class="feature-item" style="background: rgba(255, 255, 255, 0.6);">
                            <i class="fas fa-file-upload text-success"></i>
                            <div class="small mt-1 text-dark">Upload</div>
                        </div>
                    </a>
                </div>
                <div class="col-4">
                    <a href="take_attendance.php" class="text-decoration-none">
                        <div class="feature-item" style="background: rgba(255, 255, 255, 0.6);">
                            <i class="fas fa-check-circle text-info"></i>
                            <div class="small mt-1 text-dark">Attendance</div>
                        </div>
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
            </div>
        </div>
    </div>
</div>

<!-- Homework Assignment Modal -->
<div class="modal fade" id="homeworkModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-tasks me-2"></i>Assign Homework
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Subject *</label>
                                <select class="form-select" name="subject_id" required>
                                    <option value="">Select Subject</option>
                                    <?php foreach($subjects as $subject): ?>
                                        <option value="<?php echo $subject['id']; ?>">
                                            <?php echo htmlspecialchars($subject['subject_name']); ?> (<?php echo $subject['subject_code']; ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Section *</label>
                                <select class="form-select" name="section_id" required>
                                    <option value="">Select Section</option>
                                    <?php foreach($sections as $section): ?>
                                        <option value="<?php echo $section['id']; ?>">
                                            <?php echo htmlspecialchars($section['section_name']); ?> (<?php echo $section['grade_level']; ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Homework Title *</label>
                        <input type="text" class="form-control" name="title" placeholder="Enter homework title" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Description *</label>
                        <textarea class="form-control" name="description" rows="4" placeholder="Enter homework instructions and requirements" required></textarea>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Due Date *</label>
                                <input type="datetime-local" class="form-control" name="due_date" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Maximum Marks</label>
                                <input type="number" class="form-control" name="max_marks" placeholder="100" min="1" max="100">
                            </div>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Additional Instructions (Optional)</label>
                        <textarea class="form-control" name="additional_instructions" rows="2" placeholder="Any special instructions for students"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="assign_homework" class="btn btn-primary">
                        <i class="fas fa-paper-plane me-1"></i>Assign Homework
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Dashboard Functionality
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

// Homework Modal Enhancement
document.addEventListener('DOMContentLoaded', function() {
    const homeworkModal = document.getElementById('homeworkModal');
    if (homeworkModal) {
        homeworkModal.addEventListener('shown.bs.modal', function() {
            // Set minimum due date to current date/time
            const now = new Date();
            const dueDateInput = homeworkModal.querySelector('input[name="due_date"]');
            dueDateInput.min = now.toISOString().slice(0, 16);
            
            // Set default due date to tomorrow same time
            const tomorrow = new Date(now);
            tomorrow.setDate(tomorrow.getDate() + 1);
            dueDateInput.value = tomorrow.toISOString().slice(0, 16);
        });
    }
});

// Form validation for homework assignment
document.querySelector('form[method="POST"]')?.addEventListener('submit', function(e) {
    const requiredFields = this.querySelectorAll('[required]');
    let valid = true;
    
    requiredFields.forEach(field => {
        if (!field.value.trim()) {
            valid = false;
            field.classList.add('is-invalid');
        } else {
            field.classList.remove('is-invalid');
        }
    });
    
    if (!valid) {
        e.preventDefault();
        showToast('Please fill in all required fields.', 'warning');
    }
});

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
</script>

<?php require_once '../includes/footer.php'; ?>