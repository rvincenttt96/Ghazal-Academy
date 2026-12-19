(function () {
    if (window.__gzmGlobalInit) return;
    window.__gzmGlobalInit = true;

    const pathname = window.location.pathname || '';
    const isMessagesPage = /\/messages\.php(?:$|\?)/.test(pathname + window.location.search);
    const DEVICE_KEY_NAME = 'gzm_device_key_v1';
    const OPEN_TABS_KEY = 'gzm_open_tabs_v1';
    const LEADER_KEY = 'gzm_unread_leader_ts_v1';
    const TAB_ID = 't_' + Math.random().toString(36).slice(2) + '_' + Date.now().toString(36);

    const isStandalonePwa = Boolean(
        (window.matchMedia && (window.matchMedia('(display-mode: standalone)').matches || window.matchMedia('(display-mode: fullscreen)').matches)) ||
        window.navigator.standalone === true
    );
    if (isStandalonePwa) {
        document.documentElement.classList.add('is-standalone-pwa');
    }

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
        return mobileUa || isStandalonePwa;
    }
    window.__gzmIsMobileOrPwa = isMobileOrPwa;

    function isActivelyViewingMessages() {
        return isMessagesPage && document.visibilityState === 'visible' && document.hasFocus();
    }
    window.__gzmIsViewingMessages = isActivelyViewingMessages;

    function syncHomeScreenAppBadge(total) {
        try {
            const n = Number(total || 0);
            if (navigator.setAppBadge && n > 0) {
                navigator.setAppBadge(n).catch(() => {});
            } else if (navigator.clearAppBadge && n <= 0) {
                navigator.clearAppBadge().catch(() => {});
            }
        } catch (e) {}
    }
    window.__gzmSyncAppBadge = syncHomeScreenAppBadge;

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

        // Only silence Desktop browser tabs when the last tab closes; Mobile/PWA stays subscribed in background!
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

    setInterval(() => {
        markTabAlive();
        sendTabPing(false);
    }, 45000);

    document.addEventListener('visibilitychange', () => {
        sendTabPing(true);
        if (document.visibilityState === 'visible') {
            if (!isMessagesPage) checkUnread(true);
            syncPushOwner();
        }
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
            bottom: calc(max(18px, env(safe-area-inset-bottom, 0px)) + (var(--gzm-dock-offset, 0px)));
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
        @media (max-width: 991.98px) {
            html.is-standalone-pwa { --gzm-dock-offset: 64px; }
        }
        @media (prefers-reduced-motion: reduce) {
            .gzm-global-toast { transition: none !important; }
        }
    `;
    document.head.appendChild(style);

    function esc(s) {
        return String(s ?? '').replace(/[&<>"']/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
    }

    function urlB64ToUint8Array(base64String) {
        const padding = '='.repeat((4 - base64String.length % 4) % 4);
        const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
        const rawData = atob(base64);
        const out = new Uint8Array(rawData.length);
        for (let i = 0; i < rawData.length; ++i) out[i] = rawData.charCodeAt(i);
        return out;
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
        const n = Number(total || 0);
        document.querySelectorAll('.sidebar-nav a[href="messages.php"], .sidebar-nav a[href$="/messages.php"]').forEach(link => {
            let badge = link.querySelector('.gzm-nav-badge');
            if (n > 0) {
                if (!badge) {
                    badge = document.createElement('span');
                    badge.className = 'gzm-nav-badge';
                    link.appendChild(badge);
                }
                badge.textContent = n > 99 ? '99+' : String(n);
            } else if (badge) {
                badge.remove();
            }
        });
        const dockBadge = document.getElementById('gzmPwaDockBadge');
        if (dockBadge) {
            if (n > 0) {
                dockBadge.textContent = n > 99 ? '99+' : String(n);
                dockBadge.style.display = 'inline-flex';
            } else {
                dockBadge.style.display = 'none';
            }
        }
        syncHomeScreenAppBadge(n);
        if (!isMessagesPage) {
            const base = document.title.replace(/^\(\d+\)\s*/, '');
            document.title = n > 0 ? ('(' + n + ') ' + base) : base;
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
                        icon: '/assets/icons/pwa-icon-192.png',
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
                const n = new Notification(title, { body: body, icon: '/assets/icons/pwa-icon-192.png', dir: 'rtl', lang: 'fa', tag: notifTag });
                n.onclick = () => { window.focus(); window.location.href = url; };
            }
        } catch (e) {}
    }

    async function checkUnread(force) {
        if (isMessagesPage || document.visibilityState === 'hidden') return;
        const now = Date.now();
        if (!force && now < unreadBackoffUntil) return;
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
            const curDir = pathname.replace(/[^/]*$/, '');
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

    async function ensureGlobalSwReg() {
        if (!('serviceWorker' in navigator)) return null;
        let reg = await navigator.serviceWorker.getRegistration('./');
        if (!reg) {
            reg = await navigator.serviceWorker.register('sw.js', { scope: './' });
        }
        if (!reg.active) {
            await Promise.race([
                navigator.serviceWorker.ready,
                new Promise(res => setTimeout(res, 3500)),
            ]);
            reg = (await navigator.serviceWorker.getRegistration('./')) || reg;
        }
        return reg;
    }

    async function postSubscriptionToServer(sub) {
        const json = sub && sub.toJSON ? sub.toJSON() : null;
        if (!json || !json.endpoint || !json.keys || !json.keys.p256dh || !json.keys.auth) return false;
        const fd = new FormData();
        fd.append('endpoint', json.endpoint);
        fd.append('p256dh', json.keys.p256dh);
        fd.append('auth', json.keys.auth);
        fd.append('device_key', DEVICE_KEY);
        fd.append('is_pwa', isMobileOrPwa() ? '1' : '0');
        fd.append('viewing', isActivelyViewingMessages() ? '1' : '0');
        const r = await fetch('ajax-messages.php?action=push_subscribe', { method: 'POST', body: fd, credentials: 'same-origin' });
        return r.ok;
    }

    // Auto-subscribe & sync Push on ANY page of the Web App so background notifications arrive even without opening messages.php!
    async function syncPushOwner() {
        try {
            if (!('serviceWorker' in navigator) || !('PushManager' in window)) return;
            await cleanupOtherRolePushSubs();
            if (localStorage.getItem('gzm_push_manual_off') === '1') {
                hasActivePushSub = false;
                return;
            }
            if (typeof Notification === 'undefined' || Notification.permission !== 'granted') return;
            const reg = await ensureGlobalSwReg();
            if (!reg || !reg.pushManager) return;
            let sub = await reg.pushManager.getSubscription();
            if (!sub) {
                // Auto-heal missing/rotated subscription on ANY page!
                const cr = await fetch('ajax-messages.php?action=push_config&device_key=' + encodeURIComponent(DEVICE_KEY), { credentials: 'same-origin' });
                const raw = await cr.text();
                if (raw && raw[0] === '{') {
                    const cfg = JSON.parse(raw);
                    if (cfg && cfg.vapid_public) {
                        sub = await reg.pushManager.subscribe({
                            userVisibleOnly: true,
                            applicationServerKey: urlB64ToUint8Array(cfg.vapid_public),
                        }).catch(() => null);
                    }
                }
            }
            if (!sub) { hasActivePushSub = false; return; }
            hasActivePushSub = true;
            await postSubscriptionToServer(sub);
        } catch (e) {}
    }

    // 1-Tap Push Prompt Strip on non-messages pages inside Standalone PWA
    function mountStandalonePushPrompt() {
        if (!isStandalonePwa || isMessagesPage) return;
        if (!('serviceWorker' in navigator) || !('PushManager' in window) || typeof Notification === 'undefined') return;
        if (Notification.permission !== 'default') return;
        if (sessionStorage.getItem('gzm_pwa_strip_dismissed') === '1') return;
        const mainContent = document.querySelector('.main-content');
        if (!mainContent || document.getElementById('gzmPwaPushStrip')) return;

        const strip = document.createElement('div');
        strip.id = 'gzmPwaPushStrip';
        strip.className = 'gzm-pwa-push-strip';
        strip.innerHTML =
            '<div class="gzm-pwa-push-strip-copy">' +
                '<strong>فعال‌سازی نوتیفیکیشن پنل غزال</strong>' +
                '<span>دریافت اعلان پیام‌ها حتی وقتی اپ بسته است</span>' +
            '</div>' +
            '<button type="button" class="gzm-pwa-push-strip-btn" id="gzmPwaStripBtn">فعال‌سازی</button>';
        mainContent.insertBefore(strip, mainContent.firstChild);

        document.getElementById('gzmPwaStripBtn').addEventListener('click', async function () {
            const btn = this;
            const permPromise = Notification.requestPermission();
            btn.disabled = true;
            try {
                const perm = await permPromise;
                if (perm === 'granted') {
                    localStorage.removeItem('gzm_push_manual_off');
                    await syncPushOwner();
                    strip.remove();
                } else {
                    btn.disabled = false;
                }
            } catch (e) {
                btn.disabled = false;
            }
        });
    }

    // Native iOS / Android Bottom Tab Bar for Standalone Web App Mode
    function mountStandaloneBottomTabbar() {
        if (!isStandalonePwa || document.getElementById('gzmPwaTabbar')) return;
        let role = 'student';
        if (pathname.indexOf('/dashboard/supervisor/') !== -1) role = 'supervisor';
        else if (pathname.indexOf('/dashboard/teacher/') !== -1) role = 'teacher';
        else if (pathname.indexOf('/dashboard/student/') !== -1) role = 'student';
        else return;

        const curFile = (pathname.split('/').pop() || 'index.php').toLowerCase();
        const ICO_HOME = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9.5L12 3l9 6.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1V9.5z"/></svg>';
        const ICO_ATT = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><polyline points="17 11 19 13 23 9"/></svg>';
        const ICO_PLAN = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>';
        const ICO_TASK = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="9" y1="15" x2="15" y2="15"/></svg>';
        const ICO_CLASS = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>';
        const ICO_MSG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>';
        const ICO_MENU = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>';

        let tabs = [];
        if (role === 'supervisor') {
            tabs = [
                { href: 'index.php', label: 'داشبورد', ico: ICO_HOME, match: ['index.php'] },
                { href: 'attendance.php', label: 'حضور و غیاب', ico: ICO_ATT, match: ['attendance.php'] },
                { href: 'term-plan.php', label: 'ترم‌پلن', ico: ICO_PLAN, match: ['term-plan.php', 'term-plan-details.php'] },
                { href: 'messages.php', label: 'پیام‌ها', ico: ICO_MSG, match: ['messages.php'], isMsg: true },
            ];
        } else if (role === 'teacher') {
            tabs = [
                { href: 'index.php', label: 'داشبورد', ico: ICO_HOME, match: ['index.php'] },
                { href: 'attendance.php', label: 'حضور و غیاب', ico: ICO_ATT, match: ['attendance.php', 'attendance-students.php'] },
                { href: 'assignments.php', label: 'تکالیف', ico: ICO_TASK, match: ['assignments.php'] },
                { href: 'messages.php', label: 'پیام‌ها', ico: ICO_MSG, match: ['messages.php'], isMsg: true },
            ];
        } else {
            tabs = [
                { href: 'index.php', label: 'داشبورد', ico: ICO_HOME, match: ['index.php'] },
                { href: 'classes.php', label: 'کلاس‌ها', ico: ICO_CLASS, match: ['classes.php', 'join-online.php'] },
                { href: 'assignments.php', label: 'تکالیف', ico: ICO_TASK, match: ['assignments.php', 'assignment.php'] },
                { href: 'messages.php', label: 'پیام‌ها', ico: ICO_MSG, match: ['messages.php'], isMsg: true },
            ];
        }

        const nav = document.createElement('nav');
        nav.id = 'gzmPwaTabbar';
        nav.className = 'gzm-pwa-tabbar';
        nav.setAttribute('aria-label', 'ناوبری سریع پنل غزال');
        nav.innerHTML = tabs.map(t => {
            const active = t.match.indexOf(curFile) !== -1 ? ' is-active' : '';
            const badge = t.isMsg ? '<span class="gzm-pwa-badge" id="gzmPwaDockBadge" style="display:none;">0</span>' : '';
            return '<a class="gzm-pwa-tab' + active + '" href="' + t.href + '">' +
                '<span class="gzm-pwa-tab-ico">' + t.ico + badge + '</span>' +
                '<span class="gzm-pwa-tab-lbl">' + t.label + '</span>' +
            '</a>';
        }).join('') +
        '<button type="button" class="gzm-pwa-tab" id="gzmPwaMenuBtn">' +
            '<span class="gzm-pwa-tab-ico">' + ICO_MENU + '</span>' +
            '<span class="gzm-pwa-tab-lbl">منو</span>' +
        '</button>';

        document.body.appendChild(nav);
        const menuBtn = document.getElementById('gzmPwaMenuBtn');
        if (menuBtn) {
            menuBtn.addEventListener('click', () => {
                const toggle = document.getElementById('mobileMenuToggle');
                if (toggle) toggle.click();
            });
        }
    }

    // Universal Sonner-style toast & interruptible OLED confirm modal (available on every panel page)
    function ghazalToast(message, kind) {
        const text = String(message == null ? '' : message).trim();
        if (!text) return;
        let wrap = document.getElementById('ghazalUiToastWrap');
        if (!wrap) {
            wrap = document.createElement('div');
            wrap.id = 'ghazalUiToastWrap';
            wrap.className = 'ghazal-ui-toast-wrap';
            wrap.setAttribute('role', 'status');
            wrap.setAttribute('aria-live', 'polite');
            document.body.appendChild(wrap);
        }
        const item = document.createElement('div');
        const resolvedKind = kind || (/خطا|ناموفق|نشد|حذف|اشتباه|error|fail|invalid/i.test(text) ? 'err' : 'ok');
        item.className = 'ghazal-ui-toast' + (resolvedKind === 'err' ? ' is-err' : (resolvedKind === 'ok' ? ' is-ok' : ''));
        item.textContent = text;
        wrap.appendChild(item);
        requestAnimationFrame(() => item.classList.add('is-open'));
        setTimeout(() => {
            item.classList.remove('is-open');
            setTimeout(() => { if (item.parentNode) item.parentNode.removeChild(item); }, 220);
        }, 3600);
    }
    window.ghazalToast = ghazalToast;

    function ghazalConfirm(message, opts) {
        const options = opts || {};
        return new Promise((resolve) => {
            const backdrop = document.createElement('div');
            backdrop.className = 'ghazal-ui-confirm-backdrop';
            backdrop.setAttribute('role', 'dialog');
            backdrop.setAttribute('aria-modal', 'true');

            const dialog = document.createElement('div');
            dialog.className = 'ghazal-ui-confirm-dialog';

            const title = document.createElement('h3');
            title.className = 'ghazal-ui-confirm-title';
            title.textContent = options.title || 'تأیید عملیات';

            const msg = document.createElement('p');
            msg.className = 'ghazal-ui-confirm-msg';
            msg.textContent = String(message == null ? '' : message);

            const actions = document.createElement('div');
            actions.className = 'ghazal-ui-confirm-actions';

            const cancelBtn = document.createElement('button');
            cancelBtn.type = 'button';
            cancelBtn.className = 'ghazal-ui-confirm-btn';
            cancelBtn.textContent = options.cancelText || 'انصراف';

            const okBtn = document.createElement('button');
            okBtn.type = 'button';
            okBtn.className = 'ghazal-ui-confirm-btn is-primary';
            okBtn.textContent = options.confirmText || 'تأیید';

            actions.appendChild(cancelBtn);
            actions.appendChild(okBtn);
            dialog.appendChild(title);
            dialog.appendChild(msg);
            dialog.appendChild(actions);
            backdrop.appendChild(dialog);
            document.body.appendChild(backdrop);

            let settled = false;
            const finish = (val) => {
                if (settled) return;
                settled = true;
                document.removeEventListener('keydown', onKey);
                backdrop.classList.remove('is-open');
                setTimeout(() => { if (backdrop.parentNode) backdrop.parentNode.removeChild(backdrop); }, 210);
                resolve(val);
            };
            const onKey = (e) => {
                if (e.key === 'Escape') finish(false);
            };
            document.addEventListener('keydown', onKey);
            cancelBtn.addEventListener('click', () => finish(false));
            okBtn.addEventListener('click', () => finish(true));
            backdrop.addEventListener('click', (e) => { if (e.target === backdrop) finish(false); });

            requestAnimationFrame(() => {
                backdrop.classList.add('is-open');
                okBtn.focus();
            });
        });
    }
    window.ghazalConfirm = ghazalConfirm;

    function bootGlobal() {
        mountStandaloneBottomTabbar();
        mountStandalonePushPrompt();
        if (!isMessagesPage) {
            checkUnread(true);
            syncPushOwner();
            setInterval(() => checkUnread(false), 25000);
        } else {
            cleanupOtherRolePushSubs();
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bootGlobal);
    } else {
        bootGlobal();
    }
})();
