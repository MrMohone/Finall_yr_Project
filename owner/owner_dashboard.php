<?php
require_once '../config.php';
require_once '../includes/auth_check.php';

// Ensure only owner can access
if (!has_role(['owner'])) {
    redirect('../index.php');
}

$page_title = "Owner Dashboard";

// Initialize variables
$error = '';
$success = '';
$search_results = [];

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['post_notice'])) {
        $title = clean_input($_POST['title']);
        $content = clean_input($_POST['content']);
        $target_audience = clean_input($_POST['target_audience']);
        $is_urgent = isset($_POST['is_urgent']) ? 1 : 0;
        
        try {
            $stmt = $pdo->prepare("INSERT INTO notices (title, content, target_audience, is_urgent, posted_by) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$title, $content, $target_audience, $is_urgent, $_SESSION['user_id']]);
            $success = "Notice posted successfully!";
        } catch(PDOException $e) {
            $error = "Error posting notice: " . $e->getMessage();
        }
    }
    
    if (isset($_POST['send_fee_message'])) {
        $student_id = clean_input($_POST['student_id']);
        $amount = clean_input($_POST['amount']);
        $due_date = clean_input($_POST['due_date']);
        $message = clean_input($_POST['message']);
        
        try {
            $stmt = $pdo->prepare("INSERT INTO fee_messages (student_id, amount, due_date, message, sent_by) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$student_id, $amount, $due_date, $message, $_SESSION['user_id']]);
            $success = "Fee message sent successfully!";
        } catch(PDOException $e) {
            $error = "Error sending fee message: " . $e->getMessage();
        }
    }
    
    if (isset($_POST['add_holiday'])) {
        $holiday_name = clean_input($_POST['holiday_name']);
        $start_date = clean_input($_POST['start_date']);
        $end_date = clean_input($_POST['end_date']);
        $description = clean_input($_POST['description']);
        
        try {
            // Create holiday as a notice
            $title = "Holiday: " . $holiday_name;
            $content = "School will be closed from " . date('M j, Y', strtotime($start_date)) . " to " . date('M j, Y', strtotime($end_date));
            if ($description) {
                $content .= ". " . $description;
            }
            
            $stmt = $pdo->prepare("INSERT INTO notices (title, content, target_audience, is_urgent, posted_by) VALUES (?, ?, 'All', 1, ?)");
            $stmt->execute([$title, $content, $_SESSION['user_id']]);
            $success = "Holiday announced successfully!";
        } catch(PDOException $e) {
            $error = "Error adding holiday: " . $e->getMessage();
        }
    }
}

// (Removed) Advanced search functionality is disabled on owner page

// Get comprehensive statistics
try {
    // User statistics
    $total_users = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    $active_users = $pdo->query("SELECT COUNT(*) FROM users WHERE status = 'active'")->fetchColumn();
    
    // Role-based counts
    $owner_count = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'owner'")->fetchColumn();
    $admin_count = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
    $teacher_count = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'teacher'")->fetchColumn();
    $student_count = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'student'")->fetchColumn();
    
    // Student statistics
    $total_students = $pdo->query("SELECT COUNT(*) FROM students")->fetchColumn();
    $students_by_gender = $pdo->query("SELECT gender, COUNT(*) as count FROM students WHERE gender IS NOT NULL GROUP BY gender")->fetchAll(PDO::FETCH_KEY_PAIR);
    
    // Teacher statistics
    $total_teachers = $pdo->query("SELECT COUNT(*) FROM teachers")->fetchColumn();
    $teachers_by_dept = $pdo->query("SELECT department, COUNT(*) as count FROM teachers WHERE department IS NOT NULL GROUP BY department")->fetchAll();
    
    // Financial statistics
    $fee_stats = $pdo->query("
        SELECT 
            COUNT(*) as total_invoices,
            SUM(CASE WHEN status = 'Paid' THEN amount ELSE 0 END) as paid_amount,
            SUM(CASE WHEN status = 'Pending' THEN amount ELSE 0 END) as pending_amount,
            SUM(CASE WHEN status = 'Overdue' THEN amount ELSE 0 END) as overdue_amount
        FROM fee_messages
    ")->fetch();
    
    // Recent notices
    $recent_notices = $pdo->query("
        SELECT n.*, u.full_name as posted_by_name 
        FROM notices n 
        JOIN users u ON n.posted_by = u.id 
        ORDER BY n.created_at DESC 
        LIMIT 5
    ")->fetchAll();
    
    // Recent fee transactions
    $recent_fees = $pdo->query("
        SELECT fm.*, s.student_id, u.full_name as student_name 
        FROM fee_messages fm 
        JOIN students s ON fm.student_id = s.id 
        JOIN users u ON s.user_id = u.id 
        ORDER BY fm.sent_at DESC 
        LIMIT 5
    ")->fetchAll();
    
    // Student records summary
    $student_records = $pdo->query("
        SELECT 
            grade_level,
            COUNT(*) as student_count,
            AVG(YEAR(CURDATE()) - YEAR(date_of_birth)) as avg_age
        FROM students 
        WHERE grade_level IS NOT NULL 
        GROUP BY grade_level 
        ORDER BY grade_level
    ")->fetchAll();
    
    // System performance
    $system_stats = $pdo->query("
        SELECT 
            (SELECT COUNT(*) FROM notices) as total_notices,
            (SELECT COUNT(*) FROM attendance WHERE DATE(created_at) = CURDATE()) as today_attendance,
            (SELECT COUNT(*) FROM leave_requests WHERE status = 'Pending') as pending_leave_requests,
            (SELECT COUNT(*) FROM bus_requests WHERE status = 'Pending') as pending_bus_requests
    ")->fetch();
    
} catch(PDOException $e) {
    error_log("Dashboard error: " . $e->getMessage());
    $error = "Error loading dashboard statistics: " . $e->getMessage();
}

require_once '../includes/header.php';
?>

<div class="row">
    <!-- Welcome Card -->
    <div class="col-12 mb-4">
        <div class="card bg-gradient-primary ">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h3 class="card-title mb-1">Welcome, System Owner! 🎯</h3>
                        <p class="card-text opacity-75 mb-0">
                            Complete Management Control Panel - Admas Academy
                        </p>
                        <small class="opacity-75">
                            <i class="fas fa-calendar me-1"></i>
                            <span class="date-display"></span> | 
                            <i class="fas fa-clock me-1"></i>
                            <span class="clock-display"></span>
                        </small>
                    </div>
                    <div class="col-md-4 text-end">
                        <div class="row text-center">
                            <div class="col-4">
                                <h4 class="mb-0"><?php echo $total_users; ?></h4>
                                <small>Total Users</small>
                            </div>
                            <div class="col-4">
                                <h4 class="mb-0">ETB <?php echo number_format($fee_stats['paid_amount'] ?? 0, 0); ?></h4>
                                <small>Revenue</small>
                            </div>
                            <div class="col-4">
                                <h4 class="mb-0"><?php echo $system_stats['total_notices'] ?? 0; ?></h4>
                                <small>Notices</small>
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

<!-- (Removed) Advanced Search Section -->

<!-- Quick Stats Row -->
<div class="row">
    <!-- User Statistics -->
    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card border-left-primary shadow h-100 py-2">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col mr-2">
                        <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                            Total Users</div>
                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $total_users; ?></div>
                        <div class="mt-2">
                            <small class="text-success">
                                <i class="fas fa-user me-1"></i><?php echo $owner_count; ?> Owner
                            </small><br>
                            <small class="text-info">
                                <i class="fas fa-user-shield me-1"></i><?php echo $admin_count; ?> Admin
                            </small><br>
                            <small class="text-warning">
                                <i class="fas fa-chalkboard-teacher me-1"></i><?php echo $teacher_count; ?> Teachers
                            </small><br>
                            <small class="text-success">
                                <i class="fas fa-user-graduate me-1"></i><?php echo $student_count; ?> Students
                            </small>
                        </div>
                    </div>
                    <div class="col-auto">
                        <i class="fas fa-users fa-2x text-gray-300"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Financial Overview -->
    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card border-left-success shadow h-100 py-2">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col mr-2">
                        <div class="text-xs font-weight-bold text-success text-uppercase mb-1">
                            Financial Summary</div>
                        <div class="h5 mb-0 font-weight-bold text-gray-800">
                            ETB <?php echo number_format(($fee_stats['paid_amount'] ?? 0), 0); ?>
                        </div>
                        <div class="mt-2">
                            <small class="text-success">
                                <i class="fas fa-check-circle me-1"></i>
                                Paid: ETB <?php echo number_format(($fee_stats['paid_amount'] ?? 0), 0); ?>
                            </small><br>
                            <small class="text-warning">
                                <i class="fas fa-clock me-1"></i>
                                Pending: ETB <?php echo number_format(($fee_stats['pending_amount'] ?? 0), 0); ?>
                            </small><br>
                            <small class="text-danger">
                                <i class="fas fa-exclamation-triangle me-1"></i>
                                Overdue: ETB <?php echo number_format(($fee_stats['overdue_amount'] ?? 0), 0); ?>
                            </small>
                        </div>
                    </div>
                    <div class="col-auto">
                        <i class="fas fa-dollar-sign fa-2x text-gray-300"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Student Records -->
    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card border-left-info shadow h-100 py-2">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col mr-2">
                        <div class="text-xs font-weight-bold text-info text-uppercase mb-1">
                            Student Records</div>
                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $total_students; ?> Students</div>
                        <div class="mt-2">
                            <?php if (!empty($students_by_gender)): ?>
                                <small class="text-info">
                                    <i class="fas fa-male me-1"></i>
                                    Male: <?php echo $students_by_gender['Male'] ?? 0; ?>
                                </small><br>
                                <small class="text-info">
                                    <i class="fas fa-female me-1"></i>
                                    Female: <?php echo $students_by_gender['Female'] ?? 0; ?>
                                </small>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="col-auto">
                        <i class="fas fa-user-graduate fa-2x text-gray-300"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- System Health -->
    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card border-left-warning shadow h-100 py-2">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col mr-2">
                        <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">
                            System Health</div>
                        <div class="h5 mb-0 font-weight-bold text-gray-800">98% Uptime</div>
                        <div class="mt-2">
                            <small class="text-warning">
                                <i class="fas fa-bell me-1"></i>
                                <?php echo $system_stats['pending_leave_requests'] ?? 0; ?> Leave Requests
                            </small><br>
                            <small class="text-info">
                                <i class="fas fa-bus me-1"></i>
                                <?php echo $system_stats['pending_bus_requests'] ?? 0; ?> Bus Requests
                            </small><br>
                            <small class="text-success">
                                <i class="fas fa-clipboard-check me-1"></i>
                                <?php echo $system_stats['today_attendance'] ?? 0; ?> Today's Attendance
                            </small>
                        </div>
                    </div>
                    <div class="col-auto">
                        <i class="fas fa-heartbeat fa-2x text-gray-300"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Quick Actions and Forms Row -->
<div class="row">
    <!-- Post Notice Form -->
    <div class="col-lg-4 mb-4">
        <div class="card shadow">
            <div class="card-header bg-primary text-white py-3">
                <h6 class="mb-0">
                    <i class="fas fa-bullhorn me-2"></i>Post Notice
                </h6>
            </div>
            <div class="card-body">
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label">Title</label>
                        <input type="text" class="form-control" name="title" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Content</label>
                        <textarea class="form-control" name="content" rows="3" required></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Target Audience</label>
                        <select class="form-select" name="target_audience">
                            <option value="All">All Users</option>
                            <option value="Teachers">Teachers Only</option>
                            <option value="Students">Students Only</option>
                        </select>
                    </div>
                    <div class="mb-3 form-check">
                        <input type="checkbox" class="form-check-input" name="is_urgent">
                        <label class="form-check-label">Mark as Urgent</label>
                    </div>
                    <button type="submit" name="post_notice" class="btn btn-primary w-100">
                        <i class="fas fa-paper-plane me-1"></i>Post Notice
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Send Fee Message -->
    <div class="col-lg-4 mb-4">
        <div class="card shadow">
            <div class="card-header bg-success text-white py-3">
                <h6 class="mb-0">
                    <i class="fas fa-envelope me-2"></i>Send Fee Message
                </h6>
            </div>
            <div class="card-body">
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label">Student ID</label>
                        <input type="text" class="form-control" name="student_id" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Amount (ETB)</label>
                        <input type="number" class="form-control" name="amount" step="0.01" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Due Date</label>
                        <input type="date" class="form-control" name="due_date" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Message</label>
                        <textarea class="form-control" name="message" rows="2"></textarea>
                    </div>
                    <button type="submit" name="send_fee_message" class="btn btn-success w-100">
                        <i class="fas fa-paper-plane me-1"></i>Send Fee Message
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Add Holiday -->
    <div class="col-lg-4 mb-4">
        <div class="card shadow">
            <div class="card-header bg-warning text-dark py-3">
                <h6 class="mb-0">
                    <i class="fas fa-calendar-alt me-2"></i>Add Holiday
                </h6>
            </div>
            <div class="card-body">
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label">Holiday Name</label>
                        <input type="text" class="form-control" name="holiday_name" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Start Date</label>
                        <input type="date" class="form-control" name="start_date" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">End Date</label>
                        <input type="date" class="form-control" name="end_date" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea class="form-control" name="description" rows="2"></textarea>
                    </div>
                    <button type="submit" name="add_holiday" class="btn btn-warning w-100">
                        <i class="fas fa-calendar-plus me-1"></i>Add Holiday
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Recent Activity Row -->
<div class="row">
    <!-- Recent Notices -->
    <div class="col-lg-6 mb-4">
        <div class="card shadow">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="m-0 font-weight-bold text-primary">
                    <i class="fas fa-bullhorn me-2"></i>Recent Notices
                </h6>
                <a href="post_notice.php" class="btn btn-sm btn-outline-primary">View All</a>
            </div>
            <div class="card-body">
                <?php if (!empty($recent_notices)): ?>
                    <div class="list-group list-group-flush">
                        <?php foreach ($recent_notices as $notice): ?>
                            <div class="list-group-item px-0">
                                <div class="d-flex w-100 justify-content-between">
                                    <h6 class="mb-1"><?php echo htmlspecialchars($notice['title']); ?></h6>
                                    <small class="text-muted"><?php echo format_date($notice['created_at']); ?></small>
                                </div>
                                <p class="mb-1 text-muted small"><?php echo substr($notice['content'], 0, 100); ?>...</p>
                                <small class="text-primary">
                                    <i class="fas fa-user me-1"></i>
                                    <?php echo $notice['posted_by_name']; ?>
                                    <?php if ($notice['is_urgent']): ?>
                                        <span class="badge bg-danger ms-2">Urgent</span>
                                    <?php endif; ?>
                                </small>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="text-muted text-center py-3">No recent notices.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Recent Fee Transactions -->
    <div class="col-lg-6 mb-4">
        <div class="card shadow">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="m-0 font-weight-bold text-primary">
                    <i class="fas fa-money-bill-wave me-2"></i>Recent Fee Transactions
                </h6>
                <a href="fee_message.php" class="btn btn-sm btn-outline-primary">View All</a>
            </div>
            <div class="card-body">
                <?php if (!empty($recent_fees)): ?>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover">
                            <thead>
                                <tr>
                                    <th>Student</th>
                                    <th>Amount</th>
                                    <th>Due Date</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_fees as $fee): ?>
                                    <tr>
                                        <td>
                                            <small><?php echo htmlspecialchars($fee['student_name']); ?></small>
                                        </td>
                                        <td>
                                            <strong>ETB <?php echo number_format($fee['amount'], 2); ?></strong>
                                        </td>
                                        <td>
                                            <small><?php echo format_date($fee['due_date']); ?></small>
                                        </td>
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
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p class="text-muted text-center py-3">No recent fee transactions.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Student Records Overview -->
<div class="row">
    <div class="col-12">
        <div class="card shadow">
            <div class="card-header bg-white py-3">
                <h6 class="m-0 font-weight-bold text-primary">
                    <i class="fas fa-chart-bar me-2"></i>Student Records Overview
                </h6>
            </div>
            <div class="card-body">
                <?php if (!empty($student_records)): ?>
                    <div class="row">
                        <?php foreach ($student_records as $record): ?>
                            <div class="col-md-3 mb-3">
                                <div class="card border-0 bg-light">
                                    <div class="card-body text-center">
                                        <h6 class="card-title">Grade <?php echo $record['grade_level']; ?></h6>
                                        <div class="h3 text-primary mb-2">
                                            <?php echo $record['student_count']; ?>
                                        </div>
                                        <small class="text-muted">
                                            Students
                                        </small>
                                        <br>
                                        <small class="text-muted">
                                            Avg. Age: <?php echo round($record['avg_age']); ?> years
                                        </small>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="text-muted text-center py-3">No student records available.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
// Auto-refresh dashboard every 5 minutes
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
    const dateString = now.toLocaleDateString('en-US', {
        weekday: 'long',
        year: 'numeric',
        month: 'long',
        day: 'numeric'
    });
    
    document.querySelectorAll('.clock-display').forEach(element => {
        element.textContent = timeString;
    });
    
    document.querySelectorAll('.date-display').forEach(element => {
        element.textContent = dateString;
    });
}

setInterval(updateClock, 1000);
updateClock();

// (Removed) Advanced search scripts disabled on owner page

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
            alert('Please fill in all required fields.');
        }
    });
});
</script>

<?php require_once '../includes/footer.php'; ?>