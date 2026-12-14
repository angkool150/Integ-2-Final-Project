/**
 * ABISO Vanilla JavaScript Core
 * - Fetch API wrapper with CSRF header
 * - Toast notifications, reusable modals & confirmation dialogs
 * - Mobile navigation drawer
 * - Notification dropdown + 30-second in-app polling for residents
 */
(function () {
    'use strict';

    const cfg = window.ABISO_CONFIG || { baseUrl: '', csrfToken: '', role: null, isLoggedIn: false };

    function url(path) {
        const clean = String(path || '').replace(/^\/+/, '');
        return (cfg.baseUrl || '') + '/' + clean;
    }

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function formatDate(isoString) {
        if (!isoString) return '—';
        const d = new Date(String(isoString).replace(' ', 'T'));
        if (Number.isNaN(d.getTime())) return isoString;
        return d.toLocaleString('en-US', {
            month: 'short',
            day: 'numeric',
            year: 'numeric',
            hour: 'numeric',
            minute: '2-digit',
        });
    }

    async function api(endpoint, options = {}) {
        const method = (options.method || 'GET').toUpperCase();
        const headers = Object.assign({ Accept: 'application/json' }, options.headers || {});
        const fetchOpts = { method, headers, credentials: 'same-origin' };

        if (method !== 'GET' && method !== 'HEAD') {
            headers['X-CSRF-Token'] = cfg.csrfToken || document.querySelector('meta[name="csrf-token"]')?.content || '';
        }

        if (options.body !== undefined) {
            headers['Content-Type'] = 'application/json';
            fetchOpts.body = JSON.stringify(options.body);
        }

        const res = await fetch(url(endpoint), fetchOpts);
        let data = {};
        try {
            data = await res.json();
        } catch {
            data = { success: false, message: 'Unexpected server response.' };
        }

        if (data && data.csrf_token) {
            cfg.csrfToken = data.csrf_token;
            const meta = document.querySelector('meta[name="csrf-token"]');
            if (meta) meta.content = data.csrf_token;
        }

        if (!res.ok || data.success === false) {
            const err = new Error(data.message || `Request failed (${res.status}).`);
            err.status = res.status;
            err.errors = data.errors || {};
            err.payload = data;
            throw err;
        }

        return data;
    }

    function toast(message, type = 'info') {
        const container = document.getElementById('toastContainer');
        if (!container) return;
        const el = document.createElement('div');
        el.className = `toast toast-${type}`;
        el.textContent = message;
        container.appendChild(el);
        setTimeout(() => {
            el.style.opacity = '0';
            el.style.transition = 'opacity 0.25s ease';
            setTimeout(() => el.remove(), 260);
        }, 3800);
    }

    function setLoading(button, loading, loadingText = 'Saving...') {
        if (!button) return;
        if (loading) {
            button.dataset.origHtml = button.innerHTML;
            button.disabled = true;
            button.innerHTML = `<span class="spinner" aria-hidden="true"></span> ${escapeHtml(loadingText)}`;
        } else {
            button.disabled = false;
            if (button.dataset.origHtml !== undefined) {
                button.innerHTML = button.dataset.origHtml;
            }
        }
    }

    // ---------- Reusable Modal & Confirm ----------
    const modal = {
        open(title, bodyHtml, footerHtml = '') {
            const overlay = document.getElementById('abisoModal');
            const titleEl = document.getElementById('abisoModalTitle');
            const bodyEl = document.getElementById('abisoModalBody');
            const footerEl = document.getElementById('abisoModalFooter');
            if (!overlay) return;

            titleEl.textContent = title;
            bodyEl.innerHTML = bodyHtml;
            if (footerHtml) {
                footerEl.innerHTML = footerHtml;
                footerEl.classList.remove('is-hidden');
            } else {
                footerEl.innerHTML = '';
                footerEl.classList.add('is-hidden');
            }
            overlay.classList.remove('is-hidden');
        },
        close() {
            const overlay = document.getElementById('abisoModal');
            if (overlay) overlay.classList.add('is-hidden');
        },
    };

    function confirmDialog(title, message, confirmLabel = 'Confirm', confirmClass = 'btn-danger') {
        return new Promise((resolve) => {
            modal.open(
                title,
                `<p style="color: var(--text-secondary);">${escapeHtml(message)}</p>`,
                `<button type="button" class="btn btn-secondary" id="confirmCancelBtn">Cancel</button>
                 <button type="button" class="btn ${confirmClass}" id="confirmOkBtn">${escapeHtml(confirmLabel)}</button>`
            );

            const cleanup = (result) => {
                modal.close();
                resolve(result);
            };
            document.getElementById('confirmCancelBtn')?.addEventListener('click', () => cleanup(false), { once: true });
            document.getElementById('confirmOkBtn')?.addEventListener('click', () => cleanup(true), { once: true });
        });
    }

    function showFieldErrors(form, errors) {
        form.querySelectorAll('.form-error').forEach((el) => el.remove());
        if (!errors || typeof errors !== 'object') return;
        Object.entries(errors).forEach(([field, msg]) => {
            const input = form.querySelector(`[name="${field}"]`);
            if (input) {
                const errEl = document.createElement('div');
                errEl.className = 'form-error';
                errEl.textContent = msg;
                input.insertAdjacentElement('afterend', errEl);
            }
        });
    }

    // ---------- Notification Badge & Dropdown Polling ----------
    let lastKnownUnread = null;

    function updateUnreadBadges(count) {
        const num = Number(count) || 0;
        document.querySelectorAll('[data-unread-badge]').forEach((el) => {
            el.textContent = num > 99 ? '99+' : String(num);
            el.classList.toggle('is-hidden', num <= 0);
        });
    }

    async function fetchResidentNotifications(isPoll = false) {
        if (cfg.role !== 'resident') return;
        try {
            const res = await api('api/notifications/index.php?limit=8');
            const unread = Number(res.unread_count) || 0;
            updateUnreadBadges(unread);

            if (isPoll && lastKnownUnread !== null && unread > lastKnownUnread) {
                toast('You have a new interruption notification.', 'info');
            }
            lastKnownUnread = unread;
            if (isPoll) {
                window.dispatchEvent(new CustomEvent('abiso:notifications-updated', { detail: { unread } }));
            }

            const listEl = document.getElementById('notifDropdownList');
            if (!listEl) return;

            if (!res.data || res.data.length === 0) {
                listEl.innerHTML = '<div class="notif-empty">No notifications yet. Subscribe to your barangay to receive alerts.</div>';
                return;
            }

            listEl.innerHTML = res.data.map((n) => `
                <a href="${url('resident/announcement-details.php?id=' + encodeURIComponent(n.announcement_id))}"
                   class="notif-item ${Number(n.is_read) === 0 ? 'is-unread' : ''}"
                   data-notif-id="${n.id}">
                    <div class="notif-item-msg">${escapeHtml(n.message)}</div>
                    <div class="notif-item-meta">
                        <span>${escapeHtml(n.barangay_name)}</span>
                        <span>${escapeHtml(formatDate(n.created_at))}</span>
                    </div>
                </a>
            `).join('');

            listEl.querySelectorAll('.notif-item.is-unread').forEach((item) => {
                item.addEventListener('click', () => {
                    const id = Number(item.dataset.notifId);
                    if (id > 0) {
                        api('api/notifications/index.php', { method: 'PUT', body: { id } }).catch(() => { });
                    }
                });
            });
        } catch {
            // Silently ignore transient polling failures
        }
    }

    // ---------- DOM Ready Wiring ----------
    document.addEventListener('DOMContentLoaded', () => {
        // Modal dismiss
        document.getElementById('abisoModalClose')?.addEventListener('click', modal.close);
        document.getElementById('abisoModal')?.addEventListener('click', (e) => {
            if (e.target.id === 'abisoModal') modal.close();
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') modal.close();
        });

        // Mobile sidebar drawer
        const sidebar = document.getElementById('appSidebar');
        const backdrop = document.getElementById('sidebarBackdrop');
        const toggleSidebar = (open) => {
            sidebar?.classList.toggle('is-open', open);
            backdrop?.classList.toggle('is-open', open);
        };
        document.getElementById('mobileMenuBtn')?.addEventListener('click', () => {
            toggleSidebar(!sidebar?.classList.contains('is-open'));
        });
        backdrop?.addEventListener('click', () => toggleSidebar(false));

        // Public landing mobile nav
        const pubToggle = document.getElementById('pubMobileToggle');
        const pubLinks = document.getElementById('pubLinks');
        pubToggle?.addEventListener('click', () => pubLinks?.classList.toggle('is-open'));

        // Notification dropdown
        const notifTrigger = document.getElementById('notifTrigger');
        const notifDropdown = document.getElementById('notifDropdown');
        if (notifTrigger && notifDropdown) {
            notifTrigger.addEventListener('click', (e) => {
                e.stopPropagation();
                const willOpen = notifDropdown.classList.contains('is-hidden');
                notifDropdown.classList.toggle('is-hidden', !willOpen);
                notifTrigger.setAttribute('aria-expanded', String(willOpen));
                if (willOpen) fetchResidentNotifications(false);
            });

            document.addEventListener('click', (e) => {
                if (!e.target.closest('#notifMenu')) {
                    notifDropdown.classList.add('is-hidden');
                    notifTrigger.setAttribute('aria-expanded', 'false');
                }
            });

            document.getElementById('markAllDropdownBtn')?.addEventListener('click', async () => {
                try {
                    await api('api/notifications/index.php', { method: 'PUT', body: { mark_all: true } });
                    updateUnreadBadges(0);
                    lastKnownUnread = 0;
                    fetchResidentNotifications(false);
                    window.dispatchEvent(new CustomEvent('abiso:notifications-updated', { detail: { unread: 0, markAll: true } }));
                    toast('All notifications marked as read.', 'success');
                } catch (err) {
                    toast(err.message, 'error');
                }
            });

            // Poll every 30 seconds for new in-app notifications
            fetchResidentNotifications(false);
            setInterval(() => fetchResidentNotifications(true), 30000);
        }
    });

    window.Abiso = {
        url,
        api,
        toast,
        modal,
        confirm: confirmDialog,
        setLoading,
        escapeHtml,
        formatDate,
        showFieldErrors,
        updateUnreadBadges,
        refreshNotifications: () => fetchResidentNotifications(false),
    };
})();
