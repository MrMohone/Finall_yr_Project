<?php
require_once '../config.php';
require_once '../includes/auth_check.php';

// Ensure only admin/owner can access
if (!has_role(['admin', 'owner'])) {
    redirect('../index.php');
}

$page_title = "Timetable Management - Admas Academy";

// Initialize variables
$error = '';
$success = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_timetable'])) {
        $subject_id = clean_input($_POST['subject_id']);
        $teacher_id = !empty($_POST['teacher_id']) ? clean_input($_POST['teacher_id']) : null;
        $grade_level = clean_input($_POST['grade_level']);
        $day_of_week = clean_input($_POST['day_of_week']);
        $start_time = clean_input($_POST['start_time']);
        $end_time = clean_input($_POST['end_time']);
        $classroom = clean_input($_POST['classroom']);
        $academic_year = clean_input($_POST['academic_year']);
        
        try {
            $stmt = $pdo->prepare("INSERT INTO timetable (subject_id, teacher_id, grade_level, day_of_week, start_time, end_time, classroom, academic_year) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$subject_id, $teacher_id, $grade_level, $day_of_week, $start_time, $end_time, $classroom, $academic_year]);
            $success = "Timetable entry added successfully!";
        } catch(PDOException $e) {
            $error = "Error adding timetable entry: " . $e->getMessage();
        }
    }
    
    if (isset($_POST['edit_timetable'])) {
        $id = clean_input($_POST['timetable_id']);
        $subject_id = clean_input($_POST['subject_id']);
        $teacher_id = !empty($_POST['teacher_id']) ? clean_input($_POST['teacher_id']) : null;
        $grade_level = clean_input($_POST['grade_level']);
        $day_of_week = clean_input($_POST['day_of_week']);
        $start_time = clean_input($_POST['start_time']);
        $end_time = clean_input($_POST['end_time']);
        $classroom = clean_input($_POST['classroom']);
        $academic_year = clean_input($_POST['academic_year']);
        
        try {
            $stmt = $pdo->prepare("UPDATE timetable SET subject_id = ?, teacher_id = ?, grade_level = ?, day_of_week = ?, start_time = ?, end_time = ?, classroom = ?, academic_year = ? WHERE id = ?");
            $stmt->execute([$subject_id, $teacher_id, $grade_level, $day_of_week, $start_time, $end_time, $classroom, $academic_year, $id]);
            $success = "Timetable entry updated successfully!";
        } catch(PDOException $e) {
            $error = "Error updating timetable entry: " . $e->getMessage();
        }
    }
    
    if (isset($_POST['delete_timetable'])) {
        $id = clean_input($_POST['timetable_id']);
        
        try {
            $stmt = $pdo->prepare("DELETE FROM timetable WHERE id = ?");
            $stmt->execute([$id]);
            $success = "Timetable entry deleted successfully!";
        } catch(PDOException $e) {
            $error = "Error deleting timetable entry: " . $e->getMessage();
        }
    }
}

// Get filter parameters
$grade_filter = $_GET['grade'] ?? '';
$day_filter = $_GET['day'] ?? '';
$teacher_filter = $_GET['teacher'] ?? '';

// Build query for fetching timetable
$query = "SELECT t.*, 
          s.subject_name, s.subject_code,
          te.teacher_id as teacher_code, u.full_name as teacher_name,
          sec.section_name
          FROM timetable t
          JOIN subjects s ON t.subject_id = s.id
          LEFT JOIN teachers te ON t.teacher_id = te.id
          LEFT JOIN users u ON te.user_id = u.id
          LEFT JOIN sections sec ON t.grade_level = sec.grade_level
          WHERE 1=1";

$params = [];

if (!empty($grade_filter)) {
    $query .= " AND t.grade_level = ?";
    $params[] = $grade_filter;
}

if (!empty($day_filter)) {
    $query .= " AND t.day_of_week = ?";
    $params[] = $day_filter;
}

if (!empty($teacher_filter)) {
    $query .= " AND t.teacher_id = ?";
    $params[] = $teacher_filter;
}

$query .= " ORDER BY 
          FIELD(t.day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'),
          t.start_time, t.grade_level";

// Fetch timetable data
try {
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $timetable_data = $stmt->fetchAll();
    
    // Group timetable by day for better display
    $timetable_by_day = [];
    foreach ($timetable_data as $entry) {
        $day = $entry['day_of_week'];
        if (!isset($timetable_by_day[$day])) {
            $timetable_by_day[$day] = [];
        }
        $timetable_by_day[$day][] = $entry;
    }
} catch(PDOException $e) {
    $error = "Error fetching timetable data: " . $e->getMessage();
    $timetable_data = [];
    $timetable_by_day = [];
}

// Get subjects, teachers, and sections for dropdowns
try {
    $subjects = $pdo->query("SELECT id, subject_name, subject_code, grade_level FROM subjects ORDER BY grade_level, subject_name")->fetchAll();
    $teachers = $pdo->query("SELECT t.id, u.full_name, t.teacher_id FROM teachers t JOIN users u ON t.user_id = u.id ORDER BY u.full_name")->fetchAll();
    $sections = $pdo->query("SELECT DISTINCT grade_level FROM sections ORDER BY grade_level")->fetchAll(PDO::FETCH_COLUMN);
    $classrooms = $pdo->query("SELECT DISTINCT room_number FROM sections WHERE room_number IS NOT NULL ORDER BY room_number")->fetchAll(PDO::FETCH_COLUMN);
} catch(PDOException $e) {
    $error = "Error loading dropdown data: " . $e->getMessage();
    $subjects = $teachers = $sections = $classrooms = [];
}

// Get statistics
try {
    $total_entries = $pdo->query("SELECT COUNT(*) FROM timetable")->fetchColumn();
    $active_teachers = $pdo->query("SELECT COUNT(DISTINCT teacher_id) FROM timetable WHERE teacher_id IS NOT NULL")->fetchColumn();
    $total_subjects = $pdo->query("SELECT COUNT(DISTINCT subject_id) FROM timetable")->fetchColumn();
    $week_coverage = $pdo->query("SELECT COUNT(DISTINCT day_of_week) FROM timetable")->fetchColumn();
} catch(PDOException $e) {
    $total_entries = $active_teachers = $total_subjects = $week_coverage = 0;
}

require_once '../includes/header.php';
?>

<style>
.timetable-card {
    border: none;
    border-radius: 15px;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
    transition: all 0.3s ease;
    border-left: 4px solid transparent;
}

.timetable-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
}

.day-header {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border-radius: 10px 10px 0 0;
    padding: 15px 20px;
    margin-bottom: 0;
}

.period-card {
    border: none;
    border-radius: 10px;
    margin-bottom: 15px;
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
}

.period-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    width: 4px;
    height: 100%;
}

.period-card:hover {
    transform: translateX(5px);
}

.period-card-primary::before { background: #3498db; }
.period-card-success::before { background: #27ae60; }
.period-card-warning::before { background: #f39c12; }
.period-card-info::before { background: #17a2b8; }
.period-card-danger::before { background: #e74c3c; }

.time-badge {
    background: rgba(255, 255, 255, 0.2);
    color: white;
    border-radius: 20px;
    padding: 5px 12px;
    font-size: 0.8rem;
}

.subject-badge {
    border-radius: 8px;
    padding: 5px 10px;
    font-size: 0.75rem;
    font-weight: 600;
}

.filter-card {
    background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
    color: white;
    border: none;
    border-radius: 15px;
}

.glass-effect {
    background: rgba(255, 255, 255, 0.1);
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.2);
}

.stat-card {
    border: none;
    border-radius: 12px;
    transition: all 0.3s ease;
}

.stat-card:hover {
    transform: translateY(-3px);
}

.empty-state {
    text-align: center;
    padding: 40px 20px;
    color: #6c757d;
}

.day-column {
    min-height: 600px;
}

.period-time {
    font-size: 0.85rem;
    color: #6c757d;
}

.teacher-name {
    font-size: 0.8rem;
    color: #495057;
}

.classroom-badge {
    background: #e9ecef;
    color: #495057;
    border-radius: 6px;
    padding: 3px 8px;
    font-size: 0.7rem;
}

.grade-badge {
    background: #17a2b8;
    color: white;
    border-radius: 6px;
    padding: 3px 8px;
    font-size: 0.7rem;
}

.action-buttons .btn {
    padding: 0.25rem 0.5rem;
    font-size: 0.75rem;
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
    .day-column {
        min-height: auto;
        margin-bottom: 20px;
    }
    
    .period-card {
        margin-bottom: 10px;
    }
}
</style>

<div class="row">
    <!-- Header Section -->
    <div class="col-12 mb-4">
        <div class="card bg-gradient-primary timetable-card">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h3 class="card-title mb-2">📅 School Timetable Management</h3>
                        <p class="card-text  opacity-75 mb-0">
                            Organize and manage class schedules for all grades
                        </p>
                        <small class=" opacity-75">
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
                                    <h4 class="mb-0 "><?php echo $total_entries; ?></h4>
                                    <small class="">Entries</small>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0 "><?php echo $active_teachers; ?></h4>
                                    <small class="">Teachers</small>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0 "><?php echo $total_subjects; ?></h4>
                                    <small class="">Subjects</small>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0 "><?php echo $week_coverage; ?>/6</h4>
                                    <small class="">Days</small>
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
                        <h6 class="card-title text-muted mb-2">Total Schedule Entries</h6>
                        <h3 class="mb-0 text-primary"><?php echo $total_entries; ?></h3>
                        <small class="text-muted">All scheduled classes</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-calendar-check fa-2x text-primary opacity-25"></i>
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
                        <small class="text-muted">With assigned classes</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-chalkboard-teacher fa-2x text-success opacity-25"></i>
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
                        <h6 class="card-title text-muted mb-2">Subjects Scheduled</h6>
                        <h3 class="mb-0 text-info"><?php echo $total_subjects; ?></h3>
                        <small class="text-muted">In timetable</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-book fa-2x text-info opacity-25"></i>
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
                        <h6 class="card-title text-muted mb-2">Week Coverage</h6>
                        <h3 class="mb-0 text-warning"><?php echo $week_coverage; ?>/6 Days</h3>
                        <small class="text-muted">Monday to Saturday</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-calendar-week fa-2x text-warning opacity-25"></i>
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
                        <h6 class="card-title text-white mb-3"><i class="fas fa-filter me-2"></i>Filter Timetable</h6>
                        <form method="GET" class="row g-2">
                            <div class="col-md-3">
                                <select class="form-select" name="grade">
                                    <option value="">All Grades</option>
                                    <?php foreach ($sections as $grade): ?>
                                        <option value="<?php echo $grade; ?>" <?php echo $grade_filter === $grade ? 'selected' : ''; ?>>
                                            <?php echo $grade; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <select class="form-select" name="day">
                                    <option value="">All Days</option>
                                    <option value="Monday" <?php echo $day_filter === 'Monday' ? 'selected' : ''; ?>>Monday</option>
                                    <option value="Tuesday" <?php echo $day_filter === 'Tuesday' ? 'selected' : ''; ?>>Tuesday</option>
                                    <option value="Wednesday" <?php echo $day_filter === 'Wednesday' ? 'selected' : ''; ?>>Wednesday</option>
                                    <option value="Thursday" <?php echo $day_filter === 'Thursday' ? 'selected' : ''; ?>>Thursday</option>
                                    <option value="Friday" <?php echo $day_filter === 'Friday' ? 'selected' : ''; ?>>Friday</option>
                                    <option value="Saturday" <?php echo $day_filter === 'Saturday' ? 'selected' : ''; ?>>Saturday</option>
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
                            <div class="col-md-3">
                                <div class="d-flex gap-2">
                                    <button type="submit" class="btn btn-light btn-sm w-100">
                                        <i class="fas fa-search me-1"></i>Apply
                                    </button>
                                    <a href="timetable.php" class="btn btn-outline-light btn-sm">
                                        <i class="fas fa-times me-1"></i>Clear
                                    </a>
                                </div>
                            </div>
                        </form>
                    </div>
                    <div class="col-md-4 text-end">
                        <button class="btn btn-light" data-bs-toggle="modal" data-bs-target="#addTimetableModal">
                            <i class="fas fa-plus me-1"></i>Add Schedule
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Timetable Display -->
<div class="row">
    <?php
    $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
    $color_classes = ['primary', 'success', 'warning', 'info', 'danger', 'secondary'];
    
    foreach ($days as $index => $day):
        $day_data = $timetable_by_day[$day] ?? [];
        $color_class = $color_classes[$index % count($color_classes)];
    ?>
    <div class="col-xl-4 col-lg-6 col-md-6 mb-4">
        <div class="card timetable-card h-100">
            <div class="day-header">
                <h5 class="mb-0">
                    <i class="fas fa-calendar-day me-2"></i><?php echo $day; ?>
                    <span class="badge bg-light text-dark ms-2"><?php echo count($day_data); ?> classes</span>
                </h5>
            </div>
            <div class="card-body day-column">
                <?php if (empty($day_data)): ?>
                    <div class="empty-state">
                        <i class="fas fa-calendar-times fa-3x mb-3"></i>
                        <p>No classes scheduled</p>
                        <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#addTimetableModal">
                            <i class="fas fa-plus me-1"></i>Add Class
                        </button>
                    </div>
                <?php else: ?>
                    <?php foreach ($day_data as $entry): 
                        $card_color = $color_classes[array_rand($color_classes)];
                    ?>
                        <div class="card period-card period-card-<?php echo $card_color; ?> mb-3 fade-in-up">
                            <div class="card-body p-3">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <div>
                                        <h6 class="card-title mb-1"><?php echo htmlspecialchars($entry['subject_name']); ?></h6>
                                        <span class="badge subject-badge bg-<?php echo $card_color; ?>">
                                            <?php echo $entry['subject_code']; ?>
                                        </span>
                                    </div>
                                    <span class="time-badge bg-<?php echo $card_color; ?>">
                                        <?php echo date('g:i A', strtotime($entry['start_time'])); ?>
                                    </span>
                                </div>
                                
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <?php if ($entry['teacher_name']): ?>
                                            <p class="teacher-name mb-1">
                                                <i class="fas fa-user me-1"></i>
                                                <?php echo htmlspecialchars($entry['teacher_name']); ?>
                                            </p>
                                        <?php endif; ?>
                                        
                                        <div class="d-flex gap-2">
                                            <span class="grade-badge">
                                                <i class="fas fa-graduation-cap me-1"></i><?php echo $entry['grade_level']; ?>
                                            </span>
                                            <?php if ($entry['classroom']): ?>
                                                <span class="classroom-badge">
                                                    <i class="fas fa-door-open me-1"></i><?php echo $entry['classroom']; ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    
                                    <div class="action-buttons">
                                        <button class="btn btn-sm btn-outline-primary" 
                                                data-bs-toggle="modal" 
                                                data-bs-target="#editTimetableModal"
                                                data-entry-id="<?php echo $entry['id']; ?>"
                                                data-subject-id="<?php echo $entry['subject_id']; ?>"
                                                data-teacher-id="<?php echo $entry['teacher_id']; ?>"
                                                data-grade-level="<?php echo $entry['grade_level']; ?>"
                                                data-day-of-week="<?php echo $entry['day_of_week']; ?>"
                                                data-start-time="<?php echo $entry['start_time']; ?>"
                                                data-end-time="<?php echo $entry['end_time']; ?>"
                                                data-classroom="<?php echo $entry['classroom']; ?>"
                                                data-academic-year="<?php echo $entry['academic_year']; ?>"
                                                onclick="editTimetable(this)">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <button class="btn btn-sm btn-outline-danger" 
                                                data-bs-toggle="modal" 
                                                data-bs-target="#deleteTimetableModal"
                                                data-entry-id="<?php echo $entry['id']; ?>"
                                                data-subject-name="<?php echo htmlspecialchars($entry['subject_name']); ?>"
                                                data-day-of-week="<?php echo $entry['day_of_week']; ?>"
                                                data-start-time="<?php echo date('g:i A', strtotime($entry['start_time'])); ?>"
                                                onclick="deleteTimetable(this)">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </div>
                                </div>
                                
                                <div class="period-time mt-2">
                                    <small class="text-muted">
                                        <i class="fas fa-clock me-1"></i>
                                        <?php echo date('g:i A', strtotime($entry['start_time'])); ?> - 
                                        <?php echo date('g:i A', strtotime($entry['end_time'])); ?>
                                    </small>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Add Timetable Modal -->
<div class="modal fade" id="addTimetableModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-plus me-2"></i>Add New Schedule
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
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
                                            <?php echo htmlspecialchars($subject['subject_name']); ?> (<?php echo $subject['grade_level']; ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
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
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Grade Level *</label>
                                <select class="form-select" name="grade_level" required>
                                    <option value="">Select Grade Level</option>
                                    <?php foreach($sections as $grade): ?>
                                        <option value="<?php echo $grade; ?>"><?php echo $grade; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Day of Week *</label>
                                <select class="form-select" name="day_of_week" required>
                                    <option value="">Select Day</option>
                                    <option value="Monday">Monday</option>
                                    <option value="Tuesday">Tuesday</option>
                                    <option value="Wednesday">Wednesday</option>
                                    <option value="Thursday">Thursday</option>
                                    <option value="Friday">Friday</option>
                                    <option value="Saturday">Saturday</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Start Time *</label>
                                <input type="time" class="form-control" name="start_time" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">End Time *</label>
                                <input type="time" class="form-control" name="end_time" required>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Classroom</label>
                                <select class="form-select" name="classroom">
                                    <option value="">Select Classroom</option>
                                    <?php foreach($classrooms as $room): ?>
                                        <option value="<?php echo $room; ?>"><?php echo $room; ?></option>
                                    <?php endforeach; ?>
                                </select>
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
                    <button type="submit" name="add_timetable" class="btn btn-primary">Add Schedule</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Timetable Modal -->
<div class="modal fade" id="editTimetableModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" id="edit_timetable_id" name="timetable_id">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-edit me-2"></i>Edit Schedule
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Subject *</label>
                                <select class="form-select" id="edit_subject_id" name="subject_id" required>
                                    <option value="">Select Subject</option>
                                    <?php foreach($subjects as $subject): ?>
                                        <option value="<?php echo $subject['id']; ?>">
                                            <?php echo htmlspecialchars($subject['subject_name']); ?> (<?php echo $subject['grade_level']; ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Teacher</label>
                                <select class="form-select" id="edit_teacher_id" name="teacher_id">
                                    <option value="">Select Teacher</option>
                                    <?php foreach($teachers as $teacher): ?>
                                        <option value="<?php echo $teacher['id']; ?>">
                                            <?php echo htmlspecialchars($teacher['full_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Grade Level *</label>
                                <select class="form-select" id="edit_grade_level" name="grade_level" required>
                                    <option value="">Select Grade Level</option>
                                    <?php foreach($sections as $grade): ?>
                                        <option value="<?php echo $grade; ?>"><?php echo $grade; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Day of Week *</label>
                                <select class="form-select" id="edit_day_of_week" name="day_of_week" required>
                                    <option value="">Select Day</option>
                                    <option value="Monday">Monday</option>
                                    <option value="Tuesday">Tuesday</option>
                                    <option value="Wednesday">Wednesday</option>
                                    <option value="Thursday">Thursday</option>
                                    <option value="Friday">Friday</option>
                                    <option value="Saturday">Saturday</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Start Time *</label>
                                <input type="time" class="form-control" id="edit_start_time" name="start_time" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">End Time *</label>
                                <input type="time" class="form-control" id="edit_end_time" name="end_time" required>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Classroom</label>
                                <select class="form-select" id="edit_classroom" name="classroom">
                                    <option value="">Select Classroom</option>
                                    <?php foreach($classrooms as $room): ?>
                                        <option value="<?php echo $room; ?>"><?php echo $room; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Academic Year</label>
                                <input type="text" class="form-control" id="edit_academic_year" name="academic_year">
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="edit_timetable" class="btn btn-primary">Update Schedule</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Delete Timetable Modal -->
<div class="modal fade" id="deleteTimetableModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" id="delete_timetable_id" name="timetable_id">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-trash me-2"></i>Delete Schedule
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to delete this schedule entry?</p>
                    <div class="alert alert-warning">
                        <p class="mb-1"><strong>Subject:</strong> <span id="delete_subject_name"></span></p>
                        <p class="mb-1"><strong>Day:</strong> <span id="delete_day_of_week"></span></p>
                        <p class="mb-0"><strong>Time:</strong> <span id="delete_start_time"></span></p>
                    </div>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        This action cannot be undone.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="delete_timetable" class="btn btn-danger">Delete Schedule</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Enhanced Timetable Functionality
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

    // Add animation to timetable cards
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

    // Observe all timetable cards
    document.querySelectorAll('.period-card').forEach(card => {
        card.style.opacity = '0';
        card.style.transform = 'translateY(20px)';
        card.style.transition = 'all 0.6s ease';
        observer.observe(card);
    });

    // Auto-submit filters on change
    document.querySelectorAll('select[name="grade"], select[name="day"], select[name="teacher"]').forEach(select => {
        select.addEventListener('change', function() {
            this.form.submit();
        });
    });

    // Highlight current day
    const today = new Date().toLocaleDateString('en-US', { weekday: 'long' });
    document.querySelectorAll('.day-header').forEach(header => {
        if (header.textContent.includes(today)) {
            header.style.background = 'linear-gradient(135deg, #ff6b6b 0%, #ee5a24 100%)';
        }
    });
});

// Edit timetable function
function editTimetable(button) {
    const entryId = button.getAttribute('data-entry-id');
    const subjectId = button.getAttribute('data-subject-id');
    const teacherId = button.getAttribute('data-teacher-id');
    const gradeLevel = button.getAttribute('data-grade-level');
    const dayOfWeek = button.getAttribute('data-day-of-week');
    const startTime = button.getAttribute('data-start-time');
    const endTime = button.getAttribute('data-end-time');
    const classroom = button.getAttribute('data-classroom');
    const academicYear = button.getAttribute('data-academic-year');

    document.getElementById('edit_timetable_id').value = entryId;
    document.getElementById('edit_subject_id').value = subjectId;
    document.getElementById('edit_teacher_id').value = teacherId;
    document.getElementById('edit_grade_level').value = gradeLevel;
    document.getElementById('edit_day_of_week').value = dayOfWeek;
    document.getElementById('edit_start_time').value = startTime;
    document.getElementById('edit_end_time').value = endTime;
    document.getElementById('edit_classroom').value = classroom;
    document.getElementById('edit_academic_year').value = academicYear;
}

// Delete timetable function
function deleteTimetable(button) {
    const entryId = button.getAttribute('data-entry-id');
    const subjectName = button.getAttribute('data-subject-name');
    const dayOfWeek = button.getAttribute('data-day-of-week');
    const startTime = button.getAttribute('data-start-time');

    document.getElementById('delete_timetable_id').value = entryId;
    document.getElementById('delete_subject_name').textContent = subjectName;
    document.getElementById('delete_day_of_week').textContent = dayOfWeek;
    document.getElementById('delete_start_time').textContent = startTime;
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

// Auto-populate end time based on start time
document.querySelector('input[name="start_time"]')?.addEventListener('change', function() {
    const startTime = this.value;
    if (startTime) {
        const [hours, minutes] = startTime.split(':');
        const endHours = (parseInt(hours) + 1) % 24;
        const endTime = `${endHours.toString().padStart(2, '0')}:${minutes}`;
        document.querySelector('input[name="end_time"]').value = endTime;
    }
});
</script>

<?php require_once '../includes/footer.php'; ?>