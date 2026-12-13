<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_guest();

$pageTitle = 'Create account';
$layout = 'auth';
$barangays = [];

try {
    $barangays = get_all_barangays();
} catch (Throwable $e) {
    error_log('Register load error: ' . $e->getMessage());
}

require __DIR__ . '/includes/header.php';
?>

<main class="auth-wrap">
    <div class="auth-split-card">
        <aside class="auth-brand-panel" aria-label="About Abiso">
            <a href="<?= e(base_url('index.php')) ?>" class="brand-link" style="justify-content: flex-start;">
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#E01A4F" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10 21h4"/>
                </svg>
                <span class="brand-name" style="font-size: 28px;">Abiso</span>
            </a>

            <div>
                <h2 style="margin-bottom: 0;">Pick your barangay. <span>Stay ready.</span></h2>
            </div>

            <div class="auth-brand-foot">Community Power Interruption Alert System</div>
        </aside>

        <section class="auth-form-panel">
            <form id="registerForm" class="auth-form-inner" novalidate>
                <nav class="auth-mode-switch" aria-label="Account">
                    <a href="<?= e(base_url('login.php')) ?>" class="auth-mode-tab">Log in</a>
                    <a href="<?= e(base_url('register.php')) ?>" class="auth-mode-tab is-active" aria-current="page">Sign up</a>
                </nav>

                <h1>Create your account</h1>
                <p class="auth-sub">It takes less than a minute.</p>

                <div id="registerAlert" class="alert-banner alert-banner-emergency is-hidden" role="alert" style="margin-bottom: 0;"></div>

                <div class="form-group">
                    <label class="form-label" for="full_name">Full name</label>
                    <input type="text" id="full_name" name="full_name" class="form-control" required autocomplete="name">
                </div>

                <div class="form-group">
                    <label class="form-label" for="email">Email address</label>
                    <input type="email" id="email" name="email" class="form-control" required autocomplete="email">
                </div>

                <div class="form-group">
                    <label class="form-label" for="barangay_id">Barangay</label>
                    <select id="barangay_id" name="barangay_id" class="form-control">
                        <option value="">Choose your barangay</option>
                        <?php foreach ($barangays as $b): ?>
                            <?php $shortB = preg_replace('/^Barangay\s+/i', '', $b['barangay_name']); ?>
                            <option value="<?= (int) $b['id'] ?>" data-bname="<?= e($b['barangay_name']) ?>"><?= e($shortB) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-grid" style="gap: 12px;">
                    <div class="form-group">
                        <label class="form-label" for="password">Password</label>
                        <div class="pw-input-wrap">
                            <input type="password" id="password" name="password" class="form-control" required autocomplete="new-password">
                            <button type="button" class="pw-inline-toggle" data-toggle-target="password" aria-pressed="false">Show</button>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="confirm_password">Confirm password</label>
                        <div class="pw-input-wrap">
                            <input type="password" id="confirm_password" name="confirm_password" class="form-control" required autocomplete="new-password">
                            <button type="button" class="pw-inline-toggle" data-toggle-target="confirm_password" aria-pressed="false">Show</button>
                        </div>
                    </div>
                </div>

                <div class="pw-strength-bars" id="pwStrengthBars" aria-hidden="true">
                    <span></span><span></span><span></span>
                </div>
                <small class="form-hint" id="pwStrengthHint" style="margin-top: -10px;" aria-live="polite">Use at least 8 characters.</small>

                <button type="submit" id="registerSubmit" class="auth-submit-btn">Create account</button>

                <p style="margin: 0; text-align: center;">
                    <a href="<?= e(base_url('index.php')) ?>" class="auth-back-link">&larr; Back to home</a>
                </p>
            </form>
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
    const meterSpans = Array.from(document.querySelectorAll('#pwStrengthBars span'));
    const strengthHint = document.getElementById('pwStrengthHint');

    document.querySelectorAll('.pw-inline-toggle[data-toggle-target]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const input = document.getElementById(btn.dataset.toggleTarget);
            if (!input) return;
            const isPw = input.type === 'password';
            input.type = isPw ? 'text' : 'password';
            btn.textContent = isPw ? 'Hide' : 'Show';
            btn.setAttribute('aria-pressed', isPw ? 'true' : 'false');
        });
    });

    form.password.addEventListener('input', () => {
        const v = form.password.value;
        const n = v.length < 8 ? (v ? 1 : 0) : (/\d/.test(v) && /[a-z]/i.test(v) ? 3 : 2);
        meterSpans.forEach((x, i) => x.classList.toggle('on', i < n));
        strengthHint.textContent = ['Use at least 8 characters.', 'Too short', 'Good. Add a number to make it stronger.', 'Strong password'][n];
    });

    form.addEventListener('input', () => alertBox.classList.add('is-hidden'));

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
            alertBox.textContent = 'Your password needs at least 8 characters.';
            alertBox.classList.remove('is-hidden');
            return;
        }
        if (payload.password !== payload.confirm_password) {
            alertBox.textContent = "The two passwords don't match.";
            alertBox.classList.remove('is-hidden');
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
