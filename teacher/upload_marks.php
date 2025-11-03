<?php
require_once '../config.php';
require_once '../includes/auth_check.php';

// Ensure only teachers can access
if (!has_role(['teacher'])) {
    redirect('../index.php');
}

$page_title = "Upload Marks - Admas Academy";

// Initialize variables
$error = '';
$success = '';

// Get parameters
$subject_id = isset($_GET['subject_id']) ? intval($_GET['subject_id']) : 0;
$assessment_type = $_GET['type'] ?? 'Quiz';
$section_filter = $_GET['section'] ?? '';

// Get teacher information
$teacher_id = null;
$teacher_info = null;
try {
    $stmt = $pdo->prepare("SELECT t.*, u.full_name, u.email 
                          FROM teachers t 
                          JOIN users u ON t.user_id = u.id 
                          WHERE t.user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $teacher_info = $stmt->fetch();
    $teacher_id = $teacher_info['id'];
} catch(PDOException $e) {
    $error = "Error loading teacher information: " . $e->getMessage();
}

// Get subject information and students
$subject_info = null;
$sections = [];
$students = [];
$existing_marks = [];

if ($subject_id > 0) {
    try {
        // Get subject information
        $stmt = $pdo->prepare("
            SELECT s.*, ss.section_id, sec.section_name, sec.grade_level
            FROM subjects s 
            JOIN section_subjects ss ON s.id = ss.subject_id 
            JOIN sections sec ON ss.section_id = sec.id 
            WHERE s.id = ? AND ss.teacher_id = ?
        ");
        $stmt->execute([$subject_id, $teacher_id]);
        $subject_data = $stmt->fetchAll();
        
        if (empty($subject_data)) {
            $error = "You are not assigned to teach this subject.";
        } else {
            $subject_info = $subject_data[0];
            
            // Get all sections for this subject
            $sections = array_map(function($item) {
                return [
                    'id' => $item['section_id'],
                    'name' => $item['section_name'],
                    'grade_level' => $item['grade_level']
                ];
            }, $subject_data);
            
            // Get students based on section filter
            $student_query = "
                SELECT s.*, u.full_name, u.email, sec.section_name
                FROM students s 
                JOIN users u ON s.user_id = u.id 
                JOIN sections sec ON s.section_id = sec.id
                JOIN section_subjects ss ON sec.id = ss.section_id
                WHERE ss.subject_id = ? AND ss.teacher_id = ?
            ";
            
            $student_params = [$subject_id, $teacher_id];
            
            if (!empty($section_filter)) {
                $student_query .= " AND sec.id = ?";
                $student_params[] = $section_filter;
            }
            
            $student_query .= " ORDER BY sec.section_name, u.full_name";
            
            $stmt = $pdo->prepare($student_query);
            $stmt->execute($student_params);
            $students = $stmt->fetchAll();
            
            // Get existing marks for this assessment type
            if (!empty($students) && !empty($assessment_type)) {
                $student_ids = array_column($students, 'id');
                $placeholders = str_repeat('?,', count($student_ids) - 1) . '?';
                
                $marks_query = "
                    SELECT m.*, s.student_id, u.full_name as student_name
                    FROM marks m
                    JOIN students s ON m.student_id = s.id
                    JOIN users u ON s.user_id = u.id
                    WHERE m.subject_id = ? 
                    AND m.assessment_type = ? 
                    AND m.student_id IN ($placeholders)
                    ORDER BY m.created_at DESC
                ";
                
                $marks_params = array_merge([$subject_id, $assessment_type], $student_ids);
                $stmt = $pdo->prepare($marks_query);
                $stmt->execute($marks_params);
                $existing_marks_data = $stmt->fetchAll();
                
                // Create marks map for easy access
                foreach ($existing_marks_data as $mark) {
                    $existing_marks[$mark['student_id']] = $mark;
                }
            }
        }
        
    } catch(PDOException $e) {
        $error = "Error loading class information: " . $e->getMessage();
    }
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['submit_marks'])) {
        $subject_id = intval($_POST['subject_id']);
        $assessment_type = clean_input($_POST['assessment_type']);
        $total_marks = floatval($_POST['total_marks']);
        $assessment_date = clean_input($_POST['assessment_date']);
        
        try {
            $pdo->beginTransaction();
            
            $insert_count = 0;
            $update_count = 0;
            
            if (isset($_POST['marks'])) {
                foreach ($_POST['marks'] as $student_id => $mark_data) {
                    $marks_obtained = !empty($mark_data['marks_obtained']) ? floatval($mark_data['marks_obtained']) : null;
                    $grade = !empty($mark_data['grade']) ? clean_input($mark_data['grade']) : null;
                    $remarks = !empty($mark_data['remarks']) ? clean_input($mark_data['remarks']) : null;
                    
                    // Calculate grade if not provided
                    if ($marks_obtained !== null && $grade === null && $total_marks > 0) {
                        $percentage = ($marks_obtained / $total_marks) * 100;
                        $grade = calculateGrade($percentage);
                    }
                    
                    // Check if mark already exists
                    if (isset($existing_marks[$student_id])) {
                        // Update existing mark
                        $stmt = $pdo->prepare("
                            UPDATE marks 
                            SET marks_obtained = ?, total_marks = ?, grade = ?, remarks = ?, recorded_by = ?
                            WHERE student_id = ? AND subject_id = ? AND assessment_type = ?
                        ");
                        $stmt->execute([
                            $marks_obtained, $total_marks, $grade, $remarks, $_SESSION['user_id'],
                            $student_id, $subject_id, $assessment_type
                        ]);
                        $update_count++;
                    } else {
                        // Insert new mark
                        $stmt = $pdo->prepare("
                            INSERT INTO marks (student_id, subject_id, assessment_type, marks_obtained, total_marks, grade, remarks, recorded_by) 
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                        ");
                        $stmt->execute([
                            $student_id, $subject_id, $assessment_type, $marks_obtained, 
                            $total_marks, $grade, $remarks, $_SESSION['user_id']
                        ]);
                        $insert_count++;
                    }
                }
            }
            
            $pdo->commit();
            
            $action_message = [];
            if ($insert_count > 0) {
                $action_message[] = "$insert_count new marks added";
            }
            if ($update_count > 0) {
                $action_message[] = "$update_count marks updated";
            }
            
            $success = "Marks saved successfully! " . implode(" and ", $action_message) . ".";
            
            // Refresh existing marks data
            if (!empty($students)) {
                $student_ids = array_column($students, 'id');
                $placeholders = str_repeat('?,', count($student_ids) - 1) . '?';
                
                $marks_query = "
                    SELECT m.*, s.student_id, u.full_name as student_name
                    FROM marks m
                    JOIN students s ON m.student_id = s.id
                    JOIN users u ON s.user_id = u.id
                    WHERE m.subject_id = ? 
                    AND m.assessment_type = ? 
                    AND m.student_id IN ($placeholders)
                ";
                
                $marks_params = array_merge([$subject_id, $assessment_type], $student_ids);
                $stmt = $pdo->prepare($marks_query);
                $stmt->execute($marks_params);
                $existing_marks_data = $stmt->fetchAll();
                
                $existing_marks = [];
                foreach ($existing_marks_data as $mark) {
                    $existing_marks[$mark['student_id']] = $mark;
                }
            }
            
        } catch(PDOException $e) {
            $pdo->rollBack();
            $error = "Error saving marks: " . $e->getMessage();
        }
    }
}

// Get teacher's assigned subjects for navigation
try {
    $assigned_subjects = $pdo->prepare("
        SELECT DISTINCT s.id, s.subject_name, s.subject_code
        FROM section_subjects ss
        JOIN subjects s ON ss.subject_id = s.id
        WHERE ss.teacher_id = ?
        ORDER BY s.subject_name
    ");
    $assigned_subjects->execute([$teacher_id]);
    $teacher_subjects = $assigned_subjects->fetchAll();
} catch(PDOException $e) {
    $teacher_subjects = [];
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

require_once '../includes/header.php';
?>

<style>
.marks-card {
    border: none;
    border-radius: 15px;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
    transition: all 0.3s ease;
}

.marks-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
}

.class-header {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border-radius: 15px 15px 0 0;
    padding: 25px;
}

.student-row {
    border-bottom: 1px solid #e9ecef;
    padding: 12px 0;
    transition: all 0.3s ease;
}

.student-row:hover {
    background-color: #f8f9fa;
}

.quick-stats {
    background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
    color: white;
    border-radius: 15px;
    padding: 20px;
}

.glass-effect {
    background: rgba(255, 255, 255, 0.1);
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.2);
}

.assessment-config {
    background: #e9ecef;
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 20px;
}

.grade-badge {
    font-size: 0.75rem;
    padding: 4px 8px;
    border-radius: 10px;
    font-weight: 600;
}

.grade-A-plus { background: #28a745; color: white; }
.grade-A { background: #28a745; color: white; }
.grade-B-plus { background: #17a2b8; color: white; }
.grade-B { background: #17a2b8; color: white; }
.grade-C-plus { background: #ffc107; color: black; }
.grade-C { background: #ffc107; color: black; }
.grade-F { background: #dc3545; color: white; }

.marks-input {
    width: 80px;
    text-align: center;
}

.percentage-bar {
    height: 6px;
    background: #e9ecef;
    border-radius: 3px;
    overflow: hidden;
    margin-top: 5px;
}

.percentage-fill {
    height: 100%;
    background: linear-gradient(90deg, #28a745, #17a2b8);
    transition: width 0.3s ease;
}

.student-avatar {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-weight: bold;
    font-size: 1rem;
}

.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #6c757d;
}

.bulk-actions {
    background: #f8f9fa;
    border-radius: 10px;
    padding: 15px;
    margin-bottom: 20px;
    border-left: 4px solid #007bff;
}

/* Animation for marks changes */
@keyframes marksUpdate {
    0% { background-color: transparent; }
    50% { background-color: #d4edda; }
    100% { background-color: transparent; }
}

.marks-updated {
    animation: marksUpdate 1s ease;
}

/* Responsive design */
@media (max-width: 768px) {
    .marks-input {
        width: 60px;
    }
    
    .student-avatar {
        width: 35px;
        height: 35px;
        font-size: 0.9rem;
    }
}

/* Print styles */
@media print {
    .no-print {
        display: none !important;
    }
    
    .marks-card {
        box-shadow: none;
        border: 1px solid #dee2e6;
    }
}
</style>

<div class="row">
    <!-- Header Section -->
    <div class="col-12 mb-4">
        <div class="class-header">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h3 class="card-title mb-2">📊 Upload Student Marks</h3>
                    <p class="card-text opacity-75 mb-0">
                        Manage grades and assessment results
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
                        <div class="col-4">
                            <div class="glass-effect rounded p-2 mb-2">
                                <h4 class="mb-0"><?php echo count($teacher_subjects); ?></h4>
                                <small>Subjects</small>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="glass-effect rounded p-2 mb-2">
                                <h4 class="mb-0"><?php echo count($students); ?></h4>
                                <small>Students</small>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="glass-effect rounded p-2 mb-2">
                                <h4 class="mb-0" id="gradedCount">0</h4>
                                <small>Graded</small>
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

<!-- Subject Selection Card -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card marks-card">
            <div class="card-header bg-white">
                <h6 class="mb-0">
                    <i class="fas fa-book me-2 text-primary"></i>Select Subject & Assessment
                </h6>
            </div>
            <div class="card-body">
                <form method="GET" class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Subject</label>
                        <select class="form-select" name="subject_id" required onchange="this.form.submit()">
                            <option value="">Select Subject</option>
                            <?php foreach ($teacher_subjects as $subject): ?>
                                <option value="<?php echo $subject['id']; ?>" 
                                    <?php echo $subject_id == $subject['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($subject['subject_name']); ?> 
                                    (<?php echo $subject['subject_code']; ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Section</label>
                        <select class="form-select" name="section" onchange="this.form.submit()">
                            <option value="">All Sections</option>
                            <?php foreach ($sections as $section): ?>
                                <option value="<?php echo $section['id']; ?>" 
                                    <?php echo $section_filter == $section['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($section['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Assessment Type</label>
                        <select class="form-select" name="type" onchange="this.form.submit()">
                            <option value="Quiz" <?php echo $assessment_type === 'Quiz' ? 'selected' : ''; ?>>Quiz</option>
                            <option value="Assignment" <?php echo $assessment_type === 'Assignment' ? 'selected' : ''; ?>>Assignment</option>
                            <option value="Midterm" <?php echo $assessment_type === 'Midterm' ? 'selected' : ''; ?>>Midterm</option>
                            <option value="Final" <?php echo $assessment_type === 'Final' ? 'selected' : ''; ?>>Final</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">&nbsp;</label>
                        <div class="d-grid">
                            <a href="upload_marks.php" class="btn btn-outline-secondary">Reset</a>
                        </div>
                    </div>
                </form>
                
                <?php if ($subject_info): ?>
                    <div class="mt-4 p-3 bg-light rounded">
                        <div class="row">
                            <div class="col-md-8">
                                <h5 class="mb-2">
                                    <?php echo htmlspecialchars($subject_info['subject_name']); ?>
                                    <small class="text-muted">(<?php echo $subject_info['subject_code']; ?>)</small>
                                </h5>
                                <p class="mb-1">
                                    <i class="fas fa-graduation-cap me-2"></i>
                                    <strong>Grade Level:</strong> <?php echo htmlspecialchars($subject_info['grade_level']); ?>
                                </p>
                                <p class="mb-0">
                                    <i class="fas fa-users me-2"></i>
                                    <strong>Students:</strong> <?php echo count($students); ?> 
                                    <?php if (count($sections) > 1): ?>
                                        across <?php echo count($sections); ?> sections
                                    <?php endif; ?>
                                </p>
                            </div>
                            <div class="col-md-4 text-end">
                                <div class="btn-group">
                                    <a href="take_attendance.php?subject_id=<?php echo $subject_id; ?>" 
                                       class="btn btn-outline-primary">
                                        <i class="fas fa-clipboard-check me-1"></i>Attendance
                                    </a>
                                    <a href="../teacher_dashboard.php" class="btn btn-outline-secondary">
                                        <i class="fas fa-tachometer-alt me-1"></i>Dashboard
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php if ($subject_info && !empty($students)): ?>
<!-- Marks Upload Form -->
<form method="POST" id="marksForm">
    <input type="hidden" name="subject_id" value="<?php echo $subject_id; ?>">
    
    <!-- Assessment Configuration -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="assessment-config">
                <div class="row align-items-center">
                    <div class="col-md-3">
                        <label class="form-label"><strong>Assessment Type</strong></label>
                        <select class="form-select" name="assessment_type" required>
                            <option value="Quiz" <?php echo $assessment_type === 'Quiz' ? 'selected' : ''; ?>>Quiz</option>
                            <option value="Assignment" <?php echo $assessment_type === 'Assignment' ? 'selected' : ''; ?>>Assignment</option>
                            <option value="Midterm" <?php echo $assessment_type === 'Midterm' ? 'selected' : ''; ?>>Midterm</option>
                            <option value="Final" <?php echo $assessment_type === 'Final' ? 'selected' : ''; ?>>Final</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label"><strong>Total Marks</strong></label>
                        <input type="number" class="form-control" name="total_marks" 
                               value="100" step="0.5" min="1" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label"><strong>Assessment Date</strong></label>
                        <input type="date" class="form-control" name="assessment_date" 
                               value="<?php echo date('Y-m-d'); ?>" max="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label"><strong>Quick Actions</strong></label>
                        <div class="btn-group w-100">
                            <button type="button" class="btn btn-success" onclick="autoCalculateGrades()">
                                <i class="fas fa-calculator me-1"></i>Auto Grade
                            </button>
                            <button type="button" class="btn btn-warning" onclick="clearAllMarks()">
                                <i class="fas fa-eraser me-1"></i>Clear All
                            </button>
                            <button type="submit" name="submit_marks" class="btn btn-primary">
                                <i class="fas fa-save me-1"></i>Save Marks
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Students Marks Table -->
    <div class="row">
        <div class="col-12">
            <div class="card marks-card">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <h6 class="mb-0">
                        <i class="fas fa-user-graduate me-2 text-primary"></i>
                        Student Marks (<?php echo count($students); ?> students)
                    </h6>
                    <div class="d-flex align-items-center">
                        <span class="badge bg-success me-2">
                            <i class="fas fa-check me-1"></i><span id="gradedBadge">0</span> Graded
                        </span>
                        <span class="badge bg-warning me-2">
                            <i class="fas fa-clock me-1"></i><span id="pendingBadge">0</span> Pending
                        </span>
                        <span class="badge bg-info">
                            Avg: <span id="averageMarks">0</span>%
                        </span>
                    </div>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th width="50">#</th>
                                    <th width="80">Photo</th>
                                    <th>Student Name</th>
                                    <th>Student ID</th>
                                    <th>Section</th>
                                    <th width="120">Marks Obtained</th>
                                    <th width="100">Percentage</th>
                                    <th width="100">Grade</th>
                                    <th width="200">Remarks</th>
                                    <th width="120">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($students as $index => $student): 
                                    $existing_mark = $existing_marks[$student['id']] ?? null;
                                    $marks_obtained = $existing_mark ? $existing_mark['marks_obtained'] : '';
                                    $grade = $existing_mark ? $existing_mark['grade'] : '';
                                    $remarks = $existing_mark ? $existing_mark['remarks'] : '';
                                    $total_marks_value = $existing_mark ? $existing_mark['total_marks'] : 100;
                                    
                                    $percentage = '';
                                    if ($marks_obtained !== '' && $total_marks_value > 0) {
                                        $percentage = round(($marks_obtained / $total_marks_value) * 100, 1);
                                    }
                                ?>
                                <tr class="student-row" data-student-id="<?php echo $student['id']; ?>">
                                    <td class="align-middle">
                                        <strong><?php echo $index + 1; ?></strong>
                                    </td>
                                    <td class="align-middle">
                                        <div class="student-avatar">
                                            <?php echo strtoupper(substr($student['full_name'], 0, 1)); ?>
                                        </div>
                                    </td>
                                    <td class="align-middle">
                                        <strong><?php echo htmlspecialchars($student['full_name']); ?></strong>
                                    </td>
                                    <td class="align-middle">
                                        <span class="badge bg-primary"><?php echo $student['student_id']; ?></span>
                                    </td>
                                    <td class="align-middle">
                                        <small><?php echo htmlspecialchars($student['section_name']); ?></small>
                                    </td>
                                    <td class="align-middle">
                                        <input type="number" 
                                               class="form-control form-control-sm marks-input" 
                                               name="marks[<?php echo $student['id']; ?>][marks_obtained]" 
                                               value="<?php echo $marks_obtained; ?>"
                                               step="0.5" 
                                               min="0" 
                                               max="100"
                                               onchange="calculateStudentGrade(this)"
                                               placeholder="0-100">
                                    </td>
                                    <td class="align-middle">
                                        <?php if ($percentage !== ''): ?>
                                            <div class="text-center">
                                                <strong><?php echo $percentage; ?>%</strong>
                                                <div class="percentage-bar">
                                                    <div class="percentage-fill" style="width: <?php echo min($percentage, 100); ?>%"></div>
                                                </div>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="align-middle">
                                        <input type="text" 
                                               class="form-control form-control-sm grade-input" 
                                               name="marks[<?php echo $student['id']; ?>][grade]" 
                                               value="<?php echo htmlspecialchars($grade); ?>"
                                               placeholder="A+, A, B..."
                                               maxlength="2">
                                    </td>
                                    <td class="align-middle">
                                        <input type="text" 
                                               class="form-control form-control-sm" 
                                               name="marks[<?php echo $student['id']; ?>][remarks]" 
                                               value="<?php echo htmlspecialchars($remarks); ?>"
                                               placeholder="Good, Needs improvement..."
                                               maxlength="50">
                                    </td>
                                    <td class="align-middle">
                                        <?php if ($existing_mark): ?>
                                            <span class="badge bg-success">
                                                <i class="fas fa-check me-1"></i>Graded
                                            </span>
                                            <br>
                                            <small class="text-muted">
                                                <?php echo date('M j', strtotime($existing_mark['created_at'])); ?>
                                            </small>
                                        <?php else: ?>
                                            <span class="badge bg-warning">
                                                <i class="fas fa-clock me-1"></i>Pending
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Summary Statistics -->
                    <div class="row mt-4">
                        <div class="col-md-3">
                            <div class="card bg-light">
                                <div class="card-body text-center">
                                    <h6 class="card-title">Class Average</h6>
                                    <h3 class="text-primary" id="classAverage">0%</h3>
                                    <small class="text-muted">Overall Performance</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card bg-light">
                                <div class="card-body text-center">
                                    <h6 class="card-title">Highest Score</h6>
                                    <h3 class="text-success" id="highestScore">0%</h3>
                                    <small class="text-muted">Top Performance</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card bg-light">
                                <div class="card-body text-center">
                                    <h6 class="card-title">Lowest Score</h6>
                                    <h3 class="text-warning" id="lowestScore">0%</h3>
                                    <small class="text-muted">Needs Attention</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card bg-light">
                                <div class="card-body text-center">
                                    <h6 class="card-title">Grading Progress</h6>
                                    <h3 class="text-info" id="gradingProgress">0%</h3>
                                    <small class="text-muted">Completion Rate</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

<?php elseif ($subject_id > 0 && empty($students)): ?>
<!-- No Students Found -->
<div class="row">
    <div class="col-12">
        <div class="card marks-card">
            <div class="card-body">
                <div class="empty-state">
                    <i class="fas fa-user-slash fa-4x text-muted mb-4"></i>
                    <h4 class="text-muted">No Students Found</h4>
                    <p class="text-muted mb-4">There are no students enrolled in the selected section(s).</p>
                    <a href="upload_marks.php?subject_id=<?php echo $subject_id; ?>" class="btn btn-primary">
                        <i class="fas fa-redo me-1"></i>Try Different Section
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php else: ?>
<!-- Initial State - Select Subject -->
<div class="row">
    <div class="col-12">
        <div class="card marks-card">
            <div class="card-body">
                <div class="empty-state">
                    <i class="fas fa-book-open fa-4x text-muted mb-4"></i>
                    <h4 class="text-muted">Select a Subject</h4>
                    <p class="text-muted mb-4">Choose a subject to start uploading marks.</p>
                    <div class="row justify-content-center">
                        <div class="col-md-6">
                            <div class="card bg-light">
                                <div class="card-body text-center">
                                    <h6 class="card-title">Your Subjects</h6>
                                    <div class="list-group list-group-flush">
                                        <?php foreach ($teacher_subjects as $subject): ?>
                                            <a href="upload_marks.php?subject_id=<?php echo $subject['id']; ?>" 
                                               class="list-group-item list-group-item-action">
                                                <i class="fas fa-book me-2 text-primary"></i>
                                                <?php echo htmlspecialchars($subject['subject_name']); ?>
                                                <small class="text-muted">(<?php echo $subject['subject_code']; ?>)</small>
                                            </a>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
// Enhanced Marks Management
document.addEventListener('DOMContentLoaded', function() {
    // Initialize statistics
    updateStatistics();
    
    // Add change listeners to all marks inputs
    document.querySelectorAll('.marks-input').forEach(input => {
        input.addEventListener('input', function() {
            calculateStudentGrade(this);
            updateStatistics();
        });
    });
    
    // Real-time clock update
    function updateClock() {
        const now = new Date();
        const timeString = now.toLocaleTimeString('en-US', { 
            hour12: true,
            hour: 'numeric',
            minute: '2-digit',
            second: '2-digit'
        });
        document.querySelector('.clock-display').textContent = timeString;
    }
    setInterval(updateClock, 1000);
    updateClock();
    
    // Auto-save draft every 30 seconds
    setInterval(saveDraft, 30000);
    
    // Load draft if exists
    loadDraft();
});

// Calculate grade for individual student
function calculateStudentGrade(input) {
    const row = input.closest('.student-row');
    const marksObtained = parseFloat(input.value) || 0;
    const totalMarks = parseFloat(document.querySelector('input[name="total_marks"]').value) || 100;
    const gradeInput = row.querySelector('.grade-input');
    
    if (marksObtained > 0 && totalMarks > 0) {
        const percentage = (marksObtained / totalMarks) * 100;
        const grade = calculateGradeFromPercentage(percentage);
        gradeInput.value = grade;
        
        // Update percentage display
        const percentageCell = row.querySelector('td:nth-child(7)');
        percentageCell.innerHTML = `
            <div class="text-center">
                <strong>${percentage.toFixed(1)}%</strong>
                <div class="percentage-bar">
                    <div class="percentage-fill" style="width: ${Math.min(percentage, 100)}%"></div>
                </div>
            </div>
        `;
        
        // Visual feedback
        row.classList.add('marks-updated');
        setTimeout(() => row.classList.remove('marks-updated'), 1000);
    }
}

// Calculate grade from percentage
function calculateGradeFromPercentage(percentage) {
    if (percentage >= 90) return 'A+';
    if (percentage >= 80) return 'A';
    if (percentage >= 70) return 'B+';
    if (percentage >= 60) return 'B';
    if (percentage >= 50) return 'C+';
    if (percentage >= 40) return 'C';
    return 'F';
}

// Update all statistics
function updateStatistics() {
    let totalMarks = 0;
    let markedCount = 0;
    let highest = 0;
    let lowest = 100;
    const marksInputs = document.querySelectorAll('.marks-input');
    
    marksInputs.forEach(input => {
        const marks = parseFloat(input.value);
        if (!isNaN(marks) && marks > 0) {
            const totalMarksValue = parseFloat(document.querySelector('input[name="total_marks"]').value) || 100;
            const percentage = (marks / totalMarksValue) * 100;
            
            totalMarks += percentage;
            markedCount++;
            highest = Math.max(highest, percentage);
            lowest = Math.min(lowest, percentage);
        }
    });
    
    const average = markedCount > 0 ? totalMarks / markedCount : 0;
    const gradingProgress = (markedCount / marksInputs.length) * 100;
    
    // Update display
    document.getElementById('gradedCount').textContent = markedCount;
    document.getElementById('gradedBadge').textContent = markedCount;
    document.getElementById('pendingBadge').textContent = marksInputs.length - markedCount;
    document.getElementById('averageMarks').textContent = average.toFixed(1);
    document.getElementById('classAverage').textContent = average.toFixed(1) + '%';
    document.getElementById('highestScore').textContent = highest.toFixed(1) + '%';
    document.getElementById('lowestScore').textContent = lowest.toFixed(1) + '%';
    document.getElementById('gradingProgress').textContent = gradingProgress.toFixed(1) + '%';
}

// Bulk actions
function autoCalculateGrades() {
    document.querySelectorAll('.marks-input').forEach(input => {
        if (input.value) {
            calculateStudentGrade(input);
        }
    });
    updateStatistics();
    showToast('Grades calculated automatically', 'success');
}

function clearAllMarks() {
    if (confirm('Are you sure you want to clear all marks? This cannot be undone.')) {
        document.querySelectorAll('.marks-input').forEach(input => {
            input.value = '';
        });
        document.querySelectorAll('.grade-input').forEach(input => {
            input.value = '';
        });
        document.querySelectorAll('td:nth-child(7)').forEach(cell => {
            cell.innerHTML = '<span class="text-muted">-</span>';
        });
        updateStatistics();
        showToast('All marks cleared', 'warning');
    }
}

// Save draft to localStorage
function saveDraft() {
    if (!document.getElementById('marksForm')) return;
    
    const formData = new FormData(document.getElementById('marksForm'));
    const draft = {};
    
    for (let [key, value] of formData.entries()) {
        draft[key] = value;
    }
    
    localStorage.setItem('marksDraft', JSON.stringify(draft));
    showToast('Draft saved automatically', 'info', 2000);
}

// Load draft from localStorage
function loadDraft() {
    const draft = localStorage.getItem('marksDraft');
    if (draft) {
        if (confirm('Found saved draft. Would you like to load it?')) {
            const data = JSON.parse(draft);
            
            for (let [key, value] of Object.entries(data)) {
                const element = document.querySelector(`[name="${key}"]`);
                if (element) {
                    element.value = value;
                    
                    // Trigger grade calculation for marks inputs
                    if (key.includes('marks_obtained')) {
                        calculateStudentGrade(element);
                    }
                }
            }
            
            updateStatistics();
            showToast('Draft loaded successfully', 'success');
        }
    }
}

// Clear draft
function clearDraft() {
    localStorage.removeItem('marksDraft');
    showToast('Draft cleared', 'info');
}

// Toast notification
function showToast(message, type = 'info', duration = 3000) {
    // Remove existing toasts
    document.querySelectorAll('.alert.position-fixed').forEach(toast => toast.remove());
    
    const toast = document.createElement('div');
    toast.className = `alert alert-${type} alert-dismissible fade show position-fixed`;
    toast.style.cssText = 'top: 20px; right: 20px; z-index: 1050; min-width: 300px;';
    toast.innerHTML = `
        ${message}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    `;
    document.body.appendChild(toast);
    
    setTimeout(() => {
        if (toast.parentNode) {
            toast.remove();
        }
    }, duration);
}

// Keyboard shortcuts
document.addEventListener('keydown', function(e) {
    // Ctrl + A: Auto calculate grades
    if (e.ctrlKey && e.key === 'a') {
        e.preventDefault();
        autoCalculateGrades();
    }
    // Ctrl + S: Save marks
    else if (e.ctrlKey && e.key === 's') {
        e.preventDefault();
        document.querySelector('button[name="submit_marks"]').click();
    }
});

// Form submission handler
document.getElementById('marksForm')?.addEventListener('submit', function(e) {
    // Clear draft on successful submission
    localStorage.removeItem('marksDraft');
    
    // Show loading state
    const submitBtn = this.querySelector('button[name="submit_marks"]');
    const originalText = submitBtn.innerHTML;
    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Saving...';
    submitBtn.disabled = true;
    
    // Re-enable button after 3 seconds (in case of error)
    setTimeout(() => {
        submitBtn.innerHTML = originalText;
        submitBtn.disabled = false;
    }, 3000);
});

// Auto-calculate when total marks changes
document.querySelector('input[name="total_marks"]')?.addEventListener('change', function() {
    autoCalculateGrades();
});
</script>

<?php require_once '../includes/footer.php'; ?>