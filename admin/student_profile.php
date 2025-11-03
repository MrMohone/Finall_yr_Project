<?php
require_once '../config.php';
require_once '../includes/auth_check.php';



// Get student ID from URL
$student_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($student_id <= 0) {
    redirect('manage_students.php');
}

$page_title = "Student Profile - Admas Academy";

// Initialize variables
$error = '';
$success = '';

// Handle form submissions for updating student info
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_student'])) {
        $full_name = clean_input($_POST['full_name']);
        $email = clean_input($_POST['email']);
        $phone = clean_input($_POST['phone']);
        $address = clean_input($_POST['address']);
        $parent_name = clean_input($_POST['parent_name']);
        $parent_phone = clean_input($_POST['parent_phone']);
        $date_of_birth = clean_input($_POST['date_of_birth']);
        $gender = clean_input($_POST['gender']);
        $grade_level = clean_input($_POST['grade_level']);
        $section_id = !empty($_POST['section_id']) ? clean_input($_POST['section_id']) : null;
        $status = clean_input($_POST['status']);
        
        try {
            $pdo->beginTransaction();
            
            // Get user_id from student record
            $get_user_stmt = $pdo->prepare("SELECT user_id FROM students WHERE id = ?");
            $get_user_stmt->execute([$student_id]);
            $student = $get_user_stmt->fetch();
            
            if ($student) {
                // Update user table
                $user_stmt = $pdo->prepare("UPDATE users SET full_name = ?, email = ?, phone = ?, address = ?, status = ? WHERE id = ?");
                $user_stmt->execute([$full_name, $email, $phone, $address, $status, $student['user_id']]);
                
                // Update student table
                $student_stmt = $pdo->prepare("UPDATE students SET parent_name = ?, parent_phone = ?, date_of_birth = ?, gender = ?, grade_level = ?, section_id = ? WHERE id = ?");
                $student_stmt->execute([$parent_name, $parent_phone, $date_of_birth, $gender, $grade_level, $section_id, $student_id]);
                
                $pdo->commit();
                $success = "Student information updated successfully!";
            } else {
                $error = "Student not found!";
            }
        } catch(PDOException $e) {
            $pdo->rollBack();
            $error = "Error updating student: " . $e->getMessage();
        }
    }
    
    if (isset($_POST['reset_password'])) {
        try {
            // Get user_id from student record
            $get_user_stmt = $pdo->prepare("SELECT user_id FROM students WHERE id = ?");
            $get_user_stmt->execute([$student_id]);
            $student = $get_user_stmt->fetch();
            
            if ($student) {
                $password_hash = password_hash('password123', PASSWORD_DEFAULT);
                $user_stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
                $user_stmt->execute([$password_hash, $student['user_id']]);
                
                $success = "Password reset successfully! New password: password123";
            } else {
                $error = "Student not found!";
            }
        } catch(PDOException $e) {
            $error = "Error resetting password: " . $e->getMessage();
        }
    }
}

// Fetch student data
try {
    $stmt = $pdo->prepare("
        SELECT s.*, u.email, u.full_name, u.phone, u.address, u.status, u.created_at, 
               u.profile_picture, sec.section_name, sec.room_number,
               t.teacher_id as class_teacher_id, ut.full_name as class_teacher_name
        FROM students s 
        JOIN users u ON s.user_id = u.id 
        LEFT JOIN sections sec ON s.section_id = sec.id
        LEFT JOIN teachers t ON sec.class_teacher_id = t.id
        LEFT JOIN users ut ON t.user_id = ut.id
        WHERE s.id = ?
    ");
    $stmt->execute([$student_id]);
    $student = $stmt->fetch();
    
    if (!$student) {
        $error = "Student not found!";
        redirect('manage_students.php');
    }
    
    // Fetch student's academic records
    $academic_stmt = $pdo->prepare("
        SELECT m.*, s.subject_name, s.subject_code, u.full_name as teacher_name
        FROM marks m
        JOIN subjects s ON m.subject_id = s.id
        LEFT JOIN teachers t ON m.recorded_by = t.id
        LEFT JOIN users u ON t.user_id = u.id
        WHERE m.student_id = ?
        ORDER BY m.created_at DESC
        LIMIT 10
    ");
    $academic_stmt->execute([$student_id]);
    $academic_records = $academic_stmt->fetchAll();
    
    // Fetch attendance records
    $attendance_stmt = $pdo->prepare("
        SELECT a.*, s.subject_name, u.full_name as recorded_by_name
        FROM attendance a
        JOIN subjects s ON a.subject_id = s.id
        LEFT JOIN users u ON a.recorded_by = u.id
        WHERE a.student_id = ?
        ORDER BY a.date DESC, a.created_at DESC
        LIMIT 15
    ");
    $attendance_stmt->execute([$student_id]);
    $attendance_records = $attendance_stmt->fetchAll();
    
    // Calculate attendance statistics
    $attendance_stats_stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total_classes,
            SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) as present_count,
            SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) as absent_count,
            SUM(CASE WHEN status = 'Late' THEN 1 ELSE 0 END) as late_count
        FROM attendance 
        WHERE student_id = ? AND date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
    ");
    $attendance_stats_stmt->execute([$student_id]);
    $attendance_stats = $attendance_stats_stmt->fetch();
    
    // Fetch fee records
    $fee_stmt = $pdo->prepare("
        SELECT fm.*, u.full_name as sent_by_name
        FROM fee_messages fm
        LEFT JOIN users u ON fm.sent_by = u.id
        WHERE fm.student_id = ?
        ORDER BY fm.due_date DESC, fm.sent_at DESC
        LIMIT 10
    ");
    $fee_stmt->execute([$student_id]);
    $fee_records = $fee_stmt->fetchAll();
    
    // Fetch sections for dropdown
    $sections = $pdo->query("SELECT id, section_name, grade_level FROM sections WHERE status = 'Active' ORDER BY grade_level, section_name")->fetchAll();
    
    // Calculate age from date of birth
    $age = null;
    if ($student['date_of_birth']) {
        $birth_date = new DateTime($student['date_of_birth']);
        $today = new DateTime();
        $age = $today->diff($birth_date)->y;
    }
    
} catch(PDOException $e) {
    $error = "Error loading student data: " . $e->getMessage();
}

require_once '../includes/header.php';
?>

<style>
.profile-header {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border-radius: 15px;
    padding: 30px;
    margin-bottom: 30px;
    position: relative;
    overflow: hidden;
}

.profile-header::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1000 100" fill="%23ffffff" opacity="0.1"><polygon points="1000,100 1000,0 0,100"/></svg>');
    background-size: cover;
}

.profile-avatar {
    width: 120px;
    height: 120px;
    border: 4px solid white;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
}

.stats-card {
    border: none;
    border-radius: 15px;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
    transition: all 0.3s ease;
    border-left: 4px solid transparent;
}

.stats-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
}

.info-card {
    border: none;
    border-radius: 15px;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
    transition: all 0.3s ease;
}

.info-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 6px 20px rgba(0, 0, 0, 0.12);
}

.badge-status {
    padding: 8px 16px;
    border-radius: 20px;
    font-weight: 600;
}

.attendance-progress {
    height: 8px;
    border-radius: 4px;
}

.profile-tab-content {
    border-radius: 0 0 15px 15px;
    border: 1px solid #dee2e6;
    border-top: none;
}

.nav-tabs .nav-link {
    border: none;
    padding: 15px 25px;
    font-weight: 600;
    color: #6c757d;
    transition: all 0.3s ease;
}

.nav-tabs .nav-link.active {
    color: #495057;
    background: white;
    border-bottom: 3px solid #667eea;
}

.nav-tabs .nav-link:hover {
    color: #495057;
    background: rgba(102, 126, 234, 0.1);
}

.grade-badge {
    padding: 6px 12px;
    border-radius: 8px;
    font-weight: 600;
    font-size: 0.8rem;
}

.attendance-dot {
    width: 10px;
    height: 10px;
    border-radius: 50%;
    display: inline-block;
    margin-right: 5px;
}

.dot-present { background-color: #28a745; }
.dot-absent { background-color: #dc3545; }
.dot-late { background-color: #ffc107; }

.action-buttons .btn {
    padding: 8px 16px;
    border-radius: 8px;
    font-weight: 600;
    transition: all 0.3s ease;
}

.action-buttons .btn:hover {
    transform: translateY(-2px);
}

.profile-section {
    margin-bottom: 30px;
}

.section-title {
    color: #495057;
    font-weight: 600;
    margin-bottom: 20px;
    padding-bottom: 10px;
    border-bottom: 2px solid #e9ecef;
}

.info-item {
    display: flex;
    justify-content: between;
    margin-bottom: 12px;
    padding: 8px 0;
    border-bottom: 1px solid #f8f9fa;
}

.info-label {
    font-weight: 600;
    color: #6c757d;
    min-width: 140px;
}

.info-value {
    color: #495057;
    flex: 1;
}

.record-card {
    border: none;
    border-radius: 10px;
    margin-bottom: 15px;
    transition: all 0.3s ease;
    border-left: 4px solid #667eea;
}

.record-card:hover {
    transform: translateX(5px);
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
}

.empty-state {
    text-align: center;
    padding: 40px 20px;
    color: #6c757d;
}

.performance-chart {
    background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
    color: white;
    border-radius: 15px;
    padding: 20px;
}

@media (max-width: 768px) {
    .profile-header {
        text-align: center;
        padding: 20px;
    }
    
    .profile-avatar {
        width: 100px;
        height: 100px;
    }
    
    .action-buttons {
        text-align: center;
        margin-top: 15px;
    }
}
</style>

<div class="row">
    <!-- Profile Header -->
    <div class="col-12">
        <div class="profile-header">
            <div class="row align-items-center">
                <div class="col-md-2 text-center text-md-start">
                    <img src="<?php echo $student['profile_picture'] ? '../assets/uploads/profile_photos/' . htmlspecialchars($student['profile_picture']) : '../assets/images/default-avatar.png'; ?>" 
                         alt="Profile Picture" class="profile-avatar rounded-circle">
                </div>
                <div class="col-md-6 text-center text-md-start">
                    <h2 class="mb-2"><?php echo htmlspecialchars($student['full_name']); ?></h2>
                    <p class="mb-1 opacity-75">
                        <i class="fas fa-id-card me-2"></i><?php echo htmlspecialchars($student['student_id']); ?>
                        <?php if ($student['section_name']): ?>
                            | <i class="fas fa-door-open me-1"></i><?php echo htmlspecialchars($student['section_name']); ?>
                        <?php endif; ?>
                    </p>
                    <p class="mb-0 opacity-75">
                        <i class="fas fa-graduation-cap me-2"></i><?php echo htmlspecialchars($student['grade_level']); ?> Student
                        <?php if ($age): ?>
                            | <i class="fas fa-birthday-cake me-2"></i><?php echo $age; ?> years old
                        <?php endif; ?>
                    </p>
                </div>
                <div class="col-md-4 text-center text-md-end action-buttons">
                    <span class="badge-status bg-<?php echo $student['status'] === 'active' ? 'success' : 'danger'; ?> me-2">
                        <?php echo ucfirst($student['status']); ?>
                    </span>
                    <button class="btn btn-light me-2" data-bs-toggle="modal" data-bs-target="#editStudentModal">
                        <i class="fas fa-edit me-1"></i>Edit Profile
                    </button>
                    <button class="btn btn-warning" data-bs-toggle="modal" data-bs-target="#resetPasswordModal">
                        <i class="fas fa-key me-1"></i>Reset Password
                    </button>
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
        <div class="card stats-card border-left-primary h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-grow-1">
                        <h6 class="card-title text-muted mb-2">Attendance Rate</h6>
                        <h3 class="mb-0 text-primary">
                            <?php echo $attendance_stats['total_classes'] > 0 ? round(($attendance_stats['present_count'] / $attendance_stats['total_classes']) * 100) : 0; ?>%
                        </h3>
                        <small class="text-muted">Last 30 days</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-clipboard-check fa-2x text-primary opacity-25"></i>
                    </div>
                </div>
                <div class="mt-3">
                    <div class="progress attendance-progress">
                        <div class="progress-bar bg-primary" style="width: <?php echo $attendance_stats['total_classes'] > 0 ? ($attendance_stats['present_count'] / $attendance_stats['total_classes']) * 100 : 0; ?>%"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card stats-card border-left-success h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-grow-1">
                        <h6 class="card-title text-muted mb-2">Academic Records</h6>
                        <h3 class="mb-0 text-success"><?php echo count($academic_records); ?></h3>
                        <small class="text-muted">Recent assessments</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-chart-line fa-2x text-success opacity-25"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card stats-card border-left-info h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-grow-1">
                        <h6 class="card-title text-muted mb-2">Fee Records</h6>
                        <h3 class="mb-0 text-info"><?php echo count($fee_records); ?></h3>
                        <small class="text-muted">Payment history</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-money-bill-wave fa-2x text-info opacity-25"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card stats-card border-left-warning h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-grow-1">
                        <h6 class="card-title text-muted mb-2">Class Performance</h6>
                        <h3 class="mb-0 text-warning">
                            <?php 
                            if (!empty($academic_records)) {
                                $total_marks = 0;
                                $count = 0;
                                foreach ($academic_records as $record) {
                                    if ($record['marks_obtained'] !== null) {
                                        $total_marks += $record['marks_obtained'];
                                        $count++;
                                    }
                                }
                                echo $count > 0 ? round($total_marks / $count, 1) : 'N/A';
                            } else {
                                echo 'N/A';
                            }
                            ?>
                        </h3>
                        <small class="text-muted">Average marks</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-star fa-2x text-warning opacity-25"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <!-- Left Column - Personal Information -->
    <div class="col-lg-4 mb-4">
        <!-- Personal Information -->
        <div class="card info-card mb-4">
            <div class="card-header bg-white">
                <h5 class="card-title mb-0">
                    <i class="fas fa-user me-2 text-primary"></i>Personal Information
                </h5>
            </div>
            <div class="card-body">
                <div class="info-item">
                    <span class="info-label">Full Name:</span>
                    <span class="info-value"><?php echo htmlspecialchars($student['full_name']); ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">Student ID:</span>
                    <span class="info-value"><?php echo htmlspecialchars($student['student_id']); ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">Email:</span>
                    <span class="info-value"><?php echo htmlspecialchars($student['email']); ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">Phone:</span>
                    <span class="info-value"><?php echo $student['phone'] ? htmlspecialchars($student['phone']) : 'Not provided'; ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">Date of Birth:</span>
                    <span class="info-value">
                        <?php echo $student['date_of_birth'] ? date('M j, Y', strtotime($student['date_of_birth'])) . ' (' . $age . ' years)' : 'Not provided'; ?>
                    </span>
                </div>
                <div class="info-item">
                    <span class="info-label">Gender:</span>
                    <span class="info-value"><?php echo $student['gender'] ? htmlspecialchars($student['gender']) : 'Not specified'; ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">Address:</span>
                    <span class="info-value"><?php echo $student['address'] ? htmlspecialchars($student['address']) : 'Not provided'; ?></span>
                </div>
            </div>
        </div>

        <!-- Parent/Guardian Information -->
        <div class="card info-card mb-4">
            <div class="card-header bg-white">
                <h5 class="card-title mb-0">
                    <i class="fas fa-users me-2 text-success"></i>Parent/Guardian
                </h5>
            </div>
            <div class="card-body">
                <div class="info-item">
                    <span class="info-label">Parent Name:</span>
                    <span class="info-value"><?php echo $student['parent_name'] ? htmlspecialchars($student['parent_name']) : 'Not provided'; ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">Parent Phone:</span>
                    <span class="info-value"><?php echo $student['parent_phone'] ? htmlspecialchars($student['parent_phone']) : 'Not provided'; ?></span>
                </div>
            </div>
        </div>

        <!-- Academic Information -->
        <div class="card info-card">
            <div class="card-header bg-white">
                <h5 class="card-title mb-0">
                    <i class="fas fa-graduation-cap me-2 text-info"></i>Academic Information
                </h5>
            </div>
            <div class="card-body">
                <div class="info-item">
                    <span class="info-label">Grade Level:</span>
                    <span class="info-value"><?php echo htmlspecialchars($student['grade_level']); ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">Section:</span>
                    <span class="info-value">
                        <?php echo $student['section_name'] ? htmlspecialchars($student['section_name']) : 'Not assigned'; ?>
                        <?php if ($student['room_number']): ?>
                            (Room: <?php echo htmlspecialchars($student['room_number']); ?>)
                        <?php endif; ?>
                    </span>
                </div>
                <div class="info-item">
                    <span class="info-label">Class Teacher:</span>
                    <span class="info-value">
                        <?php echo $student['class_teacher_name'] ? htmlspecialchars($student['class_teacher_name']) : 'Not assigned'; ?>
                    </span>
                </div>
                <div class="info-item">
                    <span class="info-label">Account Created:</span>
                    <span class="info-value"><?php echo date('M j, Y', strtotime($student['created_at'])); ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">Status:</span>
                    <span class="info-value">
                        <span class="badge bg-<?php echo $student['status'] === 'active' ? 'success' : 'danger'; ?>">
                            <?php echo ucfirst($student['status']); ?>
                        </span>
                    </span>
                </div>
            </div>
        </div>
    </div>

    <!-- Right Column - Academic Records and Activities -->
    <div class="col-lg-8">
        <!-- Tabs Navigation -->
        <ul class="nav nav-tabs" id="studentTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active" id="academic-tab" data-bs-toggle="tab" data-bs-target="#academic" type="button" role="tab">
                    <i class="fas fa-chart-line me-2"></i>Academic Records
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="attendance-tab" data-bs-toggle="tab" data-bs-target="#attendance" type="button" role="tab">
                    <i class="fas fa-clipboard-check me-2"></i>Attendance
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="fees-tab" data-bs-toggle="tab" data-bs-target="#fees" type="button" role="tab">
                    <i class="fas fa-money-bill-wave me-2"></i>Fee Records
                </button>
            </li>
        </ul>

        <!-- Tab Content -->
        <div class="tab-content profile-tab-content p-4" id="studentTabsContent">
            <!-- Academic Records Tab -->
            <div class="tab-pane fade show active" id="academic" role="tabpanel">
                <h5 class="section-title">Recent Academic Performance</h5>
                
                <?php if (empty($academic_records)): ?>
                    <div class="empty-state">
                        <i class="fas fa-chart-line fa-3x mb-3"></i>
                        <p>No academic records found for this student.</p>
                    </div>
                <?php else: ?>
                    <div class="row">
                        <?php foreach ($academic_records as $record): ?>
                            <div class="col-md-6 mb-3">
                                <div class="card record-card">
                                    <div class="card-body">
                                        <div class="d-flex justify-content-between align-items-start mb-2">
                                            <div>
                                                <h6 class="card-title mb-1"><?php echo htmlspecialchars($record['subject_name']); ?></h6>
                                                <small class="text-muted"><?php echo htmlspecialchars($record['subject_code']); ?></small>
                                            </div>
                                            <span class="grade-badge bg-<?php 
                                                $marks = $record['marks_obtained'];
                                                if ($marks >= 80) echo 'success';
                                                elseif ($marks >= 60) echo 'warning';
                                                else echo 'danger';
                                            ?>">
                                                <?php echo $record['marks_obtained'] !== null ? $record['marks_obtained'] . '/' . $record['total_marks'] : 'N/A'; ?>
                                            </span>
                                        </div>
                                        <p class="card-text mb-2">
                                            <small class="text-muted">
                                                <strong>Type:</strong> <?php echo htmlspecialchars($record['assessment_type']); ?>
                                                <?php if ($record['teacher_name']): ?>
                                                    <br><strong>Teacher:</strong> <?php echo htmlspecialchars($record['teacher_name']); ?>
                                                <?php endif; ?>
                                            </small>
                                        </p>
                                        <?php if ($record['grade']): ?>
                                            <span class="badge bg-info">Grade: <?php echo htmlspecialchars($record['grade']); ?></span>
                                        <?php endif; ?>
                                        <small class="text-muted d-block mt-2">
                                            <i class="fas fa-calendar me-1"></i>
                                            <?php echo date('M j, Y', strtotime($record['created_at'])); ?>
                                        </small>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Attendance Tab -->
            <div class="tab-pane fade" id="attendance" role="tabpanel">
                <h5 class="section-title">Recent Attendance Records</h5>
                
                <?php if (empty($attendance_records)): ?>
                    <div class="empty-state">
                        <i class="fas fa-clipboard-check fa-3x mb-3"></i>
                        <p>No attendance records found for this student.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead class="table-light">
                                <tr>
                                    <th>Date</th>
                                    <th>Subject</th>
                                    <th>Status</th>
                                    <th>Recorded By</th>
                                    <th>Remarks</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($attendance_records as $record): ?>
                                    <tr>
                                        <td><?php echo date('M j, Y', strtotime($record['date'])); ?></td>
                                        <td><?php echo htmlspecialchars($record['subject_name']); ?></td>
                                        <td>
                                            <span class="badge bg-<?php 
                                                switch($record['status']) {
                                                    case 'Present': echo 'success'; break;
                                                    case 'Absent': echo 'danger'; break;
                                                    case 'Late': echo 'warning'; break;
                                                    default: echo 'secondary';
                                                }
                                            ?>">
                                                <span class="attendance-dot dot-<?php echo strtolower($record['status']); ?>"></span>
                                                <?php echo $record['status']; ?>
                                            </span>
                                        </td>
                                        <td><?php echo $record['recorded_by_name'] ? htmlspecialchars($record['recorded_by_name']) : 'System'; ?></td>
                                        <td><?php echo $record['remarks'] ? htmlspecialchars($record['remarks']) : '-'; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Fee Records Tab -->
            <div class="tab-pane fade" id="fees" role="tabpanel">
                <h5 class="section-title">Fee Payment History</h5>
                
                <?php if (empty($fee_records)): ?>
                    <div class="empty-state">
                        <i class="fas fa-money-bill-wave fa-3x mb-3"></i>
                        <p>No fee records found for this student.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead class="table-light">
                                <tr>
                                    <th>Amount</th>
                                    <th>Due Date</th>
                                    <th>Status</th>
                                    <th>Sent By</th>
                                    <th>Date Sent</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($fee_records as $fee): ?>
                                    <tr>
                                        <td>
                                            <strong>ETB <?php echo number_format($fee['amount'], 2); ?></strong>
                                        </td>
                                        <td><?php echo date('M j, Y', strtotime($fee['due_date'])); ?></td>
                                        <td>
                                            <span class="badge bg-<?php 
                                                switch($fee['status']) {
                                                    case 'Paid': echo 'success'; break;
                                                    case 'Pending': echo 'warning'; break;
                                                    case 'Overdue': echo 'danger'; break;
                                                    default: echo 'secondary';
                                                }
                                            ?>">
                                                <?php echo $fee['status']; ?>
                                            </span>
                                        </td>
                                        <td><?php echo $fee['sent_by_name'] ? htmlspecialchars($fee['sent_by_name']) : 'System'; ?></td>
                                        <td><?php echo date('M j, Y', strtotime($fee['sent_at'])); ?></td>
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

<!-- Edit Student Modal -->
<div class="modal fade" id="editStudentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-edit me-2"></i>Edit Student Information
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Full Name *</label>
                                <input type="text" class="form-control" name="full_name" value="<?php echo htmlspecialchars($student['full_name']); ?>" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Email Address *</label>
                                <input type="email" class="form-control" name="email" value="<?php echo htmlspecialchars($student['email']); ?>" required>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Phone</label>
                                <input type="tel" class="form-control" name="phone" value="<?php echo htmlspecialchars($student['phone']); ?>">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Date of Birth</label>
                                <input type="date" class="form-control" name="date_of_birth" value="<?php echo $student['date_of_birth']; ?>">
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Gender</label>
                                <select class="form-select" name="gender">
                                    <option value="">Select Gender</option>
                                    <option value="Male" <?php echo $student['gender'] === 'Male' ? 'selected' : ''; ?>>Male</option>
                                    <option value="Female" <?php echo $student['gender'] === 'Female' ? 'selected' : ''; ?>>Female</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Grade Level *</label>
                                <select class="form-select" name="grade_level" required>
                                    <option value="">Select Grade Level</option>
                                    <option value="KG1" <?php echo $student['grade_level'] === 'KG1' ? 'selected' : ''; ?>>KG1</option>
                                    <option value="KG2" <?php echo $student['grade_level'] === 'KG2' ? 'selected' : ''; ?>>KG2</option>
                                    <option value="KG3" <?php echo $student['grade_level'] === 'KG3' ? 'selected' : ''; ?>>KG3</option>
                                    <option value="1" <?php echo $student['grade_level'] === '1' ? 'selected' : ''; ?>>Grade 1</option>
                                    <option value="2" <?php echo $student['grade_level'] === '2' ? 'selected' : ''; ?>>Grade 2</option>
                                    <option value="3" <?php echo $student['grade_level'] === '3' ? 'selected' : ''; ?>>Grade 3</option>
                                    <option value="4" <?php echo $student['grade_level'] === '4' ? 'selected' : ''; ?>>Grade 4</option>
                                    <option value="5" <?php echo $student['grade_level'] === '5' ? 'selected' : ''; ?>>Grade 5</option>
                                    <option value="6" <?php echo $student['grade_level'] === '6' ? 'selected' : ''; ?>>Grade 6</option>
                                    <option value="7" <?php echo $student['grade_level'] === '7' ? 'selected' : ''; ?>>Grade 7</option>
                                    <option value="8" <?php echo $student['grade_level'] === '8' ? 'selected' : ''; ?>>Grade 8</option>
                                    <option value="9" <?php echo $student['grade_level'] === '9' ? 'selected' : ''; ?>>Grade 9</option>
                                    <option value="10" <?php echo $student['grade_level'] === '10' ? 'selected' : ''; ?>>Grade 10</option>
                                    <option value="11" <?php echo $student['grade_level'] === '11' ? 'selected' : ''; ?>>Grade 11</option>
                                    <option value="12" <?php echo $student['grade_level'] === '12' ? 'selected' : ''; ?>>Grade 12</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Section</label>
                                <select class="form-select" name="section_id">
                                    <option value="">Select Section</option>
                                    <?php foreach($sections as $section): ?>
                                        <option value="<?php echo $section['id']; ?>" <?php echo $student['section_id'] == $section['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($section['section_name']); ?> (<?php echo $section['grade_level']; ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Status</label>
                                <select class="form-select" name="status">
                                    <option value="active" <?php echo $student['status'] === 'active' ? 'selected' : ''; ?>>Active</option>
                                    <option value="inactive" <?php echo $student['status'] === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Address</label>
                        <textarea class="form-control" name="address" rows="3"><?php echo htmlspecialchars($student['address']); ?></textarea>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Parent Name</label>
                                <input type="text" class="form-control" name="parent_name" value="<?php echo htmlspecialchars($student['parent_name']); ?>">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Parent Phone</label>
                                <input type="tel" class="form-control" name="parent_phone" value="<?php echo htmlspecialchars($student['parent_phone']); ?>">
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="update_student" class="btn btn-primary">Update Information</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Reset Password Modal -->
<div class="modal fade" id="resetPasswordModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header bg-warning text-dark">
                    <h5 class="modal-title">
                        <i class="fas fa-key me-2"></i>Reset Password
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Reset password for student: <strong><?php echo htmlspecialchars($student['full_name']); ?></strong></p>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        Password will be reset to: <strong>password123</strong>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="reset_password" class="btn btn-warning">Reset Password</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Initialize tab functionality
    const triggerTabList = [].slice.call(document.querySelectorAll('#studentTabs button'));
    triggerTabList.forEach(function (triggerEl) {
        const tabTrigger = new bootstrap.Tab(triggerEl);
        
        triggerEl.addEventListener('click', function (event) {
            event.preventDefault();
            tabTrigger.show();
        });
    });

    // Add animation to cards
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

    // Observe all cards
    document.querySelectorAll('.stats-card, .info-card, .record-card').forEach(card => {
        card.style.opacity = '0';
        card.style.transform = 'translateY(20px)';
        card.style.transition = 'all 0.6s ease';
        observer.observe(card);
    });

    // Auto-format phone numbers
    document.querySelectorAll('input[type="tel"]').forEach(input => {
        input.addEventListener('input', function() {
            this.value = this.value.replace(/[^0-9+]/g, '');
        });
    });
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