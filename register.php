<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_guest();

$pageTitle = 'Resident Registration';
$layout = 'auth';
$barangays = [];
try {
    $barangays = get_all_barangays();
} catch (Throwable $e) {
    error_log('Register barangays load error: ' . $e->getMessage());
}

require __DIR__ . '/includes/header.php';
?>

<nav class="auth-nav">
    <a href="<?= e(base_url('index.php')) ?>" class="auth-brand">
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#e01a4f" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"></path>
            <path d="M10.3 21a2 2 0 0 0 3.4 0"></path>
        </svg>
        <span>Abiso</span>
    </a>
    <a href="<?= e(base_url('login.php')) ?>" class="btn btn-secondary btn-sm">Sign In</a>
</nav>

<main class="auth-wrap">
    <div class="auth-card" style="max-width: 500px;">
        <div class="auth-pill">Resident Portal</div>
        <h1>Create Resident Account</h1>
        <p class="auth-sub">Stay notified about scheduled and emergency power interruptions in your barangay.</p>

        <div id="registerAlert" class="alert-banner alert-banner-emergency is-hidden" role="alert"></div>

        <form id="registerForm" novalidate>
            <div class="form-group">
                <label class="form-label" for="full_name">Full Name</label>
                <input type="text" id="full_name" name="full_name" class="form-control" placeholder="e.g. Juan Dela Cruz" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="email">Email Address</label>
                <input type="email" id="email" name="email" class="form-control" placeholder="you@example.com" required autocomplete="email">
            </div>

            <div class="form-group">
                <label class="form-label" for="barangay_id">Subscribe to Barangay (Optional)</label>
                <select id="barangay_id" name="barangay_id" class="form-control">
                    <option value="">— Select later from dashboard —</option>
                    <?php foreach ($barangays as $b): ?>
                        <option value="<?= (int) $b['id'] ?>"><?= e($b['barangay_name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="form-hint">You can change your subscribed barangay anytime.</div>
            </div>

            <div class="form-grid">
                <div class="form-group">
                    <label class="form-label" for="password">Password</label>
                    <input type="password" id="password" name="password" class="form-control" placeholder="Min. 8 characters" required autocomplete="new-password">
                </div>
                <div class="form-group">
                    <label class="form-label" for="confirm_password">Confirm Password</label>
                    <input type="password" id="confirm_password" name="confirm_password" class="form-control" placeholder="Re-enter password" required autocomplete="new-password">
                </div>
            </div>

            <button type="submit" id="registerSubmit" class="btn btn-accent btn-block btn-lg mt-2">
                Create Account
            </button>
        </form>

        <p class="text-muted mt-2" style="text-align: center; font-size: 0.87rem;">
            Already have an account? <a href="<?= e(base_url('login.php')) ?>"><strong>Sign in</strong></a>
        </p>
    </div>
</main>

<?php
$extraScript = <<<'HTML'
<script>
(function () {
    const form = document.getElementById('registerForm');
    const alertBox = document.getElementById('registerAlert');
    const submitBtn = document.getElementById('registerSubmit');

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        alertBox.classList.add('is-hidden');
        Abiso.showFieldErrors(form, {});

        const payload = {
            full_name: form.full_name.value.trim(),
            email: form.email.value.trim(),
            barangay_id: form.barangay_id.value,
            password: form.password.value,
            confirm_password: form.confirm_password.value,
        };

        if (payload.password.length < 8) {
            Abiso.showFieldErrors(form, { password: 'Password must be at least 8 characters.' });
            return;
        }
        if (payload.password !== payload.confirm_password) {
            Abiso.showFieldErrors(form, { confirm_password: 'Passwords do not match.' });
            return;
        }

        Abiso.setLoading(submitBtn, true, 'Creating account...');
        try {
            const res = await Abiso.api('api/auth/register.php', {
                method: 'POST',
                body: payload,
            });
            window.location.href = res.redirect;
        } catch (err) {
            alertBox.textContent = err.message;
            alertBox.classList.remove('is-hidden');
            Abiso.showFieldErrors(form, err.errors);
            Abiso.setLoading(submitBtn, false);
        }
    });
})();
</script>
HTML;

require __DIR__ . '/includes/footer.php';
