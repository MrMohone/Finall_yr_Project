<?php
require_once '../config.php';
require_once '../includes/auth_check.php';

// Ensure only teachers can access
if (!has_role(['teacher'])) {
    redirect('../index.php');
}

$page_title = "My Timetable - Admas Academy";

// Initialize variables
$error = '';
$success = '';

// Get teacher information
$teacher_id = null;
$teacher_info = null;
try {
    $stmt = $pdo->prepare("SELECT t.*, u.full_name, u.email, u.phone 
                          FROM teachers t 
                          JOIN users u ON t.user_id = u.id 
                          WHERE t.user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $teacher_info = $stmt->fetch();
    $teacher_id = $teacher_info['id'];
} catch(PDOException $e) {
    $error = "Error loading teacher information: " . $e->getMessage();
}

// Get filter parameters
$grade_filter = $_GET['grade'] ?? '';
$day_filter = $_GET['day'] ?? '';
$week_filter = $_GET['week'] ?? 'current';

// Build query for fetching timetable
$query = "SELECT t.*, 
          s.subject_name, s.subject_code,
          sec.section_name, sec.room_number,
          u.full_name as teacher_name
          FROM timetable t
          JOIN subjects s ON t.subject_id = s.id
          JOIN sections sec ON t.grade_level = sec.grade_level
          JOIN teachers te ON t.teacher_id = te.id
          JOIN users u ON te.user_id = u.id
          WHERE t.teacher_id = ?";

$params = [$teacher_id];

if (!empty($grade_filter)) {
    $query .= " AND t.grade_level = ?";
    $params[] = $grade_filter;
}

if (!empty($day_filter)) {
    $query .= " AND t.day_of_week = ?";
    $params[] = $day_filter;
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
    
    // Get statistics
    $total_classes = count($timetable_data);
    $days_with_classes = count($timetable_by_day);
    
    // Get assigned grades
    $assigned_grades = $pdo->prepare("
        SELECT DISTINCT t.grade_level 
        FROM timetable t 
        WHERE t.teacher_id = ? 
        ORDER BY t.grade_level
    ");
    $assigned_grades->execute([$teacher_id]);
    $grades = $assigned_grades->fetchAll(PDO::FETCH_COLUMN);
    
    // Get weekly hours
    $weekly_hours = $pdo->prepare("
        SELECT SEC_TO_TIME(SUM(TIME_TO_SEC(TIMEDIFF(t.end_time, t.start_time)))) as total_time
        FROM timetable t
        WHERE t.teacher_id = ?
    ");
    $weekly_hours->execute([$teacher_id]);
    $total_weekly_time = $weekly_hours->fetchColumn();
    
} catch(PDOException $e) {
    $error = "Error fetching timetable data: " . $e->getMessage();
    $timetable_data = [];
    $timetable_by_day = [];
    $grades = [];
    $total_classes = 0;
    $days_with_classes = 0;
    $total_weekly_time = '00:00:00';
}

// Get today's classes for quick overview
try {
    $today = date('l');
    $today_classes = $pdo->prepare("
        SELECT t.*, s.subject_name, s.subject_code, sec.section_name, sec.room_number
        FROM timetable t
        JOIN subjects s ON t.subject_id = s.id
        JOIN sections sec ON t.grade_level = sec.grade_level
        WHERE t.teacher_id = ? AND t.day_of_week = ?
        ORDER BY t.start_time
    ");
    $today_classes->execute([$teacher_id, $today]);
    $todays_schedule = $today_classes->fetchAll();
} catch(PDOException $e) {
    $todays_schedule = [];
}

require_once '../includes/header.php';
?>

<style>
.teacher-timetable-card {
    border: none;
    border-radius: 15px;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
    transition: all 0.3s ease;
    border-left: 4px solid transparent;
}

.teacher-timetable-card:hover {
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
    min-height: 400px;
}

.period-time {
    font-size: 0.85rem;
    color: #6c757d;
}

.grade-badge {
    background: #17a2b8;
    color: white;
    border-radius: 6px;
    padding: 3px 8px;
    font-size: 0.7rem;
}

.classroom-badge {
    background: #e9ecef;
    color: #495057;
    border-radius: 6px;
    padding: 3px 8px;
    font-size: 0.7rem;
}

.action-buttons .btn {
    padding: 0.25rem 0.5rem;
    font-size: 0.75rem;
}

.current-class {
    border: 2px solid #28a745;
    animation: pulse 2s infinite;
}

@keyframes pulse {
    0% { box-shadow: 0 0 0 0 rgba(40, 167, 69, 0.4); }
    70% { box-shadow: 0 0 0 10px rgba(40, 167, 69, 0); }
    100% { box-shadow: 0 0 0 0 rgba(40, 167, 69, 0); }
}

/* Weekly view styles */
.weekly-grid {
    display: grid;
    grid-template-columns: 100px repeat(6, 1fr);
    gap: 1px;
    background: #dee2e6;
    border-radius: 10px;
    overflow: hidden;
}

.weekly-header {
    background: #343a40;
    color: white;
    padding: 15px;
    text-align: center;
    font-weight: 600;
}

.weekly-cell {
    background: white;
    padding: 10px;
    min-height: 80px;
    border-bottom: 1px solid #dee2e6;
}

.time-slot {
    background: #f8f9fa;
    font-weight: 600;
    text-align: center;
}

.class-slot {
    background: #e3f2fd;
    border-radius: 5px;
    padding: 8px;
    margin-bottom: 5px;
    border-left: 3px solid #2196f3;
    font-size: 0.8rem;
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
    
    .weekly-grid {
        grid-template-columns: 60px repeat(6, 1fr);
        font-size: 0.8rem;
    }
    
    .weekly-cell {
        padding: 5px;
        min-height: 60px;
    }
}

/* Print styles */
@media print {
    .no-print {
        display: none !important;
    }
    
    .teacher-timetable-card {
        box-shadow: none;
        border: 1px solid #dee2e6;
    }
}
</style>

<div class="row">
    <!-- Header Section -->
    <div class="col-12 mb-4">
        <div class="card bg-gradient-primary teacher-timetable-card">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h3 class="card-title mb-2">📅 My Teaching Schedule</h3>
                        <p class="card-text opacity-75 mb-0">
                            Personal timetable for <?php echo htmlspecialchars($teacher_info['full_name'] ?? 'Teacher'); ?>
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
                                    <h4 class="mb-0"><?php echo $total_classes; ?></h4>
                                    <small>Classes</small>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0"><?php echo $days_with_classes; ?></h4>
                                    <small>Days</small>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0"><?php echo count($grades); ?></h4>
                                    <small>Grades</small>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0"><?php echo substr($total_weekly_time, 0, 5); ?></h4>
                                    <small>Hours</small>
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
                        <h6 class="card-title text-muted mb-2">Weekly Classes</h6>
                        <h3 class="mb-0 text-primary"><?php echo $total_classes; ?></h3>
                        <small class="text-muted">Scheduled per week</small>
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
                        <h6 class="card-title text-muted mb-2">Teaching Days</h6>
                        <h3 class="mb-0 text-success"><?php echo $days_with_classes; ?>/6</h3>
                        <small class="text-muted">Active days</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-calendar-week fa-2x text-success opacity-25"></i>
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
                        <h6 class="card-title text-muted mb-2">Grade Levels</h6>
                        <h3 class="mb-0 text-info"><?php echo count($grades); ?></h3>
                        <small class="text-muted">Different grades</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-graduation-cap fa-2x text-info opacity-25"></i>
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
                        <h6 class="card-title text-muted mb-2">Weekly Hours</h6>
                        <h3 class="mb-0 text-warning"><?php echo substr($total_weekly_time, 0, 5); ?>h</h3>
                        <small class="text-muted">Teaching time</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-clock fa-2x text-warning opacity-25"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Today's Classes Quick Overview -->
<?php if (!empty($todays_schedule)): ?>
<div class="row mb-4">
    <div class="col-12">
        <div class="card teacher-timetable-card border-warning">
            <div class="card-header bg-warning text-dark">
                <h6 class="mb-0">
                    <i class="fas fa-calendar-day me-2"></i>Today's Classes (<?php echo date('l'); ?>)
                </h6>
            </div>
            <div class="card-body">
                <div class="row">
                    <?php 
                    $current_time = date('H:i:s');
                    $has_current_class = false;
                    
                    foreach ($todays_schedule as $class): 
                        $class_start = $class['start_time'];
                        $class_end = $class['end_time'];
                        $is_current = ($current_time >= $class_start && $current_time <= $class_end);
                        $is_upcoming = ($current_time < $class_start);
                        $has_current_class = $has_current_class || $is_current;
                    ?>
                        <div class="col-md-4 mb-3">
                            <div class="card period-card <?php echo $is_current ? 'current-class' : ($is_upcoming ? 'period-card-success' : 'period-card-primary'); ?>">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <div>
                                            <h6 class="card-title mb-1"><?php echo htmlspecialchars($class['subject_name']); ?></h6>
                                            <span class="badge subject-badge bg-<?php echo $is_current ? 'success' : 'primary'; ?>">
                                                <?php echo $class['subject_code']; ?>
                                            </span>
                                        </div>
                                        <span class="time-badge bg-<?php echo $is_current ? 'success' : 'primary'; ?>">
                                            <?php echo date('g:i A', strtotime($class['start_time'])); ?>
                                        </span>
                                    </div>
                                    
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div>
                                            <p class="mb-1 text-muted small">
                                                <i class="fas fa-door-open me-1"></i><?php echo $class['section_name']; ?>
                                                <?php if ($class['room_number']): ?>
                                                    <br><i class="fas fa-map-marker-alt me-1"></i><?php echo $class['room_number']; ?>
                                                <?php endif; ?>
                                            </p>
                                            <span class="grade-badge">
                                                <?php echo $class['grade_level']; ?>
                                            </span>
                                        </div>
                                        
                                        <?php if ($is_current): ?>
                                            <span class="badge bg-success">In Progress</span>
                                        <?php elseif ($is_upcoming): ?>
                                            <span class="badge bg-info">Upcoming</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">Completed</span>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <div class="mt-2">
                                        <?php if ($is_current || $is_upcoming): ?>
                                            <a href="take_attendance.php?subject_id=<?php echo $class['subject_id']; ?>&section=<?php echo urlencode($class['section_name']); ?>" 
                                               class="btn btn-sm btn-success">
                                                <i class="fas fa-clipboard-check me-1"></i>Attendance
                                            </a>
                                        <?php endif; ?>
                                        <a href="upload_marks.php?subject_id=<?php echo $class['subject_id']; ?>" 
                                           class="btn btn-sm btn-info">
                                            <i class="fas fa-chart-line me-1"></i>Marks
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                
                <?php if (!$has_current_class && !empty($todays_schedule)): ?>
                    <div class="text-center mt-3">
                        <p class="text-muted mb-0">
                            <i class="fas fa-info-circle me-1"></i>
                            No classes in progress. Next class: 
                            <?php 
                            $next_class = null;
                            foreach ($todays_schedule as $class) {
                                if ($class['start_time'] > $current_time) {
                                    $next_class = $class;
                                    break;
                                }
                            }
                            if ($next_class) {
                                echo htmlspecialchars($next_class['subject_name']) . ' at ' . date('g:i A', strtotime($next_class['start_time']));
                            } else {
                                echo 'All classes completed for today.';
                            }
                            ?>
                        </p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Filters and Actions -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card filter-card">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h6 class="card-title text-white mb-3"><i class="fas fa-filter me-2"></i>Filter Schedule</h6>
                        <form method="GET" class="row g-2">
                            <div class="col-md-4">
                                <select class="form-select" name="grade">
                                    <option value="">All Grades</option>
                                    <?php foreach ($grades as $grade): ?>
                                        <option value="<?php echo $grade; ?>" <?php echo $grade_filter === $grade ? 'selected' : ''; ?>>
                                            <?php echo $grade; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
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
                            <div class="col-md-4">
                                <div class="d-flex gap-2">
                                    <button type="submit" class="btn btn-light btn-sm w-100">
                                        <i class="fas fa-search me-1"></i>Apply
                                    </button>
                                    <a href="timetable.php" class="btn btn-outline-light btn-sm">
                                        <i class="fas fa-times me-1"></i>Clear
                                    </a>
                                    <button type="button" class="btn btn-outline-light btn-sm no-print" onclick="window.print()">
                                        <i class="fas fa-print me-1"></i>Print
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                    <div class="col-md-4 text-end">
                        <div class="btn-group">
                            <a href="../teacher_dashboard.php" class="btn btn-light">
                                <i class="fas fa-tachometer-alt me-1"></i>Dashboard
                            </a>
                            <a href="take_attendance.php" class="btn btn-light">
                                <i class="fas fa-clipboard-check me-1"></i>Attendance
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Weekly Timetable View -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card teacher-timetable-card">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h6 class="mb-0">
                    <i class="fas fa-calendar-week me-2 text-primary"></i>Weekly Schedule View
                </h6>
                <small class="text-muted"><?php echo $teacher_info['full_name'] ?? 'Teacher'; ?>'s Timetable</small>
            </div>
            <div class="card-body p-0">
                <div class="weekly-grid">
                    <!-- Time slots header -->
                    <div class="weekly-header time-slot">Time</div>
                    <div class="weekly-header">Monday</div>
                    <div class="weekly-header">Tuesday</div>
                    <div class="weekly-header">Wednesday</div>
                    <div class="weekly-header">Thursday</div>
                    <div class="weekly-header">Friday</div>
                    <div class="weekly-header">Saturday</div>
                    
                    <!-- Time slots and classes -->
                    <?php
                    // Define time slots (8 AM to 3 PM)
                    $time_slots = [
                        '08:00:00', '09:00:00', '10:00:00', '11:00:00', 
                        '12:00:00', '13:00:00', '14:00:00', '15:00:00'
                    ];
                    
                    foreach ($time_slots as $time_slot):
                        $display_time = date('g:i A', strtotime($time_slot));
                    ?>
                        <div class="weekly-cell time-slot"><?php echo $display_time; ?></div>
                        
                        <?php 
                        $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
                        foreach ($days as $day): 
                            $classes_in_slot = array_filter($timetable_by_day[$day] ?? [], function($class) use ($time_slot) {
                                $class_start = substr($class['start_time'], 0, 5);
                                $slot_time = substr($time_slot, 0, 5);
                                return $class_start === $slot_time;
                            });
                        ?>
                            <div class="weekly-cell">
                                <?php foreach ($classes_in_slot as $class): ?>
                                    <div class="class-slot">
                                        <strong><?php echo htmlspecialchars($class['subject_name']); ?></strong>
                                        <br>
                                        <small><?php echo $class['section_name']; ?> (<?php echo $class['grade_level']; ?>)</small>
                                        <br>
                                        <small class="text-muted"><?php echo $class['room_number']; ?></small>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Daily Timetable Display -->
<div class="row">
    <?php
    $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
    $color_classes = ['primary', 'success', 'warning', 'info', 'danger', 'secondary'];
    
    foreach ($days as $index => $day):
        $day_data = $timetable_by_day[$day] ?? [];
        $color_class = $color_classes[$index % count($color_classes)];
        $is_today = (date('l') === $day);
    ?>
    <div class="col-xl-4 col-lg-6 col-md-6 mb-4">
        <div class="card teacher-timetable-card h-100 <?php echo $is_today ? 'border-warning' : ''; ?>">
            <div class="day-header <?php echo $is_today ? 'bg-warning text-dark' : ''; ?>">
                <h5 class="mb-0">
                    <i class="fas fa-calendar-day me-2"></i><?php echo $day; ?>
                    <?php if ($is_today): ?>
                        <span class="badge bg-dark ms-2">Today</span>
                    <?php endif; ?>
                    <span class="badge bg-light text-dark ms-2"><?php echo count($day_data); ?> classes</span>
                </h5>
            </div>
            <div class="card-body day-column">
                <?php if (empty($day_data)): ?>
                    <div class="empty-state">
                        <i class="fas fa-calendar-times fa-2x mb-3"></i>
                        <p>No classes scheduled</p>
                        <small class="text-muted">Free day</small>
                    </div>
                <?php else: ?>
                    <?php 
                    $current_time = date('H:i:s');
                    foreach ($day_data as $entry): 
                        $card_color = $color_classes[array_rand($color_classes)];
                        $is_current_time = $is_today && ($current_time >= $entry['start_time'] && $current_time <= $entry['end_time']);
                    ?>
                        <div class="card period-card period-card-<?php echo $card_color; ?> mb-3 <?php echo $is_current_time ? 'current-class' : ''; ?>">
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
                                        <p class="mb-1 text-muted small">
                                            <i class="fas fa-door-open me-1"></i><?php echo $entry['section_name']; ?>
                                            <?php if ($entry['room_number']): ?>
                                                <br><i class="fas fa-map-marker-alt me-1"></i><?php echo $entry['room_number']; ?>
                                            <?php endif; ?>
                                        </p>
                                        
                                        <div class="d-flex gap-2">
                                            <span class="grade-badge">
                                                <i class="fas fa-graduation-cap me-1"></i><?php echo $entry['grade_level']; ?>
                                            </span>
                                        </div>
                                    </div>
                                    
                                    <?php if ($is_current_time): ?>
                                        <span class="badge bg-success">
                                            <i class="fas fa-play-circle me-1"></i>Now
                                        </span>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="period-time mt-2">
                                    <small class="text-muted">
                                        <i class="fas fa-clock me-1"></i>
                                        <?php echo date('g:i A', strtotime($entry['start_time'])); ?> - 
                                        <?php echo date('g:i A', strtotime($entry['end_time'])); ?>
                                    </small>
                                </div>
                                
                                <div class="mt-3">
                                    <a href="take_attendance.php?subject_id=<?php echo $entry['subject_id']; ?>&section=<?php echo urlencode($entry['section_name']); ?>" 
                                       class="btn btn-sm btn-outline-success">
                                        <i class="fas fa-clipboard-check me-1"></i>Attendance
                                    </a>
                                    <a href="upload_marks.php?subject_id=<?php echo $entry['subject_id']; ?>" 
                                       class="btn btn-sm btn-outline-info">
                                        <i class="fas fa-chart-line me-1"></i>Marks
                                    </a>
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

<script>
// Enhanced Teacher Timetable Functionality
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
    document.querySelectorAll('select[name="grade"], select[name="day"]').forEach(select => {
        select.addEventListener('change', function() {
            this.form.submit();
        });
    });

    // Highlight current time in weekly view
    function highlightCurrentTime() {
        const currentHour = new Date().getHours();
        const currentMinute = new Date().getMinutes();
        const currentTime = currentHour + ':' + (currentMinute < 10 ? '0' : '') + currentMinute;
        
        document.querySelectorAll('.time-slot').forEach(slot => {
            const slotTime = slot.textContent.trim();
            if (slotTime.includes(currentTime.substring(0, 2))) {
                slot.style.background = '#28a745';
                slot.style.color = 'white';
            }
        });
    }
    highlightCurrentTime();

    // Add scroll to current day
    const todayElement = document.querySelector('.border-warning');
    if (todayElement) {
        todayElement.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
});

// Print functionality
function printTimetable() {
    const printContent = document.querySelector('.teacher-timetable-card').innerHTML;
    const originalContent = document.body.innerHTML;
    
    document.body.innerHTML = printContent;
    window.print();
    document.body.innerHTML = originalContent;
    window.location.reload();
}

// Export as PDF (placeholder function)
function exportAsPDF() {
    showToast('PDF export feature coming soon!', 'info');
}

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

// Quick navigation
function quickNavigate(page) {
    switch(page) {
        case 'attendance':
            window.location.href = 'take_attendance.php';
            break;
        case 'marks':
            window.location.href = 'upload_marks.php';
            break;
        case 'dashboard':
            window.location.href = '../teacher_dashboard.php';
            break;
    }
}
</script>

<?php require_once '../includes/footer.php'; ?>