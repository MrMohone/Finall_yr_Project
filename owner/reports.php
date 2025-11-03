<?php
require_once '../config.php';
require_once '../includes/auth_check.php';

// Ensure only owner can access
if (!has_role(['owner'])) {
    redirect('../index.php');
}

$page_title = "Analytics & Reports - Admas Academy";

// Initialize variables
$error = '';
$success = '';

// Get report parameters
$report_type = $_GET['report_type'] ?? 'financial';
$date_range = $_GET['date_range'] ?? 'month';
$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date = $_GET['end_date'] ?? date('Y-m-t');
$grade_level = $_GET['grade_level'] ?? '';

// Generate reports based on parameters
try {
    // Financial Reports
    if ($report_type === 'financial') {
        // Overall financial summary
        $financial_summary = $pdo->query("
            SELECT 
                COUNT(*) as total_invoices,
                SUM(amount) as total_amount,
                SUM(CASE WHEN status = 'Paid' THEN amount ELSE 0 END) as paid_amount,
                SUM(CASE WHEN status = 'Pending' THEN amount ELSE 0 END) as pending_amount,
                SUM(CASE WHEN status = 'Overdue' THEN amount ELSE 0 END) as overdue_amount,
                AVG(amount) as average_fee
            FROM fee_messages
            WHERE due_date BETWEEN '$start_date' AND '$end_date'
        ")->fetch();

        // Monthly revenue trend (last 12 months)
        $monthly_revenue = $pdo->query("
            SELECT 
                DATE_FORMAT(paid_date, '%Y-%m') as month,
                DATE_FORMAT(paid_date, '%M %Y') as month_name,
                COUNT(*) as payment_count,
                SUM(amount) as revenue
            FROM fee_messages 
            WHERE status = 'Paid' 
                AND paid_date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
            GROUP BY DATE_FORMAT(paid_date, '%Y-%m')
            ORDER BY month DESC
        ")->fetchAll();

        // Fee type breakdown
        $fee_type_breakdown = $pdo->query("
            SELECT 
                COALESCE(fee_type, 'Other') as fee_type,
                COUNT(*) as count,
                SUM(amount) as total_amount,
                SUM(CASE WHEN status = 'Paid' THEN amount ELSE 0 END) as paid_amount
            FROM fee_messages
            WHERE due_date BETWEEN '$start_date' AND '$end_date'
            GROUP BY COALESCE(fee_type, 'Other')
            ORDER BY total_amount DESC
        ")->fetchAll();

        // Grade-wise financial performance
        $grade_financials = $pdo->query("
            SELECT 
                s.grade_level,
                COUNT(fm.id) as invoice_count,
                SUM(fm.amount) as total_amount,
                SUM(CASE WHEN fm.status = 'Paid' THEN fm.amount ELSE 0 END) as paid_amount,
                SUM(CASE WHEN fm.status = 'Pending' THEN fm.amount ELSE 0 END) as pending_amount,
                SUM(CASE WHEN fm.status = 'Overdue' THEN fm.amount ELSE 0 END) as overdue_amount
            FROM fee_messages fm
            JOIN students s ON fm.student_id = s.id
            WHERE fm.due_date BETWEEN '$start_date' AND '$end_date'
            GROUP BY s.grade_level
            ORDER BY s.grade_level
        ")->fetchAll();
    }

    // Student Reports
    if ($report_type === 'students') {
        // Student demographics
        $student_demographics = $pdo->query("
            SELECT 
                grade_level,
                COUNT(*) as student_count,
                SUM(CASE WHEN gender = 'Male' THEN 1 ELSE 0 END) as male_count,
                SUM(CASE WHEN gender = 'Female' THEN 1 ELSE 0 END) as female_count,
                AVG(YEAR(CURDATE()) - YEAR(date_of_birth)) as avg_age
            FROM students
            WHERE grade_level IS NOT NULL
            GROUP BY grade_level
            ORDER BY grade_level
        ")->fetchAll();

        // New admissions by month
        $new_admissions = $pdo->query("
            SELECT 
                DATE_FORMAT(s.created_at, '%Y-%m') as month,
                DATE_FORMAT(s.created_at, '%M %Y') as month_name,
                COUNT(*) as new_students
            FROM students s
            WHERE s.created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
            GROUP BY DATE_FORMAT(s.created_at, '%Y-%m')
            ORDER BY month DESC
        ")->fetchAll();

        // Grade capacity utilization
        $grade_capacity = $pdo->query("
            SELECT 
                s.grade_level,
                COUNT(st.id) as current_students,
                sec.capacity,
                ROUND((COUNT(st.id) / sec.capacity) * 100, 1) as utilization_rate
            FROM sections sec
            LEFT JOIN students st ON sec.grade_level = st.grade_level
            LEFT JOIN sections s ON st.grade_level = s.grade_level
            WHERE sec.status = 'Active'
            GROUP BY s.grade_level, sec.capacity
            ORDER BY s.grade_level
        ")->fetchAll();
    }

    // Teacher Reports
    if ($report_type === 'teachers') {
        // Teacher workload analysis
        $teacher_workload = $pdo->query("
            SELECT 
                t.id,
                u.full_name,
                t.department,
                t.qualification,
                COUNT(DISTINCT ss.section_id) as sections_count,
                COUNT(DISTINCT ss.subject_id) as subjects_count,
                COALESCE(SUM(ss.periods_per_week), 0) as total_periods
            FROM teachers t
            JOIN users u ON t.user_id = u.id
            LEFT JOIN section_subjects ss ON t.id = ss.teacher_id
            GROUP BY t.id, u.full_name, t.department, t.qualification
            ORDER BY total_periods DESC
        ")->fetchAll();

        // Department-wise teacher distribution
        $department_stats = $pdo->query("
            SELECT 
                COALESCE(department, 'Unassigned') as department,
                COUNT(*) as teacher_count,
                GROUP_CONCAT(DISTINCT qualification) as qualifications
            FROM teachers
            GROUP BY COALESCE(department, 'Unassigned')
            ORDER BY teacher_count DESC
        ")->fetchAll();

        // Teacher performance (based on subject assignments)
        $teacher_performance = $pdo->query("
            SELECT 
                t.id,
                u.full_name,
                COUNT(DISTINCT ss.id) as assignments,
                COUNT(DISTINCT s.id) as students_taught,
                AVG(ss.periods_per_week) as avg_periods
            FROM teachers t
            JOIN users u ON t.user_id = u.id
            LEFT JOIN section_subjects ss ON t.id = ss.teacher_id
            LEFT JOIN sections sec ON ss.section_id = sec.id
            LEFT JOIN students s ON sec.grade_level = s.grade_level
            GROUP BY t.id, u.full_name
            ORDER BY assignments DESC
        ")->fetchAll();
    }

    // Academic Reports
    if ($report_type === 'academic') {
        // Subject popularity
        $subject_popularity = $pdo->query("
            SELECT 
                s.subject_name,
                s.subject_code,
                s.grade_level,
                COUNT(ss.section_id) as section_count,
                COUNT(DISTINCT ss.teacher_id) as teacher_count,
                AVG(ss.periods_per_week) as avg_periods
            FROM subjects s
            LEFT JOIN section_subjects ss ON s.id = ss.subject_id
            GROUP BY s.id, s.subject_name, s.subject_code, s.grade_level
            ORDER BY section_count DESC
        ")->fetchAll();

        // Section performance
        $section_performance = $pdo->query("
            SELECT 
                sec.section_name,
                sec.grade_level,
                sec.room_number,
                u.full_name as class_teacher,
                COUNT(DISTINCT st.id) as student_count,
                sec.capacity,
                ROUND((COUNT(DISTINCT st.id) / sec.capacity) * 100, 1) as capacity_utilization,
                COUNT(DISTINCT ss.subject_id) as subjects_count
            FROM sections sec
            LEFT JOIN students st ON sec.grade_level = st.grade_level
            LEFT JOIN teachers t ON sec.class_teacher_id = t.id
            LEFT JOIN users u ON t.user_id = u.id
            LEFT JOIN section_subjects ss ON sec.id = ss.section_id
            WHERE sec.status = 'Active'
            GROUP BY sec.id, sec.section_name, sec.grade_level, sec.room_number, u.full_name, sec.capacity
            ORDER BY sec.grade_level, sec.section_name
        ")->fetchAll();

        // Timetable utilization
        $timetable_utilization = $pdo->query("
            SELECT 
                day_of_week,
                COUNT(*) as total_classes,
                COUNT(DISTINCT subject_id) as unique_subjects,
                COUNT(DISTINCT teacher_id) as teachers_engaged,
                MIN(start_time) as first_class,
                MAX(end_time) as last_class
            FROM timetable
            GROUP BY day_of_week
            ORDER BY FIELD(day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday')
        ")->fetchAll();
    }

    // System Reports
    if ($report_type === 'system') {
        // User activity summary
        $user_activity = $pdo->query("
            SELECT 
                u.role,
                COUNT(DISTINCT u.id) as user_count,
                COUNT(DISTINCT ll.user_id) as active_users,
                MAX(ll.login_time) as last_activity,
                AVG(TIMESTAMPDIFF(MINUTE, ll.login_time, NOW())) as avg_minutes_since_login
            FROM users u
            LEFT JOIN login_logs ll ON u.id = ll.user_id AND ll.login_time >= DATE_SUB(NOW(), INTERVAL 7 DAY)
            WHERE u.status = 'active'
            GROUP BY u.role
            ORDER BY user_count DESC
        ")->fetchAll();

        // System usage trends
        $system_usage = $pdo->query("
            SELECT 
                DATE(login_time) as login_date,
                COUNT(DISTINCT user_id) as daily_users,
                COUNT(*) as total_logins
            FROM login_logs
            WHERE login_time >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
            GROUP BY DATE(login_time)
            ORDER BY login_date DESC
            LIMIT 30
        ")->fetchAll();

        // Module usage statistics
        $module_usage = $pdo->query("
            SELECT 
                'Students' as module,
                COUNT(*) as record_count,
                MAX(created_at) as last_activity
            FROM students
            UNION ALL
            SELECT 
                'Teachers' as module,
                COUNT(*) as record_count,
                MAX(created_at) as last_activity
            FROM teachers
            UNION ALL
            SELECT 
                'Fee Records' as module,
                COUNT(*) as record_count,
                MAX(sent_at) as last_activity
            FROM fee_messages
            UNION ALL
            SELECT 
                'Notices' as module,
                COUNT(*) as record_count,
                MAX(created_at) as last_activity
            FROM notices
            ORDER BY record_count DESC
        ")->fetchAll();
    }

    // Get grade levels for filters
    $grade_levels = $pdo->query("SELECT DISTINCT grade_level FROM students ORDER BY grade_level")->fetchAll(PDO::FETCH_COLUMN);

} catch(PDOException $e) {
    error_log("Reports error: " . $e->getMessage());
    $error = "Error generating reports: " . $e->getMessage();
}

require_once '../includes/header.php';
?>

<style>
.report-card {
    border: none;
    border-radius: 15px;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
    transition: all 0.3s ease;
    border-left: 4px solid transparent;
}

.report-card:hover {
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

.filter-card {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border: none;
    border-radius: 15px;
}

.glass-effect {
    background: rgba(255, 255, 255, 0.1);
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.2);
}

.chart-container {
    background: white;
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 20px;
    border: 1px solid #e3e6f0;
}

.metric-badge {
    font-size: 1.1rem;
    font-weight: 600;
    padding: 8px 15px;
    border-radius: 10px;
}

.progress-sm {
    height: 8px;
    border-radius: 10px;
}

.report-section {
    margin-bottom: 30px;
}

.section-header {
    border-bottom: 2px solid #e3e6f0;
    padding-bottom: 10px;
    margin-bottom: 20px;
}

.data-table {
    font-size: 0.9rem;
}

.data-table th {
    background-color: #f8f9fc;
    font-weight: 600;
}

.trend-indicator {
    font-size: 0.8rem;
    padding: 2px 8px;
    border-radius: 12px;
}

.trend-up { background-color: #d1f7c4; color: #166534; }
.trend-down { background-color: #ffe4e6; color: #be123c; }
.trend-neutral { background-color: #f3f4f6; color: #6b7280; }

.kpi-card {
    text-align: center;
    padding: 20px;
    border-radius: 10px;
    margin-bottom: 15px;
}

.kpi-value {
    font-size: 2rem;
    font-weight: 700;
    margin-bottom: 5px;
}

.kpi-label {
    font-size: 0.9rem;
    color: #6c757d;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.empty-state {
    text-align: center;
    padding: 40px 20px;
    color: #6c757d;
}

/* Animation for report cards */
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

/* Print styles */
@media print {
    .no-print {
        display: none !important;
    }
    
    .report-card {
        box-shadow: none !important;
        border: 1px solid #ddd !important;
    }
}

/* Responsive adjustments */
@media (max-width: 768px) {
    .kpi-value {
        font-size: 1.5rem;
    }
    
    .metric-badge {
        font-size: 0.9rem;
        padding: 6px 10px;
    }
}
</style>

<div class="row">
    <!-- Header Section -->
    <div class="col-12 mb-4">
        <div class="card bg-gradient-primary report-card">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h3 class="card-title text-white mb-2">📊 Analytics & Reports Dashboard</h3>
                        <p class="card-text text-white opacity-75 mb-0">
                            Comprehensive insights and performance metrics for Admas Academy
                        </p>
                        <small class="text-white opacity-75">
                            <i class="fas fa-calendar me-1"></i>
                            Report Period: <?php echo date('M j, Y', strtotime($start_date)); ?> - <?php echo date('M j, Y', strtotime($end_date)); ?>
                        </small>
                    </div>
                    <div class="col-md-4 text-end">
                        <div class="row text-center">
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0 text-white" id="totalStudents">0</h4>
                                    <small class="text-white">Students</small>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0 text-white" id="totalTeachers">0</h4>
                                    <small class="text-white">Teachers</small>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0 text-white" id="totalRevenue">0</h4>
                                    <small class="text-white">Revenue</small>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="glass-effect rounded p-2 mb-2">
                                    <h4 class="mb-0 text-white" id="collectionRate">0%</h4>
                                    <small class="text-white">Collection</small>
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

<!-- Report Filters -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card filter-card">
            <div class="card-body">
                <h6 class="card-title text-white mb-3"><i class="fas fa-filter me-2"></i>Report Filters & Settings</h6>
                <form method="GET" class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label text-white">Report Type</label>
                        <select class="form-select" name="report_type" onchange="this.form.submit()">
                            <option value="financial" <?php echo $report_type === 'financial' ? 'selected' : ''; ?>>Financial Reports</option>
                            <option value="students" <?php echo $report_type === 'students' ? 'selected' : ''; ?>>Student Analytics</option>
                            <option value="teachers" <?php echo $report_type === 'teachers' ? 'selected' : ''; ?>>Teacher Performance</option>
                            <option value="academic" <?php echo $report_type === 'academic' ? 'selected' : ''; ?>>Academic Reports</option>
                            <option value="system" <?php echo $report_type === 'system' ? 'selected' : ''; ?>>System Usage</option>
                        </select>
                    </div>
                    
                    <div class="col-md-2">
                        <label class="form-label text-white">Date Range</label>
                        <select class="form-select" name="date_range" onchange="this.form.submit()">
                            <option value="today" <?php echo $date_range === 'today' ? 'selected' : ''; ?>>Today</option>
                            <option value="week" <?php echo $date_range === 'week' ? 'selected' : ''; ?>>This Week</option>
                            <option value="month" <?php echo $date_range === 'month' ? 'selected' : ''; ?>>This Month</option>
                            <option value="quarter" <?php echo $date_range === 'quarter' ? 'selected' : ''; ?>>This Quarter</option>
                            <option value="year" <?php echo $date_range === 'year' ? 'selected' : ''; ?>>This Year</option>
                            <option value="custom" <?php echo $date_range === 'custom' ? 'selected' : ''; ?>>Custom</option>
                        </select>
                    </div>
                    
                    <div class="col-md-2">
                        <label class="form-label text-white">Start Date</label>
                        <input type="date" class="form-control" name="start_date" value="<?php echo $start_date; ?>" 
                               <?php echo $date_range !== 'custom' ? 'disabled' : ''; ?>>
                    </div>
                    
                    <div class="col-md-2">
                        <label class="form-label text-white">End Date</label>
                        <input type="date" class="form-control" name="end_date" value="<?php echo $end_date; ?>" 
                               <?php echo $date_range !== 'custom' ? 'disabled' : ''; ?>>
                    </div>
                    
                    <div class="col-md-2">
                        <label class="form-label text-white">Grade Level</label>
                        <select class="form-select" name="grade_level">
                            <option value="">All Grades</option>
                            <?php foreach ($grade_levels as $grade): ?>
                                <option value="<?php echo $grade; ?>" <?php echo $grade_level === $grade ? 'selected' : ''; ?>>
                                    <?php echo $grade; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="col-md-1">
                        <label class="form-label text-white">&nbsp;</label>
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-light w-100">
                                <i class="fas fa-refresh"></i>
                            </button>
                            <button type="button" class="btn btn-outline-light w-100 no-print" onclick="window.print()">
                                <i class="fas fa-print"></i>
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Financial Reports -->
<?php if ($report_type === 'financial'): ?>
<div class="row">
    <!-- Financial Overview -->
    <div class="col-12 mb-4">
        <div class="card report-card">
            <div class="card-header bg-white">
                <h6 class="mb-0"><i class="fas fa-chart-line me-2 text-primary"></i>Financial Overview</h6>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-xl-3 col-md-6 mb-4">
                        <div class="kpi-card bg-primary text-white">
                            <div class="kpi-value">ETB <?php echo number_format($financial_summary['total_amount'] ?? 0, 0); ?></div>
                            <div class="kpi-label">Total Revenue</div>
                        </div>
                    </div>
                    <div class="col-xl-3 col-md-6 mb-4">
                        <div class="kpi-card bg-success text-white">
                            <div class="kpi-value">ETB <?php echo number_format($financial_summary['paid_amount'] ?? 0, 0); ?></div>
                            <div class="kpi-label">Collected</div>
                        </div>
                    </div>
                    <div class="col-xl-3 col-md-6 mb-4">
                        <div class="kpi-card bg-warning text-white">
                            <div class="kpi-value">ETB <?php echo number_format($financial_summary['pending_amount'] ?? 0, 0); ?></div>
                            <div class="kpi-label">Pending</div>
                        </div>
                    </div>
                    <div class="col-xl-3 col-md-6 mb-4">
                        <div class="kpi-card bg-danger text-white">
                            <div class="kpi-value">ETB <?php echo number_format($financial_summary['overdue_amount'] ?? 0, 0); ?></div>
                            <div class="kpi-label">Overdue</div>
                        </div>
                    </div>
                </div>
                
                <div class="row">
                    <div class="col-md-6">
                        <div class="chart-container">
                            <h6 class="text-center mb-3">Revenue Collection Rate</h6>
                            <?php 
                            $total = $financial_summary['total_amount'] ?? 1;
                            $paid_percent = $total > 0 ? ($financial_summary['paid_amount'] / $total) * 100 : 0;
                            $pending_percent = $total > 0 ? ($financial_summary['pending_amount'] / $total) * 100 : 0;
                            $overdue_percent = $total > 0 ? ($financial_summary['overdue_amount'] / $total) * 100 : 0;
                            ?>
                            <div class="progress" style="height: 30px;">
                                <div class="progress-bar bg-success" style="width: <?php echo $paid_percent; ?>%">
                                    <?php echo number_format($paid_percent, 1); ?>%
                                </div>
                                <div class="progress-bar bg-warning" style="width: <?php echo $pending_percent; ?>%">
                                    <?php echo number_format($pending_percent, 1); ?>%
                                </div>
                                <div class="progress-bar bg-danger" style="width: <?php echo $overdue_percent; ?>%">
                                    <?php echo number_format($overdue_percent, 1); ?>%
                                </div>
                            </div>
                            <div class="row text-center mt-2">
                                <div class="col-4">
                                    <small class="text-success">Paid</small>
                                </div>
                                <div class="col-4">
                                    <small class="text-warning">Pending</small>
                                </div>
                                <div class="col-4">
                                    <small class="text-danger">Overdue</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="chart-container">
                            <h6 class="text-center mb-3">Monthly Revenue Trend</h6>
                            <?php if (empty($monthly_revenue)): ?>
                                <div class="empty-state">
                                    <p>No revenue data available</p>
                                </div>
                            <?php else: ?>
                                <div class="row">
                                    <?php foreach (array_slice($monthly_revenue, 0, 6) as $revenue): ?>
                                        <div class="col-2 text-center">
                                            <div class="fw-bold text-primary">ETB <?php echo number_format($revenue['revenue'] / 1000, 0); ?>K</div>
                                            <small class="text-muted"><?php echo substr($revenue['month_name'], 0, 3); ?></small>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Fee Type Breakdown -->
    <div class="col-md-6 mb-4">
        <div class="card report-card">
            <div class="card-header bg-white">
                <h6 class="mb-0"><i class="fas fa-tags me-2 text-info"></i>Fee Type Breakdown</h6>
            </div>
            <div class="card-body">
                <?php if (empty($fee_type_breakdown)): ?>
                    <div class="empty-state">
                        <p>No fee type data available</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm data-table">
                            <thead>
                                <tr>
                                    <th>Fee Type</th>
                                    <th>Count</th>
                                    <th>Total Amount</th>
                                    <th>Collected</th>
                                    <th>Rate</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($fee_type_breakdown as $fee): ?>
                                    <tr>
                                        <td><?php echo $fee['fee_type']; ?></td>
                                        <td><?php echo $fee['count']; ?></td>
                                        <td>ETB <?php echo number_format($fee['total_amount'], 0); ?></td>
                                        <td>ETB <?php echo number_format($fee['paid_amount'], 0); ?></td>
                                        <td>
                                            <?php 
                                            $rate = $fee['total_amount'] > 0 ? ($fee['paid_amount'] / $fee['total_amount']) * 100 : 0;
                                            $badge_class = $rate >= 80 ? 'bg-success' : ($rate >= 50 ? 'bg-warning' : 'bg-danger');
                                            ?>
                                            <span class="badge <?php echo $badge_class; ?>">
                                                <?php echo number_format($rate, 1); ?>%
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Grade-wise Performance -->
    <div class="col-md-6 mb-4">
        <div class="card report-card">
            <div class="card-header bg-white">
                <h6 class="mb-0"><i class="fas fa-graduation-cap me-2 text-success"></i>Grade-wise Financial Performance</h6>
            </div>
            <div class="card-body">
                <?php if (empty($grade_financials)): ?>
                    <div class="empty-state">
                        <p>No grade financial data available</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm data-table">
                            <thead>
                                <tr>
                                    <th>Grade</th>
                                    <th>Invoices</th>
                                    <th>Total</th>
                                    <th>Collected</th>
                                    <th>Pending</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($grade_financials as $grade): ?>
                                    <tr>
                                        <td><strong><?php echo $grade['grade_level']; ?></strong></td>
                                        <td><?php echo $grade['invoice_count']; ?></td>
                                        <td>ETB <?php echo number_format($grade['total_amount'], 0); ?></td>
                                        <td class="text-success">ETB <?php echo number_format($grade['paid_amount'], 0); ?></td>
                                        <td class="text-warning">ETB <?php echo number_format($grade['pending_amount'] + $grade['overdue_amount'], 0); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Student Reports -->
<?php if ($report_type === 'students'): ?>
<div class="row">
    <!-- Student Demographics -->
    <div class="col-12 mb-4">
        <div class="card report-card">
            <div class="card-header bg-white">
                <h6 class="mb-0"><i class="fas fa-users me-2 text-primary"></i>Student Demographics</h6>
            </div>
            <div class="card-body">
                <?php if (empty($student_demographics)): ?>
                    <div class="empty-state">
                        <p>No student demographic data available</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table data-table">
                            <thead>
                                <tr>
                                    <th>Grade Level</th>
                                    <th>Total Students</th>
                                    <th>Male</th>
                                    <th>Female</th>
                                    <th>Gender Ratio</th>
                                    <th>Average Age</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($student_demographics as $demo): ?>
                                    <tr>
                                        <td><strong><?php echo $demo['grade_level']; ?></strong></td>
                                        <td><?php echo $demo['student_count']; ?></td>
                                        <td><?php echo $demo['male_count']; ?></td>
                                        <td><?php echo $demo['female_count']; ?></td>
                                        <td>
                                            <?php 
                                            $male_percent = $demo['student_count'] > 0 ? ($demo['male_count'] / $demo['student_count']) * 100 : 0;
                                            $female_percent = $demo['student_count'] > 0 ? ($demo['female_count'] / $demo['student_count']) * 100 : 0;
                                            ?>
                                            <small>M: <?php echo number_format($male_percent, 1); ?>%</small><br>
                                            <small>F: <?php echo number_format($female_percent, 1); ?>%</small>
                                        </td>
                                        <td><?php echo number_format($demo['avg_age'], 1); ?> years</td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- New Admissions & Capacity -->
    <div class="col-md-6 mb-4">
        <div class="card report-card">
            <div class="card-header bg-white">
                <h6 class="mb-0"><i class="fas fa-user-plus me-2 text-success"></i>New Admissions Trend</h6>
            </div>
            <div class="card-body">
                <?php if (empty($new_admissions)): ?>
                    <div class="empty-state">
                        <p>No admission data available</p>
                    </div>
                <?php else: ?>
                    <div class="chart-container">
                        <?php foreach (array_slice($new_admissions, 0, 6) as $admission): ?>
                            <div class="row align-items-center mb-2">
                                <div class="col-6">
                                    <small><?php echo $admission['month_name']; ?></small>
                                </div>
                                <div class="col-6">
                                    <div class="progress" style="height: 20px;">
                                        <div class="progress-bar bg-success" style="width: <?php echo min($admission['new_students'] * 10, 100); ?>%">
                                            <?php echo $admission['new_students']; ?> students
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

    <!-- Capacity Utilization -->
    <div class="col-md-6 mb-4">
        <div class="card report-card">
            <div class="card-header bg-white">
                <h6 class="mb-0"><i class="fas fa-chart-pie me-2 text-warning"></i>Grade Capacity Utilization</h6>
            </div>
            <div class="card-body">
                <?php if (empty($grade_capacity)): ?>
                    <div class="empty-state">
                        <p>No capacity data available</p>
                    </div>
                <?php else: ?>
                    <div class="chart-container">
                        <?php foreach ($grade_capacity as $capacity): ?>
                            <div class="row align-items-center mb-3">
                                <div class="col-4">
                                    <strong><?php echo $capacity['grade_level']; ?></strong>
                                </div>
                                <div class="col-8">
                                    <div class="d-flex justify-content-between mb-1">
                                        <small><?php echo $capacity['current_students']; ?>/<?php echo $capacity['capacity']; ?> students</small>
                                        <small><?php echo $capacity['utilization_rate']; ?>%</small>
                                    </div>
                                    <div class="progress" style="height: 10px;">
                                        <?php 
                                        $utilization = $capacity['utilization_rate'];
                                        $progress_class = $utilization >= 90 ? 'bg-danger' : ($utilization >= 75 ? 'bg-warning' : 'bg-success');
                                        ?>
                                        <div class="progress-bar <?php echo $progress_class; ?>" style="width: <?php echo $utilization; ?>%"></div>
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
<?php endif; ?>

<!-- Teacher Reports -->
<?php if ($report_type === 'teachers'): ?>
<div class="row">
    <!-- Teacher Workload -->
    <div class="col-12 mb-4">
        <div class="card report-card">
            <div class="card-header bg-white">
                <h6 class="mb-0"><i class="fas fa-briefcase me-2 text-primary"></i>Teacher Workload Analysis</h6>
            </div>
            <div class="card-body">
                <?php if (empty($teacher_workload)): ?>
                    <div class="empty-state">
                        <p>No teacher workload data available</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table data-table">
                            <thead>
                                <tr>
                                    <th>Teacher</th>
                                    <th>Department</th>
                                    <th>Qualification</th>
                                    <th>Sections</th>
                                    <th>Subjects</th>
                                    <th>Periods/Week</th>
                                    <th>Workload</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($teacher_workload as $teacher): ?>
                                    <tr>
                                        <td><strong><?php echo $teacher['full_name']; ?></strong></td>
                                        <td><?php echo $teacher['department']; ?></td>
                                        <td><?php echo $teacher['qualification']; ?></td>
                                        <td><?php echo $teacher['sections_count']; ?></td>
                                        <td><?php echo $teacher['subjects_count']; ?></td>
                                        <td><?php echo $teacher['total_periods']; ?></td>
                                        <td>
                                            <?php 
                                            $workload = $teacher['total_periods'];
                                            $workload_class = $workload > 30 ? 'bg-danger' : ($workload > 20 ? 'bg-warning' : 'bg-success');
                                            ?>
                                            <span class="badge <?php echo $workload_class; ?>">
                                                <?php echo $workload > 30 ? 'High' : ($workload > 20 ? 'Medium' : 'Normal'); ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Department Statistics -->
    <div class="col-md-6 mb-4">
        <div class="card report-card">
            <div class="card-header bg-white">
                <h6 class="mb-0"><i class="fas fa-building me-2 text-info"></i>Department Distribution</h6>
            </div>
            <div class="card-body">
                <?php if (empty($department_stats)): ?>
                    <div class="empty-state">
                        <p>No department data available</p>
                    </div>
                <?php else: ?>
                    <div class="chart-container">
                        <?php foreach ($department_stats as $dept): ?>
                            <div class="row align-items-center mb-3">
                                <div class="col-6">
                                    <strong><?php echo $dept['department']; ?></strong>
                                </div>
                                <div class="col-6">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <span class="badge bg-primary"><?php echo $dept['teacher_count']; ?> teachers</span>
                                        <small class="text-muted"><?php echo substr($dept['qualifications'], 0, 30); ?>...</small>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Teacher Performance -->
    <div class="col-md-6 mb-4">
        <div class="card report-card">
            <div class="card-header bg-white">
                <h6 class="mb-0"><i class="fas fa-star me-2 text-warning"></i>Teacher Performance Metrics</h6>
            </div>
            <div class="card-body">
                <?php if (empty($teacher_performance)): ?>
                    <div class="empty-state">
                        <p>No performance data available</p>
                    </div>
                <?php else: ?>
                    <div class="chart-container">
                        <?php foreach (array_slice($teacher_performance, 0, 5) as $teacher): ?>
                            <div class="row align-items-center mb-3">
                                <div class="col-7">
                                    <strong><?php echo $teacher['full_name']; ?></strong>
                                    <br>
                                    <small class="text-muted">
                                        <?php echo $teacher['assignments']; ?> assignments • 
                                        <?php echo $teacher['students_taught']; ?> students
                                    </small>
                                </div>
                                <div class="col-5 text-end">
                                    <span class="badge bg-info"><?php echo $teacher['avg_periods']; ?> periods</span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Export and Actions -->
<div class="row mt-4 no-print">
    <div class="col-12">
        <div class="card report-card">
            <div class="card-body text-center">
                <h6 class="mb-3">Export Reports</h6>
                <div class="row">
                    <div class="col-md-3 mb-2">
                        <button class="btn btn-outline-primary w-100">
                            <i class="fas fa-file-pdf me-2"></i>Export as PDF
                        </button>
                    </div>
                    <div class="col-md-3 mb-2">
                        <button class="btn btn-outline-success w-100">
                            <i class="fas fa-file-excel me-2"></i>Export as Excel
                        </button>
                    </div>
                    <div class="col-md-3 mb-2">
                        <button class="btn btn-outline-info w-100">
                            <i class="fas fa-chart-bar me-2"></i>Generate Charts
                        </button>
                    </div>
                    <div class="col-md-3 mb-2">
                        <button class="btn btn-outline-warning w-100" onclick="window.print()">
                            <i class="fas fa-print me-2"></i>Print Report
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Enhanced Reports Functionality
document.addEventListener('DOMContentLoaded', function() {
    // Initialize statistics
    initializeStats();
    
    // Add animations to report cards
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

    // Observe all report cards
    document.querySelectorAll('.report-card').forEach(card => {
        card.style.opacity = '0';
        card.style.transform = 'translateY(20px)';
        card.style.transition = 'all 0.6s ease';
        observer.observe(card);
    });

    // Handle date range changes
    const dateRangeSelect = document.querySelector('select[name="date_range"]');
    const startDateInput = document.querySelector('input[name="start_date"]');
    const endDateInput = document.querySelector('input[name="end_date"]');

    dateRangeSelect?.addEventListener('change', function() {
        const value = this.value;
        if (value !== 'custom') {
            startDateInput.disabled = true;
            endDateInput.disabled = true;
            
            // Set dates based on selection
            const today = new Date();
            let startDate, endDate;

            switch(value) {
                case 'today':
                    startDate = endDate = today.toISOString().split('T')[0];
                    break;
                case 'week':
                    startDate = new Date(today.setDate(today.getDate() - today.getDay()));
                    endDate = new Date(today.setDate(today.getDate() + 6));
                    break;
                case 'month':
                    startDate = new Date(today.getFullYear(), today.getMonth(), 1);
                    endDate = new Date(today.getFullYear(), today.getMonth() + 1, 0);
                    break;
                case 'quarter':
                    const quarter = Math.floor(today.getMonth() / 3);
                    startDate = new Date(today.getFullYear(), quarter * 3, 1);
                    endDate = new Date(today.getFullYear(), (quarter + 1) * 3, 0);
                    break;
                case 'year':
                    startDate = new Date(today.getFullYear(), 0, 1);
                    endDate = new Date(today.getFullYear(), 11, 31);
                    break;
            }

            if (startDate && endDate) {
                startDateInput.value = startDate.toISOString().split('T')[0];
                endDateInput.value = endDate.toISOString().split('T')[0];
            }
        } else {
            startDateInput.disabled = false;
            endDateInput.disabled = false;
        }
    });

    // Auto-refresh reports every 5 minutes
    setInterval(() => {
        // You can add auto-refresh logic here if needed
        console.log('Reports auto-refresh check');
    }, 300000);
});

// Initialize statistics
function initializeStats() {
    // These would typically come from your PHP data
    // For now, we'll use placeholder values that would be updated via AJAX
    const stats = {
        totalStudents: <?php echo $student_demographics ? array_sum(array_column($student_demographics, 'student_count')) : 0; ?>,
        totalTeachers: <?php echo $teacher_workload ? count($teacher_workload) : 0; ?>,
        totalRevenue: <?php echo $financial_summary['total_amount'] ?? 0; ?>,
        collectionRate: <?php echo $financial_summary['total_amount'] > 0 ? ($financial_summary['paid_amount'] / $financial_summary['total_amount'] * 100) : 0; ?>
    };

    // Update the statistics display
    document.getElementById('totalStudents').textContent = stats.totalStudents.toLocaleString();
    document.getElementById('totalTeachers').textContent = stats.totalTeachers.toLocaleString();
    document.getElementById('totalRevenue').textContent = 'ETB ' + Math.round(stats.totalRevenue).toLocaleString();
    document.getElementById('collectionRate').textContent = Math.round(stats.collectionRate) + '%';
}

// Export functionality
function exportReport(format) {
    const reportType = '<?php echo $report_type; ?>';
    const dateRange = '<?php echo $date_range; ?>';
    
    showToast(`Exporting ${reportType} report as ${format.toUpperCase()}...`, 'info');
    
    // Simulate export process
    setTimeout(() => {
        showToast('Report exported successfully!', 'success');
    }, 2000);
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

// Print optimization
function optimizeForPrint() {
    document.body.classList.add('printing');
}

// Generate chart data (placeholder for actual chart implementation)
function generateCharts() {
    showToast('Chart generation feature coming soon!', 'info');
}
</script>

<?php require_once '../includes/footer.php'; ?>