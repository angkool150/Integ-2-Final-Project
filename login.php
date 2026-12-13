<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_guest();

$pageTitle = 'Log in';
$layout = 'auth';
$retryAfter = login_rate_limit_remaining();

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
                <h2 style="margin-bottom: 0;">The next interruptions, <span>before they happen.</span></h2>
            </div>

            <div class="auth-brand-foot">Community Power Interruption Alert System</div>
        </aside>

        <section class="auth-form-panel">
            <form id="loginForm" class="auth-form-inner" novalidate>
                <nav class="auth-mode-switch" aria-label="Account">
                    <a href="<?= e(base_url('login.php')) ?>" class="auth-mode-tab is-active" aria-current="page">Log in</a>
                    <a href="<?= e(base_url('register.php')) ?>" class="auth-mode-tab">Sign up</a>
                </nav>

                <h1>Welcome back</h1>
                <p class="auth-sub">Log in to see alerts for your barangay.</p>

                <div id="loginAlert" class="alert-banner alert-banner-emergency is-hidden" role="alert" style="margin-bottom: 0;"></div>

                <div class="form-group">
                    <label class="form-label" for="email">Email address</label>
                    <input type="email" id="email" name="email" class="form-control" placeholder="you@example.com" required autocomplete="email">
                </div>

                <div class="form-group">
                    <label class="form-label" for="password">Password</label>
                    <div class="pw-input-wrap">
                        <input type="password" id="password" name="password" class="form-control" required autocomplete="current-password">
                        <button type="button" class="pw-inline-toggle" id="toggleLoginPass" aria-label="Show password" aria-pressed="false">Show</button>
                    </div>
                </div>

                <button type="submit" id="loginSubmit" class="auth-submit-btn">Log in</button>

                <p style="margin: 0; text-align: center;">
                    <a href="<?= e(base_url('index.php')) ?>" class="auth-back-link">&larr; Back to home</a>
                </p>

                <div class="demo-box" style="margin-top: 4px;">
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap;">
                        <strong>Demo accounts</strong>
                        <div style="display: flex; gap: 6px;">
                            <button type="button" class="btn btn-soft-blue btn-sm" id="fillAdminBtn" style="min-height: 30px; padding: 0 12px; font-size: 12px;">Admin</button>
                            <button type="button" class="btn btn-white btn-sm" id="fillResidentBtn" style="min-height: 30px; padding: 0 12px; font-size: 12px; box-shadow: var(--shadow-sm);">Resident</button>
                        </div>
                    </div>
                </div>
            </form>
        </section>
    </div>
</main>

<?php
$initialRetryAfter = (int) $retryAfter;
$extraScript = <<<HTML
<script>
(function () {
    const form = document.getElementById('loginForm');
    const alertBox = document.getElementById('loginAlert');
    const submitBtn = document.getElementById('loginSubmit');
    const fillAdminBtn = document.getElementById('fillAdminBtn');
    const fillResidentBtn = document.getElementById('fillResidentBtn');
    const togglePass = document.getElementById('toggleLoginPass');
    const lockableControls = [form.email, form.password, submitBtn, fillAdminBtn, fillResidentBtn].filter(Boolean);
    const initialRetryAfter = {$initialRetryAfter};
    let lockoutTimer = null;

    togglePass?.addEventListener('click', () => {
        const isPw = form.password.type === 'password';
        form.password.type = isPw ? 'text' : 'password';
        togglePass.textContent = isPw ? 'Hide' : 'Show';
        togglePass.setAttribute('aria-pressed', isPw ? 'true' : 'false');
    });

    function setLockedState(locked) {
        lockableControls.forEach((el) => {
            el.disabled = locked;
        });
    }

    function formatCountdown(sec) {
        const mins = Math.floor(sec / 60);
        const secs = sec % 60;
        return String(mins).padStart(2, '0') + ':' + String(secs).padStart(2, '0');
    }

    function startLockoutCountdown(seconds) {
        if (lockoutTimer) {
            clearInterval(lockoutTimer);
            lockoutTimer = null;
        }
        let sec = Math.max(1, Math.ceil(Number(seconds) || 60));

        const tick = () => {
            if (sec <= 0) {
                clearInterval(lockoutTimer);
                lockoutTimer = null;
                setLockedState(false);
                submitBtn.textContent = 'Log in';
                alertBox.classList.add('is-hidden');
                return;
            }
            const formatted = formatCountdown(sec);
            setLockedState(true);
            submitBtn.textContent = 'Locked (' + formatted + ')';
            alertBox.innerHTML = '<div><strong>Too many failed login attempts</strong><div style="font-size: 0.9rem; margin-top: 2px;">Login is locked. Try again in <strong style="font-variant-numeric: tabular-nums;">' + formatted + '</strong>.</div></div>';
            alertBox.classList.remove('is-hidden');
            sec -= 1;
        };

        tick();
        lockoutTimer = setInterval(tick, 1000);
    }

    if (initialRetryAfter > 0) {
        startLockoutCountdown(initialRetryAfter);
    }

    fillAdminBtn?.addEventListener('click', () => {
        form.email.value = 'admin@abiso.local';
        form.password.value = 'Admin123!';
    });
    fillResidentBtn?.addEventListener('click', () => {
        form.email.value = 'juan@abiso.local';
        form.password.value = 'Resident123!';
    });

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (lockoutTimer) return;
        alertBox.classList.add('is-hidden');

        const email = form.email.value.trim();
        const password = form.password.value;
        if (!email || !password) {
            alertBox.textContent = 'Please enter your email and password.';
            alertBox.classList.remove('is-hidden');
            return;
        }

        Abiso.setLoading(submitBtn, true, 'Logging in...');
        try {
            const res = await Abiso.api('api/auth/login.php', {
                method: 'POST',
                body: { email, password },
            });
            window.location.href = res.redirect;
        } catch (err) {
            Abiso.setLoading(submitBtn, false);
            if (err.status === 429) {
                startLockoutCountdown(Number(err.payload?.retry_after) || 60);
            } else {
                alertBox.textContent = err.message;
                alertBox.classList.remove('is-hidden');
            }
        }
    });
})();
</script>
HTML;

require __DIR__ . '/includes/footer.php';
