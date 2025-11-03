<?php
require_once '../config.php';
require_once '../includes/auth_check.php';

// Ensure only admin/owner can access
if (!has_role(['admin', 'owner'])) {
    redirect('../index.php');
}

$page_title = "Attendance Management - Admas Academy";

// Initialize variables
$error = '';
$success = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['take_attendance'])) {
        $date = clean_input($_POST['date']);
        $grade_level = clean_input($_POST['grade_level']);
        $section_id = clean_input($_POST['section_id']);
        $subject_id = clean_input($_POST['subject_id']);
        
        // Process attendance for each student
        if (isset($_POST['attendance'])) {
            $pdo->beginTransaction();
            try {
                foreach ($_POST['attendance'] as $student_id => $status) {
                    // Check if attendance already exists for this student, date, and subject
                    $check_stmt = $pdo->prepare("SELECT id FROM attendance WHERE student_id = ? AND date = ? AND subject_id = ?");
                    $check_stmt->execute([$student_id, $date, $subject_id]);
                    
                    if ($check_stmt->fetch()) {
                        // Update existing record
                        $stmt = $pdo->prepare("UPDATE attendance SET status = ?, remarks = ?, recorded_by = ? WHERE student_id = ? AND date = ? AND subject_id = ?");
                        $remarks = clean_input($_POST['remarks'][$student_id] ?? '');
                        $stmt->execute([$status, $remarks, $_SESSION['user_id'], $student_id, $date, $subject_id]);
                    } else {
                        // Insert new record
                        $stmt = $pdo->prepare("INSERT INTO attendance (student_id, subject_id, date, status, remarks, recorded_by) VALUES (?, ?, ?, ?, ?, ?)");
                        $remarks = clean_input($_POST['remarks'][$student_id] ?? '');
                        $stmt->execute([$student_id, $subject_id, $date, $status, $remarks, $_SESSION['user_id']]);
                    }
                }
                $pdo->commit();
                $success = "Attendance recorded successfully for " . count($_POST['attendance']) . " students!";
            } catch(PDOException $e) {
                $pdo->rollBack();
                $error = "Error recording attendance: " . $e->getMessage();
            }
        } else {
            $error = "No students selected for attendance!";
        }
    }
    
    if (isset($_POST['bulk_attendance'])) {
        $date = clean_input($_POST['bulk_date']);
        $grade_level = clean_input($_POST['bulk_grade_level']);
        $section_id = clean_input($_POST['bulk_section_id']);
        $bulk_status = clean_input($_POST['bulk_status']);
        
        try {
            // Get students in the selected section
            $students_stmt = $pdo->prepare("SELECT id FROM students WHERE grade_level = ? AND section_id = ?");
            $students_stmt->execute([$grade_level, $section_id]);
            $students = $students_stmt->fetchAll(PDO::FETCH_COLUMN);
            
            if (empty($students)) {
                $error = "No students found in the selected section!";
            } else {
                $pdo->beginTransaction();
                $updated_count = 0;
                
                foreach ($students as $student_id) {
                    // Update or insert attendance for all subjects for this student on this date
                    $subjects_stmt = $pdo->prepare("
                        SELECT ss.subject_id 
                        FROM section_subjects ss 
                        WHERE ss.section_id = ?
                    ");
                    $subjects_stmt->execute([$section_id]);
                    $subjects = $subjects_stmt->fetchAll(PDO::FETCH_COLUMN);
                    
                    foreach ($subjects as $subject_id) {
                        $check_stmt = $pdo->prepare("SELECT id FROM attendance WHERE student_id = ? AND date = ? AND subject_id = ?");
                        $check_stmt->execute([$student_id, $date, $subject_id]);
                        
                        if ($check_stmt->fetch()) {
                            $stmt = $pdo->prepare("UPDATE attendance SET status = ?, recorded_by = ? WHERE student_id = ? AND date = ? AND subject_id = ?");
                            $stmt->execute([$bulk_status, $_SESSION['user_id'], $student_id, $date, $subject_id]);
                        } else {
                            $stmt = $pdo->prepare("INSERT INTO attendance (student_id, subject_id, date, status, recorded_by) VALUES (?, ?, ?, ?, ?)");
                            $stmt->execute([$student_id, $subject_id, $date, $bulk_status, $_SESSION['user_id']]);
                        }
                        $updated_count++;
                    }
                }
                
                $pdo->commit();
                $success = "Bulk attendance updated successfully! Marked $updated_count records as " . ucfirst($bulk_status);
            }
        } catch(PDOException $e) {
            $pdo->rollBack();
            $error = "Error updating bulk attendance: " . $e->getMessage();
        }
    }
}

// Get filter parameters
$date_filter = $_GET['date'] ?? date('Y-m-d');
$grade_filter = $_GET['grade'] ?? '';
$section_filter = $_GET['section'] ?? '';
$subject_filter = $_GET['subject'] ?? '';

// Build query for fetching attendance data
$query = "SELECT a.*, 
          s.student_id, u.full_name as student_name, s.grade_level,
          sec.section_name,
          sub.subject_name, sub.subject_code,
          u_teacher.full_name as teacher_name
          FROM attendance a
          JOIN students s ON a.student_id = s.id
          JOIN users u ON s.user_id = u.id
          LEFT JOIN sections sec ON s.section_id = sec.id
          JOIN subjects sub ON a.subject_id = sub.id
          LEFT JOIN teachers t ON sub.teacher_id = t.id
          LEFT JOIN users u_teacher ON t.user_id = u_teacher.id
          WHERE 1=1";

$params = [];

if (!empty($date_filter)) {
    $query .= " AND a.date = ?";
    $params[] = $date_filter;
}

if (!empty($grade_filter)) {
    $query .= " AND s.grade_level = ?";
    $params[] = $grade_filter;
}

if (!empty($section_filter)) {
    $query .= " AND s.section_id = ?";
    $params[] = $section_filter;
}

if (!empty($subject_filter)) {
    $query .= " AND a.subject_id = ?";
    $params[] = $subject_filter;
}

$query .= " ORDER BY a.date DESC, s.grade_level, u.full_name";

// Fetch attendance data
try {
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $attendance_data = $stmt->fetchAll();
} catch(PDOException $e) {
    $error = "Error fetching attendance data: " . $e->getMessage();
    $attendance_data = [];
}

// Get sections, grades, and subjects for dropdowns
try {
    $sections = $pdo->query("SELECT id, section_name, grade_level FROM sections WHERE status = 'Active' ORDER BY grade_level, section_name")->fetchAll();
    $grades = $pdo->query("SELECT DISTINCT grade_level FROM students WHERE grade_level IS NOT NULL ORDER BY grade_level")->fetchAll(PDO::FETCH_COLUMN);
    $subjects = $pdo->query("SELECT id, subject_name, subject_code, grade_level FROM subjects ORDER BY grade_level, subject_name")->fetchAll();
} catch(PDOException $e) {
    $sections = $grades = $subjects = [];
}

// Get attendance statistics
try {
    $total_records = $pdo->query("SELECT COUNT(*) FROM attendance")->fetchColumn();
    $today_records = $pdo->query("SELECT COUNT(*) FROM attendance WHERE date = CURDATE()")->fetchColumn();
    
    // Today's attendance summary
    $today_summary = $pdo->query("
        SELECT status, COUNT(*) as count 
        FROM attendance 
        WHERE date = CURDATE() 
        GROUP BY status
    ")->fetchAll(PDO::FETCH_KEY_PAIR);
    
    // Monthly attendance trend
    $monthly_trend = $pdo->query("
        SELECT DATE_FORMAT(date, '%Y-%m') as month, 
               COUNT(*) as total,
               SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) as present,
               ROUND((SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) * 100.0 / COUNT(*)), 1) as percentage
        FROM attendance 
        WHERE date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
        GROUP BY DATE_FORMAT(date, '%Y-%m')
        ORDER BY month DESC
        LIMIT 6
    ")->fetchAll();
    
    // Grade-wise attendance
    $grade_attendance = $pdo->query("
        SELECT s.grade_level,
               COUNT(*) as total,
               SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) as present,
               ROUND((SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) * 100.0 / COUNT(*)), 1) as percentage
        FROM attendance a
        JOIN students s ON a.student_id = s.id
        WHERE a.date = CURDATE()
        GROUP BY s.grade_level
        ORDER BY s.grade_level
    ")->fetchAll();

} catch(PDOException $e) {
    $total_records = $today_records = 0;
    $today_summary = $monthly_trend = $grade_attendance = [];
}

require_once '../includes/header.php';
?>

<style>
.attendance-card {
    border: none;
    border-radius: 15px;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
    transition: all 0.3s ease;
    border-left: 4px solid transparent;
}

.attendance-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
}

.header-card {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border-radius: 15px;
}

.filter-card {
    background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
    color: white;
    border: none;
    border-radius: 15px;
}

.stat-card {
    border: none;
    border-radius: 12px;
    transition: all 0.3s ease;
}

.stat-card:hover {
    transform: translateY(-3px);
}

.glass-effect {
    background: rgba(255, 255, 255, 0.1);
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.2);
}

.attendance-record {
    border: none;
    border-radius: 10px;
    margin-bottom: 15px;
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
}

.attendance-record::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    width: 4px;
    height: 100%;
}

.attendance-record:hover {
    transform: translateX(5px);
}

.attendance-present::before { background: #27ae60; }
.attendance-absent::before { background: #e74c3c; }
.attendance-late::before { background: #f39c12; }

.status-badge {
    border-radius: 20px;
    padding: 6px 12px;
    font-size: 0.75rem;
    font-weight: 600;
}

.badge-present { background: #d4edda; color: #155724; }
.badge-absent { background: #f8d7da; color: #721c24; }
.badge-late { background: #fff3cd; color: #856404; }

.attendance-form-card {
    background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
    color: white;
    border: none;
    border-radius: 15px;
}

.student-attendance-item {
    border: none;
    border-radius: 10px;
    margin-bottom: 10px;
    transition: all 0.3s ease;
}

.student-attendance-item:hover {
    background-color: #f8f9fa;
}

.attendance-radio {
    transform: scale(1.2);
}

.progress-sm {
    height: 8px;
}

.chart-container {
    background: white;
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 20px;
}

.empty-state {
    text-align: center;
    padding: 40px 20px;
    color: #6c757d;
}

/* Animation for new entries */
@keyframes fadeInUp {
    from {
        opacity: 0;
        transform: translateY(20px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.fade-in-up {
    animation: fadeInUp 0.5s ease;
}

/* Responsive adjustments */
@media (max-width: 768px) {
    .attendance-record {
        margin-bottom: 10px;
    }
    
    .student-attendance-item {
        margin-bottom: 8px;
    }
}

/* Custom radio buttons */
.form-check-input:checked {
    background-color: #28a745;
    border-color: #28a745;
}

.form-check-input[value="Absent"]:checked {
    background-color: #dc3545;
    border-color: #dc3545;
}

.form-check-input[value="Late"]:checked {
    background-color: #ffc107;
    border-color: #ffc107;
}
</style>

<div class="row">
    <!-- Header Section -->
    <div class="col-12 mb-4">
        <div class="card header-card">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h3 class="card-title text-white mb-2">📊 Attendance Management</h3>
                        <p class="card-text text-white opacity-75 mb-0">
                            Track and manage student attendance across all classes
                        </p>
                        <small class="text-white opacity-75">
                            <i class="fas fa-calendar me-1"></i>
                            <?php echo date('l, F j, Y'); ?> | 
                            <i class="fas fa-clock me-1"></i>
                            <span class="clock-display"></span>
                        </small>
                    </div>
                    <div class="col-md-4 text-end">
                        <div class="row text-center">
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0 text-white"><?php echo $total_records; ?></h4>
                                    <small class="text-white">Total</small>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0 text-white"><?php echo $today_records; ?></h4>
                                    <small class="text-white">Today</small>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0 text-white"><?php echo $today_summary['Present'] ?? 0; ?></h4>
                                    <small class="text-white">Present</small>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0 text-white"><?php echo ($today_summary['Absent'] ?? 0) + ($today_summary['Late'] ?? 0); ?></h4>
                                    <small class="text-white">Absent/Late</small>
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
    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card stat-card border-left-primary shadow h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-grow-1">
                        <h6 class="card-title text-muted mb-2">Total Records</h6>
                        <h3 class="mb-0 text-primary"><?php echo $total_records; ?></h3>
                        <small class="text-muted">All attendance entries</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-database fa-2x text-primary opacity-25"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card stat-card border-left-success shadow h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-grow-1">
                        <h6 class="card-title text-muted mb-2">Today's Records</h6>
                        <h3 class="mb-0 text-success"><?php echo $today_records; ?></h3>
                        <small class="text-muted">Attendance for today</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-calendar-day fa-2x text-success opacity-25"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card stat-card border-left-info shadow h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-grow-1">
                        <h6 class="card-title text-muted mb-2">Present Today</h6>
                        <h3 class="mb-0 text-info"><?php echo $today_summary['Present'] ?? 0; ?></h3>
                        <small class="text-muted">Students present</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-user-check fa-2x text-info opacity-25"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card stat-card border-left-warning shadow h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-grow-1">
                        <h6 class="card-title text-muted mb-2">Absent/Late</h6>
                        <h3 class="mb-0 text-warning"><?php echo ($today_summary['Absent'] ?? 0) + ($today_summary['Late'] ?? 0); ?></h3>
                        <small class="text-muted">Students absent or late</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-user-times fa-2x text-warning opacity-25"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Attendance Summary Charts -->
<div class="row mb-4">
    <div class="col-md-6">
        <div class="card attendance-card">
            <div class="card-header bg-white">
                <h6 class="mb-0"><i class="fas fa-chart-line me-2 text-primary"></i>Monthly Attendance Trend</h6>
            </div>
            <div class="card-body">
                <?php if (empty($monthly_trend)): ?>
                    <p class="text-muted text-center">No attendance data available</p>
                <?php else: ?>
                    <?php foreach ($monthly_trend as $trend): ?>
                        <div class="mb-3">
                            <div class="d-flex justify-content-between mb-1">
                                <span class="text-muted"><?php echo date('M Y', strtotime($trend['month'] . '-01')); ?></span>
                                <span class="fw-bold"><?php echo $trend['present']; ?>/<?php echo $trend['total']; ?> (<?php echo $trend['percentage']; ?>%)</span>
                            </div>
                            <div class="progress progress-sm">
                                <div class="progress-bar bg-success" style="width: <?php echo $trend['percentage']; ?>%"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card attendance-card">
            <div class="card-header bg-white">
                <h6 class="mb-0"><i class="fas fa-chart-bar me-2 text-success"></i>Today's Grade-wise Attendance</h6>
            </div>
            <div class="card-body">
                <?php if (empty($grade_attendance)): ?>
                    <p class="text-muted text-center">No attendance data for today</p>
                <?php else: ?>
                    <?php foreach ($grade_attendance as $grade): ?>
                        <div class="mb-3">
                            <div class="d-flex justify-content-between mb-1">
                                <span class="text-muted">Grade <?php echo $grade['grade_level']; ?></span>
                                <span class="fw-bold"><?php echo $grade['present']; ?>/<?php echo $grade['total']; ?> (<?php echo $grade['percentage']; ?>%)</span>
                            </div>
                            <div class="progress progress-sm">
                                <div class="progress-bar bg-info" style="width: <?php echo $grade['percentage']; ?>%"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Quick Actions -->
<div class="row mb-4">
    <div class="col-md-6">
        <div class="card attendance-form-card">
            <div class="card-body">
                <h6 class="card-title text-white mb-3"><i class="fas fa-edit me-2"></i>Take Attendance</h6>
                <button class="btn btn-light w-100 mb-2" data-bs-toggle="modal" data-bs-target="#takeAttendanceModal">
                    <i class="fas fa-clipboard-check me-1"></i>Mark Attendance by Subject
                </button>
                <button class="btn btn-outline-light w-100" data-bs-toggle="modal" data-bs-target="#bulkAttendanceModal">
                    <i class="fas fa-users me-1"></i>Bulk Attendance Update
                </button>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card filter-card">
            <div class="card-body">
                <h6 class="card-title text-white mb-3"><i class="fas fa-filter me-2"></i>Filter Attendance Records</h6>
                <form method="GET" class="row g-2">
                    <div class="col-md-6">
                        <input type="date" class="form-control" name="date" value="<?php echo htmlspecialchars($date_filter); ?>">
                    </div>
                    <div class="col-md-6">
                        <select class="form-select" name="grade">
                            <option value="">All Grades</option>
                            <?php foreach ($grades as $grade): ?>
                                <option value="<?php echo $grade; ?>" <?php echo $grade_filter === $grade ? 'selected' : ''; ?>>
                                    <?php echo $grade; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <select class="form-select" name="section">
                            <option value="">All Sections</option>
                            <?php foreach ($sections as $section): ?>
                                <option value="<?php echo $section['id']; ?>" <?php echo $section_filter == $section['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($section['section_name']); ?> (<?php echo $section['grade_level']; ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <select class="form-select" name="subject">
                            <option value="">All Subjects</option>
                            <?php foreach ($subjects as $subject): ?>
                                <option value="<?php echo $subject['id']; ?>" <?php echo $subject_filter == $subject['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($subject['subject_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12">
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-light btn-sm w-100">
                                <i class="fas fa-search me-1"></i>Apply Filters
                            </button>
                            <a href="attendance.php" class="btn btn-outline-light btn-sm">
                                <i class="fas fa-times me-1"></i>Clear
                            </a>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Attendance Records -->
<div class="row">
    <div class="col-12">
        <div class="card attendance-card">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h6 class="mb-0">
                    <i class="fas fa-list me-2 text-primary"></i>Attendance Records
                    <span class="badge bg-primary ms-2"><?php echo count($attendance_data); ?> records</span>
                </h6>
                <div class="d-flex gap-2">
                    <button class="btn btn-sm btn-outline-primary">
                        <i class="fas fa-download me-1"></i>Export
                    </button>
                    <button class="btn btn-sm btn-outline-success">
                        <i class="fas fa-print me-1"></i>Print
                    </button>
                </div>
            </div>
            <div class="card-body">
                <?php if (empty($attendance_data)): ?>
                    <div class="empty-state">
                        <i class="fas fa-clipboard-list fa-4x text-muted mb-3"></i>
                        <h5 class="text-muted">No Attendance Records Found</h5>
                        <p class="text-muted mb-4">Start by taking attendance for today's classes.</p>
                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#takeAttendanceModal">
                            <i class="fas fa-clipboard-check me-2"></i>Take First Attendance
                        </button>
                    </div>
                <?php else: ?>
                    <div class="row">
                        <?php foreach ($attendance_data as $record): 
                            $status_class = 'attendance-' . strtolower($record['status']);
                            $badge_class = 'badge-' . strtolower($record['status']);
                        ?>
                        <div class="col-lg-6 col-md-6 mb-3">
                            <div class="card attendance-record <?php echo $status_class; ?> fade-in-up">
                                <div class="card-body p-3">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <div>
                                            <h6 class="card-title mb-1"><?php echo htmlspecialchars($record['student_name']); ?></h6>
                                            <p class="text-muted small mb-1">
                                                <?php echo $record['grade_level']; ?> • 
                                                <?php echo $record['section_name'] ?? 'No Section'; ?>
                                            </p>
                                        </div>
                                        <span class="status-badge <?php echo $badge_class; ?>">
                                            <?php echo $record['status']; ?>
                                        </span>
                                    </div>
                                    
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div>
                                            <p class="mb-1 small">
                                                <strong><?php echo htmlspecialchars($record['subject_name']); ?></strong>
                                                <br>
                                                <small class="text-muted">
                                                    <?php echo date('M j, Y', strtotime($record['date'])); ?> • 
                                                    <?php echo $record['teacher_name'] ?? 'No Teacher'; ?>
                                                </small>
                                            </p>
                                        </div>
                                        <div class="text-end">
                                            <?php if ($record['remarks']): ?>
                                                <small class="text-muted" title="<?php echo htmlspecialchars($record['remarks']); ?>">
                                                    <i class="fas fa-comment"></i>
                                                </small>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    
                                    <?php if ($record['remarks']): ?>
                                        <div class="mt-2">
                                            <small class="text-muted">
                                                <i class="fas fa-sticky-note me-1"></i>
                                                <?php echo htmlspecialchars($record['remarks']); ?>
                                            </small>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Take Attendance Modal -->
<div class="modal fade" id="takeAttendanceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <form method="POST" id="attendanceForm">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-clipboard-check me-2"></i>Take Attendance
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row mb-4">
                        <div class="col-md-3">
                            <div class="mb-3">
                                <label class="form-label">Date *</label>
                                <input type="date" class="form-control" name="date" value="<?php echo date('Y-m-d'); ?>" required>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="mb-3">
                                <label class="form-label">Grade Level *</label>
                                <select class="form-select" name="grade_level" id="gradeLevelSelect" required>
                                    <option value="">Select Grade</option>
                                    <?php foreach($grades as $grade): ?>
                                        <option value="<?php echo $grade; ?>"><?php echo $grade; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="mb-3">
                                <label class="form-label">Section *</label>
                                <select class="form-select" name="section_id" id="sectionSelect" required>
                                    <option value="">Select Section</option>
                                    <?php foreach($sections as $section): ?>
                                        <option value="<?php echo $section['id']; ?>" data-grade="<?php echo $section['grade_level']; ?>">
                                            <?php echo htmlspecialchars($section['section_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="mb-3">
                                <label class="form-label">Subject *</label>
                                <select class="form-select" name="subject_id" id="subjectSelect" required>
                                    <option value="">Select Subject</option>
                                    <?php foreach($subjects as $subject): ?>
                                        <option value="<?php echo $subject['id']; ?>" data-grade="<?php echo $subject['grade_level']; ?>">
                                            <?php echo htmlspecialchars($subject['subject_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div id="studentsContainer" style="display: none;">
                        <h6 class="mb-3">Mark Attendance for Students:</h6>
                        <div id="studentsList" class="mb-4">
                            <!-- Students will be loaded here dynamically -->
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="take_attendance" class="btn btn-primary" id="submitAttendance" disabled>
                        <i class="fas fa-save me-1"></i>Save Attendance
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Bulk Attendance Modal -->
<div class="modal fade" id="bulkAttendanceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header bg-warning text-dark">
                    <h5 class="modal-title">
                        <i class="fas fa-users me-2"></i>Bulk Attendance Update
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Date *</label>
                        <input type="date" class="form-control" name="bulk_date" value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Grade Level *</label>
                        <select class="form-select" name="bulk_grade_level" required>
                            <option value="">Select Grade</option>
                            <?php foreach($grades as $grade): ?>
                                <option value="<?php echo $grade; ?>"><?php echo $grade; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Section *</label>
                        <select class="form-select" name="bulk_section_id" required>
                            <option value="">Select Section</option>
                            <?php foreach($sections as $section): ?>
                                <option value="<?php echo $section['id']; ?>">
                                    <?php echo htmlspecialchars($section['section_name']); ?> (<?php echo $section['grade_level']; ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Status for All Students *</label>
                        <select class="form-select" name="bulk_status" required>
                            <option value="Present">Present</option>
                            <option value="Absent">Absent</option>
                            <option value="Late">Late</option>
                        </select>
                    </div>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        This will update attendance for all students in the selected section for all their subjects on the specified date.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="bulk_attendance" class="btn btn-warning">Update Bulk Attendance</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Enhanced Attendance Management Functionality
document.addEventListener('DOMContentLoaded', function() {
    // Auto-refresh every 5 minutes
    setTimeout(() => {
        window.location.reload();
    }, 300000);

    // Real-time clock update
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
    setInterval(updateClock, 1000);
    updateClock();

    // Add animation to attendance records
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

    // Observe all attendance records
    document.querySelectorAll('.attendance-record').forEach(record => {
        record.style.opacity = '0';
        record.style.transform = 'translateY(20px)';
        record.style.transition = 'all 0.6s ease';
        observer.observe(record);
    });

    // Filter sections and subjects based on grade level
    document.getElementById('gradeLevelSelect')?.addEventListener('change', function() {
        const selectedGrade = this.value;
        
        // Filter sections
        const sectionSelect = document.getElementById('sectionSelect');
        Array.from(sectionSelect.options).forEach(option => {
            if (option.value === '') return;
            option.style.display = option.getAttribute('data-grade') === selectedGrade ? '' : 'none';
        });
        sectionSelect.value = '';
        
        // Filter subjects
        const subjectSelect = document.getElementById('subjectSelect');
        Array.from(subjectSelect.options).forEach(option => {
            if (option.value === '') return;
            option.style.display = option.getAttribute('data-grade') === selectedGrade ? '' : 'none';
        });
        subjectSelect.value = '';
        
        document.getElementById('studentsContainer').style.display = 'none';
        document.getElementById('submitAttendance').disabled = true;
    });

    // Load students when section and subject are selected
    document.getElementById('sectionSelect')?.addEventListener('change', loadStudents);
    document.getElementById('subjectSelect')?.addEventListener('change', loadStudents);

    // Auto-submit filters on change
    document.querySelectorAll('select[name="grade"], select[name="section"], select[name="subject"]').forEach(select => {
        select.addEventListener('change', function() {
            this.form.submit();
        });
    });
});

// Load students for attendance
function loadStudents() {
    const sectionId = document.getElementById('sectionSelect').value;
    const subjectId = document.getElementById('subjectSelect').value;
    const date = document.querySelector('input[name="date"]').value;
    
    if (sectionId && subjectId && date) {
        // Show loading state
        const studentsList = document.getElementById('studentsList');
        studentsList.innerHTML = `
            <div class="text-center py-4">
                <div class="spinner-border text-primary" role="status">
                    <span class="visually-hidden">Loading...</span>
                </div>
                <p class="mt-2 text-muted">Loading students...</p>
            </div>
        `;
        
        document.getElementById('studentsContainer').style.display = 'block';
        
        // Fetch students via AJAX
        fetch(`../api/get_students.php?section_id=${sectionId}&subject_id=${subjectId}&date=${date}`)
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    displayStudents(data.students, data.existing_attendance);
                    document.getElementById('submitAttendance').disabled = false;
                } else {
                    showToast('Error loading students: ' + data.message, 'error');
                    document.getElementById('studentsContainer').style.display = 'none';
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showToast('Error loading students. Please try again.', 'error');
                document.getElementById('studentsContainer').style.display = 'none';
            });
    } else {
        document.getElementById('studentsContainer').style.display = 'none';
        document.getElementById('submitAttendance').disabled = true;
    }
}

// Display students in the attendance form
function displayStudents(students, existingAttendance) {
    const studentsList = document.getElementById('studentsList');
    
    if (students.length === 0) {
        studentsList.innerHTML = `
            <div class="empty-state">
                <i class="fas fa-user-times fa-3x text-muted mb-3"></i>
                <p class="text-muted">No students found in this section.</p>
            </div>
        `;
        return;
    }
    
    let html = '';
    students.forEach(student => {
        const existingRecord = existingAttendance.find(record => record.student_id == student.id);
        const defaultStatus = existingRecord ? existingRecord.status : 'Present';
        const defaultRemarks = existingRecord ? existingRecord.remarks : '';
        
        html += `
            <div class="card student-attendance-item fade-in-up">
                <div class="card-body">
                    <div class="row align-items-center">
                        <div class="col-md-4">
                            <div class="d-flex align-items-center">
                                <img src="../assets/images/default-avatar.png" alt="Avatar" class="rounded-circle me-3" width="40" height="40">
                                <div>
                                    <h6 class="mb-1">${student.full_name}</h6>
                                    <small class="text-muted">${student.student_id}</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-5">
                            <div class="btn-group btn-group-sm w-100" role="group">
                                <input type="radio" class="btn-check attendance-radio" name="attendance[${student.id}]" id="present_${student.id}" value="Present" ${defaultStatus === 'Present' ? 'checked' : ''}>
                                <label class="btn btn-outline-success" for="present_${student.id}">Present</label>
                                
                                <input type="radio" class="btn-check attendance-radio" name="attendance[${student.id}]" id="absent_${student.id}" value="Absent" ${defaultStatus === 'Absent' ? 'checked' : ''}>
                                <label class="btn btn-outline-danger" for="absent_${student.id}">Absent</label>
                                
                                <input type="radio" class="btn-check attendance-radio" name="attendance[${student.id}]" id="late_${student.id}" value="Late" ${defaultStatus === 'Late' ? 'checked' : ''}>
                                <label class="btn btn-outline-warning" for="late_${student.id}">Late</label>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <input type="text" class="form-control form-control-sm" name="remarks[${student.id}]" placeholder="Remarks" value="${defaultRemarks}">
                        </div>
                    </div>
                </div>
            </div>
        `;
    });
    
    studentsList.innerHTML = html;
    
    // Add animation to new student items
    const studentItems = studentsList.querySelectorAll('.student-attendance-item');
    studentItems.forEach((item, index) => {
        item.style.animationDelay = `${index * 0.1}s`;
    });
}

// Quick select all functionality
function selectAll(status) {
    const radioButtons = document.querySelectorAll('input[type="radio"]');
    radioButtons.forEach(radio => {
        if (radio.value === status) {
            radio.checked = true;
        }
    });
}

// Form validation
document.querySelectorAll('form').forEach(form => {
    form.addEventListener('submit', function(e) {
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
});

// Toast notification function
function showToast(message, type = 'info') {
    const toast = document.createElement('div');
    toast.className = `alert alert-${type} alert-dismissible fade show position-fixed`;
    toast.style.cssText = 'top: 20px; right: 20px; z-index: 1050; min-width: 300px;';
    toast.innerHTML = `
        ${message}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    `;
    document.body.appendChild(toast);
    
    setTimeout(() => {
        toast.remove();
    }, 5000);
}

// Auto-set today's date
document.querySelector('input[type="date"]')?.value = new Date().toISOString().split('T')[0];
</script>

<?php require_once '../includes/footer.php'; ?>