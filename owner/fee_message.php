<?php
require_once '../config.php';
require_once '../includes/auth_check.php';

// Ensure only owner can access
if (!has_role(['owner'])) {
    redirect('../index.php');
}

$page_title = "Fee Messages - Admas Academy";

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
        $is_urgent = isset($_POST['is_urgent']) ? 1 : 0;
        
        try {
            $stmt = $pdo->prepare("INSERT INTO fee_messages (student_id, amount, due_date, message, fee_type, is_urgent, sent_by) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$student_id, $amount, $due_date, $message, $fee_type, $is_urgent, $_SESSION['user_id']]);
            $success = "Fee message sent successfully!";
        } catch(PDOException $e) {
            $error = "Error sending fee message: " . $e->getMessage();
        }
    }
    
    if (isset($_POST['send_bulk_fees'])) {
        $grade_level = clean_input($_POST['grade_level']);
        $amount = clean_input($_POST['amount']);
        $due_date = clean_input($_POST['due_date']);
        $message = clean_input($_POST['message']);
        $fee_type = clean_input($_POST['fee_type']);
        $is_urgent = isset($_POST['is_urgent']) ? 1 : 0;
        
        try {
            // Get all students in the selected grade level
            $student_stmt = $pdo->prepare("SELECT id FROM students WHERE grade_level = ?");
            $student_stmt->execute([$grade_level]);
            $students = $student_stmt->fetchAll();
            
            $count = 0;
            foreach ($students as $student) {
                $stmt = $pdo->prepare("INSERT INTO fee_messages (student_id, amount, due_date, message, fee_type, is_urgent, sent_by) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$student['id'], $amount, $due_date, $message, $fee_type, $is_urgent, $_SESSION['user_id']]);
                $count++;
            }
            
            $success = "Bulk fee messages sent successfully to $count students!";
        } catch(PDOException $e) {
            $error = "Error sending bulk fee messages: " . $e->getMessage();
        }
    }
    
    if (isset($_POST['update_fee_status'])) {
        $fee_id = clean_input($_POST['fee_id']);
        $status = clean_input($_POST['status']);
        
        try {
            $stmt = $pdo->prepare("UPDATE fee_messages SET status = ? WHERE id = ?");
            $stmt->execute([$status, $fee_id]);
            $success = "Fee status updated successfully!";
        } catch(PDOException $e) {
            $error = "Error updating fee status: " . $e->getMessage();
        }
    }
    
    if (isset($_POST['resend_fee_message'])) {
        $fee_id = clean_input($_POST['fee_id']);
        
        try {
            // Get the original fee message
            $stmt = $pdo->prepare("SELECT * FROM fee_messages WHERE id = ?");
            $stmt->execute([$fee_id]);
            $original_fee = $stmt->fetch();
            
            if ($original_fee) {
                // Create a new fee message with updated sent date
                $resend_stmt = $pdo->prepare("INSERT INTO fee_messages (student_id, amount, due_date, message, fee_type, is_urgent, sent_by) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $resend_stmt->execute([
                    $original_fee['student_id'],
                    $original_fee['amount'],
                    $original_fee['due_date'],
                    $original_fee['message'] . " [Resent on " . date('Y-m-d') . "]",
                    $original_fee['fee_type'],
                    $original_fee['is_urgent'],
                    $_SESSION['user_id']
                ]);
                $success = "Fee message resent successfully!";
            }
        } catch(PDOException $e) {
            $error = "Error resending fee message: " . $e->getMessage();
        }
    }
}

// Get filter parameters
$status_filter = $_GET['status'] ?? '';
$grade_filter = $_GET['grade'] ?? '';
$type_filter = $_GET['type'] ?? '';
$urgency_filter = $_GET['urgency'] ?? '';

// Build query for fetching fee messages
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

if (!empty($urgency_filter)) {
    if ($urgency_filter === 'urgent') {
        $query .= " AND fm.is_urgent = 1";
    } elseif ($urgency_filter === 'normal') {
        $query .= " AND fm.is_urgent = 0";
    }
}

$query .= " ORDER BY fm.sent_at DESC, fm.is_urgent DESC";

// Fetch fee messages
try {
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $fee_messages = $stmt->fetchAll();
} catch(PDOException $e) {
    $error = "Error fetching fee messages: " . $e->getMessage();
    $fee_messages = [];
}

// Get students and grade levels for dropdowns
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

// Get message statistics
try {
    $total_messages = $pdo->query("SELECT COUNT(*) FROM fee_messages")->fetchColumn();
    $urgent_messages = $pdo->query("SELECT COUNT(*) FROM fee_messages WHERE is_urgent = 1")->fetchColumn();
    $pending_messages = $pdo->query("SELECT COUNT(*) FROM fee_messages WHERE status = 'Pending'")->fetchColumn();
    $paid_messages = $pdo->query("SELECT COUNT(*) FROM fee_messages WHERE status = 'Paid'")->fetchColumn();
    
    // Recent activity
    $recent_messages = $pdo->query("
        SELECT fm.*, u.full_name as student_name, s.grade_level
        FROM fee_messages fm
        JOIN students s ON fm.student_id = s.id
        JOIN users u ON s.user_id = u.id
        ORDER BY fm.sent_at DESC
        LIMIT 5
    ")->fetchAll();
    
    // Fee type distribution
    $fee_types = $pdo->query("
        SELECT fee_type, COUNT(*) as count, SUM(amount) as total_amount
        FROM fee_messages 
        GROUP BY fee_type 
        ORDER BY count DESC
    ")->fetchAll();
    
} catch(PDOException $e) {
    $total_messages = $urgent_messages = $pending_messages = $paid_messages = 0;
    $recent_messages = $fee_types = [];
}

require_once '../includes/header.php';
?>

<style>
.fee-message-card {
    border: none;
    border-radius: 15px;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
    transition: all 0.3s ease;
    border-left: 4px solid transparent;
}

.fee-message-card:hover {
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

.quick-action-card {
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

.message-item {
    border-left: 4px solid;
    border-radius: 10px;
    margin-bottom: 20px;
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
}

.message-item:hover {
    transform: translateX(5px);
}

.message-pending { border-left-color: #ffc107; background: linear-gradient(135deg, #fffbf0 0%, #fff3cd 100%); }
.message-paid { border-left-color: #28a745; background: linear-gradient(135deg, #f0fff4 0%, #d4edda 100%); }
.message-overdue { border-left-color: #dc3545; background: linear-gradient(135deg, #fff0f0 0%, #f8d7da 100%); }
.message-urgent { border-left-color: #dc3545; background: linear-gradient(135deg, #ffe6e6 0%, #ffcccc 100%); }

.urgent-badge {
    background: linear-gradient(135deg, #ff6b6b 0%, #ee5a24 100%);
    color: white;
    animation: pulse 2s infinite;
}

@keyframes pulse {
    0% { transform: scale(1); }
    50% { transform: scale(1.05); }
    100% { transform: scale(1); }
}

.amount-display {
    font-size: 1.4rem;
    font-weight: 700;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
}

.status-badge {
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 0.75rem;
    font-weight: 600;
}

.type-badge {
    background: #e9ecef;
    color: #495057;
    border-radius: 6px;
    padding: 4px 8px;
    font-size: 0.7rem;
}

.action-buttons .btn {
    padding: 0.25rem 0.5rem;
    font-size: 0.75rem;
    margin: 2px;
}

.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #6c757d;
}

.message-content {
    border-left: 3px solid #e9ecef;
    padding-left: 15px;
    margin: 10px 0;
}

/* Animation for new messages */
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
    .amount-display {
        font-size: 1.1rem;
    }
    
    .stat-card {
        margin-bottom: 15px;
    }
    
    .action-buttons {
        text-align: center;
        margin-top: 10px;
    }
}

.fee-type-card {
    border: none;
    border-radius: 10px;
    padding: 15px;
    margin-bottom: 10px;
    transition: all 0.3s ease;
}

.fee-type-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
}
</style>

<div class="row">
    <!-- Header Section -->
    <div class="col-12 mb-4">
        <div class="card bg-gradient-primary fee-message-card">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h3 class="card-title text-white mb-2">💸 Fee Message Center</h3>
                        <p class="card-text text-white opacity-75 mb-0">
                            Send and manage fee notifications to students and parents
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
                                    <h4 class="mb-0 text-white"><?php echo $total_messages; ?></h4>
                                    <small class="text-white">Total</small>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0 text-white"><?php echo $urgent_messages; ?></h4>
                                    <small class="text-white">Urgent</small>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0 text-white"><?php echo $pending_messages; ?></h4>
                                    <small class="text-white">Pending</small>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0 text-white"><?php echo $paid_messages; ?></h4>
                                    <small class="text-white">Paid</small>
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
                        <h6 class="card-title text-muted mb-2">Total Messages</h6>
                        <h3 class="mb-0 text-primary"><?php echo $total_messages; ?></h3>
                        <small class="text-muted">All fee messages sent</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-envelope fa-2x text-primary opacity-25"></i>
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
                        <h6 class="card-title text-muted mb-2">Urgent Messages</h6>
                        <h3 class="mb-0 text-danger"><?php echo $urgent_messages; ?></h3>
                        <small class="text-muted">Require immediate attention</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-exclamation-circle fa-2x text-danger opacity-25"></i>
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
                        <h6 class="card-title text-muted mb-2">Pending Payments</h6>
                        <h3 class="mb-0 text-warning"><?php echo $pending_messages; ?></h3>
                        <small class="text-muted">Awaiting payment</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-clock fa-2x text-warning opacity-25"></i>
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
                        <h6 class="card-title text-muted mb-2">Paid Messages</h6>
                        <h3 class="mb-0 text-success"><?php echo $paid_messages; ?></h3>
                        <small class="text-muted">Successfully processed</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-check-circle fa-2x text-success opacity-25"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Quick Actions & Recent Activity -->
<div class="row mb-4">
    <!-- Quick Actions -->
    <div class="col-lg-4 mb-4">
        <div class="card quick-action-card">
            <div class="card-body">
                <h6 class="card-title text-white mb-3"><i class="fas fa-bolt me-2"></i>Quick Actions</h6>
                
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <button class="btn btn-light w-100 mb-2" data-bs-toggle="modal" data-bs-target="#sendFeeModal">
                            <i class="fas fa-paper-plane me-1"></i>Send Fee
                        </button>
                    </div>
                    <div class="col-6">
                        <button class="btn btn-light w-100 mb-2" data-bs-toggle="modal" data-bs-target="#bulkFeeModal">
                            <i class="fas fa-users me-1"></i>Bulk Send
                        </button>
                    </div>
                </div>
                
                <div class="mt-3 pt-3 border-top border-white border-opacity-25">
                    <h6 class="text-white mb-2">Fee Type Distribution</h6>
                    <?php if (empty($fee_types)): ?>
                        <p class="text-white opacity-75 small">No fee types available</p>
                    <?php else: ?>
                        <?php foreach ($fee_types as $type): ?>
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="text-white small"><?php echo $type['fee_type']; ?></span>
                                <span class="badge bg-light text-dark"><?php echo $type['count']; ?></span>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Recent Activity -->
    <div class="col-lg-8 mb-4">
        <div class="card fee-message-card h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h6 class="mb-0"><i class="fas fa-history me-2 text-info"></i>Recent Fee Messages</h6>
                <a href="manage_fee.php" class="btn btn-sm btn-outline-primary">View All</a>
            </div>
            <div class="card-body">
                <?php if (empty($recent_messages)): ?>
                    <div class="empty-state">
                        <i class="fas fa-envelope-open fa-3x text-muted mb-3"></i>
                        <p>No recent fee messages</p>
                        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#sendFeeModal">
                            <i class="fas fa-plus me-1"></i>Send First Message
                        </button>
                    </div>
                <?php else: ?>
                    <div class="activity-timeline">
                        <?php foreach ($recent_messages as $message): 
                            $status_color = $message['status'] === 'Paid' ? 'success' : ($message['status'] === 'Pending' ? 'warning' : 'danger');
                        ?>
                            <div class="d-flex align-items-center mb-3 p-2 border rounded">
                                <div class="flex-shrink-0">
                                    <div class="bg-<?php echo $status_color; ?> text-white rounded-circle d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;">
                                        <i class="fas fa-<?php echo $message['is_urgent'] ? 'exclamation' : 'dollar-sign'; ?>"></i>
                                    </div>
                                </div>
                                <div class="flex-grow-1 ms-3">
                                    <h6 class="mb-1"><?php echo htmlspecialchars($message['student_name']); ?></h6>
                                    <p class="mb-1 small text-muted">
                                        ETB <?php echo number_format($message['amount'], 2); ?> • 
                                        Due: <?php echo format_date($message['due_date']); ?>
                                        <?php if ($message['is_urgent']): ?>
                                            <span class="badge urgent-badge ms-1">Urgent</span>
                                        <?php endif; ?>
                                    </p>
                                    <small class="text-muted">
                                        <?php echo format_date($message['sent_at']); ?> • 
                                        <span class="badge bg-<?php echo $status_color; ?>"><?php echo $message['status']; ?></span>
                                    </small>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Filters and Messages -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card filter-card">
            <div class="card-body">
                <h6 class="card-title text-white mb-3"><i class="fas fa-filter me-2"></i>Filter Messages</h6>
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
                            <a href="fee_message.php" class="btn btn-outline-light btn-sm">
                                <i class="fas fa-times me-1"></i>Clear
                            </a>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Fee Messages List -->
<div class="row">
    <div class="col-12">
        <div class="card fee-message-card">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h6 class="mb-0">
                    <i class="fas fa-list me-2 text-primary"></i>Fee Messages
                    <span class="badge bg-primary ms-2"><?php echo count($fee_messages); ?> messages</span>
                </h6>
                <div class="d-flex gap-2">
                    <input type="text" class="form-control form-control-sm" placeholder="Search messages..." id="searchMessages" style="width: 200px;">
                    <select class="form-select form-select-sm" id="urgencyFilter" style="width: 150px;">
                        <option value="">All Urgency</option>
                        <option value="urgent">Urgent Only</option>
                        <option value="normal">Normal Only</option>
                    </select>
                </div>
            </div>
            <div class="card-body">
                <?php if (empty($fee_messages)): ?>
                    <div class="empty-state">
                        <i class="fas fa-envelope fa-3x text-muted mb-3"></i>
                        <p>No fee messages found</p>
                        <button class="btn btn-primary mt-2" data-bs-toggle="modal" data-bs-target="#sendFeeModal">
                            <i class="fas fa-plus me-2"></i>Send First Message
                        </button>
                    </div>
                <?php else: ?>
                    <div id="messagesContainer">
                        <?php foreach ($fee_messages as $message): 
                            $status_class = 'message-' . strtolower($message['status']);
                            $status_color = $message['status'] === 'Paid' ? 'success' : ($message['status'] === 'Pending' ? 'warning' : 'danger');
                            if ($message['is_urgent']) {
                                $status_class = 'message-urgent';
                            }
                        ?>
                            <div class="message-item <?php echo $status_class; ?> fade-in-up" data-urgent="<?php echo $message['is_urgent'] ? 'urgent' : 'normal'; ?>">
                                <div class="p-4">
                                    <div class="d-flex justify-content-between align-items-start mb-3">
                                        <div>
                                            <h5 class="mb-1"><?php echo htmlspecialchars($message['student_name']); ?></h5>
                                            <p class="mb-1 text-muted">
                                                <i class="fas fa-id-card me-1"></i><?php echo $message['student_code']; ?>
                                                • <i class="fas fa-graduation-cap me-1"></i><?php echo $message['grade_level']; ?>
                                                • <span class="type-badge"><?php echo $message['fee_type']; ?></span>
                                            </p>
                                        </div>
                                        <div class="text-end">
                                            <div class="amount-display mb-1">
                                                ETB <?php echo number_format($message['amount'], 2); ?>
                                            </div>
                                            <div>
                                                <span class="status-badge bg-<?php echo $status_color; ?>">
                                                    <?php echo $message['status']; ?>
                                                </span>
                                                <?php if ($message['is_urgent']): ?>
                                                    <span class="badge urgent-badge ms-1">Urgent</span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="row mb-3">
                                        <div class="col-md-6">
                                            <small class="text-muted">
                                                <i class="fas fa-calendar me-1"></i>
                                                Due: <?php echo format_date($message['due_date']); ?>
                                            </small>
                                        </div>
                                        <div class="col-md-6 text-md-end">
                                            <small class="text-muted">
                                                <i class="fas fa-user me-1"></i>
                                                Sent by: <?php echo $message['sent_by_name']; ?>
                                                on <?php echo format_date($message['sent_at']); ?>
                                            </small>
                                        </div>
                                    </div>
                                    
                                    <?php if ($message['message']): ?>
                                        <div class="message-content">
                                            <p class="mb-0 text-muted"><?php echo htmlspecialchars($message['message']); ?></p>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <div class="d-flex justify-content-between align-items-center mt-3">
                                        <small class="text-muted">
                                            Parent Contact: <?php echo $message['parent_phone']; ?>
                                        </small>
                                        
                                        <div class="action-buttons">
                                            <?php if ($message['status'] !== 'Paid'): ?>
                                                <button class="btn btn-sm btn-outline-success" 
                                                        data-bs-toggle="modal" 
                                                        data-bs-target="#updateStatusModal"
                                                        data-fee-id="<?php echo $message['id']; ?>"
                                                        data-student-name="<?php echo htmlspecialchars($message['student_name']); ?>"
                                                        data-amount="<?php echo $message['amount']; ?>"
                                                        onclick="updateStatus(this)">
                                                    <i class="fas fa-check me-1"></i>Mark Paid
                                                </button>
                                                
                                                <button class="btn btn-sm btn-outline-warning" 
                                                        data-bs-toggle="modal" 
                                                        data-bs-target="#resendModal"
                                                        data-fee-id="<?php echo $message['id']; ?>"
                                                        data-student-name="<?php echo htmlspecialchars($message['student_name']); ?>"
                                                        onclick="resendMessage(this)">
                                                    <i class="fas fa-redo me-1"></i>Resend
                                                </button>
                                            <?php endif; ?>
                                            
                                            <button class="btn btn-sm btn-outline-info" 
                                                    onclick="viewMessage(<?php echo $message['id']; ?>)">
                                                <i class="fas fa-eye me-1"></i>View
                                            </button>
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
                        <label class="form-label">Message to Parent</label>
                        <textarea class="form-control" name="message" rows="3" placeholder="Enter a message to the parent (optional)..."></textarea>
                    </div>
                    
                    <div class="mb-3">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="is_urgent" id="is_urgent">
                            <label class="form-check-label" for="is_urgent">
                                <i class="fas fa-exclamation-triangle me-1 text-danger"></i>
                                Mark as Urgent
                            </label>
                        </div>
                        <small class="form-text text-muted">Urgent messages will be highlighted and may trigger additional notifications.</small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="send_fee_message" class="btn btn-primary">Send Message</button>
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
                        <label class="form-label">Message to Parents</label>
                        <textarea class="form-control" name="message" rows="2" placeholder="Enter a message to parents (optional)..."></textarea>
                    </div>
                    
                    <div class="mb-3">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="is_urgent" id="bulk_is_urgent">
                            <label class="form-check-label" for="bulk_is_urgent">
                                <i class="fas fa-exclamation-triangle me-1 text-danger"></i>
                                Mark as Urgent
                            </label>
                        </div>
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
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="update_fee_status" class="btn btn-success">Update Status</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Resend Modal -->
<div class="modal fade" id="resendModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" id="resend_fee_id" name="fee_id">
                <div class="modal-header bg-warning text-dark">
                    <h5 class="modal-title">
                        <i class="fas fa-redo me-2"></i>Resend Fee Message
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Resend fee message to: <strong id="resend_student_name"></strong></p>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        This will create a new fee message with the same details and today's date.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="resend_fee_message" class="btn btn-warning">Resend Message</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Enhanced Fee Message Functionality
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

    // Search functionality
    const searchInput = document.getElementById('searchMessages');
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase();
            const messages = document.querySelectorAll('#messagesContainer .message-item');
            
            messages.forEach(message => {
                const text = message.textContent.toLowerCase();
                message.style.display = text.includes(searchTerm) ? '' : 'none';
            });
        });
    }

    // Urgency filter
    const urgencyFilter = document.getElementById('urgencyFilter');
    if (urgencyFilter) {
        urgencyFilter.addEventListener('change', function() {
            const filterValue = this.value;
            const messages = document.querySelectorAll('#messagesContainer .message-item');
            
            messages.forEach(message => {
                const isUrgent = message.getAttribute('data-urgent');
                if (filterValue === '' || isUrgent === filterValue) {
                    message.style.display = '';
                } else {
                    message.style.display = 'none';
                }
            });
        });
    }

    // Add animation to messages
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

    // Observe all messages
    document.querySelectorAll('.message-item').forEach(message => {
        message.style.opacity = '0';
        message.style.transform = 'translateY(20px)';
        message.style.transition = 'all 0.6s ease';
        observer.observe(message);
    });

    // Auto-submit filters on change
    document.querySelectorAll('select[name="status"], select[name="grade"], select[name="type"]').forEach(select => {
        select.addEventListener('change', function() {
            this.form.submit();
        });
    });

    // Set default due date to 30 days from now
    const dueDateInputs = document.querySelectorAll('input[name="due_date"]');
    dueDateInputs.forEach(input => {
        if (!input.value) {
            const futureDate = new Date();
            futureDate.setDate(futureDate.getDate() + 30);
            input.value = futureDate.toISOString().split('T')[0];
        }
    });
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

// Resend message function
function resendMessage(button) {
    const feeId = button.getAttribute('data-fee-id');
    const studentName = button.getAttribute('data-student-name');

    document.getElementById('resend_fee_id').value = feeId;
    document.getElementById('resend_student_name').textContent = studentName;
}

// View message function (placeholder for future implementation)
function viewMessage(messageId) {
    // Could open a detailed view modal or redirect to a detailed page
    console.log('Viewing message:', messageId);
    // window.location.href = `fee_message_detail.php?id=${messageId}`;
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

// Auto-calculate due dates
function calculateDueDate(days = 30) {
    const futureDate = new Date();
    futureDate.setDate(futureDate.getDate() + days);
    return futureDate.toISOString().split('T')[0];
}
</script>

<?php require_once '../includes/footer.php'; ?>