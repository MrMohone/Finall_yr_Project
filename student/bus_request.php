<?php
require_once '../config.php';
require_once '../includes/auth_check.php';

// Ensure only students can access
if (!has_role(['student'])) {
    redirect('../index.php');
}

$page_title = "Bus Service Request - Admas Academy";

// Initialize variables
$error = '';
$success = '';
$bus_services = [];
$my_requests = [];

// Get student information
$student_id = $_SESSION['user_id'];
try {
    $student_stmt = $pdo->prepare("
        SELECT s.*, u.full_name, u.email, u.phone 
        FROM students s 
        JOIN users u ON s.user_id = u.id 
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

// Handle bus request form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_bus_request'])) {
    $bus_id = clean_input($_POST['bus_id']);
    $pickup_location = clean_input($_POST['pickup_location']);
    $dropoff_location = clean_input($_POST['dropoff_location']);
    $special_requirements = clean_input($_POST['special_requirements']);
    
    // Validate inputs
    if (empty($bus_id) || empty($pickup_location) || empty($dropoff_location)) {
        $error = "Please fill in all required fields.";
    } else {
        try {
            // Check if student already has a pending request
            $check_stmt = $pdo->prepare("
                SELECT COUNT(*) as pending_requests 
                FROM bus_requests 
                WHERE student_id = ? AND status = 'Pending'
            ");
            $check_stmt->execute([$student['id']]);
            $pending_requests = $check_stmt->fetchColumn();
            
            if ($pending_requests > 0) {
                $error = "You already have a pending bus request. Please wait for it to be processed.";
            } else {
                // Insert new bus request
                $stmt = $pdo->prepare("
                    INSERT INTO bus_requests (student_id, bus_id, pickup_location, dropoff_location, special_requirements, requested_at) 
                    VALUES (?, ?, ?, ?, ?, NOW())
                ");
                $stmt->execute([$student['id'], $bus_id, $pickup_location, $dropoff_location, $special_requirements]);
                
                $success = "Bus service request submitted successfully! We will review your request and get back to you soon.";
            }
        } catch(PDOException $e) {
            $error = "Error submitting bus request: " . $e->getMessage();
        }
    }
}

// Handle request cancellation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_request'])) {
    $request_id = clean_input($_POST['request_id']);
    
    try {
        $stmt = $pdo->prepare("DELETE FROM bus_requests WHERE id = ? AND student_id = ?");
        $stmt->execute([$request_id, $student['id']]);
        
        if ($stmt->rowCount() > 0) {
            $success = "Bus request cancelled successfully.";
        } else {
            $error = "Unable to cancel request. Request not found or already processed.";
        }
    } catch(PDOException $e) {
        $error = "Error cancelling bus request: " . $e->getMessage();
    }
}

// Get available bus services
try {
    $bus_stmt = $pdo->prepare("
        SELECT * FROM bus_services 
        WHERE status = 'Active' 
        AND (current_students < capacity OR capacity IS NULL)
        ORDER BY bus_number
    ");
    $bus_stmt->execute();
    $bus_services = $bus_stmt->fetchAll();
    
    // Get student's bus requests
    $requests_stmt = $pdo->prepare("
        SELECT br.*, bs.bus_number, bs.driver_name, bs.route_description
        FROM bus_requests br
        LEFT JOIN bus_services bs ON br.bus_id = bs.id
        WHERE br.student_id = ?
        ORDER BY br.requested_at DESC
    ");
    $requests_stmt->execute([$student['id']]);
    $my_requests = $requests_stmt->fetchAll();
    
} catch(PDOException $e) {
    error_log("Bus request page error: " . $e->getMessage());
    $error = "Error loading bus services: " . $e->getMessage();
}

require_once '../includes/header.php';
?>

<style>
.bus-request-page {
    
    min-height: 100vh;
    padding-top: 20px;
}

.dashboard-card {
    border: none;
    border-radius: 20px;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
    transition: all 0.3s ease;
    backdrop-filter: blur(10px);
    background: rgba(255, 255, 255, 0.95);
    margin-bottom: 25px;
}

.dashboard-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 15px 40px rgba(0, 0, 0, 0.15);
}

.bus-service-card {
    background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
    color: white;
    border: none;
    border-radius: 15px;
    transition: all 0.3s ease;
}

.bus-service-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 25px rgba(79, 172, 254, 0.4);
}

.request-card {
    border-left: 4px solid;
    border-radius: 10px;
    transition: all 0.3s ease;
}

.request-card.pending {
    border-left-color: #ffc107;
    background: rgba(255, 193, 7, 0.05);
}

.request-card.approved {
    border-left-color: #28a745;
    background: rgba(40, 167, 69, 0.05);
}

.request-card.rejected {
    border-left-color: #dc3545;
    background: rgba(220, 53, 69, 0.05);
}

.status-badge {
    font-size: 0.8rem;
    padding: 0.4rem 0.8rem;
    border-radius: 20px;
}

.badge-pending { background: #ffc107; color: #212529; }
.badge-approved { background: #28a745; color: white; }
.badge-rejected { background: #dc3545; color: white; }

.bus-feature-list {
    list-style: none;
    padding: 0;
    margin: 0;
}

.bus-feature-list li {
    padding: 0.3rem 0;
    border-bottom: 1px solid rgba(255, 255, 255, 0.1);
}

.bus-feature-list li:last-child {
    border-bottom: none;
}

.bus-feature-list i {
    width: 20px;
    margin-right: 10px;
    text-align: center;
}

.form-section {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border-radius: 15px;
    padding: 25px;
    color: white;
    margin-bottom: 25px;
}

.form-control, .form-select {
    border-radius: 10px;
    border: 2px solid #e9ecef;
    padding: 12px 15px;
    transition: all 0.3s ease;
}

.form-control:focus, .form-select:focus {
    border-color: #667eea;
    box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
}

.btn-bus-primary {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border: none;
    border-radius: 10px;
    padding: 12px 30px;
    color: white;
    font-weight: 600;
    transition: all 0.3s ease;
}

.btn-bus-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(102, 126, 234, 0.4);
    color: white;
}

.btn-bus-outline {
    border: 2px solid #667eea;
    border-radius: 10px;
    padding: 10px 25px;
    color: #667eea;
    font-weight: 600;
    transition: all 0.3s ease;
    background: transparent;
}

.btn-bus-outline:hover {
    background: #667eea;
    color: white;
    transform: translateY(-2px);
}

.capacity-meter {
    height: 8px;
    border-radius: 4px;
    background: #e9ecef;
    overflow: hidden;
    margin-top: 10px;
}

.capacity-fill {
    height: 100%;
    border-radius: 4px;
    transition: width 0.3s ease;
}

.capacity-low { background: #28a745; }
.capacity-medium { background: #ffc107; }
.capacity-high { background: #dc3545; }

.empty-state {
    text-align: center;
    padding: 40px 20px;
    color: #6c757d;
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
    .form-section {
        padding: 20px 15px;
    }
    
    .bus-service-card {
        margin-bottom: 15px;
    }
}

/* Step indicator */
.step-indicator {
    display: flex;
    justify-content: space-between;
    margin-bottom: 30px;
    position: relative;
}

.step-indicator::before {
    content: '';
    position: absolute;
    top: 20px;
    left: 0;
    right: 0;
    height: 2px;
    background: rgba(255, 255, 255, 0.3);
    z-index: 1;
}

.step {
    display: flex;
    flex-direction: column;
    align-items: center;
    position: relative;
    z-index: 2;
}

.step-number {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.3);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
    margin-bottom: 8px;
    border: 2px solid rgba(255, 255, 255, 0.5);
}

.step.active .step-number {
    background: white;
    color: #667eea;
    border-color: white;
}

.step-label {
    font-size: 0.8rem;
    color: rgba(255, 255, 255, 0.8);
    text-align: center;
}

.step.active .step-label {
    color: white;
    font-weight: 600;
}
</style>

<div class="bus-request-page">
    <div class="container-fluid py-4">
        <!-- Header Section -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card welcome-card bounce-in">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col-md-8">
                                <h2 class="card-title mb-2"><i class="fas fa-bus me-2"></i>School Bus Service</h2>
                                <p class="card-text mb-0 opacity-75">
                                    Request transportation services for your daily commute
                                </p>
                                <small class="opacity-75">
                                    Safe and reliable transportation for all students
                                </small>
                            </div>
                            <div class="col-md-4 text-end">
                                <div class="row text-center">
                                    <div class="col-4">
                                        <div class="glass-effect rounded p-2 mb-2">
                                            <h4 class="mb-0"><?php echo count($bus_services); ?></h4>
                                            <small>Available Buses</small>
                                        </div>
                                    </div>
                                    <div class="col-4">
                                        <div class="glass-effect rounded p-2 mb-2">
                                            <h4 class="mb-0"><?php echo count($my_requests); ?></h4>
                                            <small>My Requests</small>
                                        </div>
                                    </div>
                                    <div class="col-4">
                                        <div class="glass-effect rounded p-2 mb-2">
                                            <h4 class="mb-0">24/7</h4>
                                            <small>Support</small>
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

        <!-- Step Indicator -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="form-section">
                    <div class="step-indicator">
                        <div class="step active">
                            <div class="step-number">1</div>
                            <div class="step-label">Choose Bus</div>
                        </div>
                        <div class="step active">
                            <div class="step-number">2</div>
                            <div class="step-label">Enter Details</div>
                        </div>
                        <div class="step active">
                            <div class="step-number">3</div>
                            <div class="step-label">Submit Request</div>
                        </div>
                        <div class="step">
                            <div class="step-number">4</div>
                            <div class="step-label">Get Approved</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <!-- Left Column - Bus Request Form -->
            <div class="col-lg-8">
                <!-- Request Form -->
                <div class="card dashboard-card fade-in-up">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <h5 class="mb-0"><i class="fas fa-edit me-2 text-primary"></i>New Bus Service Request</h5>
                        <span class="badge bg-primary">Step 2 of 3</span>
                    </div>
                    <div class="card-body">
                        <form method="POST" id="busRequestForm">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Select Bus Service *</label>
                                        <select class="form-select" name="bus_id" required id="busSelect">
                                            <option value="">Choose a bus service...</option>
                                            <?php foreach($bus_services as $bus): ?>
                                                <option value="<?php echo $bus['id']; ?>" 
                                                        data-capacity="<?php echo $bus['capacity']; ?>"
                                                        data-current="<?php echo $bus['current_students']; ?>"
                                                        data-driver="<?php echo htmlspecialchars($bus['driver_name']); ?>"
                                                        data-route="<?php echo htmlspecialchars($bus['route_description']); ?>">
                                                    Bus <?php echo htmlspecialchars($bus['bus_number']); ?> 
                                                    (<?php echo $bus['driver_name']; ?>)
                                                    - <?php echo $bus['current_students']; ?>/<?php echo $bus['capacity']; ?> seats
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <small class="form-text text-muted">Choose from available bus services</small>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Bus Information</label>
                                        <div id="busInfo" class="p-3 bg-light rounded" style="display: none;">
                                            <small class="text-muted">Select a bus to view details</small>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Pickup Location *</label>
                                        <input type="text" class="form-control" name="pickup_location" 
                                               placeholder="Enter your pickup address" required
                                               value="<?php echo $_POST['pickup_location'] ?? ''; ?>">
                                        <small class="form-text text-muted">Your morning pickup address</small>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Drop-off Location *</label>
                                        <input type="text" class="form-control" name="dropoff_location" 
                                               placeholder="Enter your drop-off address" required
                                               value="<?php echo $_POST['dropoff_location'] ?? ''; ?>">
                                        <small class="form-text text-muted">Your afternoon drop-off address</small>
                                    </div>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Special Requirements</label>
                                <textarea class="form-control" name="special_requirements" rows="3" 
                                          placeholder="Any special requirements (medical conditions, accessibility needs, etc.)"><?php echo $_POST['special_requirements'] ?? ''; ?></textarea>
                                <small class="form-text text-muted">Optional: Let us know about any special needs</small>
                            </div>

                            <div class="alert alert-info">
                                <i class="fas fa-info-circle me-2"></i>
                                <strong>Important:</strong> Bus service requests are subject to availability and route feasibility. 
                                You will be notified within 2-3 business days about the status of your request.
                            </div>

                            <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                                <button type="button" class="btn btn-bus-outline me-md-2" onclick="resetForm()">
                                    <i class="fas fa-redo me-1"></i>Reset Form
                                </button>
                                <button type="submit" name="submit_bus_request" class="btn btn-bus-primary">
                                    <i class="fas fa-paper-plane me-1"></i>Submit Request
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Available Bus Services -->
                <div class="card dashboard-card fade-in-up mt-4">
                    <div class="card-header bg-white">
                        <h5 class="mb-0"><i class="fas fa-bus-alt me-2 text-success"></i>Available Bus Services</h5>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($bus_services)): ?>
                            <div class="row">
                                <?php foreach($bus_services as $bus): ?>
                                    <div class="col-md-6 mb-3">
                                        <div class="bus-service-card p-3">
                                            <div class="d-flex justify-content-between align-items-start mb-2">
                                                <h6 class="mb-0">Bus <?php echo htmlspecialchars($bus['bus_number']); ?></h6>
                                                <span class="badge bg-light text-dark">
                                                    <?php echo $bus['current_students']; ?>/<?php echo $bus['capacity']; ?>
                                                </span>
                                            </div>
                                            <p class="mb-2 small">
                                                <i class="fas fa-user me-1"></i>
                                                <?php echo htmlspecialchars($bus['driver_name']); ?>
                                            </p>
                                            <p class="mb-2 small">
                                                <i class="fas fa-phone me-1"></i>
                                                <?php echo htmlspecialchars($bus['driver_phone']); ?>
                                            </p>
                                            <?php if ($bus['route_description']): ?>
                                                <p class="mb-2 small">
                                                    <i class="fas fa-route me-1"></i>
                                                    <?php echo substr(htmlspecialchars($bus['route_description']), 0, 80); ?>...
                                                </p>
                                            <?php endif; ?>
                                            
                                            <!-- Capacity Meter -->
                                            <div class="capacity-meter">
                                                <?php
                                                $capacity_percent = $bus['capacity'] > 0 ? ($bus['current_students'] / $bus['capacity']) * 100 : 0;
                                                $capacity_class = 'capacity-low';
                                                if ($capacity_percent > 70) $capacity_class = 'capacity-high';
                                                elseif ($capacity_percent > 40) $capacity_class = 'capacity-medium';
                                                ?>
                                                <div class="capacity-fill <?php echo $capacity_class; ?>" 
                                                     style="width: <?php echo $capacity_percent; ?>%"></div>
                                            </div>
                                            
                                            <small class="text-white-50">
                                                <?php 
                                                if ($capacity_percent < 40) echo 'Many seats available';
                                                elseif ($capacity_percent < 70) echo 'Limited seats';
                                                else echo 'Almost full';
                                                ?>
                                            </small>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-bus-slash fa-3x mb-3"></i>
                                <p>No bus services available at the moment</p>
                                <small class="text-muted">Please check back later or contact administration</small>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Right Column - My Requests & Information -->
            <div class="col-lg-4">
                <!-- My Bus Requests -->
                <div class="card dashboard-card fade-in-up">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <h5 class="mb-0"><i class="fas fa-history me-2 text-warning"></i>My Bus Requests</h5>
                        <span class="badge bg-warning"><?php echo count($my_requests); ?></span>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($my_requests)): ?>
                            <?php foreach($my_requests as $request): ?>
                                <div class="request-card p-3 mb-3 <?php echo strtolower($request['status']); ?>">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <h6 class="mb-0">
                                            <?php if ($request['bus_number']): ?>
                                                Bus <?php echo htmlspecialchars($request['bus_number']); ?>
                                            <?php else: ?>
                                                Bus Service
                                            <?php endif; ?>
                                        </h6>
                                        <span class="status-badge badge-<?php echo strtolower($request['status']); ?>">
                                            <?php echo $request['status']; ?>
                                        </span>
                                    </div>
                                    
                                    <p class="mb-1 small text-muted">
                                        <i class="fas fa-map-marker-alt me-1"></i>
                                        <?php echo htmlspecialchars($request['pickup_location']); ?> → 
                                        <?php echo htmlspecialchars($request['dropoff_location']); ?>
                                    </p>
                                    
                                    <p class="mb-2 small text-muted">
                                        <i class="fas fa-calendar me-1"></i>
                                        <?php echo date('M j, Y g:i A', strtotime($request['requested_at'])); ?>
                                    </p>
                                    
                                    <?php if ($request['special_requirements']): ?>
                                        <p class="mb-2 small">
                                            <i class="fas fa-sticky-note me-1"></i>
                                            <?php echo htmlspecialchars($request['special_requirements']); ?>
                                        </p>
                                    <?php endif; ?>
                                    
                                    <?php if ($request['status'] === 'Pending'): ?>
                                        <form method="POST" class="mt-2">
                                            <input type="hidden" name="request_id" value="<?php echo $request['id']; ?>">
                                            <button type="submit" name="cancel_request" class="btn btn-sm btn-outline-danger"
                                                    onclick="return confirm('Are you sure you want to cancel this request?')">
                                                <i class="fas fa-times me-1"></i>Cancel Request
                                            </button>
                                        </form>
                                    <?php elseif ($request['processed_at']): ?>
                                        <small class="text-muted">
                                            Processed: <?php echo date('M j, Y', strtotime($request['processed_at'])); ?>
                                        </small>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-inbox fa-2x mb-3"></i>
                                <p>No bus requests yet</p>
                                <small class="text-muted">Submit your first request using the form</small>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Bus Service Information -->
                <div class="card dashboard-card fade-in-up mt-4">
                    <div class="card-header bg-white">
                        <h5 class="mb-0"><i class="fas fa-info-circle me-2 text-info"></i>Service Information</h5>
                    </div>
                    <div class="card-body">
                        <div class="bus-feature-list">
                            <li>
                                <i class="fas fa-shield-alt text-success"></i>
                                <strong>Safety First:</strong> All drivers are certified
                            </li>
                            <li>
                                <i class="fas fa-clock text-primary"></i>
                                <strong>Punctuality:</strong> On-time pickup & drop-off
                            </li>
                            <li>
                                <i class="fas fa-map-marked-alt text-warning"></i>
                                <strong>Route Coverage:</strong> Multiple routes available
                            </li>
                            <li>
                                <i class="fas fa-user-friends text-info"></i>
                                <strong>Capacity:</strong> Limited seats per bus
                            </li>
                            <li>
                                <i class="fas fa-phone text-danger"></i>
                                <strong>Support:</strong> 24/7 customer service
                            </li>
                        </div>
                        
                        <div class="mt-3 p-3 bg-light rounded">
                            <h6 class="mb-2">Need Help?</h6>
                            <p class="mb-2 small">Contact transportation office:</p>
                            <p class="mb-1 small">
                                <i class="fas fa-phone me-1"></i> +251-911-223344
                            </p>
                            <p class="mb-0 small">
                                <i class="fas fa-envelope me-1"></i> transport@admas.edu.et
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Initialize bus selection functionality
    const busSelect = document.getElementById('busSelect');
    const busInfo = document.getElementById('busInfo');
    
    if (busSelect && busInfo) {
        busSelect.addEventListener('change', function() {
            const selectedOption = this.options[this.selectedIndex];
            
            if (selectedOption.value) {
                const capacity = selectedOption.getAttribute('data-capacity');
                const current = selectedOption.getAttribute('data-current');
                const driver = selectedOption.getAttribute('data-driver');
                const route = selectedOption.getAttribute('data-route');
                
                const capacityPercent = capacity > 0 ? (current / capacity) * 100 : 0;
                let capacityText = 'Many seats available';
                let capacityClass = 'text-success';
                
                if (capacityPercent > 70) {
                    capacityText = 'Almost full';
                    capacityClass = 'text-danger';
                } else if (capacityPercent > 40) {
                    capacityText = 'Limited seats';
                    capacityClass = 'text-warning';
                }
                
                busInfo.innerHTML = `
                    <div class="bus-details">
                        <h6 class="mb-2">Bus Information</h6>
                        <p class="mb-1 small"><strong>Driver:</strong> ${driver}</p>
                        <p class="mb-1 small"><strong>Route:</strong> ${route || 'Not specified'}</p>
                        <p class="mb-1 small"><strong>Capacity:</strong> ${current}/${capacity} students</p>
                        <p class="mb-0 small ${capacityClass}"><strong>Availability:</strong> ${capacityText}</p>
                    </div>
                `;
                busInfo.style.display = 'block';
            } else {
                busInfo.innerHTML = '<small class="text-muted">Select a bus to view details</small>';
                busInfo.style.display = 'block';
            }
        });
    }
    
    // Add animation to cards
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

    document.querySelectorAll('.dashboard-card').forEach(card => {
        card.style.opacity = '0';
        card.style.transform = 'translateY(20px)';
        card.style.transition = 'all 0.6s ease';
        observer.observe(card);
    });
});

function resetForm() {
    if (confirm('Are you sure you want to reset the form? All entered data will be lost.')) {
        document.getElementById('busRequestForm').reset();
        document.getElementById('busInfo').innerHTML = '<small class="text-muted">Select a bus to view details</small>';
        document.getElementById('busInfo').style.display = 'block';
    }
}

// Form validation
document.getElementById('busRequestForm')?.addEventListener('submit', function(e) {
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