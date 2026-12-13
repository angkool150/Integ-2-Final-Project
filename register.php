<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_guest();

$pageTitle = 'Create Account';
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
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#E01A4F" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"></path>
            <path d="M10.3 21a2 2 0 0 0 3.4 0"></path>
        </svg>
        <span>Abiso</span>
    </a>
    <div style="display: flex; align-items: center; gap: 8px;">
        <a href="<?= e(base_url('index.php')) ?>" class="btn btn-secondary btn-sm">Back to Home</a>
        <a href="<?= e(base_url('login.php')) ?>" class="btn btn-primary btn-sm">Sign In</a>
    </div>
</nav>

<main class="auth-wrap">
    <div class="auth-split-card">
        <aside class="auth-brand-panel" aria-label="Resident benefits">
            <div>
                <span class="land-eyebrow" style="margin-bottom: 6px;">Resident Portal</span>
                <h2>Never miss an outage <span>again.</span></h2>
                <p>Register in under a minute, pick your barangay, and get timely alerts before scheduled or emergency power interruptions happen.</p>
                <ul class="auth-feature-list">
                    <li><span class="auth-feature-check">&#10003;</span><span>Targeted alerts for your exact barangay</span></li>
                    <li><span class="auth-feature-check">&#10003;</span><span>Switch your subscribed barangay anytime</span></li>
                    <li><span class="auth-feature-check">&#10003;</span><span>Report unannounced blackouts in seconds</span></li>
                </ul>
            </div>
            <div class="auth-coverage-pill">
                <span style="width: 8px; height: 8px; border-radius: 50%; background: #E01A4F;"></span>
                <span>Free for all Mati City residents</span>
            </div>
        </aside>

        <section class="auth-form-panel">
            <h1>Create Resident Account</h1>
            <p class="auth-sub">Fill in your details below to start receiving power advisories.</p>

            <div id="registerAlert" class="alert-banner alert-banner-emergency is-hidden" role="alert"></div>

            <form id="registerForm" novalidate>
                <div class="form-group">
                    <label class="form-label" for="full_name">Full name</label>
                    <input type="text" id="full_name" name="full_name" class="form-control" placeholder="e.g. Juan Dela Cruz" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="email">Email address</label>
                    <input type="email" id="email" name="email" class="form-control" placeholder="you@example.com" required autocomplete="email">
                </div>

                <div class="form-group">
                    <label class="form-label" for="barangay_id">Subscribe to barangay (optional)</label>
                    <select id="barangay_id" name="barangay_id" class="form-control">
                        <option value="">— Select later from dashboard —</option>
                        <?php foreach ($barangays as $b): ?>
                            <option value="<?= (int) $b['id'] ?>"><?= e($b['barangay_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label" for="password">Password</label>
                        <input type="password" id="password" name="password" class="form-control" placeholder="Min. 8 characters" required autocomplete="new-password">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="confirm_password">Confirm password</label>
                        <input type="password" id="confirm_password" name="confirm_password" class="form-control" placeholder="Re-enter password" required autocomplete="new-password">
                    </div>
                </div>

                <label class="show-pass-row">
                    <input type="checkbox" id="showRegPass">
                    <span>Show passwords</span>
                </label>

                <div class="pw-rules" style="margin-bottom: 16px;">
                    <span class="pw-rule" id="regRuleLen"><span id="regRuleLenIcon">&#9675;</span> At least 8 characters</span>
                    <span class="pw-rule" id="regRuleMatch"><span id="regRuleMatchIcon">&#9675;</span> Passwords match</span>
                </div>

                <button type="submit" id="registerSubmit" class="btn-rect-accent" style="width: 100%; min-height: 46px;">
                    Create Account
                </button>
            </form>

            <p class="text-muted mt-2" style="text-align: center; font-size: 0.9rem;">
                Already have an account? <a href="<?= e(base_url('login.php')) ?>"><strong>Sign in</strong></a>
            </p>
        </section>
    </div>
</main>

<?php
$extraScript = <<<'HTML'
<script>
(function () {
    const form = document.getElementById('registerForm');
    const alertBox = document.getElementById('registerAlert');
    const submitBtn = document.getElementById('registerSubmit');
    const showRegPass = document.getElementById('showRegPass');
    const ruleLen = document.getElementById('regRuleLen');
    const ruleLenIcon = document.getElementById('regRuleLenIcon');
    const ruleMatch = document.getElementById('regRuleMatch');
    const ruleMatchIcon = document.getElementById('regRuleMatchIcon');

    function syncRules() {
        const p = form.password.value;
        const c = form.confirm_password.value;
        const lenOk = p.length >= 8;
        const matchOk = p.length > 0 && p === c;
        ruleLen.classList.toggle('is-met', lenOk);
        ruleLenIcon.innerHTML = lenOk ? '&#10003;' : '&#9675;';
        ruleMatch.classList.toggle('is-met', matchOk);
        ruleMatchIcon.innerHTML = matchOk ? '&#10003;' : '&#9675;';
    }

    form.password.addEventListener('input', syncRules);
    form.confirm_password.addEventListener('input', syncRules);

    showRegPass?.addEventListener('change', () => {
        const t = showRegPass.checked ? 'text' : 'password';
        form.password.type = t;
        form.confirm_password.type = t;
    });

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
