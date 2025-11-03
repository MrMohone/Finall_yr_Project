<?php
require_once '../config.php';
require_once '../includes/auth_check.php';

// Ensure only owner can access
if (!has_role(['owner'])) {
    redirect('../index.php');
}

$page_title = "Post Notice - Admas Academy";

// Initialize variables
$error = '';
$success = '';
$notices = [];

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
    
    if (isset($_POST['edit_notice'])) {
        $notice_id = clean_input($_POST['notice_id']);
        $title = clean_input($_POST['title']);
        $content = clean_input($_POST['content']);
        $target_audience = clean_input($_POST['target_audience']);
        $is_urgent = isset($_POST['is_urgent']) ? 1 : 0;
        
        try {
            $stmt = $pdo->prepare("UPDATE notices SET title = ?, content = ?, target_audience = ?, is_urgent = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
            $stmt->execute([$title, $content, $target_audience, $is_urgent, $notice_id]);
            $success = "Notice updated successfully!";
        } catch(PDOException $e) {
            $error = "Error updating notice: " . $e->getMessage();
        }
    }
    
    if (isset($_POST['delete_notice'])) {
        $notice_id = clean_input($_POST['notice_id']);
        
        try {
            $stmt = $pdo->prepare("DELETE FROM notices WHERE id = ?");
            $stmt->execute([$notice_id]);
            $success = "Notice deleted successfully!";
        } catch(PDOException $e) {
            $error = "Error deleting notice: " . $e->getMessage();
        }
    }
    
    if (isset($_POST['bulk_action'])) {
        $action = clean_input($_POST['bulk_action']);
        $selected_notices = $_POST['selected_notices'] ?? [];
        
        if (empty($selected_notices)) {
            $error = "Please select at least one notice to perform the action.";
        } else {
            try {
                $placeholders = str_repeat('?,', count($selected_notices) - 1) . '?';
                
                if ($action === 'delete') {
                    $stmt = $pdo->prepare("DELETE FROM notices WHERE id IN ($placeholders)");
                    $stmt->execute($selected_notices);
                    $success = count($selected_notices) . " notice(s) deleted successfully!";
                } elseif ($action === 'mark_urgent') {
                    $stmt = $pdo->prepare("UPDATE notices SET is_urgent = 1, updated_at = CURRENT_TIMESTAMP WHERE id IN ($placeholders)");
                    $stmt->execute($selected_notices);
                    $success = count($selected_notices) . " notice(s) marked as urgent!";
                } elseif ($action === 'mark_normal') {
                    $stmt = $pdo->prepare("UPDATE notices SET is_urgent = 0, updated_at = CURRENT_TIMESTAMP WHERE id IN ($placeholders)");
                    $stmt->execute($selected_notices);
                    $success = count($selected_notices) . " notice(s) marked as normal!";
                }
            } catch(PDOException $e) {
                $error = "Error performing bulk action: " . $e->getMessage();
            }
        }
    }
}

// Handle search and filters
$search = $_GET['search'] ?? '';
$audience_filter = $_GET['audience'] ?? '';
$urgency_filter = $_GET['urgency'] ?? '';

// Build query for fetching notices
$query = "SELECT n.*, u.full_name as posted_by_name 
          FROM notices n 
          JOIN users u ON n.posted_by = u.id 
          WHERE 1=1";

$params = [];

if (!empty($search)) {
    $query .= " AND (n.title LIKE ? OR n.content LIKE ?)";
    $search_term = "%$search%";
    $params = array_merge($params, [$search_term, $search_term]);
}

if (!empty($audience_filter)) {
    $query .= " AND n.target_audience = ?";
    $params[] = $audience_filter;
}

if (!empty($urgency_filter)) {
    if ($urgency_filter === 'urgent') {
        $query .= " AND n.is_urgent = 1";
    } elseif ($urgency_filter === 'normal') {
        $query .= " AND n.is_urgent = 0";
    }
}

$query .= " ORDER BY n.created_at DESC";

// Fetch notices
try {
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $notices = $stmt->fetchAll();
} catch(PDOException $e) {
    $error = "Error fetching notices: " . $e->getMessage();
    $notices = [];
}

// Get statistics
try {
    $total_notices = $pdo->query("SELECT COUNT(*) FROM notices")->fetchColumn();
    $urgent_notices = $pdo->query("SELECT COUNT(*) FROM notices WHERE is_urgent = 1")->fetchColumn();
    $today_notices = $pdo->query("SELECT COUNT(*) FROM notices WHERE DATE(created_at) = CURDATE()")->fetchColumn();
    $weekly_notices = $pdo->query("SELECT COUNT(*) FROM notices WHERE YEARWEEK(created_at) = YEARWEEK(CURDATE())")->fetchColumn();
} catch(PDOException $e) {
    $total_notices = $urgent_notices = $today_notices = $weekly_notices = 0;
}

require_once '../includes/header.php';
?>

<style>
.notice-card {
    border: none;
    border-radius: 15px;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
    transition: all 0.3s ease;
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

.notice-card-normal {
    border-left-color: #3498db;
}

.stat-card {
    border: none;
    border-radius: 12px;
    transition: all 0.3s ease;
}

.stat-card:hover {
    transform: translateY(-3px);
}

.bulk-actions {
    background: #f8f9fa;
    border-radius: 10px;
    padding: 15px;
    margin-bottom: 20px;
}

.notice-content {
    max-height: 150px;
    overflow: hidden;
    position: relative;
}

.notice-content.expanded {
    max-height: none;
}

.read-more {
    position: absolute;
    bottom: 0;
    left: 0;
    right: 0;
    background: linear-gradient(transparent, white);
    padding: 20px 0 5px 0;
    text-align: center;
}

.audience-badge {
    border-radius: 8px;
    padding: 5px 10px;
    font-size: 0.75rem;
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
</style>

<div class="row">
    <!-- Header Section -->
    <div class="col-12 mb-4">
        <div class="card bg-gradient-primary notice-card">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h3 class="card-title mb-2">📢 Notice Management System</h3>
                        <p class="card-text opacity-75 mb-0">
                            Create and manage announcements for Admas Academy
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
                                    <h4 class="mb-0"><?php echo $total_notices; ?></h4>
                                    <small>Total</small>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0"><?php echo $urgent_notices; ?></h4>
                                    <small>Urgent</small>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0"><?php echo $today_notices; ?></h4>
                                    <small>Today</small>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0"><?php echo $weekly_notices; ?></h4>
                                    <small>This Week</small>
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
                        <h6 class="card-title text-muted mb-2">Total Notices</h6>
                        <h3 class="mb-0 text-primary"><?php echo $total_notices; ?></h3>
                        <small class="text-muted">All announcements</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-bullhorn fa-2x text-primary opacity-25"></i>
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
                        <h6 class="card-title text-muted mb-2">Urgent Notices</h6>
                        <h3 class="mb-0 text-danger"><?php echo $urgent_notices; ?></h3>
                        <small class="text-muted">Require immediate attention</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-exclamation-triangle fa-2x text-danger opacity-25"></i>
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
                        <h6 class="card-title text-muted mb-2">Today's Notices</h6>
                        <h3 class="mb-0 text-success"><?php echo $today_notices; ?></h3>
                        <small class="text-muted">Posted today</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-calendar-day fa-2x text-success opacity-25"></i>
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
                        <h6 class="card-title text-muted mb-2">Weekly Notices</h6>
                        <h3 class="mb-0 text-info"><?php echo $weekly_notices; ?></h3>
                        <small class="text-muted">This week's activity</small>
                    </div>
                    <div class="flex-shrink-0">
                        <i class="fas fa-calendar-week fa-2x text-info opacity-25"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <!-- Post Notice Form -->
    <div class="col-lg-4 mb-4">
        <div class="card notice-card">
            <div class="card-header bg-primary text-white py-3">
                <h6 class="mb-0">
                    <i class="fas fa-plus me-2"></i>Create New Notice
                </h6>
            </div>
            <div class="card-body">
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label">Notice Title *</label>
                        <input type="text" class="form-control" name="title" placeholder="Enter notice title..." required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Notice Content *</label>
                        <textarea class="form-control" name="content" rows="6" placeholder="Enter notice content..." required></textarea>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Target Audience *</label>
                        <select class="form-select" name="target_audience" required>
                            <option value="All">All Users</option>
                            <option value="Teachers">Teachers Only</option>
                            <option value="Students">Students Only</option>
                            
                            <option value="Staff">Staff Only</option>
                        </select>
                    </div>
                    
                    <div class="mb-3 form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="is_urgent" id="is_urgent">
                        <label class="form-check-label" for="is_urgent">
                            <i class="fas fa-exclamation-triangle me-1 text-danger"></i>
                            Mark as Urgent
                        </label>
                    </div>
                    
                    <button type="submit" name="post_notice" class="btn btn-primary w-100">
                        <i class="fas fa-paper-plane me-1"></i>Publish Notice
                    </button>
                </form>
            </div>
        </div>
        
        <!-- Quick Templates -->
        <div class="card notice-card mt-4">
            <div class="card-header bg-info text-white py-3">
                <h6 class="mb-0">
                    <i class="fas fa-magic me-2"></i>Quick Templates
                </h6>
            </div>
            <div class="card-body">
                <div class="d-grid gap-2">
                    <button type="button" class="btn btn-outline-info btn-sm" onclick="loadTemplate('holiday')">
                        <i class="fas fa-umbrella-beach me-1"></i>Holiday Announcement
                    </button>
                    <button type="button" class="btn btn-outline-info btn-sm" onclick="loadTemplate('meeting')">
                        <i class="fas fa-users me-1"></i>Staff Meeting
                    </button>
                    <button type="button" class="btn btn-outline-info btn-sm" onclick="loadTemplate('exam')">
                        <i class="fas fa-graduation-cap me-1"></i>Exam Schedule
                    </button>
                    <button type="button" class="btn btn-outline-info btn-sm" onclick="loadTemplate('event')">
                        <i class="fas fa-calendar-alt me-1"></i>School Event
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Notices List -->
    <div class="col-lg-8">
        <!-- Bulk Actions & Filters -->
        <div class="bulk-actions mb-4">
            <div class="row align-items-center">
                <div class="col-md-4">
                    <form method="GET" class="row g-2">
                        <div class="col-12">
                            <div class="input-group">
                                <input type="text" class="form-control" name="search" placeholder="Search notices..." value="<?php echo htmlspecialchars($search); ?>">
                                <button class="btn btn-outline-primary" type="submit">
                                    <i class="fas fa-search"></i>
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
                <div class="col-md-4">
                    <form method="GET" class="row g-2">
                        <div class="col-6">
                            <select class="form-select" name="audience" onchange="this.form.submit()">
                                <option value="">All Audiences</option>
                                <option value="All" <?php echo $audience_filter === 'All' ? 'selected' : ''; ?>>All Users</option>
                                <option value="Teachers" <?php echo $audience_filter === 'Teachers' ? 'selected' : ''; ?>>Teachers</option>
                                <option value="Students" <?php echo $audience_filter === 'Students' ? 'selected' : ''; ?>>Students</option>
                                
                                <option value="Staff" <?php echo $audience_filter === 'Staff' ? 'selected' : ''; ?>>Staff</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <select class="form-select" name="urgency" onchange="this.form.submit()">
                                <option value="">All Types</option>
                                <option value="urgent" <?php echo $urgency_filter === 'urgent' ? 'selected' : ''; ?>>Urgent Only</option>
                                <option value="normal" <?php echo $urgency_filter === 'normal' ? 'selected' : ''; ?>>Normal Only</option>
                            </select>
                        </div>
                    </form>
                </div>
                <div class="col-md-4">
                    <form method="POST" class="row g-2">
                        <div class="col-8">
                            <select class="form-select" name="bulk_action">
                                <option value="">Bulk Actions</option>
                                <option value="mark_urgent">Mark as Urgent</option>
                                <option value="mark_normal">Mark as Normal</option>
                                <option value="delete">Delete Selected</option>
                            </select>
                        </div>
                        <div class="col-4">
                            <button type="submit" class="btn btn-warning w-100">Apply</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Notices Grid -->
        <div class="row">
            <?php if (empty($notices)): ?>
                <div class="col-12">
                    <div class="empty-state">
                        <i class="fas fa-bullhorn fa-3x text-muted mb-3"></i>
                        <h5 class="text-muted">No Notices Found</h5>
                        <p class="text-muted">Create your first notice to get started.</p>
                        <a href="#create-notice" class="btn btn-primary">
                            <i class="fas fa-plus me-1"></i>Create Notice
                        </a>
                    </div>
                </div>
            <?php else: ?>
                <?php foreach ($notices as $notice): ?>
                    <div class="col-12 mb-4">
                        <div class="card notice-card <?php echo $notice['is_urgent'] ? 'notice-card-urgent' : 'notice-card-normal'; ?>">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-start mb-3">
                                    <div class="flex-grow-1">
                                        <h5 class="card-title mb-1">
                                            <?php echo htmlspecialchars($notice['title']); ?>
                                            <?php if ($notice['is_urgent']): ?>
                                                <span class="badge bg-danger ms-2">
                                                    <i class="fas fa-exclamation-triangle me-1"></i>URGENT
                                                </span>
                                            <?php endif; ?>
                                        </h5>
                                        <div class="d-flex align-items-center gap-2 mb-2">
                                            <span class="audience-badge bg-<?php 
                                                switch($notice['target_audience']) {
                                                    case 'Teachers': echo 'warning'; break;
                                                    case 'Students': echo 'info'; break;
                                                    case 'Parents': echo 'success'; break;
                                                    case 'Staff': echo 'secondary'; break;
                                                    default: echo 'primary';
                                                }
                                            ?> text-white">
                                                <i class="fas fa-users me-1"></i>
                                                <?php echo $notice['target_audience']; ?>
                                            </span>
                                            <small class="text-muted">
                                                <i class="fas fa-user me-1"></i>
                                                <?php echo htmlspecialchars($notice['posted_by_name']); ?>
                                            </small>
                                            <small class="text-muted">
                                                <i class="fas fa-clock me-1"></i>
                                                <?php echo format_date($notice['created_at']); ?>
                                            </small>
                                        </div>
                                    </div>
                                    <div class="flex-shrink-0">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="selected_notices[]" value="<?php echo $notice['id']; ?>">
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="notice-content" id="content-<?php echo $notice['id']; ?>">
                                    <p class="card-text"><?php echo nl2br(htmlspecialchars($notice['content'])); ?></p>
                                    <?php if (strlen($notice['content']) > 300): ?>
                                        <div class="read-more">
                                            <button type="button" class="btn btn-sm btn-outline-primary" onclick="toggleContent(<?php echo $notice['id']; ?>)">
                                                Read More
                                            </button>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="mt-3 pt-3 border-top">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <small class="text-muted">
                                            Last updated: <?php echo format_date($notice['updated_at']); ?>
                                        </small>
                                        <div class="btn-group btn-group-sm">
                                            <button class="btn btn-outline-primary" 
                                                    data-bs-toggle="modal" 
                                                    data-bs-target="#editNoticeModal"
                                                    data-notice-id="<?php echo $notice['id']; ?>"
                                                    data-title="<?php echo htmlspecialchars($notice['title']); ?>"
                                                    data-content="<?php echo htmlspecialchars($notice['content']); ?>"
                                                    data-target-audience="<?php echo $notice['target_audience']; ?>"
                                                    data-is-urgent="<?php echo $notice['is_urgent']; ?>"
                                                    onclick="editNotice(this)">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <button class="btn btn-outline-danger" 
                                                    data-bs-toggle="modal" 
                                                    data-bs-target="#deleteNoticeModal"
                                                    data-notice-id="<?php echo $notice['id']; ?>"
                                                    data-title="<?php echo htmlspecialchars($notice['title']); ?>"
                                                    onclick="deleteNotice(this)">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- Pagination -->
        <div class="row mt-4">
            <div class="col-md-6">
                <p class="text-muted">
                    Showing <?php echo count($notices); ?> notice(s)
                    <?php if (!empty($search)): ?>
                        for "<?php echo htmlspecialchars($search); ?>"
                    <?php endif; ?>
                </p>
            </div>
            <div class="col-md-6">
                <nav aria-label="Notice pagination">
                    <ul class="pagination justify-content-end">
                        <li class="page-item disabled">
                            <a class="page-link" href="#" tabindex="-1">Previous</a>
                        </li>
                        <li class="page-item active"><a class="page-link" href="#">1</a></li>
                        <li class="page-item"><a class="page-link" href="#">2</a></li>
                        <li class="page-item"><a class="page-link" href="#">3</a></li>
                        <li class="page-item">
                            <a class="page-link" href="#">Next</a>
                        </li>
                    </ul>
                </nav>
            </div>
        </div>
    </div>
</div>

<!-- Edit Notice Modal -->
<div class="modal fade" id="editNoticeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" id="edit_notice_id" name="notice_id">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-edit me-2"></i>Edit Notice
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Notice Title *</label>
                        <input type="text" class="form-control" id="edit_title" name="title" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Notice Content *</label>
                        <textarea class="form-control" id="edit_content" name="content" rows="6" required></textarea>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Target Audience *</label>
                        <select class="form-select" id="edit_target_audience" name="target_audience" required>
                            <option value="All">All Users</option>
                            <option value="Teachers">Teachers Only</option>
                            <option value="Students">Students Only</option>
                            
                            <option value="Staff">Staff Only</option>
                        </select>
                    </div>
                    
                    <div class="mb-3 form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="is_urgent" id="edit_is_urgent">
                        <label class="form-check-label" for="edit_is_urgent">
                            <i class="fas fa-exclamation-triangle me-1 text-danger"></i>
                            Mark as Urgent
                        </label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="edit_notice" class="btn btn-primary">Update Notice</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Delete Notice Modal -->
<div class="modal fade" id="deleteNoticeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" id="delete_notice_id" name="notice_id">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-trash me-2"></i>Delete Notice
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to delete the notice:</p>
                    <p><strong id="delete_notice_title"></strong></p>
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        This action cannot be undone. The notice will be permanently deleted.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="delete_notice" class="btn btn-danger">Delete Notice</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Enhanced Notice Management Functionality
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

    // Auto-submit search on enter
    document.querySelector('input[name="search"]')?.addEventListener('keypress', function(e) {
        if (e.key === 'Enter') {
            this.form.submit();
        }
    });
});

// Toggle content visibility
function toggleContent(noticeId) {
    const content = document.getElementById(`content-${noticeId}`);
    const button = content.querySelector('.read-more button');
    
    if (content.classList.contains('expanded')) {
        content.classList.remove('expanded');
        button.textContent = 'Read More';
    } else {
        content.classList.add('expanded');
        button.textContent = 'Show Less';
    }
}

// Edit notice function
function editNotice(button) {
    const noticeId = button.getAttribute('data-notice-id');
    const title = button.getAttribute('data-title');
    const content = button.getAttribute('data-content');
    const targetAudience = button.getAttribute('data-target-audience');
    const isUrgent = button.getAttribute('data-is-urgent');

    document.getElementById('edit_notice_id').value = noticeId;
    document.getElementById('edit_title').value = title;
    document.getElementById('edit_content').value = content;
    document.getElementById('edit_target_audience').value = targetAudience;
    document.getElementById('edit_is_urgent').checked = isUrgent === '1';
}

// Delete notice function
function deleteNotice(button) {
    const noticeId = button.getAttribute('data-notice-id');
    const title = button.getAttribute('data-title');
    
    document.getElementById('delete_notice_id').value = noticeId;
    document.getElementById('delete_notice_title').textContent = title;
}

// Quick templates
function loadTemplate(type) {
    const templates = {
        holiday: {
            title: 'School Holiday Announcement',
            content: 'Dear Students, Parents, and Staff,\n\nThis is to inform you that the school will be closed for [Holiday Name] from [Start Date] to [End Date]. Regular classes will resume on [Resumption Date].\n\nPlease plan accordingly and enjoy the holiday break.\n\nBest regards,\nSchool Administration',
            audience: 'All',
            urgent: false
        },
        meeting: {
            title: 'Staff Meeting Announcement',
            content: 'Attention All Staff Members,\n\nThere will be a staff meeting on [Date] at [Time] in the [Location].\n\nAgenda:\n1. [Agenda Item 1]\n2. [Agenda Item 2]\n3. [Agenda Item 3]\n\nYour attendance is mandatory. Please come prepared.\n\nThank you.',
            audience: 'Teachers',
            urgent: false
        },
        exam: {
            title: 'Final Examination Schedule',
            content: 'Dear Students and Parents,\n\nThe final examination schedule for the academic year [Year] is now available.\n\nKey Dates:\n- Start Date: [Date]\n- End Date: [Date]\n- Result Declaration: [Date]\n\nPlease ensure you are well-prepared and follow the examination guidelines.\n\nGood luck!',
            audience: 'Students',
            urgent: true
        },
        event: {
            title: 'Annual Sports Day Event',
            content: 'Get ready for our Annual Sports Day!\n\nDate: [Date]\nTime: [Time]\nVenue: School Grounds\n\nEvents include:\n- Track and Field\n- Team Sports\n- Fun Activities\n\nAll students are encouraged to participate. Parents are welcome to attend and cheer for our athletes!\n\nLet\'s make this event memorable!',
            audience: 'All',
            urgent: false
        }
    };

    const template = templates[type];
    if (template) {
        document.querySelector('input[name="title"]').value = template.title;
        document.querySelector('textarea[name="content"]').value = template.content;
        document.querySelector('select[name="target_audience"]').value = template.audience;
        document.getElementById('is_urgent').checked = template.urgent;
        
        // Scroll to form
        document.querySelector('input[name="title"]').scrollIntoView({ behavior: 'smooth' });
        document.querySelector('input[name="title"]').focus();
        
        showToast(`"${type.replace(/_/g, ' ')}" template loaded!`, 'success');
    }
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

// Character counter for content
document.querySelector('textarea[name="content"]')?.addEventListener('input', function() {
    const charCount = this.value.length;
    const counter = this.parentElement.querySelector('.char-counter') || 
                   document.createElement('small');
    
    if (!this.parentElement.querySelector('.char-counter')) {
        counter.className = 'char-counter text-muted mt-1';
        this.parentElement.appendChild(counter);
    }
    
    counter.textContent = `${charCount} characters`;
    
    if (charCount > 1000) {
        counter.className = 'char-counter text-warning mt-1';
    } else {
        counter.className = 'char-counter text-muted mt-1';
    }
});
</script>

<?php require_once '../includes/footer.php'; ?>