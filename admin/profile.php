<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_role('admin');
$pageTitle = 'Admin Profile';
$activeNav = 'profile';

$conn = Database::getInstance()->getConnection();
$stmt = $conn->prepare('SELECT id, full_name, email, role, created_at FROM users WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $user['id']]);
$account = $stmt->fetch();

require __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2>Administrator Profile</h2>
        <p class="page-subtitle">Manage your administrator account information and password.</p>
    </div>
</div>

<div class="grid-2">
    <section class="card">
        <div class="card-header">
            <h3 class="card-title">Account Information</h3>
            <span class="badge badge-scheduled">Administrator</span>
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
                    <label class="form-label">Member Since</label>
                    <input type="text" class="form-control" value="<?= e(format_datetime($account['created_at'], 'F j, Y')) ?>" disabled>
                </div>
                <button type="submit" id="saveProfileBtn" class="btn btn-primary">Save Profile</button>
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
        const newName = profileForm.full_name.value.trim();
        const newEmail = profileForm.email.value.trim();
        Abiso.setLoading(btn, true, 'Saving...');
        try {
            const res = await Abiso.api('api/auth/profile.php', {
                method: 'PUT',
                body: {
                    action: 'profile',
                    full_name: newName,
                    email: newEmail,
                },
            });
            const parts = newName.split(/\s+/).filter(Boolean);
            const initials = parts.length ? ((parts[0][0] || '') + (parts.length > 1 ? (parts[parts.length - 1][0] || '') : '')).toUpperCase() : 'AB';
            document.querySelectorAll('.topbar-user-pill .avatar').forEach((el) => { el.textContent = initials; });
            const topbarName = document.querySelector('.topbar-user-name');
            if (topbarName) topbarName.textContent = newName;
            Abiso.toast(res.message, 'success');
        } catch (err) {
            Abiso.toast(err.message, 'error');
        } finally {
            Abiso.setLoading(btn, false);
        }
    });

    passwordForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const cur = passwordForm.current_password.value;
        const np = passwordForm.new_password.value;
        const cp = passwordForm.confirm_password.value;
        if (!cur || np.length < 8) {
            Abiso.toast('Provide your current password and a new password of at least 8 characters.', 'error');
            return;
        }
        if (np !== cp) {
            Abiso.toast('New passwords do not match.', 'error');
            return;
        }
        const btn = document.getElementById('savePasswordBtn');
        Abiso.setLoading(btn, true, 'Updating...');
        try {
            const res = await Abiso.api('api/auth/profile.php', {
                method: 'PUT',
                body: {
                    action: 'password',
                    current_password: cur,
                    new_password: np,
                    confirm_password: cp,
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
