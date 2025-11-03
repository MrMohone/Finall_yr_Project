<?php
require_once '../config.php';
require_once '../includes/auth_check.php';

// Ensure only students can access
if (!has_role(['student'])) {
    redirect('../index.php');
}

$page_title = "Study Materials - Admas Academy";

// Initialize variables
$error = '';
$success = '';
$materials = [];
$filtered_materials = [];

// Get student information
$student_id = $_SESSION['user_id'];
try {
    $student_stmt = $pdo->prepare("
        SELECT s.*, u.full_name, sec.section_name, sec.grade_level 
        FROM students s 
        JOIN users u ON s.user_id = u.id 
        LEFT JOIN sections sec ON s.section_id = sec.id 
        WHERE s.user_id = ?
    ");
    $student_stmt->execute([$student_id]);
    $student = $student_stmt->fetch();
    
    if (!$student) {
        $error = "Student profile not found!";
    }
} catch(PDOException $e) {
    $error = "Error loading student information: " . $e->getMessage();
}

// Get study materials for the student's section and subjects
try {
    $materials_stmt = $pdo->prepare("
        SELECT DISTINCT sm.*, s.subject_name, s.subject_code, 
               u.full_name as teacher_name, sec.section_name,
               CASE 
                   WHEN sm.file_type = 'Homework' THEN 'Assignment'
                   WHEN sm.file_type = 'Notes' THEN 'Study Notes'
                   WHEN sm.file_type = 'Resource' THEN 'Resource'
                   ELSE sm.file_type 
               END as material_type
        FROM study_materials sm 
        JOIN subjects s ON sm.subject_id = s.id 
        JOIN section_subjects ss ON s.id = ss.subject_id 
        JOIN sections sec ON ss.section_id = sec.id 
        JOIN users u ON sm.uploaded_by = u.id 
        WHERE ss.section_id = ? OR sm.uploaded_by IN (
            SELECT DISTINCT ss2.teacher_id 
            FROM section_subjects ss2 
            WHERE ss2.section_id = ?
        )
        ORDER BY sm.uploaded_at DESC
    ");
    $materials_stmt->execute([$student['section_id'], $student['section_id']]);
    $materials = $materials_stmt->fetchAll();
    
    // Apply filters if set
    $filter_subject = $_GET['subject'] ?? '';
    $filter_type = $_GET['type'] ?? '';
    $filter_teacher = $_GET['teacher'] ?? '';
    
    $filtered_materials = $materials;
    
    if ($filter_subject) {
        $filtered_materials = array_filter($filtered_materials, function($material) use ($filter_subject) {
            return $material['subject_id'] == $filter_subject;
        });
    }
    
    if ($filter_type) {
        $filtered_materials = array_filter($filtered_materials, function($material) use ($filter_type) {
            return $material['material_type'] == $filter_type;
        });
    }
    
    if ($filter_teacher) {
        $filtered_materials = array_filter($filtered_materials, function($material) use ($filter_teacher) {
            return $material['uploaded_by'] == $filter_teacher;
        });
    }
    
    // Get unique subjects, types, and teachers for filters
    $subjects = [];
    $types = [];
    $teachers = [];
    
    foreach ($materials as $material) {
        if (!isset($subjects[$material['subject_id']])) {
            $subjects[$material['subject_id']] = [
                'id' => $material['subject_id'],
                'name' => $material['subject_name'],
                'code' => $material['subject_code']
            ];
        }
        
        if (!in_array($material['material_type'], $types)) {
            $types[] = $material['material_type'];
        }
        
        if (!isset($teachers[$material['uploaded_by']])) {
            $teachers[$material['uploaded_by']] = $material['teacher_name'];
        }
    }
    
} catch(PDOException $e) {
    error_log("Study materials error: " . $e->getMessage());
    $error = "Error loading study materials: " . $e->getMessage();
}

// Handle file download
if (isset($_GET['download']) && !empty($_GET['file'])) {
    $file_id = clean_input($_GET['file']);
    
    try {
        $file_stmt = $pdo->prepare("SELECT * FROM study_materials WHERE id = ?");
        $file_stmt->execute([$file_id]);
        $file = $file_stmt->fetch();
        
        if ($file) {
            $file_path = "../assets/uploads/study_materials/" . $file['file_path'];
            
            if (file_exists($file_path)) {
                // Log the download
                $download_stmt = $pdo->prepare("
                    INSERT INTO download_logs (student_id, material_id, downloaded_at) 
                    VALUES (?, ?, NOW())
                ");
                $download_stmt->execute([$student['id'], $file_id]);
                
                // Set headers for download
                header('Content-Description: File Transfer');
                header('Content-Type: application/octet-stream');
                header('Content-Disposition: attachment; filename="' . basename($file['title'] . '.' . pathinfo($file_path, PATHINFO_EXTENSION)) . '"');
                header('Expires: 0');
                header('Cache-Control: must-revalidate');
                header('Pragma: public');
                header('Content-Length: ' . filesize($file_path));
                readfile($file_path);
                exit;
            } else {
                $error = "File not found on server.";
            }
        } else {
            $error = "File not found in database.";
        }
    } catch(PDOException $e) {
        $error = "Error downloading file: " . $e->getMessage();
    }
}

require_once '../includes/header.php';
?>

<style>
.materials-page {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    min-height: 100vh;
    padding-top: 20px;
}

.materials-card {
    border: none;
    border-radius: 20px;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
    transition: all 0.3s ease;
    backdrop-filter: blur(10px);
    background: rgba(255, 255, 255, 0.95);
    margin-bottom: 25px;
}

.materials-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 20px 40px rgba(0, 0, 0, 0.15);
}

.filter-card {
    background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
    color: white;
    border: none;
    border-radius: 20px;
}

.filter-card .form-label {
    color: white;
    font-weight: 600;
}

.material-item {
    border-left: 4px solid #3498db;
    padding: 20px;
    margin-bottom: 20px;
    border-radius: 15px;
    background: rgba(52, 152, 219, 0.05);
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
}

.material-item:hover {
    background: rgba(52, 152, 219, 0.1);
    transform: translateX(5px);
    box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
}

.material-item.assignment {
    border-left-color: #e74c3c;
    background: rgba(231, 76, 60, 0.05);
}

.material-item.assignment:hover {
    background: rgba(231, 76, 60, 0.1);
}

.material-item.notes {
    border-left-color: #27ae60;
    background: rgba(39, 174, 96, 0.05);
}

.material-item.notes:hover {
    background: rgba(39, 174, 96, 0.1);
}

.material-item.resource {
    border-left-color: #f39c12;
    background: rgba(243, 156, 18, 0.05);
}

.material-item.resource:hover {
    background: rgba(243, 156, 18, 0.1);
}

.file-icon {
    width: 60px;
    height: 60px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.5rem;
    margin-right: 15px;
    flex-shrink: 0;
}

.file-icon.pdf { background: #e74c3c; color: white; }
.file-icon.doc { background: #3498db; color: white; }
.file-icon.pptx { background: #e67e22; color: white; }
.file-icon.txt { background: #7f8c8d; color: white; }
.file-icon.zip { background: #9b59b6; color: white; }
.file-icon.img { background: #2ecc71; color: white; }
.file-icon.video { background: #e74c3c; color: white; }
.file-icon.audio { background: #f39c12; color: white; }
.file-icon.default { background: #34495e; color: white; }

.download-btn {
    border: none;
    border-radius: 10px;
    padding: 8px 20px;
    font-weight: 600;
    transition: all 0.3s ease;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.download-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
    text-decoration: none;
}

.badge-material {
    font-size: 0.75rem;
    padding: 0.4em 0.8em;
    border-radius: 10px;
}

.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #6c757d;
}

.empty-state i {
    font-size: 4rem;
    margin-bottom: 20px;
    opacity: 0.5;
}

.search-box {
    position: relative;
}

.search-box .form-control {
    padding-left: 45px;
    border-radius: 15px;
    border: 2px solid #e9ecef;
}

.search-box i {
    position: absolute;
    left: 15px;
    top: 50%;
    transform: translateY(-50%);
    color: #6c757d;
    z-index: 5;
}

.stats-card {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border: none;
    border-radius: 15px;
    padding: 20px;
    text-align: center;
}

.stats-number {
    font-size: 2.5rem;
    font-weight: 700;
    margin-bottom: 5px;
}

.stats-label {
    font-size: 0.9rem;
    opacity: 0.9;
}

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

/* Responsive adjustments */
@media (max-width: 768px) {
    .file-icon {
        width: 50px;
        height: 50px;
        font-size: 1.2rem;
        margin-right: 10px;
    }
    
    .material-item {
        padding: 15px;
    }
    
    .stats-number {
        font-size: 2rem;
    }
}

/* Loading animation */
.loading-spinner {
    display: inline-block;
    width: 20px;
    height: 20px;
    border: 3px solid #f3f3f3;
    border-top: 3px solid #3498db;
    border-radius: 50%;
    animation: spin 1s linear infinite;
}

@keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}
</style>

<div class="materials-page">
    <div class="container-fluid py-4">
        <!-- Header Section -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card materials-card bounce-in">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col-md-8">
                                <h2 class="card-title mb-2">
                                    <i class="fas fa-book-open me-2 text-primary"></i>Study Materials
                                </h2>
                                <p class="card-text text-muted mb-0">
                                    Access your course materials, assignments, and resources
                                </p>
                                <small class="text-muted">
                                    <i class="fas fa-user-graduate me-1"></i>
                                    <?php echo htmlspecialchars($student['full_name']); ?> • 
                                    <?php echo htmlspecialchars($student['section_name']); ?>
                                </small>
                            </div>
                            <div class="col-md-4 text-end">
                                <div class="row text-center">
                                    <div class="col-4">
                                        <div class="stats-card">
                                            <div class="stats-number"><?php echo count($materials); ?></div>
                                            <div class="stats-label">Total Files</div>
                                        </div>
                                    </div>
                                    <div class="col-4">
                                        <div class="stats-card">
                                            <div class="stats-number"><?php echo count($subjects); ?></div>
                                            <div class="stats-label">Subjects</div>
                                        </div>
                                    </div>
                                    <div class="col-4">
                                        <div class="stats-card">
                                            <div class="stats-number"><?php echo count($types); ?></div>
                                            <div class="stats-label">Categories</div>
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

        <!-- Filters Section -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card filter-card fade-in-up">
                    <div class="card-body">
                        <h6 class="card-title text-white mb-3">
                            <i class="fas fa-filter me-2"></i>Filter Materials
                        </h6>
                        <form method="GET" class="row g-3">
                            <div class="col-md-3">
                                <label class="form-label">Subject</label>
                                <select class="form-select" name="subject" onchange="this.form.submit()">
                                    <option value="">All Subjects</option>
                                    <?php foreach($subjects as $subject): ?>
                                        <option value="<?php echo $subject['id']; ?>" 
                                            <?php echo ($filter_subject == $subject['id']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($subject['name']); ?> (<?php echo $subject['code']; ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Material Type</label>
                                <select class="form-select" name="type" onchange="this.form.submit()">
                                    <option value="">All Types</option>
                                    <?php foreach($types as $type): ?>
                                        <option value="<?php echo htmlspecialchars($type); ?>" 
                                            <?php echo ($filter_type == $type) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($type); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Teacher</label>
                                <select class="form-select" name="teacher" onchange="this.form.submit()">
                                    <option value="">All Teachers</option>
                                    <?php foreach($teachers as $id => $name): ?>
                                        <option value="<?php echo $id; ?>" 
                                            <?php echo ($filter_teacher == $id) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($name); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">&nbsp;</label>
                                <div class="d-grid">
                                    <a href="download_materials.php" class="btn btn-light">
                                        <i class="fas fa-refresh me-1"></i>Reset Filters
                                    </a>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Search Box -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card materials-card fade-in-up">
                    <div class="card-body">
                        <div class="search-box">
                            <i class="fas fa-search"></i>
                            <input type="text" class="form-control" id="searchMaterials" placeholder="Search materials by title, subject, or description...">
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Materials List -->
        <div class="row">
            <div class="col-12">
                <div class="card materials-card fade-in-up">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <h6 class="mb-0">
                            <i class="fas fa-files me-2 text-primary"></i>
                            Available Materials 
                            <span class="badge bg-primary ms-2"><?php echo count($filtered_materials); ?> files</span>
                        </h6>
                        <div class="d-flex gap-2">
                            <button class="btn btn-sm btn-outline-primary" onclick="refreshMaterials()">
                                <i class="fas fa-sync-alt me-1"></i>Refresh
                            </button>
                        </div>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($filtered_materials)): ?>
                            <div id="materialsList">
                                <?php foreach ($filtered_materials as $material): ?>
                                    <?php
                                    // Determine file type and icon
                                    $file_extension = pathinfo($material['file_path'], PATHINFO_EXTENSION);
                                    $file_icon_class = 'default';
                                    $material_class = strtolower(str_replace(' ', '', $material['material_type']));
                                    
                                    switch(strtolower($file_extension)) {
                                        case 'pdf':
                                            $file_icon_class = 'pdf';
                                            $file_icon = 'fa-file-pdf';
                                            break;
                                        case 'doc':
                                        case 'docx':
                                            $file_icon_class = 'doc';
                                            $file_icon = 'fa-file-word';
                                            break;
                                        case 'ppt':
                                        case 'pptx':
                                            $file_icon_class = 'pptx';
                                            $file_icon = 'fa-file-powerpoint';
                                            break;
                                        case 'txt':
                                            $file_icon_class = 'txt';
                                            $file_icon = 'fa-file-alt';
                                            break;
                                        case 'zip':
                                        case 'rar':
                                            $file_icon_class = 'zip';
                                            $file_icon = 'fa-file-archive';
                                            break;
                                        case 'jpg':
                                        case 'jpeg':
                                        case 'png':
                                        case 'gif':
                                            $file_icon_class = 'img';
                                            $file_icon = 'fa-file-image';
                                            break;
                                        case 'mp4':
                                        case 'avi':
                                        case 'mov':
                                            $file_icon_class = 'video';
                                            $file_icon = 'fa-file-video';
                                            break;
                                        case 'mp3':
                                        case 'wav':
                                            $file_icon_class = 'audio';
                                            $file_icon = 'fa-file-audio';
                                            break;
                                        default:
                                            $file_icon_class = 'default';
                                            $file_icon = 'fa-file';
                                    }
                                    ?>
                                    
                                    <div class="material-item <?php echo $material_class; ?>" data-searchable="<?php echo htmlspecialchars(strtolower($material['title'] . ' ' . $material['subject_name'] . ' ' . $material['description'])); ?>">
                                        <div class="d-flex align-items-start">
                                            <div class="file-icon <?php echo $file_icon_class; ?>">
                                                <i class="fas <?php echo $file_icon; ?>"></i>
                                            </div>
                                            <div class="flex-grow-1">
                                                <div class="d-flex justify-content-between align-items-start mb-2">
                                                    <div>
                                                        <h6 class="mb-1"><?php echo htmlspecialchars($material['title']); ?></h6>
                                                        <div class="mb-2">
                                                            <span class="badge badge-material bg-primary me-2">
                                                                <i class="fas fa-book me-1"></i><?php echo htmlspecialchars($material['subject_name']); ?>
                                                            </span>
                                                            <span class="badge badge-material bg-secondary me-2">
                                                                <i class="fas fa-tag me-1"></i><?php echo htmlspecialchars($material['material_type']); ?>
                                                            </span>
                                                            <span class="badge badge-material bg-info">
                                                                <i class="fas fa-user me-1"></i><?php echo htmlspecialchars($material['teacher_name']); ?>
                                                            </span>
                                                        </div>
                                                        <?php if ($material['description']): ?>
                                                            <p class="text-muted mb-2 small">
                                                                <?php echo htmlspecialchars($material['description']); ?>
                                                            </p>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div class="text-end">
                                                        <small class="text-muted d-block">
                                                            <i class="fas fa-calendar me-1"></i>
                                                            <?php echo format_date($material['uploaded_at']); ?>
                                                        </small>
                                                        <small class="text-muted d-block mb-2">
                                                            <i class="fas fa-file me-1"></i>
                                                            .<?php echo $file_extension; ?>
                                                        </small>
                                                        <a href="download_materials.php?download=true&file=<?php echo $material['id']; ?>" 
                                                           class="download-btn btn-primary" 
                                                           onclick="showDownloading(this)">
                                                            <i class="fas fa-download me-1"></i>Download
                                                        </a>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-folder-open"></i>
                                <h5>No Materials Found</h5>
                                <p class="text-muted">
                                    <?php if ($filter_subject || $filter_type || $filter_teacher): ?>
                                        No materials match your current filters. Try adjusting your search criteria.
                                    <?php else: ?>
                                        No study materials available for your section yet.
                                    <?php endif; ?>
                                </p>
                                <?php if ($filter_subject || $filter_type || $filter_teacher): ?>
                                    <a href="download_materials.php" class="btn btn-primary mt-2">
                                        <i class="fas fa-refresh me-1"></i>Clear Filters
                                    </a>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Quick Tips -->
        <div class="row mt-4">
            <div class="col-12">
                <div class="card materials-card fade-in-up">
                    <div class="card-body">
                        <h6 class="card-title mb-3">
                            <i class="fas fa-lightbulb me-2 text-warning"></i>Quick Tips
                        </h6>
                        <div class="row">
                            <div class="col-md-4">
                                <div class="d-flex align-items-center mb-3">
                                    <i class="fas fa-search text-primary me-3 fa-lg"></i>
                                    <div>
                                        <strong>Use Filters</strong>
                                        <p class="text-muted mb-0 small">Filter by subject, type, or teacher to find materials faster</p>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="d-flex align-items-center mb-3">
                                    <i class="fas fa-download text-success me-3 fa-lg"></i>
                                    <div>
                                        <strong>Download Files</strong>
                                        <p class="text-muted mb-0 small">Click the download button to save files to your device</p>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="d-flex align-items-center mb-3">
                                    <i class="fas fa-sync text-info me-3 fa-lg"></i>
                                    <div>
                                        <strong>Check Regularly</strong>
                                        <p class="text-muted mb-0 small">New materials are added frequently by your teachers</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Materials Page Functionality
document.addEventListener('DOMContentLoaded', function() {
    initializeMaterialsPage();
});

function initializeMaterialsPage() {
    // Search functionality
    const searchInput = document.getElementById('searchMaterials');
    const materialsList = document.getElementById('materialsList');
    
    if (searchInput && materialsList) {
        searchInput.addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase();
            const materialItems = materialsList.querySelectorAll('.material-item');
            
            materialItems.forEach(item => {
                const searchableText = item.getAttribute('data-searchable');
                if (searchableText.includes(searchTerm)) {
                    item.style.display = 'block';
                } else {
                    item.style.display = 'none';
                }
            });
        });
    }
    
    // Add animation to cards on scroll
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

    // Observe all material cards
    document.querySelectorAll('.material-item').forEach(card => {
        card.style.opacity = '0';
        card.style.transform = 'translateY(20px)';
        card.style.transition = 'all 0.6s ease';
        observer.observe(card);
    });
}

function showDownloading(button) {
    const originalHTML = button.innerHTML;
    button.innerHTML = '<div class="loading-spinner me-2"></div>Downloading...';
    button.disabled = true;
    
    // Reset after 3 seconds if still on page (download might have started)
    setTimeout(() => {
        button.innerHTML = originalHTML;
        button.disabled = false;
    }, 3000);
}

function refreshMaterials() {
    const refreshBtn = event.target;
    const originalHTML = refreshBtn.innerHTML;
    
    refreshBtn.innerHTML = '<div class="loading-spinner me-2"></div>Refreshing...';
    refreshBtn.disabled = true;
    
    // Simulate refresh delay
    setTimeout(() => {
        window.location.reload();
    }, 1000);
}

// Keyboard shortcuts
document.addEventListener('keydown', function(e) {
    if (e.ctrlKey && e.key === 'f') {
        e.preventDefault();
        const searchInput = document.getElementById('searchMaterials');
        if (searchInput) {
            searchInput.focus();
        }
    }
    
    if (e.key === 'Escape') {
        const searchInput = document.getElementById('searchMaterials');
        if (searchInput) {
            searchInput.value = '';
            searchInput.dispatchEvent(new Event('input'));
        }
    }
});

// Auto-refresh page every 5 minutes to check for new materials
setTimeout(() => {
    showToast('Checking for new materials...', 'info');
    setTimeout(() => {
        window.location.reload();
    }, 2000);
}, 300000); // 5 minutes

// Toast notification function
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
</script>

<?php require_once '../includes/footer.php'; ?>