<?php
require_once '../config.php';
require_once '../includes/auth_check.php';

// Ensure only admin can access
if (!has_role(['admin'])) {
	redirect('../index.php');
}

$page_title = "My Account - Admin";

$error = '';
$success = '';

// Load current admin user data
try {
	$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'admin'");
	$stmt->execute([$_SESSION['user_id']]);
	$admin = $stmt->fetch(PDO::FETCH_ASSOC);
	if (!$admin) {
		redirect('../index.php');
	}
} catch (PDOException $e) {
	$error = "Error loading account: " . $e->getMessage();
}

// Handle update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_account'])) {
	$full_name = clean_input($_POST['full_name']);
	$email = clean_input($_POST['email']);
	$phone = clean_input($_POST['phone']);
	$address = clean_input($_POST['address']);

	if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
		$error = 'Invalid email address!';
	} else {
		try {
			// Ensure email is unique
			$check = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
			$check->execute([$email, $_SESSION['user_id']]);
			if ($check->fetch()) {
				$error = 'Email is already in use by another user!';
			} else {
				$upd = $pdo->prepare("UPDATE users SET full_name = ?, email = ?, phone = ?, address = ? WHERE id = ?");
				$upd->execute([$full_name, $email, $phone, $address, $_SESSION['user_id']]);
				$_SESSION['user_name'] = $full_name;
				$_SESSION['user_email'] = $email;
				$success = 'Account updated successfully!';
				// Refresh data
				$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
				$stmt->execute([$_SESSION['user_id']]);
				$admin = $stmt->fetch(PDO::FETCH_ASSOC);
			}
		} catch (PDOException $e) {
			$error = 'Update failed: ' . $e->getMessage();
		}
	}
}

require_once '../includes/header.php';
?>

<div class="row">
	<div class="col-12 mb-4">
		<div class="card bg-gradient-primary ">
			<div class="card-body">
				<h3 class="card-title mb-1"><i class="fas fa-user-cog me-2"></i>My Account</h3>
				<p class="opacity-75 mb-0">Update your profile information</p>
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
	<div class="col-lg-8 mx-auto">
		<div class="card shadow">
			<div class="card-header bg-white py-3">
				<h6 class="m-0 font-weight-bold text-primary"><i class="fas fa-id-card me-2"></i>Profile Information</h6>
			</div>
			<div class="card-body">
				<form method="POST">
					<div class="row">
						<div class="col-md-6">
							<div class="mb-3">
								<label class="form-label">Full Name <span class="text-danger">*</span></label>
								<input type="text" class="form-control" name="full_name" value="<?php echo htmlspecialchars($admin['full_name'] ?? ''); ?>" required>
							</div>
						</div>
						<div class="col-md-6">
							<div class="mb-3">
								<label class="form-label">Email <span class="text-danger">*</span></label>
								<input type="email" class="form-control" name="email" value="<?php echo htmlspecialchars($admin['email'] ?? ''); ?>" required>
							</div>
						</div>
					</div>

					<div class="row">
						<div class="col-md-6">
							<div class="mb-3">
								<label class="form-label">Phone</label>
								<input type="tel" class="form-control" name="phone" value="<?php echo htmlspecialchars($admin['phone'] ?? ''); ?>">
							</div>
						</div>
						<div class="col-md-6">
							<div class="mb-3">
								<label class="form-label">Role</label>
								<input type="text" class="form-control" value="Admin" disabled style="background-color:#e9ecef;">
							</div>
						</div>
					</div>

					<div class="mb-3">
						<label class="form-label">Address</label>
						<textarea class="form-control" name="address" rows="3"><?php echo htmlspecialchars($admin['address'] ?? ''); ?></textarea>
					</div>

					<div class="d-flex justify-content-between align-items-center">
						<a href="admin_dashboard.php" class="btn btn-secondary"><i class="fas fa-arrow-left me-1"></i>Back to Dashboard</a>
						<div>
							<a href="../change_password.php" class="btn btn-outline-primary"><i class="fas fa-lock me-1"></i>Change Password</a>
							<button type="submit" name="update_account" class="btn btn-primary"><i class="fas fa-save me-1"></i>Save Changes</button>
						</div>
					</div>
				</form>
			</div>
		</div>
	</div>
</div>

<?php require_once '../includes/footer.php'; ?>
