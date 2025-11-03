<?php
require_once '../config.php';
require_once '../includes/auth_check.php';

// Ensure only students can access
if (!has_role(['student'])) {
    redirect('../index.php');
}

$page_title = "Feedback & Support - Admas Academy";

// Initialize variables
$error = '';
$success = '';
$feedbacks = [];

// Get student information
$student_id = $_SESSION['user_id'];
try {
    $student_stmt = $pdo->prepare("SELECT s.*, u.full_name FROM students s JOIN users u ON s.user_id = u.id WHERE s.user_id = ?");
    $student_stmt->execute([$student_id]);
    $student = $student_stmt->fetch();
    
    if (!$student) {
        $error = "Student profile not found!";
    }
} catch(PDOException $e) {
    $error = "Error loading student information: " . $e->getMessage();
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['submit_feedback'])) {
        $type = clean_input($_POST['type']);
        $subject = clean_input($_POST['subject']);
        $message = clean_input($_POST['message']);
        $rating = isset($_POST['rating']) ? clean_input($_POST['rating']) : null;
        
        // Validate inputs
        if (empty($subject) || empty($message)) {
            $error = "Please fill in all required fields.";
        } else {
            try {
                $stmt = $pdo->prepare("INSERT INTO feedback (user_id, type, subject, message, rating, status) VALUES (?, ?, ?, ?, ?, 'New')");
                $stmt->execute([$student_id, $type, $subject, $message, $rating]);
                $success = "Thank you! Your feedback has been submitted successfully.";
                
                // Clear form
                $_POST = [];
            } catch(PDOException $e) {
                $error = "Error submitting feedback: " . $e->getMessage();
            }
        }
    }
}

// Get student's previous feedback
try {
    $feedback_stmt = $pdo->prepare("
        SELECT f.*, 
               u.full_name as responded_by_name,
               DATE_FORMAT(f.created_at, '%M %d, %Y at %h:%i %p') as formatted_date,
               DATE_FORMAT(f.responded_at, '%M %d, %Y at %h:%i %p') as formatted_response_date
        FROM feedback f 
        LEFT JOIN users u ON f.responded_by = u.id 
        WHERE f.user_id = ? 
        ORDER BY f.created_at DESC
    ");
    $feedback_stmt->execute([$student_id]);
    $feedbacks = $feedback_stmt->fetchAll();
} catch(PDOException $e) {
    error_log("Feedback load error: " . $e->getMessage());
    $error = "Error loading your feedback history.";
}

require_once '../includes/header.php';
?>

<style>
.feedback-page {
    
    min-height: 100vh;
}

.feedback-card {
    border: none;
    border-radius: 20px;
    box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
    backdrop-filter: blur(10px);
    background: rgba(255, 255, 255, 0.95);
    transition: all 0.3s ease;
}

.feedback-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 20px 40px rgba(0, 0, 0, 0.15);
}

.feedback-type-card {
    border-radius: 15px;
    padding: 20px;
    text-align: center;
    transition: all 0.3s ease;
    cursor: pointer;
    border: 2px solid transparent;
}

.feedback-type-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
}

.feedback-type-card.active {
    border-color: #3498db;
    background: rgba(52, 152, 219, 0.05);
}

.type-academic { background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%); color: white; }
.type-general { background: linear-gradient(135deg, #43e97b 0%, #38f9d7 100%); color: white; }
.type-admin { background: linear-gradient(135deg, #fa709a 0%, #fee140 100%); color: white; }
.type-technical { background: linear-gradient(135deg, #a8edea 0%, #fed6e3 100%); color: #333; }

.rating-stars {
    display: flex;
    justify-content: center;
    gap: 5px;
    margin: 10px 0;
}

.star {
    font-size: 24px;
    color: #ddd;
    cursor: pointer;
    transition: all 0.2s ease;
}

.star:hover,
.star.active {
    color: #ffc107;
    transform: scale(1.2);
}

.feedback-item {
    border-left: 4px solid #3498db;
    padding: 20px;
    margin-bottom: 20px;
    border-radius: 10px;
    background: rgba(52, 152, 219, 0.05);
    transition: all 0.3s ease;
}

.feedback-item:hover {
    background: rgba(52, 152, 219, 0.1);
    transform: translateX(5px);
}

.feedback-item.resolved {
    border-left-color: #27ae60;
    background: rgba(39, 174, 96, 0.05);
}

.feedback-item.in-progress {
    border-left-color: #f39c12;
    background: rgba(243, 156, 18, 0.05);
}

.status-badge {
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 0.8rem;
    font-weight: 600;
}

.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #6c757d;
}

.upload-area {
    border: 2px dashed #dee2e6;
    border-radius: 15px;
    padding: 30px;
    text-align: center;
    transition: all 0.3s ease;
    cursor: pointer;
}

.upload-area:hover {
    border-color: #3498db;
    background: rgba(52, 152, 219, 0.05);
}

.upload-area.dragover {
    border-color: #3498db;
    background: rgba(52, 152, 219, 0.1);
}

.feature-icon {
    width: 60px;
    height: 60px;
    background: rgba(52, 152, 219, 0.1);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 15px;
}

.response-box {
    background: rgba(52, 152, 219, 0.05);
    border-left: 4px solid #3498db;
    padding: 15px;
    border-radius: 8px;
    margin-top: 15px;
}

.character-count {
    font-size: 0.8rem;
    color: #6c757d;
    text-align: right;
}

.urgency-badge {
    background: #e74c3c;
    color: white;
    padding: 4px 8px;
    border-radius: 12px;
    font-size: 0.7rem;
    margin-left: 8px;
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
    .feedback-type-card {
        margin-bottom: 15px;
    }
    
    .feature-icon {
        width: 50px;
        height: 50px;
    }
}

/* Custom scrollbar */
.feedback-history {
    max-height: 500px;
    overflow-y: auto;
}

.feedback-history::-webkit-scrollbar {
    width: 6px;
}

.feedback-history::-webkit-scrollbar-track {
    background: #f1f1f1;
    border-radius: 10px;
}

.feedback-history::-webkit-scrollbar-thumb {
    background: #c1c1c1;
    border-radius: 10px;
}

.feedback-history::-webkit-scrollbar-thumb:hover {
    background: #a8a8a8;
}
</style>

<div class="feedback-page">
    <div class="container-fluid py-4">
        <!-- Header Section -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card feedback-card bounce-in">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col-md-8">
                                <h2 class="card-title mb-2">📝 Feedback & Support Center</h2>
                                <p class="card-text text-muted mb-0">
                                    Share your thoughts, report issues, or get help from our support team
                                </p>
                                <small class="text-muted">
                                    <i class="fas fa-info-circle me-1"></i>
                                    Your feedback helps us improve the learning experience for everyone
                                </small>
                            </div>
                            <div class="col-md-4 text-end">
                                <div class="row text-center">
                                    <div class="col-4">
                                        <div class="feature-icon">
                                            <i class="fas fa-comments text-primary fa-lg"></i>
                                        </div>
                                        <small>Quick Response</small>
                                    </div>
                                    <div class="col-4">
                                        <div class="feature-icon">
                                            <i class="fas fa-shield-alt text-success fa-lg"></i>
                                        </div>
                                        <small>Secure & Private</small>
                                    </div>
                                    <div class="col-4">
                                        <div class="feature-icon">
                                            <i class="fas fa-history text-info fa-lg"></i>
                                        </div>
                                        <small>Track Status</small>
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
            <!-- Feedback Form Section -->
            <div class="col-lg-6">
                <div class="card feedback-card fade-in-up">
                    <div class="card-header bg-white">
                        <h5 class="mb-0"><i class="fas fa-edit me-2 text-primary"></i>Submit New Feedback</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" id="feedbackForm">
                            <!-- Feedback Type Selection -->
                            <div class="mb-4">
                                <label class="form-label fw-semibold">Feedback Type *</label>
                                <div class="row g-3">
                                    <div class="col-6">
                                        <div class="feedback-type-card type-academic" onclick="selectType('Academic')">
                                            <i class="fas fa-graduation-cap fa-2x mb-2"></i>
                                            <h6>Academic</h6>
                                            <small>Courses, materials, teaching</small>
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <div class="feedback-type-card type-general" onclick="selectType('General')">
                                            <i class="fas fa-comment-dots fa-2x mb-2"></i>
                                            <h6>General</h6>
                                            <small>Suggestions, ideas, comments</small>
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <div class="feedback-type-card type-admin" onclick="selectType('Administrative')">
                                            <i class="fas fa-user-tie fa-2x mb-2"></i>
                                            <h6>Administrative</h6>
                                            <small>Admissions, fees, policies</small>
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <div class="feedback-type-card type-technical" onclick="selectType('Technical')">
                                            <i class="fas fa-laptop-code fa-2x mb-2"></i>
                                            <h6>Technical</h6>
                                            <small>Website, app, system issues</small>
                                        </div>
                                    </div>
                                </div>
                                <input type="hidden" name="type" id="feedbackType" value="General" required>
                            </div>

                            <!-- Subject -->
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Subject *</label>
                                <input type="text" class="form-control" name="subject" placeholder="Brief summary of your feedback..." 
                                       value="<?php echo $_POST['subject'] ?? ''; ?>" required maxlength="255">
                                <div class="character-count">
                                    <span id="subjectCount">0</span>/255 characters
                                </div>
                            </div>

                            <!-- Rating (Optional) -->
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Rating (Optional)</label>
                                <div class="rating-stars" id="ratingStars">
                                    <?php for ($i = 1; $i <= 5; $i++): ?>
                                        <span class="star" data-rating="<?php echo $i; ?>" onclick="setRating(<?php echo $i; ?>)">
                                            <i class="far fa-star"></i>
                                        </span>
                                    <?php endfor; ?>
                                </div>
                                <input type="hidden" name="rating" id="feedbackRating" value="">
                                <small class="text-muted">How would you rate your experience regarding this matter?</small>
                            </div>

                            <!-- Message -->
                            <div class="mb-4">
                                <label class="form-label fw-semibold">Detailed Message *</label>
                                <textarea class="form-control" name="message" rows="6" 
                                          placeholder="Please provide detailed information about your feedback, issue, or suggestion..."
                                          required maxlength="2000"><?php echo $_POST['message'] ?? ''; ?></textarea>
                                <div class="character-count">
                                    <span id="messageCount">0</span>/2000 characters
                                </div>
                            </div>

                            <!-- File Upload (Optional) -->
                            <div class="mb-4">
                                <label class="form-label fw-semibold">Attach Files (Optional)</label>
                                <div class="upload-area" id="uploadArea" onclick="document.getElementById('fileInput').click()">
                                    <i class="fas fa-cloud-upload-alt fa-3x text-muted mb-3"></i>
                                    <h5>Drop files here or click to upload</h5>
                                    <p class="text-muted mb-0">Supported files: PDF, JPG, PNG, DOC (Max: 5MB each)</p>
                                </div>
                                <input type="file" id="fileInput" class="d-none" multiple accept=".pdf,.jpg,.jpeg,.png,.doc,.docx">
                                <div id="fileList" class="mt-2"></div>
                            </div>

                            <!-- Submit Button -->
                            <div class="d-grid">
                                <button type="submit" name="submit_feedback" class="btn btn-primary btn-lg">
                                    <i class="fas fa-paper-plane me-2"></i>Submit Feedback
                                </button>
                            </div>

                            <!-- Privacy Notice -->
                            <div class="mt-3 text-center">
                                <small class="text-muted">
                                    <i class="fas fa-lock me-1"></i>
                                    Your feedback is confidential and will only be seen by authorized staff members.
                                </small>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Feedback History & Guidelines -->
            <div class="col-lg-6">
                <!-- Feedback Guidelines -->
                <div class="card feedback-card mb-4 fade-in-up">
                    <div class="card-header bg-white">
                        <h5 class="mb-0"><i class="fas fa-lightbulb me-2 text-warning"></i>Feedback Guidelines</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-12 mb-3">
                                <div class="d-flex align-items-start">
                                    <i class="fas fa-check-circle text-success me-3 mt-1"></i>
                                    <div>
                                        <h6 class="mb-1">Be Specific and Clear</h6>
                                        <p class="text-muted small mb-0">Provide detailed information to help us understand and address your concern effectively.</p>
                                    </div>
                                </div>
                            </div>
                            <div class="col-12 mb-3">
                                <div class="d-flex align-items-start">
                                    <i class="fas fa-check-circle text-success me-3 mt-1"></i>
                                    <div>
                                        <h6 class="mb-1">Choose the Right Category</h6>
                                        <p class="text-muted small mb-0">Select the most appropriate type to ensure your feedback reaches the right team.</p>
                                    </div>
                                </div>
                            </div>
                            <div class="col-12 mb-3">
                                <div class="d-flex align-items-start">
                                    <i class="fas fa-check-circle text-success me-3 mt-1"></i>
                                    <div>
                                        <h6 class="mb-1">Response Time</h6>
                                        <p class="text-muted small mb-0">We typically respond within 24-48 hours for academic matters and 2-3 business days for other types.</p>
                                    </div>
                                </div>
                            </div>
                            <div class="col-12">
                                <div class="d-flex align-items-start">
                                    <i class="fas fa-check-circle text-success me-3 mt-1"></i>
                                    <div>
                                        <h6 class="mb-1">Constructive Feedback</h6>
                                        <p class="text-muted small mb-0">We appreciate constructive criticism that helps us improve our services and systems.</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Feedback History -->
                <div class="card feedback-card fade-in-up">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <h5 class="mb-0"><i class="fas fa-history me-2 text-info"></i>Your Feedback History</h5>
                        <span class="badge bg-primary"><?php echo count($feedbacks); ?> submissions</span>
                    </div>
                    <div class="card-body">
                        <div class="feedback-history">
                            <?php if (empty($feedbacks)): ?>
                                <div class="empty-state">
                                    <i class="fas fa-comment-slash fa-3x mb-3"></i>
                                    <h5>No Feedback Submitted Yet</h5>
                                    <p class="text-muted">Your feedback history will appear here once you start submitting.</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($feedbacks as $feedback): ?>
                                    <div class="feedback-item <?php echo strtolower($feedback['status']); ?>">
                                        <div class="d-flex justify-content-between align-items-start mb-2">
                                            <div>
                                                <h6 class="mb-1"><?php echo htmlspecialchars($feedback['subject']); ?></h6>
                                                <span class="badge 
                                                    <?php 
                                                        switch($feedback['type']) {
                                                            case 'Academic': echo 'bg-primary'; break;
                                                            case 'General': echo 'bg-success'; break;
                                                            case 'Administrative': echo 'bg-warning'; break;
                                                            case 'Technical': echo 'bg-info'; break;
                                                            default: echo 'bg-secondary';
                                                        }
                                                    ?> me-2">
                                                    <?php echo $feedback['type']; ?>
                                                </span>
                                                <span class="status-badge 
                                                    <?php 
                                                        switch($feedback['status']) {
                                                            case 'New': echo 'bg-secondary'; break;
                                                            case 'In Progress': echo 'bg-warning'; break;
                                                            case 'Resolved': echo 'bg-success'; break;
                                                            default: echo 'bg-secondary';
                                                        }
                                                    ?>">
                                                    <?php echo $feedback['status']; ?>
                                                </span>
                                            </div>
                                            <small class="text-muted"><?php echo $feedback['formatted_date']; ?></small>
                                        </div>
                                        
                                        <p class="mb-2"><?php echo nl2br(htmlspecialchars($feedback['message'])); ?></p>
                                        
                                        <?php if ($feedback['rating']): ?>
                                            <div class="mb-2">
                                                <small class="text-muted">Rating: </small>
                                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                                    <i class="fas fa-star <?php echo $i <= $feedback['rating'] ? 'text-warning' : 'text-muted'; ?>"></i>
                                                <?php endfor; ?>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <?php if ($feedback['response']): ?>
                                            <div class="response-box">
                                                <div class="d-flex justify-content-between align-items-start mb-2">
                                                    <strong class="text-primary">
                                                        <i class="fas fa-reply me-1"></i>
                                                        Response from <?php echo htmlspecialchars($feedback['responded_by_name']); ?>
                                                    </strong>
                                                    <small class="text-muted"><?php echo $feedback['formatted_response_date']; ?></small>
                                                </div>
                                                <p class="mb-0"><?php echo nl2br(htmlspecialchars($feedback['response'])); ?></p>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Support Contact Information -->
        <div class="row mt-4">
            <div class="col-12">
                <div class="card feedback-card fade-in-up">
                    <div class="card-body text-center">
                        <h5 class="mb-3">Need Immediate Assistance?</h5>
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <div class="feature-icon mx-auto">
                                    <i class="fas fa-phone text-primary"></i>
                                </div>
                                <h6>Phone Support</h6>
                                <p class="text-muted small mb-0">+251-988898765</p>
                                <small class="text-muted">Mon-Fri, 8:00 AM - 5:00 PM</small>
                            </div>
                            <div class="col-md-4 mb-3">
                                <div class="feature-icon mx-auto">
                                    <i class="fas fa-envelope text-success"></i>
                                </div>
                                <h6>Email Support</h6>
                                <p class="text-muted small mb-0">support@admas.edu.et</p>
                                <small class="text-muted">24/7 Response</small>
                            </div>
                            <div class="col-md-4 mb-3">
                                <div class="feature-icon mx-auto">
                                    <i class="fas fa-map-marker-alt text-danger"></i>
                                </div>
                                <h6>Visit Office</h6>
                                <p class="text-muted small mb-0">Main Campus</p>
                                <small class="text-muted">Room 101, Admin Building</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Enhanced Feedback System JavaScript
document.addEventListener('DOMContentLoaded', function() {
    initializeFeedbackSystem();
    updateCharacterCounts();
});

function initializeFeedbackSystem() {
    // Initialize type selection
    selectType('General');
    
    // Add event listeners for character counting
    document.querySelector('input[name="subject"]').addEventListener('input', updateCharacterCounts);
    document.querySelector('textarea[name="message"]').addEventListener('input', updateCharacterCounts);
    
    // Initialize file upload
    initializeFileUpload();
    
    // Add form validation
    document.getElementById('feedbackForm').addEventListener('submit', validateForm);
}

function selectType(type) {
    // Remove active class from all type cards
    document.querySelectorAll('.feedback-type-card').forEach(card => {
        card.classList.remove('active');
    });
    
    // Add active class to selected type
    const selectedCard = document.querySelector(`.feedback-type-card:contains("${type}")`);
    if (selectedCard) {
        selectedCard.classList.add('active');
    }
    
    // Set hidden input value
    document.getElementById('feedbackType').value = type;
    
    // Show appropriate guidance based on type
    showTypeGuidance(type);
}

function showTypeGuidance(type) {
    const guidance = {
        'Academic': 'For feedback related to courses, teaching methods, study materials, or academic content.',
        'General': 'For general suggestions, comments, or ideas about the school environment and services.',
        'Administrative': 'For issues related to admissions, fees, policies, or administrative procedures.',
        'Technical': 'For problems with the website, mobile app, or any technical system issues.'
    };
    
    // You could display this guidance in a tooltip or info box
    console.log(`Selected type: ${type} - ${guidance[type]}`);
}

function setRating(rating) {
    const stars = document.querySelectorAll('.star');
    stars.forEach((star, index) => {
        const icon = star.querySelector('i');
        if (index < rating) {
            icon.className = 'fas fa-star';
            star.classList.add('active');
        } else {
            icon.className = 'far fa-star';
            star.classList.remove('active');
        }
    });
    document.getElementById('feedbackRating').value = rating;
}

function updateCharacterCounts() {
    const subjectInput = document.querySelector('input[name="subject"]');
    const messageInput = document.querySelector('textarea[name="message"]');
    
    document.getElementById('subjectCount').textContent = subjectInput.value.length;
    document.getElementById('messageCount').textContent = messageInput.value.length;
    
    // Add warning colors when approaching limits
    if (subjectInput.value.length > 200) {
        document.getElementById('subjectCount').style.color = '#e74c3c';
    } else if (subjectInput.value.length > 150) {
        document.getElementById('subjectCount').style.color = '#f39c12';
    } else {
        document.getElementById('subjectCount').style.color = '#6c757d';
    }
    
    if (messageInput.value.length > 1800) {
        document.getElementById('messageCount').style.color = '#e74c3c';
    } else if (messageInput.value.length > 1500) {
        document.getElementById('messageCount').style.color = '#f39c12';
    } else {
        document.getElementById('messageCount').style.color = '#6c757d';
    }
}

function initializeFileUpload() {
    const uploadArea = document.getElementById('uploadArea');
    const fileInput = document.getElementById('fileInput');
    const fileList = document.getElementById('fileList');
    
    // Click to upload
    uploadArea.addEventListener('click', () => fileInput.click());
    
    // Drag and drop functionality
    uploadArea.addEventListener('dragover', (e) => {
        e.preventDefault();
        uploadArea.classList.add('dragover');
    });
    
    uploadArea.addEventListener('dragleave', () => {
        uploadArea.classList.remove('dragover');
    });
    
    uploadArea.addEventListener('drop', (e) => {
        e.preventDefault();
        uploadArea.classList.remove('dragover');
        fileInput.files = e.dataTransfer.files;
        updateFileList();
    });
    
    // File input change
    fileInput.addEventListener('change', updateFileList);
}

function updateFileList() {
    const fileInput = document.getElementById('fileInput');
    const fileList = document.getElementById('fileList');
    
    fileList.innerHTML = '';
    
    if (fileInput.files.length > 0) {
        Array.from(fileInput.files).forEach((file, index) => {
            const fileItem = document.createElement('div');
            fileItem.className = 'd-flex justify-content-between align-items-center p-2 border rounded mb-2';
            fileItem.innerHTML = `
                <div class="d-flex align-items-center">
                    <i class="fas fa-file text-muted me-2"></i>
                    <span class="small">${file.name}</span>
                    <small class="text-muted ms-2">(${(file.size / 1024 / 1024).toFixed(2)} MB)</small>
                </div>
                <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeFile(${index})">
                    <i class="fas fa-times"></i>
                </button>
            `;
            fileList.appendChild(fileItem);
        });
    }
}

function removeFile(index) {
    const fileInput = document.getElementById('fileInput');
    const files = Array.from(fileInput.files);
    files.splice(index, 1);
    
    // Create new FileList (simulated)
    const dataTransfer = new DataTransfer();
    files.forEach(file => dataTransfer.items.add(file));
    fileInput.files = dataTransfer.files;
    
    updateFileList();
}

function validateForm(e) {
    const subject = document.querySelector('input[name="subject"]').value.trim();
    const message = document.querySelector('textarea[name="message"]').value.trim();
    const type = document.getElementById('feedbackType').value;
    
    let isValid = true;
    let errorMessage = '';
    
    // Clear previous errors
    document.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
    
    // Validate subject
    if (subject.length < 5) {
        document.querySelector('input[name="subject"]').classList.add('is-invalid');
        isValid = false;
        errorMessage = 'Subject must be at least 5 characters long.';
    }
    
    // Validate message
    if (message.length < 10) {
        document.querySelector('textarea[name="message"]').classList.add('is-invalid');
        isValid = false;
        errorMessage = 'Please provide a detailed message (at least 10 characters).';
    }
    
    // Validate type
    if (!type) {
        isValid = false;
        errorMessage = 'Please select a feedback type.';
    }
    
    if (!isValid) {
        e.preventDefault();
        showToast(errorMessage, 'warning');
        return false;
    }
    
    // Show loading state
    const submitBtn = document.querySelector('button[name="submit_feedback"]');
    const originalText = submitBtn.innerHTML;
    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Submitting...';
    submitBtn.disabled = true;
    
    // Re-enable after 3 seconds (in case submission fails)
    setTimeout(() => {
        submitBtn.innerHTML = originalText;
        submitBtn.disabled = false;
    }, 3000);
    
    return true;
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

// Utility function to check if element contains text
Element.prototype.contains = function(text) {
    return this.textContent.includes(text);
};

// Auto-save draft functionality
function autoSaveDraft() {
    const formData = {
        type: document.getElementById('feedbackType').value,
        subject: document.querySelector('input[name="subject"]').value,
        message: document.querySelector('textarea[name="message"]').value,
        rating: document.getElementById('feedbackRating').value,
        timestamp: new Date().getTime()
    };
    
    localStorage.setItem('feedbackDraft', JSON.stringify(formData));
}

function loadDraft() {
    const draft = localStorage.getItem('feedbackDraft');
    if (draft) {
        const formData = JSON.parse(draft);
        
        // Only load if draft is less than 1 hour old
        if (new Date().getTime() - formData.timestamp < 3600000) {
            selectType(formData.type);
            document.querySelector('input[name="subject"]').value = formData.subject;
            document.querySelector('textarea[name="message"]').value = formData.message;
            if (formData.rating) setRating(parseInt(formData.rating));
            updateCharacterCounts();
            
            showToast('Draft loaded from previous session', 'info');
        } else {
            localStorage.removeItem('feedbackDraft');
        }
    }
}

// Auto-save every 30 seconds
setInterval(autoSaveDraft, 30000);

// Load draft on page load
window.addEventListener('load', loadDraft);

// Clear draft on successful submission
document.getElementById('feedbackForm').addEventListener('submit', function() {
    localStorage.removeItem('feedbackDraft');
});
</script>

<?php require_once '../includes/footer.php'; ?>