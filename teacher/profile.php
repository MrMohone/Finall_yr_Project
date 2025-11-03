<?php
require_once '../config.php';
require_once '../includes/auth_check.php';

if (!has_role(['teacher'])) {
	redirect('../index.php');
}

$page_title = 'My Profile - Teacher';

$error = '';
$success = '';

// Load current user data
try {
	$userStmt = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'teacher'");
	$userStmt->execute([$_SESSION['user_id']]);
	$user = $userStmt->fetch(PDO::FETCH_ASSOC);
	if (!$user) {
		redirect('../index.php');
	}
	$teacherStmt = $pdo->prepare("SELECT t.*, u.email, u.full_name, u.phone, u.address, u.status, u.created_at FROM teachers t JOIN users u ON t.user_id = u.id WHERE u.id = ?");
	$teacherStmt->execute([$_SESSION['user_id']]);
	$teacher = $teacherStmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
	$error = 'Error loading profile: ' . $e->getMessage();
}

// Handle update (non-sensitive only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
	$full_name = clean_input($_POST['full_name']);
	$phone = clean_input($_POST['phone']);
	$address = clean_input($_POST['address']);
	$profile_picture_filename = $user['profile_picture'] ?? null;

	try {
		if (!empty($_FILES['profile_picture']['name'])) {
			$uploaded = upload_file($_FILES['profile_picture'], 'profile_pictures');
			if ($uploaded) {
				$profile_picture_filename = $uploaded;
			}
		}

		$upd = $pdo->prepare("UPDATE users SET full_name = ?, phone = ?, address = ?, profile_picture = ? WHERE id = ?");
		$upd->execute([$full_name, $phone, $address, $profile_picture_filename, $_SESSION['user_id']]);

		$_SESSION['user_name'] = $full_name;
		$success = 'Profile updated successfully!';

		$userStmt->execute([$_SESSION['user_id']]);
		$user = $userStmt->fetch(PDO::FETCH_ASSOC);
		$teacherStmt->execute([$_SESSION['user_id']]);
		$teacher = $teacherStmt->fetch(PDO::FETCH_ASSOC);
	} catch (PDOException $e) {
		$error = 'Update failed: ' . $e->getMessage();
	}
}

require_once '../includes/header.php';
?>

<div class="row">
	<div class="col-12 mb-4">
		<div class="card bg-gradient-primary ">
			<div class="card-body d-flex align-items-center">
				<div class="me-3">
					<div class="avatar bg-light rounded-circle d-flex align-items-center justify-content-center" style="width:64px;height:64px;">
						<i class="fas fa-chalkboard-teacher text-primary fs-4"></i>
					</div>
				</div>
				<div>
					<h3 class="card-title mb-1">My Profile</h3>
					<p class="opacity-75 mb-0">Update your personal information</p>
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

<div class="row g-4">
	<div class="col-lg-8">
		<div class="card shadow">
			<div class="card-header bg-white py-3">
				<h6 class="m-0 font-weight-bold text-primary"><i class="fas fa-id-card me-2"></i>Profile Information</h6>
			</div>
			<div class="card-body">
				<form method="POST" enctype="multipart/form-data">
					<div class="row">
						<div class="col-md-6">
							<div class="mb-3">
								<label class="form-label">Full Name <span class="text-danger">*</span></label>
								<input type="text" class="form-control" name="full_name" value="<?php echo htmlspecialchars($user['full_name'] ?? ''); ?>" required>
							</div>
						</div>
						<div class="col-md-6">
							<div class="mb-3">
								<label class="form-label">Phone</label>
								<input type="tel" class="form-control" name="phone" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>">
							</div>
						</div>
					</div>

					<div class="mb-3">
						<label class="form-label">Address</label>
						<textarea class="form-control" name="address" rows="3"><?php echo htmlspecialchars($user['address'] ?? ''); ?></textarea>
					</div>

					<div class="mb-3">
						<label class="form-label">Profile Picture</label>
						<div class="d-flex align-items-center">
							<div class="me-3">
								<?php $pp = $user['profile_picture'] ? ('../assets/uploads/profile_pictures/' . $user['profile_picture']) : '../assets/images/logo.png'; ?>
								<img src="<?php echo $pp; ?>" alt="Profile" class="rounded-circle" style="width:64px;height:64px;object-fit:cover;">
							</div>
							<input type="file" name="profile_picture" accept="image/*" class="form-control">
						</div>
						<small class="text-muted">JPG/PNG, max 2MB.</small>
					</div>

					<div class="d-flex justify-content-between align-items-center">
						<a href="teacher_dashboard.php" class="btn btn-secondary"><i class="fas fa-arrow-left me-1"></i>Back to Dashboard</a>
						<div>
							<a href="../change_password.php" class="btn btn-outline-primary"><i class="fas fa-lock me-1"></i>Change Password</a>
							<button type="submit" name="update_profile" class="btn btn-primary"><i class="fas fa-save me-1"></i>Save Changes</button>
						</div>
					</div>
				</form>
			</div>
		</div>
	</div>

	<div class="col-lg-4">
		<div class="card shadow">
			<div class="card-header bg-white py-3">
				<h6 class="m-0 font-weight-bold text-primary"><i class="fas fa-info-circle me-2"></i>School Info</h6>
			</div>
			<div class="card-body">
				<?php if ($teacher): ?>
					<div class="mb-2"><small class="text-muted">Teacher ID</small><div><strong><?php echo htmlspecialchars($teacher['teacher_id'] ?? ''); ?></strong></div></div>
					<div class="mb-2"><small class="text-muted">Department</small><div><strong><?php echo htmlspecialchars($teacher['department'] ?? ''); ?></strong></div></div>
					<div class="mb-2"><small class="text-muted">Qualification</small><div><strong><?php echo htmlspecialchars($teacher['qualification'] ?? ''); ?></strong></div></div>
					<div class="mb-2"><small class="text-muted">Specialization</small><div><strong><?php echo htmlspecialchars($teacher['specialization'] ?? ''); ?></strong></div></div>
					<div class="mb-2"><small class="text-muted">Account Status</small><div><span class="badge bg-<?php echo ($teacher['status'] ?? '') === 'active' ? 'success' : 'secondary'; ?>"><?php echo htmlspecialchars($teacher['status'] ?? ''); ?></span></div></div>
					<div class="mb-2"><small class="text-muted">Member Since</small><div><strong><?php echo format_date($teacher['created_at'] ?? date('Y-m-d H:i:s')); ?></strong></div></div>
				<?php else: ?>
					<p class="text-muted">No school information available.</p>
				<?php endif; ?>
			</div>
		</div>
	</div>
</div>

<?php require_once '../includes/footer.php'; ?>
