<?php
require_once '../config.php';
require_once '../includes/auth_check.php';

$page_title = "Notices & Announcements - Admas Academy";

// Initialize variables
$error = '';
$success = '';
$search = '';
$type_filter = '';
$urgent_only = false;

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Post new notice (only for owner/admin)
    if (isset($_POST['post_notice']) && has_role(['owner', 'admin'])) {
        $title = clean_input($_POST['title']);
        $content = clean_input($_POST['content']);
        $target_audience = clean_input($_POST['target_audience']);
        $is_urgent = isset($_POST['is_urgent']) ? 1 : 0;
        
        try {
            $stmt = $pdo->prepare("INSERT INTO notices (title, content, target_audience, is_urgent, posted_by) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$title, $content, $target_audience, $is_urgent, $_SESSION['user_id']]);
            
            // Log notification
            $notice_id = $pdo->lastInsertId();
            $recipients_count = getRecipientsCount($target_audience);
            
            $log_stmt = $pdo->prepare("INSERT INTO notification_logs (notice_id, sent_by, notification_type, target_audience, recipients_count) VALUES (?, ?, 'Announcement', ?, ?)");
            $log_stmt->execute([$notice_id, $_SESSION['user_id'], $target_audience, $recipients_count]);
            
            $success = "Notice posted successfully! Sent to $recipients_count recipients.";
        } catch(PDOException $e) {
            $error = "Error posting notice: " . $e->getMessage();
        }
    }
    
    // Submit feedback (for all users)
    if (isset($_POST['submit_feedback'])) {
        $type = clean_input($_POST['type']);
        $subject = clean_input($_POST['subject']);
        $message = clean_input($_POST['message']);
        $rating = !empty($_POST['rating']) ? clean_input($_POST['rating']) : null;
        
        try {
            $stmt = $pdo->prepare("INSERT INTO feedback (user_id, type, subject, message, rating) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$_SESSION['user_id'], $type, $subject, $message, $rating]);
            $success = "Feedback submitted successfully! Thank you for your input.";
        } catch(PDOException $e) {
            $error = "Error submitting feedback: " . $e->getMessage();
        }
    }
}

// Handle search and filters
$search = $_GET['search'] ?? '';
$type_filter = $_GET['type'] ?? '';
$urgent_only = isset($_GET['urgent']) ? true : false;

// Build query for fetching notices
$query = "SELECT n.*, u.full_name as posted_by_name, u.role as posted_by_role 
          FROM notices n 
          JOIN users u ON n.posted_by = u.id 
          WHERE 1=1";

$params = [];

// Filter by user role visibility
$user_role = $_SESSION['user_role'];
if ($user_role === 'teacher') {
    $query .= " AND (n.target_audience IN ('All', 'Teachers') OR n.posted_by = ?)";
    $params[] = $_SESSION['user_id'];
} elseif ($user_role === 'student') {
    $query .= " AND (n.target_audience IN ('All', 'Students') OR n.posted_by = ?)";
    $params[] = $_SESSION['user_id'];
}

if (!empty($search)) {
    $query .= " AND (n.title LIKE ? OR n.content LIKE ? OR u.full_name LIKE ?)";
    $search_term = "%$search%";
    $params = array_merge($params, [$search_term, $search_term, $search_term]);
}

if (!empty($type_filter)) {
    $query .= " AND n.target_audience = ?";
    $params[] = $type_filter;
}

if ($urgent_only) {
    $query .= " AND n.is_urgent = 1";
}

$query .= " ORDER BY n.is_urgent DESC, n.created_at DESC";

// Fetch notices
try {
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $notices = $stmt->fetchAll();
} catch(PDOException $e) {
    $error = "Error fetching notices: " . $e->getMessage();
    $notices = [];
}

// Get user notifications
try {
    $notification_stmt = $pdo->prepare("
        SELECT nl.*, n.title, n.content, u.full_name as sent_by_name 
        FROM notification_logs nl
        JOIN notices n ON nl.notice_id = n.id
        JOIN users u ON nl.sent_by = u.id
        WHERE nl.target_audience IN (?, 'All') OR nl.sent_by = ?
        ORDER BY nl.created_at DESC 
        LIMIT 10
    ");
    
    if ($user_role === 'teacher') {
        $notification_stmt->execute(['Teachers', $_SESSION['user_id']]);
    } elseif ($user_role === 'student') {
        $notification_stmt->execute(['Students', $_SESSION['user_id']]);
    } else {
        $notification_stmt->execute(['All', $_SESSION['user_id']]);
    }
    
    $notifications = $notification_stmt->fetchAll();
} catch(PDOException $e) {
    $notifications = [];
}

// Get user feedback
try {
    $feedback_stmt = $pdo->prepare("
        SELECT f.*, u.full_name as responded_by_name 
        FROM feedback f 
        LEFT JOIN users u ON f.responded_by = u.id 
        WHERE f.user_id = ? 
        ORDER BY f.created_at DESC
    ");
    $feedback_stmt->execute([$_SESSION['user_id']]);
    $user_feedback = $feedback_stmt->fetchAll();
} catch(PDOException $e) {
    $user_feedback = [];
}

// Get statistics
try {
    $total_notices = $pdo->query("SELECT COUNT(*) FROM notices")->fetchColumn();
    $urgent_notices = $pdo->query("SELECT COUNT(*) FROM notices WHERE is_urgent = 1")->fetchColumn();
    $today_notices = $pdo->query("SELECT COUNT(*) FROM notices WHERE DATE(created_at) = CURDATE()")->fetchColumn();
    $my_feedback = $pdo->prepare("SELECT COUNT(*) FROM feedback WHERE user_id = ?");
    $my_feedback->execute([$_SESSION['user_id']]);
    $my_feedback_count = $my_feedback->fetchColumn();
} catch(PDOException $e) {
    $total_notices = $urgent_notices = $today_notices = $my_feedback_count = 0;
}

// Helper function to get recipients count
function getRecipientsCount($target_audience) {
    global $pdo;
    
    try {
        switch($target_audience) {
            case 'All':
                return $pdo->query("SELECT COUNT(*) FROM users WHERE status = 'active'")->fetchColumn();
            case 'Teachers':
                return $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'teacher' AND status = 'active'")->fetchColumn();
            case 'Students':
                return $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'student' AND status = 'active'")->fetchColumn();
            default:
                return 0;
        }
    } catch(PDOException $e) {
        return 0;
    }
}

require_once '../includes/header.php';
?>

<style>
.notices-container {
    max-width: 1200px;
    margin: 0 auto;
}

.notice-card {
    border: none;
    border-radius: 15px;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
    transition: all 0.3s ease;
    margin-bottom: 20px;
    border-left: 4px solid transparent;
}

.notice-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
}

.notice-card-urgent {
    border-left-color: #e74c3c;
    background: linear-gradient(135deg, #fff 0%, #ffeaea 100%);
}

.notice-card-general {
    border-left-color: #3498db;
}

.notice-card-teachers {
    border-left-color: #27ae60;
}

.notice-card-students {
    border-left-color: #f39c12;
}

.urgent-badge {
    background: linear-gradient(135deg, #e74c3c 0%, #c0392b 100%);
    color: white;
    padding: 5px 15px;
    border-radius: 20px;
    font-weight: 600;
    font-size: 0.8rem;
}

.audience-badge {
    padding: 4px 12px;
    border-radius: 15px;
    font-size: 0.75rem;
    font-weight: 500;
}

.filter-card {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border: none;
    border-radius: 15px;
}

.stats-card {
    border: none;
    border-radius: 12px;
    transition: all 0.3s ease;
}

.stats-card:hover {
    transform: translateY(-3px);
}

.notification-item {
    border-left: 3px solid #3498db;
    padding-left: 15px;
    margin-bottom: 15px;
    transition: all 0.3s ease;
}

.notification-item:hover {
    background-color: #f8f9fa;
    transform: translateX(5px);
}

.feedback-status {
    padding: 4px 10px;
    border-radius: 12px;
    font-size: 0.75rem;
    font-weight: 500;
}

.empty-state {
    text-align: center;
    padding: 40px 20px;
    color: #6c757d;
}

.glass-effect {
    background: rgba(255, 255, 255, 0.1);
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.2);
}

.content-preview {
    display: -webkit-box;
    -webkit-line-clamp: 3;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

/* Animation for new items */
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
    .notice-card {
        margin-bottom: 15px;
    }
    
    .stats-card {
        margin-bottom: 15px;
    }
}
</style>

<div class="row">
    <!-- Header Section -->
    <div class="col-12 mb-4">
        <div class="card bg-gradient-primary notice-card">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h3 class="card-title mb-2">📢 Notices & Announcements</h3>
                        <p class="card-text opacity-75 mb-0">
                            Stay updated with the latest news and announcements from Admas Academy
                        </p>
                        <small class="opacity-75">
                            <i class="fas fa-calendar me-1"></i>
                            <?php echo date('l, F j, Y'); ?>
                        </small>
                    </div>
                    <div class="col-md-4 text-end">
                        <div class="row text-center">
                            <div class="col-4">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0"><?php echo $total_notices; ?></h4>
                                    <small>Total Notices</small>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0"><?php echo $urgent_notices; ?></h4>
                                    <small>Urgent</small>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0"><?php echo $today_notices; ?></h4>
                                    <small>Today</small>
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

<div class="row">
    <!-- Main Content Column -->
    <div class="col-lg-8">
        <!-- Filters and Search -->
        <div class="card filter-card mb-4">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h6 class="card-title text-white mb-3"><i class="fas fa-filter me-2"></i>Filter Notices</h6>
                        <form method="GET" class="row g-2">
                            <div class="col-md-4">
                                <input type="text" class="form-control" name="search" placeholder="Search notices..." value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                            <div class="col-md-3">
                                <select class="form-select" name="type">
                                    <option value="">All Types</option>
                                    <option value="All" <?php echo $type_filter === 'All' ? 'selected' : ''; ?>>All Users</option>
                                    <option value="Teachers" <?php echo $type_filter === 'Teachers' ? 'selected' : ''; ?>>Teachers Only</option>
                                    <option value="Students" <?php echo $type_filter === 'Students' ? 'selected' : ''; ?>>Students Only</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="urgent" id="urgentCheck" <?php echo $urgent_only ? 'checked' : ''; ?>>
                                    <label class="form-check-label text-white" for="urgentCheck">
                                        Urgent Only
                                    </label>
                                </div>
                            </div>
                            <div class="col-md-2">
                                <div class="d-flex gap-2">
                                    <button type="submit" class="btn btn-light btn-sm">
                                        <i class="fas fa-search me-1"></i>Search
                                    </button>
                                    <a href="notices.php" class="btn btn-outline-light btn-sm">
                                        <i class="fas fa-times me-1"></i>Clear
                                    </a>
                                </div>
                            </div>
                        </form>
                    </div>
                    <div class="col-md-4 text-end">
                        <?php if (has_role(['owner', 'admin'])): ?>
                            <button class="btn btn-light" data-bs-toggle="modal" data-bs-target="#postNoticeModal">
                                <i class="fas fa-plus me-1"></i>Post Notice
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Notices List -->
        <div class="row">
            <?php if (empty($notices)): ?>
                <div class="col-12">
                    <div class="card notice-card">
                        <div class="card-body">
                            <div class="empty-state">
                                <i class="fas fa-bullhorn fa-3x mb-3"></i>
                                <h5>No Notices Found</h5>
                                <p class="text-muted">There are no notices matching your criteria.</p>
                                <?php if (has_role(['owner', 'admin'])): ?>
                                    <button class="btn btn-primary mt-2" data-bs-toggle="modal" data-bs-target="#postNoticeModal">
                                        <i class="fas fa-plus me-2"></i>Post First Notice
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <?php foreach ($notices as $notice): 
                    $card_class = 'notice-card-general';
                    if ($notice['is_urgent']) {
                        $card_class = 'notice-card-urgent';
                    } elseif ($notice['target_audience'] === 'Teachers') {
                        $card_class = 'notice-card-teachers';
                    } elseif ($notice['target_audience'] === 'Students') {
                        $card_class = 'notice-card-students';
                    }
                ?>
                    <div class="col-12 mb-3">
                        <div class="card notice-card <?php echo $card_class; ?> fade-in-up">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-start mb-3">
                                    <div class="flex-grow-1">
                                        <h5 class="card-title mb-2">
                                            <?php echo htmlspecialchars($notice['title']); ?>
                                            <?php if ($notice['is_urgent']): ?>
                                                <span class="urgent-badge ms-2">URGENT</span>
                                            <?php endif; ?>
                                        </h5>
                                        <div class="d-flex align-items-center gap-2 mb-2">
                                            <span class="audience-badge bg-<?php 
                                                switch($notice['target_audience']) {
                                                    case 'All': echo 'primary'; break;
                                                    case 'Teachers': echo 'success'; break;
                                                    case 'Students': echo 'warning'; break;
                                                    default: echo 'secondary';
                                                }
                                            ?> text-white">
                                                <?php echo $notice['target_audience']; ?>
                                            </span>
                                            <small class="text-muted">
                                                <i class="fas fa-user me-1"></i>
                                                <?php echo htmlspecialchars($notice['posted_by_name']); ?>
                                                (<?php echo ucfirst($notice['posted_by_role']); ?>)
                                            </small>
                                            <small class="text-muted">
                                                <i class="fas fa-clock me-1"></i>
                                                <?php echo format_date($notice['created_at']); ?>
                                            </small>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="card-text mb-3">
                                    <p class="content-preview"><?php echo nl2br(htmlspecialchars($notice['content'])); ?></p>
                                </div>
                                
                                <div class="d-flex justify-content-between align-items-center">
                                    <small class="text-muted">
                                        Last updated: <?php echo format_date($notice['updated_at']); ?>
                                    </small>
                                    <button class="btn btn-sm btn-outline-primary" 
                                            data-bs-toggle="modal" 
                                            data-bs-target="#viewNoticeModal"
                                            data-notice-title="<?php echo htmlspecialchars($notice['title']); ?>"
                                            data-notice-content="<?php echo htmlspecialchars($notice['content']); ?>"
                                            data-notice-author="<?php echo htmlspecialchars($notice['posted_by_name']); ?>"
                                            data-notice-role="<?php echo ucfirst($notice['posted_by_role']); ?>"
                                            data-notice-date="<?php echo format_date($notice['created_at']); ?>"
                                            data-notice-audience="<?php echo $notice['target_audience']; ?>"
                                            data-notice-urgent="<?php echo $notice['is_urgent'] ? 'Yes' : 'No'; ?>"
                                            onclick="viewNotice(this)">
                                        <i class="fas fa-eye me-1"></i>View Details
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Sidebar Column -->
    <div class="col-lg-4">
        <!-- Quick Stats -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card stats-card border-left-primary shadow">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="flex-grow-1">
                                <h6 class="card-title text-muted mb-2">My Feedback</h6>
                                <h3 class="mb-0 text-primary"><?php echo $my_feedback_count; ?></h3>
                                <small class="text-muted">Submitted feedback</small>
                            </div>
                            <div class="flex-shrink-0">
                                <i class="fas fa-comments fa-2x text-primary opacity-25"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Notifications -->
        <div class="card notice-card mb-4">
            <div class="card-header bg-white">
                <h6 class="mb-0"><i class="fas fa-bell me-2 text-warning"></i>Recent Notifications</h6>
            </div>
            <div class="card-body">
                <?php if (empty($notifications)): ?>
                    <p class="text-muted text-center">No recent notifications</p>
                <?php else: ?>
                    <?php foreach ($notifications as $notification): ?>
                        <div class="notification-item">
                            <h6 class="mb-1"><?php echo htmlspecialchars($notification['title']); ?></h6>
                            <p class="mb-1 text-muted small"><?php echo substr($notification['content'], 0, 80); ?>...</p>
                            <small class="text-muted">
                                <i class="fas fa-user me-1"></i><?php echo $notification['sent_by_name']; ?>
                                • 
                                <i class="fas fa-clock me-1"></i><?php echo format_date($notification['created_at']); ?>
                            </small>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Submit Feedback -->
        <div class="card notice-card">
            <div class="card-header bg-white">
                <h6 class="mb-0"><i class="fas fa-comment-dots me-2 text-info"></i>Submit Feedback</h6>
            </div>
            <div class="card-body">
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label">Feedback Type</label>
                        <select class="form-select" name="type" required>
                            <option value="">Select Type</option>
                            <option value="General">General</option>
                            <option value="Academic">Academic</option>
                            <option value="Administrative">Administrative</option>
                            <option value="Technical">Technical</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Subject</label>
                        <input type="text" class="form-control" name="subject" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Message</label>
                        <textarea class="form-control" name="message" rows="3" required></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Rating (Optional)</label>
                        <select class="form-select" name="rating">
                            <option value="">No Rating</option>
                            <option value="1">⭐ (Poor)</option>
                            <option value="2">⭐⭐ (Fair)</option>
                            <option value="3">⭐⭐⭐ (Good)</option>
                            <option value="4">⭐⭐⭐⭐ (Very Good)</option>
                            <option value="5">⭐⭐⭐⭐⭐ (Excellent)</option>
                        </select>
                    </div>
                    <button type="submit" name="submit_feedback" class="btn btn-primary w-100">
                        <i class="fas fa-paper-plane me-1"></i>Submit Feedback
                    </button>
                </form>
            </div>
        </div>

        <!-- My Feedback History -->
        <?php if (!empty($user_feedback)): ?>
        <div class="card notice-card mt-4">
            <div class="card-header bg-white">
                <h6 class="mb-0"><i class="fas fa-history me-2 text-success"></i>My Feedback History</h6>
            </div>
            <div class="card-body">
                <?php foreach ($user_feedback as $feedback): ?>
                    <div class="mb-3 pb-3 border-bottom">
                        <h6 class="mb-1"><?php echo htmlspecialchars($feedback['subject']); ?></h6>
                        <p class="mb-1 small"><?php echo substr($feedback['message'], 0, 60); ?>...</p>
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="feedback-status bg-<?php 
                                switch($feedback['status']) {
                                    case 'New': echo 'warning'; break;
                                    case 'In Progress': echo 'info'; break;
                                    case 'Resolved': echo 'success'; break;
                                    default: echo 'secondary';
                                }
                            ?> text-white">
                                <?php echo $feedback['status']; ?>
                            </span>
                            <small class="text-muted"><?php echo format_date($feedback['created_at']); ?></small>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Post Notice Modal (Owner/Admin Only) -->
<?php if (has_role(['owner', 'admin'])): ?>
<div class="modal fade" id="postNoticeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-bullhorn me-2"></i>Post New Notice
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Title *</label>
                        <input type="text" class="form-control" name="title" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Content *</label>
                        <textarea class="form-control" name="content" rows="5" required></textarea>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Target Audience *</label>
                                <select class="form-select" name="target_audience" required>
                                    <option value="All">All Users</option>
                                    <option value="Teachers">Teachers Only</option>
                                    <option value="Students">Students Only</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Priority</label>
                                <div class="form-check mt-3">
                                    <input class="form-check-input" type="checkbox" name="is_urgent" id="isUrgent">
                                    <label class="form-check-label" for="isUrgent">
                                        Mark as Urgent
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        This notice will be sent to all selected users immediately after posting.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="post_notice" class="btn btn-primary">Post Notice</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- View Notice Modal -->
<div class="modal fade" id="viewNoticeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="viewNoticeTitle"></h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row mb-4">
                    <div class="col-md-6">
                        <p><strong>Posted By:</strong> <span id="viewNoticeAuthor"></span></p>
                        <p><strong>Role:</strong> <span id="viewNoticeRole"></span></p>
                    </div>
                    <div class="col-md-6">
                        <p><strong>Date Posted:</strong> <span id="viewNoticeDate"></span></p>
                        <p><strong>Audience:</strong> <span id="viewNoticeAudience"></span></p>
                        <p><strong>Urgent:</strong> <span id="viewNoticeUrgent"></span></p>
                    </div>
                </div>
                <div class="border-top pt-3">
                    <h6>Content:</h6>
                    <p id="viewNoticeContent" class="mt-2"></p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
// Enhanced Notices Functionality
document.addEventListener('DOMContentLoaded', function() {
    // Add animation to notice cards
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

    // Observe all notice cards
    document.querySelectorAll('.notice-card').forEach(card => {
        card.style.opacity = '0';
        card.style.transform = 'translateY(20px)';
        card.style.transition = 'all 0.6s ease';
        observer.observe(card);
    });

    // Auto-submit filters on some changes
    document.querySelector('select[name="type"]')?.addEventListener('change', function() {
        this.form.submit();
    });

    document.querySelector('#urgentCheck')?.addEventListener('change', function() {
        this.form.submit();
    });

    // Character counter for feedback message
    const messageTextarea = document.querySelector('textarea[name="message"]');
    if (messageTextarea) {
        const counter = document.createElement('small');
        counter.className = 'form-text text-muted text-end d-block';
        counter.textContent = '0/500 characters';
        
        messageTextarea.parentNode.appendChild(counter);
        
        messageTextarea.addEventListener('input', function() {
            const length = this.value.length;
            counter.textContent = `${length}/500 characters`;
            
            if (length > 500) {
                counter.classList.remove('text-muted');
                counter.classList.add('text-danger');
            } else {
                counter.classList.remove('text-danger');
                counter.classList.add('text-muted');
            }
        });
    }
});

// View notice function
function viewNotice(button) {
    const title = button.getAttribute('data-notice-title');
    const content = button.getAttribute('data-notice-content');
    const author = button.getAttribute('data-notice-author');
    const role = button.getAttribute('data-notice-role');
    const date = button.getAttribute('data-notice-date');
    const audience = button.getAttribute('data-notice-audience');
    const urgent = button.getAttribute('data-notice-urgent');

    document.getElementById('viewNoticeTitle').textContent = title;
    document.getElementById('viewNoticeContent').textContent = content;
    document.getElementById('viewNoticeAuthor').textContent = author;
    document.getElementById('viewNoticeRole').textContent = role;
    document.getElementById('viewNoticeDate').textContent = date;
    document.getElementById('viewNoticeAudience').textContent = audience;
    document.getElementById('viewNoticeUrgent').textContent = urgent;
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

// Auto-refresh notices every 2 minutes
setTimeout(() => {
    window.location.reload();
}, 120000);
</script>

<?php require_once '../includes/footer.php'; ?>