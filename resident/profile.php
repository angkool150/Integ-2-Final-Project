<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_role('resident');
$pageTitle = 'My Profile';
$activeNav = 'profile';

$conn = Database::getInstance()->getConnection();
$stmt = $conn->prepare('SELECT id, full_name, email, role, created_at FROM users WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $user['id']]);
$account = $stmt->fetch();
$subscription = get_user_subscription((int) $user['id']);

require __DIR__ . '/../includes/header.php';
?>

<p class="page-subtitle" style="margin-top: -10px; margin-bottom: 18px;">Your account details and password.</p>

<section class="profile-hero-dark">
    <div class="profile-hero-left">
        <span class="profile-avatar-xl"><?= e(user_initials($account['full_name'])) ?></span>
        <div>
            <div class="profile-hero-name" id="heroProfileName"><?= e($account['full_name']) ?></div>
            <div class="profile-hero-email" id="heroProfileEmail"><?= e($account['email']) ?></div>
            <div class="profile-meta-pills">
                <span class="profile-pill">Resident</span>
                <span class="profile-pill">Member since <?= e(format_datetime($account['created_at'], 'M j, Y')) ?></span>
            </div>
        </div>
    </div>

    <div class="profile-sub-box">
        <small>Subscribed to</small>
        <strong><?= $subscription ? e($subscription['barangay_name']) : 'No barangay yet' ?></strong>
        <a href="<?= e(base_url('resident/subscriptions.php')) ?>" class="btn-sub-white">
            <?= $subscription ? 'Change barangay' : 'Choose barangay' ?>
        </a>
    </div>
</section>

<div class="grid-2" style="align-items: stretch;">
    <section class="profile-card">
        <h2>Account information</h2>
        <form id="profileForm" novalidate>
            <div class="form-group">
                <label class="form-label" for="full_name">Full name</label>
                <input type="text" id="full_name" name="full_name" class="form-control" value="<?= e($account['full_name']) ?>" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="email">Email address</label>
                <input type="email" id="email" name="email" class="form-control" value="<?= e($account['email']) ?>" required>
            </div>
            <div class="profile-card-foot">
                <button type="submit" id="saveProfileBtn" class="btn-rect-accent" disabled>Save changes</button>
            </div>
        </form>
    </section>

    <section class="profile-card">
        <h2>Change password</h2>
        <form id="passwordForm" novalidate>
            <div class="form-group">
                <label class="form-label" for="current_password">Current password</label>
                <input type="password" id="current_password" name="current_password" class="form-control" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="new_password">New password</label>
                <input type="password" id="new_password" name="new_password" class="form-control" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="confirm_password">Confirm new password</label>
                <input type="password" id="confirm_password" name="confirm_password" class="form-control" required>
            </div>

            <label class="show-pass-row">
                <input type="checkbox" id="showPasswordsToggle">
                <span>Show passwords</span>
            </label>

            <div class="pw-rules">
                <span class="pw-rule" id="ruleLength"><span id="ruleLengthIcon">&#9675;</span> At least 8 characters</span>
                <span class="pw-rule" id="ruleMatch"><span id="ruleMatchIcon">&#9675;</span> New passwords match</span>
            </div>

            <div class="profile-card-foot">
                <button type="submit" id="savePasswordBtn" class="btn-rect-accent" disabled>Update password</button>
            </div>
        </form>
    </section>
</div>

<?php
$extraScript = <<<'HTML'
<script>
(function () {
    const profileForm = document.getElementById('profileForm');
    const saveProfileBtn = document.getElementById('saveProfileBtn');
    const heroName = document.getElementById('heroProfileName');
    const heroEmail = document.getElementById('heroProfileEmail');

    let origName = profileForm.full_name.value.trim();
    let origEmail = profileForm.email.value.trim();

    function syncProfileDirty() {
        const nameNow = profileForm.full_name.value.trim();
        const emailNow = profileForm.email.value.trim();
        const dirty = (nameNow !== origName || emailNow !== origEmail) && nameNow.length > 0 && emailNow.length > 0;
        saveProfileBtn.disabled = !dirty;
    }

    profileForm.full_name.addEventListener('input', syncProfileDirty);
    profileForm.email.addEventListener('input', syncProfileDirty);

    profileForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        Abiso.setLoading(saveProfileBtn, true, 'Saving...');
        try {
            const newName = profileForm.full_name.value.trim();
            const newEmail = profileForm.email.value.trim();
            const res = await Abiso.api('api/auth/profile.php', {
                method: 'PUT',
                body: {
                    action: 'profile',
                    full_name: newName,
                    email: newEmail,
                },
            });
            origName = newName;
            origEmail = newEmail;
            if (heroName) heroName.textContent = newName;
            if (heroEmail) heroEmail.textContent = newEmail;
            const parts = newName.split(/\s+/).filter(Boolean);
            const initials = parts.length ? ((parts[0][0] || '') + (parts.length > 1 ? (parts[parts.length - 1][0] || '') : '')).toUpperCase() : 'AB';
            document.querySelectorAll('.profile-avatar-xl, .topbar-user-pill .avatar').forEach((el) => { el.textContent = initials; });
            const topbarName = document.querySelector('.topbar-user-name');
            if (topbarName) topbarName.textContent = newName;
            Abiso.toast(res.message, 'success');
        } catch (err) {
            Abiso.toast(err.message, 'error');
        } finally {
            Abiso.setLoading(saveProfileBtn, false);
            syncProfileDirty();
        }
    });

    // Password form + live validation pills + Show passwords toggle
    const passwordForm = document.getElementById('passwordForm');
    const savePasswordBtn = document.getElementById('savePasswordBtn');
    const showToggle = document.getElementById('showPasswordsToggle');
    const ruleLength = document.getElementById('ruleLength');
    const ruleLengthIcon = document.getElementById('ruleLengthIcon');
    const ruleMatch = document.getElementById('ruleMatch');
    const ruleMatchIcon = document.getElementById('ruleMatchIcon');

    function syncPasswordState() {
        const cur = passwordForm.current_password.value;
        const np = passwordForm.new_password.value;
        const cp = passwordForm.confirm_password.value;

        const lenOk = np.length >= 8;
        const matchOk = np.length > 0 && np === cp;

        ruleLength.classList.toggle('is-met', lenOk);
        ruleLengthIcon.innerHTML = lenOk ? '&#10003;' : '&#9675;';
        ruleMatch.classList.toggle('is-met', matchOk);
        ruleMatchIcon.innerHTML = matchOk ? '&#10003;' : '&#9675;';

        savePasswordBtn.disabled = !(cur.length > 0 && lenOk && matchOk);
    }

    ['current_password', 'new_password', 'confirm_password'].forEach((name) => {
        passwordForm[name].addEventListener('input', syncPasswordState);
    });

    showToggle.addEventListener('change', () => {
        const t = showToggle.checked ? 'text' : 'password';
        passwordForm.current_password.type = t;
        passwordForm.new_password.type = t;
        passwordForm.confirm_password.type = t;
    });

    passwordForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        Abiso.setLoading(savePasswordBtn, true, 'Updating...');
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
            showToggle.checked = false;
            ['current_password', 'new_password', 'confirm_password'].forEach((n) => (passwordForm[n].type = 'password'));
            Abiso.toast(res.message, 'success');
        } catch (err) {
            Abiso.toast(err.message, 'error');
        } finally {
            Abiso.setLoading(savePasswordBtn, false);
            syncPasswordState();
        }
    });
})();
</script>
HTML;

require __DIR__ . '/../includes/footer.php';
