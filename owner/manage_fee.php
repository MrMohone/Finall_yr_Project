<?php
require_once '../config.php';
require_once '../includes/auth_check.php';

// Ensure only owner can access
if (!has_role(['owner'])) {
    redirect('../index.php');
}

$page_title = "Fee Management - Admas Academy";

// Initialize variables
$error = '';
$success = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['send_fee_message'])) {
        $student_id = clean_input($_POST['student_id']);
        $amount = clean_input($_POST['amount']);
        $due_date = clean_input($_POST['due_date']);
        $message = clean_input($_POST['message']);
        $fee_type = clean_input($_POST['fee_type']);
        
        try {
            $stmt = $pdo->prepare("INSERT INTO fee_messages (student_id, amount, due_date, message, fee_type, sent_by) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$student_id, $amount, $due_date, $message, $fee_type, $_SESSION['user_id']]);
            $success = "Fee message sent successfully!";
        } catch(PDOException $e) {
            $error = "Error sending fee message: " . $e->getMessage();
        }
    }
    
    if (isset($_POST['update_fee_status'])) {
        $fee_id = clean_input($_POST['fee_id']);
        $status = clean_input($_POST['status']);
        $payment_date = $status === 'Paid' ? date('Y-m-d') : null;
        
        try {
            $stmt = $pdo->prepare("UPDATE fee_messages SET status = ?, paid_date = ? WHERE id = ?");
            $stmt->execute([$status, $payment_date, $fee_id]);
            $success = "Fee status updated successfully!";
        } catch(PDOException $e) {
            $error = "Error updating fee status: " . $e->getMessage();
        }
    }
    
    if (isset($_POST['send_bulk_fees'])) {
        $grade_level = clean_input($_POST['grade_level']);
        $amount = clean_input($_POST['amount']);
        $due_date = clean_input($_POST['due_date']);
        $message = clean_input($_POST['message']);
        $fee_type = clean_input($_POST['fee_type']);
        
        try {
            // Get all students in the selected grade level
            $student_stmt = $pdo->prepare("SELECT id FROM students WHERE grade_level = ?");
            $student_stmt->execute([$grade_level]);
            $students = $student_stmt->fetchAll();
            
            $count = 0;
            foreach ($students as $student) {
                $stmt = $pdo->prepare("INSERT INTO fee_messages (student_id, amount, due_date, message, fee_type, sent_by) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute([$student['id'], $amount, $due_date, $message, $fee_type, $_SESSION['user_id']]);
                $count++;
            }
            
            $success = "Bulk fee messages sent successfully to $count students!";
        } catch(PDOException $e) {
            $error = "Error sending bulk fee messages: " . $e->getMessage();
        }
    }
    
    if (isset($_POST['delete_fee'])) {
        $fee_id = clean_input($_POST['fee_id']);
        
        try {
            $stmt = $pdo->prepare("DELETE FROM fee_messages WHERE id = ?");
            $stmt->execute([$fee_id]);
            $success = "Fee record deleted successfully!";
        } catch(PDOException $e) {
            $error = "Error deleting fee record: " . $e->getMessage();
        }
    }
}

// Get filter parameters
$status_filter = $_GET['status'] ?? '';
$grade_filter = $_GET['grade'] ?? '';
$type_filter = $_GET['type'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';

// Build query for fetching fee records
$query = "SELECT fm.*, 
          s.student_id as student_code, s.grade_level,
          u.full_name as student_name, u.phone as parent_phone,
          sent_by_user.full_name as sent_by_name
          FROM fee_messages fm
          JOIN students s ON fm.student_id = s.id
          JOIN users u ON s.user_id = u.id
          LEFT JOIN users sent_by_user ON fm.sent_by = sent_by_user.id
          WHERE 1=1";

$params = [];

if (!empty($status_filter)) {
    $query .= " AND fm.status = ?";
    $params[] = $status_filter;
}

if (!empty($grade_filter)) {
    $query .= " AND s.grade_level = ?";
    $params[] = $grade_filter;
}

if (!empty($type_filter)) {
    $query .= " AND fm.fee_type = ?";
    $params[] = $type_filter;
}

if (!empty($date_from)) {
    $query .= " AND DATE(fm.due_date) >= ?";
    $params[] = $date_from;
}

if (!empty($date_to)) {
    $query .= " AND DATE(fm.due_date) <= ?";
    $params[] = $date_to;
}

$query .= " ORDER BY fm.due_date DESC, fm.sent_at DESC";

// Fetch fee records
try {
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $fee_records = $stmt->fetchAll();
} catch(PDOException $e) {
    $error = "Error fetching fee records: " . $e->getMessage();
    $fee_records = [];
}

// Get students for dropdown
try {
    $students = $pdo->query("
        SELECT s.id, s.student_id, u.full_name, s.grade_level 
        FROM students s 
        JOIN users u ON s.user_id = u.id 
        ORDER BY s.grade_level, u.full_name
    ")->fetchAll();
    
    $grade_levels = $pdo->query("SELECT DISTINCT grade_level FROM students ORDER BY grade_level")->fetchAll(PDO::FETCH_COLUMN);
} catch(PDOException $e) {
    $students = $grade_levels = [];
}

// Get fee statistics
try {
    // Overall statistics
    $total_fees = $pdo->query("SELECT COUNT(*) FROM fee_messages")->fetchColumn();
    $total_amount = $pdo->query("SELECT SUM(amount) FROM fee_messages")->fetchColumn();
    $paid_amount = $pdo->query("SELECT SUM(amount) FROM fee_messages WHERE status = 'Paid'")->fetchColumn();
    $pending_amount = $pdo->query("SELECT SUM(amount) FROM fee_messages WHERE status = 'Pending'")->fetchColumn();
    $overdue_amount = $pdo->query("SELECT SUM(amount) FROM fee_messages WHERE status = 'Overdue'")->fetchColumn();
    
    // Status counts
    $paid_count = $pdo->query("SELECT COUNT(*) FROM fee_messages WHERE status = 'Paid'")->fetchColumn();
    $pending_count = $pdo->query("SELECT COUNT(*) FROM fee_messages WHERE status = 'Pending'")->fetchColumn();
    $overdue_count = $pdo->query("SELECT COUNT(*) FROM fee_messages WHERE status = 'Overdue'")->fetchColumn();
    
    // Monthly revenue (last 6 months)
    $monthly_revenue = $pdo->query("
        SELECT 
            DATE_FORMAT(paid_date, '%Y-%m') as month,
            SUM(amount) as revenue
        FROM fee_messages 
        WHERE status = 'Paid' AND paid_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
        GROUP BY DATE_FORMAT(paid_date, '%Y-%m')
        ORDER BY month DESC
        LIMIT 6
    ")->fetchAll();
    
    // Grade-wise statistics
    $grade_stats = $pdo->query("
        SELECT 
            s.grade_level,
            COUNT(fm.id) as fee_count,
            SUM(fm.amount) as total_amount,
            SUM(CASE WHEN fm.status = 'Paid' THEN fm.amount ELSE 0 END) as paid_amount,
            SUM(CASE WHEN fm.status = 'Pending' THEN fm.amount ELSE 0 END) as pending_amount,
            SUM(CASE WHEN fm.status = 'Overdue' THEN fm.amount ELSE 0 END) as overdue_amount
        FROM fee_messages fm
        JOIN students s ON fm.student_id = s.id
        GROUP BY s.grade_level
        ORDER BY s.grade_level
    ")->fetchAll();
    
} catch(PDOException $e) {
    error_log("Fee statistics error: " . $e->getMessage());
    $total_fees = $total_amount = $paid_amount = $pending_amount = $overdue_amount = 0;
    $paid_count = $pending_count = $overdue_count = 0;
    $monthly_revenue = $grade_stats = [];
}

require_once '../includes/header.php';
?>

<style>
.fee-card {
    border: none;
    border-radius: 15px;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
    transition: all 0.3s ease;
    border-left: 4px solid transparent;
}

.fee-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
}

.stat-card {
    border: none;
    border-radius: 12px;
    transition: all 0.3s ease;
}

.stat-card:hover {
    transform: translateY(-3px);
}

.revenue-card {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border: none;
    border-radius: 15px;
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

.fee-record {
    border-left: 4px solid;
    border-radius: 8px;
    margin-bottom: 15px;
    transition: all 0.3s ease;
}

.fee-record:hover {
    transform: translateX(5px);
}

.fee-pending { border-left-color: #ffc107; background-color: #fffbf0; }
.fee-paid { border-left-color: #28a745; background-color: #f0fff4; }
.fee-overdue { border-left-color: #dc3545; background-color: #fff0f0; }

.amount-badge {
    font-size: 1.1rem;
    font-weight: 600;
    padding: 8px 15px;
    border-radius: 10px;
}

.status-badge {
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 0.75rem;
    font-weight: 600;
}

.progress-sm {
    height: 8px;
    border-radius: 10px;
}

.chart-container {
    background: white;
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 20px;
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

/* Animation for new records */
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
    .amount-badge {
        font-size: 0.9rem;
        padding: 6px 10px;
    }
    
    .stat-card {
        margin-bottom: 15px;
    }
}
</style>

<div class="row">
    <!-- Header Section -->
    <div class="col-12 mb-4">
        <div class="card bg-gradient-primary fee-card">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h3 class="card-title  mb-2">💰 Fee Management System</h3>
                        <p class="card-text  opacity-75 mb-0">
                            Manage student fees, track payments, and generate reports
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
                                    <h4 class="mb-0 "><?php echo $total_fees; ?></h4>
                                    <small class="">Invoices</small>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0 ">ETB <?php echo number_format($total_amount, 0); ?></h4>
                                    <small class="">Total</small>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0 ">ETB <?php echo number_format($paid_amount, 0); ?></h4>
                                    <small class="">Collected</small>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0 ">ETB <?php echo number_format($pending_amount + $overdue_amount, 0); ?></h4>
                                    <small class="">Pending</small>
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
        <div class="card stat-card border-left-success shadow h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-grow-1">
                        <h6 class="card-title text-muted mb-2">Paid Fees</h6>
                        <h3 class="mb-0 text-success"><?php echo $paid_count; ?></h3>
                        <small class="text-muted">ETB <?php echo number_format($paid_amount, 0); ?> collected</small>
                        <div class="progress progress-sm mt-2">
                            <div class="progress-bar bg-success" style="width: <?php echo $total_fees > 0 ? ($paid_count/$total_fees)*100 : 0; ?>%"></div>
                        </div>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-check-circle fa-2x text-success opacity-25"></i>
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
                        <h6 class="card-title text-muted mb-2">Pending Fees</h6>
                        <h3 class="mb-0 text-warning"><?php echo $pending_count; ?></h3>
                        <small class="text-muted">ETB <?php echo number_format($pending_amount, 0); ?> due</small>
                        <div class="progress progress-sm mt-2">
                            <div class="progress-bar bg-warning" style="width: <?php echo $total_fees > 0 ? ($pending_count/$total_fees)*100 : 0; ?>%"></div>
                        </div>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-clock fa-2x text-warning opacity-25"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card stat-card border-left-danger shadow h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-grow-1">
                        <h6 class="card-title text-muted mb-2">Overdue Fees</h6>
                        <h3 class="mb-0 text-danger"><?php echo $overdue_count; ?></h3>
                        <small class="text-muted">ETB <?php echo number_format($overdue_amount, 0); ?> overdue</small>
                        <div class="progress progress-sm mt-2">
                            <div class="progress-bar bg-danger" style="width: <?php echo $total_fees > 0 ? ($overdue_count/$total_fees)*100 : 0; ?>%"></div>
                        </div>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-exclamation-triangle fa-2x text-danger opacity-25"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card revenue-card shadow h-100">
            <div class="card-body">
                <div class="text-center">
                    <h6 class="card-title text-white mb-2">Collection Rate</h6>
                    <h2 class="text-white mb-2">
                        <?php echo $total_amount > 0 ? number_format(($paid_amount/$total_amount)*100, 1) : 0; ?>%
                    </h2>
                    <small class="text-white opacity-75">Overall Collection Efficiency</small>
                    <div class="mt-3">
                        <i class="fas fa-chart-line fa-2x text-white opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Revenue Chart -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card fee-card">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h6 class="mb-0"><i class="fas fa-chart-bar me-2 text-primary"></i>Monthly Revenue (Last 6 Months)</h6>
                <a href="reports.php" class="btn btn-sm btn-outline-primary">View Full Report</a>
            </div>
            <div class="card-body">
                <div class="chart-container">
                    <?php if (empty($monthly_revenue)): ?>
                        <div class="empty-state">
                            <i class="fas fa-chart-bar fa-3x text-muted mb-3"></i>
                            <p>No revenue data available</p>
                        </div>
                    <?php else: ?>
                        <div class="row">
                            <?php foreach ($monthly_revenue as $revenue): ?>
                                <div class="col-md-2 mb-3">
                                    <div class="text-center">
                                        <h6 class="text-primary"><?php echo date('M Y', strtotime($revenue['month'] . '-01')); ?></h6>
                                        <div class="amount-badge bg-primary text-white">
                                            ETB <?php echo number_format($revenue['revenue'] ?? 0, 0); ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Quick Actions -->
<div class="row mb-4">
    <div class="col-md-8">
        <div class="card filter-card">
            <div class="card-body">
                <h6 class="card-title text-white mb-3"><i class="fas fa-filter me-2"></i>Filter Fee Records</h6>
                <form method="GET" class="row g-2">
                    <div class="col-md-3">
                        <select class="form-select" name="status">
                            <option value="">All Status</option>
                            <option value="Pending" <?php echo $status_filter === 'Pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="Paid" <?php echo $status_filter === 'Paid' ? 'selected' : ''; ?>>Paid</option>
                            <option value="Overdue" <?php echo $status_filter === 'Overdue' ? 'selected' : ''; ?>>Overdue</option>
                        </select>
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
                        <select class="form-select" name="type">
                            <option value="">All Types</option>
                            <option value="Tuition" <?php echo $type_filter === 'Tuition' ? 'selected' : ''; ?>>Tuition</option>
                            <option value="Transport" <?php echo $type_filter === 'Transport' ? 'selected' : ''; ?>>Transport</option>
                            <option value="Exam" <?php echo $type_filter === 'Exam' ? 'selected' : ''; ?>>Exam</option>
                            <option value="Activity" <?php echo $type_filter === 'Activity' ? 'selected' : ''; ?>>Activity</option>
                            <option value="Other" <?php echo $type_filter === 'Other' ? 'selected' : ''; ?>>Other</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-light btn-sm w-100">
                                <i class="fas fa-search me-1"></i>Apply
                            </button>
                            <a href="manage_fee.php" class="btn btn-outline-light btn-sm">
                                <i class="fas fa-times me-1"></i>Clear
                            </a>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card bg-success text-white fee-card">
            <div class="card-body text-center">
                <h6 class="card-title mb-3">Quick Actions</h6>
                <div class="row g-2">
                    <div class="col-6">
                        <button class="btn btn-light w-100 btn-sm" data-bs-toggle="modal" data-bs-target="#sendFeeModal">
                            <i class="fas fa-paper-plane me-1"></i>Send Fee
                        </button>
                    </div>
                    <div class="col-6">
                        <button class="btn btn-light w-100 btn-sm" data-bs-toggle="modal" data-bs-target="#bulkFeeModal">
                            <i class="fas fa-users me-1"></i>Bulk Send
                        </button>
                    </div>
                    <div class="col-12 mt-2">
                        <a href="#" class="btn btn-outline-light w-100 btn-sm">
                            <i class="fas fa-download me-1"></i>Export Report
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Grade-wise Statistics -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card fee-card">
            <div class="card-header bg-white">
                <h6 class="mb-0"><i class="fas fa-chart-pie me-2 text-info"></i>Grade-wise Fee Statistics</h6>
            </div>
            <div class="card-body">
                <div class="row">
                    <?php if (empty($grade_stats)): ?>
                        <div class="col-12">
                            <div class="empty-state">
                                <i class="fas fa-chart-pie fa-3x text-muted mb-3"></i>
                                <p>No grade statistics available</p>
                            </div>
                        </div>
                    <?php else: ?>
                        <?php foreach ($grade_stats as $stat): ?>
                            <div class="col-md-4 mb-3">
                                <div class="card border-0 bg-light">
                                    <div class="card-body">
                                        <h6 class="card-title">Grade <?php echo $stat['grade_level']; ?></h6>
                                        <div class="row text-center">
                                            <div class="col-4">
                                                <small class="text-muted">Total</small>
                                                <div class="h6 text-primary">ETB <?php echo number_format($stat['total_amount'], 0); ?></div>
                                            </div>
                                            <div class="col-4">
                                                <small class="text-muted">Paid</small>
                                                <div class="h6 text-success">ETB <?php echo number_format($stat['paid_amount'], 0); ?></div>
                                            </div>
                                            <div class="col-4">
                                                <small class="text-muted">Pending</small>
                                                <div class="h6 text-warning">ETB <?php echo number_format($stat['pending_amount'] + $stat['overdue_amount'], 0); ?></div>
                                            </div>
                                        </div>
                                        <div class="progress progress-sm mt-2">
                                            <?php 
                                            $paid_percent = $stat['total_amount'] > 0 ? ($stat['paid_amount']/$stat['total_amount'])*100 : 0;
                                            $pending_percent = $stat['total_amount'] > 0 ? ($stat['pending_amount']/$stat['total_amount'])*100 : 0;
                                            $overdue_percent = $stat['total_amount'] > 0 ? ($stat['overdue_amount']/$stat['total_amount'])*100 : 0;
                                            ?>
                                            <div class="progress-bar bg-success" style="width: <?php echo $paid_percent; ?>%"></div>
                                            <div class="progress-bar bg-warning" style="width: <?php echo $pending_percent; ?>%"></div>
                                            <div class="progress-bar bg-danger" style="width: <?php echo $overdue_percent; ?>%"></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Fee Records -->
<div class="row">
    <div class="col-12">
        <div class="card fee-card">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h6 class="mb-0">
                    <i class="fas fa-list me-2 text-primary"></i>Fee Records
                    <span class="badge bg-primary ms-2"><?php echo count($fee_records); ?> records</span>
                </h6>
                <div class="d-flex gap-2">
                    <input type="text" class="form-control form-control-sm" placeholder="Search records..." id="searchRecords" style="width: 200px;">
                    <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#sendFeeModal">
                        <i class="fas fa-plus me-1"></i>New Fee
                    </button>
                </div>
            </div>
            <div class="card-body">
                <?php if (empty($fee_records)): ?>
                    <div class="empty-state">
                        <i class="fas fa-receipt fa-3x text-muted mb-3"></i>
                        <p>No fee records found</p>
                        <button class="btn btn-primary mt-2" data-bs-toggle="modal" data-bs-target="#sendFeeModal">
                            <i class="fas fa-plus me-2"></i>Create First Fee Record
                        </button>
                    </div>
                <?php else: ?>
                    <div class="row" id="feeRecordsContainer">
                        <?php foreach ($fee_records as $record): 
                            $status_class = 'fee-' . strtolower($record['status']);
                            $status_color = $record['status'] === 'Paid' ? 'success' : ($record['status'] === 'Pending' ? 'warning' : 'danger');
                        ?>
                            <div class="col-lg-6 mb-3 fade-in-up">
                                <div class="card <?php echo $status_class; ?> fee-record">
                                    <div class="card-body p-3">
                                        <div class="d-flex justify-content-between align-items-start mb-2">
                                            <div>
                                                <h6 class="card-title mb-1"><?php echo htmlspecialchars($record['student_name']); ?></h6>
                                                <p class="mb-1 text-muted small">
                                                    <i class="fas fa-id-card me-1"></i><?php echo $record['student_code']; ?>
                                                    • <i class="fas fa-graduation-cap me-1"></i><?php echo $record['grade_level']; ?>
                                                    <?php if ($record['fee_type']): ?>
                                                        • <i class="fas fa-tag me-1"></i><?php echo $record['fee_type']; ?>
                                                    <?php endif; ?>
                                                </p>
                                            </div>
                                            <span class="status-badge bg-<?php echo $status_color; ?>">
                                                <?php echo $record['status']; ?>
                                            </span>
                                        </div>
                                        
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <div class="amount-badge bg-<?php echo $status_color; ?> text-white">
                                                ETB <?php echo number_format($record['amount'], 2); ?>
                                            </div>
                                            <small class="text-muted">
                                                Due: <?php echo format_date($record['due_date']); ?>
                                            </small>
                                        </div>
                                        
                                        <?php if ($record['message']): ?>
                                            <p class="mb-2 small text-muted"><?php echo htmlspecialchars($record['message']); ?></p>
                                        <?php endif; ?>
                                        
                                        <div class="d-flex justify-content-between align-items-center">
                                            <small class="text-muted">
                                                Sent by: <?php echo $record['sent_by_name']; ?>
                                                on <?php echo format_date($record['sent_at']); ?>
                                            </small>
                                            
                                            <div class="action-buttons">
                                                <?php if ($record['status'] !== 'Paid'): ?>
                                                    <button class="btn btn-sm btn-outline-success" 
                                                            data-bs-toggle="modal" 
                                                            data-bs-target="#updateStatusModal"
                                                            data-fee-id="<?php echo $record['id']; ?>"
                                                            data-student-name="<?php echo htmlspecialchars($record['student_name']); ?>"
                                                            data-amount="<?php echo $record['amount']; ?>"
                                                            onclick="updateStatus(this)">
                                                        <i class="fas fa-check"></i>
                                                    </button>
                                                <?php endif; ?>
                                                <button class="btn btn-sm btn-outline-danger" 
                                                        data-bs-toggle="modal" 
                                                        data-bs-target="#deleteFeeModal"
                                                        data-fee-id="<?php echo $record['id']; ?>"
                                                        data-student-name="<?php echo htmlspecialchars($record['student_name']); ?>"
                                                        data-amount="<?php echo $record['amount']; ?>"
                                                        onclick="deleteFee(this)">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Send Fee Modal -->
<div class="modal fade" id="sendFeeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-paper-plane me-2"></i>Send Fee Message
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Student *</label>
                                <select class="form-select" name="student_id" required>
                                    <option value="">Select Student</option>
                                    <?php foreach($students as $student): ?>
                                        <option value="<?php echo $student['id']; ?>">
                                            <?php echo htmlspecialchars($student['full_name']); ?> (<?php echo $student['student_id']; ?> - <?php echo $student['grade_level']; ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Fee Type *</label>
                                <select class="form-select" name="fee_type" required>
                                    <option value="">Select Fee Type</option>
                                    <option value="Tuition">Tuition Fee</option>
                                    <option value="Transport">Transport Fee</option>
                                    <option value="Exam">Exam Fee</option>
                                    <option value="Activity">Activity Fee</option>
                                    <option value="Other">Other</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Amount (ETB) *</label>
                                <input type="number" class="form-control" name="amount" step="0.01" min="0" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Due Date *</label>
                                <input type="date" class="form-control" name="due_date" required>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Message</label>
                        <textarea class="form-control" name="message" rows="3" placeholder="Optional message to the parent..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="send_fee_message" class="btn btn-primary">Send Fee Message</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Bulk Fee Modal -->
<div class="modal fade" id="bulkFeeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-users me-2"></i>Send Bulk Fee Messages
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Grade Level *</label>
                        <select class="form-select" name="grade_level" required>
                            <option value="">Select Grade Level</option>
                            <?php foreach($grade_levels as $grade): ?>
                                <option value="<?php echo $grade; ?>"><?php echo $grade; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Fee Type *</label>
                        <select class="form-select" name="fee_type" required>
                            <option value="">Select Fee Type</option>
                            <option value="Tuition">Tuition Fee</option>
                            <option value="Transport">Transport Fee</option>
                            <option value="Exam">Exam Fee</option>
                            <option value="Activity">Activity Fee</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Amount (ETB) *</label>
                                <input type="number" class="form-control" name="amount" step="0.01" min="0" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Due Date *</label>
                                <input type="date" class="form-control" name="due_date" required>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Message</label>
                        <textarea class="form-control" name="message" rows="2" placeholder="Optional message to parents..."></textarea>
                    </div>
                    
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        This will send fee messages to all students in the selected grade level.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="send_bulk_fees" class="btn btn-success">Send Bulk Messages</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Update Status Modal -->
<div class="modal fade" id="updateStatusModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" id="update_fee_id" name="fee_id">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-check me-2"></i>Update Fee Status
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Update fee status for: <strong id="update_student_name"></strong></p>
                    <p>Amount: <strong>ETB <span id="update_amount"></span></strong></p>
                    
                    <div class="mb-3">
                        <label class="form-label">Status *</label>
                        <select class="form-select" name="status" required>
                            <option value="Pending">Pending</option>
                            <option value="Paid">Paid</option>
                            <option value="Overdue">Overdue</option>
                        </select>
                    </div>
                    
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        Changing status to "Paid" will automatically set the payment date to today.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="update_fee_status" class="btn btn-success">Update Status</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Delete Fee Modal -->
<div class="modal fade" id="deleteFeeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" id="delete_fee_id" name="fee_id">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-trash me-2"></i>Delete Fee Record
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to delete this fee record?</p>
                    <div class="alert alert-warning">
                        <p class="mb-1"><strong>Student:</strong> <span id="delete_student_name"></span></p>
                        <p class="mb-0"><strong>Amount:</strong> ETB <span id="delete_amount"></span></p>
                    </div>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        This action cannot be undone.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="delete_fee" class="btn btn-danger">Delete Record</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Enhanced Fee Management Functionality
document.addEventListener('DOMContentLoaded', function() {
    // Auto-refresh every 5 minutes
    setTimeout(() => {
        window.location.reload();
    }, 300000);

    // Search functionality
    const searchInput = document.getElementById('searchRecords');
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase();
            const records = document.querySelectorAll('#feeRecordsContainer .col-lg-6');
            
            records.forEach(record => {
                const text = record.textContent.toLowerCase();
                record.style.display = text.includes(searchTerm) ? '' : 'none';
            });
        });
    }

    // Add animation to fee records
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

    // Observe all fee records
    document.querySelectorAll('.fee-record').forEach(record => {
        record.style.opacity = '0';
        record.style.transform = 'translateY(20px)';
        record.style.transition = 'all 0.6s ease';
        observer.observe(record);
    });

    // Auto-submit filters on change
    document.querySelectorAll('select[name="status"], select[name="grade"], select[name="type"]').forEach(select => {
        select.addEventListener('change', function() {
            this.form.submit();
        });
    });

    // Set default due date to 30 days from now
    const dueDateInput = document.querySelector('input[name="due_date"]');
    if (dueDateInput && !dueDateInput.value) {
        const futureDate = new Date();
        futureDate.setDate(futureDate.getDate() + 30);
        dueDateInput.value = futureDate.toISOString().split('T')[0];
    }
});

// Update status function
function updateStatus(button) {
    const feeId = button.getAttribute('data-fee-id');
    const studentName = button.getAttribute('data-student-name');
    const amount = button.getAttribute('data-amount');

    document.getElementById('update_fee_id').value = feeId;
    document.getElementById('update_student_name').textContent = studentName;
    document.getElementById('update_amount').textContent = amount;
}

// Delete fee function
function deleteFee(button) {
    const feeId = button.getAttribute('data-fee-id');
    const studentName = button.getAttribute('data-student-name');
    const amount = button.getAttribute('data-amount');

    document.getElementById('delete_fee_id').value = feeId;
    document.getElementById('delete_student_name').textContent = studentName;
    document.getElementById('delete_amount').textContent = amount;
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

// Auto-calculate collection rate
function calculateCollectionRate() {
    const total = <?php echo $total_amount; ?>;
    const paid = <?php echo $paid_amount; ?>;
    return total > 0 ? (paid / total * 100).toFixed(1) : 0;
}
</script>

<?php require_once '../includes/footer.php'; ?>