<?php
require_once '../config.php';
require_once '../includes/auth_check.php';

// Ensure only teachers can access
if (!has_role(['teacher'])) {
    redirect('../index.php');
}

$page_title = "Upload Study Materials - Admas Academy";

// Initialize variables
$error = '';
$success = '';
$uploaded_files = [];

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

// Get teacher's subjects
try {
    $subjects_stmt = $pdo->prepare("
        SELECT DISTINCT s.id, s.subject_name, s.subject_code, s.grade_level 
        FROM subjects s 
        JOIN section_subjects ss ON s.id = ss.subject_id 
        WHERE ss.teacher_id = ? 
        ORDER BY s.grade_level, s.subject_name
    ");
    $subjects_stmt->execute([$teacher['id']]);
    $teacher_subjects = $subjects_stmt->fetchAll();
} catch(PDOException $e) {
    $error = "Error loading subjects: " . $e->getMessage();
    $teacher_subjects = [];
}

// Handle file upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_material'])) {
    $title = clean_input($_POST['title']);
    $description = clean_input($_POST['description']);
    $subject_id = clean_input($_POST['subject_id']);
    $material_type = clean_input($_POST['material_type']);
    
    // Validate inputs
    if (empty($title) || empty($subject_id)) {
        $error = "Please fill in all required fields.";
    } elseif (!isset($_FILES['study_file']) || $_FILES['study_file']['error'] === UPLOAD_ERR_NO_FILE) {
        $error = "Please select a file to upload.";
    } else {
        $file = $_FILES['study_file'];
        
        // File validation
        $allowed_types = [
            'pdf' => 'application/pdf',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'ppt' => 'application/vnd.ms-powerpoint',
            'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'mp4' => 'video/mp4',
            'avi' => 'video/x-msvideo',
            'mov' => 'video/quicktime',
            'txt' => 'text/plain',
            'zip' => 'application/zip'
        ];
        
        $max_file_size = 50 * 1024 * 1024; // 50MB
        
        $file_extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $file_type = $file['type'];
        
        if ($file['size'] > $max_file_size) {
            $error = "File size exceeds the maximum limit of 50MB.";
        } elseif (!in_array($file_extension, array_keys($allowed_types)) || !in_array($file_type, $allowed_types)) {
            $error = "Invalid file type. Allowed types: PDF, DOC, DOCX, PPT, PPTX, JPG, PNG, MP4, AVI, MOV, TXT, ZIP";
        } else {
            try {
                // Create uploads directory if it doesn't exist
                $upload_dir = "../assets/uploads/study_materials/";
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }
                
                // Generate unique filename
                $filename = uniqid() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $file['name']);
                $target_file = $upload_dir . $filename;
                
                if (move_uploaded_file($file['tmp_name'], $target_file)) {
                    // Insert into database
                    $insert_stmt = $pdo->prepare("
                        INSERT INTO study_materials (title, description, file_path, file_type, subject_id, uploaded_by) 
                        VALUES (?, ?, ?, ?, ?, ?)
                    ");
                    $insert_stmt->execute([
                        $title, 
                        $description, 
                        $filename, 
                        $material_type ?: $file_extension, 
                        $subject_id, 
                        $teacher['id']
                    ]);
                    
                    $success = "Study material uploaded successfully!";
                    
                    // Clear form
                    $_POST = [];
                } else {
                    $error = "Sorry, there was an error uploading your file.";
                }
            } catch(PDOException $e) {
                $error = "Database error: " . $e->getMessage();
            }
        }
    }
}

// Get teacher's uploaded materials
try {
    $materials_stmt = $pdo->prepare("
        SELECT sm.*, s.subject_name, s.subject_code, s.grade_level,
               COUNT(DISTINCT sm2.id) as total_materials
        FROM study_materials sm 
        JOIN subjects s ON sm.subject_id = s.id 
        LEFT JOIN study_materials sm2 ON sm.uploaded_by = sm2.uploaded_by
        WHERE sm.uploaded_by = ? 
        GROUP BY sm.id
        ORDER BY sm.uploaded_at DESC
    ");
    $materials_stmt->execute([$teacher['id']]);
    $uploaded_files = $materials_stmt->fetchAll();
    
    // Get total materials count
    $total_materials = count($uploaded_files);
    
    // Get materials by type
    $materials_by_type = [];
    foreach ($uploaded_files as $material) {
        $type = $material['file_type'];
        if (!isset($materials_by_type[$type])) {
            $materials_by_type[$type] = 0;
        }
        $materials_by_type[$type]++;
    }
    
} catch(PDOException $e) {
    $error = "Error loading uploaded materials: " . $e->getMessage();
    $uploaded_files = [];
}

require_once '../includes/header.php';
?>

<style>
.upload-page {
   
    min-height: 100vh;
}

.upload-card {
    border: none;
    border-radius: 20px;
    box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
    backdrop-filter: blur(10px);
   
    transition: all 0.3s ease;
}

.upload-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 20px 40px rgba(0, 0, 0, 0.15);
}

.upload-header {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border-radius: 20px 20px 0 0;
    color: white;
    padding: 25px;
}

.upload-area {
    border: 3px dashed #667eea;
    border-radius: 15px;
    padding: 40px 20px;
    text-align: center;
    background: rgba(102, 126, 234, 0.05);
    transition: all 0.3s ease;
    cursor: pointer;
}

.upload-area:hover {
    background: rgba(102, 126, 234, 0.1);
    border-color: #5a67d8;
}

.upload-area.dragover {
    background: rgba(102, 126, 234, 0.2);
    border-color: #4c51bf;
    transform: scale(1.02);
}

.file-preview {
    background: #f8f9fa;
    border-radius: 10px;
    padding: 15px;
    margin-top: 15px;
    display: none;
}

.file-icon {
    width: 50px;
    height: 50px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.5rem;
    margin-right: 15px;
}

.file-icon.pdf { background: #ff4757; color: white; }
.file-icon.doc { background: #2ed573; color: white; }
.file-icon.pptx { background: #ffa502; color: white; }
.file-icon.image { background: #3742fa; color: white; }
.file-icon.video { background: #5352ed; color: white; }
.file-icon.other { background: #747d8c; color: white; }

.material-card {
    border: none;
    border-radius: 15px;
    box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
    transition: all 0.3s ease;
    margin-bottom: 20px;
}

.material-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 8px 25px rgba(0, 0, 0, 0.12);
}

.stats-card {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border: none;
    border-radius: 15px;
    padding: 25px;
}

.glass-effect {
    background: rgba(255, 255, 255, 0.1);
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.2);
}

.progress-ring {
    width: 80px;
    height: 80px;
}

.progress-ring-circle {
    transform: rotate(-90deg);
    transform-origin: 50% 50%;
}

.btn-upload {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border: none;
    border-radius: 10px;
    padding: 12px 30px;
    font-weight: 600;
    color: white;
    transition: all 0.3s ease;
}

.btn-upload:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(102, 126, 234, 0.3);
    color: white;
}

.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #6c757d;
}

.type-badge {
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 0.75rem;
    font-weight: 600;
}

.badge-pdf { background: #ffeaa7; color: #e17055; }
.badge-doc { background: #a29bfe; color: white; }
.badge-ppt { background: #fd79a8; color: white; }
.badge-image { background: #74b9ff; color: white; }
.badge-video { background: #55efc4; color: #2d3436; }
.badge-other { background: #dfe6e9; color: #636e72; }

.upload-features {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 15px;
    margin-top: 20px;
}

.feature-item {
    background: rgba(255, 255, 255, 0.1);
    padding: 15px;
    border-radius: 10px;
    text-align: center;
    transition: all 0.3s ease;
    color: white;
}

.feature-item:hover {
    background: rgba(255, 255, 255, 0.2);
    transform: translateY(-3px);
}

.file-input-wrapper {
    position: relative;
    overflow: hidden;
    display: inline-block;
}

.file-input-wrapper input[type=file] {
    position: absolute;
    left: 0;
    top: 0;
    opacity: 0;
    cursor: pointer;
    width: 100%;
    height: 100%;
}

.upload-progress {
    display: none;
    margin-top: 15px;
}

.upload-success {
    background: rgba(46, 204, 113, 0.1);
    border: 1px solid #27ae60;
    border-radius: 10px;
    padding: 15px;
    margin-top: 15px;
    display: none;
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

.pulse {
    animation: pulse 2s infinite;
}

@keyframes pulse {
    0% { transform: scale(1); }
    50% { transform: scale(1.05); }
    100% { transform: scale(1); }
}

/* Responsive adjustments */
@media (max-width: 768px) {
    .upload-area {
        padding: 30px 15px;
    }
    
    .upload-features {
        grid-template-columns: repeat(2, 1fr);
    }
    
    .file-icon {
        width: 40px;
        height: 40px;
        font-size: 1.2rem;
    }
}

/* Custom file type colors */
.file-type-indicator {
    width: 8px;
    height: 100%;
    position: absolute;
    left: 0;
    top: 0;
    border-radius: 15px 0 0 15px;
}

.file-type-pdf { background: #ff4757; }
.file-type-doc { background: #2ed573; }
.file-type-ppt { background: #ffa502; }
.file-type-image { background: #3742fa; }
.file-type-video { background: #5352ed; }
.file-type-other { background: #747d8c; }
</style>

<div class="upload-page">
    <div class="container-fluid py-4">
        <!-- Header Section -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card upload-card bounce-in">
                    <div class="upload-header">
                        <div class="row align-items-center">
                            <div class="col-md-8">
                                <h2 class="mb-2"><i class="fas fa-cloud-upload-alt me-2"></i>Upload Study Materials</h2>
                                <p class="mb-0 opacity-75">Share notes, assignments, and resources with your students</p>
                            </div>
                            <div class="col-md-4 text-end">
                                <div class="glass-effect rounded p-3">
                                    <h4 class="mb-0"><?php echo $total_materials; ?></h4>
                                    <small>Total Materials Uploaded</small>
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
            <!-- Left Column - Upload Form & Statistics -->
            <div class="col-lg-8">
                <!-- Upload Form -->
                <div class="card upload-card mb-4 fade-in-up">
                    <div class="card-body">
                        <h5 class="card-title mb-4"><i class="fas fa-upload me-2 text-primary"></i>Upload New Material</h5>
                        
                        <form method="POST" enctype="multipart/form-data" id="uploadForm">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Title <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" name="title" value="<?php echo $_POST['title'] ?? ''; ?>" required placeholder="Enter material title">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Subject <span class="text-danger">*</span></label>
                                        <select class="form-select" name="subject_id" required>
                                            <option value="">Select Subject</option>
                                            <?php foreach($teacher_subjects as $subject): ?>
                                                <option value="<?php echo $subject['id']; ?>" <?php echo ($_POST['subject_id'] ?? '') == $subject['id'] ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($subject['subject_name']); ?> (<?php echo $subject['grade_level']; ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Description</label>
                                <textarea class="form-control" name="description" rows="3" placeholder="Describe the material (optional)"><?php echo $_POST['description'] ?? ''; ?></textarea>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Material Type</label>
                                        <select class="form-select" name="material_type">
                                            <option value="">Auto-detect</option>
                                            <option value="Notes" <?php echo ($_POST['material_type'] ?? '') == 'Notes' ? 'selected' : ''; ?>>Class Notes</option>
                                            <option value="Assignment" <?php echo ($_POST['material_type'] ?? '') == 'Assignment' ? 'selected' : ''; ?>>Assignment</option>
                                            <option value="Worksheet" <?php echo ($_POST['material_type'] ?? '') == 'Worksheet' ? 'selected' : ''; ?>>Worksheet</option>
                                            <option value="Presentation" <?php echo ($_POST['material_type'] ?? '') == 'Presentation' ? 'selected' : ''; ?>>Presentation</option>
                                            <option value="Video" <?php echo ($_POST['material_type'] ?? '') == 'Video' ? 'selected' : ''; ?>>Video Lesson</option>
                                            <option value="Resource" <?php echo ($_POST['material_type'] ?? '') == 'Resource' ? 'selected' : ''; ?>>Study Resource</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">File <span class="text-danger">*</span></label>
                                        <div class="file-input-wrapper">
                                            <div class="upload-area" id="uploadArea">
                                                <i class="fas fa-cloud-upload-alt fa-3x text-primary mb-3"></i>
                                                <h5>Choose File or Drag & Drop</h5>
                                                <p class="text-muted mb-2">Max file size: 50MB</p>
                                                <small class="text-muted">Supported: PDF, DOC, PPT, Images, Videos, ZIP</small>
                                                <input type="file" name="study_file" id="studyFile" required>
                                            </div>
                                        </div>
                                        <div class="file-preview" id="filePreview">
                                            <div class="d-flex align-items-center">
                                                <div class="file-icon" id="fileIcon">
                                                    <i class="fas fa-file"></i>
                                                </div>
                                                <div class="flex-grow-1">
                                                    <h6 class="mb-1" id="fileName">File Name</h6>
                                                    <small class="text-muted" id="fileSize">File Size</small>
                                                </div>
                                                <button type="button" class="btn btn-sm btn-outline-danger" onclick="clearFile()">
                                                    <i class="fas fa-times"></i>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Upload Progress -->
                            <div class="upload-progress" id="uploadProgress">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span>Uploading...</span>
                                    <span id="progressPercent">0%</span>
                                </div>
                                <div class="progress">
                                    <div class="progress-bar progress-bar-striped progress-bar-animated" id="progressBar" style="width: 0%"></div>
                                </div>
                            </div>
                            
                            <!-- Upload Success -->
                            <div class="upload-success" id="uploadSuccess">
                                <div class="d-flex align-items-center">
                                    <i class="fas fa-check-circle text-success me-2"></i>
                                    <span>File uploaded successfully!</span>
                                </div>
                            </div>
                            
                            <div class="mt-4">
                                <button type="submit" name="upload_material" class="btn btn-upload btn-lg">
                                    <i class="fas fa-upload me-2"></i>Upload Material
                                </button>
                                <button type="reset" class="btn btn-outline-secondary btn-lg ms-2">
                                    <i class="fas fa-redo me-2"></i>Reset Form
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Upload Features -->
<div class="card upload-card fade-in-up" style="background: linear-gradient(135deg, #e3f2fd 0%, #bbdefb 100%); border: none;">
    <div class="card-body">
        <h5 class="card-title mb-3"><i class="fas fa-lightbulb me-2 text-primary"></i>Quick Upload Tips</h5>
        <div class="upload-features">
            <div class="feature-item">
                <i class="fas fa-file-pdf fa-2x mb-2 text-danger"></i>
                <div class="text-danger">PDF Notes</div>
                <small class="text-danger">Class notes & handouts</small>
            </div>
            <div class="feature-item">
                <i class="fas fa-video fa-2x mb-2 text-primary"></i>
                <div class="text-primary">Video Lessons</div>
                <small class="text-primary">Recorded lectures</small>
            </div>
            <div class="feature-item">
                <i class="fas fa-tasks fa-2x mb-2 text-success"></i>
                <div class="text-success" >Assignments</div>
                <small class="text-success">Homework & projects</small>
            </div>
            <div class="feature-item">
                <i class="fas fa-images fa-2x mb-2 text-info"></i>
                <div class="text-info">Study Guides</div>
                <small class="text-info">Visual aids & charts</small>
            </div>
        </div>
    </div>
</div>
            </div>

            <!-- Right Column - Statistics & Recent Uploads -->
            <div class="col-lg-4">
                <!-- Statistics Card -->
                <div class="stats-card mb-4 fade-in-up">
                    <h5 class="mb-4"><i class="fas fa-chart-bar me-2"></i>Upload Statistics</h5>
                    
                    <div class="row text-center mb-4">
                        <div class="col-6">
                            <div class="glass-effect rounded p-3 mb-2">
                                <h3 class="mb-0"><?php echo $total_materials; ?></h3>
                                <small>Total Uploads</small>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="glass-effect rounded p-3 mb-2">
                                <h3 class="mb-0"><?php echo count($teacher_subjects); ?></h3>
                                <small>Subjects</small>
                            </div>
                        </div>
                    </div>
                    
                    <h6 class="mb-3">Materials by Type</h6>
                    <?php if (!empty($materials_by_type)): ?>
                        <?php foreach ($materials_by_type as $type => $count): ?>
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span>
                                    <i class="fas fa-file me-2"></i>
                                    <?php echo ucfirst($type); ?>
                                </span>
                                <span class="badge bg-light text-dark"><?php echo $count; ?></span>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p class="text-center opacity-75">No materials uploaded yet</p>
                    <?php endif; ?>
                </div>

                <!-- Recent Uploads -->
                <div class="card upload-card fade-in-up">
                    <div class="card-body">
                        <h5 class="card-title mb-3"><i class="fas fa-history me-2 text-info"></i>Recent Uploads</h5>
                        
                        <?php if (!empty($uploaded_files)): ?>
                            <?php foreach (array_slice($uploaded_files, 0, 5) as $material): ?>
                                <div class="material-card position-relative">
                                    <div class="file-type-indicator file-type-<?php echo getFileTypeClass($material['file_type']); ?>"></div>
                                    <div class="card-body">
                                        <div class="d-flex justify-content-between align-items-start mb-2">
                                            <h6 class="card-title mb-1"><?php echo htmlspecialchars($material['title']); ?></h6>
                                            <span class="badge badge-<?php echo getFileTypeClass($material['file_type']); ?>">
                                                <?php echo strtoupper($material['file_type']); ?>
                                            </span>
                                        </div>
                                        <p class="card-text small text-muted mb-2">
                                            <i class="fas fa-book me-1"></i><?php echo $material['subject_name']; ?>
                                            <?php if ($material['description']): ?>
                                                <br><?php echo substr(htmlspecialchars($material['description']), 0, 60); ?>...
                                            <?php endif; ?>
                                        </p>
                                        <div class="d-flex justify-content-between align-items-center">
                                            <small class="text-muted">
                                                <?php echo date('M j, Y', strtotime($material['uploaded_at'])); ?>
                                            </small>
                                            <div class="btn-group btn-group-sm">
                                                <button class="btn btn-outline-primary btn-sm" onclick="previewMaterial(<?php echo $material['id']; ?>)">
                                                    <i class="fas fa-eye"></i>
                                                </button>
                                                <a href="../assets/uploads/study_materials/<?php echo $material['file_path']; ?>" 
                                                   class="btn btn-outline-success btn-sm" download>
                                                    <i class="fas fa-download"></i>
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                            
                            <?php if (count($uploaded_files) > 5): ?>
                                <div class="text-center mt-3">
                                    <a href="#" class="btn btn-outline-primary btn-sm">View All Uploads</a>
                                </div>
                            <?php endif; ?>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-cloud-upload-alt fa-2x mb-3"></i>
                                <p>No materials uploaded yet</p>
                                <small class="text-muted">Start by uploading your first study material</small>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Loading Overlay -->
<div class="loading-overlay" id="loadingOverlay">
    <div class="text-center">
        <div class="spinner-border text-light mb-3" style="width: 3rem; height: 3rem;"></div>
        <h5 class="text-white">Processing Upload...</h5>
    </div>
</div>

<script>
// Enhanced Upload Functionality
document.addEventListener('DOMContentLoaded', function() {
    initializeUploadPage();
});

function initializeUploadPage() {
    const uploadArea = document.getElementById('uploadArea');
    const fileInput = document.getElementById('studyFile');
    const filePreview = document.getElementById('filePreview');
    const uploadForm = document.getElementById('uploadForm');
    
    // Drag and drop functionality
    ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
        uploadArea.addEventListener(eventName, preventDefaults, false);
    });
    
    function preventDefaults(e) {
        e.preventDefault();
        e.stopPropagation();
    }
    
    ['dragenter', 'dragover'].forEach(eventName => {
        uploadArea.addEventListener(eventName, highlight, false);
    });
    
    ['dragleave', 'drop'].forEach(eventName => {
        uploadArea.addEventListener(eventName, unhighlight, false);
    });
    
    function highlight() {
        uploadArea.classList.add('dragover');
    }
    
    function unhighlight() {
        uploadArea.classList.remove('dragover');
    }
    
    // Handle file drop
    uploadArea.addEventListener('drop', handleDrop, false);
    
    function handleDrop(e) {
        const dt = e.dataTransfer;
        const files = dt.files;
        fileInput.files = files;
        handleFiles(files);
    }
    
    // Handle file selection
    fileInput.addEventListener('change', function() {
        handleFiles(this.files);
    });
    
    // Form submission
    uploadForm.addEventListener('submit', function(e) {
        const file = fileInput.files[0];
        if (!file) {
            e.preventDefault();
            showToast('Please select a file to upload.', 'warning');
            return;
        }
        
        // Show loading overlay
        document.getElementById('loadingOverlay').style.display = 'flex';
        
        // Simulate upload progress (in real implementation, this would be handled by XMLHttpRequest)
        simulateUploadProgress();
    });
}

function handleFiles(files) {
    if (files.length > 0) {
        const file = files[0];
        updateFilePreview(file);
    }
}

function updateFilePreview(file) {
    const filePreview = document.getElementById('filePreview');
    const fileName = document.getElementById('fileName');
    const fileSize = document.getElementById('fileSize');
    const fileIcon = document.getElementById('fileIcon');
    
    fileName.textContent = file.name;
    fileSize.textContent = formatFileSize(file.size);
    
    // Update file icon based on type
    updateFileIcon(fileIcon, file.type, file.name);
    
    filePreview.style.display = 'block';
}

function updateFileIcon(iconElement, fileType, fileName) {
    // Clear existing classes
    iconElement.className = 'file-icon';
    
    // Add appropriate icon and color based on file type
    if (fileType.includes('pdf')) {
        iconElement.classList.add('pdf');
        iconElement.innerHTML = '<i class="fas fa-file-pdf"></i>';
    } else if (fileType.includes('word') || fileType.includes('document')) {
        iconElement.classList.add('doc');
        iconElement.innerHTML = '<i class="fas fa-file-word"></i>';
    } else if (fileType.includes('powerpoint') || fileType.includes('presentation')) {
        iconElement.classList.add('pptx');
        iconElement.innerHTML = '<i class="fas fa-file-powerpoint"></i>';
    } else if (fileType.includes('image')) {
        iconElement.classList.add('image');
        iconElement.innerHTML = '<i class="fas fa-file-image"></i>';
    } else if (fileType.includes('video')) {
        iconElement.classList.add('video');
        iconElement.innerHTML = '<i class="fas fa-file-video"></i>';
    } else {
        iconElement.classList.add('other');
        iconElement.innerHTML = '<i class="fas fa-file"></i>';
    }
}

function clearFile() {
    const fileInput = document.getElementById('studyFile');
    const filePreview = document.getElementById('filePreview');
    
    fileInput.value = '';
    filePreview.style.display = 'none';
}

function formatFileSize(bytes) {
    if (bytes === 0) return '0 Bytes';
    
    const k = 1024;
    const sizes = ['Bytes', 'KB', 'MB', 'GB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    
    return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
}

function simulateUploadProgress() {
    const progressBar = document.getElementById('progressBar');
    const progressPercent = document.getElementById('progressPercent');
    const uploadProgress = document.getElementById('uploadProgress');
    
    uploadProgress.style.display = 'block';
    
    let progress = 0;
    const interval = setInterval(() => {
        progress += Math.random() * 10;
        if (progress >= 100) {
            progress = 100;
            clearInterval(interval);
            
            // Show success message
            setTimeout(() => {
                document.getElementById('uploadSuccess').style.display = 'block';
                document.getElementById('loadingOverlay').style.display = 'none';
            }, 500);
        }
        
        progressBar.style.width = progress + '%';
        progressPercent.textContent = Math.round(progress) + '%';
    }, 200);
}

function previewMaterial(materialId) {
    // In a real implementation, this would open a modal or new page to preview the material
    showToast('Preview feature coming soon!', 'info');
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

// Auto-focus on title field
document.addEventListener('DOMContentLoaded', function() {
    document.querySelector('input[name="title"]')?.focus();
});
</script>

<?php
// Helper function to get file type class
function getFileTypeClass($fileType) {
    $fileType = strtolower($fileType);
    
    if (strpos($fileType, 'pdf') !== false) return 'pdf';
    if (strpos($fileType, 'doc') !== false) return 'doc';
    if (strpos($fileType, 'ppt') !== false) return 'ppt';
    if (strpos($fileType, 'image') !== false || in_array($fileType, ['jpg', 'jpeg', 'png', 'gif'])) return 'image';
    if (strpos($fileType, 'video') !== false || in_array($fileType, ['mp4', 'avi', 'mov'])) return 'video';
    return 'other';
}
?>

<?php require_once '../includes/footer.php'; ?>