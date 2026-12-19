(function () {
    if (window.__gzmGlobalInit) return;
    window.__gzmGlobalInit = true;

    const isMessagesPage = /\/messages\.php(?:$|\?)/.test(window.location.pathname + window.location.search);
    const STORAGE_KEY = 'gzm_last_seen_total_v1';
    const STORAGE_MSG_KEY = 'gzm_last_alerted_msg_id_v1';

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

    function playChime() {
        try {
            const Ctx = window.AudioContext || window.webkitAudioContext;
            if (!Ctx) return;
            const ctx = new Ctx();
            if (ctx.state === 'suspended') ctx.resume();
            const now = ctx.currentTime;
            [587.33, 880.0].forEach((freq, idx) => {
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.type = 'sine';
                const t0 = now + idx * 0.11;
                osc.frequency.setValueAtTime(freq, t0);
                gain.gain.setValueAtTime(0.001, t0);
                gain.gain.linearRampToValueAtTime(0.2, t0 + 0.02);
                gain.gain.exponentialRampToValueAtTime(0.001, t0 + 0.22);
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start(t0);
                osc.stop(t0 + 0.24);
            });
        } catch (e) {}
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

    let firstRun = true;
    async function checkUnread() {
        if (document.visibilityState === 'hidden') return;
        try {
            const r = await fetch('ajax-messages.php?action=unread_count', { credentials: 'same-origin' });
            if (!r.ok) return;
            const ct = r.headers.get('content-type') || '';
            if (ct.indexOf('json') === -1) return;
            const d = await r.json();
            if (!d || !d.success) return;

            const total = Number(d.total ?? d.unread ?? 0);
            updateNavBadges(total);

            if (!isMessagesPage) {
                const prevTotal = Number(sessionStorage.getItem(STORAGE_KEY) || '0');
                const lastMsgId = d.latest ? Number(d.latest.id || 0) : 0;
                const prevAlertedId = Number(sessionStorage.getItem(STORAGE_MSG_KEY) || '0');

                const hasNewMsg = lastMsgId > 0 && lastMsgId > prevAlertedId;
                const increased = !firstRun && total > prevTotal;

                if ((hasNewMsg && !firstRun) || increased) {
                    playChime();
                    if (d.latest) {
                        showGlobalToast(
                            'پیام جدید از ' + d.latest.sender_name,
                            d.latest.preview || 'یک پیام جدید دارید',
                            'messages.php?conv_id=' + d.latest.conv_id
                        );
                        sessionStorage.setItem(STORAGE_MSG_KEY, String(lastMsgId));
                    } else if (Number(d.pending_broadcasts || 0) > 0) {
                        showGlobalToast('اطلاعیه جدید از سوپروایزر', 'برای مشاهده و تأیید کلیک کنید', 'messages.php');
                    }
                } else if (firstRun && lastMsgId > 0 && prevAlertedId === 0) {
                    sessionStorage.setItem(STORAGE_MSG_KEY, String(lastMsgId));
                }
                sessionStorage.setItem(STORAGE_KEY, String(total));
            }
            firstRun = false;
        } catch (e) {}
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', checkUnread);
    } else {
        checkUnread();
    }
    setInterval(checkUnread, 12000);
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') checkUnread();
    });
})();
