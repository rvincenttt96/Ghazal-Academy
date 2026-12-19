(function () {
    if (window.__gzmGlobalInit) return;
    window.__gzmGlobalInit = true;

    const isMessagesPage = /\/messages\.php(?:$|\?)/.test(window.location.pathname + window.location.search);
    const DEVICE_KEY_NAME = 'gzm_device_key_v1';

    function getDeviceKey() {
        let dk = '';
        try {
            dk = localStorage.getItem(DEVICE_KEY_NAME) || '';
            if (!dk) {
                dk = 'dev_' + Math.random().toString(36).slice(2) + '_' + Date.now().toString(36);
                localStorage.setItem(DEVICE_KEY_NAME, dk);
            }
            document.cookie = 'gzm_device_key=' + encodeURIComponent(dk) + '; path=/; max-age=31536000; SameSite=Lax';
        } catch (e) {}
        return dk;
    }
    window.__gzmDeviceKey = getDeviceKey();

    // Inject minimal scoped styles for sidebar badge & global toast
    const style = document.createElement('style');
    style.textContent = `
        .gzm-nav-badge {
            margin-inline-start: auto;
            background: #e11d48;
            color: #fff;
            font-size: 0.72rem;
            font-weight: 800;
            min-width: 20px;
            height: 20px;
            padding: 0 6px;
            border-radius: 999px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-variant-numeric: tabular-nums;
            box-shadow: 0 2px 8px rgba(225, 29, 72, 0.45);
        }
        .gzm-global-toast {
            position: fixed;
            bottom: max(18px, env(safe-area-inset-bottom));
            left: 18px;
            z-index: 9970;
            width: min(350px, calc(100vw - 28px));
            background: rgba(15, 23, 42, 0.96);
            border: 1px solid rgba(251, 113, 133, 0.45);
            box-shadow: 0 18px 42px rgba(0, 0, 0, 0.55), inset 0 1px 0 rgba(255, 255, 255, 0.08);
            border-radius: 15px;
            padding: 12px 14px;
            color: #f8fafc;
            direction: rtl;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            opacity: 0;
            transform: translateY(12px) scale(0.97);
            transition: opacity 200ms cubic-bezier(0.23, 1, 0.32, 1), transform 200ms cubic-bezier(0.23, 1, 0.32, 1);
        }
        .gzm-global-toast.show { opacity: 1; transform: translateY(0) scale(1); }
        .gzm-global-toast-btn {
            background: linear-gradient(135deg, #e11d48, #be123c);
            color: #fff !important;
            border-radius: 9px;
            padding: 6px 11px;
            font-size: 0.76rem;
            font-weight: 800;
            text-decoration: none;
            white-space: nowrap;
            flex-shrink: 0;
        }
        @media (prefers-reduced-motion: reduce) {
            .gzm-global-toast { transition: none !important; }
        }
    `;
    document.head.appendChild(style);

    function esc(s) {
        return String(s ?? '').replace(/[&<>"']/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
    }

    let lastPushReceivedAt = 0;
    let lastChimeAt = 0;
    let hasActivePushSub = false;

    function unlockAudio() {
        try {
            const Ctx = window.AudioContext || window.webkitAudioContext;
            if (!Ctx) return;
            if (!window.__gzmAudioCtx) window.__gzmAudioCtx = new Ctx();
            if (window.__gzmAudioCtx.state === 'suspended') window.__gzmAudioCtx.resume();
        } catch (e) {}
    }
    window.addEventListener('pointerdown', unlockAudio, { passive: true });
    window.addEventListener('keydown', unlockAudio, { passive: true });

    function playChime() {
        const nowMs = Date.now();
        if (nowMs - lastChimeAt < 1800) return;
        lastChimeAt = nowMs;
        try {
            const Ctx = window.AudioContext || window.webkitAudioContext;
            if (!Ctx) return;
            if (!window.__gzmAudioCtx) window.__gzmAudioCtx = new Ctx();
            const ctx = window.__gzmAudioCtx;
            if (ctx.state === 'suspended') ctx.resume();
            const now = ctx.currentTime;
            [587.33, 880.0].forEach((freq, idx) => {
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.type = 'sine';
                const t0 = now + idx * 0.11;
                osc.frequency.setValueAtTime(freq, t0);
                gain.gain.setValueAtTime(0.001, t0);
                gain.gain.linearRampToValueAtTime(0.24, t0 + 0.02);
                gain.gain.exponentialRampToValueAtTime(0.001, t0 + 0.24);
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start(t0);
                osc.stop(t0 + 0.25);
            });
        } catch (e) {}
    }
    window.__gzmPlayChime = playChime;

    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.addEventListener('message', ev => {
            if (ev.data && ev.data.type === 'gzm_push_received') {
                lastPushReceivedAt = Date.now();
                playChime();
                if (!isMessagesPage) checkUnread();
            }
        });
    }

    function updateNavBadges(total) {
        document.querySelectorAll('.sidebar-nav a[href="messages.php"], .sidebar-nav a[href$="/messages.php"]').forEach(link => {
            let badge = link.querySelector('.gzm-nav-badge');
            if (total > 0) {
                if (!badge) {
                    badge = document.createElement('span');
                    badge.className = 'gzm-nav-badge';
                    link.appendChild(badge);
                }
                badge.textContent = total > 99 ? '99+' : String(total);
            } else if (badge) {
                badge.remove();
            }
        });
        if (!isMessagesPage) {
            const base = document.title.replace(/^\(\d+\)\s*/, '');
            document.title = total > 0 ? ('(' + total + ') ' + base) : base;
        }
    }
    window.__gzmUpdateNavBadges = updateNavBadges;

    function showGlobalToast(title, body, url) {
        const old = document.querySelector('.gzm-global-toast');
        if (old) old.remove();
        const el = document.createElement('div');
        el.className = 'gzm-global-toast';
        el.innerHTML =
            '<div style="min-width:0;flex:1;">' +
                '<div style="font-size:.82rem;font-weight:800;color:#fff;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">' + esc(title) + '</div>' +
                '<div style="font-size:.75rem;color:#cbd5e1;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-top:2px;">' + esc(body) + '</div>' +
            '</div>' +
            '<a class="gzm-global-toast-btn" href="' + esc(url) + '">باز کردن</a>';
        document.body.appendChild(el);
        requestAnimationFrame(() => el.classList.add('show'));
        setTimeout(() => {
            el.classList.remove('show');
            setTimeout(() => el.remove(), 220);
        }, 5500);
    }

    function fireBrowserNotification(title, body, url, tag) {
        if (typeof Notification === 'undefined' || Notification.permission !== 'granted') return;
        // Avoid duplicate OS notification when Web Push is already active or just fired
        if (hasActivePushSub || (Date.now() - lastPushReceivedAt) < 15000) return;
        const notifTag = tag || 'gzm-live-msg';
        try {
            if ('serviceWorker' in navigator && navigator.serviceWorker.controller) {
                navigator.serviceWorker.ready.then(reg => {
                    reg.showNotification(title, {
                        body: body,
                        icon: '/assets/icons/android-chrome-192x192.png',
                        badge: '/assets/icons/favicon-32x32.png',
                        dir: 'rtl',
                        lang: 'fa',
                        tag: notifTag,
                        renotify: true,
                        silent: false,
                        data: { url: url }
                    });
                }).catch(() => {});
            } else {
                const n = new Notification(title, { body: body, icon: '/assets/icons/android-chrome-192x192.png', dir: 'rtl', lang: 'fa', tag: notifTag });
                n.onclick = () => { window.focus(); window.location.href = url; };
            }
        } catch (e) {}
    }

    async function checkUnread() {
        if (isMessagesPage || document.visibilityState === 'hidden') return;
        try {
            const r = await fetch('ajax-messages.php?action=unread_count&device_key=' + encodeURIComponent(window.__gzmDeviceKey || ''), { credentials: 'same-origin' });
            if (r.status === 401) {
                try {
                    const ed = await r.json();
                    if (ed && ed.revoked) {
                        window.location.href = '../../index.php';
                    }
                } catch (e) {}
                return;
            }
            if (!r.ok) return;
            const ct = r.headers.get('content-type') || '';
            if (ct.indexOf('json') === -1) return;
            const d = await r.json();
            if (!d || !d.success) return;

            const total = Number(d.total ?? d.unread ?? 0);
            updateNavBadges(total);

            const uidKey = String(d.user_id || '0');
            const msgStorageKey = 'gzm_alerted_msg_u' + uidKey + '_v3';
            const bcastStorageKey = 'gzm_alerted_bcast_u' + uidKey + '_v3';

            const lastMsgId = d.latest ? Number(d.latest.id || 0) : 0;
            const prevAlertedId = Number(localStorage.getItem(msgStorageKey) || '0');
            const pendingB = Number(d.pending_broadcasts || 0);
            const prevB = Number(localStorage.getItem(bcastStorageKey) || '0');

            if (lastMsgId > 0 && lastMsgId > prevAlertedId) {
                localStorage.setItem(msgStorageKey, String(lastMsgId));
                const title = 'پیام جدید از ' + d.latest.sender_name;
                const body = d.latest.preview || 'یک پیام جدید دارید';
                const url = 'messages.php?conv_id=' + d.latest.conv_id;
                playChime();
                showGlobalToast(title, body, url);
                fireBrowserNotification(title, body, url, 'gzm-conv-' + d.latest.conv_id);
            } else if (pendingB > 0 && pendingB > prevB) {
                localStorage.setItem(bcastStorageKey, String(pendingB));
                playChime();
                showGlobalToast('اطلاعیه جدید از سوپروایزر', 'برای مشاهده و تأیید کلیک کنید', 'messages.php');
                fireBrowserNotification('اطلاعیه جدید از سوپروایزر', 'برای مشاهده و تأیید کلیک کنید', 'messages.php', 'gzm-broadcast-global');
            }
            if (pendingB === 0) localStorage.setItem(bcastStorageKey, '0');
        } catch (e) {}
    }

    async function cleanupOtherRolePushSubs() {
        try {
            if (!('serviceWorker' in navigator) || !navigator.serviceWorker.getRegistrations) return;
            const curDir = window.location.pathname.replace(/[^/]*$/, '');
            const regs = await navigator.serviceWorker.getRegistrations();
            for (const reg of regs) {
                const scopePath = new URL(reg.scope).pathname;
                if (scopePath.indexOf('/dashboard/') === 0 && scopePath !== curDir && reg.pushManager) {
                    const oldSub = await reg.pushManager.getSubscription();
                    if (oldSub) {
                        const ep = oldSub.endpoint;
                        await oldSub.unsubscribe().catch(() => {});
                        const fd = new FormData();
                        fd.append('endpoint', ep);
                        fetch('ajax-messages.php?action=push_unsubscribe', { method: 'POST', body: fd, credentials: 'same-origin' }).catch(() => {});
                    }
                }
            }
        } catch (e) {}
    }

    async function syncPushOwner() {
        try {
            if (!('serviceWorker' in navigator) || !('PushManager' in window)) return;
            await cleanupOtherRolePushSubs();
            if (localStorage.getItem('gzm_push_manual_off') === '1') {
                hasActivePushSub = false;
                return;
            }
            if (typeof Notification === 'undefined' || Notification.permission !== 'granted') return;
            const reg = await navigator.serviceWorker.getRegistration('./');
            if (!reg || !reg.pushManager) return;
            const sub = await reg.pushManager.getSubscription();
            if (!sub) { hasActivePushSub = false; return; }
            hasActivePushSub = true;
            const json = sub.toJSON ? sub.toJSON() : null;
            if (!json || !json.endpoint || !json.keys || !json.keys.p256dh || !json.keys.auth) return;
            const fd = new FormData();
            fd.append('endpoint', json.endpoint);
            fd.append('p256dh', json.keys.p256dh);
            fd.append('auth', json.keys.auth);
            fd.append('device_key', window.__gzmDeviceKey || '');
            fetch('ajax-messages.php?action=push_subscribe', { method: 'POST', body: fd, credentials: 'same-origin' }).catch(() => {});
        } catch (e) {}
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => { if (!isMessagesPage) checkUnread(); syncPushOwner(); });
    } else {
        if (!isMessagesPage) checkUnread();
        syncPushOwner();
    }
    if (!isMessagesPage) {
        setInterval(checkUnread, 12000);
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible') checkUnread();
        });
    }
})();
