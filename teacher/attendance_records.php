<?php
require_once '../config.php';
require_once '../includes/auth_check.php';

// Ensure only teachers can access
if (!has_role(['teacher'])) {
    redirect('../index.php');
}

$page_title = "Attendance Records - Admas Academy";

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
$subject_id = $_GET['subject_id'] ?? '';
$section_filter = $_GET['section'] ?? '';
$date_from = $_GET['date_from'] ?? date('Y-m-01'); // First day of current month
$date_to = $_GET['date_to'] ?? date('Y-m-d');
$status_filter = $_GET['status'] ?? '';
$student_filter = $_GET['student'] ?? '';

// Get teacher's assigned subjects
try {
    $assigned_subjects = $pdo->prepare("
        SELECT DISTINCT s.id, s.subject_name, s.subject_code, s.grade_level, sec.section_name
        FROM section_subjects ss
        JOIN subjects s ON ss.subject_id = s.id
        JOIN sections sec ON ss.section_id = sec.id
        WHERE ss.teacher_id = ?
        ORDER BY s.grade_level, s.subject_name
    ");
    $assigned_subjects->execute([$teacher_id]);
    $subjects = $assigned_subjects->fetchAll();
} catch(PDOException $e) {
    $error = "Error loading assigned subjects: " . $e->getMessage();
    $subjects = [];
}

// Build query for attendance records
$query = "
    SELECT a.*, 
           s.subject_name, s.subject_code,
           st.student_id, st.grade_level,
           u.full_name as student_name,
           sec.section_name,
           u_teacher.full_name as recorded_by_name
    FROM attendance a
    JOIN subjects s ON a.subject_id = s.id
    JOIN students st ON a.student_id = st.id
    JOIN users u ON st.user_id = u.id
    JOIN sections sec ON st.section_id = sec.id
    JOIN users u_teacher ON a.recorded_by = u_teacher.id
    WHERE a.recorded_by = ?
";

$params = [$_SESSION['user_id']];

// Apply filters
if (!empty($subject_id)) {
    $query .= " AND a.subject_id = ?";
    $params[] = $subject_id;
}

if (!empty($section_filter)) {
    $query .= " AND sec.section_name = ?";
    $params[] = $section_filter;
}

if (!empty($date_from)) {
    $query .= " AND a.date >= ?";
    $params[] = $date_from;
}

if (!empty($date_to)) {
    $query .= " AND a.date <= ?";
    $params[] = $date_to;
}

if (!empty($status_filter)) {
    $query .= " AND a.status = ?";
    $params[] = $status_filter;
}

if (!empty($student_filter)) {
    $query .= " AND (u.full_name LIKE ? OR st.student_id LIKE ?)";
    $search_term = "%$student_filter%";
    $params[] = $search_term;
    $params[] = $search_term;
}

$query .= " ORDER BY a.date DESC, u.full_name, s.subject_name";

// Fetch attendance records
try {
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $attendance_records = $stmt->fetchAll();
} catch(PDOException $e) {
    $error = "Error fetching attendance records: " . $e->getMessage();
    $attendance_records = [];
}

// Get statistics for dashboard
try {
    // Total records count
    $total_records = count($attendance_records);
    
    // Status counts
    $status_counts = $pdo->prepare("
        SELECT status, COUNT(*) as count 
        FROM attendance 
        WHERE recorded_by = ? AND date BETWEEN ? AND ?
        GROUP BY status
    ");
    $status_counts->execute([$_SESSION['user_id'], $date_from, $date_to]);
    $status_stats = $status_counts->fetchAll(PDO::FETCH_KEY_PAIR);
    
    $present_count = $status_stats['Present'] ?? 0;
    $absent_count = $status_stats['Absent'] ?? 0;
    $late_count = $status_stats['Late'] ?? 0;
    
    // Monthly trend (last 6 months)
    $monthly_trend = $pdo->prepare("
        SELECT 
            DATE_FORMAT(date, '%Y-%m') as month,
            COUNT(*) as total_records,
            SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) as present_count,
            SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) as absent_count,
            SUM(CASE WHEN status = 'Late' THEN 1 ELSE 0 END) as late_count
        FROM attendance 
        WHERE recorded_by = ? AND date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
        GROUP BY DATE_FORMAT(date, '%Y-%m')
        ORDER BY month DESC
        LIMIT 6
    ");
    $monthly_trend->execute([$_SESSION['user_id']]);
    $monthly_stats = $monthly_trend->fetchAll();
    
    // Most recent attendance date
    $recent_date = $pdo->prepare("SELECT MAX(date) FROM attendance WHERE recorded_by = ?");
    $recent_date->execute([$_SESSION['user_id']]);
    $last_attendance_date = $recent_date->fetchColumn();
    
} catch(PDOException $e) {
    $total_records = $present_count = $absent_count = $late_count = 0;
    $monthly_stats = [];
    $last_attendance_date = null;
}

// Handle record deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_record'])) {
    $record_id = clean_input($_POST['record_id']);
    
    try {
        $stmt = $pdo->prepare("DELETE FROM attendance WHERE id = ? AND recorded_by = ?");
        $stmt->execute([$record_id, $_SESSION['user_id']]);
        $success = "Attendance record deleted successfully!";
        
        // Refresh page to show updated records
        echo "<script>window.location.href = 'attendance_records.php?" . http_build_query($_GET) . "';</script>";
        exit;
        
    } catch(PDOException $e) {
        $error = "Error deleting attendance record: " . $e->getMessage();
    }
}

// Handle bulk actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_action'])) {
    $bulk_action = clean_input($_POST['bulk_action']);
    $selected_records = $_POST['selected_records'] ?? [];
    
    if (empty($selected_records)) {
        $error = "Please select records to perform bulk action.";
    } else {
        try {
            $pdo->beginTransaction();
            
            if ($bulk_action === 'delete') {
                $placeholders = str_repeat('?,', count($selected_records) - 1) . '?';
                $stmt = $pdo->prepare("DELETE FROM attendance WHERE id IN ($placeholders) AND recorded_by = ?");
                $stmt->execute(array_merge($selected_records, [$_SESSION['user_id']]));
                $success = count($selected_records) . " attendance record(s) deleted successfully!";
            }
            
            $pdo->commit();
            
            // Refresh page to show updated records
            echo "<script>window.location.href = 'attendance_records.php?" . http_build_query($_GET) . "';</script>";
            exit;
            
        } catch(PDOException $e) {
            $pdo->rollBack();
            $error = "Error performing bulk action: " . $e->getMessage();
        }
    }
}

require_once '../includes/header.php';
?>

<style>
.records-card {
    border: none;
    border-radius: 15px;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
    transition: all 0.3s ease;
    border-left: 4px solid transparent;
}

.records-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
}

.stat-card-primary { border-left-color: #3498db; }
.stat-card-success { border-left-color: #27ae60; }
.stat-card-info { border-left-color: #17a2b8; }
.stat-card-warning { border-left-color: #f39c12; }

.records-header {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border-radius: 15px;
    padding: 30px;
}

.glass-effect {
    background: rgba(255, 255, 255, 0.1);
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.2);
}

.filter-card {
    background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
    color: white;
    border: none;
    border-radius: 15px;
}

.status-badge {
    padding: 6px 12px;
    border-radius: 20px;
    font-weight: 600;
    font-size: 0.8rem;
}

.badge-present { background: #28a745; color: white; }
.badge-absent { background: #dc3545; color: white; }
.badge-late { background: #ffc107; color: black; }

.attendance-row {
    transition: all 0.3s ease;
}

.attendance-row:hover {
    background-color: #f8f9fa;
    transform: translateX(5px);
}

.chart-container {
    background: white;
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 20px;
}

.empty-state {
    text-align: center;
    padding: 40px 20px;
    color: #6c757d;
}

.bulk-actions {
    background: #e9ecef;
    padding: 15px;
    border-radius: 10px;
    margin-bottom: 20px;
}

.export-buttons .btn {
    margin-right: 5px;
    margin-bottom: 5px;
}

/* Print styles */
@media print {
    .no-print {
        display: none !important;
    }
    
    .records-card {
        box-shadow: none;
        border: 1px solid #dee2e6;
    }
}

/* Animation for records */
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
    .chart-container {
        padding: 10px;
    }
    
    .status-badge {
        font-size: 0.7rem;
        padding: 4px 8px;
    }
}

/* Custom checkbox for bulk actions */
.bulk-checkbox {
    transform: scale(1.2);
    margin-right: 10px;
}
</style>

<div class="row">
    <!-- Header Section -->
    <div class="col-12 mb-4">
        <div class="records-header">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h3 class="card-title mb-2">📋 Attendance Records & History</h3>
                    <p class="card-text opacity-75 mb-0">
                        View and manage student attendance records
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
                                <h4 class="mb-0"><?php echo $total_records; ?></h4>
                                <small>Records</small>
                            </div>
                        </div>
                        <div class="col-3">
                            <div class="glass-effect rounded p-2 mb-2">
                                <h4 class="mb-0"><?php echo $present_count; ?></h4>
                                <small>Present</small>
                            </div>
                        </div>
                        <div class="col-3">
                            <div class="glass-effect rounded p-2 mb-2">
                                <h4 class="mb-0"><?php echo $absent_count; ?></h4>
                                <small>Absent</small>
                            </div>
                        </div>
                        <div class="col-3">
                            <div class="glass-effect rounded p-2 mb-2">
                                <h4 class="mb-0"><?php echo $late_count; ?></h4>
                                <small>Late</small>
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
        <div class="card records-card stat-card-primary h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-grow-1">
                        <h6 class="card-title text-muted mb-2">Total Records</h6>
                        <h3 class="mb-0 text-primary"><?php echo $total_records; ?></h3>
                        <small class="text-muted">Filtered results</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-clipboard-list fa-2x text-primary opacity-25"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card records-card stat-card-success h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-grow-1">
                        <h6 class="card-title text-muted mb-2">Present Rate</h6>
                        <h3 class="mb-0 text-success">
                            <?php echo $total_records > 0 ? round(($present_count / $total_records) * 100, 1) : 0; ?>%
                        </h3>
                        <small class="text-muted">Attendance rate</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-chart-line fa-2x text-success opacity-25"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card records-card stat-card-info h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-grow-1">
                        <h6 class="card-title text-muted mb-2">Date Range</h6>
                        <h6 class="mb-0 text-info">
                            <?php echo date('M j', strtotime($date_from)); ?> - <?php echo date('M j, Y', strtotime($date_to)); ?>
                        </h6>
                        <small class="text-muted">Filter period</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-calendar-alt fa-2x text-info opacity-25"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card records-card stat-card-warning h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-grow-1">
                        <h6 class="card-title text-muted mb-2">Last Record</h6>
                        <h6 class="mb-0 text-warning">
                            <?php echo $last_attendance_date ? date('M j, Y', strtotime($last_attendance_date)) : 'No records'; ?>
                        </h6>
                        <small class="text-muted">Most recent</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-history fa-2x text-warning opacity-25"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Filters Section -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card filter-card">
            <div class="card-body">
                <h6 class="card-title text-white mb-3"><i class="fas fa-filter me-2"></i>Filter Records</h6>
                <form method="GET" class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label text-white">Subject</label>
                        <select class="form-select" name="subject_id">
                            <option value="">All Subjects</option>
                            <?php foreach($subjects as $subject): ?>
                                <option value="<?php echo $subject['id']; ?>" 
                                    <?php echo $subject_id == $subject['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($subject['subject_name']); ?> 
                                    (<?php echo $subject['grade_level']; ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="col-md-2">
                        <label class="form-label text-white">Status</label>
                        <select class="form-select" name="status">
                            <option value="">All Status</option>
                            <option value="Present" <?php echo $status_filter === 'Present' ? 'selected' : ''; ?>>Present</option>
                            <option value="Absent" <?php echo $status_filter === 'Absent' ? 'selected' : ''; ?>>Absent</option>
                            <option value="Late" <?php echo $status_filter === 'Late' ? 'selected' : ''; ?>>Late</option>
                        </select>
                    </div>
                    
                    <div class="col-md-2">
                        <label class="form-label text-white">Date From</label>
                        <input type="date" class="form-control" name="date_from" value="<?php echo $date_from; ?>">
                    </div>
                    
                    <div class="col-md-2">
                        <label class="form-label text-white">Date To</label>
                        <input type="date" class="form-control" name="date_to" value="<?php echo $date_to; ?>" 
                               max="<?php echo date('Y-m-d'); ?>">
                    </div>
                    
                    <div class="col-md-3">
                        <label class="form-label text-white">Student Search</label>
                        <div class="input-group">
                            <input type="text" class="form-control" name="student" placeholder="Name or ID..." 
                                   value="<?php echo htmlspecialchars($student_filter); ?>">
                            <button type="submit" class="btn btn-light">
                                <i class="fas fa-search"></i>
                            </button>
                            <a href="attendance_records.php" class="btn btn-outline-light">
                                <i class="fas fa-times"></i>
                            </a>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Monthly Trend Chart -->
<?php if (!empty($monthly_stats)): ?>
<div class="row mb-4">
    <div class="col-12">
        <div class="card records-card">
            <div class="card-header bg-white">
                <h6 class="mb-0">
                    <i class="fas fa-chart-bar me-2 text-primary"></i>Attendance Trend (Last 6 Months)
                </h6>
            </div>
            <div class="card-body">
                <div class="chart-container">
                    <canvas id="attendanceTrendChart" height="100"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Bulk Actions -->
<?php if (!empty($attendance_records)): ?>
<div class="row mb-4 no-print">
    <div class="col-12">
        <div class="bulk-actions">
            <form method="POST" id="bulkActionForm">
                <div class="row align-items-center">
                    <div class="col-md-4">
                        <div class="form-check">
                            <input class="form-check-input bulk-checkbox" type="checkbox" id="selectAll">
                            <label class="form-check-label fw-bold" for="selectAll">
                                Select All Records
                            </label>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <select class="form-select" name="bulk_action" required>
                            <option value="">Bulk Actions</option>
                            <option value="delete">Delete Selected</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <button type="submit" class="btn btn-danger" onclick="return confirmBulkAction()">
                            <i class="fas fa-play me-1"></i>Apply Action
                        </button>
                        
                        <div class="export-buttons mt-2">
                            <button type="button" class="btn btn-sm btn-outline-primary" onclick="exportToCSV()">
                                <i class="fas fa-file-csv me-1"></i>Export CSV
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-success" onclick="window.print()">
                                <i class="fas fa-print me-1"></i>Print
                            </button>
                        </div>
                    </div>
                </div>
                
                <!-- Selected records will be populated here by JavaScript -->
                <div id="selectedRecordsContainer"></div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Attendance Records Table -->
<div class="row">
    <div class="col-12">
        <div class="card records-card">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h6 class="mb-0">
                    <i class="fas fa-list me-2 text-primary"></i>
                    Attendance Records
                    <small class="text-muted ms-2">(<?php echo $total_records; ?> records found)</small>
                </h6>
                <div class="export-buttons no-print">
                    <a href="take_attendance.php" class="btn btn-primary btn-sm">
                        <i class="fas fa-plus me-1"></i>Take New Attendance
                    </a>
                </div>
            </div>
            
            <div class="card-body">
                <?php if (empty($attendance_records)): ?>
                    <div class="empty-state">
                        <i class="fas fa-clipboard-list fa-3x text-muted mb-3"></i>
                        <h5 class="text-muted">No Attendance Records Found</h5>
                        <p class="text-muted">
                            <?php if (!empty($_GET)): ?>
                                No records match your current filters. Try adjusting your search criteria.
                            <?php else: ?>
                                You haven't taken any attendance yet. 
                                <a href="take_attendance.php" class="text-primary">Start taking attendance</a>.
                            <?php endif; ?>
                        </p>
                        <?php if (!empty($_GET)): ?>
                            <a href="attendance_records.php" class="btn btn-primary mt-2">
                                <i class="fas fa-times me-2"></i>Clear Filters
                            </a>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover" id="attendanceTable">
                            <thead class="table-light">
                                <tr>
                                    <th width="3%" class="no-print">
                                        <input type="checkbox" class="form-check-input" id="selectAllTable">
                                    </th>
                                    <th width="12%">Date</th>
                                    <th width="20%">Student</th>
                                    <th width="15%">Student ID</th>
                                    <th width="15%">Subject</th>
                                    <th width="10%">Section</th>
                                    <th width="10%">Status</th>
                                    <th width="20%">Remarks</th>
                                    <th width="5%" class="no-print">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($attendance_records as $record): ?>
                                <tr class="attendance-row fade-in-up" data-record-id="<?php echo $record['id']; ?>">
                                    <td class="no-print">
                                        <input type="checkbox" class="form-check-input record-checkbox" 
                                               name="selected_records[]" value="<?php echo $record['id']; ?>">
                                    </td>
                                    <td>
                                        <strong><?php echo date('M j, Y', strtotime($record['date'])); ?></strong>
                                        <br>
                                        <small class="text-muted"><?php echo date('l', strtotime($record['date'])); ?></small>
                                    </td>
                                    <td>
                                        <strong><?php echo htmlspecialchars($record['student_name']); ?></strong>
                                        <br>
                                        <small class="text-muted">Grade <?php echo $record['grade_level']; ?></small>
                                    </td>
                                    <td>
                                        <span class="badge bg-secondary"><?php echo $record['student_id']; ?></span>
                                    </td>
                                    <td>
                                        <strong><?php echo htmlspecialchars($record['subject_name']); ?></strong>
                                        <br>
                                        <small class="text-muted"><?php echo $record['subject_code']; ?></small>
                                    </td>
                                    <td><?php echo $record['section_name']; ?></td>
                                    <td>
                                        <span class="status-badge badge-<?php echo strtolower($record['status']); ?>">
                                            <?php echo $record['status']; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <small class="text-muted">
                                            <?php echo $record['remarks'] ? htmlspecialchars($record['remarks']) : '--'; ?>
                                        </small>
                                    </td>
                                    <td class="no-print">
                                        <div class="btn-group btn-group-sm">
                                            <button type="button" class="btn btn-outline-danger" 
                                                    data-bs-toggle="modal" 
                                                    data-bs-target="#deleteRecordModal"
                                                    data-record-id="<?php echo $record['id']; ?>"
                                                    data-student-name="<?php echo htmlspecialchars($record['student_name']); ?>"
                                                    data-date="<?php echo date('M j, Y', strtotime($record['date'])); ?>"
                                                    onclick="setDeleteRecord(this)">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Pagination would go here for larger datasets -->
                    <div class="d-flex justify-content-between align-items-center mt-3">
                        <div>
                            <small class="text-muted">
                                Showing <?php echo count($attendance_records); ?> records
                            </small>
                        </div>
                        <div class="no-print">
                            <nav>
                                <ul class="pagination pagination-sm mb-0">
                                    <li class="page-item disabled">
                                        <a class="page-link" href="#">Previous</a>
                                    </li>
                                    <li class="page-item active">
                                        <a class="page-link" href="#">1</a>
                                    </li>
                                    <li class="page-item disabled">
                                        <a class="page-link" href="#">Next</a>
                                    </li>
                                </ul>
                            </nav>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Delete Record Modal -->
<div class="modal fade" id="deleteRecordModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" id="delete_record_id" name="record_id">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-trash me-2"></i>Delete Attendance Record
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to delete this attendance record?</p>
                    <div class="alert alert-warning">
                        <p class="mb-1"><strong>Student:</strong> <span id="delete_student_name"></span></p>
                        <p class="mb-1"><strong>Date:</strong> <span id="delete_record_date"></span></p>
                    </div>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        This action cannot be undone.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="delete_record" class="btn btn-danger">Delete Record</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Chart.js for trends -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
// Enhanced Attendance Records Functionality
document.addEventListener('DOMContentLoaded', function() {
    // Initialize clock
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

    // Initialize attendance trend chart
    <?php if (!empty($monthly_stats)): ?>
    initializeTrendChart();
    <?php endif; ?>

    // Bulk selection functionality
    initializeBulkActions();

    // Add animations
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

    document.querySelectorAll('.attendance-row').forEach(row => {
        row.style.opacity = '0';
        row.style.transform = 'translateY(20px)';
        row.style.transition = 'all 0.6s ease';
        observer.observe(row);
    });
});

// Initialize trend chart
function initializeTrendChart() {
    const ctx = document.getElementById('attendanceTrendChart').getContext('2d');
    
    const months = <?php echo json_encode(array_column($monthly_stats, 'month')); ?>.reverse();
    const presentData = <?php echo json_encode(array_column($monthly_stats, 'present_count')); ?>.reverse();
    const absentData = <?php echo json_encode(array_column($monthly_stats, 'absent_count')); ?>.reverse();
    const lateData = <?php echo json_encode(array_column($monthly_stats, 'late_count')); ?>.reverse();
    
    // Format month labels
    const monthLabels = months.map(month => {
        const date = new Date(month + '-01');
        return date.toLocaleDateString('en-US', { month: 'short', year: '2-digit' });
    });
    
    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: monthLabels,
            datasets: [
                {
                    label: 'Present',
                    data: presentData,
                    backgroundColor: '#28a745',
                    borderColor: '#28a745',
                    borderWidth: 1
                },
                {
                    label: 'Absent',
                    data: absentData,
                    backgroundColor: '#dc3545',
                    borderColor: '#dc3545',
                    borderWidth: 1
                },
                {
                    label: 'Late',
                    data: lateData,
                    backgroundColor: '#ffc107',
                    borderColor: '#ffc107',
                    borderWidth: 1
                }
            ]
        },
        options: {
            responsive: true,
            scales: {
                x: {
                    stacked: false,
                },
                y: {
                    stacked: false,
                    beginAtZero: true,
                    title: {
                        display: true,
                        text: 'Number of Records'
                    }
                }
            },
            plugins: {
                title: {
                    display: true,
                    text: 'Monthly Attendance Distribution'
                },
                legend: {
                    position: 'top',
                }
            }
        }
    });
}

// Bulk actions functionality
function initializeBulkActions() {
    const selectAllCheckbox = document.getElementById('selectAll');
    const selectAllTableCheckbox = document.getElementById('selectAllTable');
    const recordCheckboxes = document.querySelectorAll('.record-checkbox');
    
    // Select all functionality
    [selectAllCheckbox, selectAllTableCheckbox].forEach(checkbox => {
        if (checkbox) {
            checkbox.addEventListener('change', function() {
                const isChecked = this.checked;
                recordCheckboxes.forEach(cb => {
                    cb.checked = isChecked;
                });
                updateBulkActionForm();
            });
        }
    });
    
    // Individual checkbox changes
    recordCheckboxes.forEach(checkbox => {
        checkbox.addEventListener('change', updateBulkActionForm);
    });
}

// Update bulk action form with selected records
function updateBulkActionForm() {
    const selectedRecords = Array.from(document.querySelectorAll('.record-checkbox:checked'))
        .map(cb => cb.value);
    
    const container = document.getElementById('selectedRecordsContainer');
    container.innerHTML = '';
    
    selectedRecords.forEach(recordId => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'selected_records[]';
        input.value = recordId;
        container.appendChild(input);
    });
    
    // Update select all checkboxes state
    const totalRecords = document.querySelectorAll('.record-checkbox').length;
    const selectedCount = selectedRecords.length;
    
    document.querySelectorAll('input[type="checkbox"][id^="selectAll"]').forEach(checkbox => {
        checkbox.checked = selectedCount === totalRecords;
        checkbox.indeterminate = selectedCount > 0 && selectedCount < totalRecords;
    });
}

// Confirm bulk action
function confirmBulkAction() {
    const selectedCount = document.querySelectorAll('.record-checkbox:checked').length;
    const action = document.querySelector('select[name="bulk_action"]').value;
    
    if (selectedCount === 0) {
        showToast('Please select at least one record.', 'warning');
        return false;
    }
    
    if (!action) {
        showToast('Please select a bulk action.', 'warning');
        return false;
    }
    
    let message = '';
    switch(action) {
        case 'delete':
            message = `Are you sure you want to delete ${selectedCount} attendance record(s)? This action cannot be undone.`;
            break;
        default:
            message = `Are you sure you want to perform this action on ${selectedCount} record(s)?`;
    }
    
    return confirm(message);
}

// Set delete record modal data
function setDeleteRecord(button) {
    const recordId = button.getAttribute('data-record-id');
    const studentName = button.getAttribute('data-student-name');
    const date = button.getAttribute('data-date');
    
    document.getElementById('delete_record_id').value = recordId;
    document.getElementById('delete_student_name').textContent = studentName;
    document.getElementById('delete_record_date').textContent = date;
}

// Export to CSV
function exportToCSV() {
    const records = <?php echo json_encode($attendance_records); ?>;
    
    if (records.length === 0) {
        showToast('No records to export.', 'warning');
        return;
    }
    
    // CSV headers
    let csv = 'Date,Student Name,Student ID,Subject,Section,Status,Remarks\n';
    
    // CSV data
    records.forEach(record => {
        csv += `"${record.date}","${record.student_name}","${record.student_id}","${record.subject_name}","${record.section_name}","${record.status}","${record.remarks}"\n`;
    });
    
    // Create and download file
    const blob = new Blob([csv], { type: 'text/csv' });
    const url = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `attendance_records_${new Date().toISOString().split('T')[0]}.csv`;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    window.URL.revokeObjectURL(url);
    
    showToast('CSV export started successfully!', 'success');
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

// Auto-submit filters on date change
document.querySelectorAll('input[type="date"]').forEach(input => {
    input.addEventListener('change', function() {
        if (this.name === 'date_from' || this.name === 'date_to') {
            this.form.submit();
        }
    });
});
</script>

<?php require_once '../includes/footer.php'; ?>