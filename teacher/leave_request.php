<?php
require_once '../config.php';
require_once '../includes/auth_check.php';

// Ensure only teachers can access
if (!has_role(['teacher'])) {
    redirect('../index.php');
}

$page_title = "Leave Request - Teacher Dashboard";

// Initialize variables
$error = '';
$success = '';

// Get teacher information
$teacher_id = $_SESSION['user_id'];
try {
    $teacher_stmt = $pdo->prepare("SELECT t.*, u.full_name FROM teachers t JOIN users u ON t.user_id = u.id WHERE t.user_id = ?");
    $teacher_stmt->execute([$teacher_id]);
    $teacher = $teacher_stmt->fetch();
    
    if (!$teacher) {
        $error = "Teacher profile not found!";
    }
} catch(PDOException $e) {
    $error = "Error loading teacher information: " . $e->getMessage();
}

// Handle leave request submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_leave_request'])) {
    $leave_type = clean_input($_POST['leave_type']);
    $start_date = clean_input($_POST['start_date']);
    $end_date = clean_input($_POST['end_date']);
    $reason = clean_input($_POST['reason']);
    $emergency_contact = clean_input($_POST['emergency_contact'] ?? '');
    
    // Validate dates
    $today = date('Y-m-d');
    if ($start_date < $today) {
        $error = "Start date cannot be in the past!";
    } elseif ($end_date < $start_date) {
        $error = "End date cannot be before start date!";
    } else {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO leave_requests (teacher_id, leave_type, start_date, end_date, reason, emergency_contact, status, requested_at) 
                VALUES (?, ?, ?, ?, ?, ?, 'Pending', NOW())
            ");
            $stmt->execute([$teacher['id'], $leave_type, $start_date, $end_date, $reason, $emergency_contact]);
            
            $success = "Leave request submitted successfully! It will be reviewed by administration.";
            
            // Reset form fields
            $_POST = array();
            
        } catch(PDOException $e) {
            $error = "Error submitting leave request: " . $e->getMessage();
        }
    }
}

// Handle leave request cancellation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_leave_request'])) {
    $request_id = clean_input($_POST['request_id']);
    
    try {
        $stmt = $pdo->prepare("DELETE FROM leave_requests WHERE id = ? AND teacher_id = ?");
        $stmt->execute([$request_id, $teacher['id']]);
        
        $success = "Leave request cancelled successfully!";
    } catch(PDOException $e) {
        $error = "Error cancelling leave request: " . $e->getMessage();
    }
}

// Get teacher's leave requests
try {
    $leave_requests_stmt = $pdo->prepare("
        SELECT lr.*, 
               u.full_name as processed_by_name,
               DATEDIFF(lr.end_date, lr.start_date) + 1 as total_days,
               CASE 
                   WHEN lr.status = 'Pending' AND lr.start_date > CURDATE() THEN 'Upcoming'
                   WHEN lr.status = 'Approved' AND CURDATE() BETWEEN lr.start_date AND lr.end_date THEN 'Active'
                   WHEN lr.status = 'Approved' AND lr.end_date < CURDATE() THEN 'Completed'
                   ELSE lr.status
               END as request_status
        FROM leave_requests lr 
        LEFT JOIN users u ON lr.processed_by = u.id 
        WHERE lr.teacher_id = ? 
        ORDER BY lr.requested_at DESC
    ");
    $leave_requests_stmt->execute([$teacher['id']]);
    $leave_requests = $leave_requests_stmt->fetchAll();
    
    // Get leave statistics
    $stats_stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total_requests,
            SUM(CASE WHEN status = 'Approved' THEN 1 ELSE 0 END) as approved_requests,
            SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) as pending_requests,
            SUM(CASE WHEN status = 'Rejected' THEN 1 ELSE 0 END) as rejected_requests,
            SUM(CASE WHEN status = 'Approved' THEN (DATEDIFF(end_date, start_date) + 1) ELSE 0 END) as total_approved_days
        FROM leave_requests 
        WHERE teacher_id = ?
    ");
    $stats_stmt->execute([$teacher['id']]);
    $leave_stats = $stats_stmt->fetch();
    
    // Get upcoming leaves (next 30 days)
    $upcoming_stmt = $pdo->prepare("
        SELECT * FROM leave_requests 
        WHERE teacher_id = ? AND status = 'Approved' AND start_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
        ORDER BY start_date ASC 
        LIMIT 5
    ");
    $upcoming_stmt->execute([$teacher['id']]);
    $upcoming_leaves = $upcoming_stmt->fetchAll();
    
} catch(PDOException $e) {
    error_log("Leave request error: " . $e->getMessage());
    $error = "Error loading leave requests: " . $e->getMessage();
}

require_once '../includes/header.php';
?>

<style>
.leave-request-page {
    
    min-height: 100vh;
    padding-top: 20px;
}

.leave-card {
    border: none;
    border-radius: 20px;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
    transition: all 0.3s ease;
    backdrop-filter: blur(10px);
    background: rgba(255, 255, 255, 0.95);
    margin-bottom: 25px;
}

.leave-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 15px 40px rgba(0, 0, 0, 0.15);
}

.stat-card {
    border-radius: 15px;
    border: none;
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
}

.stat-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: linear-gradient(90deg, var(--gradient-start), var(--gradient-end));
}

.stat-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
}

.leave-type-badge {
    padding: 8px 15px;
    border-radius: 20px;
    font-weight: 600;
    font-size: 0.8rem;
}

.leave-type-sick { background: #ffeaa7; color: #e17055; }
.leave-type-vacation { background: #74b9ff; color: #0984e3; }
.leave-type-personal { background: #a29bfe; color: #6c5ce7; }
.leave-type-emergency { background: #ff7675; color: #d63031; }

.status-badge {
    padding: 6px 12px;
    border-radius: 15px;
    font-weight: 600;
    font-size: 0.75rem;
}

.status-pending { background: #fff3cd; color: #856404; }
.status-approved { background: #d1edff; color: #0c5460; }
.status-rejected { background: #f8d7da; color: #721c24; }
.status-active { background: #d4edda; color: #155724; }
.status-completed { background: #e2e3e5; color: #383d41; }
.status-upcoming { background: #fff3cd; color: #856404; }

.leave-request-item {
    border-left: 4px solid #dee2e6;
    padding: 15px;
    margin-bottom: 15px;
    border-radius: 10px;
    background: #f8f9fa;
    transition: all 0.3s ease;
}

.leave-request-item:hover {
    background: #e9ecef;
    transform: translateX(5px);
}

.leave-request-item.pending { border-left-color: #ffc107; }
.leave-request-item.approved { border-left-color: #28a745; }
.leave-request-item.rejected { border-left-color: #dc3545; }

.days-badge {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    padding: 8px 15px;
    border-radius: 20px;
    font-weight: 600;
}

.calendar-icon {
    width: 50px;
    height: 50px;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 1.2rem;
}

.form-section {
    background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
    border-radius: 20px;
    padding: 25px;
    color: white;
    margin-bottom: 25px;
}

.empty-state {
    text-align: center;
    padding: 40px 20px;
    color: #6c757d;
}

.action-btn {
    border: none;
    border-radius: 10px;
    padding: 8px 15px;
    font-weight: 600;
    transition: all 0.3s ease;
    font-size: 0.8rem;
}

.action-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
}

.date-display {
    font-family: 'Courier New', monospace;
    font-weight: 600;
    color: #495057;
}

.emergency-contact {
    background: #fff3cd;
    border-left: 4px solid #ffc107;
    padding: 10px 15px;
    border-radius: 5px;
    font-size: 0.9rem;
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

.bounce-in {
    animation: bounceIn 0.8s ease;
}

@keyframes bounceIn {
    0% {
        opacity: 0;
        transform: scale(0.3);
    }
    50% {
        opacity: 1;
        transform: scale(1.05);
    }
    70% {
        transform: scale(0.9);
    }
    100% {
        opacity: 1;
        transform: scale(1);
    }
}

/* Responsive adjustments */
@media (max-width: 768px) {
    .stat-card {
        margin-bottom: 15px;
    }
    
    .leave-request-item {
        padding: 10px;
    }
    
    .form-section {
        padding: 20px 15px;
    }
}

/* Custom form styling */
.form-control:focus {
    border-color: #667eea;
    box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
}

.form-select:focus {
    border-color: #667eea;
    box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
}

.btn-primary {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border: none;
    border-radius: 10px;
    padding: 12px 30px;
    font-weight: 600;
    transition: all 0.3s ease;
}

.btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(102, 126, 234, 0.4);
}

/* Leave duration calculator */
.duration-display {
    background: #e8f4fd;
    border: 1px solid #b8daff;
    border-radius: 10px;
    padding: 15px;
    margin-top: 10px;
    text-align: center;
}

.duration-value {
    font-size: 1.5rem;
    font-weight: bold;
    color: #0056b3;
}
</style>

<div class="leave-request-page">
    <div class="container-fluid py-4">
        <!-- Header Section -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card leave-card bounce-in">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col-md-8">
                                <div class="d-flex align-items-center">
                                    <div class="calendar-icon me-3">
                                        <i class="fas fa-calendar-alt"></i>
                                    </div>
                                    <div>
                                        <h2 class="card-title mb-1">Leave Request Management</h2>
                                        <p class="card-text text-muted mb-0">
                                            Submit and manage your leave requests
                                        </p>
                                        <small class="text-muted">
                                            <i class="fas fa-user me-1"></i>
                                            <?php echo htmlspecialchars($teacher['full_name']); ?> • 
                                            <i class="fas fa-id-badge me-1"></i>
                                            <?php echo $teacher['teacher_id']; ?>
                                        </small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4 text-end">
                                <div class="row text-center">
                                    <div class="col-4">
                                        <div class="bg-light rounded p-2">
                                            <h5 class="mb-0 text-primary"><?php echo $leave_stats['total_requests'] ?? 0; ?></h5>
                                            <small>Total Requests</small>
                                        </div>
                                    </div>
                                    <div class="col-4">
                                        <div class="bg-light rounded p-2">
                                            <h5 class="mb-0 text-success"><?php echo $leave_stats['approved_requests'] ?? 0; ?></h5>
                                            <small>Approved</small>
                                        </div>
                                    </div>
                                    <div class="col-4">
                                        <div class="bg-light rounded p-2">
                                            <h5 class="mb-0 text-warning"><?php echo $leave_stats['pending_requests'] ?? 0; ?></h5>
                                            <small>Pending</small>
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

        <!-- Leave Statistics -->
        <div class="row mb-4">
            <div class="col-xl-3 col-md-6 mb-4">
                <div class="card stat-card fade-in-up" style="--gradient-start: #3498db; --gradient-end: #2ecc71;">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="flex-grow-1">
                                <h6 class="card-title text-muted mb-2">Total Requests</h6>
                                <h3 class="mb-0 text-primary"><?php echo $leave_stats['total_requests'] ?? 0; ?></h3>
                                <small class="text-muted">All time</small>
                            </div>
                            <div class="flex-shrink-0">
                                <i class="fas fa-file-alt fa-2x text-primary opacity-25"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xl-3 col-md-6 mb-4">
                <div class="card stat-card fade-in-up" style="--gradient-start: #27ae60; --gradient-end: #2ecc71;">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="flex-grow-1">
                                <h6 class="card-title text-muted mb-2">Approved Days</h6>
                                <h3 class="mb-0 text-success"><?php echo $leave_stats['total_approved_days'] ?? 0; ?></h3>
                                <small class="text-muted">Total approved</small>
                            </div>
                            <div class="flex-shrink-0">
                                <i class="fas fa-calendar-check fa-2x text-success opacity-25"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xl-3 col-md-6 mb-4">
                <div class="card stat-card fade-in-up" style="--gradient-start: #f39c12; --gradient-end: #e67e22;">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="flex-grow-1">
                                <h6 class="card-title text-muted mb-2">Pending Requests</h6>
                                <h3 class="mb-0 text-warning"><?php echo $leave_stats['pending_requests'] ?? 0; ?></h3>
                                <small class="text-muted">Awaiting approval</small>
                            </div>
                            <div class="flex-shrink-0">
                                <i class="fas fa-clock fa-2x text-warning opacity-25"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xl-3 col-md-6 mb-4">
                <div class="card stat-card fade-in-up" style="--gradient-start: #e74c3c; --gradient-end: #c0392b;">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="flex-grow-1">
                                <h6 class="card-title text-muted mb-2">Rejected Requests</h6>
                                <h3 class="mb-0 text-danger"><?php echo $leave_stats['rejected_requests'] ?? 0; ?></h3>
                                <small class="text-muted">Not approved</small>
                            </div>
                            <div class="flex-shrink-0">
                                <i class="fas fa-times-circle fa-2x text-danger opacity-25"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <!-- Leave Request Form -->
            <div class="col-lg-6">
                <div class="card leave-card fade-in-up">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <h5 class="mb-0"><i class="fas fa-plus-circle me-2 text-primary"></i>New Leave Request</h5>
                        <span class="badge bg-primary">Step 1 of 2</span>
                    </div>
                    <div class="card-body">
                        <form method="POST" id="leaveRequestForm">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Leave Type *</label>
                                        <select class="form-select" name="leave_type" required id="leaveType">
                                            <option value="">Select Leave Type</option>
                                            <option value="Sick" <?php echo ($_POST['leave_type'] ?? '') === 'Sick' ? 'selected' : ''; ?>>Sick Leave</option>
                                            <option value="Vacation" <?php echo ($_POST['leave_type'] ?? '') === 'Vacation' ? 'selected' : ''; ?>>Vacation</option>
                                            <option value="Personal" <?php echo ($_POST['leave_type'] ?? '') === 'Personal' ? 'selected' : ''; ?>>Personal Leave</option>
                                            <option value="Emergency" <?php echo ($_POST['leave_type'] ?? '') === 'Emergency' ? 'selected' : ''; ?>>Emergency Leave</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Emergency Contact</label>
                                        <input type="text" class="form-control" name="emergency_contact" 
                                               placeholder="Phone number (optional)"
                                               value="<?php echo $_POST['emergency_contact'] ?? ''; ?>">
                                        <small class="text-muted">Required for emergency leave</small>
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Start Date *</label>
                                        <input type="date" class="form-control" name="start_date" required 
                                               id="startDate" value="<?php echo $_POST['start_date'] ?? ''; ?>"
                                               min="<?php echo date('Y-m-d'); ?>">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">End Date *</label>
                                        <input type="date" class="form-control" name="end_date" required 
                                               id="endDate" value="<?php echo $_POST['end_date'] ?? ''; ?>"
                                               min="<?php echo date('Y-m-d'); ?>">
                                    </div>
                                </div>
                            </div>

                            <!-- Leave Duration Display -->
                            <div class="duration-display" id="durationDisplay" style="display: none;">
                                <div class="row align-items-center">
                                    <div class="col-6">
                                        <small class="text-muted">Leave Duration:</small>
                                        <div class="duration-value" id="durationValue">0 days</div>
                                    </div>
                                    <div class="col-6 text-end">
                                        <small class="text-muted" id="dateRange"></small>
                                    </div>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Reason for Leave *</label>
                                <textarea class="form-control" name="reason" rows="4" required 
                                          placeholder="Please provide detailed reason for your leave request..."><?php echo $_POST['reason'] ?? ''; ?></textarea>
                                <small class="text-muted">Be specific about why you need this leave</small>
                            </div>

                            <div class="alert alert-info">
                                <i class="fas fa-info-circle me-2"></i>
                                <strong>Important:</strong> Leave requests require administrative approval. Please submit your request at least 3 days in advance when possible.
                            </div>

                            <div class="d-grid gap-2">
                                <button type="submit" name="submit_leave_request" class="btn btn-primary btn-lg">
                                    <i class="fas fa-paper-plane me-2"></i>Submit Leave Request
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Upcoming Approved Leaves -->
                <?php if (!empty($upcoming_leaves)): ?>
                <div class="card leave-card fade-in-up mt-4">
                    <div class="card-header bg-white">
                        <h6 class="mb-0"><i class="fas fa-calendar-check me-2 text-success"></i>Upcoming Approved Leaves</h6>
                    </div>
                    <div class="card-body">
                        <?php foreach ($upcoming_leaves as $leave): ?>
                            <div class="leave-request-item approved">
                                <div class="d-flex justify-content-between align-items-start">
                                    <div>
                                        <h6 class="mb-1"><?php echo htmlspecialchars($leave['leave_type']); ?> Leave</h6>
                                        <p class="mb-1 text-muted small">
                                            <i class="fas fa-calendar me-1"></i>
                                            <?php echo date('M j, Y', strtotime($leave['start_date'])); ?> - <?php echo date('M j, Y', strtotime($leave['end_date'])); ?>
                                        </p>
                                        <small class="text-muted">
                                            <i class="fas fa-clock me-1"></i>
                                            <?php echo (strtotime($leave['end_date']) - strtotime($leave['start_date'])) / (60 * 60 * 24) + 1; ?> days
                                        </small>
                                    </div>
                                    <div class="text-end">
                                        <span class="status-badge status-upcoming">Upcoming</span>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>

            <!-- Leave Request History -->
            <div class="col-lg-6">
                <div class="card leave-card fade-in-up">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <h5 class="mb-0"><i class="fas fa-history me-2 text-info"></i>Leave Request History</h5>
                        <span class="badge bg-info"><?php echo count($leave_requests); ?> requests</span>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($leave_requests)): ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Type</th>
                                            <th>Dates</th>
                                            <th>Days</th>
                                            <th>Status</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($leave_requests as $request): ?>
                                            <tr class="<?php echo strtolower($request['status']); ?>">
                                                <td>
                                                    <span class="leave-type-badge leave-type-<?php echo strtolower($request['leave_type']); ?>">
                                                        <?php echo $request['leave_type']; ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <small class="date-display">
                                                        <?php echo date('M j', strtotime($request['start_date'])); ?> - <?php echo date('M j', strtotime($request['end_date'])); ?>
                                                    </small>
                                                </td>
                                                <td>
                                                    <span class="days-badge">
                                                        <?php echo $request['total_days']; ?>d
                                                    </span>
                                                </td>
                                                <td>
                                                    <span class="status-badge status-<?php echo strtolower($request['request_status']); ?>">
                                                        <?php echo $request['request_status']; ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <div class="btn-group btn-group-sm">
                                                        <button class="btn btn-outline-primary" 
                                                                data-bs-toggle="modal" 
                                                                data-bs-target="#viewRequestModal"
                                                                data-request-id="<?php echo $request['id']; ?>"
                                                                data-leave-type="<?php echo $request['leave_type']; ?>"
                                                                data-start-date="<?php echo $request['start_date']; ?>"
                                                                data-end-date="<?php echo $request['end_date']; ?>"
                                                                data-reason="<?php echo htmlspecialchars($request['reason']); ?>"
                                                                data-status="<?php echo $request['status']; ?>"
                                                                data-processed-by="<?php echo $request['processed_by_name'] ?? 'Not processed'; ?>"
                                                                data-requested-at="<?php echo $request['requested_at']; ?>"
                                                                onclick="viewRequestDetails(this)">
                                                            <i class="fas fa-eye"></i>
                                                        </button>
                                                        <?php if ($request['status'] === 'Pending'): ?>
                                                            <form method="POST" class="d-inline">
                                                                <input type="hidden" name="request_id" value="<?php echo $request['id']; ?>">
                                                                <button type="submit" name="cancel_leave_request" 
                                                                        class="btn btn-outline-danger" 
                                                                        onclick="return confirm('Are you sure you want to cancel this leave request?')">
                                                                    <i class="fas fa-times"></i>
                                                                </button>
                                                            </form>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-inbox fa-3x mb-3"></i>
                                <h5>No Leave Requests</h5>
                                <p class="text-muted">You haven't submitted any leave requests yet.</p>
                                <small class="text-muted">Submit your first leave request using the form on the left.</small>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Quick Tips -->
                <div class="card leave-card fade-in-up mt-4">
                    <div class="card-header bg-white">
                        <h6 class="mb-0"><i class="fas fa-lightbulb me-2 text-warning"></i>Quick Tips</h6>
                    </div>
                    <div class="card-body">
                        <div class="alert alert-warning mb-3">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            <strong>Plan ahead:</strong> Submit leave requests at least 3 working days in advance.
                        </div>
                        <div class="alert alert-info mb-3">
                            <i class="fas fa-info-circle me-2"></i>
                            <strong>Emergency contact:</strong> Required for emergency leave types.
                        </div>
                        <div class="alert alert-success">
                            <i class="fas fa-check-circle me-2"></i>
                            <strong>Check status:</strong> Monitor your request status in the history table.
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- View Request Details Modal -->
<div class="modal fade" id="viewRequestModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-file-alt me-2"></i>Leave Request Details
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label class="form-label fw-bold">Leave Type</label>
                            <p id="modalLeaveType" class="form-control-plaintext"></p>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label class="form-label fw-bold">Status</label>
                            <p id="modalStatus" class="form-control-plaintext"></p>
                        </div>
                    </div>
                </div>
                
                <div class="row">
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label class="form-label fw-bold">Start Date</label>
                            <p id="modalStartDate" class="form-control-plaintext"></p>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label class="form-label fw-bold">End Date</label>
                            <p id="modalEndDate" class="form-control-plaintext"></p>
                        </div>
                    </div>
                </div>
                
                <div class="mb-3">
                    <label class="form-label fw-bold">Reason</label>
                    <div class="border rounded p-3 bg-light">
                        <p id="modalReason" class="mb-0"></p>
                    </div>
                </div>
                
                <div class="row">
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label class="form-label fw-bold">Requested On</label>
                            <p id="modalRequestedAt" class="form-control-plaintext"></p>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label class="form-label fw-bold">Processed By</label>
                            <p id="modalProcessedBy" class="form-control-plaintext"></p>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
// Leave Request Management
document.addEventListener('DOMContentLoaded', function() {
    initializeLeaveRequestForm();
    updateClock();
    setInterval(updateClock, 1000);
});

function initializeLeaveRequestForm() {
    const startDate = document.getElementById('startDate');
    const endDate = document.getElementById('endDate');
    const durationDisplay = document.getElementById('durationDisplay');
    const durationValue = document.getElementById('durationValue');
    const dateRange = document.getElementById('dateRange');
    const leaveType = document.getElementById('leaveType');

    // Calculate duration when dates change
    [startDate, endDate].forEach(input => {
        input.addEventListener('change', calculateDuration);
    });

    // Show emergency contact field for emergency leave
    leaveType.addEventListener('change', function() {
        const emergencyContact = this.closest('form').querySelector('[name="emergency_contact"]');
        if (this.value === 'Emergency') {
            emergencyContact.required = true;
            emergencyContact.closest('.mb-3').querySelector('small').classList.remove('text-muted');
            emergencyContact.closest('.mb-3').querySelector('small').classList.add('text-danger');
        } else {
            emergencyContact.required = false;
            emergencyContact.closest('.mb-3').querySelector('small').classList.remove('text-danger');
            emergencyContact.closest('.mb-3').querySelector('small').classList.add('text-muted');
        }
    });

    function calculateDuration() {
        const start = new Date(startDate.value);
        const end = new Date(endDate.value);
        
        if (start && end && start <= end) {
            const timeDiff = end.getTime() - start.getTime();
            const dayDiff = Math.floor(timeDiff / (1000 * 3600 * 24)) + 1;
            
            durationValue.textContent = dayDiff + ' day' + (dayDiff !== 1 ? 's' : '');
            dateRange.textContent = `(${formatDate(start)} to ${formatDate(end)})`;
            durationDisplay.style.display = 'block';
            
            // Add visual feedback for long leaves
            if (dayDiff > 7) {
                durationDisplay.style.background = '#fff3cd';
                durationDisplay.style.borderColor = '#ffeaa7';
            } else {
                durationDisplay.style.background = '#e8f4fd';
                durationDisplay.style.borderColor = '#b8daff';
            }
        } else {
            durationDisplay.style.display = 'none';
        }
    }

    function formatDate(date) {
        return date.toLocaleDateString('en-US', { 
            month: 'short', 
            day: 'numeric' 
        });
    }

    // Form validation
    const form = document.getElementById('leaveRequestForm');
    form.addEventListener('submit', function(e) {
        const start = new Date(startDate.value);
        const end = new Date(endDate.value);
        const today = new Date();
        today.setHours(0, 0, 0, 0);

        if (start < today) {
            e.preventDefault();
            showToast('Start date cannot be in the past!', 'warning');
            startDate.focus();
            return;
        }

        if (end < start) {
            e.preventDefault();
            showToast('End date cannot be before start date!', 'warning');
            endDate.focus();
            return;
        }

        // Check for emergency contact requirement
        if (leaveType.value === 'Emergency' && !form.querySelector('[name="emergency_contact"]').value.trim()) {
            e.preventDefault();
            showToast('Emergency contact is required for emergency leave!', 'warning');
            return;
        }

        // Show confirmation for long leaves
        const dayDiff = Math.floor((end - start) / (1000 * 3600 * 24)) + 1;
        if (dayDiff > 14) {
            const confirmed = confirm(`You are requesting ${dayDiff} days of leave. Are you sure you want to submit this request?`);
            if (!confirmed) {
                e.preventDefault();
                return;
            }
        }
    });
}

function viewRequestDetails(button) {
    const modal = document.getElementById('viewRequestModal');
    modal.querySelector('#modalLeaveType').textContent = button.getAttribute('data-leave-type');
    modal.querySelector('#modalStartDate').textContent = formatDisplayDate(button.getAttribute('data-start-date'));
    modal.querySelector('#modalEndDate').textContent = formatDisplayDate(button.getAttribute('data-end-date'));
    modal.querySelector('#modalReason').textContent = button.getAttribute('data-reason');
    modal.querySelector('#modalStatus').textContent = button.getAttribute('data-status');
    modal.querySelector('#modalProcessedBy').textContent = button.getAttribute('data-processed-by');
    modal.querySelector('#modalRequestedAt').textContent = formatDisplayDateTime(button.getAttribute('data-requested-at'));
}

function formatDisplayDate(dateString) {
    return new Date(dateString).toLocaleDateString('en-US', {
        year: 'numeric',
        month: 'long',
        day: 'numeric'
    });
}

function formatDisplayDateTime(dateTimeString) {
    return new Date(dateTimeString).toLocaleString('en-US', {
        year: 'numeric',
        month: 'long',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
    });
}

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

// Auto-refresh page every 5 minutes to update status
setTimeout(() => {
    window.location.reload();
}, 300000);
</script>

<?php require_once '../includes/footer.php'; ?>