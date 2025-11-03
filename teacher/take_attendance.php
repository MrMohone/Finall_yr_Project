<?php
require_once '../config.php';
require_once '../includes/auth_check.php';

// Ensure only teachers can access
if (!has_role(['teacher'])) {
    redirect('../index.php');
}

$page_title = "Take Attendance - Admas Academy";

// Initialize variables
$error = '';
$success = '';
$attendance_data = [];

// Get teacher information
$teacher_id = $_SESSION['user_id'];
try {
    $teacher_stmt = $pdo->prepare("SELECT t.id, u.full_name, t.department FROM teachers t JOIN users u ON t.user_id = u.id WHERE t.user_id = ?");
    $teacher_stmt->execute([$teacher_id]);
    $teacher = $teacher_stmt->fetch();
    
    if (!$teacher) {
        $error = "Teacher profile not found!";
    }
} catch(PDOException $e) {
    $error = "Error loading teacher information: " . $e->getMessage();
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['take_attendance'])) {
        $subject_id = clean_input($_POST['subject_id']);
        $date = clean_input($_POST['date']);
        
        // Get attendance records from POST
        $attendance_records = [];
        foreach ($_POST as $key => $value) {
            if (strpos($key, 'attendance_') === 0) {
                $student_id = substr($key, 11); // Remove 'attendance_' prefix
                $attendance_records[$student_id] = $value;
            }
        }
        
        if (empty($attendance_records)) {
            $error = "No attendance records to save! Please mark attendance for at least one student.";
        } else {
            try {
                $pdo->beginTransaction();
                
                $saved_count = 0;
                $errors = [];
                
                foreach ($attendance_records as $student_id => $status) {
                    // Validate inputs
                    if (empty($student_id) || empty($status)) {
                        $errors[] = "Invalid record for student ID: $student_id";
                        continue;
                    }
                    
                    // Check if attendance already exists
                    $check_stmt = $pdo->prepare("SELECT id FROM attendance WHERE student_id = ? AND subject_id = ? AND date = ?");
                    $check_stmt->execute([$student_id, $subject_id, $date]);
                    $existing_record = $check_stmt->fetch();
                    
                    if ($existing_record) {
                        // Update existing record
                        $update_stmt = $pdo->prepare("UPDATE attendance SET status = ?, recorded_by = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
                        $result = $update_stmt->execute([$status, $teacher['id'], $existing_record['id']]);
                    } else {
                        // Insert new record
                        $insert_stmt = $pdo->prepare("INSERT INTO attendance (student_id, subject_id, date, status, recorded_by) VALUES (?, ?, ?, ?, ?)");
                        $result = $insert_stmt->execute([$student_id, $subject_id, $date, $status, $teacher['id']]);
                    }
                    
                    if ($result) {
                        $saved_count++;
                    } else {
                        $errors[] = "Failed to save attendance for student $student_id";
                    }
                }
                
                $pdo->commit();
                
                if ($saved_count > 0) {
                    $success = "Attendance saved successfully for $saved_count students!";
                    if (!empty($errors)) {
                        $error = "Some errors occurred: " . implode(', ', $errors);
                    }
                } else {
                    $error = "No attendance records were saved. Please try again.";
                }
                
            } catch(PDOException $e) {
                $pdo->rollBack();
                $error = "Error recording attendance: " . $e->getMessage();
            }
        }
    }
    
    if (isset($_POST['bulk_attendance'])) {
        $subject_id = clean_input($_POST['subject_id']);
        $date = clean_input($_POST['date']);
        $bulk_status = clean_input($_POST['bulk_status']);
        
        try {
            // Get all students for this subject
            $students_stmt = $pdo->prepare("
                SELECT s.id 
                FROM students s 
                JOIN section_subjects ss ON s.section_id = ss.section_id 
                WHERE ss.subject_id = ? AND ss.teacher_id = ?
            ");
            $students_stmt->execute([$subject_id, $teacher['id']]);
            $student_ids = $students_stmt->fetchAll(PDO::FETCH_COLUMN);
            
            $pdo->beginTransaction();
            $processed_count = 0;
            
            foreach ($student_ids as $student_id) {
                // Check if record exists
                $check_stmt = $pdo->prepare("SELECT id FROM attendance WHERE student_id = ? AND subject_id = ? AND date = ?");
                $check_stmt->execute([$student_id, $subject_id, $date]);
                $existing_record = $check_stmt->fetch();
                
                if ($existing_record) {
                    $update_stmt = $pdo->prepare("UPDATE attendance SET status = ?, recorded_by = ? WHERE id = ?");
                    $update_stmt->execute([$bulk_status, $teacher['id'], $existing_record['id']]);
                } else {
                    $insert_stmt = $pdo->prepare("INSERT INTO attendance (student_id, subject_id, date, status, recorded_by) VALUES (?, ?, ?, ?, ?)");
                    $insert_stmt->execute([$student_id, $subject_id, $date, $bulk_status, $teacher['id']]);
                }
                $processed_count++;
            }
            
            $pdo->commit();
            $success = "Bulk attendance recorded successfully for $processed_count students!";
            
        } catch(PDOException $e) {
            $pdo->rollBack();
            $error = "Error recording bulk attendance: " . $e->getMessage();
        }
    }
}

// Get filter parameters
$subject_filter = $_GET['subject'] ?? '';
$date_filter = $_GET['date'] ?? date('Y-m-d');
$grade_filter = $_GET['grade'] ?? '';
$section_filter = $_GET['section'] ?? '';
$status_filter = $_GET['status'] ?? '';

// Get subjects taught by this teacher
try {
    $subjects_stmt = $pdo->prepare("
        SELECT DISTINCT s.id, s.subject_name, s.subject_code, s.grade_level 
        FROM subjects s 
        JOIN section_subjects ss ON s.id = ss.subject_id 
        WHERE ss.teacher_id = ? 
        ORDER BY s.grade_level, s.subject_name
    ");
    $subjects_stmt->execute([$teacher['id']]);
    $teacher_subjects = $subjects_stmt->fetchAll();
} catch(PDOException $e) {
    $error = "Error loading subjects: " . $e->getMessage();
    $teacher_subjects = [];
}

// Get available grades and sections for filter dropdowns
try {
    // Get unique grades from teacher's subjects
    $grades_stmt = $pdo->prepare("
        SELECT DISTINCT s.grade_level 
        FROM subjects s 
        JOIN section_subjects ss ON s.id = ss.subject_id 
        WHERE ss.teacher_id = ? 
        ORDER BY s.grade_level
    ");
    $grades_stmt->execute([$teacher['id']]);
    $available_grades = $grades_stmt->fetchAll(PDO::FETCH_COLUMN);
    
    // Get ALL sections for the teacher (not just based on grade)
    $sections_stmt = $pdo->prepare("
        SELECT DISTINCT sec.id, sec.section_name, sec.grade_level 
        FROM sections sec 
        JOIN section_subjects ss ON sec.id = ss.section_id 
        WHERE ss.teacher_id = ? 
        ORDER BY sec.grade_level, sec.section_name
    ");
    $sections_stmt->execute([$teacher['id']]);
    $all_sections = $sections_stmt->fetchAll();
    
    // Filter sections based on selected grade
    $available_sections = [];
    if (!empty($grade_filter)) {
        foreach ($all_sections as $section) {
            if ($section['grade_level'] === $grade_filter) {
                $available_sections[] = $section;
            }
        }
    } else {
        $available_sections = $all_sections;
    }
    
} catch(PDOException $e) {
    $available_grades = [];
    $available_sections = [];
    $all_sections = [];
}

// Get students for selected subject and date with filters
if (!empty($subject_filter) && !empty($date_filter)) {
    try {
        $query = "
            SELECT s.id, s.student_id, u.full_name, 
                   a.status as attendance_status, a.remarks,
                   sec.section_name, s.grade_level, s.section_id
            FROM students s 
            JOIN users u ON s.user_id = u.id 
            JOIN sections sec ON s.section_id = sec.id 
            JOIN section_subjects ss ON sec.id = ss.section_id 
            LEFT JOIN attendance a ON s.id = a.student_id AND a.subject_id = ? AND a.date = ?
            WHERE ss.subject_id = ? AND ss.teacher_id = ?
        ";
        
        $params = [$subject_filter, $date_filter, $subject_filter, $teacher['id']];
        
        // Add grade filter
        if (!empty($grade_filter)) {
            $query .= " AND s.grade_level = ?";
            $params[] = $grade_filter;
        }
        
        // Add section filter
        if (!empty($section_filter)) {
            $query .= " AND s.section_id = ?";
            $params[] = $section_filter;
        }
        
        $query .= " ORDER BY u.full_name";
        
        $students_stmt = $pdo->prepare($query);
        $students_stmt->execute($params);
        $students = $students_stmt->fetchAll();
        
        // Apply status filter in PHP for better performance
        if (!empty($status_filter)) {
            $filtered_students = [];
            foreach ($students as $student) {
                $current_status = $student['attendance_status'] ?? '';
                if ($status_filter === 'Not Set' && empty($current_status)) {
                    $filtered_students[] = $student;
                } elseif ($current_status === $status_filter) {
                    $filtered_students[] = $student;
                }
            }
            $students = $filtered_students;
        }
        
    } catch(PDOException $e) {
        $error = "Error loading students: " . $e->getMessage();
        $students = [];
    }
} else {
    $students = [];
}

// Get attendance statistics
try {
    $today = date('Y-m-d');
    
    // Today's attendance summary
    $today_stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total_students,
            SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) as present,
            SUM(CASE WHEN a.status = 'Absent' THEN 1 ELSE 0 END) as absent,
            SUM(CASE WHEN a.status = 'Late' THEN 1 ELSE 0 END) as late
        FROM students s 
        JOIN section_subjects ss ON s.section_id = ss.section_id 
        LEFT JOIN attendance a ON s.id = a.student_id AND a.date = ? AND a.subject_id = ss.subject_id
        WHERE ss.teacher_id = ?
    ");
    $today_stmt->execute([$today, $teacher['id']]);
    $today_stats = $today_stmt->fetch();
    
    // Monthly attendance rate
    $month_start = date('Y-m-01');
    $month_stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total_records,
            SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) as present_records,
            ROUND((SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) * 100.0 / COUNT(*)), 2) as attendance_rate
        FROM attendance 
        WHERE recorded_by = ? AND date >= ?
    ");
    $month_stmt->execute([$teacher['id'], $month_start]);
    $month_stats = $month_stmt->fetch();
    
    // Recent attendance records
    $recent_stmt = $pdo->prepare("
        SELECT a.*, s.subject_name, u.full_name as student_name, st.student_id
        FROM attendance a
        JOIN subjects s ON a.subject_id = s.id
        JOIN students st ON a.student_id = st.id
        JOIN users u ON st.user_id = u.id
        WHERE a.recorded_by = ?
        ORDER BY a.date DESC, a.created_at DESC
        LIMIT 8
    ");
    $recent_stmt->execute([$teacher['id']]);
    $recent_attendance = $recent_stmt->fetchAll();
    
} catch(PDOException $e) {
    $today_stats = $month_stats = [];
    $recent_attendance = [];
}

require_once '../includes/header.php';
?>

<style>
.attendance-card {
    border: none;
    border-radius: 15px;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
    transition: all 0.3s ease;
}

.attendance-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
}

.stat-card {
    border: none;
    border-radius: 12px;
    transition: all 0.3s ease;
}

.stat-card:hover {
    transform: translateY(-3px);
}

.attendance-present { 
    background-color: rgba(40, 167, 69, 0.05); 
    border-left: 4px solid #28a745;
}
.attendance-absent { 
    background-color: rgba(220, 53, 69, 0.05); 
    border-left: 4px solid #dc3545;
}
.attendance-late { 
    background-color: rgba(255, 193, 7, 0.05); 
    border-left: 4px solid #ffc107;
}
.attendance-pending { 
    background-color: rgba(108, 117, 125, 0.05); 
    border-left: 4px solid #6c757d;
}

.status-badge {
    padding: 6px 12px;
    border-radius: 15px;
    font-weight: 600;
    font-size: 0.75rem;
}

.attendance-table th {
    border-bottom: 2px solid #dee2e6;
    background: #f8f9fa;
    font-weight: 600;
}

.student-photo {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-weight: bold;
}

.attendance-actions .btn {
    padding: 0.5rem 1rem;
    font-size: 0.85rem;
}

.progress-sm {
    height: 8px;
}

.filter-card {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border: none;
    border-radius: 15px;
}

.glass-effect {
    background: rgba(255, 255, 255, 0.1);
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.2);
}

.empty-state {
    text-align: center;
    padding: 40px 20px;
    color: #6c757d;
}

.bulk-action-card {
    background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
    color: white;
    border: none;
    border-radius: 15px;
}

/* Radio button styles */
.btn-check:checked + .btn-outline-success {
    background-color: #28a745 !important;
    border-color: #28a745 !important;
    color: white !important;
}

.btn-check:checked + .btn-outline-danger {
    background-color: #dc3545 !important;
    border-color: #dc3545 !important;
    color: white !important;
}

.btn-check:checked + .btn-outline-warning {
    background-color: #ffc107 !important;
    border-color: #ffc107 !important;
    color: #212529 !important;
}

/* Animation for status changes */
@keyframes statusChange {
    0% { transform: scale(1); }
    50% { transform: scale(1.05); }
    100% { transform: scale(1); }
}

.status-changing {
    animation: statusChange 0.3s ease;
}

/* Filter section styles */
.filter-section {
    background: #f8f9fa;
    border-radius: 10px;
    padding: 15px;
    margin-bottom: 20px;
}

.filter-row {
    align-items: end;
}

.filter-group {
    margin-bottom: 0;
}

.filter-label {
    font-weight: 600;
    font-size: 0.875rem;
    margin-bottom: 5px;
    color: #495057;
}

.active-filters {
    background: #e9ecef;
    border-radius: 8px;
    padding: 10px 15px;
    margin-bottom: 15px;
}

.filter-badge {
    background: #6c757d;
    color: white;
    padding: 4px 8px;
    border-radius: 12px;
    font-size: 0.75rem;
    margin-right: 5px;
    display: inline-flex;
    align-items: center;
}

.filter-badge .close {
    margin-left: 5px;
    cursor: pointer;
    font-weight: bold;
}

.filter-badge .close:hover {
    color: #ffc107;
}

/* Responsive adjustments */
@media (max-width: 768px) {
    .attendance-actions {
        flex-direction: column;
        gap: 10px;
    }
    
    .attendance-actions .btn {
        width: 100%;
    }
    
    .attendance-table {
        font-size: 0.8rem;
    }
    
    .btn-group-sm > .btn {
        padding: 0.25rem 0.5rem;
        font-size: 0.7rem;
    }
    
    .filter-row .col-md-2 {
        margin-bottom: 10px;
    }
}

.loading-overlay {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0,0,0,0.5);
    display: flex;
    justify-content: center;
    align-items: center;
    z-index: 9999;
    display: none;
}

.custom-toast {
    z-index: 9999;
}

/* Highlight filtered rows */
.filtered-row {
    background-color: #fff3cd !important;
    border-left: 4px solid #ffc107 !important;
}

/* Section filter loading state */
#sectionFilter:disabled {
    background-color: #e9ecef;
    color: #6c757d;
}
</style>

<div class="row">
    <!-- Header Section -->
    <div class="col-12 mb-4">
        <div class="card bg-gradient-primary attendance-card">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h3 class="card-title mb-2 text-white">📊 Student Attendance Management</h3>
                        <p class="card-text text-white-75 mb-0">
                            Take and manage student attendance for your classes
                        </p>
                        <small class="text-white-75">
                            <i class="fas fa-calendar me-1"></i>
                            <?php echo date('l, F j, Y'); ?> | 
                            <i class="fas fa-clock me-1"></i>
                            <span class="clock-display"></span>
                        </small>
                    </div>
                    <div class="col-md-4 text-end">
                        <div class="row text-center">
                            <div class="col-4">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0 text-white"><?php echo $today_stats['present'] ?? 0; ?></h4>
                                    <small class="text-white-75">Present Today</small>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0 text-white"><?php echo $today_stats['absent'] ?? 0; ?></h4>
                                    <small class="text-white-75">Absent Today</small>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0 text-white"><?php echo $month_stats['attendance_rate'] ?? 0; ?>%</h4>
                                    <small class="text-white-75">Monthly Rate</small>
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
        <div class="card stat-card border-left-success shadow h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-grow-1">
                        <h6 class="card-title text-muted mb-2">Today's Present</h6>
                        <h3 class="mb-0 text-success"><?php echo $today_stats['present'] ?? 0; ?></h3>
                        <small class="text-muted">Students present today</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-user-check fa-2x text-success opacity-25"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card stat-card border-left-danger shadow h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-grow-1">
                        <h6 class="card-title text-muted mb-2">Today's Absent</h6>
                        <h3 class="mb-0 text-danger"><?php echo $today_stats['absent'] ?? 0; ?></h3>
                        <small class="text-muted">Students absent today</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-user-times fa-2x text-danger opacity-25"></i>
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
                        <h6 class="card-title text-muted mb-2">Monthly Rate</h6>
                        <h3 class="mb-0 text-warning"><?php echo $month_stats['attendance_rate'] ?? 0; ?>%</h3>
                        <div class="progress progress-sm mt-2">
                            <div class="progress-bar bg-warning" style="width: <?php echo $month_stats['attendance_rate'] ?? 0; ?>%"></div>
                        </div>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-chart-line fa-2x text-warning opacity-25"></i>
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
                        <h6 class="card-title text-muted mb-2">Total Records</h6>
                        <h3 class="mb-0 text-info"><?php echo $month_stats['total_records'] ?? 0; ?></h3>
                        <small class="text-muted">This month</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-database fa-2x text-info opacity-25"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Main Filter Section -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card filter-card">
            <div class="card-body">
                <h6 class="card-title text-white mb-3"><i class="fas fa-filter me-2"></i>Filter Students</h6>
                <form method="GET" class="row g-3 filter-row">
                    <div class="col-md-3">
                        <div class="filter-group">
                            <label class="filter-label text-white">Subject *</label>
                            <select class="form-select" name="subject" required>
                                <option value="">Select Subject</option>
                                <?php foreach($teacher_subjects as $subject): ?>
                                    <option value="<?php echo $subject['id']; ?>" <?php echo $subject_filter == $subject['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($subject['subject_name']); ?> (<?php echo $subject['grade_level']; ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="filter-group">
                            <label class="filter-label text-white">Date *</label>
                            <input type="date" class="form-control" name="date" value="<?php echo $date_filter; ?>" required>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="filter-group">
                            <label class="filter-label text-white">Grade Level</label>
                            <select class="form-select" name="grade" id="gradeFilter">
                                <option value="">All Grades</option>
                                <?php foreach($available_grades as $grade): ?>
                                    <option value="<?php echo $grade; ?>" <?php echo $grade_filter === $grade ? 'selected' : ''; ?>>
                                        <?php echo $grade; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="filter-group">
                            <label class="filter-label text-white">Section</label>
                            <select class="form-select" name="section" id="sectionFilter">
                                <option value="">All Sections</option>
                                <?php foreach($available_sections as $section): ?>
                                    <option value="<?php echo $section['id']; ?>" <?php echo $section_filter == $section['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($section['section_name']); ?> (<?php echo $section['grade_level']; ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="filter-group">
                            <label class="filter-label text-white">Status</label>
                            <select class="form-select" name="status">
                                <option value="">All Status</option>
                                <option value="Present" <?php echo $status_filter === 'Present' ? 'selected' : ''; ?>>Present</option>
                                <option value="Absent" <?php echo $status_filter === 'Absent' ? 'selected' : ''; ?>>Absent</option>
                                <option value="Late" <?php echo $status_filter === 'Late' ? 'selected' : ''; ?>>Late</option>
                                <option value="Not Set" <?php echo $status_filter === 'Not Set' ? 'selected' : ''; ?>>Not Set</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-1">
                        <div class="filter-group">
                            <label class="filter-label text-white">&nbsp;</label>
                            <div class="d-flex gap-2">
                                <button type="submit" class="btn btn-light w-100">
                                    <i class="fas fa-search"></i>
                                </button>
                                <a href="take_attendance.php" class="btn btn-outline-light">
                                    <i class="fas fa-times"></i>
                                </a>
                            </div>
                        </div>
                    </div>
                </form>
                
                <!-- Active Filters Display -->
                <?php if (!empty($grade_filter) || !empty($section_filter) || !empty($status_filter)): ?>
                <div class="active-filters mt-3">
                    <strong class="text-dark">Active Filters:</strong>
                    <?php if (!empty($grade_filter)): ?>
                        <span class="filter-badge">
                            Grade: <?php echo $grade_filter; ?>
                            <span class="close" onclick="removeFilter('grade')">×</span>
                        </span>
                    <?php endif; ?>
                    <?php if (!empty($section_filter)): 
                        $section_name = '';
                        foreach($available_sections as $section) {
                            if ($section['id'] == $section_filter) {
                                $section_name = $section['section_name'];
                                break;
                            }
                        }
                    ?>
                        <span class="filter-badge">
                            Section: <?php echo $section_name; ?>
                            <span class="close" onclick="removeFilter('section')">×</span>
                        </span>
                    <?php endif; ?>
                    <?php if (!empty($status_filter)): ?>
                        <span class="filter-badge">
                            Status: <?php echo $status_filter; ?>
                            <span class="close" onclick="removeFilter('status')">×</span>
                        </span>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Bulk Actions -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card bulk-action-card">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h6 class="card-title text-white mb-0"><i class="fas fa-users me-2"></i>Bulk Actions</h6>
                        <small class="text-white-75">Apply attendance status to all filtered students</small>
                    </div>
                    <div class="col-md-4">
                        <?php if (!empty($subject_filter) && !empty($date_filter)): ?>
                            <form method="POST" class="row g-2">
                                <input type="hidden" name="subject_id" value="<?php echo $subject_filter; ?>">
                                <input type="hidden" name="date" value="<?php echo $date_filter; ?>">
                                <div class="col-md-8">
                                    <select class="form-select" name="bulk_status" required>
                                        <option value="Present">Mark All Present</option>
                                        <option value="Absent">Mark All Absent</option>
                                        <option value="Late">Mark All Late</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <button type="submit" name="bulk_attendance" class="btn btn-light w-100" onclick="return confirmBulkAction()">
                                        <i class="fas fa-check"></i> Apply
                                    </button>
                                </div>
                            </form>
                        <?php else: ?>
                            <p class="text-white-50 mb-0 small">Select subject and date to enable bulk actions</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Attendance Form -->
<?php if (!empty($subject_filter) && !empty($date_filter)): ?>
<div class="row">
    <div class="col-12">
        <div class="card attendance-card">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h6 class="mb-0">
                    <i class="fas fa-clipboard-list me-2 text-primary"></i>
                    Attendance for <?php 
                        $subject_name = '';
                        foreach($teacher_subjects as $subject) {
                            if ($subject['id'] == $subject_filter) {
                                $subject_name = $subject['subject_name'] . ' (' . $subject['grade_level'] . ')';
                                break;
                            }
                        }
                        echo htmlspecialchars($subject_name);
                    ?> - <?php echo date('M j, Y', strtotime($date_filter)); ?>
                    <?php if (!empty($grade_filter) || !empty($section_filter) || !empty($status_filter)): ?>
                        <small class="text-muted">(Filtered View)</small>
                    <?php endif; ?>
                </h6>
                <div class="attendance-summary">
                    <span class="badge bg-success me-2">Present: <span id="presentCount">0</span></span>
                    <span class="badge bg-danger me-2">Absent: <span id="absentCount">0</span></span>
                    <span class="badge bg-warning me-2">Late: <span id="lateCount">0</span></span>
                    <span class="badge bg-secondary">Total: <?php echo count($students); ?></span>
                </div>
            </div>
            <div class="card-body">
                <?php if (empty($students)): ?>
                    <div class="empty-state">
                        <i class="fas fa-user-graduate fa-3x mb-3"></i>
                        <p>No students found matching your criteria.</p>
                        <small class="text-muted">Try adjusting your filters or check your subject assignments.</small>
                        <div class="mt-3">
                            <a href="take_attendance.php?subject=<?php echo $subject_filter; ?>&date=<?php echo $date_filter; ?>" class="btn btn-primary">
                                <i class="fas fa-times me-1"></i>Clear Filters
                            </a>
                        </div>
                    </div>
                <?php else: ?>
                    <form method="POST" id="attendanceForm">
                        <input type="hidden" name="subject_id" value="<?php echo $subject_filter; ?>">
                        <input type="hidden" name="date" value="<?php echo $date_filter; ?>">
                        
                        <div class="alert alert-info mb-4">
                            <i class="fas fa-info-circle me-2"></i>
                            <strong>Instructions:</strong> Click on the status buttons to mark attendance for each student. 
                            The colors will update in real-time. Click "Save Attendance" when done.
                            <?php if (!empty($grade_filter) || !empty($section_filter) || !empty($status_filter)): ?>
                                <br><strong>Note:</strong> You are viewing filtered results. Bulk actions will apply to all <?php echo count($students); ?> filtered students.
                            <?php endif; ?>
                        </div>
                        
                        <div class="table-responsive">
                            <table class="table table-hover attendance-table">
                                <thead>
                                    <tr>
                                        <th width="50">#</th>
                                        <th width="60">Photo</th>
                                        <th>Student ID</th>
                                        <th>Student Name</th>
                                        <th>Grade</th>
                                        <th>Section</th>
                                        <th width="300">Attendance Status</th>
                                        <th width="120">Current Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
                                    $present_count = 0;
                                    $absent_count = 0;
                                    $late_count = 0;
                                    $unmarked_count = 0;
                                    
                                    foreach ($students as $index => $student): 
                                        $current_status = $student['attendance_status'] ?? '';
                                        switch($current_status) {
                                            case 'Present': $present_count++; break;
                                            case 'Absent': $absent_count++; break;
                                            case 'Late': $late_count++; break;
                                            default: $unmarked_count++;
                                        }
                                        
                                        // Get initials for avatar
                                        $names = explode(' ', $student['full_name']);
                                        $initials = '';
                                        foreach ($names as $name) {
                                            $initials .= strtoupper(substr($name, 0, 1));
                                        }
                                        $initials = substr($initials, 0, 2);
                                        
                                        // Add filtered row class if status filter is active
                                        $row_class = 'attendance-' . strtolower($current_status ?: 'pending');
                                        if (!empty($status_filter) && (($status_filter === 'Not Set' && empty($current_status)) || $current_status === $status_filter)) {
                                            $row_class .= ' filtered-row';
                                        }
                                    ?>
                                        <tr class="<?php echo $row_class; ?>" id="row_<?php echo $student['id']; ?>">
                                            <td class="align-middle"><?php echo $index + 1; ?></td>
                                            <td class="align-middle">
                                                <div class="student-photo">
                                                    <?php echo $initials; ?>
                                                </div>
                                            </td>
                                            <td class="align-middle">
                                                <strong class="text-primary"><?php echo htmlspecialchars($student['student_id']); ?></strong>
                                            </td>
                                            <td class="align-middle">
                                                <strong><?php echo htmlspecialchars($student['full_name']); ?></strong>
                                            </td>
                                            <td class="align-middle">
                                                <span class="badge bg-info"><?php echo htmlspecialchars($student['grade_level']); ?></span>
                                            </td>
                                            <td class="align-middle">
                                                <span class="badge bg-secondary"><?php echo htmlspecialchars($student['section_name']); ?></span>
                                            </td>
                                            <td class="align-middle">
                                                <div class="btn-group btn-group-sm w-100" role="group">
                                                    <!-- Present Button -->
                                                    <input type="radio" class="btn-check" 
                                                           name="attendance_<?php echo $student['id']; ?>" 
                                                           id="present_<?php echo $student['id']; ?>" 
                                                           value="Present" 
                                                           <?php echo $current_status === 'Present' ? 'checked' : ''; ?>>
                                                    <label class="btn btn-outline-success attendance-btn" for="present_<?php echo $student['id']; ?>" data-status="Present">
                                                        <i class="fas fa-check me-1"></i>Present
                                                    </label>

                                                    <!-- Absent Button -->
                                                    <input type="radio" class="btn-check" 
                                                           name="attendance_<?php echo $student['id']; ?>" 
                                                           id="absent_<?php echo $student['id']; ?>" 
                                                           value="Absent"
                                                           <?php echo $current_status === 'Absent' ? 'checked' : ''; ?>>
                                                    <label class="btn btn-outline-danger attendance-btn" for="absent_<?php echo $student['id']; ?>" data-status="Absent">
                                                        <i class="fas fa-times me-1"></i>Absent
                                                    </label>

                                                    <!-- Late Button -->
                                                    <input type="radio" class="btn-check" 
                                                           name="attendance_<?php echo $student['id']; ?>" 
                                                           id="late_<?php echo $student['id']; ?>" 
                                                           value="Late"
                                                           <?php echo $current_status === 'Late' ? 'checked' : ''; ?>>
                                                    <label class="btn btn-outline-warning attendance-btn" for="late_<?php echo $student['id']; ?>" data-status="Late">
                                                        <i class="fas fa-clock me-1"></i>Late
                                                    </label>
                                                </div>
                                            </td>
                                            <td class="align-middle">
                                                <span class="badge 
                                                    <?php 
                                                    switch($current_status) {
                                                        case 'Present': echo 'bg-success'; break;
                                                        case 'Absent': echo 'bg-danger'; break;
                                                        case 'Late': echo 'bg-warning text-dark'; break;
                                                        default: echo 'bg-secondary';
                                                    }
                                                    ?>" 
                                                    id="statusBadge_<?php echo $student['id']; ?>">
                                                    <?php echo $current_status ?: 'Not Set'; ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <div class="row mt-4">
                            <div class="col-md-6">
                                <div class="card bg-light">
                                    <div class="card-body">
                                        <h6 class="card-title"><i class="fas fa-bolt me-2"></i>Quick Actions</h6>
                                        <div class="d-flex gap-2 flex-wrap">
                                            <button type="button" class="btn btn-outline-success" onclick="markAll('Present')">
                                                <i class="fas fa-check-circle me-1"></i>Mark All Present
                                            </button>
                                            <button type="button" class="btn btn-outline-danger" onclick="markAll('Absent')">
                                                <i class="fas fa-times-circle me-1"></i>Mark All Absent
                                            </button>
                                            <button type="button" class="btn btn-outline-warning" onclick="markAll('Late')">
                                                <i class="fas fa-clock me-1"></i>Mark All Late
                                            </button>
                                            <button type="button" class="btn btn-outline-secondary" onclick="clearAll()">
                                                <i class="fas fa-eraser me-1"></i>Clear All
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="card bg-primary text-white">
                                    <div class="card-body text-center">
                                        <h6 class="card-title"><i class="fas fa-save me-2"></i>Save Attendance</h6>
                                        <button type="submit" name="take_attendance" class="btn btn-light btn-lg w-100">
                                            <i class="fas fa-save me-1"></i>Save Attendance
                                        </button>
                                        <small class="d-block mt-2">
                                            <span id="markedCount"><?php echo ($present_count + $absent_count + $late_count); ?></span> out of <?php echo count($students); ?> students marked
                                        </small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </form>
                    
                    <script>
                    // Initialize counts
                    document.getElementById('presentCount').textContent = '<?php echo $present_count; ?>';
                    document.getElementById('absentCount').textContent = '<?php echo $absent_count; ?>';
                    document.getElementById('lateCount').textContent = '<?php echo $late_count; ?>';
                    document.getElementById('markedCount').textContent = '<?php echo ($present_count + $absent_count + $late_count); ?>';
                    </script>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Recent Attendance Records -->
<div class="row mt-4">
    <div class="col-12">
        <div class="card attendance-card">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h6 class="mb-0">
                    <i class="fas fa-history me-2 text-info"></i>Recent Attendance Records
                </h6>
                <a href="#" class="btn btn-sm btn-outline-primary">View Reports</a>
            </div>
            <div class="card-body">
                <?php if (empty($recent_attendance)): ?>
                    <div class="empty-state">
                        <i class="fas fa-clipboard-list fa-3x mb-3"></i>
                        <p>No recent attendance records found.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Subject</th>
                                    <th>Student</th>
                                    <th>Status</th>
                                    <th>Time</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_attendance as $record): ?>
                                    <tr>
                                        <td><?php echo format_date($record['date']); ?></td>
                                        <td><?php echo htmlspecialchars($record['subject_name']); ?></td>
                                        <td>
                                            <small><?php echo htmlspecialchars($record['student_name']); ?></small>
                                            <br>
                                            <small class="text-muted"><?php echo $record['student_id']; ?></small>
                                        </td>
                                        <td>
                                            <span class="badge 
                                                <?php 
                                                switch($record['status']) {
                                                    case 'Present': echo 'bg-success'; break;
                                                    case 'Absent': echo 'bg-danger'; break;
                                                    case 'Late': echo 'bg-warning text-dark'; break;
                                                    default: echo 'bg-secondary';
                                                }
                                                ?>">
                                                <?php echo $record['status']; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <small class="text-muted">
                                                <?php echo date('h:i A', strtotime($record['created_at'])); ?>
                                            </small>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Loading Overlay -->
<div class="loading-overlay" id="loadingOverlay">
    <div class="text-center">
        <div class="spinner-border text-light mb-3" style="width: 3rem; height: 3rem;"></div>
        <h5 class="text-white">Saving Attendance...</h5>
        <p class="text-white-50">Please wait while we save your records</p>
    </div>
</div>

<script>
// Enhanced Attendance Functionality
document.addEventListener('DOMContentLoaded', function() {
    initializeAttendanceTracking();
    updateClock();
    setInterval(updateClock, 1000);
    
    // Grade filter change event - auto-submit to reload sections
    document.getElementById('gradeFilter')?.addEventListener('change', function() {
        // Auto-submit the form when grade changes to reload sections
        this.form.submit();
    });
});

function initializeAttendanceTracking() {
    // Add event listeners to all attendance buttons
    document.querySelectorAll('.attendance-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const radio = document.getElementById(this.htmlFor);
            const studentId = radio.name.replace('attendance_', '');
            const status = this.getAttribute('data-status');
            
            // Update UI immediately
            updateStudentStatus(studentId, status);
            
            // Update counters
            updateAttendanceCounters();
        });
    });
    
    // Initialize counters
    updateAttendanceCounters();
}

function updateStudentStatus(studentId, status) {
    // Update row styling
    const row = document.getElementById('row_' + studentId);
    if (row) {
        // Remove all attendance classes
        row.classList.remove('attendance-present', 'attendance-absent', 'attendance-late', 'attendance-pending');
        // Add new attendance class
        row.classList.add('attendance-' + status.toLowerCase());
        
        // Add filtered row class if status filter is active
        const statusFilter = '<?php echo $status_filter; ?>';
        if (statusFilter && ((statusFilter === 'Not Set' && status === '') || status === statusFilter)) {
            row.classList.add('filtered-row');
        } else {
            row.classList.remove('filtered-row');
        }
    }
    
    // Update status badge
    const badge = document.getElementById('statusBadge_' + studentId);
    if (badge) {
        badge.textContent = status || 'Not Set';
        badge.className = 'badge ' + getStatusBadgeClass(status);
    }
    
    // Add visual feedback
    const btn = document.querySelector(`[for="${radio.name}"]`);
    btn.classList.add('status-changing');
    setTimeout(() => {
        btn.classList.remove('status-changing');
    }, 300);
}

function updateAttendanceCounters() {
    let presentCount = 0;
    let absentCount = 0;
    let lateCount = 0;
    let markedCount = 0;
    
    // Count each status
    document.querySelectorAll('.btn-check:checked').forEach(radio => {
        markedCount++;
        switch(radio.value) {
            case 'Present': presentCount++; break;
            case 'Absent': absentCount++; break;
            case 'Late': lateCount++; break;
        }
    });
    
    // Update counters
    document.getElementById('presentCount').textContent = presentCount;
    document.getElementById('absentCount').textContent = absentCount;
    document.getElementById('lateCount').textContent = lateCount;
    document.getElementById('markedCount').textContent = markedCount;
}

function getStatusBadgeClass(status) {
    switch(status) {
        case 'Present': return 'bg-success';
        case 'Absent': return 'bg-danger';
        case 'Late': return 'bg-warning text-dark';
        default: return 'bg-secondary';
    }
}

function markAll(status) {
    const studentCount = <?php echo count($students); ?>;
    const filterDescription = getFilterDescription();
    
    if (confirm(`Are you sure you want to mark all ${filterDescription} students (${studentCount} students) as ${status}?`)) {
        document.querySelectorAll('.btn-check').forEach(radio => {
            if (radio.value === status) {
                radio.checked = true;
                const studentId = radio.name.replace('attendance_', '');
                updateStudentStatus(studentId, status);
            }
        });
        updateAttendanceCounters();
        showToast(`All ${filterDescription} students marked as ${status}`, 'success');
    }
}

function clearAll() {
    const studentCount = <?php echo count($students); ?>;
    const filterDescription = getFilterDescription();
    
    if (confirm(`Are you sure you want to clear attendance for all ${filterDescription} students (${studentCount} students)?`)) {
        document.querySelectorAll('.btn-check').forEach(radio => {
            radio.checked = false;
            const studentId = radio.name.replace('attendance_', '');
            updateStudentStatus(studentId, '');
        });
        updateAttendanceCounters();
        showToast(`Attendance cleared for all ${filterDescription} students`, 'info');
    }
}

function getFilterDescription() {
    const gradeFilter = '<?php echo $grade_filter; ?>';
    const sectionFilter = '<?php echo $section_filter; ?>';
    const statusFilter = '<?php echo $status_filter; ?>';
    
    let description = '';
    
    if (gradeFilter) description += `Grade ${gradeFilter}`;
    if (sectionFilter) {
        const sectionName = '<?php echo !empty($section_filter) ? $available_sections[array_search($section_filter, array_column($available_sections, 'id'))]['section_name'] ?? '' : ''; ?>';
        description += (description ? ', ' : '') + `Section ${sectionName}`;
    }
    if (statusFilter) description += (description ? ', ' : '') + `${statusFilter} Status`;
    
    return description || 'filtered';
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

// Remove specific filter
function removeFilter(filterType) {
    const url = new URL(window.location.href);
    url.searchParams.delete(filterType);
    window.location.href = url.toString();
}

// Confirm bulk action with filter description
function confirmBulkAction() {
    const studentCount = <?php echo count($students); ?>;
    const filterDescription = getFilterDescription();
    const status = document.querySelector('select[name="bulk_status"]').value;
    
    return confirm(`This will mark all ${filterDescription} students (${studentCount} students) as ${status}. Continue?`);
}

// Form submission handling
document.getElementById('attendanceForm')?.addEventListener('submit', function(e) {
    const markedCount = document.querySelectorAll('.btn-check:checked').length;
    
    if (markedCount === 0) {
        e.preventDefault();
        showToast('Please mark attendance for at least one student.', 'warning');
        return;
    }
    
    // Show loading overlay
    const overlay = document.getElementById('loadingOverlay');
    overlay.style.display = 'flex';
    
    // Re-enable form after 3 seconds (safety net)
    setTimeout(() => {
        overlay.style.display = 'none';
    }, 3000);
});

function showToast(message, type = 'info') {
    // Remove existing toasts
    document.querySelectorAll('.custom-toast').forEach(toast => toast.remove());
    
    const toast = document.createElement('div');
    toast.className = `alert alert-${type} alert-dismissible fade show custom-toast position-fixed`;
    toast.style.cssText = 'top: 20px; right: 20px; z-index: 9999; min-width: 300px;';
    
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
    
    // Auto-remove after 5 seconds
    setTimeout(() => {
        if (toast.parentNode) {
            toast.remove();
        }
    }, 5000);
}

// Keyboard shortcuts
document.addEventListener('keydown', function(e) {
    if (e.target.tagName === 'INPUT' || e.target.tagName === 'TEXTAREA' || e.target.tagName === 'SELECT') return;
    
    if (e.ctrlKey) {
        switch(e.key) {
            case '1': e.preventDefault(); markAll('Present'); break;
            case '2': e.preventDefault(); markAll('Absent'); break;
            case '3': e.preventDefault(); markAll('Late'); break;
            case '0': e.preventDefault(); clearAll(); break;
            case 's': e.preventDefault(); document.querySelector('button[name="take_attendance"]').click(); break;
        }
    }
});

// Auto-focus on date field when no subject selected
<?php if (empty($subject_filter)): ?>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelector('select[name="subject"]')?.focus();
});
<?php endif; ?>
</script>

<?php require_once '../includes/footer.php'; ?>