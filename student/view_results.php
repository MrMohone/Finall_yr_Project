<?php
require_once '../config.php';
require_once '../includes/auth_check.php';

// Ensure only students can access
if (!has_role(['student'])) {
    redirect('../index.php');
}

$page_title = "My Results - Admas Academy";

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

// Get filter parameters
$subject_filter = $_GET['subject'] ?? '';
$assessment_filter = $_GET['assessment_type'] ?? '';
$semester_filter = $_GET['semester'] ?? '';

// Build query for marks
$query = "
    SELECT m.*, s.subject_name, s.subject_code, s.grade_level,
           u.full_name as teacher_name, 
           ROUND((m.marks_obtained / m.total_marks) * 100, 2) as percentage
    FROM marks m 
    JOIN subjects s ON m.subject_id = s.id 
    LEFT JOIN users u ON m.recorded_by = u.id 
    WHERE m.student_id = ?
";

$params = [$student['id']];

// Add filters
if (!empty($subject_filter)) {
    $query .= " AND m.subject_id = ?";
    $params[] = $subject_filter;
}

if (!empty($assessment_filter)) {
    $query .= " AND m.assessment_type = ?";
    $params[] = $assessment_filter;
}

if (!empty($semester_filter)) {
    $query .= " AND m.semester = ?";
    $params[] = $semester_filter;
}

$query .= " ORDER BY m.created_at DESC, s.subject_name";

try {
    $marks_stmt = $pdo->prepare($query);
    $marks_stmt->execute($params);
    $all_marks = $marks_stmt->fetchAll();
    
    // Get available subjects for filter
    $subjects_stmt = $pdo->prepare("
        SELECT DISTINCT s.id, s.subject_name, s.subject_code 
        FROM marks m 
        JOIN subjects s ON m.subject_id = s.id 
        WHERE m.student_id = ? 
        ORDER BY s.subject_name
    ");
    $subjects_stmt->execute([$student['id']]);
    $available_subjects = $subjects_stmt->fetchAll();
    
    // Get available assessment types
    $assessment_types_stmt = $pdo->prepare("
        SELECT DISTINCT assessment_type 
        FROM marks 
        WHERE student_id = ? 
        ORDER BY assessment_type
    ");
    $assessment_types_stmt->execute([$student['id']]);
    $assessment_types = $assessment_types_stmt->fetchAll();
    
    // Calculate overall statistics
    $total_marks = 0;
    $obtained_marks = 0;
    $subject_grades = [];
    $assessment_stats = [];
    
    foreach ($all_marks as $mark) {
        $total_marks += $mark['total_marks'];
        $obtained_marks += $mark['marks_obtained'];
        
        // Group by subject
        if (!isset($subject_grades[$mark['subject_id']])) {
            $subject_grades[$mark['subject_id']] = [
                'subject_name' => $mark['subject_name'],
                'subject_code' => $mark['subject_code'],
                'total_marks' => 0,
                'obtained_marks' => 0,
                'assessments' => 0
            ];
        }
        
        $subject_grades[$mark['subject_id']]['total_marks'] += $mark['total_marks'];
        $subject_grades[$mark['subject_id']]['obtained_marks'] += $mark['marks_obtained'];
        $subject_grades[$mark['subject_id']]['assessments']++;
        
        // Group by assessment type
        if (!isset($assessment_stats[$mark['assessment_type']])) {
            $assessment_stats[$mark['assessment_type']] = [
                'count' => 0,
                'total_marks' => 0,
                'obtained_marks' => 0
            ];
        }
        
        $assessment_stats[$mark['assessment_type']]['count']++;
        $assessment_stats[$mark['assessment_type']]['total_marks'] += $mark['total_marks'];
        $assessment_stats[$mark['assessment_type']]['obtained_marks'] += $mark['marks_obtained'];
    }
    
    // Calculate percentages
    $overall_percentage = $total_marks > 0 ? round(($obtained_marks / $total_marks) * 100, 2) : 0;
    
    foreach ($subject_grades as &$subject) {
        $subject['percentage'] = $subject['total_marks'] > 0 ? 
            round(($subject['obtained_marks'] / $subject['total_marks']) * 100, 2) : 0;
        $subject['grade'] = calculateGrade($subject['percentage']);
    }
    
    foreach ($assessment_stats as &$assessment) {
        $assessment['percentage'] = $assessment['total_marks'] > 0 ? 
            round(($assessment['obtained_marks'] / $assessment['total_marks']) * 100, 2) : 0;
    }
    
} catch(PDOException $e) {
    error_log("Results page error: " . $e->getMessage());
    $error = "Error loading results: " . $e->getMessage();
}

// Grade calculation function
function calculateGrade($percentage) {
    if ($percentage >= 90) return 'A+';
    if ($percentage >= 80) return 'A';
    if ($percentage >= 70) return 'B+';
    if ($percentage >= 60) return 'B';
    if ($percentage >= 50) return 'C+';
    if ($percentage >= 40) return 'C';
    return 'F';
}

function getGradeColor($grade) {
    switch ($grade) {
        case 'A+': return 'success';
        case 'A': return 'success';
        case 'B+': return 'info';
        case 'B': return 'info';
        case 'C+': return 'warning';
        case 'C': return 'warning';
        case 'F': return 'danger';
        default: return 'secondary';
    }
}

function getPercentageColor($percentage) {
    if ($percentage >= 80) return 'success';
    if ($percentage >= 60) return 'info';
    if ($percentage >= 40) return 'warning';
    return 'danger';
}

require_once '../includes/header.php';
?>

<style>
.results-container {
    
    min-height: 100vh;
    padding-top: 20px;
}

.results-card {
    border: none;
    border-radius: 20px;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
    transition: all 0.3s ease;
    backdrop-filter: blur(10px);
    background: rgba(255, 255, 255, 0.95);
    margin-bottom: 25px;
}

.results-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 15px 40px rgba(0, 0, 0, 0.15);
}

.stat-card {
    border-radius: 15px;
    border: none;
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
    color: white;
}

.stat-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: rgba(255, 255, 255, 0.3);
}

.stat-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 25px rgba(0, 0, 0, 0.2);
}

.overview-card {
    background: linear-gradient(135deg, #2c3e50 0%, #34495e 100%);
    color: white;
}

.filter-card {
    background: linear-gradient(135deg, #3498db 0%, #2980b9 100%);
}

.grade-badge {
    font-size: 0.8rem;
    font-weight: 600;
    padding: 0.4rem 0.8rem;
    border-radius: 20px;
}

.percentage-display {
    font-size: 1.5rem;
    font-weight: 700;
}

.mark-item {
    border-left: 4px solid #3498db;
    padding: 15px;
    margin-bottom: 15px;
    border-radius: 10px;
    background: rgba(52, 152, 219, 0.05);
    transition: all 0.3s ease;
}

.mark-item:hover {
    background: rgba(52, 152, 219, 0.1);
    transform: translateX(5px);
}

.subject-summary {
    background: linear-gradient(135deg, #27ae60 0%, #229954 100%);
    color: white;
    padding: 20px;
    border-radius: 15px;
    margin-bottom: 20px;
}

.assessment-summary {
    background: linear-gradient(135deg, #e74c3c 0%, #c0392b 100%);
    color: white;
    padding: 20px;
    border-radius: 15px;
    margin-bottom: 20px;
}

.progress-ring {
    width: 120px;
    height: 120px;
    margin: 0 auto;
}

.progress-ring-circle {
    transform: rotate(-90deg);
    transform-origin: 50% 50%;
    transition: stroke-dashoffset 0.35s;
}

.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #6c757d;
}

.filter-section {
    background: rgba(255, 255, 255, 0.1);
    padding: 20px;
    border-radius: 15px;
    margin-bottom: 25px;
}

.performance-indicator {
    width: 12px;
    height: 12px;
    border-radius: 50%;
    display: inline-block;
    margin-right: 8px;
}

.performance-excellent { background: #28a745; }
.performance-good { background: #17a2b8; }
.performance-average { background: #ffc107; }
.performance-poor { background: #dc3545; }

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

/* Responsive adjustments */
@media (max-width: 768px) {
    .progress-ring {
        width: 80px;
        height: 80px;
    }
    
    .percentage-display {
        font-size: 1.2rem;
    }
    
    .stat-card {
        margin-bottom: 15px;
    }
}

/* Print styles */
@media print {
    .results-container {
        background: white !important;
    }
    
    .results-card {
        box-shadow: none !important;
        border: 1px solid #dee2e6 !important;
    }
    
    .btn, .filter-section {
        display: none !important;
    }
}
</style>

<div class="results-container">
    <div class="container-fluid py-4">
        <!-- Page Header -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card results-card overview-card fade-in-up">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col-md-8">
                                <h2 class="card-title mb-2">
                                    <i class="fas fa-chart-line me-2"></i>My Academic Results
                                </h2>
                                <p class="card-text mb-0 opacity-75">
                                    <?php echo htmlspecialchars($student['full_name']); ?> • 
                                    <?php echo $student['section_name'] ? htmlspecialchars($student['section_name']) : 'No Section'; ?> • 
                                    Grade <?php echo htmlspecialchars($student['grade_level']); ?>
                                </p>
                                <small class="opacity-75">
                                    <i class="fas fa-calendar me-1"></i>
                                    <?php echo date('F j, Y'); ?> • 
                                    Academic Year 2024-2025
                                </small>
                            </div>
                            <div class="col-md-4 text-end">
                                <button class="btn btn-light me-2" onclick="window.print()">
                                    <i class="fas fa-print me-1"></i>Print Results
                                </button>
                                <button class="btn btn-light" id="exportResults">
                                    <i class="fas fa-download me-1"></i>Export
                                </button>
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

        <!-- Quick Stats -->
        <div class="row mb-4">
            <div class="col-xl-3 col-md-6 mb-4">
                <div class="card stat-card fade-in-up" style="background: linear-gradient(135deg, #3498db 0%, #2980b9 100%);">
                    <div class="card-body text-center">
                        <i class="fas fa-clipboard-list fa-3x mb-3 opacity-75"></i>
                        <h3 class="mb-1"><?php echo count($all_marks); ?></h3>
                        <p class="mb-0">Total Assessments</p>
                    </div>
                </div>
            </div>

            <div class="col-xl-3 col-md-6 mb-4">
                <div class="card stat-card fade-in-up" style="background: linear-gradient(135deg, #27ae60 0%, #229954 100%);">
                    <div class="card-body text-center">
                        <i class="fas fa-book-open fa-3x mb-3 opacity-75"></i>
                        <h3 class="mb-1"><?php echo count($subject_grades); ?></h3>
                        <p class="mb-0">Subjects</p>
                    </div>
                </div>
            </div>

            <div class="col-xl-3 col-md-6 mb-4">
                <div class="card stat-card fade-in-up" style="background: linear-gradient(135deg, #e74c3c 0%, #c0392b 100%);">
                    <div class="card-body text-center">
                        <i class="fas fa-percentage fa-3x mb-3 opacity-75"></i>
                        <h3 class="mb-1"><?php echo $overall_percentage; ?>%</h3>
                        <p class="mb-0">Overall Score</p>
                    </div>
                </div>
            </div>

            <div class="col-xl-3 col-md-6 mb-4">
                <div class="card stat-card fade-in-up" style="background: linear-gradient(135deg, #f39c12 0%, #e67e22 100%);">
                    <div class="card-body text-center">
                        <i class="fas fa-trophy fa-3x mb-3 opacity-75"></i>
                        <h3 class="mb-1"><?php echo calculateGrade($overall_percentage); ?></h3>
                        <p class="mb-0">Overall Grade</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filters Section -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="filter-section fade-in-up">
                    <h5 class="text-white mb-3"><i class="fas fa-filter me-2"></i>Filter Results</h5>
                    <form method="GET" class="row g-3">
                        <div class="col-md-4">
                            <select class="form-select" name="subject">
                                <option value="">All Subjects</option>
                                <?php foreach($available_subjects as $subject): ?>
                                    <option value="<?php echo $subject['id']; ?>" 
                                        <?php echo $subject_filter == $subject['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($subject['subject_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <select class="form-select" name="assessment_type">
                                <option value="">All Assessment Types</option>
                                <?php foreach($assessment_types as $type): ?>
                                    <option value="<?php echo $type['assessment_type']; ?>" 
                                        <?php echo $assessment_filter == $type['assessment_type'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($type['assessment_type']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <div class="d-flex gap-2">
                                <button type="submit" class="btn btn-light flex-grow-1">
                                    <i class="fas fa-search me-1"></i>Apply Filters
                                </button>
                                <a href="view_results.php" class="btn btn-outline-light">
                                    <i class="fas fa-times me-1"></i>Clear
                                </a>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Main Content -->
        <div class="row">
            <!-- Left Column - Detailed Marks -->
            <div class="col-lg-8">
                <div class="card results-card mb-4 fade-in-up">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <h6 class="mb-0">
                            <i class="fas fa-list-alt me-2 text-primary"></i>
                            Detailed Marks
                            <?php if ($subject_filter || $assessment_filter): ?>
                                <small class="text-muted">(Filtered Results)</small>
                            <?php endif; ?>
                        </h6>
                        <span class="badge bg-primary"><?php echo count($all_marks); ?> records</span>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($all_marks)): ?>
                            <?php foreach($all_marks as $mark): ?>
                                <div class="mark-item">
                                    <div class="row align-items-center">
                                        <div class="col-md-6">
                                            <h6 class="mb-1"><?php echo htmlspecialchars($mark['subject_name']); ?></h6>
                                            <p class="mb-1 text-muted small">
                                                <span class="badge bg-secondary me-2"><?php echo $mark['assessment_type']; ?></span>
                                                <?php if ($mark['teacher_name']): ?>
                                                    <i class="fas fa-user me-1"></i><?php echo htmlspecialchars($mark['teacher_name']); ?>
                                                <?php endif; ?>
                                            </p>
                                            <?php if ($mark['remarks']): ?>
                                                <small class="text-muted">
                                                    <i class="fas fa-comment me-1"></i><?php echo htmlspecialchars($mark['remarks']); ?>
                                                </small>
                                            <?php endif; ?>
                                        </div>
                                        <div class="col-md-3 text-center">
                                            <h5 class="mb-0 text-primary">
                                                <?php echo $mark['marks_obtained']; ?>/<?php echo $mark['total_marks']; ?>
                                            </h5>
                                            <small class="text-muted">Marks</small>
                                        </div>
                                        <div class="col-md-3 text-end">
                                            <span class="percentage-display text-<?php echo getPercentageColor($mark['percentage']); ?>">
                                                <?php echo $mark['percentage']; ?>%
                                            </span>
                                            <br>
                                            <span class="badge grade-badge bg-<?php echo getGradeColor($mark['grade']); ?>">
                                                <?php echo $mark['grade']; ?>
                                            </span>
                                            <br>
                                            <small class="text-muted">
                                                <?php echo date('M j, Y', strtotime($mark['created_at'])); ?>
                                            </small>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-clipboard-list fa-3x mb-3"></i>
                                <h5>No Results Found</h5>
                                <p class="text-muted">
                                    <?php if ($subject_filter || $assessment_filter): ?>
                                        No marks match your current filters. Try adjusting your search criteria.
                                    <?php else: ?>
                                        No academic results have been recorded yet.
                                    <?php endif; ?>
                                </p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Right Column - Summary & Analytics -->
            <div class="col-lg-4">
                <!-- Subject Performance Summary -->
                <div class="card results-card mb-4 fade-in-up">
                    <div class="card-header bg-white">
                        <h6 class="mb-0"><i class="fas fa-chart-bar me-2 text-success"></i>Subject Performance</h6>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($subject_grades)): ?>
                            <?php foreach($subject_grades as $subject): ?>
                                <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                                    <div>
                                        <h6 class="mb-1"><?php echo htmlspecialchars($subject['subject_name']); ?></h6>
                                        <small class="text-muted">
                                            <?php echo $subject['assessments']; ?> assessments
                                            <span class="performance-indicator performance-<?php 
                                                if ($subject['percentage'] >= 80) echo 'excellent';
                                                elseif ($subject['percentage'] >= 60) echo 'good';
                                                elseif ($subject['percentage'] >= 40) echo 'average';
                                                else echo 'poor';
                                            ?>"></span>
                                        </small>
                                    </div>
                                    <div class="text-end">
                                        <strong class="text-<?php echo getPercentageColor($subject['percentage']); ?>">
                                            <?php echo $subject['percentage']; ?>%
                                        </strong>
                                        <br>
                                        <span class="badge bg-<?php echo getGradeColor($subject['grade']); ?>">
                                            <?php echo $subject['grade']; ?>
                                        </span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="text-muted text-center">No subject data available</p>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Assessment Type Summary -->
                <div class="card results-card mb-4 fade-in-up">
                    <div class="card-header bg-white">
                        <h6 class="mb-0"><i class="fas fa-tasks me-2 text-info"></i>Assessment Summary</h6>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($assessment_stats)): ?>
                            <?php foreach($assessment_stats as $type => $stats): ?>
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span><?php echo htmlspecialchars($type); ?></span>
                                    <div class="text-end">
                                        <small>
                                            <?php echo $stats['count']; ?> • 
                                            <?php echo $stats['percentage']; ?>%
                                        </small>
                                    </div>
                                </div>
                                <div class="progress mb-3" style="height: 6px;">
                                    <div class="progress-bar bg-<?php echo getPercentageColor($stats['percentage']); ?>" 
                                         style="width: <?php echo $stats['percentage']; ?>%">
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="text-muted text-center">No assessment data</p>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Performance Insights -->
                <div class="card results-card fade-in-up">
                    <div class="card-header bg-white">
                        <h6 class="mb-0"><i class="fas fa-lightbulb me-2 text-warning"></i>Performance Insights</h6>
                    </div>
                    <div class="card-body">
                        <?php if ($overall_percentage >= 80): ?>
                            <div class="alert alert-success">
                                <i class="fas fa-star me-2"></i>
                                <strong>Excellent Performance!</strong>
                                <p class="mb-0 small">You're performing exceptionally well. Keep up the great work!</p>
                            </div>
                        <?php elseif ($overall_percentage >= 60): ?>
                            <div class="alert alert-info">
                                <i class="fas fa-thumbs-up me-2"></i>
                                <strong>Good Performance</strong>
                                <p class="mb-0 small">You're doing well. Focus on consistent improvement.</p>
                            </div>
                        <?php elseif ($overall_percentage >= 40): ?>
                            <div class="alert alert-warning">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                <strong>Average Performance</strong>
                                <p class="mb-0 small">Consider spending more time on challenging subjects.</p>
                            </div>
                        <?php else: ?>
                            <div class="alert alert-danger">
                                <i class="fas fa-exclamation-circle me-2"></i>
                                <strong>Needs Improvement</strong>
                                <p class="mb-0 small">Focus on fundamental concepts and seek teacher guidance.</p>
                            </div>
                        <?php endif; ?>

                        <div class="mt-3">
                            <small class="text-muted">
                                <i class="fas fa-info-circle me-1"></i>
                                Based on <?php echo count($all_marks); ?> assessments across <?php echo count($subject_grades); ?> subjects.
                            </small>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Overall Progress -->
        <div class="row mt-4">
            <div class="col-12">
                <div class="card results-card fade-in-up">
                    <div class="card-body text-center">
                        <h5 class="card-title mb-4">
                            <i class="fas fa-trophy me-2 text-warning"></i>Overall Academic Progress
                        </h5>
                        <div class="row align-items-center">
                            <div class="col-md-4">
                                <div class="progress-ring">
                                    <svg viewBox="0 0 36 36" class="progress-ring">
                                        <path class="progress-ring-circle-bg"
                                            d="M18 2.0845
                                            a 15.9155 15.9155 0 0 1 0 31.831
                                            a 15.9155 15.9155 0 0 1 0 -31.831"
                                            fill="none"
                                            stroke="#eee"
                                            stroke-width="3"/>
                                        <path class="progress-ring-circle"
                                            stroke-dasharray="<?php echo $overall_percentage; ?>, 100"
                                            d="M18 2.0845
                                            a 15.9155 15.9155 0 0 1 0 31.831
                                            a 15.9155 15.9155 0 0 1 0 -31.831"
                                            fill="none"
                                            stroke="#3498db"
                                            stroke-width="3"
                                            stroke-linecap="round"/>
                                        <text x="18" y="20.5" class="percentage-display" text-anchor="middle" fill="#2c3e50" font-weight="bold">
                                            <?php echo $overall_percentage; ?>%
                                        </text>
                                    </svg>
                                </div>
                            </div>
                            <div class="col-md-8 text-start">
                                <h4 class="text-<?php echo getPercentageColor($overall_percentage); ?> mb-3">
                                    Overall Grade: <?php echo calculateGrade($overall_percentage); ?>
                                </h4>
                                <div class="row">
                                    <div class="col-6">
                                        <strong>Total Marks:</strong>
                                        <p class="h5 text-primary"><?php echo $obtained_marks; ?>/<?php echo $total_marks; ?></p>
                                    </div>
                                    <div class="col-6">
                                        <strong>Subjects:</strong>
                                        <p class="h5 text-success"><?php echo count($subject_grades); ?></p>
                                    </div>
                                </div>
                                <div class="mt-3">
                                    <small class="text-muted">
                                        <i class="fas fa-sync-alt me-1"></i>
                                        Last updated: <?php echo !empty($all_marks) ? date('M j, Y', strtotime($all_marks[0]['created_at'])) : 'Never'; ?>
                                    </small>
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
document.addEventListener('DOMContentLoaded', function() {
    // Initialize dashboard functionality
    initializeResultsPage();
});

function initializeResultsPage() {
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

    document.querySelectorAll('.results-card').forEach(card => {
        card.style.opacity = '0';
        card.style.transform = 'translateY(20px)';
        card.style.transition = 'all 0.6s ease';
        observer.observe(card);
    });

    // Export functionality
    document.getElementById('exportResults')?.addEventListener('click', function() {
        exportResults();
    });
}

function exportResults() {
    // Simple CSV export implementation
    const marks = <?php echo json_encode($all_marks); ?>;
    
    if (marks.length === 0) {
        showToast('No data to export', 'warning');
        return;
    }

    let csvContent = "Subject,Assessment Type,Marks Obtained,Total Marks,Percentage,Grade,Date\n";
    
    marks.forEach(mark => {
        const row = [
            `"${mark.subject_name}"`,
            `"${mark.assessment_type}"`,
            mark.marks_obtained,
            mark.total_marks,
            mark.percentage,
            mark.grade,
            `"${new Date(mark.created_at).toLocaleDateString()}"`
        ].join(',');
        
        csvContent += row + '\n';
    });

    const blob = new Blob([csvContent], { type: 'text/csv' });
    const url = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.style.display = 'none';
    a.href = url;
    a.download = `academic-results-${new Date().toISOString().split('T')[0]}.csv`;
    document.body.appendChild(a);
    a.click();
    window.URL.revokeObjectURL(url);
    document.body.removeChild(a);
    
    showToast('Results exported successfully', 'success');
}

function showToast(message, type = 'info') {
    const toast = document.createElement('div');
    toast.className = `alert alert-${type} alert-dismissible fade show position-fixed`;
    toast.style.cssText = 'top: 20px; right: 20px; z-index: 1050; min-width: 300px;';
    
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
    
    setTimeout(() => {
        if (toast.parentNode) {
            toast.remove();
        }
    }, 5000);
}

// Auto-refresh every 5 minutes
setTimeout(() => {
    window.location.reload();
}, 300000);
</script>

<?php require_once '../includes/footer.php'; ?>