<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_role('resident');
$pageTitle = 'Resident Profile';
$activeNav = 'profile';

$conn = Database::getInstance()->getConnection();
$stmt = $conn->prepare('SELECT id, full_name, email, role, created_at FROM users WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $user['id']]);
$account = $stmt->fetch();
$subscription = get_user_subscription((int) $user['id']);

require __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2>My Profile</h2>
        <p class="page-subtitle">View and update your account details, change your password, and check your barangay subscription.</p>
    </div>
</div>

<section class="card mb-3">
    <div class="card-body" style="display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap;">
        <div>
            <div class="stat-label">Barangay Subscription</div>
            <div style="font-size: 1.05rem; font-weight: 700; color: var(--navy-800); margin-top: 3px;">
                <?= $subscription ? e($subscription['barangay_name']) : 'Not subscribed yet' ?>
            </div>
            <?php if ($subscription): ?>
                <div class="text-muted" style="font-size: 0.8rem;">Subscribed <?= e(format_datetime($subscription['subscribed_at'])) ?></div>
            <?php endif; ?>
        </div>
        <a href="<?= e(base_url('resident/subscriptions.php')) ?>" class="btn btn-secondary btn-sm">
            <?= $subscription ? 'Change Barangay' : 'Subscribe Now' ?>
        </a>
    </div>
</section>

<div class="grid-2">
    <section class="card">
        <div class="card-header">
            <h3 class="card-title">Account Information</h3>
            <span class="badge badge-muted">Resident</span>
        </div>
        <div class="card-body">
            <form id="profileForm" novalidate>
                <div class="form-group">
                    <label class="form-label" for="full_name">Full Name</label>
                    <input type="text" id="full_name" name="full_name" class="form-control" value="<?= e($account['full_name']) ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="email">Email Address</label>
                    <input type="email" id="email" name="email" class="form-control" value="<?= e($account['email']) ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Registered On</label>
                    <input type="text" class="form-control" value="<?= e(format_datetime($account['created_at'], 'F j, Y')) ?>" disabled>
                </div>
                <button type="submit" id="saveProfileBtn" class="btn btn-primary">Save Changes</button>
            </form>
        </div>
    </section>

    <section class="card">
        <div class="card-header">
            <h3 class="card-title">Change Password</h3>
        </div>
        <div class="card-body">
            <form id="passwordForm" novalidate>
                <div class="form-group">
                    <label class="form-label" for="current_password">Current Password</label>
                    <input type="password" id="current_password" name="current_password" class="form-control" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="new_password">New Password</label>
                    <input type="password" id="new_password" name="new_password" class="form-control" placeholder="At least 8 characters" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="confirm_password">Confirm New Password</label>
                    <input type="password" id="confirm_password" name="confirm_password" class="form-control" required>
                </div>
                <button type="submit" id="savePasswordBtn" class="btn btn-secondary">Update Password</button>
            </form>
        </div>
    </section>
</div>

<?php
$extraScript = <<<'HTML'
<script>
(function () {
    const profileForm = document.getElementById('profileForm');
    const passwordForm = document.getElementById('passwordForm');

    profileForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const btn = document.getElementById('saveProfileBtn');
        Abiso.setLoading(btn, true, 'Saving...');
        try {
            const res = await Abiso.api('api/auth/profile.php', {
                method: 'PUT',
                body: {
                    action: 'profile',
                    full_name: profileForm.full_name.value.trim(),
                    email: profileForm.email.value.trim(),
                },
            });
            Abiso.toast(res.message, 'success');
        } catch (err) {
            Abiso.toast(err.message, 'error');
        } finally {
            Abiso.setLoading(btn, false);
        }
    });

    passwordForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const btn = document.getElementById('savePasswordBtn');
        Abiso.setLoading(btn, true, 'Updating...');
        try {
            const res = await Abiso.api('api/auth/profile.php', {
                method: 'PUT',
                body: {
                    action: 'password',
                    current_password: passwordForm.current_password.value,
                    new_password: passwordForm.new_password.value,
                    confirm_password: passwordForm.confirm_password.value,
                },
            });
            passwordForm.reset();
            Abiso.toast(res.message, 'success');
        } catch (err) {
            Abiso.toast(err.message, 'error');
        } finally {
            Abiso.setLoading(btn, false);
        }
    });
})();
</script>
HTML;

require __DIR__ . '/../includes/footer.php';
