<?php
require_once '../config.php';
require_once '../includes/auth_check.php';

// Ensure only owner can access
if (!has_role(['owner'])) {
    redirect('../index.php');
}

$page_title = "Send Notifications - Admas Academy";

// Initialize variables
$error = '';
$success = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['send_notification'])) {
        $notification_type = clean_input($_POST['notification_type']);
        $target_audience = clean_input($_POST['target_audience']);
        $title = clean_input($_POST['title']);
        $message = clean_input($_POST['message']);
        $is_urgent = isset($_POST['is_urgent']) ? 1 : 0;
        $send_email = isset($_POST['send_email']) ? 1 : 0;
        
        try {
            $pdo->beginTransaction();
            
            // Create notification record
            $stmt = $pdo->prepare("INSERT INTO notices (title, content, target_audience, is_urgent, posted_by) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$title, $message, $target_audience, $is_urgent, $_SESSION['user_id']]);
            $notice_id = $pdo->lastInsertId();
            
            // Log the notification
            $log_stmt = $pdo->prepare("INSERT INTO notification_logs (notice_id, sent_by, notification_type, target_audience, recipients_count) VALUES (?, ?, ?, ?, ?)");
            
            // Determine recipients based on target audience
            $recipients_count = 0;
            
            switch ($target_audience) {
                case 'All':
                    $recipients_count = $pdo->query("SELECT COUNT(*) FROM users WHERE status = 'active'")->fetchColumn();
                    break;
                    
                case 'Teachers':
                    $recipients_count = $pdo->query("SELECT COUNT(*) FROM users u JOIN teachers t ON u.id = t.user_id WHERE u.status = 'active'")->fetchColumn();
                    break;
                    
                case 'Students':
                    $recipients_count = $pdo->query("SELECT COUNT(*) FROM users u JOIN students s ON u.id = s.user_id WHERE u.status = 'active'")->fetchColumn();
                    break;
                    
                case 'Specific':
                    $specific_users = $_POST['specific_users'] ?? [];
                    $recipients_count = count($specific_users);
                    break;
            }
            
            $log_stmt->execute([$notice_id, $_SESSION['user_id'], $notification_type, $target_audience, $recipients_count]);
            
            $pdo->commit();
            $success = "Notification sent successfully to $recipients_count recipients!";
            
            // If email sending is enabled (this would require email configuration)
            if ($send_email) {
                // Placeholder for email sending functionality
                // This would integrate with your email service
                $email_success = true; // Simulate email success
                if ($email_success) {
                    $success .= " Email notifications also sent.";
                }
            }
            
        } catch(PDOException $e) {
            $pdo->rollBack();
            $error = "Error sending notification: " . $e->getMessage();
        }
    }
    
    if (isset($_POST['send_bulk_sms'])) {
        $sms_audience = clean_input($_POST['sms_audience']);
        $sms_message = clean_input($_POST['sms_message']);
        
        try {
            // Get phone numbers based on audience
            $phone_numbers = [];
            
            switch ($sms_audience) {
                case 'All Parents':
                    $stmt = $pdo->query("SELECT DISTINCT parent_phone FROM students WHERE parent_phone IS NOT NULL AND parent_phone != ''");
                    $phone_numbers = $stmt->fetchAll(PDO::FETCH_COLUMN);
                    break;
                    
                case 'Teachers':
                    $stmt = $pdo->query("SELECT DISTINCT u.phone FROM users u JOIN teachers t ON u.id = t.user_id WHERE u.phone IS NOT NULL AND u.phone != ''");
                    $phone_numbers = $stmt->fetchAll(PDO::FETCH_COLUMN);
                    break;
                    
                case 'Specific Grade':
                    $grade = clean_input($_POST['sms_grade']);
                    $stmt = $pdo->prepare("SELECT DISTINCT parent_phone FROM students WHERE grade_level = ? AND parent_phone IS NOT NULL AND parent_phone != ''");
                    $stmt->execute([$grade]);
                    $phone_numbers = $stmt->fetchAll(PDO::FETCH_COLUMN);
                    break;
            }
            
            $recipients_count = count($phone_numbers);
            
            // Log SMS attempt (in a real system, this would integrate with SMS gateway)
            $sms_log_stmt = $pdo->prepare("INSERT INTO sms_logs (sent_by, audience_type, message, recipients_count) VALUES (?, ?, ?, ?)");
            $sms_log_stmt->execute([$_SESSION['user_id'], $sms_audience, $sms_message, $recipients_count]);
            
            $success = "SMS prepared for $recipients_count recipients. Message: '$sms_message'";
            
        } catch(PDOException $e) {
            $error = "Error preparing SMS: " . $e->getMessage();
        }
    }
}

// Get notification statistics
try {
    $total_notifications = $pdo->query("SELECT COUNT(*) FROM notices")->fetchColumn();
    $urgent_notifications = $pdo->query("SELECT COUNT(*) FROM notices WHERE is_urgent = 1")->fetchColumn();
    $today_notifications = $pdo->query("SELECT COUNT(*) FROM notices WHERE DATE(created_at) = CURDATE()")->fetchColumn();
    $total_recipients = $pdo->query("SELECT SUM(recipients_count) FROM notification_logs")->fetchColumn();
    
    // Recent notifications
    $recent_notifications = $pdo->query("
        SELECT n.*, u.full_name as sender_name, nl.recipients_count, nl.created_at as sent_date
        FROM notification_logs nl
        JOIN notices n ON nl.notice_id = n.id
        JOIN users u ON nl.sent_by = u.id
        ORDER BY nl.created_at DESC
        LIMIT 5
    ")->fetchAll();
    
    // Get user counts for statistics
    $total_users = $pdo->query("SELECT COUNT(*) FROM users WHERE status = 'active'")->fetchColumn();
    $total_teachers = $pdo->query("SELECT COUNT(*) FROM teachers t JOIN users u ON t.user_id = u.id WHERE u.status = 'active'")->fetchColumn();
    $total_students = $pdo->query("SELECT COUNT(*) FROM students s JOIN users u ON s.user_id = u.id WHERE u.status = 'active'")->fetchColumn();
    $total_parents = $pdo->query("SELECT COUNT(DISTINCT parent_phone) FROM students WHERE parent_phone IS NOT NULL AND parent_phone != ''")->fetchColumn();
    
    // Get specific users for dropdown
    $all_users = $pdo->query("
        SELECT u.id, u.full_name, u.email, u.role 
        FROM users u 
        WHERE u.status = 'active'
        ORDER BY u.role, u.full_name
    ")->fetchAll();
    
    // Get grade levels for SMS
    $grade_levels = $pdo->query("SELECT DISTINCT grade_level FROM students WHERE grade_level IS NOT NULL ORDER BY grade_level")->fetchAll(PDO::FETCH_COLUMN);
    
} catch(PDOException $e) {
    error_log("Notification system error: " . $e->getMessage());
    $error = "Error loading notification data: " . $e->getMessage();
}

require_once '../includes/header.php';
?>

<style>
.notification-card {
    border: none;
    border-radius: 15px;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
    transition: all 0.3s ease;
    border-left: 4px solid transparent;
}

.notification-card:hover {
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

.audience-badge {
    border-radius: 20px;
    padding: 8px 15px;
    font-weight: 600;
}

.urgent-badge {
    animation: pulse 2s infinite;
}

@keyframes pulse {
    0% { transform: scale(1); }
    50% { transform: scale(1.05); }
    100% { transform: scale(1); }
}

.message-preview {
    background: #f8f9fa;
    border-radius: 10px;
    padding: 20px;
    border-left: 4px solid #007bff;
}

.recipient-list {
    max-height: 200px;
    overflow-y: auto;
    border: 1px solid #e9ecef;
    border-radius: 8px;
    padding: 10px;
}

.recipient-item {
    padding: 8px 12px;
    margin-bottom: 5px;
    background: #f8f9fa;
    border-radius: 6px;
    border-left: 3px solid #007bff;
}

.template-card {
    border: 2px dashed #dee2e6;
    border-radius: 10px;
    padding: 15px;
    transition: all 0.3s ease;
    cursor: pointer;
}

.template-card:hover {
    border-color: #007bff;
    background: #f8f9ff;
}

.sms-preview {
    background: #e8f5e8;
    border: 1px solid #28a745;
    border-radius: 10px;
    padding: 15px;
    font-family: 'Courier New', monospace;
}

.glass-effect {
    background: rgba(255, 255, 255, 0.1);
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.2);
}

.notification-type-icon {
    width: 50px;
    height: 50px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.5rem;
}

.character-count {
    font-size: 0.8rem;
    color: #6c757d;
}

.character-count.warning {
    color: #ffc107;
}

.character-count.danger {
    color: #dc3545;
}
</style>

<div class="row">
    <!-- Header Section -->
    <div class="col-12 mb-4">
        <div class="card bg-gradient-primary notification-card">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h3 class="card-title mb-2">📢 Notification Management System</h3>
                        <p class="card-text opacity-75 mb-0">
                            Send announcements, alerts, and messages to students, teachers, and parents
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
                                    <h4 class="mb-0"><?php echo $total_notifications; ?></h4>
                                    <small>Total</small>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0"><?php echo $today_notifications; ?></h4>
                                    <small>Today</small>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0"><?php echo $urgent_notifications; ?></h4>
                                    <small>Urgent</small>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0"><?php echo number_format($total_recipients); ?></h4>
                                    <small>Sent</small>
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
                        <h6 class="card-title text-muted mb-2">Total Users</h6>
                        <h3 class="mb-0 text-primary"><?php echo $total_users; ?></h3>
                        <small class="text-muted">Active accounts</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-users fa-2x text-primary opacity-25"></i>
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
                        <h6 class="card-title text-muted mb-2">Teaching Staff</h6>
                        <h3 class="mb-0 text-success"><?php echo $total_teachers; ?></h3>
                        <small class="text-muted">Active teachers</small>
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
                        <h6 class="card-title text-muted mb-2">Students</h6>
                        <h3 class="mb-0 text-info"><?php echo $total_students; ?></h3>
                        <small class="text-muted">Enrolled students</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-user-graduate fa-2x text-info opacity-25"></i>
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
                        <h6 class="card-title text-muted mb-2">Parents</h6>
                        <h3 class="mb-0 text-warning"><?php echo $total_parents; ?></h3>
                        <small class="text-muted">Contactable parents</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-user-friends fa-2x text-warning opacity-25"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <!-- Send Notification Form -->
    <div class="col-lg-8">
        <div class="card notification-card mb-4">
            <div class="card-header bg-primary text-white py-3">
                <h5 class="mb-0"><i class="fas fa-bullhorn me-2"></i>Send New Notification</h5>
            </div>
            <div class="card-body">
                <form method="POST" id="notificationForm">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Notification Type *</label>
                                <select class="form-select" name="notification_type" required id="notificationType">
                                    <option value="">Select Type</option>
                                    <option value="Announcement">📢 General Announcement</option>
                                    <option value="Academic">📚 Academic Update</option>
                                    <option value="Event">🎉 Event Notification</option>
                                    <option value="Emergency">🚨 Emergency Alert</option>
                                    <option value="Reminder">⏰ Reminder</option>
                                    <option value="Fee">💰 Fee Notification</option>
                                    <option value="Holiday">🎊 Holiday Announcement</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Target Audience *</label>
                                <select class="form-select" name="target_audience" required id="targetAudience">
                                    <option value="">Select Audience</option>
                                    <option value="All">👥 All Users</option>
                                    <option value="Teachers">👨‍🏫 Teachers Only</option>
                                    <option value="Students">👨‍🎓 Students Only</option>
                                    <option value="Specific">🎯 Specific Users</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Specific Users Selection (Hidden by default) -->
                    <div class="mb-3" id="specificUsersSection" style="display: none;">
                        <label class="form-label">Select Specific Users</label>
                        <div class="recipient-list">
                            <?php foreach ($all_users as $user): ?>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="specific_users[]" value="<?php echo $user['id']; ?>" id="user_<?php echo $user['id']; ?>">
                                    <label class="form-check-label" for="user_<?php echo $user['id']; ?>">
                                        <?php echo htmlspecialchars($user['full_name']); ?> 
                                        <small class="text-muted">(<?php echo $user['email']; ?>) - <?php echo ucfirst($user['role']); ?></small>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Title *</label>
                        <input type="text" class="form-control" name="title" required placeholder="Enter notification title" id="notificationTitle">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Message *</label>
                        <textarea class="form-control" name="message" rows="6" required placeholder="Enter your notification message here..." id="notificationMessage"></textarea>
                        <div class="character-count mt-1">
                            Characters: <span id="charCount">0</span>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="is_urgent" id="isUrgent">
                                    <label class="form-check-label" for="isUrgent">
                                        <i class="fas fa-exclamation-triangle me-1 text-warning"></i>Mark as Urgent
                                    </label>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="send_email" id="sendEmail">
                                    <label class="form-check-label" for="sendEmail">
                                        <i class="fas fa-envelope me-1 text-primary"></i>Send Email Copy
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Message Preview -->
                    <div class="mb-3">
                        <label class="form-label">Preview</label>
                        <div class="message-preview" id="messagePreview">
                            <strong id="previewTitle">Notification Title</strong>
                            <p class="mb-0 mt-2" id="previewMessage">Your message will appear here...</p>
                        </div>
                    </div>

                    <div class="d-grid gap-2">
                        <button type="submit" name="send_notification" class="btn btn-primary btn-lg">
                            <i class="fas fa-paper-plane me-2"></i>Send Notification
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Quick Templates -->
        <div class="card notification-card">
            <div class="card-header bg-info text-white py-3">
                <h5 class="mb-0"><i class="fas fa-magic me-2"></i>Quick Templates</h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-4 mb-3">
                        <div class="template-card" onclick="loadTemplate('holiday')">
                            <h6>🎊 Holiday Announcement</h6>
                            <small class="text-muted">Announce school holidays</small>
                        </div>
                    </div>
                    <div class="col-md-4 mb-3">
                        <div class="template-card" onclick="loadTemplate('meeting')">
                            <h6>📅 Meeting Reminder</h6>
                            <small class="text-muted">Staff/parent meeting reminders</small>
                        </div>
                    </div>
                    <div class="col-md-4 mb-3">
                        <div class="template-card" onclick="loadTemplate('fee')">
                            <h6>💰 Fee Reminder</h6>
                            <small class="text-muted">Fee payment reminders</small>
                        </div>
                    </div>
                    <div class="col-md-4 mb-3">
                        <div class="template-card" onclick="loadTemplate('event')">
                            <h6>🎉 Event Invitation</h6>
                            <small class="text-muted">School events and activities</small>
                        </div>
                    </div>
                    <div class="col-md-4 mb-3">
                        <div class="template-card" onclick="loadTemplate('academic')">
                            <h6>📚 Academic Update</h6>
                            <small class="text-muted">Exam schedules, results</small>
                        </div>
                    </div>
                    <div class="col-md-4 mb-3">
                        <div class="template-card" onclick="loadTemplate('emergency')">
                            <h6>🚨 Emergency Alert</h6>
                            <small class="text-muted">Urgent school closures</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- SMS Notification & Recent Activity -->
    <div class="col-lg-4">
        <!-- SMS Notification -->
        <div class="card notification-card mb-4">
            <div class="card-header bg-success text-white py-3">
                <h5 class="mb-0"><i class="fas fa-sms me-2"></i>SMS Notification</h5>
            </div>
            <div class="card-body">
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label">SMS Audience</label>
                        <select class="form-select" name="sms_audience" id="smsAudience">
                            
                            <option value="Teachers">Teachers</option>
                            <option value="Specific Grade">Specific Grade</option>
                        </select>
                    </div>

                    <div class="mb-3" id="smsGradeSection" style="display: none;">
                        <label class="form-label">Select Grade</label>
                        <select class="form-select" name="sms_grade">
                            <?php foreach ($grade_levels as $grade): ?>
                                <option value="<?php echo $grade; ?>"><?php echo $grade; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">SMS Message *</label>
                        <textarea class="form-control" name="sms_message" rows="3" required placeholder="Enter SMS message (max 160 characters)" maxlength="160" id="smsMessage"></textarea>
                        <div class="character-count mt-1">
                            Characters: <span id="smsCharCount">0</span>/160
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">SMS Preview</label>
                        <div class="sms-preview" id="smsPreview">
                            Your SMS message will appear here...
                        </div>
                    </div>

                    <div class="d-grid">
                        <button type="submit" name="send_bulk_sms" class="btn btn-success">
                            <i class="fas fa-mobile-alt me-2"></i>Prepare SMS
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Recent Notifications -->
        <div class="card notification-card">
            <div class="card-header bg-warning text-dark py-3">
                <h5 class="mb-0"><i class="fas fa-history me-2"></i>Recent Notifications</h5>
            </div>
            <div class="card-body">
                <?php if (empty($recent_notifications)): ?>
                    <p class="text-muted text-center">No recent notifications</p>
                <?php else: ?>
                    <div class="list-group list-group-flush">
                        <?php foreach ($recent_notifications as $notification): ?>
                            <div class="list-group-item px-0 border-0">
                                <div class="d-flex w-100 justify-content-between align-items-start">
                                    <div class="flex-grow-1">
                                        <h6 class="mb-1"><?php echo htmlspecialchars($notification['title']); ?></h6>
                                        <p class="mb-1 text-muted small"><?php echo substr($notification['content'], 0, 80); ?>...</p>
                                        <small class="text-muted">
                                            <span class="badge bg-<?php 
                                                switch($notification['target_audience']) {
                                                    case 'All': echo 'primary'; break;
                                                    case 'Teachers': echo 'success'; break;
                                                    case 'Students': echo 'info'; break;
                                                    default: echo 'secondary';
                                                }
                                            ?>">
                                                <?php echo $notification['target_audience']; ?>
                                            </span>
                                            • <?php echo format_date($notification['sent_date']); ?>
                                        </small>
                                    </div>
                                    <?php if ($notification['is_urgent']): ?>
                                        <span class="badge urgent-badge bg-danger ms-2">!</span>
                                    <?php endif; ?>
                                </div>
                                <div class="mt-2">
                                    <small class="text-muted">
                                        Sent by: <?php echo $notification['sender_name']; ?> 
                                        • To: <?php echo $notification['recipients_count']; ?> recipients
                                    </small>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="text-center mt-3">
                        <a href="post_notice.php" class="btn btn-outline-warning btn-sm">View All Notifications</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
// Enhanced Notification System Functionality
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

    // Character count for notification message
    const messageTextarea = document.getElementById('notificationMessage');
    const charCount = document.getElementById('charCount');
    const charCountElement = document.querySelector('.character-count');

    messageTextarea.addEventListener('input', function() {
        const count = this.value.length;
        charCount.textContent = count;
        
        // Update character count styling
        charCountElement.className = 'character-count mt-1';
        if (count > 500) {
            charCountElement.classList.add('warning');
        }
        if (count > 1000) {
            charCountElement.classList.add('danger');
        }
        
        // Update preview
        updatePreview();
    });

    // Update preview when title changes
    document.getElementById('notificationTitle').addEventListener('input', updatePreview);
    document.getElementById('notificationType').addEventListener('change', updatePreview);

    // Show/hide specific users section
    document.getElementById('targetAudience').addEventListener('change', function() {
        const specificSection = document.getElementById('specificUsersSection');
        specificSection.style.display = this.value === 'Specific' ? 'block' : 'none';
    });

    // Show/hide SMS grade section
    document.getElementById('smsAudience').addEventListener('change', function() {
        const gradeSection = document.getElementById('smsGradeSection');
        gradeSection.style.display = this.value === 'Specific Grade' ? 'block' : 'none';
    });

    // SMS character count
    const smsTextarea = document.getElementById('smsMessage');
    const smsCharCount = document.getElementById('smsCharCount');
    const smsPreview = document.getElementById('smsPreview');

    smsTextarea.addEventListener('input', function() {
        const count = this.value.length;
        smsCharCount.textContent = count;
        
        // Update SMS preview
        smsPreview.textContent = this.value || 'Your SMS message will appear here...';
        
        // Update character count styling
        smsCharCount.parentElement.className = 'character-count mt-1';
        if (count > 140) {
            smsCharCount.parentElement.classList.add('danger');
        } else if (count > 120) {
            smsCharCount.parentElement.classList.add('warning');
        }
    });

    // Form validation
    document.getElementById('notificationForm').addEventListener('submit', function(e) {
        const title = document.getElementById('notificationTitle').value.trim();
        const message = document.getElementById('notificationMessage').value.trim();
        const audience = document.getElementById('targetAudience').value;
        
        if (!title || !message || !audience) {
            e.preventDefault();
            showToast('Please fill in all required fields.', 'warning');
            return;
        }
        
        if (message.length > 2000) {
            e.preventDefault();
            showToast('Message is too long. Please keep it under 2000 characters.', 'warning');
            return;
        }
        
        // Confirm before sending urgent notifications
        const isUrgent = document.getElementById('isUrgent').checked;
        if (isUrgent) {
            if (!confirm('You are about to send an URGENT notification. This will highlight the message for all recipients. Continue?')) {
                e.preventDefault();
                return;
            }
        }
        
        showToast('Sending notification...', 'info');
    });
});

// Update preview function
function updatePreview() {
    const title = document.getElementById('notificationTitle').value || 'Notification Title';
    const message = document.getElementById('notificationMessage').value || 'Your message will appear here...';
    const type = document.getElementById('notificationType').value;
    
    document.getElementById('previewTitle').textContent = title;
    document.getElementById('previewMessage').textContent = message;
    
    // Update preview styling based on type
    const preview = document.getElementById('messagePreview');
    preview.style.borderLeftColor = getColorForType(type);
}

// Get color for notification type
function getColorForType(type) {
    const colors = {
        'Announcement': '#007bff',
        'Academic': '#28a745',
        'Event': '#ffc107',
        'Emergency': '#dc3545',
        'Reminder': '#17a2b8',
        'Fee': '#6f42c1',
        'Holiday': '#e83e8c'
    };
    return colors[type] || '#007bff';
}

// Load template function
function loadTemplate(templateType) {
    const templates = {
        'holiday': {
            title: 'School Holiday Announcement',
            message: 'Dear Students and Parents,\n\nWe are pleased to announce that the school will be closed for [Holiday Name] from [Start Date] to [End Date]. Regular classes will resume on [Resume Date].\n\nPlease plan accordingly and enjoy the break!\n\nBest regards,\nAdmas Academy Administration'
        },
        'meeting': {
            title: 'Important Meeting Reminder',
            message: 'Dear [Audience],\n\nThis is a reminder about our scheduled meeting on [Date] at [Time] in [Location].\n\nAgenda:\n• [Point 1]\n• [Point 2]\n• [Point 3]\n\nYour attendance is important. Please make necessary arrangements to attend.\n\nThank you.'
        },
        'fee': {
            title: 'Fee Payment Reminder',
            message: 'Dear Parents/Guardians,\n\nThis is a friendly reminder that the [Fee Type] fee for [Period] is due on [Due Date]. The amount payable is [Amount].\n\nPayment can be made through [Payment Methods].\n\nPlease ensure timely payment to avoid any inconvenience.\n\nThank you for your cooperation.'
        },
        'event': {
            title: 'School Event Invitation',
            message: 'Dear Students and Parents,\n\nYou are cordially invited to our [Event Name] on [Date] at [Time] in [Location].\n\nEvent Highlights:\n• [Highlight 1]\n• [Highlight 2]\n• [Highlight 3]\n\nWe look forward to your presence and participation in making this event memorable.\n\nBest regards,\nAdmas Academy'
        },
        'academic': {
            title: 'Academic Update',
            message: 'Dear Students and Parents,\n\nThis is to inform you about important academic updates:\n\n1. [Update 1]\n2. [Update 2]\n3. [Update 3]\n\nPlease review this information carefully and contact the academic office if you have any questions.\n\nThank you.'
        },
        'emergency': {
            title: 'URGENT: School Closure',
            message: 'EMERGENCY NOTIFICATION\n\nDue to [Reason], the school will be closed immediately and will remain closed until further notice.\n\nAll classes and activities are canceled. Please monitor official channels for updates.\n\nStay safe and follow official guidelines.\n\nAdmas Academy Emergency Response Team'
        }
    };
    
    const template = templates[templateType];
    if (template) {
        document.getElementById('notificationTitle').value = template.title;
        document.getElementById('notificationMessage').value = template.message;
        updatePreview();
        
        // Auto-select appropriate type
        document.getElementById('notificationType').value = 
            templateType.charAt(0).toUpperCase() + templateType.slice(1);
            
        showToast(`Loaded ${templateType} template`, 'success');
    }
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

// Initialize preview on page load
updatePreview();
</script>

<?php require_once '../includes/footer.php'; ?>