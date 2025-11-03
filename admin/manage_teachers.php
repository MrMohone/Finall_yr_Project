<?php
require_once '../config.php';
require_once '../includes/auth_check.php';

// Ensure only admin/owner can access
if (!has_role(['admin', 'owner'])) {
    redirect('../index.php');
}

$page_title = "Manage Teachers - Admas Academy";

// Initialize variables
$error = '';
$success = '';
$search = '';
$department_filter = '';
$status_filter = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_teacher'])) {
        // Add new teacher
        $full_name = clean_input($_POST['full_name']);
        $email = clean_input($_POST['email']);
        $teacher_id = clean_input($_POST['teacher_id']);
        $department = clean_input($_POST['department']);
        $qualification = clean_input($_POST['qualification']);
        $specialization = clean_input($_POST['specialization']);
        $hire_date = clean_input($_POST['hire_date']);
        $salary = clean_input($_POST['salary']);
        $phone = clean_input($_POST['phone']);
        $address = clean_input($_POST['address']);
        
        try {
            $pdo->beginTransaction();
            
            // Create user account first
            $password_hash = password_hash('password123', PASSWORD_DEFAULT);
            $user_stmt = $pdo->prepare("INSERT INTO users (email, password, full_name, role, phone, address, status) VALUES (?, ?, ?, 'teacher', ?, ?, 'active')");
            $user_stmt->execute([$email, $password_hash, $full_name, $phone, $address]);
            $user_id = $pdo->lastInsertId();
            
            // Create teacher record
            $teacher_stmt = $pdo->prepare("INSERT INTO teachers (user_id, teacher_id, department, qualification, specialization, hire_date, salary) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $teacher_stmt->execute([$user_id, $teacher_id, $department, $qualification, $specialization, $hire_date, $salary]);
            
            $pdo->commit();
            $success = "Teacher added successfully! Default password: password123";
        } catch(PDOException $e) {
            $pdo->rollBack();
            if ($e->getCode() == 23000) {
                $error = "Email or Teacher ID already exists!";
            } else {
                $error = "Error adding teacher: " . $e->getMessage();
            }
        }
    }
    elseif (isset($_POST['update_teacher'])) {
        // Update teacher
        $id = $_POST['teacher_id'];
        $full_name = clean_input($_POST['full_name']);
        $email = clean_input($_POST['email']);
        $teacher_id = clean_input($_POST['teacher_id_number']);
        $department = clean_input($_POST['department']);
        $qualification = clean_input($_POST['qualification']);
        $specialization = clean_input($_POST['specialization']);
        $hire_date = clean_input($_POST['hire_date']);
        $salary = clean_input($_POST['salary']);
        $phone = clean_input($_POST['phone']);
        $address = clean_input($_POST['address']);
        $status = clean_input($_POST['status']);
        
        try {
            $pdo->beginTransaction();
            
            // Get user_id from teacher record
            $get_user_stmt = $pdo->prepare("SELECT user_id FROM teachers WHERE id = ?");
            $get_user_stmt->execute([$id]);
            $teacher = $get_user_stmt->fetch();
            
            if ($teacher) {
                // Update user table
                $user_stmt = $pdo->prepare("UPDATE users SET email = ?, full_name = ?, phone = ?, address = ?, status = ? WHERE id = ?");
                $user_stmt->execute([$email, $full_name, $phone, $address, $status, $teacher['user_id']]);
                
                // Update teacher table
                $teacher_stmt = $pdo->prepare("UPDATE teachers SET teacher_id = ?, department = ?, qualification = ?, specialization = ?, hire_date = ?, salary = ? WHERE id = ?");
                $teacher_stmt->execute([$teacher_id, $department, $qualification, $specialization, $hire_date, $salary, $id]);
                
                $pdo->commit();
                $success = "Teacher updated successfully!";
            } else {
                $error = "Teacher not found!";
            }
        } catch(PDOException $e) {
            $pdo->rollBack();
            $error = "Error updating teacher: " . $e->getMessage();
        }
    }
    elseif (isset($_POST['delete_teacher'])) {
        // Delete teacher
        $id = $_POST['teacher_id'];
        
        try {
            $pdo->beginTransaction();
            
            // Get user_id first
            $get_user_stmt = $pdo->prepare("SELECT user_id FROM teachers WHERE id = ?");
            $get_user_stmt->execute([$id]);
            $teacher = $get_user_stmt->fetch();
            
            if ($teacher) {
                // Check if teacher is assigned to any subjects
                $subject_check = $pdo->prepare("SELECT COUNT(*) FROM subjects WHERE teacher_id = ?");
                $subject_check->execute([$id]);
                $subject_count = $subject_check->fetchColumn();
                
                // Check if teacher is assigned to any sections
                $section_check = $pdo->prepare("SELECT COUNT(*) FROM sections WHERE class_teacher_id = ?");
                $section_check->execute([$id]);
                $section_count = $section_check->fetchColumn();
                
                // Check if teacher is assigned to any section subjects
                $section_subject_check = $pdo->prepare("SELECT COUNT(*) FROM section_subjects WHERE teacher_id = ?");
                $section_subject_check->execute([$id]);
                $section_subject_count = $section_subject_check->fetchColumn();
                
                $total_assignments = $subject_count + $section_count + $section_subject_count;
                
                if ($total_assignments > 0) {
                    $error = "Cannot delete teacher. Teacher has $total_assignments assignment(s): $subject_count subject(s), $section_count section(s), $section_subject_count section subject(s). Please reassign first.";
                } else {
                    // Delete teacher record
                    $delete_stmt = $pdo->prepare("DELETE FROM teachers WHERE id = ?");
                    $delete_stmt->execute([$id]);
                    
                    // Also delete user account
                    $delete_user_stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
                    $delete_user_stmt->execute([$teacher['user_id']]);
                    
                    $pdo->commit();
                    $success = "Teacher deleted successfully!";
                }
            } else {
                $error = "Teacher not found!";
            }
        } catch(PDOException $e) {
            $pdo->rollBack();
            $error = "Error deleting teacher: " . $e->getMessage();
        }
    }
    elseif (isset($_POST['reset_password'])) {
        // Reset teacher password
        $id = $_POST['teacher_id'];
        
        try {
            // Get user_id from teacher record
            $get_user_stmt = $pdo->prepare("SELECT user_id FROM teachers WHERE id = ?");
            $get_user_stmt->execute([$id]);
            $teacher = $get_user_stmt->fetch();
            
            if ($teacher) {
                $password_hash = password_hash('password123', PASSWORD_DEFAULT);
                $user_stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
                $user_stmt->execute([$password_hash, $teacher['user_id']]);
                
                $success = "Password reset successfully! New password: password123";
            } else {
                $error = "Teacher not found!";
            }
        } catch(PDOException $e) {
            $error = "Error resetting password: " . $e->getMessage();
        }
    }
}

// Handle search and filters
$search = $_GET['search'] ?? '';
$department_filter = $_GET['department'] ?? '';
$status_filter = $_GET['status'] ?? '';

// Build query for fetching teachers
$query = "SELECT t.*, u.email, u.full_name, u.phone, u.address, u.status, u.created_at,
          (SELECT COUNT(*) FROM subjects s WHERE s.teacher_id = t.id) as subject_count,
          (SELECT COUNT(*) FROM sections sec WHERE sec.class_teacher_id = t.id) as section_count,
          (SELECT COUNT(*) FROM section_subjects ss WHERE ss.teacher_id = t.id) as section_subject_count,
          (SELECT COUNT(*) FROM timetable tt WHERE tt.teacher_id = t.id) as timetable_count
          FROM teachers t 
          JOIN users u ON t.user_id = u.id 
          WHERE 1=1";

$params = [];

if (!empty($search)) {
    $query .= " AND (u.full_name LIKE ? OR t.teacher_id LIKE ? OR u.email LIKE ? OR t.department LIKE ? OR t.qualification LIKE ? OR t.specialization LIKE ?)";
    $search_term = "%$search%";
    $params = array_merge($params, [$search_term, $search_term, $search_term, $search_term, $search_term, $search_term]);
}

if (!empty($department_filter)) {
    $query .= " AND t.department = ?";
    $params[] = $department_filter;
}

if (!empty($status_filter)) {
    $query .= " AND u.status = ?";
    $params[] = $status_filter;
}

$query .= " ORDER BY u.full_name ASC";

// Fetch teachers
try {
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $teachers = $stmt->fetchAll();
} catch(PDOException $e) {
    $error = "Error fetching teachers: " . $e->getMessage();
    $teachers = [];
}

// Get unique departments and statuses for filter
$departments = [];
$statuses = ['active', 'inactive'];

try {
    $dept_stmt = $pdo->query("SELECT DISTINCT department FROM teachers WHERE department IS NOT NULL AND department != '' ORDER BY department");
    $departments = $dept_stmt->fetchAll(PDO::FETCH_COLUMN);
} catch(PDOException $e) {
    // Continue without departments
}

// Get teacher statistics
try {
    $total_teachers = $pdo->query("SELECT COUNT(*) FROM teachers")->fetchColumn();
    $active_teachers = $pdo->query("SELECT COUNT(*) FROM teachers t JOIN users u ON t.user_id = u.id WHERE u.status = 'active'")->fetchColumn();
    $departments_count = $pdo->query("SELECT COUNT(DISTINCT department) FROM teachers WHERE department IS NOT NULL")->fetchColumn();
    $nursery_teachers = $pdo->query("SELECT COUNT(*) FROM teachers WHERE department = 'Nursery'")->fetchColumn();
    
    // Department distribution
    $department_distribution = $pdo->query("
        SELECT department, COUNT(*) as count, 
               ROUND((COUNT(*) * 100.0 / (SELECT COUNT(*) FROM teachers)), 1) as percentage
        FROM teachers 
        WHERE department IS NOT NULL 
        GROUP BY department 
        ORDER BY count DESC
    ")->fetchAll();
    
    // Qualification distribution
    $qualification_distribution = $pdo->query("
        SELECT qualification, COUNT(*) as count 
        FROM teachers 
        WHERE qualification IS NOT NULL 
        GROUP BY qualification
    ")->fetchAll(PDO::FETCH_KEY_PAIR);

} catch(PDOException $e) {
    $total_teachers = $active_teachers = $departments_count = $nursery_teachers = 0;
    $department_distribution = $qualification_distribution = [];
}

require_once '../includes/header.php';
?>

<style>
.teachers-card {
    border: none;
    border-radius: 15px;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
    transition: all 0.3s ease;
    border-left: 4px solid transparent;
}

.teachers-card:hover {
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

.teacher-card {
    border: none;
    border-radius: 12px;
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
}

.teacher-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    width: 4px;
    height: 100%;
}

.teacher-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
}

.teacher-card-primary::before { background: #3498db; }
.teacher-card-success::before { background: #27ae60; }
.teacher-card-warning::before { background: #f39c12; }
.teacher-card-info::before { background: #17a2b8; }

.teacher-avatar {
    width: 70px;
    height: 70px;
    border-radius: 50%;
    object-fit: cover;
    border: 3px solid #fff;
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
}

.department-badge {
    border-radius: 8px;
    padding: 5px 12px;
    font-size: 0.75rem;
    font-weight: 600;
}

.qualification-badge {
    background: #e9ecef;
    color: #495057;
    border-radius: 6px;
    padding: 3px 8px;
    font-size: 0.7rem;
}

.teacher-stats {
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

/* Department colors */
.department-nursery { color: #e83e8c; }
.department-mathematics { color: #3498db; }
.department-science { color: #27ae60; }
.department-english { color: #f39c12; }
.department-amharic { color: #8e44ad; }
.department-computer { color: #17a2b8; }
.department-arts { color: #e74c3c; }

/* Responsive adjustments */
@media (max-width: 768px) {
    .teacher-card {
        margin-bottom: 15px;
    }
    
    .teacher-avatar {
        width: 60px;
        height: 60px;
    }
}

.assignment-stats .badge {
    font-size: 0.65rem;
    padding: 4px 8px;
}

.experience-badge {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border-radius: 10px;
    padding: 4px 10px;
    font-size: 0.7rem;
}
</style>

<div class="row">
    <!-- Header Section -->
    <div class="col-12 mb-4">
        <div class="card header-card">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h3 class="card-title text-white mb-2">👨‍🏫 Teacher Management</h3>
                        <p class="card-text text-white opacity-75 mb-0">
                            Manage teaching staff, assignments, and academic profiles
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
                                    <h4 class="mb-0 text-white"><?php echo $total_teachers; ?></h4>
                                    <small class="text-white">Total</small>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0 text-white"><?php echo $active_teachers; ?></h4>
                                    <small class="text-white">Active</small>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0 text-white"><?php echo $departments_count; ?></h4>
                                    <small class="text-white">Depts</small>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0 text-white"><?php echo $nursery_teachers; ?></h4>
                                    <small class="text-white">Nursery</small>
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
                        <h6 class="card-title text-muted mb-2">Total Teachers</h6>
                        <h3 class="mb-0 text-primary"><?php echo $total_teachers; ?></h3>
                        <small class="text-muted">All teaching staff</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-chalkboard-teacher fa-2x text-primary opacity-25"></i>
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
                        <h6 class="card-title text-muted mb-2">Active Teachers</h6>
                        <h3 class="mb-0 text-success"><?php echo $active_teachers; ?></h3>
                        <small class="text-muted">Currently teaching</small>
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
                        <h6 class="card-title text-muted mb-2">Departments</h6>
                        <h3 class="mb-0 text-info"><?php echo $departments_count; ?></h3>
                        <small class="text-muted">Academic departments</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-building fa-2x text-info opacity-25"></i>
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
                        <h6 class="card-title text-muted mb-2">Nursery Teachers</h6>
                        <h3 class="mb-0 text-warning"><?php echo $nursery_teachers; ?></h3>
                        <small class="text-muted">Early childhood education</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-school fa-2x text-warning opacity-25"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Distribution Stats -->
<div class="row mb-4">
    <div class="col-md-6">
        <div class="card teachers-card">
            <div class="card-header bg-white">
                <h6 class="mb-0"><i class="fas fa-chart-pie me-2 text-primary"></i>Department Distribution</h6>
            </div>
            <div class="card-body">
                <?php if (empty($department_distribution)): ?>
                    <p class="text-muted text-center">No department distribution data</p>
                <?php else: ?>
                    <?php foreach ($department_distribution as $dept): ?>
                        <div class="mb-3">
                            <div class="d-flex justify-content-between mb-1">
                                <span class="text-muted"><?php echo $dept['department']; ?></span>
                                <span class="fw-bold"><?php echo $dept['count']; ?> (<?php echo $dept['percentage']; ?>%)</span>
                            </div>
                            <div class="progress progress-sm">
                                <div class="progress-bar bg-primary" style="width: <?php echo $dept['percentage']; ?>%"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card teachers-card">
            <div class="card-header bg-white">
                <h6 class="mb-0"><i class="fas fa-graduation-cap me-2 text-success"></i>Qualification Overview</h6>
            </div>
            <div class="card-body">
                <?php if (empty($qualification_distribution)): ?>
                    <p class="text-muted text-center">No qualification data</p>
                <?php else: ?>
                    <div class="row text-center">
                        <?php 
                        $qual_colors = ['primary', 'success', 'warning', 'info', 'danger'];
                        $index = 0;
                        foreach ($qualification_distribution as $qual => $count): 
                            if ($index >= 4) break; // Show only top 4
                            $color = $qual_colors[$index % count($qual_colors)];
                        ?>
                        <div class="col-6 mb-3">
                            <div class="mb-2">
                                <i class="fas fa-user-graduate fa-2x text-<?php echo $color; ?> mb-2"></i>
                                <h4 class="text-<?php echo $color; ?>"><?php echo $count; ?></h4>
                                <small class="text-muted"><?php echo $qual; ?></small>
                            </div>
                        </div>
                        <?php $index++; endforeach; ?>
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
                        <h6 class="card-title text-white mb-3"><i class="fas fa-filter me-2"></i>Filter Teachers</h6>
                        <form method="GET" class="row g-2">
                            <div class="col-md-3">
                                <input type="text" class="form-control" name="search" placeholder="Search teachers..." value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                            <div class="col-md-3">
                                <select class="form-select" name="department">
                                    <option value="">All Departments</option>
                                    <?php foreach ($departments as $dept): ?>
                                        <option value="<?php echo $dept; ?>" <?php echo $department_filter === $dept ? 'selected' : ''; ?>>
                                            <?php echo $dept; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <select class="form-select" name="status">
                                    <option value="">All Status</option>
                                    <?php foreach ($statuses as $status): ?>
                                        <option value="<?php echo $status; ?>" <?php echo $status_filter === $status ? 'selected' : ''; ?>>
                                            <?php echo ucfirst($status); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <div class="d-flex gap-2">
                                    <button type="submit" class="btn btn-light btn-sm w-100">
                                        <i class="fas fa-search me-1"></i>Search
                                    </button>
                                    <a href="manage_teachers.php" class="btn btn-outline-light btn-sm">
                                        <i class="fas fa-times me-1"></i>Clear
                                    </a>
                                    <button class="btn btn-light btn-sm" data-bs-toggle="modal" data-bs-target="#addTeacherModal">
                                        <i class="fas fa-user-plus me-1"></i>Add
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                    <div class="col-md-4 text-end">
                        <div class="btn-group">
                            <button class="btn btn-light">
                                <i class="fas fa-download me-1"></i>Export
                            </button>
                            <button class="btn btn-outline-light">
                                <i class="fas fa-print me-1"></i>Print
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Teachers Grid -->
<div class="row">
    <?php if (empty($teachers)): ?>
        <div class="col-12">
            <div class="card teachers-card">
                <div class="card-body">
                    <div class="empty-state">
                        <i class="fas fa-chalkboard-teacher fa-4x text-muted mb-3"></i>
                        <h5 class="text-muted">No Teachers Found</h5>
                        <p class="text-muted mb-4">Get started by adding your first teacher to the system.</p>
                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addTeacherModal">
                            <i class="fas fa-plus me-2"></i>Add First Teacher
                        </button>
                    </div>
                </div>
            </div>
        </div>
    <?php else: ?>
        <?php 
        $color_classes = ['primary', 'success', 'warning', 'info'];
        foreach ($teachers as $index => $teacher): 
            $color_class = $color_classes[$index % count($color_classes)];
            // Calculate experience
            $hire_date = new DateTime($teacher['hire_date']);
            $today = new DateTime();
            $experience = $today->diff($hire_date)->y;
        ?>
        <div class="col-xl-4 col-lg-6 col-md-6 mb-4">
            <div class="card teacher-card teacher-card-<?php echo $color_class; ?> h-100 fade-in-up">
                <div class="card-body">
                    <div class="d-flex align-items-start mb-3">
                        <img src="../assets/images/default-avatar.png" alt="Teacher Avatar" class="teacher-avatar me-3">
                        <div class="flex-grow-1">
                            <h6 class="card-title mb-1"><?php echo htmlspecialchars($teacher['full_name']); ?></h6>
                            <p class="text-muted small mb-1"><?php echo htmlspecialchars($teacher['teacher_id']); ?></p>
                            <div class="d-flex gap-2 mb-2 flex-wrap">
                                <span class="badge department-badge bg-<?php echo $color_class; ?>">
                                    <i class="fas fa-building me-1"></i><?php echo $teacher['department']; ?>
                                </span>
                                <?php if ($teacher['qualification']): ?>
                                    <span class="badge qualification-badge">
                                        <?php echo $teacher['qualification']; ?>
                                    </span>
                                <?php endif; ?>
                                <?php if ($experience > 0): ?>
                                    <span class="badge experience-badge">
                                        <i class="fas fa-award me-1"></i><?php echo $experience; ?> yrs
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="flex-shrink-0">
                            <span class="badge bg-<?php echo $teacher['status'] === 'active' ? 'success' : 'danger'; ?>">
                                <?php echo ucfirst($teacher['status']); ?>
                            </span>
                        </div>
                    </div>
                    
                    <div class="teacher-stats mb-3">
                        <div class="row text-center">
                            <div class="col-3">
                                <small class="text-muted d-block">Subjects</small>
                                <span class="fw-bold text-primary"><?php echo $teacher['subject_count']; ?></span>
                            </div>
                            <div class="col-3">
                                <small class="text-muted d-block">Sections</small>
                                <span class="fw-bold text-success"><?php echo $teacher['section_count']; ?></span>
                            </div>
                            <div class="col-3">
                                <small class="text-muted d-block">Assignments</small>
                                <span class="fw-bold text-warning"><?php echo $teacher['section_subject_count']; ?></span>
                            </div>
                            <div class="col-3">
                                <small class="text-muted d-block">Classes</small>
                                <span class="fw-bold text-info"><?php echo $teacher['timetable_count']; ?></span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="teacher-info mb-3">
                        <?php if ($teacher['specialization']): ?>
                            <div class="d-flex align-items-center mb-2">
                                <i class="fas fa-star me-2 text-warning"></i>
                                <small class="text-muted">Specialization: <?php echo htmlspecialchars($teacher['specialization']); ?></small>
                            </div>
                        <?php endif; ?>
                        <div class="d-flex align-items-center mb-2">
                            <i class="fas fa-calendar-alt me-2 text-muted"></i>
                            <small class="text-muted">Hired: <?php echo date('M Y', strtotime($teacher['hire_date'])); ?></small>
                        </div>
                        <?php if ($teacher['salary']): ?>
                            <div class="d-flex align-items-center mb-2">
                                <i class="fas fa-money-bill-wave me-2 text-muted"></i>
                                <small class="text-muted">Salary: ETB <?php echo number_format($teacher['salary'], 2); ?></small>
                            </div>
                        <?php endif; ?>
                        <div class="d-flex align-items-center">
                            <i class="fas fa-envelope me-2 text-muted"></i>
                            <small class="text-muted"><?php echo htmlspecialchars($teacher['email']); ?></small>
                        </div>
                    </div>
                    
                    <div class="assignment-stats mb-3">
                        <div class="d-flex justify-content-center gap-1 flex-wrap">
                            <span class="badge bg-primary" title="Subjects"><?php echo $teacher['subject_count']; ?> S</span>
                            <span class="badge bg-success" title="Class Teacher"><?php echo $teacher['section_count']; ?> CT</span>
                            <span class="badge bg-warning" title="Section Subjects"><?php echo $teacher['section_subject_count']; ?> SS</span>
                            <span class="badge bg-info" title="Timetable"><?php echo $teacher['timetable_count']; ?> TT</span>
                        </div>
                    </div>
                    
                    <div class="action-buttons d-flex justify-content-between">
                        <button class="btn btn-outline-primary btn-sm" 
                                data-bs-toggle="modal" 
                                data-bs-target="#editTeacherModal"
                                data-teacher-id="<?php echo $teacher['id']; ?>"
                                data-full-name="<?php echo htmlspecialchars($teacher['full_name']); ?>"
                                data-email="<?php echo htmlspecialchars($teacher['email']); ?>"
                                data-teacher-id-number="<?php echo htmlspecialchars($teacher['teacher_id']); ?>"
                                data-department="<?php echo htmlspecialchars($teacher['department']); ?>"
                                data-qualification="<?php echo htmlspecialchars($teacher['qualification']); ?>"
                                data-specialization="<?php echo htmlspecialchars($teacher['specialization']); ?>"
                                data-hire-date="<?php echo $teacher['hire_date']; ?>"
                                data-salary="<?php echo $teacher['salary']; ?>"
                                data-phone="<?php echo htmlspecialchars($teacher['phone']); ?>"
                                data-address="<?php echo htmlspecialchars($teacher['address']); ?>"
                                data-status="<?php echo htmlspecialchars($teacher['status']); ?>"
                                onclick="editTeacher(this)">
                            <i class="fas fa-edit"></i> Edit
                        </button>
                        <button class="btn btn-outline-warning btn-sm" 
                                data-bs-toggle="modal" 
                                data-bs-target="#resetPasswordModal"
                                data-teacher-id="<?php echo $teacher['id']; ?>"
                                data-teacher-name="<?php echo htmlspecialchars($teacher['full_name']); ?>"
                                onclick="resetPassword(this)">
                            <i class="fas fa-key"></i> Reset PW
                        </button>
                        <button class="btn btn-outline-danger btn-sm" 
                                data-bs-toggle="modal" 
                                data-bs-target="#deleteTeacherModal"
                                data-teacher-id="<?php echo $teacher['id']; ?>"
                                data-teacher-name="<?php echo htmlspecialchars($teacher['full_name']); ?>"
                                data-subject-count="<?php echo $teacher['subject_count']; ?>"
                                data-section-count="<?php echo $teacher['section_count']; ?>"
                                data-section-subject-count="<?php echo $teacher['section_subject_count']; ?>"
                                onclick="deleteTeacher(this)">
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
<?php if (!empty($teachers)): ?>
<div class="row mt-4">
    <div class="col-12">
        <div class="card teachers-card">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-md-6">
                        <p class="text-muted mb-0">
                            Showing <?php echo count($teachers); ?> of <?php echo $total_teachers; ?> teachers
                        </p>
                    </div>
                    <div class="col-md-6">
                        <nav aria-label="Teacher pagination">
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

<!-- Add Teacher Modal -->
<div class="modal fade" id="addTeacherModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-user-plus me-2"></i>Add New Teacher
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
                                <label class="form-label">Teacher ID *</label>
                                <input type="text" class="form-control" name="teacher_id" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Department *</label>
                                <select class="form-select" name="department" required>
                                    <option value="">Select Department</option>
                                    <option value="Nursery">Nursery</option>
                                    <option value="Mathematics">Mathematics</option>
                                    <option value="Science">Science</option>
                                    <option value="English">English</option>
                                    <option value="Amharic">Amharic</option>
                                    <option value="Social Studies">Social Studies</option>
                                    <option value="Computer Science">Computer Science</option>
                                    <option value="Physical Education">Physical Education</option>
                                    <option value="Arts">Arts</option>
                                    <option value="Music">Music</option>
                                    <option value="Languages">Languages</option>
                                    <option value="Business">Business</option>
                                    <option value="Other">Other</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Qualification *</label>
                                <select class="form-select" name="qualification" required>
                                    <option value="">Select Qualification</option>
                                    <option value="PhD">PhD</option>
                                    <option value="Master's Degree">Master's Degree</option>
                                    <option value="Bachelor's Degree">Bachelor's Degree</option>
                                    <option value="Diploma">Diploma</option>
                                    <option value="Certificate">Certificate</option>
                                    <option value="Early Childhood Education">Early Childhood Education</option>
                                    <option value="Montessori Education">Montessori Education</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Specialization</label>
                                <input type="text" class="form-control" name="specialization" placeholder="e.g., Algebra, Physics, Literature, Kindergarten Education">
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Hire Date</label>
                                <input type="date" class="form-control" name="hire_date" value="<?php echo date('Y-m-d'); ?>">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Salary (ETB)</label>
                                <input type="number" class="form-control" name="salary" step="0.01" placeholder="0.00">
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Phone</label>
                                <input type="tel" class="form-control" name="phone">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Address</label>
                                <textarea class="form-control" name="address" rows="2"></textarea>
                            </div>
                        </div>
                    </div>

                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        Default password will be set to: <strong>password123</strong>. Teacher will be prompted to change it on first login.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="add_teacher" class="btn btn-primary">Add Teacher</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Teacher Modal -->
<div class="modal fade" id="editTeacherModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" id="edit_teacher_id" name="teacher_id">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-edit me-2"></i>Edit Teacher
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
                                <label class="form-label">Teacher ID *</label>
                                <input type="text" class="form-control" id="edit_teacher_id" name="teacher_id_number" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Department *</label>
                                <select class="form-select" id="edit_department" name="department" required>
                                    <option value="">Select Department</option>
                                    <option value="Nursery">Nursery</option>
                                    <option value="Mathematics">Mathematics</option>
                                    <option value="Science">Science</option>
                                    <option value="English">English</option>
                                    <option value="Amharic">Amharic</option>
                                    <option value="Social Studies">Social Studies</option>
                                    <option value="Computer Science">Computer Science</option>
                                    <option value="Physical Education">Physical Education</option>
                                    <option value="Arts">Arts</option>
                                    <option value="Music">Music</option>
                                    <option value="Languages">Languages</option>
                                    <option value="Business">Business</option>
                                    <option value="Other">Other</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Qualification *</label>
                                <select class="form-select" id="edit_qualification" name="qualification" required>
                                    <option value="">Select Qualification</option>
                                    <option value="PhD">PhD</option>
                                    <option value="Master's Degree">Master's Degree</option>
                                    <option value="Bachelor's Degree">Bachelor's Degree</option>
                                    <option value="Diploma">Diploma</option>
                                    <option value="Certificate">Certificate</option>
                                    <option value="Early Childhood Education">Early Childhood Education</option>
                                    <option value="Montessori Education">Montessori Education</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Specialization</label>
                                <input type="text" class="form-control" id="edit_specialization" name="specialization">
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Hire Date</label>
                                <input type="date" class="form-control" id="edit_hire_date" name="hire_date">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Salary (ETB)</label>
                                <input type="number" class="form-control" id="edit_salary" name="salary" step="0.01">
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Phone</label>
                                <input type="tel" class="form-control" id="edit_phone" name="phone">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Address</label>
                                <textarea class="form-control" id="edit_address" name="address" rows="2"></textarea>
                            </div>
                        </div>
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
                    <button type="submit" name="update_teacher" class="btn btn-primary">Update Teacher</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Delete Teacher Modal -->
<div class="modal fade" id="deleteTeacherModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" id="delete_teacher_id" name="teacher_id">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-trash me-2"></i>Delete Teacher
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to delete the teacher: <strong id="delete_teacher_name"></strong>?</p>
                    <div id="delete_warning_message" class="alert alert-warning">
                        <i class="fas fa-warning me-2"></i>
                        This action cannot be undone. All teacher records will be permanently deleted.
                    </div>
                    <div id="assignment_warning" class="alert alert-danger d-none">
                        <i class="fas fa-exclamation-circle me-2"></i>
                        This teacher has the following assignments:
                        <ul class="mb-0 mt-2">
                            <li><strong id="subject_count"></strong> subject(s)</li>
                            <li><strong id="section_count"></strong> section(s) as class teacher</li>
                            <li><strong id="section_subject_count"></strong> section subject assignment(s)</li>
                        </ul>
                        <strong class="mt-2 d-block">You must reassign these before deleting the teacher.</strong>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="delete_teacher" class="btn btn-danger" id="delete_confirm_btn">Delete Teacher</button>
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
                <input type="hidden" id="reset_teacher_id" name="teacher_id">
                <div class="modal-header bg-warning text-dark">
                    <h5 class="modal-title">
                        <i class="fas fa-key me-2"></i>Reset Password
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Reset password for teacher: <strong id="reset_teacher_name"></strong></p>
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
// Enhanced Teacher Management Functionality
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

    // Add animation to teacher cards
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

    // Observe all teacher cards
    document.querySelectorAll('.teacher-card').forEach(card => {
        card.style.opacity = '0';
        card.style.transform = 'translateY(20px)';
        card.style.transition = 'all 0.6s ease';
        observer.observe(card);
    });

    // Auto-submit filters on change
    document.querySelectorAll('select[name="department"], select[name="status"]').forEach(select => {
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

// Edit teacher function
function editTeacher(button) {
    const teacherId = button.getAttribute('data-teacher-id');
    const fullName = button.getAttribute('data-full-name');
    const email = button.getAttribute('data-email');
    const teacherIdNumber = button.getAttribute('data-teacher-id-number');
    const department = button.getAttribute('data-department');
    const qualification = button.getAttribute('data-qualification');
    const specialization = button.getAttribute('data-specialization');
    const hireDate = button.getAttribute('data-hire-date');
    const salary = button.getAttribute('data-salary');
    const phone = button.getAttribute('data-phone');
    const address = button.getAttribute('data-address');
    const status = button.getAttribute('data-status');

    document.getElementById('edit_teacher_id').value = teacherId;
    document.getElementById('edit_full_name').value = fullName;
    document.getElementById('edit_email').value = email;
    document.getElementById('edit_teacher_id').value = teacherIdNumber;
    document.getElementById('edit_department').value = department;
    document.getElementById('edit_qualification').value = qualification;
    document.getElementById('edit_specialization').value = specialization;
    document.getElementById('edit_hire_date').value = hireDate;
    document.getElementById('edit_salary').value = salary;
    document.getElementById('edit_phone').value = phone;
    document.getElementById('edit_address').value = address;
    document.getElementById('edit_status').value = status;
}

// Delete teacher function
function deleteTeacher(button) {
    const teacherId = button.getAttribute('data-teacher-id');
    const teacherName = button.getAttribute('data-teacher-name');
    const subjectCount = parseInt(button.getAttribute('data-subject-count'));
    const sectionCount = parseInt(button.getAttribute('data-section-count'));
    const sectionSubjectCount = parseInt(button.getAttribute('data-section-subject-count'));
    const totalAssignments = subjectCount + sectionCount + sectionSubjectCount;
    
    document.getElementById('delete_teacher_id').value = teacherId;
    document.getElementById('delete_teacher_name').textContent = teacherName;
    
    if (totalAssignments > 0) {
        document.getElementById('assignment_warning').classList.remove('d-none');
        document.getElementById('delete_warning_message').classList.add('d-none');
        document.getElementById('subject_count').textContent = subjectCount;
        document.getElementById('section_count').textContent = sectionCount;
        document.getElementById('section_subject_count').textContent = sectionSubjectCount;
        document.getElementById('delete_confirm_btn').disabled = true;
    } else {
        document.getElementById('assignment_warning').classList.add('d-none');
        document.getElementById('delete_warning_message').classList.remove('d-none');
        document.getElementById('delete_confirm_btn').disabled = false;
    }
}

// Reset password function
function resetPassword(button) {
    const teacherId = button.getAttribute('data-teacher-id');
    const teacherName = button.getAttribute('data-teacher-name');
    
    document.getElementById('reset_teacher_id').value = teacherId;
    document.getElementById('reset_teacher_name').textContent = teacherName;
}

// Auto-generate Teacher ID based on name and department
document.getElementById('full_name')?.addEventListener('blur', function() {
    const name = this.value.trim();
    const department = document.getElementById('department')?.value;
    
    if (name && department) {
        const initials = name.split(' ').map(n => n[0]).join('').toUpperCase();
        const deptCode = department.substring(0, 3).toUpperCase();
        const randomNum = Math.floor(100 + Math.random() * 900);
        const teacherId = `TCH${deptCode}${initials}${randomNum}`;
        document.getElementById('teacher_id').value = teacherId;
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

// Calculate experience from hire date
document.getElementById('hire_date')?.addEventListener('change', function() {
    const hireDate = new Date(this.value);
    const today = new Date();
    const experience = today.getFullYear() - hireDate.getFullYear();
    const monthDiff = today.getMonth() - hireDate.getMonth();
    
    if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < hireDate.getDate())) {
        experience--;
    }
    
    if (experience < 0) {
        showToast('Hire date cannot be in the future.', 'warning');
        this.value = '';
    }
});
</script>

<?php require_once '../includes/footer.php'; ?>