<?php
require_once '../config.php';
require_once '../includes/auth_check.php';

// Ensure only admin/owner can access
if (!has_role(['admin', 'owner'])) {
    redirect('../index.php');
}

$page_title = "Manage Students - Admas Academy";

// Initialize variables
$error = '';
$success = '';
$search = '';
$grade_filter = '';
$section_filter = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_student'])) {
        // Add new student
        $full_name = clean_input($_POST['full_name']);
        $email = clean_input($_POST['email']);
        $student_id = clean_input($_POST['student_id']);
        $grade_level = clean_input($_POST['grade_level']);
        $section_id = !empty($_POST['section_id']) ? clean_input($_POST['section_id']) : null;
        $parent_name = clean_input($_POST['parent_name']);
        $parent_phone = clean_input($_POST['parent_phone']);
        $date_of_birth = clean_input($_POST['date_of_birth']);
        $gender = clean_input($_POST['gender']);
        $phone = clean_input($_POST['phone']);
        $address = clean_input($_POST['address']);
        
        try {
            $pdo->beginTransaction();
            
            // Create user account first
            $password_hash = password_hash('password123', PASSWORD_DEFAULT);
            $user_stmt = $pdo->prepare("INSERT INTO users (email, password, full_name, role, phone, address, status) VALUES (?, ?, ?, 'student', ?, ?, 'active')");
            $user_stmt->execute([$email, $password_hash, $full_name, $phone, $address]);
            $user_id = $pdo->lastInsertId();
            
            // Create student record
            $student_stmt = $pdo->prepare("INSERT INTO students (user_id, student_id, grade_level, section_id, parent_name, parent_phone, date_of_birth, gender) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $student_stmt->execute([$user_id, $student_id, $grade_level, $section_id, $parent_name, $parent_phone, $date_of_birth, $gender]);
            
            $pdo->commit();
            $success = "Student added successfully! Default password: password123";
        } catch(PDOException $e) {
            $pdo->rollBack();
            if ($e->getCode() == 23000) {
                $error = "Email or Student ID already exists!";
            } else {
                $error = "Error adding student: " . $e->getMessage();
            }
        }
    }
    elseif (isset($_POST['update_student'])) {
        // Update student
        $id = $_POST['student_id'];
        $full_name = clean_input($_POST['full_name']);
        $email = clean_input($_POST['email']);
        $student_id = clean_input($_POST['student_id_number']);
        $grade_level = clean_input($_POST['grade_level']);
        $section_id = !empty($_POST['section_id']) ? clean_input($_POST['section_id']) : null;
        $parent_name = clean_input($_POST['parent_name']);
        $parent_phone = clean_input($_POST['parent_phone']);
        $date_of_birth = clean_input($_POST['date_of_birth']);
        $gender = clean_input($_POST['gender']);
        $phone = clean_input($_POST['phone']);
        $address = clean_input($_POST['address']);
        $status = clean_input($_POST['status']);
        
        try {
            $pdo->beginTransaction();
            
            // Get user_id from student record
            $get_user_stmt = $pdo->prepare("SELECT user_id FROM students WHERE id = ?");
            $get_user_stmt->execute([$id]);
            $student = $get_user_stmt->fetch();
            
            if ($student) {
                // Update user table
                $user_stmt = $pdo->prepare("UPDATE users SET email = ?, full_name = ?, phone = ?, address = ?, status = ? WHERE id = ?");
                $user_stmt->execute([$email, $full_name, $phone, $address, $status, $student['user_id']]);
                
                // Update student table
                $student_stmt = $pdo->prepare("UPDATE students SET student_id = ?, grade_level = ?, section_id = ?, parent_name = ?, parent_phone = ?, date_of_birth = ?, gender = ? WHERE id = ?");
                $student_stmt->execute([$student_id, $grade_level, $section_id, $parent_name, $parent_phone, $date_of_birth, $gender, $id]);
                
                $pdo->commit();
                $success = "Student updated successfully!";
            } else {
                $error = "Student not found!";
            }
        } catch(PDOException $e) {
            $pdo->rollBack();
            $error = "Error updating student: " . $e->getMessage();
        }
    }
    elseif (isset($_POST['delete_student'])) {
        // Delete student
        $id = $_POST['student_id'];
        
        try {
            $pdo->beginTransaction();
            
            // Get user_id first
            $get_user_stmt = $pdo->prepare("SELECT user_id FROM students WHERE id = ?");
            $get_user_stmt->execute([$id]);
            $student = $get_user_stmt->fetch();
            
            if ($student) {
                // Check if student has any records that might cause foreign key constraints
                $tables_to_check = [
                    'attendance' => 'student_id',
                    'marks' => 'student_id',
                    'fee_messages' => 'student_id',
                    'bus_requests' => 'student_id'
                ];
                
                $has_records = false;
                foreach ($tables_to_check as $table => $column) {
                    $check_stmt = $pdo->prepare("SELECT COUNT(*) FROM $table WHERE $column = ?");
                    $check_stmt->execute([$id]);
                    if ($check_stmt->fetchColumn() > 0) {
                        $has_records = true;
                        break;
                    }
                }
                
                if ($has_records) {
                    $error = "Cannot delete student. Student has records in attendance, marks, fees, or bus requests. Please archive instead.";
                } else {
                    // Delete student record
                    $delete_stmt = $pdo->prepare("DELETE FROM students WHERE id = ?");
                    $delete_stmt->execute([$id]);
                    
                    // Also delete user account
                    $delete_user_stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
                    $delete_user_stmt->execute([$student['user_id']]);
                    
                    $pdo->commit();
                    $success = "Student deleted successfully!";
                }
            } else {
                $error = "Student not found!";
            }
        } catch(PDOException $e) {
            $pdo->rollBack();
            $error = "Error deleting student: " . $e->getMessage();
        }
    }
    elseif (isset($_POST['reset_password'])) {
        // Reset student password
        $id = $_POST['student_id'];
        
        try {
            // Get user_id from student record
            $get_user_stmt = $pdo->prepare("SELECT user_id FROM students WHERE id = ?");
            $get_user_stmt->execute([$id]);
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

// Handle search and filters
$search = $_GET['search'] ?? '';
$grade_filter = $_GET['grade'] ?? '';
$section_filter = $_GET['section'] ?? '';

// Build query for fetching students
$query = "SELECT s.*, u.email, u.full_name, u.phone, u.address, u.status, u.created_at,
          sec.section_name, sec.room_number,
          (SELECT COUNT(*) FROM attendance att WHERE att.student_id = s.id AND DATE(att.created_at) = CURDATE()) as today_attendance,
          (SELECT COUNT(*) FROM marks m WHERE m.student_id = s.id) as total_marks,
          (SELECT COUNT(*) FROM fee_messages fm WHERE fm.student_id = s.id AND fm.status = 'Pending') as pending_fees
          FROM students s 
          JOIN users u ON s.user_id = u.id 
          LEFT JOIN sections sec ON s.section_id = sec.id
          WHERE 1=1";

$params = [];

if (!empty($search)) {
    $query .= " AND (u.full_name LIKE ? OR s.student_id LIKE ? OR u.email LIKE ? OR s.parent_name LIKE ? OR s.parent_phone LIKE ?)";
    $search_term = "%$search%";
    $params = array_merge($params, [$search_term, $search_term, $search_term, $search_term, $search_term]);
}

if (!empty($grade_filter)) {
    $query .= " AND s.grade_level = ?";
    $params[] = $grade_filter;
}

if (!empty($section_filter)) {
    $query .= " AND s.section_id = ?";
    $params[] = $section_filter;
}

$query .= " ORDER BY s.grade_level, u.full_name ASC";

// Fetch students
try {
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $students = $stmt->fetchAll();
} catch(PDOException $e) {
    $error = "Error fetching students: " . $e->getMessage();
    $students = [];
}

// Get sections and grades for filters
try {
    $sections = $pdo->query("SELECT id, section_name, grade_level, room_number FROM sections WHERE status = 'Active' ORDER BY grade_level, section_name")->fetchAll();
    $grades = $pdo->query("SELECT DISTINCT grade_level FROM students WHERE grade_level IS NOT NULL ORDER BY grade_level")->fetchAll(PDO::FETCH_COLUMN);
} catch(PDOException $e) {
    $sections = $grades = [];
}

// Get student statistics
try {
    $total_students = $pdo->query("SELECT COUNT(*) FROM students")->fetchColumn();
    $active_students = $pdo->query("SELECT COUNT(*) FROM students s JOIN users u ON s.user_id = u.id WHERE u.status = 'active'")->fetchColumn();
    $nursery_students = $pdo->query("SELECT COUNT(*) FROM students WHERE grade_level IN ('KG1', 'KG2', 'KG3', 'Nursery')")->fetchColumn();
    $today_attendance = $pdo->query("SELECT COUNT(DISTINCT student_id) FROM attendance WHERE DATE(created_at) = CURDATE()")->fetchColumn();
    
    // Grade distribution
    $grade_distribution = $pdo->query("
        SELECT grade_level, COUNT(*) as count, 
               ROUND((COUNT(*) * 100.0 / (SELECT COUNT(*) FROM students)), 1) as percentage
        FROM students 
        WHERE grade_level IS NOT NULL 
        GROUP BY grade_level 
        ORDER BY grade_level
    ")->fetchAll();
    
    // Gender distribution
    $gender_distribution = $pdo->query("
        SELECT gender, COUNT(*) as count 
        FROM students 
        WHERE gender IS NOT NULL 
        GROUP BY gender
    ")->fetchAll(PDO::FETCH_KEY_PAIR);

} catch(PDOException $e) {
    $total_students = $active_students = $nursery_students = $today_attendance = 0;
    $grade_distribution = $gender_distribution = [];
}

require_once '../includes/header.php';
?>

<style>
.students-card {
    border: none;
    border-radius: 15px;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
    transition: all 0.3s ease;
    border-left: 4px solid transparent;
}

.students-card:hover {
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

.student-card {
    border: none;
    border-radius: 12px;
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
}

.student-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    width: 4px;
    height: 100%;
}

.student-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
}

.student-card-primary::before { background: #3498db; }
.student-card-success::before { background: #27ae60; }
.student-card-warning::before { background: #f39c12; }
.student-card-info::before { background: #17a2b8; }

.student-avatar {
    width: 60px;
    height: 60px;
    border-radius: 50%;
    object-fit: cover;
    border: 3px solid #fff;
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
}

.grade-badge {
    border-radius: 8px;
    padding: 5px 12px;
    font-size: 0.75rem;
    font-weight: 600;
}

.section-badge {
    background: #e9ecef;
    color: #495057;
    border-radius: 6px;
    padding: 3px 8px;
    font-size: 0.7rem;
}

.student-stats {
    font-size: 0.8rem;
}

.progress-sm {
    height: 6px;
}

.action-buttons .btn {
    padding: 0.25rem 0.5rem;
    font-size: 0.75rem;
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

/* Gender icons */
.gender-male { color: #3498db; }
.gender-female { color: #e83e8c; }

/* Responsive adjustments */
@media (max-width: 768px) {
    .student-card {
        margin-bottom: 15px;
    }
    
    .student-avatar {
        width: 50px;
        height: 50px;
    }
}
</style>

<div class="row">
    <!-- Header Section -->
    <div class="col-12 mb-4">
        <div class="card header-card">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h3 class="card-title text-white mb-2">🎓 Student Management</h3>
                        <p class="card-text text-white opacity-75 mb-0">
                            Manage all student records, profiles, and academic information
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
                                    <h4 class="mb-0 text-white"><?php echo $total_students; ?></h4>
                                    <small class="text-white">Total</small>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0 text-white"><?php echo $active_students; ?></h4>
                                    <small class="text-white">Active</small>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0 text-white"><?php echo $nursery_students; ?></h4>
                                    <small class="text-white">Nursery</small>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0 text-white"><?php echo $today_attendance; ?></h4>
                                    <small class="text-white">Present</small>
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
                        <h6 class="card-title text-muted mb-2">Total Students</h6>
                        <h3 class="mb-0 text-primary"><?php echo $total_students; ?></h3>
                        <small class="text-muted">All registered students</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-user-graduate fa-2x text-primary opacity-25"></i>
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
                        <h6 class="card-title text-muted mb-2">Active Students</h6>
                        <h3 class="mb-0 text-success"><?php echo $active_students; ?></h3>
                        <small class="text-muted">Currently enrolled</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-user-check fa-2x text-success opacity-25"></i>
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
                        <h6 class="card-title text-muted mb-2">Nursery Students</h6>
                        <h3 class="mb-0 text-info"><?php echo $nursery_students; ?></h3>
                        <small class="text-muted">KG1, KG2, KG3</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-school fa-2x text-info opacity-25"></i>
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
                        <h6 class="card-title text-muted mb-2">Today's Attendance</h6>
                        <h3 class="mb-0 text-warning"><?php echo $today_attendance; ?></h3>
                        <small class="text-muted">Students present today</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-clipboard-check fa-2x text-warning opacity-25"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Distribution Stats -->
<div class="row mb-4">
    <div class="col-md-6">
        <div class="card students-card">
            <div class="card-header bg-white">
                <h6 class="mb-0"><i class="fas fa-chart-pie me-2 text-primary"></i>Grade Distribution</h6>
            </div>
            <div class="card-body">
                <?php if (empty($grade_distribution)): ?>
                    <p class="text-muted text-center">No grade distribution data</p>
                <?php else: ?>
                    <?php foreach ($grade_distribution as $grade): ?>
                        <div class="mb-3">
                            <div class="d-flex justify-content-between mb-1">
                                <span class="text-muted"><?php echo $grade['grade_level']; ?></span>
                                <span class="fw-bold"><?php echo $grade['count']; ?> (<?php echo $grade['percentage']; ?>%)</span>
                            </div>
                            <div class="progress progress-sm">
                                <div class="progress-bar bg-primary" style="width: <?php echo $grade['percentage']; ?>%"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card students-card">
            <div class="card-header bg-white">
                <h6 class="mb-0"><i class="fas fa-venus-mars me-2 text-success"></i>Gender Distribution</h6>
            </div>
            <div class="card-body">
                <?php if (empty($gender_distribution)): ?>
                    <p class="text-muted text-center">No gender distribution data</p>
                <?php else: ?>
                    <div class="row text-center">
                        <div class="col-6">
                            <div class="mb-3">
                                <i class="fas fa-male fa-2x gender-male mb-2"></i>
                                <h4 class="text-primary"><?php echo $gender_distribution['Male'] ?? 0; ?></h4>
                                <small class="text-muted">Male Students</small>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="mb-3">
                                <i class="fas fa-female fa-2x gender-female mb-2"></i>
                                <h4 class="text-pink"><?php echo $gender_distribution['Female'] ?? 0; ?></h4>
                                <small class="text-muted">Female Students</small>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Filters and Actions -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card filter-card">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h6 class="card-title text-white mb-3"><i class="fas fa-filter me-2"></i>Filter Students</h6>
                        <form method="GET" class="row g-2">
                            <div class="col-md-3">
                                <input type="text" class="form-control" name="search" placeholder="Search students..." value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                            <div class="col-md-3">
                                <select class="form-select" name="grade">
                                    <option value="">All Grades</option>
                                    <?php foreach ($grades as $grade): ?>
                                        <option value="<?php echo $grade; ?>" <?php echo $grade_filter === $grade ? 'selected' : ''; ?>>
                                            <?php echo $grade; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <select class="form-select" name="section">
                                    <option value="">All Sections</option>
                                    <?php foreach ($sections as $section): ?>
                                        <option value="<?php echo $section['id']; ?>" <?php echo $section_filter == $section['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($section['section_name']); ?> (<?php echo $section['grade_level']; ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <div class="d-flex gap-2">
                                    <button type="submit" class="btn btn-light btn-sm w-100">
                                        <i class="fas fa-search me-1"></i>Search
                                    </button>
                                    <a href="manage_students.php" class="btn btn-outline-light btn-sm">
                                        <i class="fas fa-times me-1"></i>Clear
                                    </a>
                                </div>
                            </div>
                        </form>
                    </div>
                    <div class="col-md-4 text-end">
                        <button class="btn btn-light" data-bs-toggle="modal" data-bs-target="#addStudentModal">
                            <i class="fas fa-user-plus me-1"></i>Add Student
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Students Grid -->
<div class="row">
    <?php if (empty($students)): ?>
        <div class="col-12">
            <div class="card students-card">
                <div class="card-body">
                    <div class="empty-state">
                        <i class="fas fa-user-graduate fa-4x text-muted mb-3"></i>
                        <h5 class="text-muted">No Students Found</h5>
                        <p class="text-muted mb-4">Get started by adding your first student to the system.</p>
                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addStudentModal">
                            <i class="fas fa-plus me-2"></i>Add First Student
                        </button>
                    </div>
                </div>
            </div>
        </div>
    <?php else: ?>
        <?php 
        $color_classes = ['primary', 'success', 'warning', 'info'];
        foreach ($students as $index => $student): 
            $color_class = $color_classes[$index % count($color_classes)];
        ?>
        <div class="col-xl-4 col-lg-6 col-md-6 mb-4">
            <div class="card student-card student-card-<?php echo $color_class; ?> h-100 fade-in-up">
                <div class="card-body">
                    <div class="d-flex align-items-start mb-3">
                        <img src="../assets/images/default-avatar.png" alt="Student Avatar" class="student-avatar me-3">
                        <div class="flex-grow-1">
                            <h6 class="card-title mb-1"><?php echo htmlspecialchars($student['full_name']); ?></h6>
                            <p class="text-muted small mb-1"><?php echo htmlspecialchars($student['student_id']); ?></p>
                            <div class="d-flex gap-2 mb-2">
                                <span class="badge grade-badge bg-<?php echo $color_class; ?>">
                                    <?php echo $student['grade_level']; ?>
                                </span>
                                <?php if ($student['section_name']): ?>
                                    <span class="badge section-badge">
                                        <?php echo $student['section_name']; ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="flex-shrink-0">
                            <span class="badge bg-<?php echo $student['status'] === 'active' ? 'success' : 'danger'; ?>">
                                <?php echo ucfirst($student['status']); ?>
                            </span>
                        </div>
                    </div>
                    
                    <div class="student-stats mb-3">
                        <div class="row text-center">
                            <div class="col-4">
                                <small class="text-muted d-block">Attendance</small>
                                <span class="fw-bold <?php echo $student['today_attendance'] > 0 ? 'text-success' : 'text-danger'; ?>">
                                    <?php echo $student['today_attendance'] > 0 ? 'Present' : 'Absent'; ?>
                                </span>
                            </div>
                            <div class="col-4">
                                <small class="text-muted d-block">Marks</small>
                                <span class="fw-bold"><?php echo $student['total_marks']; ?></span>
                            </div>
                            <div class="col-4">
                                <small class="text-muted d-block">Fees Due</small>
                                <span class="fw-bold <?php echo $student['pending_fees'] > 0 ? 'text-danger' : 'text-success'; ?>">
                                    <?php echo $student['pending_fees']; ?>
                                </span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="student-info mb-3">
                        <div class="d-flex align-items-center mb-1">
                            <i class="fas <?php echo $student['gender'] === 'Male' ? 'fa-male gender-male' : 'fa-female gender-female'; ?> me-2"></i>
                            <small class="text-muted"><?php echo $student['gender']; ?></small>
                        </div>
                        <div class="d-flex align-items-center mb-1">
                            <i class="fas fa-birthday-cake me-2 text-muted"></i>
                            <small class="text-muted">
                                <?php 
                                $birthday = new DateTime($student['date_of_birth']);
                                $today = new DateTime();
                                $age = $today->diff($birthday)->y;
                                echo $age . ' years old';
                                ?>
                            </small>
                        </div>
                        <div class="d-flex align-items-center">
                            <i class="fas fa-user-friends me-2 text-muted"></i>
                            <small class="text-muted">Parent: <?php echo htmlspecialchars($student['parent_name']); ?></small>
                        </div>
                    </div>
                    
                    <div class="action-buttons d-flex justify-content-between">
                        <button class="btn btn-outline-primary btn-sm" 
                                data-bs-toggle="modal" 
                                data-bs-target="#editStudentModal"
                                data-student-id="<?php echo $student['id']; ?>"
                                data-full-name="<?php echo htmlspecialchars($student['full_name']); ?>"
                                data-email="<?php echo htmlspecialchars($student['email']); ?>"
                                data-student-id-number="<?php echo htmlspecialchars($student['student_id']); ?>"
                                data-grade-level="<?php echo htmlspecialchars($student['grade_level']); ?>"
                                data-section-id="<?php echo $student['section_id']; ?>"
                                data-parent-name="<?php echo htmlspecialchars($student['parent_name']); ?>"
                                data-parent-phone="<?php echo htmlspecialchars($student['parent_phone']); ?>"
                                data-date-of-birth="<?php echo $student['date_of_birth']; ?>"
                                data-gender="<?php echo htmlspecialchars($student['gender']); ?>"
                                data-phone="<?php echo htmlspecialchars($student['phone']); ?>"
                                data-address="<?php echo htmlspecialchars($student['address']); ?>"
                                data-status="<?php echo htmlspecialchars($student['status']); ?>"
                                onclick="editStudent(this)">
                            <i class="fas fa-edit"></i> Edit
                        </button>
                        <button class="btn btn-outline-warning btn-sm" 
                                data-bs-toggle="modal" 
                                data-bs-target="#resetPasswordModal"
                                data-student-id="<?php echo $student['id']; ?>"
                                data-student-name="<?php echo htmlspecialchars($student['full_name']); ?>"
                                onclick="resetPassword(this)">
                            <i class="fas fa-key"></i> Reset PW
                        </button>
                        <button class="btn btn-outline-danger btn-sm" 
                                data-bs-toggle="modal" 
                                data-bs-target="#deleteStudentModal"
                                data-student-id="<?php echo $student['id']; ?>"
                                data-student-name="<?php echo htmlspecialchars($student['full_name']); ?>"
                                onclick="deleteStudent(this)">
                            <i class="fas fa-trash"></i> Delete
                        </button>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<!-- Pagination -->
<?php if (!empty($students)): ?>
<div class="row mt-4">
    <div class="col-12">
        <div class="card students-card">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-md-6">
                        <p class="text-muted mb-0">
                            Showing <?php echo count($students); ?> of <?php echo $total_students; ?> students
                        </p>
                    </div>
                    <div class="col-md-6">
                        <nav aria-label="Student pagination">
                            <ul class="pagination justify-content-end mb-0">
                                <li class="page-item disabled">
                                    <a class="page-link" href="#" tabindex="-1">Previous</a>
                                </li>
                                <li class="page-item active"><a class="page-link" href="#">1</a></li>
                                <li class="page-item"><a class="page-link" href="#">2</a></li>
                                <li class="page-item"><a class="page-link" href="#">3</a></li>
                                <li class="page-item">
                                    <a class="page-link" href="#">Next</a>
                                </li>
                            </ul>
                        </nav>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Add Student Modal -->
<div class="modal fade" id="addStudentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-user-plus me-2"></i>Add New Student
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Full Name *</label>
                                <input type="text" class="form-control" name="full_name" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Email Address *</label>
                                <input type="email" class="form-control" name="email" required>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Student ID *</label>
                                <input type="text" class="form-control" name="student_id" required>
                            </div>
                        </div>
                        <div class="col-md-6">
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
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Section</label>
                                <select class="form-select" name="section_id">
                                    <option value="">Select Section</option>
                                    <?php foreach($sections as $section): ?>
                                        <option value="<?php echo $section['id']; ?>">
                                            <?php echo htmlspecialchars($section['section_name']); ?> (<?php echo $section['grade_level']; ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Date of Birth *</label>
                                <input type="date" class="form-control" name="date_of_birth" required>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Gender *</label>
                                <select class="form-select" name="gender" required>
                                    <option value="">Select Gender</option>
                                    <option value="Male">Male</option>
                                    <option value="Female">Female</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Phone</label>
                                <input type="tel" class="form-control" name="phone">
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Parent Name *</label>
                                <input type="text" class="form-control" name="parent_name" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Parent Phone *</label>
                                <input type="tel" class="form-control" name="parent_phone" required>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Address</label>
                        <textarea class="form-control" name="address" rows="3"></textarea>
                    </div>

                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        Default password will be set to: <strong>password123</strong>. Student will be prompted to change it on first login.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="add_student" class="btn btn-primary">Add Student</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Student Modal -->
<div class="modal fade" id="editStudentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" id="edit_student_id" name="student_id">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-edit me-2"></i>Edit Student
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Full Name *</label>
                                <input type="text" class="form-control" id="edit_full_name" name="full_name" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Email Address *</label>
                                <input type="email" class="form-control" id="edit_email" name="email" required>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Student ID *</label>
                                <input type="text" class="form-control" id="edit_student_id_number" name="student_id_number" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Grade Level *</label>
                                <select class="form-select" id="edit_grade_level" name="grade_level" required>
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
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Section</label>
                                <select class="form-select" id="edit_section_id" name="section_id">
                                    <option value="">Select Section</option>
                                    <?php foreach($sections as $section): ?>
                                        <option value="<?php echo $section['id']; ?>">
                                            <?php echo htmlspecialchars($section['section_name']); ?> (<?php echo $section['grade_level']; ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Date of Birth *</label>
                                <input type="date" class="form-control" id="edit_date_of_birth" name="date_of_birth" required>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Gender *</label>
                                <select class="form-select" id="edit_gender" name="gender" required>
                                    <option value="">Select Gender</option>
                                    <option value="Male">Male</option>
                                    <option value="Female">Female</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Phone</label>
                                <input type="tel" class="form-control" id="edit_phone" name="phone">
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Parent Name *</label>
                                <input type="text" class="form-control" id="edit_parent_name" name="parent_name" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Parent Phone *</label>
                                <input type="tel" class="form-control" id="edit_parent_phone" name="parent_phone" required>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Address</label>
                        <textarea class="form-control" id="edit_address" name="address" rows="3"></textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Status</label>
                        <select class="form-select" id="edit_status" name="status">
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="update_student" class="btn btn-primary">Update Student</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Delete Student Modal -->
<div class="modal fade" id="deleteStudentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" id="delete_student_id" name="student_id">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-trash me-2"></i>Delete Student
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to delete the student: <strong id="delete_student_name"></strong>?</p>
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        This action cannot be undone. All student records will be permanently deleted.
                    </div>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        Note: Student cannot be deleted if they have attendance, marks, fees, or bus request records.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="delete_student" class="btn btn-danger">Delete Student</button>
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
                <input type="hidden" id="reset_student_id" name="student_id">
                <div class="modal-header bg-warning text-dark">
                    <h5 class="modal-title">
                        <i class="fas fa-key me-2"></i>Reset Password
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Reset password for student: <strong id="reset_student_name"></strong></p>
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
// Enhanced Student Management Functionality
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

    // Add animation to student cards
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

    // Observe all student cards
    document.querySelectorAll('.student-card').forEach(card => {
        card.style.opacity = '0';
        card.style.transform = 'translateY(20px)';
        card.style.transition = 'all 0.6s ease';
        observer.observe(card);
    });

    // Auto-submit filters on change
    document.querySelectorAll('select[name="grade"], select[name="section"]').forEach(select => {
        select.addEventListener('change', function() {
            this.form.submit();
        });
    });

    // Search with debounce
    let searchTimeout;
    document.querySelector('input[name="search"]')?.addEventListener('input', function() {
        clearTimeout(searchTimeout);
        searchTimeout = setTimeout(() => {
            this.form.submit();
        }, 500);
    });
});

// Edit student function
function editStudent(button) {
    const studentId = button.getAttribute('data-student-id');
    const fullName = button.getAttribute('data-full-name');
    const email = button.getAttribute('data-email');
    const studentIdNumber = button.getAttribute('data-student-id-number');
    const gradeLevel = button.getAttribute('data-grade-level');
    const sectionId = button.getAttribute('data-section-id');
    const parentName = button.getAttribute('data-parent-name');
    const parentPhone = button.getAttribute('data-parent-phone');
    const dateOfBirth = button.getAttribute('data-date-of-birth');
    const gender = button.getAttribute('data-gender');
    const phone = button.getAttribute('data-phone');
    const address = button.getAttribute('data-address');
    const status = button.getAttribute('data-status');

    document.getElementById('edit_student_id').value = studentId;
    document.getElementById('edit_full_name').value = fullName;
    document.getElementById('edit_email').value = email;
    document.getElementById('edit_student_id_number').value = studentIdNumber;
    document.getElementById('edit_grade_level').value = gradeLevel;
    document.getElementById('edit_section_id').value = sectionId;
    document.getElementById('edit_parent_name').value = parentName;
    document.getElementById('edit_parent_phone').value = parentPhone;
    document.getElementById('edit_date_of_birth').value = dateOfBirth;
    document.getElementById('edit_gender').value = gender;
    document.getElementById('edit_phone').value = phone;
    document.getElementById('edit_address').value = address;
    document.getElementById('edit_status').value = status;
}

// Delete student function
function deleteStudent(button) {
    const studentId = button.getAttribute('data-student-id');
    const studentName = button.getAttribute('data-student-name');
    
    document.getElementById('delete_student_id').value = studentId;
    document.getElementById('delete_student_name').textContent = studentName;
}

// Reset password function
function resetPassword(button) {
    const studentId = button.getAttribute('data-student-id');
    const studentName = button.getAttribute('data-student-name');
    
    document.getElementById('reset_student_id').value = studentId;
    document.getElementById('reset_student_name').textContent = studentName;
}

// Auto-generate Student ID based on name and grade
document.getElementById('full_name')?.addEventListener('blur', function() {
    const name = this.value.trim();
    const gradeLevel = document.getElementById('grade_level')?.value;
    
    if (name && gradeLevel) {
        const initials = name.split(' ').map(n => n[0]).join('').toUpperCase();
        const gradeCode = gradeLevel.replace('KG', '').padStart(2, '0');
        const randomNum = Math.floor(100 + Math.random() * 900);
        const studentId = `STU${gradeCode}${initials}${randomNum}`;
        document.getElementById('student_id').value = studentId;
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

// Calculate age from date of birth
document.getElementById('date_of_birth')?.addEventListener('change', function() {
    const dob = new Date(this.value);
    const today = new Date();
    const age = today.getFullYear() - dob.getFullYear();
    const monthDiff = today.getMonth() - dob.getMonth();
    
    if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < dob.getDate())) {
        age--;
    }
    
    if (age < 3 || age > 18) {
        showToast('Student age should be between 3 and 18 years for school enrollment.', 'warning');
    }
});
</script>

<?php require_once '../includes/footer.php'; ?>