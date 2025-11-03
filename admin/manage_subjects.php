<?php
require_once '../config.php';
require_once '../includes/auth_check.php';

// Ensure only admin/owner can access
if (!has_role(['admin', 'owner'])) {
    redirect('../index.php');
}

$page_title = "Manage Subjects - Admas Academy";

// Initialize variables
$error = '';
$success = '';
$search = '';
$grade_filter = '';
$teacher_filter = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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
            if ($e->getCode() == 23000) {
                $error = "Subject code already exists! Please use a unique subject code.";
            } else {
                $error = "Error adding subject: " . $e->getMessage();
            }
        }
    }
    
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
            if ($e->getCode() == 23000) {
                $error = "Subject code already exists! Please use a unique subject code.";
            } else {
                $error = "Error updating subject: " . $e->getMessage();
            }
        }
    }
    
    if (isset($_POST['delete_subject'])) {
        $subject_id = clean_input($_POST['subject_id']);
        
        try {
            // Check if subject is used in section_subjects
            $check_stmt = $pdo->prepare("SELECT COUNT(*) FROM section_subjects WHERE subject_id = ?");
            $check_stmt->execute([$subject_id]);
            $usage_count = $check_stmt->fetchColumn();
            
            if ($usage_count > 0) {
                $error = "Cannot delete subject. It is assigned to $usage_count section(s). Please remove assignments first.";
            } else {
                $stmt = $pdo->prepare("DELETE FROM subjects WHERE id = ?");
                $stmt->execute([$subject_id]);
                $success = "Subject deleted successfully!";
            }
        } catch(PDOException $e) {
            $error = "Error deleting subject: " . $e->getMessage();
        }
    }
}

// Handle search and filters
$search = $_GET['search'] ?? '';
$grade_filter = $_GET['grade'] ?? '';
$teacher_filter = $_GET['teacher'] ?? '';

// Build query for fetching subjects
$query = "SELECT s.*, 
          u.full_name as teacher_name, 
          t.teacher_id as teacher_code,
          (SELECT COUNT(*) FROM section_subjects ss WHERE ss.subject_id = s.id) as assignment_count
          FROM subjects s 
          LEFT JOIN teachers t ON s.teacher_id = t.id 
          LEFT JOIN users u ON t.user_id = u.id 
          WHERE 1=1";

$params = [];

if (!empty($search)) {
    $query .= " AND (s.subject_name LIKE ? OR s.subject_code LIKE ? OR s.description LIKE ?)";
    $search_term = "%$search%";
    $params = array_merge($params, [$search_term, $search_term, $search_term]);
}

if (!empty($grade_filter)) {
    $query .= " AND s.grade_level = ?";
    $params[] = $grade_filter;
}

if (!empty($teacher_filter)) {
    $query .= " AND s.teacher_id = ?";
    $params[] = $teacher_filter;
}

$query .= " ORDER BY s.grade_level, s.subject_name";

// Fetch subjects
try {
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $subjects = $stmt->fetchAll();
} catch(PDOException $e) {
    $error = "Error fetching subjects: " . $e->getMessage();
    $subjects = [];
}

// Get teachers and unique grade levels for filters
try {
    $teachers = $pdo->query("
        SELECT t.id, u.full_name, t.teacher_id 
        FROM teachers t 
        JOIN users u ON t.user_id = u.id 
        ORDER BY u.full_name
    ")->fetchAll();
    
    $grade_levels = $pdo->query("SELECT DISTINCT grade_level FROM subjects ORDER BY grade_level")->fetchAll(PDO::FETCH_COLUMN);
} catch(PDOException $e) {
    $teachers = [];
    $grade_levels = [];
}

// Get statistics
try {
    $total_subjects = $pdo->query("SELECT COUNT(*) FROM subjects")->fetchColumn();
    $nursery_subjects = $pdo->query("SELECT COUNT(*) FROM subjects WHERE grade_level IN ('KG1', 'KG2', 'KG3', 'Nursery')")->fetchColumn();
    $assigned_subjects = $pdo->query("SELECT COUNT(*) FROM subjects WHERE teacher_id IS NOT NULL")->fetchColumn();
    $unassigned_subjects = $total_subjects - $assigned_subjects;
    
    // Grade level statistics
    $grade_stats = $pdo->query("
        SELECT grade_level, COUNT(*) as subject_count 
        FROM subjects 
        GROUP BY grade_level 
        ORDER BY grade_level
    ")->fetchAll(PDO::FETCH_KEY_PAIR);
    
} catch(PDOException $e) {
    $total_subjects = $nursery_subjects = $assigned_subjects = $unassigned_subjects = 0;
    $grade_stats = [];
}

require_once '../includes/header.php';
?>

<style>
.manage-subjects-card {
    border: none;
    border-radius: 15px;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
    transition: all 0.3s ease;
    border-left: 4px solid transparent;
}

.manage-subjects-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
}

.subject-card {
    border: none;
    border-radius: 12px;
    margin-bottom: 20px;
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
}

.subject-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    width: 4px;
    height: 100%;
}

.subject-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 6px 20px rgba(0, 0, 0, 0.12);
}

.subject-card-primary::before { background: #3498db; }
.subject-card-success::before { background: #27ae60; }
.subject-card-warning::before { background: #f39c12; }
.subject-card-info::before { background: #17a2b8; }
.subject-card-danger::before { background: #e74c3c; }

.stat-card {
    border: none;
    border-radius: 12px;
    transition: all 0.3s ease;
}

.stat-card:hover {
    transform: translateY(-3px);
}

.grade-badge {
    border-radius: 8px;
    padding: 6px 12px;
    font-size: 0.75rem;
    font-weight: 600;
}

.assignment-badge {
    background: #6c757d;
    color: white;
    border-radius: 20px;
    padding: 4px 10px;
    font-size: 0.7rem;
}

.teacher-badge {
    background: #17a2b8;
    color: white;
    border-radius: 6px;
    padding: 4px 8px;
    font-size: 0.7rem;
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
    padding: 60px 20px;
    color: #6c757d;
}

.subject-icon {
    width: 50px;
    height: 50px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.5rem;
    margin-right: 15px;
}

.action-buttons .btn {
    padding: 0.3rem 0.6rem;
    font-size: 0.8rem;
    border-radius: 8px;
}

.progress-sm {
    height: 6px;
    border-radius: 3px;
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

/* Grade level colors */
.grade-kg1 { background: #3498db; color: white; }
.grade-kg2 { background: #27ae60; color: white; }
.grade-kg3 { background: #f39c12; color: white; }
.grade-nursery { background: #9b59b6; color: white; }
.grade-1 { background: #e74c3c; color: white; }
.grade-2 { background: #1abc9c; color: white; }
.grade-3 { background: #34495e; color: white; }
.grade-other { background: #7f8c8d; color: white; }

/* Responsive adjustments */
@media (max-width: 768px) {
    .subject-card {
        margin-bottom: 15px;
    }
    
    .action-buttons {
        margin-top: 10px;
    }
}
</style>

<div class="row">
    <!-- Header Section -->
    <div class="col-12 mb-4">
        <div class="card bg-gradient-primary manage-subjects-card">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h3 class="card-title  mb-2">📚 Subject Management</h3>
                        <p class="card-text  opacity-75 mb-0">
                            Manage all academic subjects across different grade levels
                        </p>
                        <small class=" opacity-75">
                            <i class="fas fa-calendar me-1"></i>
                            <?php echo date('l, F j, Y'); ?>
                        </small>
                    </div>
                    <div class="col-md-4 text-end">
                        <div class="row text-center">
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0 "><?php echo $total_subjects; ?></h4>
                                    <small class="">Total</small>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0 "><?php echo $nursery_subjects; ?></h4>
                                    <small class="">Nursery</small>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0 "><?php echo $assigned_subjects; ?></h4>
                                    <small class="">Assigned</small>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0 "><?php echo $unassigned_subjects; ?></h4>
                                    <small class="">Unassigned</small>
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
                        <h6 class="card-title text-muted mb-2">Total Subjects</h6>
                        <h3 class="mb-0 text-primary"><?php echo $total_subjects; ?></h3>
                        <small class="text-muted">Across all grades</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-book fa-2x text-primary opacity-25"></i>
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
                        <h6 class="card-title text-muted mb-2">Nursery Subjects</h6>
                        <h3 class="mb-0 text-success"><?php echo $nursery_subjects; ?></h3>
                        <small class="text-muted">KG1-KG3 Levels</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-school fa-2x text-success opacity-25"></i>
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
                        <h6 class="card-title text-muted mb-2">Assigned Subjects</h6>
                        <h3 class="mb-0 text-info"><?php echo $assigned_subjects; ?></h3>
                        <div class="progress progress-sm mt-2">
                            <div class="progress-bar bg-info" style="width: <?php echo $total_subjects > 0 ? ($assigned_subjects / $total_subjects) * 100 : 0; ?>%"></div>
                        </div>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-chalkboard-teacher fa-2x text-info opacity-25"></i>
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
                        <h6 class="card-title text-muted mb-2">Grade Levels</h6>
                        <h3 class="mb-0 text-warning"><?php echo count($grade_levels); ?></h3>
                        <small class="text-muted">Active grade levels</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-layer-group fa-2x text-warning opacity-25"></i>
                    </div>
                </div>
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
                        <h6 class="card-title text-white mb-3"><i class="fas fa-filter me-2"></i>Filter Subjects</h6>
                        <form method="GET" class="row g-2">
                            <div class="col-md-4">
                                <div class="input-group">
                                    <input type="text" class="form-control" name="search" placeholder="Search subjects..." value="<?php echo htmlspecialchars($search); ?>">
                                    <button class="btn btn-light" type="submit">
                                        <i class="fas fa-search"></i>
                                    </button>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <select class="form-select" name="grade">
                                    <option value="">All Grades</option>
                                    <?php foreach ($grade_levels as $grade): ?>
                                        <option value="<?php echo $grade; ?>" <?php echo $grade_filter === $grade ? 'selected' : ''; ?>>
                                            <?php echo $grade; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <select class="form-select" name="teacher">
                                    <option value="">All Teachers</option>
                                    <?php foreach ($teachers as $teacher): ?>
                                        <option value="<?php echo $teacher['id']; ?>" <?php echo $teacher_filter == $teacher['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($teacher['full_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <a href="manage_subjects.php" class="btn btn-outline-light w-100">
                                    <i class="fas fa-times me-1"></i>Clear
                                </a>
                            </div>
                        </form>
                    </div>
                    <div class="col-md-4 text-end">
                        <button class="btn btn-light" data-bs-toggle="modal" data-bs-target="#addSubjectModal">
                            <i class="fas fa-plus me-1"></i>Add New Subject
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Grade Level Distribution -->
<?php if (!empty($grade_stats)): ?>
<div class="row mb-4">
    <div class="col-12">
        <div class="card manage-subjects-card">
            <div class="card-header bg-white">
                <h6 class="mb-0"><i class="fas fa-chart-pie me-2 text-primary"></i>Subject Distribution by Grade Level</h6>
            </div>
            <div class="card-body">
                <div class="row">
                    <?php foreach ($grade_stats as $grade => $count): 
                        $percentage = $total_subjects > 0 ? ($count / $total_subjects) * 100 : 0;
                        $grade_class = 'grade-other';
                        if (in_array(strtolower($grade), ['kg1', 'kg2', 'kg3', 'nursery'])) {
                            $grade_class = 'grade-' . strtolower($grade);
                        } elseif (is_numeric($grade) && $grade >= 1 && $grade <= 3) {
                            $grade_class = 'grade-' . $grade;
                        }
                    ?>
                    <div class="col-md-2 col-4 mb-3">
                        <div class="text-center">
                            <div class="subject-icon <?php echo $grade_class; ?> mx-auto mb-2">
                                <i class="fas fa-book"></i>
                            </div>
                            <h6 class="mb-1"><?php echo $grade; ?></h6>
                            <h4 class="mb-1 text-dark"><?php echo $count; ?></h4>
                            <small class="text-muted"><?php echo number_format($percentage, 1); ?>%</small>
                            <div class="progress progress-sm mt-1">
                                <div class="progress-bar <?php echo $grade_class; ?>" style="width: <?php echo $percentage; ?>%"></div>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Subjects Grid -->
<div class="row">
    <?php if (empty($subjects)): ?>
        <div class="col-12">
            <div class="card manage-subjects-card">
                <div class="card-body empty-state">
                    <i class="fas fa-book fa-4x mb-3"></i>
                    <h4>No Subjects Found</h4>
                    <p class="text-muted mb-4"><?php echo !empty($search) || !empty($grade_filter) || !empty($teacher_filter) ? 'Try adjusting your filters' : 'Get started by adding your first subject'; ?></p>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addSubjectModal">
                        <i class="fas fa-plus me-2"></i>Add First Subject
                    </button>
                </div>
            </div>
        </div>
    <?php else: ?>
        <?php 
        $color_classes = ['primary', 'success', 'warning', 'info', 'danger'];
        foreach ($subjects as $index => $subject): 
            $color_class = $color_classes[$index % count($color_classes)];
            $grade_class = 'grade-other';
            if (in_array(strtolower($subject['grade_level']), ['kg1', 'kg2', 'kg3', 'nursery'])) {
                $grade_class = 'grade-' . strtolower($subject['grade_level']);
            } elseif (is_numeric($subject['grade_level']) && $subject['grade_level'] >= 1 && $subject['grade_level'] <= 3) {
                $grade_class = 'grade-' . $subject['grade_level'];
            }
        ?>
        <div class="col-xl-4 col-lg-6 col-md-6 mb-4">
            <div class="card subject-card subject-card-<?php echo $color_class; ?> h-100 fade-in-up">
                <div class="card-body">
                    <div class="d-flex align-items-start mb-3">
                        <div class="subject-icon <?php echo $grade_class; ?>">
                            <i class="fas fa-book"></i>
                        </div>
                        <div class="flex-grow-1">
                            <h5 class="card-title mb-1"><?php echo htmlspecialchars($subject['subject_name']); ?></h5>
                            <p class="card-text text-muted small mb-2"><?php echo $subject['subject_code']; ?></p>
                            <span class="grade-badge <?php echo $grade_class; ?>">
                                <?php echo $subject['grade_level']; ?>
                            </span>
                            <?php if ($subject['assignment_count'] > 0): ?>
                                <span class="assignment-badge ms-2">
                                    <i class="fas fa-link me-1"></i><?php echo $subject['assignment_count']; ?> sections
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <?php if ($subject['description']): ?>
                        <p class="card-text text-muted small mb-3">
                            <?php echo substr(htmlspecialchars($subject['description']), 0, 100); ?>
                            <?php if (strlen($subject['description']) > 100): ?>...<?php endif; ?>
                        </p>
                    <?php endif; ?>
                    
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <?php if ($subject['teacher_name']): ?>
                                <span class="teacher-badge">
                                    <i class="fas fa-user me-1"></i><?php echo htmlspecialchars($subject['teacher_name']); ?>
                                </span>
                            <?php else: ?>
                                <span class="badge bg-warning">
                                    <i class="fas fa-exclamation-circle me-1"></i>No Teacher
                                </span>
                            <?php endif; ?>
                            
                            <div class="mt-2">
                                <small class="text-muted">
                                    <i class="fas fa-star me-1"></i><?php echo $subject['credits']; ?> Credit(s)
                                </small>
                            </div>
                        </div>
                        
                        <div class="action-buttons">
                            <button class="btn btn-outline-primary btn-sm" 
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
                            <button class="btn btn-outline-danger btn-sm" 
                                    data-bs-toggle="modal" 
                                    data-bs-target="#deleteSubjectModal"
                                    data-subject-id="<?php echo $subject['id']; ?>"
                                    data-subject-name="<?php echo htmlspecialchars($subject['subject_name']); ?>"
                                    data-assignment-count="<?php echo $subject['assignment_count']; ?>"
                                    onclick="deleteSubject(this)">
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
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
                                <input type="text" class="form-control" name="subject_code" required placeholder="e.g., MATH-KG1">
                                <div class="form-text">Unique identifier for the subject</div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Subject Name *</label>
                                <input type="text" class="form-control" name="subject_name" required placeholder="e.g., Mathematics for KG1">
                            </div>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea class="form-control" name="description" rows="3" placeholder="Brief description of the subject..."></textarea>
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
                                            <?php echo htmlspecialchars($teacher['full_name']); ?> (<?php echo $teacher['teacher_id']; ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Credits</label>
                        <input type="number" class="form-control" name="credits" value="1" min="1" max="5">
                        <div class="form-text">Number of credit units for this subject</div>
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
                                            <?php echo htmlspecialchars($teacher['full_name']); ?> (<?php echo $teacher['teacher_id']; ?>)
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
                    
                    <div id="assignment_warning" class="alert alert-warning d-none">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        This subject is assigned to <strong id="assignment_count"></strong> section(s). 
                        You must remove these assignments before deleting the subject.
                    </div>
                    
                    <div id="no_assignments" class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        This action cannot be undone.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="delete_subject" class="btn btn-danger" id="delete_confirm_btn">Delete Subject</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Enhanced Subjects Management Functionality
document.addEventListener('DOMContentLoaded', function() {
    // Add animation to subject cards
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

    // Observe all subject cards
    document.querySelectorAll('.subject-card').forEach(card => {
        card.style.opacity = '0';
        card.style.transform = 'translateY(20px)';
        card.style.transition = 'all 0.6s ease';
        observer.observe(card);
    });

    // Auto-submit filters on change
    document.querySelectorAll('select[name="grade"], select[name="teacher"]').forEach(select => {
        select.addEventListener('change', function() {
            this.form.submit();
        });
    });

    // Auto-generate subject code based on name and grade
    document.querySelector('input[name="subject_name"]')?.addEventListener('blur', function() {
        const subjectName = this.value.trim();
        const gradeLevel = document.querySelector('select[name="grade_level"]')?.value;
        const subjectCodeInput = document.querySelector('input[name="subject_code"]');
        
        if (subjectName && gradeLevel && !subjectCodeInput.value) {
            const nameAbbr = subjectName.substring(0, 3).toUpperCase();
            const gradeAbbr = gradeLevel.toUpperCase().replace('GRADE ', 'G');
            const code = `${nameAbbr}-${gradeAbbr}`;
            subjectCodeInput.value = code;
        }
    });
});

// Edit subject function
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

// Delete subject function
function deleteSubject(button) {
    const subjectId = button.getAttribute('data-subject-id');
    const subjectName = button.getAttribute('data-subject-name');
    const assignmentCount = parseInt(button.getAttribute('data-assignment-count'));

    document.getElementById('delete_subject_id').value = subjectId;
    document.getElementById('delete_subject_name').textContent = subjectName;

    if (assignmentCount > 0) {
        document.getElementById('assignment_warning').classList.remove('d-none');
        document.getElementById('no_assignments').classList.add('d-none');
        document.getElementById('assignment_count').textContent = assignmentCount;
        document.getElementById('delete_confirm_btn').disabled = true;
    } else {
        document.getElementById('assignment_warning').classList.add('d-none');
        document.getElementById('no_assignments').classList.remove('d-none');
        document.getElementById('delete_confirm_btn').disabled = false;
    }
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

// Search with debounce
let searchTimeout;
document.querySelector('input[name="search"]')?.addEventListener('input', function() {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => {
        this.form.submit();
    }, 500);
});
</script>

<?php require_once '../includes/footer.php'; ?>