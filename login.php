<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_guest();

$pageTitle = 'Sign In';
$layout = 'auth';
$retryAfter = login_rate_limit_remaining();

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
        <a href="<?= e(base_url('register.php')) ?>" class="btn btn-accent btn-sm">Get Started</a>
    </div>
</nav>

<main class="auth-wrap">
    <div class="auth-split-card">
        <aside class="auth-brand-panel" aria-label="About Abiso">
            <div>
                <span class="land-eyebrow" style="margin-bottom: 6px;">Power Interruption Alerts</span>
                <h2>Stay informed.<br>Be <span>prepared.</span></h2>
                <p>Track scheduled maintenance, live emergency restoration countdowns, and verified outage reports in your Mati City barangay.</p>
                <ul class="auth-feature-list">
                    <li><span class="auth-feature-check">&#10003;</span><span>Live outage countdown &amp; power timeline</span></li>
                    <li><span class="auth-feature-check">&#10003;</span><span>Instant alerts for your subscribed barangay</span></li>
                    <li><span class="auth-feature-check">&#10003;</span><span>Verified community outage reporting</span></li>
                </ul>
            </div>
            <div class="auth-coverage-pill">
                <span style="width: 8px; height: 8px; border-radius: 50%; background: #4C8DF1;"></span>
                <span>26 Mati City Barangays Covered</span>
            </div>
        </aside>

        <section class="auth-form-panel">
            <h1>Welcome back</h1>
            <p class="auth-sub">Sign in to your resident or administrator account.</p>

            <div id="loginAlert" class="alert-banner alert-banner-emergency is-hidden" role="alert"></div>

            <form id="loginForm" novalidate>
                <div class="form-group">
                    <label class="form-label" for="email">Email address</label>
                    <input type="email" id="email" name="email" class="form-control" placeholder="you@abiso.local" required autocomplete="email">
                </div>

                <div class="form-group">
                    <label class="form-label" for="password">Password</label>
                    <input type="password" id="password" name="password" class="form-control" placeholder="Enter your password" required autocomplete="current-password">
                </div>

                <label class="show-pass-row" style="margin-bottom: 14px;">
                    <input type="checkbox" id="showLoginPass">
                    <span>Show password</span>
                </label>

                <button type="submit" id="loginSubmit" class="btn-rect-accent" style="width: 100%; min-height: 46px;">
                    Sign In
                </button>
            </form>

            <p class="text-muted mt-2" style="text-align: center; font-size: 0.9rem;">
                New resident? <a href="<?= e(base_url('register.php')) ?>"><strong>Create an account</strong></a>
            </p>

            <div class="demo-box">
                <div><strong>Quick Demo Access</strong></div>
                <div style="margin-top: 3px;">Admin: <code>admin@abiso.local</code> / <code>Admin123!</code></div>
                <div>Resident: <code>juan@abiso.local</code> / <code>Resident123!</code></div>
                <div class="demo-fill-row">
                    <button type="button" class="btn btn-soft-blue btn-sm" id="fillAdminBtn">Fill Admin</button>
                    <button type="button" class="btn btn-white btn-sm" id="fillResidentBtn" style="box-shadow: var(--shadow-sm);">Fill Resident</button>
                </div>
            </div>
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
    const showPass = document.getElementById('showLoginPass');
    const lockableControls = [form.email, form.password, submitBtn, fillAdminBtn, fillResidentBtn].filter(Boolean);
    const initialRetryAfter = {$initialRetryAfter};
    let lockoutTimer = null;

    showPass?.addEventListener('change', () => {
        form.password.type = showPass.checked ? 'text' : 'password';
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
                submitBtn.textContent = 'Sign In';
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

        Abiso.setLoading(submitBtn, true, 'Signing in...');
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
