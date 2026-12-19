(function () {
    if (window.__gzmGlobalInit) return;
    window.__gzmGlobalInit = true;

    const isMessagesPage = /\/messages\.php(?:$|\?)/.test(window.location.pathname + window.location.search);
    const DEVICE_KEY_NAME = 'gzm_device_key_v1';
    const OPEN_TABS_KEY = 'gzm_open_tabs_v1';
    const LEADER_KEY = 'gzm_unread_leader_ts_v1';
    const TAB_ID = 't_' + Math.random().toString(36).slice(2) + '_' + Date.now().toString(36);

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
    const DEVICE_KEY = getDeviceKey();
    window.__gzmDeviceKey = DEVICE_KEY;

    function isMobileOrPwa() {
        const ua = navigator.userAgent || '';
        const mobileUa = /iPad|iPhone|iPod|Android|Mobile/i.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        const standalone = (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) || window.navigator.standalone === true;
        return mobileUa || standalone;
    }
    window.__gzmIsMobileOrPwa = isMobileOrPwa;

    function isActivelyViewingMessages() {
        return isMessagesPage && document.visibilityState === 'visible' && document.hasFocus();
    }
    window.__gzmIsViewingMessages = isActivelyViewingMessages;

    // Track open tabs of panel.ghazalify.com in this browser profile
    function readOpenTabs() {
        try {
            const raw = JSON.parse(localStorage.getItem(OPEN_TABS_KEY) || '{}');
            const now = Date.now();
            const clean = {};
            Object.keys(raw || {}).forEach(k => {
                if (now - Number(raw[k] || 0) < 120000) clean[k] = Number(raw[k]);
            });
            return clean;
        } catch (e) {
            return {};
        }
    }

    function markTabAlive() {
        try {
            const tabs = readOpenTabs();
            tabs[TAB_ID] = Date.now();
            localStorage.setItem(OPEN_TABS_KEY, JSON.stringify(tabs));
        } catch (e) {}
    }

    let tabClosedSent = false;
    function handleTabExit() {
        if (tabClosedSent) return;
        let remaining = 0;
        try {
            const tabs = readOpenTabs();
            delete tabs[TAB_ID];
            localStorage.setItem(OPEN_TABS_KEY, JSON.stringify(tabs));
            remaining = Object.keys(tabs).length;
        } catch (e) {}

        // If this was the LAST open tab of panel.ghazalify.com in this browser, tell server immediately!
        if (remaining === 0 && !isMobileOrPwa()) {
            tabClosedSent = true;
            try {
                const fd = new FormData();
                fd.append('action', 'tab_closed');
                fd.append('device_key', DEVICE_KEY);
                if (navigator.sendBeacon) {
                    navigator.sendBeacon('ajax-messages.php?action=tab_closed', fd);
                } else {
                    fetch('ajax-messages.php?action=tab_closed', { method: 'POST', body: fd, credentials: 'same-origin', keepalive: true }).catch(() => {});
                }
            } catch (e) {}
        }
    }

    markTabAlive();
    window.addEventListener('pagehide', handleTabExit);
    window.addEventListener('beforeunload', handleTabExit);
    window.addEventListener('pageshow', () => {
        tabClosedSent = false;
        markTabAlive();
        sendTabPing(true);
    });

    let lastPingAt = 0;
    function sendTabPing(force) {
        markTabAlive();
        const now = Date.now();
        if (!force && now - lastPingAt < 3000) return;
        lastPingAt = now;
        try {
            const viewing = isActivelyViewingMessages() ? '1' : '0';
            fetch('ajax-messages.php?action=tab_ping&device_key=' + encodeURIComponent(DEVICE_KEY) + '&viewing=' + viewing, {
                credentials: 'same-origin',
                keepalive: true,
            }).catch(() => {});
        } catch (e) {}
    }

    // Keep desktop background tabs marked alive (45s interval, server window 150s)
    setInterval(() => {
        markTabAlive();
        sendTabPing(false);
    }, 45000);

    document.addEventListener('visibilitychange', () => {
        sendTabPing(true);
        if (document.visibilityState === 'visible' && !isMessagesPage) checkUnread(true);
    });
    window.addEventListener('focus', () => sendTabPing(false));
    window.addEventListener('blur', () => {
        if (isMessagesPage) sendTabPing(false);
    });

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
    let unreadBackoffUntil = 0;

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
                if (!isMessagesPage) checkUnread(true);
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

    // Cross-tab badge sync via BroadcastChannel
    let bc = null;
    try {
        if ('BroadcastChannel' in window) {
            bc = new BroadcastChannel('gzm_sync_v1');
            bc.onmessage = ev => {
                if (ev.data && ev.data.type === 'unread_total') {
                    updateNavBadges(Number(ev.data.total || 0));
                }
            };
        }
    } catch (e) {}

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

    async function checkUnread(force) {
        if (isMessagesPage || document.visibilityState === 'hidden') return;
        const now = Date.now();
        if (!force && now < unreadBackoffUntil) return;
        // Multi-tab polling deduplication: avoid multiple tabs hitting unread_count at once
        if (!force) {
            try {
                const lastRun = Number(localStorage.getItem(LEADER_KEY) || '0');
                if (now - lastRun < 18000) return;
                localStorage.setItem(LEADER_KEY, String(now));
            } catch (e) {}
        }
        try {
            const r = await fetch('ajax-messages.php?action=unread_count&viewing=0&device_key=' + encodeURIComponent(DEVICE_KEY), { credentials: 'same-origin' });
            if (r.status === 401) {
                try {
                    const txt = await r.text();
                    const ed = JSON.parse(txt);
                    if (ed && ed.revoked) window.location.href = '../../index.php';
                } catch (e) {}
                return;
            }
            if (r.status === 418 || r.status === 429 || r.status >= 500) {
                unreadBackoffUntil = Date.now() + 45000;
                return;
            }
            if (!r.ok) return;
            const rawText = await r.text();
            if (!rawText || rawText[0] !== '{') return;
            const d = JSON.parse(rawText);
            if (!d || !d.success) return;
            unreadBackoffUntil = 0;

            const total = Number(d.total ?? d.unread ?? 0);
            updateNavBadges(total);
            if (bc) { try { bc.postMessage({ type: 'unread_total', total: total }); } catch (e) {} }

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
            fd.append('device_key', DEVICE_KEY);
            fd.append('is_pwa', isMobileOrPwa() ? '1' : '0');
            fd.append('viewing', '0');
            fetch('ajax-messages.php?action=push_subscribe', { method: 'POST', body: fd, credentials: 'same-origin' }).catch(() => {});
        } catch (e) {}
    }

    function bootGlobal() {
        if (!isMessagesPage) {
            checkUnread(true);
            syncPushOwner();
            setInterval(() => checkUnread(false), 25000);
        } else {
            // On messages.php, messenger.js handles push sync & polling; global handles tab presence only
            cleanupOtherRolePushSubs();
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bootGlobal);
    } else {
        bootGlobal();
    }
})();
