<?php
require_once '../config.php';
require_once '../includes/auth_check.php';

// Ensure only admin/owner can access
if (!has_role(['admin', 'owner'])) {
    redirect('../index.php');
}

$page_title = "Admin Dashboard - Nursery School Management";

// Initialize variables
$error = '';
$success = '';

// Handle form submissions for all operations
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Add Subject
    if (isset($_POST['add_subject'])) {
        $subject_code = clean_input($_POST['subject_code']);
        $subject_name = clean_input($_POST['subject_name']);
        $description = clean_input($_POST['description']);
        $grade_level = clean_input($_POST['grade_level']);
        $teacher_id = !empty($_POST['teacher_id']) ? clean_input($_POST['teacher_id']) : null;
        $credits = clean_input($_POST['credits']);
        
        try {
            $stmt = $pdo->prepare("INSERT INTO subjects (subject_code, subject_name, description, grade_level, teacher_id, credits) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$subject_code, $subject_name, $description, $grade_level, $teacher_id, $credits]);
            $success = "Subject added successfully!";
        } catch(PDOException $e) {
            $error = "Error adding subject: " . $e->getMessage();
        }
    }
    
    // Edit Subject
    if (isset($_POST['edit_subject'])) {
        $subject_id = clean_input($_POST['subject_id']);
        $subject_code = clean_input($_POST['subject_code']);
        $subject_name = clean_input($_POST['subject_name']);
        $description = clean_input($_POST['description']);
        $grade_level = clean_input($_POST['grade_level']);
        $teacher_id = !empty($_POST['teacher_id']) ? clean_input($_POST['teacher_id']) : null;
        $credits = clean_input($_POST['credits']);
        
        try {
            $stmt = $pdo->prepare("UPDATE subjects SET subject_code = ?, subject_name = ?, description = ?, grade_level = ?, teacher_id = ?, credits = ? WHERE id = ?");
            $stmt->execute([$subject_code, $subject_name, $description, $grade_level, $teacher_id, $credits, $subject_id]);
            $success = "Subject updated successfully!";
        } catch(PDOException $e) {
            $error = "Error updating subject: " . $e->getMessage();
        }
    }
    
    // Delete Subject
    if (isset($_POST['delete_subject'])) {
        $subject_id = clean_input($_POST['subject_id']);
        
        try {
            $pdo->beginTransaction();
            
            // Check and delete related records
            $tables_to_check = [
                'section_subjects' => 'subject_id',
                'timetable' => 'subject_id'
            ];
            
            $removed_counts = [];
            
            foreach ($tables_to_check as $table => $column) {
                try {
                    $check_stmt = $pdo->prepare("SELECT COUNT(*) FROM $table WHERE $column = ?");
                    $check_stmt->execute([$subject_id]);
                    $count = $check_stmt->fetchColumn();
                    
                    if ($count > 0) {
                        $remove_stmt = $pdo->prepare("DELETE FROM $table WHERE $column = ?");
                        $remove_stmt->execute([$subject_id]);
                        $removed_counts[$table] = $count;
                    }
                } catch(PDOException $e) {
                    // Table might not exist, continue
                    continue;
                }
            }
            
            // Delete the subject
            $delete_stmt = $pdo->prepare("DELETE FROM subjects WHERE id = ?");
            $delete_stmt->execute([$subject_id]);
            
            $pdo->commit();
            
            $success = "Subject deleted successfully!";
            if (!empty($removed_counts)) {
                $details = [];
                foreach ($removed_counts as $table => $count) {
                    $details[] = "$count record(s) from " . str_replace('_', ' ', $table);
                }
                $success .= " Removed: " . implode(', ', $details) . ".";
            }
            
        } catch(PDOException $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = "Error deleting subject: " . $e->getMessage();
        }
    }
    
    // Add Section
    if (isset($_POST['add_section'])) {
        $section_name = clean_input($_POST['section_name']);
        $grade_level = clean_input($_POST['grade_level']);
        $capacity = clean_input($_POST['capacity']);
        $class_teacher_id = !empty($_POST['class_teacher_id']) ? clean_input($_POST['class_teacher_id']) : null;
        $room_number = clean_input($_POST['room_number']);
        $academic_year = clean_input($_POST['academic_year']);
        
        try {
            $stmt = $pdo->prepare("INSERT INTO sections (section_name, grade_level, capacity, class_teacher_id, room_number, academic_year) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$section_name, $grade_level, $capacity, $class_teacher_id, $room_number, $academic_year]);
            $success = "Section added successfully!";
        } catch(PDOException $e) {
            $error = "Error adding section: " . $e->getMessage();
        }
    }
    
    // Edit Section
    if (isset($_POST['edit_section'])) {
        $section_id = clean_input($_POST['section_id']);
        $section_name = clean_input($_POST['section_name']);
        $grade_level = clean_input($_POST['grade_level']);
        $capacity = clean_input($_POST['capacity']);
        $class_teacher_id = !empty($_POST['class_teacher_id']) ? clean_input($_POST['class_teacher_id']) : null;
        $room_number = clean_input($_POST['room_number']);
        $academic_year = clean_input($_POST['academic_year']);
        $status = clean_input($_POST['status']);
        
        try {
            $stmt = $pdo->prepare("UPDATE sections SET section_name = ?, grade_level = ?, capacity = ?, class_teacher_id = ?, room_number = ?, academic_year = ?, status = ? WHERE id = ?");
            $stmt->execute([$section_name, $grade_level, $capacity, $class_teacher_id, $room_number, $academic_year, $status, $section_id]);
            $success = "Section updated successfully!";
        } catch(PDOException $e) {
            $error = "Error updating section: " . $e->getMessage();
        }
    }
    
    // Delete Section
    if (isset($_POST['delete_section'])) {
        $section_id = clean_input($_POST['section_id']);
        
        try {
            $pdo->beginTransaction();
            
            // Check and delete related records
            $tables_to_check = [
                'section_subjects' => 'section_id'
            ];
            
            $removed_counts = [];
            
            foreach ($tables_to_check as $table => $column) {
                try {
                    $check_stmt = $pdo->prepare("SELECT COUNT(*) FROM $table WHERE $column = ?");
                    $check_stmt->execute([$section_id]);
                    $count = $check_stmt->fetchColumn();
                    
                    if ($count > 0) {
                        $remove_stmt = $pdo->prepare("DELETE FROM $table WHERE $column = ?");
                        $remove_stmt->execute([$section_id]);
                        $removed_counts[$table] = $count;
                    }
                } catch(PDOException $e) {
                    // Table might not exist, continue
                    continue;
                }
            }
            
            // Delete the section
            $delete_stmt = $pdo->prepare("DELETE FROM sections WHERE id = ?");
            $delete_stmt->execute([$section_id]);
            
            $pdo->commit();
            
            $success = "Section deleted successfully!";
            if (!empty($removed_counts)) {
                $details = [];
                foreach ($removed_counts as $table => $count) {
                    $details[] = "$count record(s) from " . str_replace('_', ' ', $table);
                }
                $success .= " Removed: " . implode(', ', $details) . ".";
            }
            
        } catch(PDOException $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = "Error deleting section: " . $e->getMessage();
        }
    }
    
    // Assign Subject to Section
    if (isset($_POST['assign_subject_section'])) {
        $section_id = clean_input($_POST['section_id']);
        $subject_id = clean_input($_POST['subject_id']);
        $teacher_id = !empty($_POST['teacher_id']) ? clean_input($_POST['teacher_id']) : null;
        $periods_per_week = clean_input($_POST['periods_per_week']);
        $academic_year = clean_input($_POST['academic_year']);
        
        try {
            $stmt = $pdo->prepare("INSERT INTO section_subjects (section_id, subject_id, teacher_id, periods_per_week, academic_year) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$section_id, $subject_id, $teacher_id, $periods_per_week, $academic_year]);
            $success = "Subject assigned to section successfully!";
        } catch(PDOException $e) {
            if ($e->getCode() == 23000) {
                $error = "This subject is already assigned to this section for the academic year!";
            } else {
                $error = "Error assigning subject to section: " . $e->getMessage();
            }
        }
    }
    
    // Remove Subject from Section
    if (isset($_POST['remove_subject_section'])) {
        $assignment_id = clean_input($_POST['assignment_id']);
        
        try {
            $stmt = $pdo->prepare("DELETE FROM section_subjects WHERE id = ?");
            $stmt->execute([$assignment_id]);
            $success = "Subject removed from section successfully!";
        } catch(PDOException $e) {
            $error = "Error removing subject from section: " . $e->getMessage();
        }
    }
}

// Get all data for display - FIXED QUERIES
try {
    // Get subjects - SIMPLIFIED QUERY
    $subjects = $pdo->query("
        SELECT s.*, t.teacher_id, u.full_name as teacher_name 
        FROM subjects s 
        LEFT JOIN teachers t ON s.teacher_id = t.id 
        LEFT JOIN users u ON t.user_id = u.id 
        ORDER BY s.grade_level, s.subject_name
    ")->fetchAll();

    // Get sections - SIMPLIFIED QUERY
    $sections = $pdo->query("
        SELECT sec.*, t.teacher_id, u.full_name as class_teacher_name 
        FROM sections sec 
        LEFT JOIN teachers t ON sec.class_teacher_id = t.id 
        LEFT JOIN users u ON t.user_id = u.id 
        ORDER BY sec.grade_level, sec.section_name
    ")->fetchAll();

    // Get section-subject assignments - SIMPLIFIED QUERY
    $section_assignments = $pdo->query("
        SELECT ss.*, s.section_name, s.grade_level, sub.subject_name, sub.subject_code, t.teacher_id, u.full_name as teacher_name
        FROM section_subjects ss
        JOIN sections s ON ss.section_id = s.id
        JOIN subjects sub ON ss.subject_id = sub.id
        LEFT JOIN teachers t ON ss.teacher_id = t.id
        LEFT JOIN users u ON t.user_id = u.id
        ORDER BY s.section_name, sub.subject_name
    ")->fetchAll();

    // Get teachers - SIMPLE QUERY
    $teachers = $pdo->query("
        SELECT t.*, u.full_name, u.email, u.phone
        FROM teachers t 
        JOIN users u ON t.user_id = u.id 
        ORDER BY u.full_name
    ")->fetchAll();

    // Get today's schedule - CORRECTED QUERY
    $today = date('l');
    try {
        $today_schedule = $pdo->prepare("
            SELECT t.*, sub.subject_name, sub.subject_code, 
                   te.teacher_id, u.full_name as teacher_name,
                   s.section_name, s.grade_level
            FROM timetable t
            JOIN subjects sub ON t.subject_id = sub.id
            LEFT JOIN teachers te ON t.teacher_id = te.id
            LEFT JOIN users u ON te.user_id = u.id
            LEFT JOIN sections s ON t.grade_level = s.grade_level
            WHERE t.day_of_week = ?
            ORDER BY t.start_time, t.grade_level
        ");
        $today_schedule->execute([$today]);
        $today_classes = $today_schedule->fetchAll();
    } catch(PDOException $e) {
        error_log("Today's schedule error: " . $e->getMessage());
        $today_classes = [];
    }

    // Statistics - SIMPLE COUNTS
    $total_subjects = $pdo->query("SELECT COUNT(*) FROM subjects")->fetchColumn();
    $total_sections = $pdo->query("SELECT COUNT(*) FROM sections")->fetchColumn();
    $total_assignments = $pdo->query("SELECT COUNT(*) FROM section_subjects")->fetchColumn();
    $nursery_subjects = $pdo->query("SELECT COUNT(*) FROM subjects WHERE grade_level IN ('KG1', 'KG2', 'KG3', 'Nursery')")->fetchColumn();
    $total_students = $pdo->query("SELECT COUNT(*) FROM students")->fetchColumn();
    $total_teachers = $pdo->query("SELECT COUNT(*) FROM teachers")->fetchColumn();

    // Recent activities - SIMPLE UNION QUERY
    $recent_activities = $pdo->query("
        (SELECT 'subject' as type, subject_name as title, created_at as date FROM subjects ORDER BY created_at DESC LIMIT 3)
        UNION ALL
        (SELECT 'section' as type, section_name as title, created_at as date FROM sections ORDER BY created_at DESC LIMIT 3)
        UNION ALL
        (SELECT 'assignment' as type, CONCAT('Subject assigned') as title, created_at as date FROM section_subjects ORDER BY created_at DESC LIMIT 3)
        ORDER BY date DESC LIMIT 5
    ")->fetchAll();

} catch(PDOException $e) {
    error_log("Admin dashboard error: " . $e->getMessage());
    $error = "Error loading dashboard data: " . $e->getMessage();
}

require_once '../includes/header.php';
?>

<style>
.dashboard-card {
    border: none;
    border-radius: 15px;
    box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
    transition: all 0.3s ease;
    border-left: 4px solid transparent;
}

.dashboard-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 8px 15px rgba(0, 0, 0, 0.2);
}

.stat-card-primary { border-left-color: #3498db; }
.stat-card-success { border-left-color: #27ae60; }
.stat-card-info { border-left-color: #17a2b8; }
.stat-card-warning { border-left-color: #f39c12; }

.quick-action-card {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border: none;
    border-radius: 15px;
    transition: all 0.3s ease;
}

.quick-action-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 8px 15px rgba(102, 126, 234, 0.4);
}

.schedule-item {
    border-left: 3px solid #3498db;
    padding-left: 15px;
    margin-bottom: 15px;
    transition: all 0.3s ease;
}

.schedule-item:hover {
    background-color: #f8f9fa;
    transform: translateX(5px);
}

.activity-timeline {
    position: relative;
    padding-left: 30px;
}

.activity-timeline::before {
    content: '';
    position: absolute;
    left: 15px;
    top: 0;
    bottom: 0;
    width: 2px;
    background: #e9ecef;
}

.activity-item {
    position: relative;
    margin-bottom: 20px;
}

.activity-item::before {
    content: '';
    position: absolute;
    left: -23px;
    top: 5px;
    width: 12px;
    height: 12px;
    border-radius: 50%;
    background: #3498db;
}

.glass-effect {
    background: rgba(255, 255, 255, 0.1);
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.2);
}

.progress-sm {
    height: 6px;
}
</style>

<div class="row">
    <!-- Welcome Card -->
    <div class="col-12 mb-4">
        <div class="card bg-gradient-primary ">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h3 class="card-title mb-2">🏫 Nursery School Management Dashboard</h3>
                        <p class="card-text opacity-75 mb-0">
                            Complete Academic Administration for KG1, KG2, KG3
                        </p>
                        <small class="opacity-75">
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
                                    <h4 class="mb-0"><?php echo $total_subjects; ?></h4>
                                    <small>Subjects</small>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0"><?php echo $total_sections; ?></h4>
                                    <small>Sections</small>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0"><?php echo $total_students; ?></h4>
                                    <small>Students</small>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0"><?php echo $total_teachers; ?></h4>
                                    <small>Teachers</small>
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

<!-- Quick Stats & Actions Row -->
<div class="row">
    <!-- Quick Stats -->
    <div class="col-lg-8">
        <div class="row">
            <div class="col-xl-3 col-md-6 mb-4">
                <div class="card dashboard-card stat-card-primary h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="flex-grow-1">
                                <h6 class="card-title text-muted mb-2">Nursery Subjects</h6>
                                <h3 class="mb-0 text-primary"><?php echo $nursery_subjects; ?></h3>
                                <small class="text-muted">Active in KG1-KG3</small>
                            </div>
                            <div class="flex-shrink-0">
                                <i class="fas fa-book fa-2x text-primary opacity-25"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xl-3 col-md-6 mb-4">
                <div class="card dashboard-card stat-card-success h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="flex-grow-1">
                                <h6 class="card-title text-muted mb-2">Active Sections</h6>
                                <h3 class="mb-0 text-success"><?php echo $total_sections; ?></h3>
                                <small class="text-muted">Across all grades</small>
                            </div>
                            <div class="flex-shrink-0">
                                <i class="fas fa-door-open fa-2x text-success opacity-25"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xl-3 col-md-6 mb-4">
                <div class="card dashboard-card stat-card-info h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="flex-grow-1">
                                <h6 class="card-title text-muted mb-2">Assignments</h6>
                                <h3 class="mb-0 text-info"><?php echo $total_assignments; ?></h3>
                                <small class="text-muted">Subject allocations</small>
                            </div>
                            <div class="flex-shrink-0">
                                <i class="fas fa-link fa-2x text-info opacity-25"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xl-3 col-md-6 mb-4">
                <div class="card dashboard-card stat-card-warning h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="flex-grow-1">
                                <h6 class="card-title text-muted mb-2">Teaching Staff</h6>
                                <h3 class="mb-0 text-warning"><?php echo count($teachers); ?></h3>
                                <small class="text-muted">Active teachers</small>
                            </div>
                            <div class="flex-shrink-0">
                                <i class="fas fa-chalkboard-teacher fa-2x text-warning opacity-25"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Today's Schedule -->
        <div class="card dashboard-card mb-4">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h6 class="mb-0"><i class="fas fa-calendar-day me-2 text-primary"></i>Today's Schedule (<?php echo $today; ?>)</h6>
                <a href="timetable.php" class="btn btn-sm btn-outline-primary">View Full Timetable</a>
            </div>
            <div class="card-body">
                <?php if (empty($today_classes)): ?>
                    <div class="text-center py-4">
                        <i class="fas fa-calendar-times fa-3x text-muted mb-3"></i>
                        <p class="text-muted">No classes scheduled for today.</p>
                    </div>
                <?php else: ?>
                    <div class="row">
                        <?php foreach ($today_classes as $class): ?>
                            <div class="col-md-6 mb-3">
                                <div class="schedule-item">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <h6 class="mb-1"><?php echo $class['subject_name']; ?></h6>
                                            <p class="mb-1 text-muted small">
                                                <i class="fas fa-door-open me-1"></i><?php echo $class['section_name'] ?? $class['grade_level']; ?>
                                                <?php if ($class['teacher_name']): ?>
                                                    <br><i class="fas fa-user me-1"></i><?php echo $class['teacher_name']; ?>
                                                <?php endif; ?>
                                            </p>
                                        </div>
                                        <div class="text-end">
                                            <span class="badge bg-primary"><?php echo date('g:i A', strtotime($class['start_time'])); ?></span>
                                            <br>
                                            <small class="text-muted">to <?php echo date('g:i A', strtotime($class['end_time'])); ?></small>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Quick Actions & Recent Activity -->
    <div class="col-lg-4">
        <!-- Quick Actions -->
        <div class="card quick-action-card mb-4">
            <div class="card-body">
                <h6 class="card-title text-white mb-3"><i class="fas fa-bolt me-2"></i>Quick Actions</h6>
                
                <div class="row g-2">
                    <div class="col-6">
                        <button class="btn btn-light w-100 mb-2" data-bs-toggle="modal" data-bs-target="#addSubjectModal">
                            <i class="fas fa-plus me-1"></i>Add Subject
                        </button>
                    </div>
                    <div class="col-6">
                        <button class="btn btn-light w-100 mb-2" data-bs-toggle="modal" data-bs-target="#addSectionModal">
                            <i class="fas fa-door-open me-1"></i>Add Section
                        </button>
                    </div>
                    <div class="col-6">
                        <button class="btn btn-light w-100 mb-2" data-bs-toggle="modal" data-bs-target="#assignSubjectModal">
                            <i class="fas fa-link me-1"></i>Assign Subject
                        </button>
                    </div>
                    <div class="col-6">
                        <a href="timetable.php" class="btn btn-light w-100 mb-2 text-decoration-none">
                            <i class="fas fa-calendar-alt me-1"></i>View Timetable
                        </a>
                    </div>
                </div>
                
                <div class="mt-3 pt-3 border-top border-white border-opacity-25">
                    <div class="row text-center">
                        <div class="col-4">
                            <a href="manage_students.php" class="text-white text-decoration-none">
                                <i class="fas fa-user-graduate fa-2x mb-2"></i>
                                <br>
                                <small>Students</small>
                            </a>
                        </div>
                        <div class="col-4">
                            <a href="manage_teachers.php" class="text-white text-decoration-none">
                                <i class="fas fa-chalkboard-teacher fa-2x mb-2"></i>
                                <br>
                                <small>Teachers</small>
                            </a>
                        </div>
                        <div class="col-4">
                            <a href="attendance.php" class="text-white text-decoration-none">
                                <i class="fas fa-clipboard-check fa-2x mb-2"></i>
                                <br>
                                <small>Attendance</small>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Recent Activity -->
        <div class="card dashboard-card">
            <div class="card-header bg-white">
                <h6 class="mb-0"><i class="fas fa-history me-2 text-info"></i>Recent Activity</h6>
            </div>
            <div class="card-body">
                <?php if (empty($recent_activities)): ?>
                    <p class="text-muted text-center">No recent activity</p>
                <?php else: ?>
                    <div class="activity-timeline">
                        <?php foreach ($recent_activities as $activity): ?>
                            <div class="activity-item">
                                <h6 class="mb-1"><?php echo $activity['title']; ?></h6>
                                <small class="text-muted">
                                    <span class="badge bg-<?php 
                                        switch($activity['type']) {
                                            case 'subject': echo 'primary'; break;
                                            case 'section': echo 'success'; break;
                                            case 'assignment': echo 'warning'; break;
                                            default: echo 'secondary';
                                        }
                                    ?>">
                                        <?php echo ucfirst($activity['type']); ?>
                                    </span>
                                    • <?php echo format_date($activity['date']); ?>
                                </small>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Subject Management -->
<div class="row">
    <div class="col-12">
        <div class="card dashboard-card mb-4">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h6 class="mb-0">
                    <i class="fas fa-book me-2 text-primary"></i>Subject Management
                </h6>
                <div class="d-flex gap-2">
                    <input type="text" class="form-control form-control-sm" placeholder="Search subjects..." id="searchSubjects" style="width: 200px;">
                    <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addSubjectModal">
                        <i class="fas fa-plus me-1"></i>Add Subject
                    </button>
                </div>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover" id="subjectsTable">
                        <thead class="table-light">
                            <tr>
                                <th>Code</th>
                                <th>Subject Name</th>
                                <th>Grade Level</th>
                                <th>Teacher</th>
                                <th>Credits</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($subjects)): ?>
                                <tr>
                                    <td colspan="6" class="text-center py-4">
                                        <i class="fas fa-book fa-3x text-muted mb-3"></i>
                                        <p class="text-muted">No subjects found.</p>
                                        <button class="btn btn-primary mt-2" data-bs-toggle="modal" data-bs-target="#addSubjectModal">
                                            <i class="fas fa-plus me-2"></i>Add First Subject
                                        </button>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($subjects as $subject): ?>
                                    <tr>
                                        <td><strong class="text-primary"><?php echo htmlspecialchars($subject['subject_code']); ?></strong></td>
                                        <td>
                                            <div>
                                                <strong><?php echo htmlspecialchars($subject['subject_name']); ?></strong>
                                                <?php if ($subject['description']): ?>
                                                    <br>
                                                    <small class="text-muted"><?php echo substr(htmlspecialchars($subject['description']), 0, 50); ?>...</small>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="badge bg-info"><?php echo htmlspecialchars($subject['grade_level']); ?></span>
                                        </td>
                                        <td>
                                            <?php if ($subject['teacher_name']): ?>
                                                <small><?php echo htmlspecialchars($subject['teacher_name']); ?></small>
                                            <?php else: ?>
                                                <span class="badge bg-warning">Unassigned</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo $subject['credits']; ?></td>
                                        <td>
                                            <div class="btn-group btn-group-sm">
                                                <button class="btn btn-outline-primary" 
                                                        data-bs-toggle="modal" 
                                                        data-bs-target="#editSubjectModal"
                                                        data-subject-id="<?php echo $subject['id']; ?>"
                                                        data-subject-code="<?php echo htmlspecialchars($subject['subject_code']); ?>"
                                                        data-subject-name="<?php echo htmlspecialchars($subject['subject_name']); ?>"
                                                        data-description="<?php echo htmlspecialchars($subject['description']); ?>"
                                                        data-grade-level="<?php echo htmlspecialchars($subject['grade_level']); ?>"
                                                        data-teacher-id="<?php echo $subject['teacher_id']; ?>"
                                                        data-credits="<?php echo $subject['credits']; ?>"
                                                        onclick="editSubject(this)">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <button class="btn btn-outline-danger" 
                                                        data-bs-toggle="modal" 
                                                        data-bs-target="#deleteSubjectModal"
                                                        data-subject-id="<?php echo $subject['id']; ?>"
                                                        data-subject-name="<?php echo htmlspecialchars($subject['subject_name']); ?>"
                                                        onclick="deleteSubject(this)">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Section Management -->
<div class="row">
    <div class="col-12">
        <div class="card dashboard-card mb-4">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h6 class="mb-0">
                    <i class="fas fa-door-open me-2 text-success"></i>Section Management
                </h6>
                <div class="d-flex gap-2">
                    <input type="text" class="form-control form-control-sm" placeholder="Search sections..." id="searchSections" style="width: 200px;">
                    <button class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#addSectionModal">
                        <i class="fas fa-plus me-1"></i>Add Section
                    </button>
                </div>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover" id="sectionsTable">
                        <thead class="table-light">
                            <tr>
                                <th>Section Name</th>
                                <th>Grade Level</th>
                                <th>Room</th>
                                <th>Capacity</th>
                                <th>Class Teacher</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($sections)): ?>
                                <tr>
                                    <td colspan="7" class="text-center py-4">
                                        <i class="fas fa-door-open fa-3x text-muted mb-3"></i>
                                        <p class="text-muted">No sections found.</p>
                                        <button class="btn btn-success mt-2" data-bs-toggle="modal" data-bs-target="#addSectionModal">
                                            <i class="fas fa-plus me-2"></i>Add First Section
                                        </button>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($sections as $section): ?>
                                    <tr>
                                        <td><strong class="text-success"><?php echo htmlspecialchars($section['section_name']); ?></strong></td>
                                        <td>
                                            <span class="badge bg-info"><?php echo htmlspecialchars($section['grade_level']); ?></span>
                                        </td>
                                        <td><?php echo htmlspecialchars($section['room_number']); ?></td>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <span><?php echo $section['capacity']; ?> students</span>
                                            </div>
                                        </td>
                                        <td>
                                            <?php if ($section['class_teacher_name']): ?>
                                                <small><?php echo htmlspecialchars($section['class_teacher_name']); ?></small>
                                            <?php else: ?>
                                                <span class="badge bg-warning">Unassigned</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge bg-<?php echo $section['status'] === 'Active' ? 'success' : 'danger'; ?>">
                                                <?php echo $section['status']; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="btn-group btn-group-sm">
                                                <button class="btn btn-outline-primary" 
                                                        data-bs-toggle="modal" 
                                                        data-bs-target="#editSectionModal"
                                                        data-section-id="<?php echo $section['id']; ?>"
                                                        data-section-name="<?php echo htmlspecialchars($section['section_name']); ?>"
                                                        data-grade-level="<?php echo htmlspecialchars($section['grade_level']); ?>"
                                                        data-capacity="<?php echo $section['capacity']; ?>"
                                                        data-class-teacher-id="<?php echo $section['class_teacher_id']; ?>"
                                                        data-room-number="<?php echo htmlspecialchars($section['room_number']); ?>"
                                                        data-academic-year="<?php echo htmlspecialchars($section['academic_year']); ?>"
                                                        data-status="<?php echo htmlspecialchars($section['status']); ?>"
                                                        onclick="editSection(this)">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <button class="btn btn-outline-danger" 
                                                        data-bs-toggle="modal" 
                                                        data-bs-target="#deleteSectionModal"
                                                        data-section-id="<?php echo $section['id']; ?>"
                                                        data-section-name="<?php echo htmlspecialchars($section['section_name']); ?>"
                                                        onclick="deleteSection(this)">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Subject-Section Assignment -->
<div class="row">
    <div class="col-12">
        <div class="card dashboard-card mb-4">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h6 class="mb-0">
                    <i class="fas fa-link me-2 text-info"></i>Subject-Section Assignments
                </h6>
                <div class="d-flex gap-2">
                    <input type="text" class="form-control form-control-sm" placeholder="Search assignments..." id="searchAssignments" style="width: 200px;">
                    <button class="btn btn-info btn-sm" data-bs-toggle="modal" data-bs-target="#assignSubjectModal">
                        <i class="fas fa-plus me-1"></i>Assign Subject
                    </button>
                </div>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover" id="assignmentsTable">
                        <thead class="table-light">
                            <tr>
                                <th>Section</th>
                                <th>Subject</th>
                                <th>Teacher</th>
                                <th>Periods/Week</th>
                                <th>Academic Year</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($section_assignments)): ?>
                                <tr>
                                    <td colspan="6" class="text-center py-4">
                                        <i class="fas fa-link fa-3x text-muted mb-3"></i>
                                        <p class="text-muted">No subject assignments found.</p>
                                        <button class="btn btn-info mt-2" data-bs-toggle="modal" data-bs-target="#assignSubjectModal">
                                            <i class="fas fa-plus me-2"></i>Make First Assignment
                                        </button>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($section_assignments as $assignment): ?>
                                    <tr>
                                        <td>
                                            <strong class="text-success"><?php echo htmlspecialchars($assignment['section_name']); ?></strong>
                                            <br>
                                            <small class="text-muted"><?php echo $assignment['grade_level']; ?></small>
                                        </td>
                                        <td>
                                            <strong class="text-primary"><?php echo htmlspecialchars($assignment['subject_name']); ?></strong>
                                            <br>
                                            <small class="text-muted"><?php echo $assignment['subject_code']; ?></small>
                                        </td>
                                        <td>
                                            <?php if ($assignment['teacher_name']): ?>
                                                <small><?php echo htmlspecialchars($assignment['teacher_name']); ?></small>
                                            <?php else: ?>
                                                <span class="badge bg-warning">Unassigned</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge bg-info"><?php echo $assignment['periods_per_week']; ?> periods</span>
                                        </td>
                                        <td><?php echo $assignment['academic_year']; ?></td>
                                        <td>
                                            <button class="btn btn-outline-danger btn-sm" 
                                                    data-bs-toggle="modal" 
                                                    data-bs-target="#removeAssignmentModal"
                                                    data-assignment-id="<?php echo $assignment['id']; ?>"
                                                    data-section-name="<?php echo htmlspecialchars($assignment['section_name']); ?>"
                                                    data-subject-name="<?php echo htmlspecialchars($assignment['subject_name']); ?>"
                                                    onclick="removeAssignment(this)">
                                                <i class="fas fa-unlink"></i>
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Add Subject Modal -->
<div class="modal fade" id="addSubjectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-plus me-2"></i>Add New Subject
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Subject Code *</label>
                                <input type="text" class="form-control" name="subject_code" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Subject Name *</label>
                                <input type="text" class="form-control" name="subject_name" required>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea class="form-control" name="description" rows="3"></textarea>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Grade Level *</label>
                                <select class="form-select" name="grade_level" required>
                                    <option value="">Select Grade Level</option>
                                    <option value="KG1">KG1</option>
                                    <option value="KG2">KG2</option>
                                    <option value="KG3">KG3</option>
                                    <option value="Nursery">Nursery</option>
                                    <option value="1">Grade 1</option>
                                    <option value="2">Grade 2</option>
                                    <option value="3">Grade 3</option>
                                    <option value="4">Grade 4</option>
                                    <option value="5">Grade 5</option>
                                    <option value="6">Grade 6</option>
                                    <option value="7">Grade 7</option>
                                    <option value="8">Grade 8</option>
                                    <option value="9">Grade 9</option>
                                    <option value="10">Grade 10</option>
                                    <option value="11">Grade 11</option>
                                    <option value="12">Grade 12</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Assign Teacher</label>
                                <select class="form-select" name="teacher_id">
                                    <option value="">Select Teacher</option>
                                    <?php foreach($teachers as $teacher): ?>
                                        <option value="<?php echo $teacher['id']; ?>">
                                            <?php echo htmlspecialchars($teacher['full_name']); ?> - <?php echo $teacher['department']; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Credits</label>
                        <input type="number" class="form-control" name="credits" value="1" min="1" max="5">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="add_subject" class="btn btn-primary">Add Subject</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Subject Modal -->
<div class="modal fade" id="editSubjectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" id="edit_subject_id" name="subject_id">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-edit me-2"></i>Edit Subject
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Subject Code *</label>
                                <input type="text" class="form-control" id="edit_subject_code" name="subject_code" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Subject Name *</label>
                                <input type="text" class="form-control" id="edit_subject_name" name="subject_name" required>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea class="form-control" id="edit_description" name="description" rows="3"></textarea>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Grade Level *</label>
                                <select class="form-select" id="edit_grade_level" name="grade_level" required>
                                    <option value="">Select Grade Level</option>
                                    <option value="KG1">KG1</option>
                                    <option value="KG2">KG2</option>
                                    <option value="KG3">KG3</option>
                                    <option value="Nursery">Nursery</option>
                                    <option value="1">Grade 1</option>
                                    <option value="2">Grade 2</option>
                                    <option value="3">Grade 3</option>
                                    <option value="4">Grade 4</option>
                                    <option value="5">Grade 5</option>
                                    <option value="6">Grade 6</option>
                                    <option value="7">Grade 7</option>
                                    <option value="8">Grade 8</option>
                                    <option value="9">Grade 9</option>
                                    <option value="10">Grade 10</option>
                                    <option value="11">Grade 11</option>
                                    <option value="12">Grade 12</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Assign Teacher</label>
                                <select class="form-select" id="edit_teacher_id" name="teacher_id">
                                    <option value="">Select Teacher</option>
                                    <?php foreach($teachers as $teacher): ?>
                                        <option value="<?php echo $teacher['id']; ?>">
                                            <?php echo htmlspecialchars($teacher['full_name']); ?> - <?php echo $teacher['department']; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Credits</label>
                        <input type="number" class="form-control" id="edit_credits" name="credits" min="1" max="5">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="edit_subject" class="btn btn-primary">Update Subject</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Delete Subject Modal -->
<div class="modal fade" id="deleteSubjectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" id="delete_subject_id" name="subject_id">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-trash me-2"></i>Delete Subject
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to delete the subject: <strong id="delete_subject_name"></strong>?</p>
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        <strong>Warning:</strong> This will permanently delete the subject and remove it from:
                        <ul class="mt-2 mb-0">
                            <li>All section assignments</li>
                            <li>Timetable entries</li>
                            <li>Attendance records</li>
                            <li>Marks and grades</li>
                            <li>Study materials</li>
                        </ul>
                    </div>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        This action cannot be undone. Please make sure you want to proceed.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="delete_subject" class="btn btn-danger">Delete Subject</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Add Section Modal -->
<div class="modal fade" id="addSectionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-plus me-2"></i>Add New Section
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Section Name *</label>
                        <input type="text" class="form-control" name="section_name" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Grade Level *</label>
                        <select class="form-select" name="grade_level" required>
                            <option value="">Select Grade Level</option>
                            <option value="KG1">KG1</option>
                            <option value="KG2">KG2</option>
                            <option value="KG3">KG3</option>
                            <option value="1">Grade 1</option>
                            <option value="2">Grade 2</option>
                            <option value="3">Grade 3</option>
                            <option value="4">Grade 4</option>
                            <option value="5">Grade 5</option>
                            <option value="6">Grade 6</option>
                            <option value="7">Grade 7</option>
                            <option value="8">Grade 8</option>
                            <option value="9">Grade 9</option>
                            <option value="10">Grade 10</option>
                            <option value="11">Grade 11</option>
                            <option value="12">Grade 12</option>
                        </select>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Capacity</label>
                                <input type="number" class="form-control" name="capacity" value="25" min="1" max="50">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Room Number</label>
                                <input type="text" class="form-control" name="room_number">
                            </div>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Class Teacher</label>
                        <select class="form-select" name="class_teacher_id">
                            <option value="">Select Class Teacher</option>
                            <?php foreach($teachers as $teacher): ?>
                                <option value="<?php echo $teacher['id']; ?>">
                                    <?php echo htmlspecialchars($teacher['full_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Academic Year</label>
                        <input type="text" class="form-control" name="academic_year" value="<?php echo date('Y'); ?>-<?php echo date('Y')+1; ?>">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="add_section" class="btn btn-success">Add Section</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Section Modal -->
<div class="modal fade" id="editSectionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" id="edit_section_id" name="section_id">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-edit me-2"></i>Edit Section
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Section Name *</label>
                        <input type="text" class="form-control" id="edit_section_name" name="section_name" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Grade Level *</label>
                        <select class="form-select" id="edit_section_grade_level" name="grade_level" required>
                            <option value="">Select Grade Level</option>
                            <option value="KG1">KG1</option>
                            <option value="KG2">KG2</option>
                            <option value="KG3">KG3</option>
                            <option value="1">Grade 1</option>
                            <option value="2">Grade 2</option>
                            <option value="3">Grade 3</option>
                            <option value="4">Grade 4</option>
                            <option value="5">Grade 5</option>
                            <option value="6">Grade 6</option>
                            <option value="7">Grade 7</option>
                            <option value="8">Grade 8</option>
                            <option value="9">Grade 9</option>
                            <option value="10">Grade 10</option>
                            <option value="11">Grade 11</option>
                            <option value="12">Grade 12</option>
                        </select>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Capacity</label>
                                <input type="number" class="form-control" id="edit_capacity" name="capacity" min="1" max="50">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Room Number</label>
                                <input type="text" class="form-control" id="edit_room_number" name="room_number">
                            </div>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Class Teacher</label>
                        <select class="form-select" id="edit_class_teacher_id" name="class_teacher_id">
                            <option value="">Select Class Teacher</option>
                            <?php foreach($teachers as $teacher): ?>
                                <option value="<?php echo $teacher['id']; ?>">
                                    <?php echo htmlspecialchars($teacher['full_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Academic Year</label>
                                <input type="text" class="form-control" id="edit_academic_year" name="academic_year">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Status</label>
                                <select class="form-select" id="edit_status" name="status">
                                    <option value="Active">Active</option>
                                    <option value="Inactive">Inactive</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="edit_section" class="btn btn-success">Update Section</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Delete Section Modal -->
<div class="modal fade" id="deleteSectionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" id="delete_section_id" name="section_id">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-trash me-2"></i>Delete Section
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to delete the section: <strong id="delete_section_name"></strong>?</p>
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        <strong>Warning:</strong> This will permanently delete the section and remove:
                        <ul class="mt-2 mb-0">
                            <li>All subject assignments for this section</li>
                            <li>Timetable entries for this section</li>
                        </ul>
                    </div>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        This action cannot be undone. Please make sure you want to proceed.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="delete_section" class="btn btn-danger">Delete Section</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Assign Subject to Section Modal -->
<div class="modal fade" id="assignSubjectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-link me-2"></i>Assign Subject to Section
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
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
                    
                    <div class="mb-3">
                        <label class="form-label">Subject *</label>
                        <select class="form-select" name="subject_id" required>
                            <option value="">Select Subject</option>
                            <?php foreach($subjects as $subject): ?>
                                <option value="<?php echo $subject['id']; ?>">
                                    <?php echo htmlspecialchars($subject['subject_name']); ?> (<?php echo $subject['grade_level']; ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Teacher</label>
                        <select class="form-select" name="teacher_id">
                            <option value="">Select Teacher</option>
                            <?php foreach($teachers as $teacher): ?>
                                <option value="<?php echo $teacher['id']; ?>">
                                    <?php echo htmlspecialchars($teacher['full_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Periods per Week</label>
                                <input type="number" class="form-control" name="periods_per_week" value="5" min="1" max="10">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Academic Year</label>
                                <input type="text" class="form-control" name="academic_year" value="<?php echo date('Y'); ?>-<?php echo date('Y')+1; ?>">
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="assign_subject_section" class="btn btn-info">Assign Subject</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Remove Assignment Modal -->
<div class="modal fade" id="removeAssignmentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" id="remove_assignment_id" name="assignment_id">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-unlink me-2"></i>Remove Assignment
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to remove the subject assignment for:</p>
                    <p><strong>Section:</strong> <span id="remove_section_name"></span></p>
                    <p><strong>Subject:</strong> <span id="remove_subject_name"></span></p>
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        This will remove the subject from the section's curriculum.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="remove_subject_section" class="btn btn-danger">Remove Assignment</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Enhanced Dashboard Functionality
document.addEventListener('DOMContentLoaded', function() {
    // Auto-refresh dashboard every 5 minutes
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

    // Enhanced search functionality
    const searchConfig = {
        'searchSubjects': 'subjectsTable',
        'searchSections': 'sectionsTable',
        'searchAssignments': 'assignmentsTable'
    };

    for (const [searchId, tableId] of Object.entries(searchConfig)) {
        const searchInput = document.getElementById(searchId);
        if (searchInput) {
            searchInput.addEventListener('input', function() {
                const searchTerm = this.value.toLowerCase();
                const table = document.getElementById(tableId);
                const rows = table.querySelectorAll('tbody tr');
                
                rows.forEach(row => {
                    const text = row.textContent.toLowerCase();
                    row.style.display = text.includes(searchTerm) ? '' : 'none';
                });
            });
        }
    }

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
    document.querySelectorAll('.dashboard-card').forEach(card => {
        card.style.opacity = '0';
        card.style.transform = 'translateY(20px)';
        card.style.transition = 'all 0.6s ease';
        observer.observe(card);
    });
});

// Subject functions
function editSubject(button) {
    const subjectId = button.getAttribute('data-subject-id');
    const subjectCode = button.getAttribute('data-subject-code');
    const subjectName = button.getAttribute('data-subject-name');
    const description = button.getAttribute('data-description');
    const gradeLevel = button.getAttribute('data-grade-level');
    const teacherId = button.getAttribute('data-teacher-id');
    const credits = button.getAttribute('data-credits');

    document.getElementById('edit_subject_id').value = subjectId;
    document.getElementById('edit_subject_code').value = subjectCode;
    document.getElementById('edit_subject_name').value = subjectName;
    document.getElementById('edit_description').value = description;
    document.getElementById('edit_grade_level').value = gradeLevel;
    document.getElementById('edit_teacher_id').value = teacherId;
    document.getElementById('edit_credits').value = credits;
}

function deleteSubject(button) {
    const subjectId = button.getAttribute('data-subject-id');
    const subjectName = button.getAttribute('data-subject-name');
    
    document.getElementById('delete_subject_id').value = subjectId;
    document.getElementById('delete_subject_name').textContent = subjectName;
}

// Section functions
function editSection(button) {
    const sectionId = button.getAttribute('data-section-id');
    const sectionName = button.getAttribute('data-section-name');
    const gradeLevel = button.getAttribute('data-grade-level');
    const capacity = button.getAttribute('data-capacity');
    const classTeacherId = button.getAttribute('data-class-teacher-id');
    const roomNumber = button.getAttribute('data-room-number');
    const academicYear = button.getAttribute('data-academic-year');
    const status = button.getAttribute('data-status');

    document.getElementById('edit_section_id').value = sectionId;
    document.getElementById('edit_section_name').value = sectionName;
    document.getElementById('edit_section_grade_level').value = gradeLevel;
    document.getElementById('edit_capacity').value = capacity;
    document.getElementById('edit_class_teacher_id').value = classTeacherId;
    document.getElementById('edit_room_number').value = roomNumber;
    document.getElementById('edit_academic_year').value = academicYear;
    document.getElementById('edit_status').value = status;
}

function deleteSection(button) {
    const sectionId = button.getAttribute('data-section-id');
    const sectionName = button.getAttribute('data-section-name');
    
    document.getElementById('delete_section_id').value = sectionId;
    document.getElementById('delete_section_name').textContent = sectionName;
}

// Assignment functions
function removeAssignment(button) {
    const assignmentId = button.getAttribute('data-assignment-id');
    const sectionName = button.getAttribute('data-section-name');
    const subjectName = button.getAttribute('data-subject-name');
    
    document.getElementById('remove_assignment_id').value = assignmentId;
    document.getElementById('remove_section_name').textContent = sectionName;
    document.getElementById('remove_subject_name').textContent = subjectName;
}

// Auto-generate subject code
document.querySelector('input[name="subject_name"]')?.addEventListener('blur', function() {
    const subjectName = this.value.trim();
    const subjectCodeInput = document.querySelector('input[name="subject_code"]');
    
    if (subjectName && !subjectCodeInput.value) {
        const code = subjectName.substring(0, 3).toUpperCase() + Math.floor(100 + Math.random() * 900);
        subjectCodeInput.value = code;
    }
});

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
            // Show toast notification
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
</script>

<?php require_once '../includes/footer.php'; ?>