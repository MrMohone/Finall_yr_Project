<?php
require_once '../config.php';
require_once '../includes/auth_check.php';

// Ensure only students can access
if (!has_role(['student'])) {
    redirect('../index.php');
}

$page_title = "Class Timetable - Admas Academy";

// Initialize variables
$error = '';
$success = '';

// Get student information
$student_id = $_SESSION['user_id'];
try {
    $student_stmt = $pdo->prepare("
        SELECT s.*, u.full_name, u.email, sec.section_name, sec.grade_level 
        FROM students s 
        JOIN users u ON s.user_id = u.id 
        LEFT JOIN sections sec ON s.section_id = sec.id 
        WHERE s.user_id = ?
    ");
    $student_stmt->execute([$student_id]);
    $student = $student_stmt->fetch();
    
    if (!$student) {
        $error = "Student profile not found!";
    }
} catch(PDOException $e) {
    $error = "Error loading student information: " . $e->getMessage();
}

// Get timetable data
try {
    // Get all days and periods for the student's grade level
    $timetable_stmt = $pdo->prepare("
        SELECT t.*, s.subject_name, s.subject_code, 
               te.teacher_id, u.full_name as teacher_name,
               sec.section_name
        FROM timetable t 
        JOIN subjects s ON t.subject_id = s.id 
        LEFT JOIN teachers te ON t.teacher_id = te.id 
        LEFT JOIN users u ON te.user_id = u.id 
        LEFT JOIN sections sec ON t.grade_level = sec.grade_level
        WHERE t.grade_level = ? 
        ORDER BY 
            FIELD(t.day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'),
            t.start_time
    ");
    $timetable_stmt->execute([$student['grade_level']]);
    $timetable_data = $timetable_stmt->fetchAll();
    
    // Organize data by day and time
    $timetable = [];
    $unique_times = [];
    
    foreach ($timetable_data as $class) {
        $day = $class['day_of_week'];
        $time_slot = $class['start_time'] . ' - ' . $class['end_time'];
        
        if (!in_array($time_slot, $unique_times)) {
            $unique_times[] = $time_slot;
        }
        
        if (!isset($timetable[$day])) {
            $timetable[$day] = [];
        }
        
        $timetable[$day][$time_slot] = $class;
    }
    
    // Sort times chronologically
    usort($unique_times, function($a, $b) {
        $timeA = explode(' - ', $a)[0];
        $timeB = explode(' - ', $b)[0];
        return strtotime($timeA) - strtotime($timeB);
    });
    
    // Get current day's schedule
    $today = date('l');
    $today_schedule = isset($timetable[$today]) ? $timetable[$today] : [];
    
    // Get week dates
    $week_dates = [
        'Monday' => date('Y-m-d', strtotime('monday this week')),
        'Tuesday' => date('Y-m-d', strtotime('tuesday this week')),
        'Wednesday' => date('Y-m-d', strtotime('wednesday this week')),
        'Thursday' => date('Y-m-d', strtotime('thursday this week')),
        'Friday' => date('Y-m-d', strtotime('friday this week')),
        'Saturday' => date('Y-m-d', strtotime('saturday this week'))
    ];
    
    // Get subjects count
    $subjects_stmt = $pdo->prepare("
        SELECT COUNT(DISTINCT subject_id) as total_subjects 
        FROM timetable 
        WHERE grade_level = ?
    ");
    $subjects_stmt->execute([$student['grade_level']]);
    $total_subjects = $subjects_stmt->fetchColumn();
    
    // Get weekly class count
    $weekly_classes_stmt = $pdo->prepare("
        SELECT COUNT(*) as weekly_classes 
        FROM timetable 
        WHERE grade_level = ?
    ");
    $weekly_classes_stmt->execute([$student['grade_level']]);
    $weekly_classes = $weekly_classes_stmt->fetchColumn();
    
} catch(PDOException $e) {
    error_log("Timetable error: " . $e->getMessage());
    $error = "Error loading timetable data: " . $e->getMessage();
}

require_once '../includes/header.php';
?>

<style>
.timetable-container {
    
    min-height: 100vh;
    padding-top: 20px;
}

.timetable-card {
    border: none;
    border-radius: 20px;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
    backdrop-filter: blur(10px);
    background: rgba(255, 255, 255, 0.95);
    margin-bottom: 25px;
}

.timetable-header {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border-radius: 20px 20px 0 0;
    padding: 25px;
}

.student-info-card {
    background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
    border: none;
    border-radius: 15px;
    color: white;
}

.today-highlight {
    background: linear-gradient(135deg, #ff6b6b 0%, #ee5a24 100%) !important;
    color: white;
    transform: scale(1.05);
    box-shadow: 0 8px 25px rgba(255, 107, 107, 0.4);
}

.day-header {
    background: linear-gradient(135deg, #3498db 0%, #2980b9 100%);
    color: white;
    font-weight: 600;
    padding: 15px;
    border-radius: 10px 10px 0 0;
    text-align: center;
}

.time-slot {
    background: #f8f9fa;
    border: 1px solid #e9ecef;
    padding: 12px 8px;
    font-weight: 500;
    text-align: center;
    font-size: 0.85rem;
}

.class-cell {
    border: 1px solid #e9ecef;
    padding: 15px 10px;
    transition: all 0.3s ease;
    background: white;
    position: relative;
    overflow: hidden;
}

.class-cell:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
    z-index: 1;
}

.class-cell::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    width: 4px;
    height: 100%;
    background: var(--subject-color);
}

.subject-math { --subject-color: #e74c3c; }
.subject-english { --subject-color: #3498db; }
.subject-amharic { --subject-color: #27ae60; }
.subject-science { --subject-color: #9b59b6; }
.subject-social { --subject-color: #f39c12; }
.subject-art { --subject-color: #e67e22; }
.subject-pe { --subject-color: #1abc9c; }
.subject-default { --subject-color: #95a5a6; }

.current-class {
    background: linear-gradient(135deg, #fff9c4 0%, #fff176 100%);
    border: 2px solid #ffd54f;
    animation: pulse-current 2s infinite;
}

@keyframes pulse-current {
    0% { box-shadow: 0 0 0 0 rgba(255, 213, 79, 0.4); }
    70% { box-shadow: 0 0 0 10px rgba(255, 213, 79, 0); }
    100% { box-shadow: 0 0 0 0 rgba(255, 213, 79, 0); }
}

.empty-slot {
    background: #f8f9fa;
    color: #6c757d;
    font-style: italic;
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 80px;
}

.class-info {
    text-align: center;
}

.subject-name {
    font-weight: 600;
    font-size: 0.9rem;
    margin-bottom: 5px;
    color: #2c3e50;
}

.teacher-name {
    font-size: 0.8rem;
    color: #7f8c8d;
    margin-bottom: 3px;
}

.classroom {
    font-size: 0.75rem;
    color: #95a5a6;
    background: #ecf0f1;
    padding: 2px 6px;
    border-radius: 10px;
    display: inline-block;
}

.time-display {
    font-size: 0.7rem;
    color: #3498db;
    font-weight: 500;
}

.stats-card {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border: none;
    border-radius: 15px;
}

.stats-number {
    font-size: 2.5rem;
    font-weight: 700;
    margin-bottom: 5px;
}

.stats-label {
    font-size: 0.9rem;
    opacity: 0.9;
}

.filter-btn {
    border: none;
    border-radius: 25px;
    padding: 8px 20px;
    font-weight: 500;
    transition: all 0.3s ease;
}

.filter-btn.active {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
}

.week-navigation {
    background: rgba(255, 255, 255, 0.1);
    backdrop-filter: blur(10px);
    border-radius: 15px;
    padding: 15px;
    margin-bottom: 20px;
}

.print-btn {
    background: linear-gradient(135deg, #27ae60 0%, #229954 100%);
    border: none;
    border-radius: 25px;
    padding: 10px 25px;
    color: white;
    font-weight: 600;
    transition: all 0.3s ease;
}

.print-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(39, 174, 96, 0.4);
    color: white;
}

/* Responsive Design */
@media (max-width: 768px) {
    .timetable-table {
        font-size: 0.8rem;
    }
    
    .class-cell {
        padding: 8px 5px;
        min-height: 60px;
    }
    
    .subject-name {
        font-size: 0.8rem;
    }
    
    .teacher-name, .classroom {
        font-size: 0.7rem;
    }
    
    .day-header {
        padding: 10px 5px;
        font-size: 0.9rem;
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

.badge-now {
    background: linear-gradient(135deg, #ff6b6b 0%, #ee5a24 100%);
    animation: pulse 2s infinite;
}

@keyframes pulse {
    0% { transform: scale(1); }
    50% { transform: scale(1.1); }
    100% { transform: scale(1); }
}

/* Print Styles */
@media print {
    .timetable-container {
        background: white !important;
    }
    
    .timetable-card {
        box-shadow: none !important;
        background: white !important;
    }
    
    .no-print {
        display: none !important;
    }
    
    .class-cell {
        break-inside: avoid;
    }
}
</style>

<div class="timetable-container">
    <div class="container-fluid py-4">
        <!-- Header Section -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card timetable-card fade-in-up">
                    <div class="timetable-header">
                        <div class="row align-items-center">
                            <div class="col-md-8">
                                <h2 class="mb-2"><i class="fas fa-calendar-alt me-2"></i>Class Timetable</h2>
                                <p class="mb-0 opacity-75">
                                    <?php echo htmlspecialchars($student['full_name']); ?> • 
                                    <?php echo $student['section_name'] ? htmlspecialchars($student['section_name']) : 'No Section'; ?> • 
                                    Grade <?php echo htmlspecialchars($student['grade_level']); ?>
                                </p>
                            </div>
                            <div class="col-md-4 text-end">
                                <div class="row text-center">
                                    <div class="col-6">
                                        <div class="glass-effect rounded p-2 mb-2">
                                            <h4 class="mb-0"><?php echo $total_subjects; ?></h4>
                                            <small>Subjects</small>
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <div class="glass-effect rounded p-2 mb-2">
                                            <h4 class="mb-0"><?php echo $weekly_classes; ?></h4>
                                            <small>Weekly Classes</small>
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

        <!-- Week Navigation & Controls -->
        <div class="row mb-4 no-print">
            <div class="col-12">
                <div class="card timetable-card fade-in-up">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col-md-6">
                                <h5 class="mb-0">
                                    <i class="fas fa-calendar-week me-2 text-primary"></i>
                                    Week of <?php echo date('F j', strtotime('monday this week')); ?> - <?php echo date('F j, Y', strtotime('saturday this week')); ?>
                                </h5>
                            </div>
                            <div class="col-md-6 text-end">
                                <div class="btn-group" role="group">
                                    <button type="button" class="btn btn-outline-primary filter-btn active" data-filter="all">
                                        <i class="fas fa-th me-1"></i>All Days
                                    </button>
                                    <button type="button" class="btn btn-outline-primary filter-btn" data-filter="today">
                                        <i class="fas fa-star me-1"></i>Today Only
                                    </button>
                                    <button onclick="window.print()" class="btn print-btn ms-2">
                                        <i class="fas fa-print me-1"></i>Print Timetable
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Today's Schedule (Mobile First) -->
        <div class="row mb-4 no-print">
            <div class="col-12">
                <div class="card timetable-card fade-in-up">
                    <div class="card-header bg-white">
                        <h5 class="mb-0">
                            <i class="fas fa-clock me-2 text-success"></i>
                            Today's Schedule - <?php echo $today; ?>
                            <span class="badge bg-success ms-2"><?php echo date('F j, Y'); ?></span>
                        </h5>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($today_schedule)): ?>
                            <div class="row">
                                <?php 
                                $current_time = date('H:i:s');
                                $has_current_class = false;
                                ?>
                                <?php foreach ($today_schedule as $time_slot => $class): ?>
                                    <?php
                                    $start_time = $class['start_time'];
                                    $end_time = $class['end_time'];
                                    $is_current = ($current_time >= $start_time && $current_time <= $end_time);
                                    $is_upcoming = ($current_time < $start_time);
                                    
                                    if ($is_current) $has_current_class = true;
                                    ?>
                                    <div class="col-md-6 col-lg-4 mb-3">
                                        <div class="class-cell <?php echo $is_current ? 'current-class' : ''; ?> <?php echo 'subject-' . strtolower(explode(' ', $class['subject_name'])[0]); ?> rounded">
                                            <div class="class-info">
                                                <?php if ($is_current): ?>
                                                    <span class="badge badge-now mb-2">NOW</span>
                                                <?php elseif ($is_upcoming): ?>
                                                    <span class="badge bg-primary mb-2">UPCOMING</span>
                                                <?php endif; ?>
                                                <div class="subject-name"><?php echo htmlspecialchars($class['subject_name']); ?></div>
                                                <div class="teacher-name">
                                                    <i class="fas fa-user me-1"></i>
                                                    <?php echo $class['teacher_name'] ? htmlspecialchars($class['teacher_name']) : 'TBA'; ?>
                                                </div>
                                                <div class="time-display">
                                                    <i class="fas fa-clock me-1"></i>
                                                    <?php echo date('g:i A', strtotime($class['start_time'])); ?> - <?php echo date('g:i A', strtotime($class['end_time'])); ?>
                                                </div>
                                                <div class="classroom mt-2">
                                                    <i class="fas fa-door-open me-1"></i>
                                                    <?php echo $class['classroom'] ? htmlspecialchars($class['classroom']) : 'TBA'; ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <?php if (!$has_current_class && !empty($today_schedule)): ?>
                                <div class="text-center mt-3">
                                    <p class="text-muted">
                                        <i class="fas fa-info-circle me-1"></i>
                                        No ongoing classes at the moment. Next class starts at <?php echo date('g:i A', strtotime(array_keys($today_schedule)[0])); ?>.
                                    </p>
                                </div>
                            <?php endif; ?>
                        <?php else: ?>
                            <div class="text-center py-4">
                                <i class="fas fa-calendar-times fa-3x text-muted mb-3"></i>
                                <h5 class="text-muted">No classes scheduled for today</h5>
                                <p class="text-muted">Enjoy your day off!</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Full Weekly Timetable -->
        <div class="row">
            <div class="col-12">
                <div class="card timetable-card fade-in-up">
                    <div class="card-header bg-white">
                        <h5 class="mb-0">
                            <i class="fas fa-table me-2 text-primary"></i>
                            Weekly Timetable
                        </h5>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($timetable) && !empty($unique_times)): ?>
                            <div class="table-responsive">
                                <table class="table table-bordered timetable-table">
                                    <thead>
                                        <tr>
                                            <th class="time-slot">Time</th>
                                            <?php 
                                            $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
                                            foreach ($days as $day): 
                                                $is_today = ($day === $today);
                                            ?>
                                                <th class="day-header <?php echo $is_today ? 'today-highlight' : ''; ?>">
                                                    <?php echo $day; ?>
                                                    <?php if ($is_today): ?>
                                                        <span class="badge bg-white text-dark ms-1">TODAY</span>
                                                    <?php endif; ?>
                                                    <br>
                                                    <small class="opacity-75"><?php echo date('M j', strtotime($week_dates[$day])); ?></small>
                                                </th>
                                            <?php endforeach; ?>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($unique_times as $time_slot): ?>
                                            <tr>
                                                <td class="time-slot">
                                                    <?php 
                                                    $times = explode(' - ', $time_slot);
                                                    echo date('g:i A', strtotime($times[0])) . '<br>' . date('g:i A', strtotime($times[1]));
                                                    ?>
                                                </td>
                                                <?php foreach ($days as $day): ?>
                                                    <td class="class-cell <?php echo isset($timetable[$day][$time_slot]) ? 'subject-' . strtolower(explode(' ', $timetable[$day][$time_slot]['subject_name'])[0]) : 'empty-slot'; ?>">
                                                        <?php if (isset($timetable[$day][$time_slot])): 
                                                            $class = $timetable[$day][$time_slot];
                                                        ?>
                                                            <div class="class-info">
                                                                <div class="subject-name"><?php echo htmlspecialchars($class['subject_name']); ?></div>
                                                                <div class="teacher-name">
                                                                    <small>
                                                                        <i class="fas fa-user me-1"></i>
                                                                        <?php echo $class['teacher_name'] ? htmlspecialchars($class['teacher_name']) : 'TBA'; ?>
                                                                    </small>
                                                                </div>
                                                                <div class="classroom">
                                                                    <small>
                                                                        <i class="fas fa-door-open me-1"></i>
                                                                        <?php echo $class['classroom'] ? htmlspecialchars($class['classroom']) : 'TBA'; ?>
                                                                    </small>
                                                                </div>
                                                            </div>
                                                        <?php else: ?>
                                                            <div class="empty-slot">
                                                                <small>No Class</small>
                                                            </div>
                                                        <?php endif; ?>
                                                    </td>
                                                <?php endforeach; ?>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-5">
                                <i class="fas fa-calendar-times fa-4x text-muted mb-4"></i>
                                <h4 class="text-muted">Timetable Not Available</h4>
                                <p class="text-muted">The timetable for your grade level has not been set up yet.</p>
                                <button class="btn btn-primary" onclick="window.location.reload()">
                                    <i class="fas fa-sync me-1"></i>Refresh
                                </button>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Timetable Legend -->
        <div class="row mt-4 no-print">
            <div class="col-12">
                <div class="card timetable-card fade-in-up">
                    <div class="card-body">
                        <h6 class="mb-3"><i class="fas fa-info-circle me-2 text-info"></i>Timetable Legend</h6>
                        <div class="row">
                            <div class="col-md-3 mb-2">
                                <div class="d-flex align-items-center">
                                    <div class="legend-color subject-math me-2" style="width: 20px; height: 20px; border-radius: 4px;"></div>
                                    <small>Mathematics</small>
                                </div>
                            </div>
                            <div class="col-md-3 mb-2">
                                <div class="d-flex align-items-center">
                                    <div class="legend-color subject-english me-2" style="width: 20px; height: 20px; border-radius: 4px;"></div>
                                    <small>English</small>
                                </div>
                            </div>
                            <div class="col-md-3 mb-2">
                                <div class="d-flex align-items-center">
                                    <div class="legend-color subject-amharic me-2" style="width: 20px; height: 20px; border-radius: 4px;"></div>
                                    <small>Amharic</small>
                                </div>
                            </div>
                            <div class="col-md-3 mb-2">
                                <div class="d-flex align-items-center">
                                    <div class="legend-color subject-science me-2" style="width: 20px; height: 20px; border-radius: 4px;"></div>
                                    <small>Science</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Timetable Functionality
document.addEventListener('DOMContentLoaded', function() {
    initializeTimetable();
    updateCurrentTime();
    setInterval(updateCurrentTime, 60000); // Update every minute
});

function initializeTimetable() {
    // Filter functionality
    const filterButtons = document.querySelectorAll('.filter-btn');
    filterButtons.forEach(button => {
        button.addEventListener('click', function() {
            const filter = this.getAttribute('data-filter');
            
            // Update active button
            filterButtons.forEach(btn => btn.classList.remove('active'));
            this.classList.add('active');
            
            // Apply filter
            applyTimetableFilter(filter);
        });
    });
    
    // Add animation to timetable cells
    const classCells = document.querySelectorAll('.class-cell');
    classCells.forEach(cell => {
        cell.addEventListener('mouseenter', function() {
            this.style.transform = 'translateY(-2px)';
            this.style.boxShadow = '0 5px 15px rgba(0, 0, 0, 0.1)';
        });
        
        cell.addEventListener('mouseleave', function() {
            this.style.transform = '';
            this.style.boxShadow = '';
        });
    });
}

function applyTimetableFilter(filter) {
    const todaySchedule = document.querySelector('.card:has(.fa-clock)');
    const fullTimetable = document.querySelector('.card:has(.fa-table)');
    
    if (filter === 'today') {
        todaySchedule.style.display = 'block';
        fullTimetable.style.display = 'none';
    } else {
        todaySchedule.style.display = 'block';
        fullTimetable.style.display = 'block';
    }
}

function updateCurrentTime() {
    const now = new Date();
    const currentTime = now.toLocaleTimeString('en-US', { 
        hour12: false,
        hour: '2-digit',
        minute: '2-digit'
    });
    
    // Update current time displays if needed
    const timeDisplays = document.querySelectorAll('.current-time');
    timeDisplays.forEach(display => {
        display.textContent = currentTime;
    });
}

// Print functionality
function printTimetable() {
    window.print();
}

// Keyboard shortcuts
document.addEventListener('keydown', function(e) {
    if (e.ctrlKey) {
        switch(e.key) {
            case 'p': 
                e.preventDefault(); 
                printTimetable(); 
                break;
            case '1': 
                e.preventDefault(); 
                document.querySelector('[data-filter="all"]').click(); 
                break;
            case '2': 
                e.preventDefault(); 
                document.querySelector('[data-filter="today"]').click(); 
                break;
        }
    }
});

// Auto-scroll to current time on page load
function scrollToCurrentTime() {
    const currentClass = document.querySelector('.current-class');
    if (currentClass) {
        currentClass.scrollIntoView({ 
            behavior: 'smooth', 
            block: 'center' 
        });
    }
}

// Initialize on page load
setTimeout(scrollToCurrentTime, 1000);
</script>

<?php require_once '../includes/footer.php'; ?>