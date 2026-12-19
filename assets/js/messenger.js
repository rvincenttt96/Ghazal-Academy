(function () {
    const root = document.getElementById('gzmRoot');
    if (!root) return;

    document.body.classList.add('gzm-page-active');
    const DEVICE_KEY_NAME = 'gzm_device_key_v1';
    const getDeviceKey = () => {
        if (window.__gzmDeviceKey) return window.__gzmDeviceKey;
        let dk = '';
        try {
            dk = localStorage.getItem(DEVICE_KEY_NAME) || '';
            if (!dk) {
                dk = 'dev_' + Math.random().toString(36).slice(2) + '_' + Date.now().toString(36);
                localStorage.setItem(DEVICE_KEY_NAME, dk);
            }
            document.cookie = 'gzm_device_key=' + encodeURIComponent(dk) + '; path=/; max-age=31536000; SameSite=Lax';
        } catch (e) {}
        window.__gzmDeviceKey = dk;
        return dk;
    };
    getDeviceKey();

    const apiBase = root.getAttribute('data-api') || '../../includes/messages/message-api.php';
    const myRole = root.getAttribute('data-role') || 'student';

    const state = {
        conversations: [],
        activeId: 0,
        activeConv: null,
        messages: [],
        lastMsgId: 0,
        hasMore: false,
        loadingOlder: false,
        serverNow: '',
        openSeq: 0,
        pushedMobileHistory: false,
        pollInFlight: false,
        filter: 'all',
        search: '',
        replyTo: null,
        editingId: 0,
        pendingFile: null,
        deleteTargetId: 0,
        pollTimer: null,
        contactsCache: [],
        sending: false,
    };

    const $ = id => document.getElementById(id);
    const shell = $('gzmChatShell');
    const convListEl = $('gzmConvList');
    const searchHitsEl = $('gzmSearchHits');
    const searchInput = $('gzmSearchInput');
    const totalUnreadEl = $('gzmTotalUnread');
    const placeholderEl = $('gzmPlaceholder');
    const chatViewEl = $('gzmChatView');
    const messagesEl = $('gzmMessages');
    const inputEl = $('gzmInput');
    const fileInput = $('gzmFileInput');

    if (searchInput && window.matchMedia && window.matchMedia('(pointer: coarse)').matches) {
        searchInput.placeholder = 'جستجو در چت‌ها و پیام‌ها…';
    }

    function syncVisualViewport() {
        const vv = window.visualViewport;
        const h = vv ? Math.round(vv.height) : window.innerHeight;
        const t = vv ? Math.round(vv.offsetTop) : 0;
        const kbOpen = vv ? ((window.innerHeight - vv.height) > 120) : false;
        document.body.classList.toggle('gzm-kb-open', kbOpen);
        document.documentElement.style.setProperty('--gzm-vvh', h + 'px');
        document.documentElement.style.setProperty('--gzm-vvt', t + 'px');
        if (state && state.activeId && messagesEl) {
            const nearBottom = (messagesEl.scrollHeight - messagesEl.scrollTop - messagesEl.clientHeight) < 180;
            if (nearBottom) messagesEl.scrollTop = messagesEl.scrollHeight;
        }
    }
    syncVisualViewport();
    if (window.visualViewport) {
        window.visualViewport.addEventListener('resize', syncVisualViewport);
        window.visualViewport.addEventListener('scroll', syncVisualViewport);
    }
    window.addEventListener('resize', syncVisualViewport);

    function esc(s) {
        return String(s ?? '').replace(/[&<>"']/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
    }

    function normFa(s) {
        return String(s || '').toLowerCase()
            .replace(/[ي]/g, 'ی').replace(/[ك]/g, 'ک')
            .replace(/[۰-۹]/g, d => String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d)));
    }

    function toast(msg, kind) {
        const wrap = $('gzmToastWrap');
        if (!wrap) return;
        const el = document.createElement('div');
        el.className = 'gzm-toast' + (kind ? ' ' + kind : '');
        el.textContent = msg;
        wrap.appendChild(el);
        requestAnimationFrame(() => el.classList.add('show'));
        setTimeout(() => {
            el.classList.remove('show');
            setTimeout(() => el.remove(), 220);
        }, 3200);
    }

    function openModal(id) {
        const m = $(id);
        if (!m) return;
        m.classList.add('is-open');
        m.setAttribute('aria-hidden', 'false');
    }

    function closeModal(id) {
        const m = $(id);
        if (!m) return;
        m.classList.remove('is-open');
        m.setAttribute('aria-hidden', 'true');
    }

    document.querySelectorAll('[data-close-modal]').forEach(btn => {
        btn.addEventListener('click', () => closeModal(btn.getAttribute('data-close-modal')));
    });
    document.querySelectorAll('.gzm-modal-bg').forEach(bg => {
        bg.addEventListener('click', e => {
            if (e.target === bg) closeModal(bg.id);
        });
    });

    async function parseJsonSafe(r) {
        if (r.status === 401) {
            try {
                const t = await r.text();
                const ed = JSON.parse(t);
                if (ed && ed.revoked) {
                    window.location.href = '../../index.php';
                    throw new Error('نشست شما پایان یافت.');
                }
                throw new Error((ed && ed.message) || 'دسترسی غیرمجاز. لطفاً دوباره وارد شوید.');
            } catch (e) {
                throw e instanceof Error ? e : new Error('لطفاً دوباره وارد شوید.');
            }
        }
        const raw = await r.text();
        let d = null;
        if (raw && raw.trim()[0] === '{') {
            try { d = JSON.parse(raw); } catch (e) {}
        }
        if (!d) {
            const err = new Error(
                (r.status === 418 || r.status === 429)
                    ? 'ارتباط موقتاً محدود شد؛ چند ثانیه دیگر خودکار تلاش می‌شود.'
                    : 'پاسخ معتبری از سرور دریافت نشد. لطفاً دوباره تلاش کنید.'
            );
            err.isTempWaf = (r.status === 418 || r.status === 429 || r.status >= 500 || !r.ok);
            throw err;
        }
        if (!d.success) {
            throw new Error(d.message || 'خطا در ارتباط با سرور');
        }
        return d;
    }

    function apiGet(params) {
        params = Object.assign({ device_key: getDeviceKey() }, params);
        const qs = new URLSearchParams(params).toString();
        return fetch(apiBase + '?' + qs, { credentials: 'same-origin' }).then(parseJsonSafe);
    }

    async function apiPost(action, formData) {
        formData.append('action', action);
        if (!formData.has('device_key')) formData.append('device_key', getDeviceKey());
        const r = await fetch(apiBase + '?action=' + encodeURIComponent(action), {
            method: 'POST',
            body: formData,
            credentials: 'same-origin',
        });
        return parseJsonSafe(r);
    }

    function initials(name) {
        const parts = String(name || '؟').trim().split(/\s+/);
        return (parts[0] ? parts[0][0] : '؟') + (parts[1] ? parts[1][0] : '');
    }

    const BOT_AVATAR_SVG = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/><circle cx="18.5" cy="5.5" r="2.5" fill="currentColor" stroke="none"/></svg>';

    function isReadonlyConv(conv) {
        return !!(conv && (conv.is_readonly || conv.type === 'system_bot'));
    }

    function syncReadonlyComposer(conv) {
        const ro = isReadonlyConv(conv);
        const form = $('gzmComposerForm');
        const roBar = $('gzmReadonlyBar');
        if (form) form.style.display = ro ? 'none' : '';
        if (roBar) roBar.style.display = ro ? 'flex' : 'none';
        if (ro) {
            if ($('gzmReplyBar')) $('gzmReplyBar').style.display = 'none';
            if ($('gzmAttachBar')) $('gzmAttachBar').style.display = 'none';
            if ($('gzmRecBar')) $('gzmRecBar').style.display = 'none';
        }
    }

    function avatarHtml(conv) {
        if (conv.type === 'system_bot') {
            return '<div class="gzm-avatar is-bot">' + BOT_AVATAR_SVG + '</div>';
        }
        if (conv.type !== 'private') {
            return '<div class="gzm-avatar is-group"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg></div>';
        }
        if (conv.avatar) {
            return '<div class="gzm-avatar"><img src="' + esc(conv.avatar) + '" alt=""></div>';
        }
        return '<div class="gzm-avatar">' + esc(initials(conv.title)) + '</div>';
    }

    function shortTime(tsStr) {
        if (!tsStr) return '';
        const d = new Date(tsStr.replace(' ', 'T'));
        if (isNaN(d.getTime())) return '';
        const now = new Date();
        const sameDay = d.toDateString() === now.toDateString();
        if (sameDay) {
            return String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
        }
        return String(d.getMonth() + 1).padStart(2, '0') + '/' + String(d.getDate()).padStart(2, '0');
    }

    function updateTotalUnread(n) {
        if (totalUnreadEl) {
            if (n > 0) {
                totalUnreadEl.textContent = String(n);
                totalUnreadEl.style.display = '';
            } else {
                totalUnreadEl.style.display = 'none';
            }
        }
        if (typeof window.__gzmUpdateNavBadges === 'function') {
            window.__gzmUpdateNavBadges(n);
        } else if (typeof window.__gzmSyncAppBadge === 'function') {
            window.__gzmSyncAppBadge(n);
        }
        const baseTitle = document.title.replace(/^\(\d+\)\s*/, '');
        document.title = n > 0 ? ('(' + n + ') ' + baseTitle) : baseTitle;
    }

    function renderPendingBroadcasts(list) {
        const wrap = $('gzmBcastBanner');
        if (!wrap) return;
        const arr = Array.isArray(list) ? list : [];
        if (!arr.length) {
            wrap.style.display = 'none';
            wrap.innerHTML = '';
            return;
        }
        wrap.style.display = 'flex';
        wrap.innerHTML = arr.map(b => `
            <div class="gzm-bcast-alert" data-bcast-id="${b.id}">
                <div style="flex:1;min-width:200px;">
                    <h4>اطلاعیه مهم: ${esc(b.title)}</h4>
                    <p>${esc(b.body)}</p>
                    <small>از طرف ${esc(b.sender_name)} · <bdi dir="ltr">${esc(b.created_at)}</bdi></small>
                </div>
                <button type="button" class="gzm-btn gzm-btn-primary js-ack-bcast" data-id="${b.id}">متوجه شدم / خوانده شد ✓</button>
            </div>
        `).join('');
        wrap.querySelectorAll('.js-ack-bcast').forEach(btn => {
            btn.addEventListener('click', async () => {
                btn.disabled = true;
                try {
                    const fd = new FormData();
                    fd.append('broadcast_id', btn.getAttribute('data-id'));
                    const d = await apiPost('broadcast_ack', fd);
                    renderPendingBroadcasts(d.pending_broadcasts || []);
                    toast('تأیید خواندن شما ثبت شد.', 'ok');
                } catch (err) {
                    toast(err.message, 'err');
                    btn.disabled = false;
                }
            });
        });
    }

    function subtitleHtml(c) {
        if (c.type === 'class_group') {
            const parts = [];
            if (c.teacher_name) {
                parts.push('استاد <bdi dir="ltr">' + esc(c.teacher_name) + '</bdi>');
            }
            if (c.subtitle) {
                parts.push('<bdi>' + esc(c.subtitle) + '</bdi>');
            }
            return parts.join(' · ');
        }
        return esc(c.subtitle || '');
    }

    function renderConversations() {
        const q = normFa(state.search);
        const list = state.conversations.filter(c => {
            if (state.filter === 'unread' && !(c.unread > 0)) return false;
            if (state.filter === 'groups' && (c.type === 'private' || c.type === 'system_bot')) return false;
            if (state.filter === 'private' && c.type !== 'private') return false;
            if (q) {
                const hay = normFa(c.title + ' ' + (c.teacher_name || '') + ' ' + c.subtitle + ' ' + c.last_message);
                if (hay.indexOf(q) === -1) return false;
            }
            return true;
        });

        if (!list.length) {
            convListEl.innerHTML = '<div class="gzm-empty-side">گفت‌وگویی با این فیلتر پیدا نشد.</div>';
            return;
        }

        convListEl.innerHTML = list.map(c => {
            const active = c.id === state.activeId ? ' is-active' : '';
            const pinMark = c.is_pinned ? '<span class="gzm-tag-mini">سنجاق</span>' : '';
            const muteMark = c.is_muted ? '<span class="gzm-tag-mini" style="opacity:.65;">بی‌صدا</span>' : '';
            const grpTag = c.type === 'class_group' ? '<span class="gzm-tag-mini">کلاس</span>' : '';
            const botTag = c.type === 'system_bot' ? '<span class="gzm-tag-mini is-bot">ربات رسمی</span>' : '';
            const dupTag = (c.type === 'private' && c.has_dup_name)
                ? ('<span class="gzm-tag-mini">' + esc(c.peer_role_label || c.subtitle) + (c.peer_username ? (' · <bdi dir="ltr">@' + esc(c.peer_username) + '</bdi>') : '') + '</span>')
                : '';
            const unreadHtml = c.unread > 0 ? '<span class="gzm-unread-pill">' + c.unread + '</span>' : '';
            const previewHtml = c.last_message ? esc(c.last_message) : (subtitleHtml(c) || 'شروع گفت‌وگو…');
            return `
                <button type="button" class="gzm-conv-item${active}" data-conv-id="${c.id}">
                    ${avatarHtml(c)}
                    <div class="gzm-conv-body">
                        <div class="gzm-conv-top">
                            <div class="gzm-conv-name"><bdi dir="auto">${esc(c.title)}</bdi>${botTag}${grpTag}${dupTag}${pinMark}${muteMark}</div>
                            <span class="gzm-conv-time"><bdi dir="ltr">${esc(shortTime(c.last_time))}</bdi></span>
                        </div>
                        <div class="gzm-conv-bottom">
                            <div class="gzm-conv-preview">${previewHtml}</div>
                            ${unreadHtml}
                        </div>
                    </div>
                </button>
            `;
        }).join('');

        convListEl.querySelectorAll('.gzm-conv-item').forEach(btn => {
            btn.addEventListener('click', () => openConversation(Number(btn.getAttribute('data-conv-id'))));
        });
    }

    function updateChatHeader() {
        const meta = state.conversations.find(c => c.id === state.activeId) || state.activeConv;
        if (!meta) return;
        $('gzmChatTitle').textContent = meta.title;
        $('gzmChatSub').innerHTML = subtitleHtml(meta);
        const av = $('gzmChatAvatar');
        const metaBtn = $('gzmChatMetaBtn');
        if (meta.type === 'system_bot') {
            av.className = 'gzm-avatar is-bot';
            av.innerHTML = BOT_AVATAR_SVG;
            $('gzmMembersBtn').style.display = 'none';
            if (metaBtn) metaBtn.style.cursor = 'default';
        } else if (meta.type !== 'private') {
            av.className = 'gzm-avatar is-group';
            av.innerHTML = '<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>';
            $('gzmMembersBtn').style.display = '';
            if (metaBtn) metaBtn.style.cursor = 'pointer';
        } else {
            av.className = 'gzm-avatar';
            av.innerHTML = meta.avatar ? '<img src="' + esc(meta.avatar) + '" alt="">' : esc(initials(meta.title));
            $('gzmMembersBtn').style.display = 'none';
            if (metaBtn) metaBtn.style.cursor = 'default';
        }
        $('gzmPinBtn').classList.toggle('is-active', !!meta.is_pinned);
        $('gzmMuteBtn').classList.toggle('is-active', !!meta.is_muted);
        const delConvBtn = $('gzmDeleteConvBtn');
        if (delConvBtn) {
            const isClassGrp = meta.type === 'class_group';
            delConvBtn.title = isClassGrp ? 'پاک‌سازی پیام‌های گروه کلاسی' : 'پاک کردن چت';
            delConvBtn.setAttribute('aria-label', delConvBtn.title);
        }
        syncReadonlyComposer(meta);
    }

    function fmtAudioTime(sec) {
        if (!isFinite(sec) || sec < 0) return '0:00';
        const s = Math.floor(sec);
        const m = Math.floor(s / 60);
        const r = s % 60;
        return m + ':' + String(r).padStart(2, '0');
    }

    function voiceWaveBarsHtml(seed) {
        const n = 26;
        let out = '';
        let h = Math.abs(Number(seed) || 17) * 9301 + 49297;
        for (let i = 0; i < n; i++) {
            h = (h * 9301 + 49297) % 233280;
            const pct = 24 + Math.round((h / 233280) * 72);
            out += '<span class="gzm-vp-bar" data-idx="' + i + '" style="height:' + pct + '%;"></span>';
        }
        return out;
    }

    const VP_PLAY_SVG = '<svg viewBox="0 0 24 24" fill="currentColor"><polygon points="7 4 20 12 7 20 7 4"/></svg>';
    const VP_PAUSE_SVG = '<svg viewBox="0 0 24 24" fill="currentColor"><rect x="6" y="4" width="4" height="16" rx="1.2"/><rect x="14" y="4" width="4" height="16" rx="1.2"/></svg>';

    function renderVoicePlayerHtml(m) {
        const bars = voiceWaveBarsHtml(m.id);
        if (m.is_sending) {
            return `
                <div class="gzm-vp is-sending">
                    <button type="button" class="gzm-vp-play is-sending" disabled aria-label="در حال ارسال">
                        <span class="gzm-vp-spin"></span>
                    </button>
                    <div class="gzm-vp-body">
                        <div class="gzm-vp-wave">${bars}</div>
                        <div class="gzm-vp-meta">
                            <span>${esc(m.duration_hint || '0:00')}</span>
                            <span class="gzm-vp-sending-lbl">در حال ارسال ویس…</span>
                        </div>
                    </div>
                </div>`;
        }
        const mediaSrc = m.media_url || m.attachment_path;
        const initDur = m.duration_hint || 'پیام صوتی';
        const spdLbl = activeVoiceSpeed + 'x';
        return `
            <div class="gzm-vp" data-audio-src="${esc(mediaSrc)}" data-audio-ext="${esc(m.attachment_ext || '')}" data-vp-id="${m.id}">
                <button type="button" class="gzm-vp-play js-vp-play" aria-label="پخش ویس">${VP_PLAY_SVG}</button>
                <div class="gzm-vp-body">
                    <div class="gzm-vp-wave js-vp-wave">${bars}</div>
                    <div class="gzm-vp-meta">
                        <span class="js-vp-time">${esc(initDur)}</span>
                        <button type="button" class="gzm-vp-speed js-vp-speed" title="سرعت پخش">${spdLbl}</button>
                    </div>
                </div>
            </div>`;
    }

    // Single shared Audio instance (required for reliable iOS Safari & uninterrupted playback)
    const sharedVoiceAudio = new Audio();
    sharedVoiceAudio.preload = 'metadata';
    let activeVoiceId = 0;
    let activeVoiceSpeed = 1;
    let activeVoiceScope = messagesEl;

    function getActiveVoiceEl() {
        const scope = activeVoiceScope || messagesEl;
        return (activeVoiceId && scope) ? scope.querySelector('.gzm-vp[data-vp-id="' + activeVoiceId + '"]') : null;
    }

    function resetActiveVoice() {
        try { sharedVoiceAudio.pause(); } catch (e) {}
        const el = getActiveVoiceEl();
        if (el) {
            const btn = el.querySelector('.js-vp-play');
            if (btn) btn.innerHTML = VP_PLAY_SVG;
        }
        activeVoiceId = 0;
    }

    sharedVoiceAudio.addEventListener('loadedmetadata', () => {
        const el = getActiveVoiceEl();
        if (!el) return;
        const timeEl = el.querySelector('.js-vp-time');
        if (timeEl && isFinite(sharedVoiceAudio.duration) && sharedVoiceAudio.duration > 0) {
            timeEl.textContent = fmtAudioTime(sharedVoiceAudio.duration);
        }
    });

    sharedVoiceAudio.addEventListener('timeupdate', () => {
        const el = getActiveVoiceEl();
        if (!el) return;
        const timeEl = el.querySelector('.js-vp-time');
        const dur = (isFinite(sharedVoiceAudio.duration) && sharedVoiceAudio.duration > 0) ? sharedVoiceAudio.duration : 0;
        if (dur > 0) {
            updateVoiceBars(el, sharedVoiceAudio.currentTime / dur);
            if (timeEl) timeEl.textContent = fmtAudioTime(sharedVoiceAudio.currentTime) + ' / ' + fmtAudioTime(dur);
        } else if (timeEl) {
            timeEl.textContent = fmtAudioTime(sharedVoiceAudio.currentTime);
        }
    });

    sharedVoiceAudio.addEventListener('ended', () => {
        const el = getActiveVoiceEl();
        if (el) {
            const btn = el.querySelector('.js-vp-play');
            if (btn) btn.innerHTML = VP_PLAY_SVG;
            updateVoiceBars(el, 0);
            const timeEl = el.querySelector('.js-vp-time');
            if (timeEl && isFinite(sharedVoiceAudio.duration) && sharedVoiceAudio.duration > 0) {
                timeEl.textContent = fmtAudioTime(sharedVoiceAudio.duration);
            }
        }
        activeVoiceId = 0;
    });

    function updateVoiceBars(vpEl, ratio) {
        const bars = vpEl.querySelectorAll('.gzm-vp-bar');
        const filled = Math.round(Math.max(0, Math.min(1, ratio)) * bars.length);
        bars.forEach((b, idx) => b.classList.toggle('is-played', idx < filled));
    }

    function bindVoicePlayers(scopeEl) {
        const target = scopeEl || messagesEl;
        if (!target) return;
        const speeds = [1, 1.5, 2];
        target.querySelectorAll('.gzm-vp[data-audio-src]').forEach(vpEl => {
            if (vpEl.__vpBound) return;
            vpEl.__vpBound = true;
            const src = vpEl.getAttribute('data-audio-src');
            const ext = (vpEl.getAttribute('data-audio-ext') || '').toLowerCase();
            const vpId = Number(vpEl.getAttribute('data-vp-id') || 0);
            const playBtn = vpEl.querySelector('.js-vp-play');
            const waveEl = vpEl.querySelector('.js-vp-wave');
            const speedBtn = vpEl.querySelector('.js-vp-speed');
            if (speedBtn) speedBtn.textContent = activeVoiceSpeed + 'x';

            playBtn.addEventListener('click', ev => {
                ev.stopPropagation();
                if (activeVoiceId === vpId && activeVoiceScope === target && !sharedVoiceAudio.paused) {
                    sharedVoiceAudio.pause();
                    playBtn.innerHTML = VP_PLAY_SVG;
                    return;
                }
                if (activeVoiceId !== vpId || activeVoiceScope !== target) {
                    const prev = getActiveVoiceEl();
                    if (prev) {
                        const pb = prev.querySelector('.js-vp-play');
                        if (pb) pb.innerHTML = VP_PLAY_SVG;
                        updateVoiceBars(prev, 0);
                    }
                    activeVoiceScope = target;
                    activeVoiceId = vpId;
                    sharedVoiceAudio.src = src;
                    sharedVoiceAudio.load();
                }
                sharedVoiceAudio.playbackRate = activeVoiceSpeed;
                sharedVoiceAudio.play().then(() => {
                    playBtn.innerHTML = VP_PAUSE_SVG;
                }).catch(() => {
                    activeVoiceId = 0;
                    playBtn.innerHTML = VP_PLAY_SVG;
                    if (ext === 'webm') {
                        toast('این ویس قدیمی با فرمت WebM ذخیره شده و مرورگر گوشی آن را پشتیبانی نمی‌کند (ویس‌های جدید MP3 هستند).', 'err');
                    } else {
                        toast('پخش فایل صوتی ممکن نشد. یک‌بار دیگر تلاش کنید.', 'err');
                    }
                });
            });

            waveEl.addEventListener('click', ev => {
                ev.stopPropagation();
                if (activeVoiceId !== vpId || activeVoiceScope !== target) return;
                const rect = waveEl.getBoundingClientRect();
                const ratio = Math.max(0, Math.min(1, (ev.clientX - rect.left) / rect.width));
                if (isFinite(sharedVoiceAudio.duration) && sharedVoiceAudio.duration > 0) {
                    sharedVoiceAudio.currentTime = ratio * sharedVoiceAudio.duration;
                    updateVoiceBars(vpEl, ratio);
                }
            });

            speedBtn.addEventListener('click', ev => {
                ev.stopPropagation();
                const nextIdx = (speeds.indexOf(activeVoiceSpeed) + 1) % speeds.length;
                activeVoiceSpeed = speeds[nextIdx];
                if (activeVoiceId === vpId && activeVoiceScope === target) {
                    sharedVoiceAudio.playbackRate = activeVoiceSpeed;
                }
                document.querySelectorAll('.js-vp-speed').forEach(b => { b.textContent = activeVoiceSpeed + 'x'; });
            });
        });

        // Re-sync play icon & progress bar if DOM was refreshed while playing
        if (activeVoiceId && activeVoiceScope === target && !sharedVoiceAudio.paused) {
            const curEl = getActiveVoiceEl();
            if (curEl) {
                const btn = curEl.querySelector('.js-vp-play');
                if (btn) btn.innerHTML = VP_PAUSE_SVG;
                if (isFinite(sharedVoiceAudio.duration) && sharedVoiceAudio.duration > 0) {
                    updateVoiceBars(curEl, sharedVoiceAudio.currentTime / sharedVoiceAudio.duration);
                }
            }
        }
    }

    function renderMessageItem(m) {
        const isGroup = state.activeConv && (state.activeConv.type === 'class_group' || state.activeConv.type === 'group');
        const isReadonly = isReadonlyConv(state.activeConv);
        const rowCls = ['gzm-msg-row'];
        if (m.is_mine) rowCls.push('is-mine');
        if (m.is_bot) rowCls.push('is-bot');
        if (m.is_deleted) rowCls.push('is-deleted');
        if (m.is_sending) rowCls.push('is-sending');

        let inner = '';
        if (!m.is_mine && isGroup) {
            inner += '<div class="gzm-sender-line"><span>' + esc(m.sender_name) + '</span><span class="gzm-sender-role">' + esc(m.sender_role_label) + '</span></div>';
        }
        if (m.reply && !m.is_deleted) {
            inner += '<div class="gzm-quote"><strong>' + esc(m.reply.sender_name) + '</strong><span>' + esc(m.reply.text) + '</span></div>';
        }
        if (m.is_deleted) {
            inner += '<div>این پیام حذف شده است.</div>';
        } else {
            if (m.attachment_type === 'audio' && (m.attachment_path || m.media_url || m.is_sending)) {
                inner += renderVoicePlayerHtml(m);
            } else if (m.attachment_path || m.media_url) {
                const attSrc = m.media_url || m.attachment_path;
                if (m.attachment_type === 'image') {
                    inner += '<img class="gzm-att-img" src="' + esc(attSrc) + '" data-lightbox="' + esc(attSrc) + '" alt="' + esc(m.attachment_name) + '">';
                } else {
                    inner += '<a class="gzm-att-file" href="' + esc(attSrc) + '" download="' + esc(m.attachment_name) + '" target="_blank" rel="noopener">📎 <bdi dir="ltr">' + esc(m.attachment_name || 'فایل پیوست') + '</bdi></a>';
                }
            }
            if (m.message) {
                inner += '<div>' + esc(m.message).replace(/\n/g, '<br>') + '</div>';
            }
        }

        const edited = m.is_edited ? '<span>ویرایش‌شده</span>' : '';
        const ticks = m.is_sending
            ? '<span class="gzm-seen">⏳</span>'
            : (m.is_mine ? ('<span class="gzm-seen' + (m.is_seen ? ' is-seen' : '') + '">' + (m.is_seen ? '✓✓' : '✓') + '</span>') : '');
        inner += '<div class="gzm-msg-foot">' + edited + '<span><bdi dir="ltr">' + esc(m.time_hm) + '</bdi></span>' + ticks + '</div>';

        let acts = '';
        if (!isReadonly && !m.is_deleted && !m.is_sending) {
            acts += '<div class="gzm-msg-actions">';
            acts += '<button type="button" class="gzm-act-link" data-act="reply" data-id="' + m.id + '">پاسخ</button>';
            if (m.can_edit && m.message) {
                acts += '<button type="button" class="gzm-act-link" data-act="edit" data-id="' + m.id + '">ویرایش</button>';
            }
            if (m.can_delete) {
                acts += '<button type="button" class="gzm-act-link is-del" data-act="delete" data-id="' + m.id + '">حذف</button>';
            }
            acts += '</div>';
        }

        return '<div class="' + rowCls.join(' ') + '" data-msg-id="' + m.id + '"><div class="gzm-bubble">' + inner + '</div>' + acts + '</div>';
    }

    function renderOlderBtnHtml() {
        if (!state.hasMore) return '';
        return '<div class="gzm-older-wrap"><button type="button" class="gzm-btn gzm-btn-ghost gzm-btn-xs" id="gzmLoadOlderBtn">' +
            (state.loadingOlder ? 'در حال بارگذاری…' : 'بارگذاری پیام‌های قدیمی‌تر') +
            '</button></div>';
    }

    async function loadOlderMessages() {
        if (!state.activeId || !state.hasMore || state.loadingOlder || !state.messages.length) return;
        const oldestId = state.messages.reduce((min, m) => (m.id > 0 && (min === 0 || m.id < min)) ? m.id : min, 0);
        if (!oldestId) return;
        const targetConv = state.activeId;
        state.loadingOlder = true;
        const btn = $('gzmLoadOlderBtn');
        if (btn) { btn.disabled = true; btn.textContent = 'در حال بارگذاری…'; }
        try {
            const prevHeight = messagesEl.scrollHeight;
            const prevTop = messagesEl.scrollTop;
            const d = await apiGet({ action: 'get_messages', conversation_id: targetConv, before_id: oldestId });
            if (state.activeId !== targetConv) return;
            const older = Array.isArray(d.messages) ? d.messages : [];
            state.hasMore = !!d.has_more;
            if (older.length) {
                const existingIds = new Set(state.messages.map(m => m.id));
                const fresh = older.filter(m => !existingIds.has(m.id));
                state.messages = fresh.concat(state.messages);
                const wrap = messagesEl.querySelector('.gzm-older-wrap');
                if (fresh.length) {
                    const html = fresh.map(renderMessageItem).join('');
                    if (wrap) {
                        wrap.insertAdjacentHTML('afterend', html);
                    } else {
                        messagesEl.insertAdjacentHTML('afterbegin', html);
                    }
                    bindVoicePlayers(messagesEl);
                }
                if (!state.hasMore && wrap) wrap.remove();
                const delta = messagesEl.scrollHeight - prevHeight;
                messagesEl.scrollTop = prevTop + delta;
            } else {
                state.hasMore = false;
                const wrap = messagesEl.querySelector('.gzm-older-wrap');
                if (wrap) wrap.remove();
            }
        } catch (err) {
            toast(err.message || 'خطا در بارگذاری پیام‌های قبلی', 'err');
        } finally {
            state.loadingOlder = false;
            const b = $('gzmLoadOlderBtn');
            if (b) { b.disabled = false; b.textContent = 'بارگذاری پیام‌های قدیمی‌تر'; }
        }
    }

    function renderMessages(scrollBottom) {
        if (!state.messages.length) {
            messagesEl.innerHTML = '<div class="gzm-empty-side">هنوز پیامی ثبت نشده است. اولین پیام را بفرستید!</div>';
            return;
        }
        messagesEl.innerHTML = renderOlderBtnHtml() + state.messages.map(renderMessageItem).join('');
        bindVoicePlayers(messagesEl);
        const olderBtn = $('gzmLoadOlderBtn');
        if (olderBtn) olderBtn.addEventListener('click', loadOlderMessages);
        if (scrollBottom) {
            messagesEl.scrollTop = messagesEl.scrollHeight;
        }
    }

    function appendMessageNodes(items, scrollBottom) {
        if (!items || !items.length) return;
        const emptyEl = messagesEl.querySelector('.gzm-empty-side');
        if (emptyEl) emptyEl.remove();
        messagesEl.insertAdjacentHTML('beforeend', items.map(renderMessageItem).join(''));
        bindVoicePlayers(messagesEl);
        if (scrollBottom) {
            messagesEl.scrollTop = messagesEl.scrollHeight;
        }
    }

    function patchMessageNode(msg) {
        if (!msg) return;
        const oldNode = messagesEl.querySelector('.gzm-msg-row[data-msg-id="' + msg.id + '"]');
        if (!oldNode) return;
        const tmp = document.createElement('div');
        tmp.innerHTML = renderMessageItem(msg);
        if (tmp.firstElementChild) {
            oldNode.replaceWith(tmp.firstElementChild);
            bindVoicePlayers(messagesEl);
        }
    }

    function isChatVisibleOnScreen() {
        if (!state.activeId || document.visibilityState === 'hidden') return false;
        if (window.innerWidth <= 900 && !shell.classList.contains('is-chat-open')) return false;
        return true;
    }

    function closeMobileChat(fromPopstate) {
        if (!fromPopstate && state.pushedMobileHistory && window.innerWidth <= 900) {
            state.pushedMobileHistory = false;
            try { history.back(); } catch (e) {}
            return;
        }
        state.pushedMobileHistory = false;
        shell.classList.remove('is-chat-open');
        document.body.classList.remove('gzm-chat-fullscreen');
        resetActiveVoice();
        if (window.innerWidth <= 900) {
            state.activeId = 0;
            state.activeConv = null;
            state.lastMsgId = 0;
            state.hasMore = false;
            clearReplyOrEdit();
            clearAttachment();
            chatViewEl.style.display = 'none';
            placeholderEl.style.display = '';
            renderConversations();
        }
    }

    window.addEventListener('popstate', () => {
        if (window.innerWidth <= 900 && shell.classList.contains('is-chat-open')) {
            closeMobileChat(true);
        }
    });

    async function openConversation(convId) {
        if (!convId) return;
        resetActiveVoice();
        const reqSeq = ++state.openSeq;
        const wasOpenMobile = shell.classList.contains('is-chat-open');
        state.activeId = convId;
        state.lastMsgId = 0;
        state.hasMore = false;
        clearReplyOrEdit();
        clearAttachment();
        placeholderEl.style.display = 'none';
        chatViewEl.style.display = 'flex';
        shell.classList.add('is-chat-open');
        if (window.innerWidth <= 900) {
            document.body.classList.add('gzm-chat-fullscreen');
            syncVisualViewport();
            if (!wasOpenMobile) {
                try {
                    history.pushState({ gzmChat: convId }, '', window.location.href);
                    state.pushedMobileHistory = true;
                } catch (e) {}
            }
        }
        messagesEl.innerHTML = '<div class="gzm-empty-side">در حال بارگذاری پیام‌ها…</div>';
        renderConversations();
        updateChatHeader();
        syncComposerMorph();

        try {
            const d = await apiGet({ action: 'get_messages', conversation_id: convId });
            if (reqSeq !== state.openSeq || state.activeId !== convId) return;
            state.activeConv = d.conversation;
            state.messages = d.messages || [];
            state.hasMore = !!d.has_more;
            if (d.server_now) state.serverNow = d.server_now;
            state.lastMsgId = state.messages.length ? state.messages[state.messages.length - 1].id : 0;
            const c = state.conversations.find(x => x.id === convId);
            if (c) c.unread = 0;
            renderConversations();
            updateChatHeader();
            renderMessages(true);
            if (window.innerWidth > 900 && !isReadonlyConv(state.activeConv)) inputEl.focus();
            syncComposerMorph();
        } catch (err) {
            if (reqSeq === state.openSeq) toast(err.message, 'err');
        }
    }

    function clearReplyOrEdit() {
        state.replyTo = null;
        state.editingId = 0;
        $('gzmReplyBar').style.display = 'none';
        syncComposerMorph();
    }

    function clearAttachment() {
        state.pendingFile = null;
        fileInput.value = '';
        $('gzmAttachBar').style.display = 'none';
        syncComposerMorph();
    }

    function syncComposerMorph() {
        const sendBtn = $('gzmSendBtn');
        const mBtn = $('gzmMicBtn');
        if (!sendBtn || !mBtn) return;
        const showSend = inputEl.value.trim().length > 0 || !!state.pendingFile || !!state.editingId;
        sendBtn.style.display = showSend ? 'inline-flex' : 'none';
        mBtn.style.display = showSend ? 'none' : 'inline-flex';
    }
    inputEl.addEventListener('input', syncComposerMorph);

    // Attach "+" Popover
    const attachMenuWrap = $('gzmAttachMenuWrap');
    const attachMenuBtn = $('gzmAttachMenuBtn');
    if (attachMenuWrap && attachMenuBtn) {
        attachMenuBtn.addEventListener('click', e => {
            e.stopPropagation();
            attachMenuWrap.classList.toggle('is-open');
        });
        document.addEventListener('click', e => {
            if (!attachMenuWrap.contains(e.target)) attachMenuWrap.classList.remove('is-open');
        });
        attachMenuWrap.querySelectorAll('.gzm-pop-item').forEach(it => {
            it.addEventListener('click', () => attachMenuWrap.classList.remove('is-open'));
        });
    }

    function performMsgAction(act, mid) {
        const msg = state.messages.find(x => x.id === mid);
        if (!msg) return;
        if (act === 'reply') {
            state.editingId = 0;
            state.replyTo = msg;
            $('gzmReplyTitle').textContent = 'پاسخ به ' + msg.sender_name;
            $('gzmReplyText').textContent = msg.message || msg.attachment_name || 'فایل پیوست';
            $('gzmReplyBar').style.display = 'flex';
            inputEl.focus();
            syncComposerMorph();
        } else if (act === 'edit') {
            state.replyTo = null;
            state.editingId = mid;
            $('gzmReplyTitle').textContent = 'ویرایش پیام';
            $('gzmReplyText').textContent = msg.message;
            $('gzmReplyBar').style.display = 'flex';
            inputEl.value = msg.message;
            inputEl.focus();
            syncComposerMorph();
        } else if (act === 'delete') {
            state.deleteTargetId = mid;
            openModal('gzmDeleteModal');
        }
    }

    function openMsgBottomSheet(msg) {
        const box = $('gzmMsgSheetActions');
        if (!box || !msg || msg.is_deleted || msg.is_sending || isReadonlyConv(state.activeConv)) return;
        let html = '<button type="button" class="gzm-sheet-btn" data-sheet-act="reply">پاسخ به پیام</button>';
        if (msg.can_edit && msg.message) {
            html += '<button type="button" class="gzm-sheet-btn" data-sheet-act="edit">ویرایش پیام</button>';
        }
        if (msg.can_delete) {
            html += '<button type="button" class="gzm-sheet-btn is-danger" data-sheet-act="delete">حذف پیام</button>';
        }
        box.innerHTML = html;
        box.querySelectorAll('[data-sheet-act]').forEach(b => {
            b.addEventListener('click', () => {
                closeModal('gzmMsgSheet');
                performMsgAction(b.getAttribute('data-sheet-act'), msg.id);
            });
        });
        openModal('gzmMsgSheet');
    }

    messagesEl.addEventListener('click', e => {
        const img = e.target.closest('[data-lightbox]');
        if (img) {
            $('gzmLightboxImg').src = img.getAttribute('data-lightbox');
            openModal('gzmLightbox');
            return;
        }
        const btn = e.target.closest('[data-act]');
        if (btn) {
            performMsgAction(btn.getAttribute('data-act'), Number(btn.getAttribute('data-id')));
            return;
        }
        // On mobile, tapping a message bubble opens the clean bottom sheet
        if (window.innerWidth <= 900 && !e.target.closest('.gzm-vp, a, button')) {
            const row = e.target.closest('.gzm-msg-row[data-msg-id]');
            if (row) {
                const msg = state.messages.find(x => x.id === Number(row.getAttribute('data-msg-id')));
                if (msg) openMsgBottomSheet(msg);
            }
        }
    });

    $('gzmCancelReplyBtn').addEventListener('click', () => {
        if (state.editingId) inputEl.value = '';
        clearReplyOrEdit();
    });
    $('gzmCancelAttachBtn').addEventListener('click', clearAttachment);

    fileInput.addEventListener('change', () => {
        const f = fileInput.files && fileInput.files[0];
        if (!f) return;
        if (f.size > 15 * 1024 * 1024) {
            toast('حجم فایل نباید بیشتر از ۱۵ مگابایت باشد.', 'err');
            clearAttachment();
            return;
        }
        state.pendingFile = f;
        $('gzmAttachName').textContent = f.name;
        $('gzmAttachBar').style.display = 'flex';
        syncComposerMorph();
    });

    async function handleSubmit(e) {
        if (e) e.preventDefault();
        if (state.sending || !state.activeId) return;
        const text = inputEl.value.trim();

        if (state.editingId) {
            if (!text) return;
            state.sending = true;
            const editId = state.editingId;
            try {
                const fd = new FormData();
                fd.append('message_id', String(editId));
                fd.append('message', text);
                await apiPost('edit_message', fd);
                const m = state.messages.find(x => x.id === editId);
                if (m) {
                    m.message = text;
                    m.is_edited = true;
                    patchMessageNode(m);
                }
                inputEl.value = '';
                inputEl.style.height = 'auto';
                clearReplyOrEdit();
                toast('پیام ویرایش شد.', 'ok');
            } catch (err) {
                toast(err.message, 'err');
            } finally {
                state.sending = false;
                syncComposerMorph();
            }
            return;
        }

        if (!text && !state.pendingFile) return;
        const targetConvId = state.activeId;
        state.sending = true;
        $('gzmSendBtn').disabled = true;
        try {
            const fd = new FormData();
            fd.append('conversation_id', String(targetConvId));
            fd.append('message', text);
            if (state.replyTo) fd.append('reply_to_id', String(state.replyTo.id));
            if (state.pendingFile) fd.append('attachment', state.pendingFile);

            const d = await apiPost('send_message', fd);
            inputEl.value = '';
            inputEl.style.height = 'auto';
            clearReplyOrEdit();
            clearAttachment();
            if (d.message && state.activeId === targetConvId) {
                if (!state.messages.some(x => x.id === d.message.id)) {
                    state.messages.push(d.message);
                    appendMessageNodes([d.message], true);
                }
                if (d.message.id > state.lastMsgId) state.lastMsgId = d.message.id;
            }
            if (d.conversations) {
                state.conversations = d.conversations;
                renderConversations();
            }
        } catch (err) {
            toast(err.message, 'err');
        } finally {
            state.sending = false;
            $('gzmSendBtn').disabled = false;
            syncComposerMorph();
            if (window.innerWidth > 900) inputEl.focus();
        }
    }

    $('gzmComposerForm').addEventListener('submit', handleSubmit);
    inputEl.addEventListener('keydown', e => {
        const isCoarse = window.matchMedia && window.matchMedia('(pointer: coarse)').matches;
        if (e.key === 'Enter' && !e.shiftKey && !isCoarse) {
            e.preventDefault();
            handleSubmit();
        }
    });
    inputEl.addEventListener('input', () => {
        inputEl.style.height = 'auto';
        inputEl.style.height = Math.min(120, inputEl.scrollHeight) + 'px';
    });

    $('gzmDeleteConfirmBtn').addEventListener('click', async () => {
        const mid = state.deleteTargetId;
        if (!mid) return;
        try {
            const fd = new FormData();
            fd.append('message_id', String(mid));
            await apiPost('delete_message', fd);
            const m = state.messages.find(x => x.id === mid);
            if (m) {
                m.is_deleted = true;
                m.message = '';
                m.attachment_path = '';
                m.media_url = '';
                patchMessageNode(m);
            }
            closeModal('gzmDeleteModal');
            toast('پیام حذف شد.', 'ok');
        } catch (err) {
            toast(err.message, 'err');
        }
    });

    const delConvBtnEl = $('gzmDeleteConvBtn');
    const delConvConfirmEl = $('gzmDeleteConvConfirmBtn');
    if (delConvBtnEl && delConvConfirmEl) {
        delConvBtnEl.addEventListener('click', () => {
            if (!state.activeId) return;
            const meta = state.conversations.find(c => c.id === state.activeId) || state.activeConv;
            const isClassGrp = meta && meta.type === 'class_group';
            const titleText = (meta && meta.title) ? meta.title : 'این گفت‌وگو';
            $('gzmDelConvTitle').textContent = isClassGrp ? 'پاک‌سازی پیام‌های کلاس' : 'پاک کردن چت';
            $('gzmDelConvDesc').textContent = isClassGrp
                ? ('آیا از پاک کردن تمام پیام‌ها و فایل‌های گروه کلاسی «' + titleText + '» مطمئن هستید؟ خود گروه کلاس باقی می‌ماند اما تاریخچه پیام‌ها قابل بازگشت نیست.')
                : ('آیا از پاک کردن کامل گفت‌وگوی «' + titleText + '» همراه با تمام پیام‌ها و فایل‌های آن مطمئن هستید؟ این عملیات برای همه اعضای چت غیرقابل بازگشت است.');
            delConvConfirmEl.textContent = isClassGrp ? 'پاک‌سازی پیام‌ها' : 'بله، چت پاک شود';
            openModal('gzmDeleteConvModal');
        });

        delConvConfirmEl.addEventListener('click', async () => {
            const targetCid = state.activeId;
            if (!targetCid) return;
            delConvConfirmEl.disabled = true;
            try {
                const fd = new FormData();
                fd.append('conversation_id', String(targetCid));
                const d = await apiPost('delete_conversation', fd);
                closeModal('gzmDeleteConvModal');
                resetActiveVoice();
                clearReplyOrEdit();
                clearAttachment();
                if (Array.isArray(d.conversations)) state.conversations = d.conversations;
                if (typeof d.total_unread === 'number') updateTotalUnread(d.total_unread);

                if (d.mode === 'cleared') {
                    state.messages = [];
                    state.lastMsgId = 0;
                    state.hasMore = false;
                    renderMessages(false);
                    renderConversations();
                } else {
                    state.activeId = 0;
                    state.activeConv = null;
                    state.messages = [];
                    state.lastMsgId = 0;
                    state.hasMore = false;
                    if (window.innerWidth <= 900 && shell.classList.contains('is-chat-open')) {
                        closeMobileChat(false);
                    } else {
                        chatViewEl.style.display = 'none';
                        placeholderEl.style.display = '';
                        renderConversations();
                    }
                }
                toast(d.message || 'گفت‌وگو پاک شد.', 'ok');
            } catch (err) {
                toast(err.message || 'خطا در پاک کردن گفت‌وگو', 'err');
            } finally {
                delConvConfirmEl.disabled = false;
            }
        });
    }

    $('gzmBackBtn').addEventListener('click', () => {
        closeMobileChat(false);
    });

    const refreshBtn = $('gzmRefreshBtn');
    if (refreshBtn) {
        refreshBtn.addEventListener('click', async () => {
            refreshBtn.disabled = true;
            refreshBtn.classList.add('is-spinning');
            try {
                await bootstrap(true);
                toast('گفت‌وگوها بروزرسانی شد.', 'ok');
            } catch (e) {}
            finally {
                refreshBtn.disabled = false;
                refreshBtn.classList.remove('is-spinning');
            }
        });
    }

    async function togglePref(field) {
        if (!state.activeId) return;
        try {
            const fd = new FormData();
            fd.append('conversation_id', String(state.activeId));
            fd.append('field', field);
            const d = await apiPost('toggle_pref', fd);
            if (d.conversations) state.conversations = d.conversations;
            renderConversations();
            updateChatHeader();
        } catch (err) {
            toast(err.message, 'err');
        }
    }
    $('gzmPinBtn').addEventListener('click', () => togglePref('is_pinned'));
    $('gzmMuteBtn').addEventListener('click', () => togglePref('is_muted'));

    function openMembersModal() {
        if (!state.activeConv || state.activeConv.type === 'private' || state.activeConv.type === 'system_bot') return;
        const members = state.activeConv.members || [];
        $('gzmMembersTitle').textContent = 'اعضای ' + (state.activeConv.title || 'گروه') + ' (' + members.length + ')';
        $('gzmMembersList').innerHTML = members.map(m => `
            <div class="gzm-contact-item" style="cursor:default;">
                <strong>${esc(m.full_name)}</strong>
                <span class="gzm-tag-mini">${esc(m.role_label)}</span>
            </div>
        `).join('');
        openModal('gzmMembersModal');
    }
    $('gzmMembersBtn').addEventListener('click', openMembersModal);
    $('gzmChatMetaBtn').addEventListener('click', openMembersModal);

    // Filters & Search
    $('gzmFilters').querySelectorAll('.gzm-pill').forEach(pill => {
        pill.addEventListener('click', () => {
            $('gzmFilters').querySelectorAll('.gzm-pill').forEach(p => p.classList.remove('is-active'));
            pill.classList.add('is-active');
            state.filter = pill.getAttribute('data-filter') || 'all';
            renderConversations();
        });
    });

    let searchTimer = null;
    searchInput.addEventListener('input', () => {
        state.search = searchInput.value.trim();
        renderConversations();
        clearTimeout(searchTimer);
        if (state.search.length < 2) {
            searchHitsEl.style.display = 'none';
            return;
        }
        searchTimer = setTimeout(async () => {
            try {
                const d = await apiGet({ action: 'search_messages', q: state.search });
                const hits = d.results || [];
                if (!hits.length) {
                    searchHitsEl.style.display = 'none';
                    return;
                }
                searchHitsEl.style.display = '';
                searchHitsEl.innerHTML = '<div style="font-size:.73rem;color:#99f6e4;font-weight:800;padding:4px 8px;">نتایج در متن پیام‌ها:</div>' +
                    hits.map(h => `
                        <button type="button" class="gzm-conv-item" data-hit-conv="${h.conversation_id}">
                            <div class="gzm-conv-body">
                                <div class="gzm-conv-name">${esc(h.sender_name)}</div>
                                <div class="gzm-conv-preview">${esc(h.message)}</div>
                            </div>
                        </button>
                    `).join('');
                searchHitsEl.querySelectorAll('[data-hit-conv]').forEach(b => {
                    b.addEventListener('click', () => {
                        searchInput.value = '';
                        state.search = '';
                        searchHitsEl.style.display = 'none';
                        openConversation(Number(b.getAttribute('data-hit-conv')));
                    });
                });
            } catch (e) {}
        }, 320);
    });

    document.addEventListener('keydown', e => {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
            e.preventDefault();
            searchInput.focus();
        }
        if (e.key === 'Escape') {
            document.querySelectorAll('.gzm-modal-bg.is-open').forEach(m => closeModal(m.id));
        }
    });

    // New Chat Modal
    async function openNewChatModal() {
        openModal('gzmNewChatModal');
        $('gzmContactSearch').value = '';
        $('gzmContactList').innerHTML = '<div class="gzm-empty-side">در حال بارگذاری مخاطبین مجاز…</div>';
        try {
            const d = await apiGet({ action: 'contacts' });
            state.contactsCache = d.contacts || [];
            renderContacts('');
            $('gzmContactSearch').focus();
        } catch (err) {
            toast(err.message, 'err');
        }
    }

    function renderContacts(q) {
        const qn = normFa(q);
        const list = state.contactsCache.filter(c => !qn || normFa(c.full_name + ' ' + c.username + ' ' + c.role_label).indexOf(qn) !== -1);
        if (!list.length) {
            $('gzmContactList').innerHTML = '<div class="gzm-empty-side">مخاطبی یافت نشد.</div>';
            return;
        }
        $('gzmContactList').innerHTML = list.map(c => `
            <button type="button" class="gzm-contact-item" data-dm-id="${c.id}" data-existing-conv="${c.existing_conv_id || 0}">
                <div>
                    <strong style="display:block;font-size:.88rem;">${esc(c.full_name)}</strong>
                    ${c.username ? '<small style="color:#94a3b8;font-size:.74rem;"><bdi dir="ltr">@' + esc(c.username) + '</bdi></small>' : ''}
                </div>
                <div style="display:flex;align-items:center;gap:6px;flex-shrink:0;">
                    ${c.existing_conv_id ? '<span class="gzm-tag-mini" style="background:rgba(16,185,129,0.18);color:#6ee7b7;">چت باز</span>' : ''}
                    <span class="gzm-tag-mini">${esc(c.role_label)}</span>
                </div>
            </button>
        `).join('');
        $('gzmContactList').querySelectorAll('[data-dm-id]').forEach(btn => {
            btn.addEventListener('click', async () => {
                const existingCid = Number(btn.getAttribute('data-existing-conv') || 0);
                if (existingCid > 0) {
                    closeModal('gzmNewChatModal');
                    openConversation(existingCid);
                    return;
                }
                const tid = Number(btn.getAttribute('data-dm-id'));
                try {
                    const fd = new FormData();
                    fd.append('target_id', String(tid));
                    const d = await apiPost('start_dm', fd);
                    if (d.conversations) state.conversations = d.conversations;
                    closeModal('gzmNewChatModal');
                    openConversation(d.conversation_id);
                } catch (err) {
                    toast(err.message, 'err');
                }
            });
        });
    }

    $('gzmNewChatBtn').addEventListener('click', openNewChatModal);
    $('gzmEmptyNewBtn').addEventListener('click', openNewChatModal);
    $('gzmContactSearch').addEventListener('input', e => renderContacts(e.target.value));

    // Supervisor: Create Group + Monitor Tab
    if (myRole === 'supervisor') {
        const grpBtn = $('gzmNewGroupBtn');
        const selectedIds = new Set();

        function renderGroupMembers(q) {
            const qn = normFa(q);
            const list = state.contactsCache.filter(c => !qn || normFa(c.full_name + ' ' + c.role_label).indexOf(qn) !== -1);
            $('gzmGroupMemberList').innerHTML = list.map(c => {
                const checked = selectedIds.has(c.id) ? ' checked' : '';
                return `
                    <label class="gzm-contact-item" style="margin:0;">
                        <span style="display:flex;align-items:center;gap:8px;">
                            <input type="checkbox" value="${c.id}"${checked} style="width:17px;height:17px;accent-color:#e11d48;">
                            <strong>${esc(c.full_name)}</strong>
                        </span>
                        <span class="gzm-tag-mini">${esc(c.role_label)}</span>
                    </label>
                `;
            }).join('');
            $('gzmGroupMemberList').querySelectorAll('input[type="checkbox"]').forEach(chk => {
                chk.addEventListener('change', () => {
                    const id = Number(chk.value);
                    if (chk.checked) selectedIds.add(id); else selectedIds.delete(id);
                });
            });
        }

        if (grpBtn) {
            grpBtn.addEventListener('click', async () => {
                selectedIds.clear();
                $('gzmGroupTitle').value = '';
                $('gzmGroupMemberSearch').value = '';
                openModal('gzmGroupModal');
                if (!state.contactsCache.length) {
                    const d = await apiGet({ action: 'contacts' });
                    state.contactsCache = d.contacts || [];
                }
                renderGroupMembers('');
            });
            $('gzmGroupMemberSearch').addEventListener('input', e => renderGroupMembers(e.target.value));
            $('gzmCreateGroupSubmit').addEventListener('click', async () => {
                const title = $('gzmGroupTitle').value.trim();
                if (!title) { toast('عنوان گروه را وارد کنید.', 'err'); return; }
                if (!selectedIds.size) { toast('حداقل یک عضو انتخاب کنید.', 'err'); return; }
                try {
                    const fd = new FormData();
                    fd.append('title', title);
                    fd.append('member_ids', Array.from(selectedIds).join(','));
                    const d = await apiPost('create_group', fd);
                    if (d.conversations) state.conversations = d.conversations;
                    closeModal('gzmGroupModal');
                    toast('گروه ساخته شد.', 'ok');
                    openConversation(d.conversation_id);
                } catch (err) {
                    toast(err.message, 'err');
                }
            });
        }

        // Top Tabs (Chats vs Broadcast vs Monitor)
        let teachersLoaded = false;
        let bcastLoaded = false;
        let activeDetailBcastId = 0;

        async function loadBroadcastTab() {
            try {
                if (!bcastLoaded) {
                    bcastLoaded = true;
                    const meta = await apiGet({ action: 'broadcast_meta' });
                    $('gzmBcastClass').innerHTML = (meta.classes || []).map(c =>
                        '<option value="' + c.id + '">' + esc(c.title) + (c.teacher_name ? (' — ' + esc(c.teacher_name)) : '') + '</option>'
                    ).join('');
                    $('gzmBcastLevel').innerHTML = (meta.levels || []).map(l =>
                        '<option value="' + esc(l) + '">' + esc(l) + '</option>'
                    ).join('');
                }
                const d = await apiGet({ action: 'broadcast_list' });
                renderBroadcastList(d.broadcasts || []);
                loadScheduledList();
            } catch (err) { toast(err.message, 'err'); }
        }

        async function loadScheduledList() {
            const box = $('gzmSchedList');
            if (!box) return;
            try {
                const d = await apiGet({ action: 'schedule_list' });
                renderScheduledList(d.items || []);
            } catch (e) {}
        }

        function renderScheduledList(items) {
            const box = $('gzmSchedList');
            if (!box) return;
            if (!items.length) {
                box.innerHTML = '<div class="gzm-empty-side">موردی در صف زمان‌بندی نیست.</div>';
                return;
            }
            box.innerHTML = items.map(it => {
                const isPending = it.status === 'pending';
                const badge = isPending
                    ? '<span class="gzm-sched-status is-pending">در صف ارسال</span>'
                    : '<span class="gzm-sched-status is-sent">ارسال شد ✓</span>';
                const kind = it.mode === 'broadcast' ? 'اعلان همگانی' : 'پیام چت';
                const heading = it.mode === 'broadcast' ? (it.title || 'اعلان همگانی') : (it.target_label || 'گفت‌وگو');
                return `
                    <div class="gzm-bcast-card">
                        <div class="gzm-bcast-card-head">
                            <h4>${esc(heading)}</h4>
                            <div style="display:flex;gap:6px;align-items:center;">
                                <span class="gzm-tag-mini">${kind}</span>
                                ${badge}
                            </div>
                        </div>
                        <div style="font-size:.81rem;color:#cbd5e1;line-height:1.6;white-space:pre-wrap;">${esc(it.body)}</div>
                        <div style="display:flex;justify-content:space-between;align-items:center;font-size:.75rem;color:#94a3b8;font-variant-numeric:tabular-nums;flex-wrap:wrap;gap:6px;">
                            <span>مقصد: ${esc(it.target_label || '—')}</span>
                            <span>زمان ارسال: <bdi dir="ltr">${esc(it.send_at)}</bdi></span>
                        </div>
                        ${isPending ? '<div class="gzm-bcast-actions"><button type="button" class="gzm-btn gzm-btn-danger gzm-btn-xs js-sched-cancel" data-id="' + it.id + '">لغو ارسال</button></div>' : ''}
                    </div>
                `;
            }).join('');

            box.querySelectorAll('.js-sched-cancel').forEach(btn => {
                btn.addEventListener('click', async () => {
                    btn.disabled = true;
                    try {
                        const fd = new FormData();
                        fd.append('schedule_id', btn.getAttribute('data-id'));
                        const d = await apiPost('schedule_cancel', fd);
                        toast(d.message || 'لغو شد.', 'ok');
                        loadScheduledList();
                    } catch (err) {
                        toast(err.message, 'err');
                        btn.disabled = false;
                    }
                });
            });
        }

        let activeEditBcastId = 0;
        let activeDelBcastId = 0;

        function renderBroadcastList(list) {
            const box = $('gzmBcastList');
            if (!box) return;
            if (!list.length) {
                box.innerHTML = '<div class="gzm-empty-side">هنوز اعلان همگانی ارسال نشده است.</div>';
                return;
            }
            box.innerHTML = list.map(b => {
                const pct = b.total_count > 0 ? Math.round((b.acked_count / b.total_count) * 100) : 0;
                return `
                    <div class="gzm-bcast-card">
                        <div class="gzm-bcast-card-head">
                            <h4>${esc(b.title)}</h4>
                            <span class="gzm-tag-mini">${esc(b.target_label)}</span>
                        </div>
                        <div style="font-size:.82rem;color:#cbd5e1;line-height:1.6;white-space:pre-wrap;">${esc(b.body)}</div>
                        <div style="display:flex;justify-content:space-between;font-size:.76rem;color:#94a3b8;font-variant-numeric:tabular-nums;">
                            <span>تأیید شده: <strong style="color:#6ee7b7;">${b.acked_count}</strong> از ${b.total_count} (${pct}%)</span>
                            <span><bdi dir="ltr">${esc(b.created_at)}</bdi></span>
                        </div>
                        <div class="gzm-bcast-bar"><div class="gzm-bcast-bar-fill" style="width:${pct}%;"></div></div>
                        <div class="gzm-bcast-actions">
                            <button type="button" class="gzm-btn gzm-btn-ghost js-bcast-detail" data-id="${b.id}" data-title="${esc(b.title)}" style="padding:6px 11px;font-size:.77rem;">لیست خوانده / نخوانده (${b.unacked_count})</button>
                            ${b.unacked_count > 0 ? '<button type="button" class="gzm-btn gzm-btn-primary js-bcast-remind" data-id="' + b.id + '" style="padding:6px 11px;font-size:.77rem;">یادآوری به نخوانده‌ها</button>' : ''}
                            <button type="button" class="gzm-btn gzm-btn-ghost js-bcast-edit" data-id="${b.id}" style="padding:6px 11px;font-size:.77rem;">ویرایش</button>
                            <button type="button" class="gzm-btn gzm-btn-danger js-bcast-del" data-id="${b.id}" style="padding:6px 11px;font-size:.77rem;">حذف</button>
                        </div>
                    </div>
                `;
            }).join('');

            box.querySelectorAll('.js-bcast-edit').forEach(btn => {
                btn.addEventListener('click', () => {
                    const id = Number(btn.getAttribute('data-id'));
                    const item = list.find(x => x.id === id);
                    if (!item) return;
                    activeEditBcastId = id;
                    $('gzmBcastEditTitle').value = item.title || '';
                    $('gzmBcastEditBody').value = item.body || '';
                    openModal('gzmBcastEditModal');
                });
            });

            box.querySelectorAll('.js-bcast-del').forEach(btn => {
                btn.addEventListener('click', () => {
                    activeDelBcastId = Number(btn.getAttribute('data-id'));
                    openModal('gzmBcastDelModal');
                });
            });

            box.querySelectorAll('.js-bcast-detail').forEach(btn => {
                btn.addEventListener('click', async () => {
                    activeDetailBcastId = Number(btn.getAttribute('data-id'));
                    $('gzmBcastDetailTitle').textContent = 'وضعیت خواندن: ' + (btn.getAttribute('data-title') || '');
                    $('gzmBcastDetailBody').innerHTML = '<div class="gzm-empty-side">در حال بارگذاری…</div>';
                    openModal('gzmBcastDetailModal');
                    try {
                        const d = await apiGet({ action: 'broadcast_detail', broadcast_id: activeDetailBcastId });
                        const unacked = d.unacked || [];
                        const acked = d.acked || [];
                        $('gzmBcastDetailRemindBtn').style.display = unacked.length ? '' : 'none';
                        $('gzmBcastDetailBody').innerHTML =
                            '<div style="margin-bottom:14px;"><strong style="color:#fda4af;font-size:.84rem;">نخوانده‌ها (' + unacked.length + ' نفر):</strong>' +
                            (unacked.length ? unacked.map(u => '<div class="gzm-contact-item" style="margin-top:6px;cursor:default;"><span>' + esc(u.full_name) + '</span><span class="gzm-tag-mini">' + esc(u.role_label) + '</span></div>').join('') : '<div style="color:#6ee7b7;font-size:.82rem;margin-top:6px;">همه تأیید کرده‌اند ✓</div>') +
                            '</div><div><strong style="color:#6ee7b7;font-size:.84rem;">تأییدکرده‌ها (' + acked.length + ' نفر):</strong>' +
                            (acked.length ? acked.map(u => '<div class="gzm-contact-item" style="margin-top:6px;cursor:default;"><span>' + esc(u.full_name) + '</span><small style="color:#94a3b8;"><bdi dir="ltr">' + esc(u.acked_at) + '</bdi></small></div>').join('') : '<div style="color:#94a3b8;font-size:.82rem;margin-top:6px;">هنوز کسی تأیید نکرده</div>') +
                            '</div>';
                    } catch (err) { toast(err.message, 'err'); }
                });
            });

            box.querySelectorAll('.js-bcast-remind').forEach(btn => {
                btn.addEventListener('click', () => sendBroadcastReminder(Number(btn.getAttribute('data-id')), btn));
            });
        }

        async function sendBroadcastReminder(bid, btn) {
            if (!bid) return;
            if (btn) btn.disabled = true;
            try {
                const fd = new FormData();
                fd.append('broadcast_id', String(bid));
                const d = await apiPost('broadcast_remind', fd);
                toast(d.message || 'یادآوری ارسال شد.', 'ok');
            } catch (err) {
                toast(err.message, 'err');
            } finally {
                if (btn) btn.disabled = false;
            }
        }

        const detailRemindBtn = $('gzmBcastDetailRemindBtn');
        if (detailRemindBtn) {
            detailRemindBtn.addEventListener('click', () => sendBroadcastReminder(activeDetailBcastId, detailRemindBtn));
        }

        const editSaveBtn = $('gzmBcastEditSaveBtn');
        if (editSaveBtn) {
            editSaveBtn.addEventListener('click', async () => {
                const title = $('gzmBcastEditTitle').value.trim();
                const body = $('gzmBcastEditBody').value.trim();
                if (!title || !body) { toast('عنوان و متن اطلاعیه را وارد کنید.', 'err'); return; }
                editSaveBtn.disabled = true;
                try {
                    const fd = new FormData();
                    fd.append('broadcast_id', String(activeEditBcastId));
                    fd.append('title', title);
                    fd.append('body', body);
                    const d = await apiPost('broadcast_edit', fd);
                    closeModal('gzmBcastEditModal');
                    renderBroadcastList(d.broadcasts || []);
                    toast(d.message || 'اطلاعیه ویرایش شد.', 'ok');
                } catch (err) {
                    toast(err.message, 'err');
                } finally {
                    editSaveBtn.disabled = false;
                }
            });
        }

        const delConfirmBtn = $('gzmBcastDelConfirmBtn');
        if (delConfirmBtn) {
            delConfirmBtn.addEventListener('click', async () => {
                if (!activeDelBcastId) return;
                delConfirmBtn.disabled = true;
                try {
                    const fd = new FormData();
                    fd.append('broadcast_id', String(activeDelBcastId));
                    const d = await apiPost('broadcast_delete', fd);
                    closeModal('gzmBcastDelModal');
                    renderBroadcastList(d.broadcasts || []);
                    toast(d.message || 'اطلاعیه حذف شد.', 'ok');
                } catch (err) {
                    toast(err.message, 'err');
                } finally {
                    delConfirmBtn.disabled = false;
                }
            });
        }

        const bcastTargetSel = $('gzmBcastTarget');
        if (bcastTargetSel) {
            bcastTargetSel.addEventListener('change', () => {
                $('gzmBcastClassWrap').style.display = bcastTargetSel.value === 'class' ? '' : 'none';
                $('gzmBcastLevelWrap').style.display = bcastTargetSel.value === 'level' ? '' : 'none';
            });
        }

        const bcastSendBtn = $('gzmBcastSendBtn');
        if (bcastSendBtn) {
            bcastSendBtn.addEventListener('click', async () => {
                const title = $('gzmBcastTitle').value.trim();
                const body = $('gzmBcastBody').value.trim();
                if (!title || !body) { toast('عنوان و متن اطلاعیه را وارد کنید.', 'err'); return; }
                const targetType = bcastTargetSel.value;
                const targetVal = targetType === 'class' ? $('gzmBcastClass').value : (targetType === 'level' ? $('gzmBcastLevel').value : '');
                const sendAt = $('gzmBcastSendAt') ? $('gzmBcastSendAt').value.trim() : '';
                bcastSendBtn.disabled = true;
                try {
                    const fd = new FormData();
                    fd.append('title', title);
                    fd.append('body', body);
                    fd.append('target_type', targetType);
                    fd.append('target_value', targetVal);
                    fd.append('require_ack', $('gzmBcastReqAck').checked ? '1' : '0');
                    if (sendAt) {
                        fd.append('mode', 'broadcast');
                        fd.append('send_at', sendAt);
                        const d = await apiPost('schedule_create', fd);
                        $('gzmBcastTitle').value = '';
                        $('gzmBcastBody').value = '';
                        $('gzmBcastSendAt').value = '';
                        toast(d.message || 'اطلاعیه زمان‌بندی شد.', 'ok');
                        loadScheduledList();
                    } else {
                        const d = await apiPost('broadcast_create', fd);
                        $('gzmBcastTitle').value = '';
                        $('gzmBcastBody').value = '';
                        renderBroadcastList(d.broadcasts || []);
                        toast(d.message || 'اطلاعیه ارسال شد.', 'ok');
                    }
                } catch (err) {
                    toast(err.message, 'err');
                } finally {
                    bcastSendBtn.disabled = false;
                }
            });
        }

        // Schedule message in active chat
        const schedChatBtn = $('gzmSchedChatBtn');
        const schedChatSubmit = $('gzmSchedChatSubmit');
        if (schedChatBtn && schedChatSubmit) {
            schedChatBtn.addEventListener('click', () => {
                if (!state.activeId) { toast('ابتدا یک گفت‌وگو را باز کنید.', 'err'); return; }
                const draft = inputEl.value.trim();
                $('gzmSchedChatBody').value = draft;
                if (!$('gzmSchedChatAt').value) {
                    const dt = new Date(Date.now() + 15 * 60000);
                    const pad = n => String(n).padStart(2, '0');
                    $('gzmSchedChatAt').value = dt.getFullYear() + '-' + pad(dt.getMonth() + 1) + '-' + pad(dt.getDate()) + 'T' + pad(dt.getHours()) + ':' + pad(dt.getMinutes());
                }
                openModal('gzmSchedChatModal');
            });
            schedChatSubmit.addEventListener('click', async () => {
                const body = $('gzmSchedChatBody').value.trim();
                const sendAt = $('gzmSchedChatAt').value.trim();
                if (!body || !sendAt) { toast('تاریخ/ساعت و متن پیام را کامل وارد کنید.', 'err'); return; }
                schedChatSubmit.disabled = true;
                try {
                    const meta = state.conversations.find(c => c.id === state.activeId);
                    const fd = new FormData();
                    fd.append('mode', 'conversation');
                    fd.append('conversation_id', String(state.activeId));
                    fd.append('target_label', meta ? meta.title : '');
                    fd.append('body', body);
                    fd.append('send_at', sendAt);
                    const d = await apiPost('schedule_create', fd);
                    closeModal('gzmSchedChatModal');
                    if (inputEl.value.trim() === body) inputEl.value = '';
                    toast(d.message || 'پیام زمان‌بندی شد.', 'ok');
                } catch (err) {
                    toast(err.message, 'err');
                } finally {
                    schedChatSubmit.disabled = false;
                }
            });
        }

        root.querySelectorAll('.gzm-tab-btn').forEach(btn => {
            btn.addEventListener('click', async () => {
                root.querySelectorAll('.gzm-tab-btn').forEach(b => b.classList.remove('is-active'));
                btn.classList.add('is-active');
                const tab = btn.getAttribute('data-tab');
                shell.style.display = tab === 'chats' ? '' : 'none';
                if ($('gzmBroadcastView')) $('gzmBroadcastView').style.display = tab === 'broadcast' ? '' : 'none';
                if ($('gzmMonitorView')) $('gzmMonitorView').style.display = tab === 'monitor' ? '' : 'none';
                if (tab === 'broadcast') loadBroadcastTab();
                if (tab === 'monitor' && !teachersLoaded) {
                    teachersLoaded = true;
                    try {
                        const d = await apiGet({ action: 'monitor_teachers' });
                        $('gzmMonTeacher').innerHTML = '<option value="">یک استاد انتخاب کنید…</option>' +
                            (d.teachers || []).map(t => '<option value="' + t.id + '">' + esc(t.full_name) + '</option>').join('');
                    } catch (err) { toast(err.message, 'err'); }
                }
            });
        });

        const monTeacher = $('gzmMonTeacher');
        if (monTeacher) {
            monTeacher.addEventListener('change', async () => {
                const tid = monTeacher.value;
                $('gzmMonMsgs').innerHTML = '<div class="gzm-empty-side">یک گفت‌وگو از لیست انتخاب کنید.</div>';
                if (!tid) {
                    $('gzmMonConvList').innerHTML = '<div class="gzm-empty-side">یک استاد را انتخاب کنید.</div>';
                    return;
                }
                try {
                    const d = await apiGet({ action: 'monitor_conversations', teacher_id: tid });
                    const list = d.conversations || [];
                    if (!list.length) {
                        $('gzmMonConvList').innerHTML = '<div class="gzm-empty-side">گفت‌وگویی برای این استاد ثبت نشده.</div>';
                        return;
                    }
                    $('gzmMonConvList').innerHTML = list.map(c => `
                        <button type="button" class="gzm-conv-item" data-mon-conv="${c.conversation_id}">
                            <div class="gzm-conv-body">
                                <div class="gzm-conv-name">${esc(c.label)}</div>
                                <div class="gzm-conv-preview">${esc(c.last_message || 'بدون پیام')}</div>
                            </div>
                        </button>
                    `).join('');
                    $('gzmMonConvList').querySelectorAll('[data-mon-conv]').forEach(b => {
                        b.addEventListener('click', async () => {
                            const cid = b.getAttribute('data-mon-conv');
                            try {
                                const md = await apiGet({ action: 'monitor_messages', conversation_id: cid });
                                const msgs = md.messages || [];
                                if (!msgs.length) {
                                    $('gzmMonMsgs').innerHTML = '<div class="gzm-empty-side">پیامی در این گفت‌وگو نیست.</div>';
                                    return;
                                }
                                $('gzmMonMsgs').innerHTML = msgs.map(m => {
                                    let bodyHtml = '';
                                    if (m.is_deleted) {
                                        bodyHtml = '<em>پیام حذف شده</em>';
                                    } else {
                                        if (m.attachment_type === 'audio' && (m.media_url || m.attachment_path)) {
                                            bodyHtml += renderVoicePlayerHtml(m);
                                        } else if (m.attachment_type === 'image' && (m.media_url || m.attachment_path)) {
                                            const src = m.media_url || m.attachment_path;
                                            bodyHtml += '<img class="gzm-att-img" src="' + esc(src) + '" data-lightbox="' + esc(src) + '" alt="' + esc(m.attachment_name) + '">';
                                        } else if (m.media_url || m.attachment_path) {
                                            const src = m.media_url || m.attachment_path;
                                            bodyHtml += '<a class="gzm-att-file" href="' + esc(src) + '" download="' + esc(m.attachment_name) + '" target="_blank" rel="noopener">📎 <bdi dir="ltr">' + esc(m.attachment_name || 'فایل پیوست') + '</bdi></a>';
                                        }
                                        if (m.message) {
                                            bodyHtml += '<div>' + esc(m.message).replace(/\n/g, '<br>') + '</div>';
                                        }
                                    }
                                    return `
                                        <div class="gzm-bubble" style="border-radius:12px;">
                                            <div class="gzm-sender-line"><span>${esc(m.sender_name)}</span><span class="gzm-sender-role">${esc(m.sender_role_label)}</span></div>
                                            ${bodyHtml}
                                            <div class="gzm-msg-foot"><bdi dir="ltr">${esc(m.created_at)}</bdi></div>
                                        </div>
                                    `;
                                }).join('');
                                bindVoicePlayers($('gzmMonMsgs'));
                                if (!$('gzmMonMsgs').__lbBound) {
                                    $('gzmMonMsgs').__lbBound = true;
                                    $('gzmMonMsgs').addEventListener('click', ev => {
                                        const img = ev.target.closest('[data-lightbox]');
                                        if (img) {
                                            $('gzmLightboxImg').src = img.getAttribute('data-lightbox');
                                            openModal('gzmLightbox');
                                        }
                                    });
                                }
                            } catch (err) { toast(err.message, 'err'); }
                        });
                    });
                } catch (err) { toast(err.message, 'err'); }
            });
        }
    }

    // Phase 2-A: Web Push Subscription & Quiet Hours Controller
    let pushConfig = { supported: false, vapid_public: '', prefs: {}, device_count: 0 };
    let currentSubscription = null;

    function urlB64ToUint8Array(base64String) {
        const padding = '='.repeat((4 - base64String.length % 4) % 4);
        const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
        const rawData = atob(base64);
        const out = new Uint8Array(rawData.length);
        for (let i = 0; i < rawData.length; ++i) out[i] = rawData.charCodeAt(i);
        return out;
    }

    function arrayBufToB64Url(buf) {
        const bytes = new Uint8Array(buf);
        let str = '';
        for (let i = 0; i < bytes.byteLength; i++) str += String.fromCharCode(bytes[i]);
        return btoa(str).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    }

    function playNotifyChime() {
        if (typeof window.__gzmPlayChime === 'function') {
            window.__gzmPlayChime();
            return;
        }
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
                gain.gain.linearRampToValueAtTime(0.22, t0 + 0.02);
                gain.gain.exponentialRampToValueAtTime(0.001, t0 + 0.24);
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start(t0);
                osc.stop(t0 + 0.25);
            });
        } catch (e) {}
    }

    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.addEventListener('message', ev => {
            if (ev.data && ev.data.type === 'gzm_push_received') {
                playNotifyChime();
                if (typeof poll === 'function') poll();
            }
        });
    }

    async function ensureServiceWorkerReady() {
        if (!('serviceWorker' in navigator)) {
            throw new Error('مرورگر از Service Worker پشتیبانی نمی‌کند.');
        }
        let reg = await navigator.serviceWorker.getRegistration('./');
        if (!reg) {
            reg = await navigator.serviceWorker.register('sw.js', { scope: './' });
        }
        if (reg.active) return reg;
        await Promise.race([
            navigator.serviceWorker.ready,
            new Promise(resolve => setTimeout(resolve, 4000)),
        ]);
        return (await navigator.serviceWorker.getRegistration('./')) || reg;
    }

    function syncQuietHoursDim() {
        const grid = $('gzmQuietGrid');
        const chk = $('gzmQuietEnabled');
        if (grid && chk) {
            grid.classList.toggle('is-dimmed', !chk.checked);
        }
    }
    const quietChkEl = $('gzmQuietEnabled');
    if (quietChkEl) quietChkEl.addEventListener('change', syncQuietHoursDim);

    function setPushStatusBadge(kind) {
        const ico = $('gzmPushStatusIco');
        if (!ico) return;
        ico.classList.remove('is-ok', 'is-warn', 'is-err');
        if (kind) ico.classList.add(kind);
    }

    function isMobileOrPwaClient() {
        if (typeof window.__gzmIsMobileOrPwa === 'function') return window.__gzmIsMobileOrPwa();
        const ua = navigator.userAgent || '';
        const mobileUa = /iPad|iPhone|iPod|Android|Mobile/i.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        const standalone = (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) || window.navigator.standalone === true;
        return mobileUa || standalone;
    }

    function appendPushSubFields(fd, sub) {
        fd.append('endpoint', sub.endpoint);
        fd.append('p256dh', arrayBufToB64Url(sub.getKey('p256dh')));
        fd.append('auth', arrayBufToB64Url(sub.getKey('auth')));
        fd.append('is_pwa', isMobileOrPwaClient() ? '1' : '0');
        fd.append('viewing', (document.visibilityState === 'visible' && document.hasFocus()) ? '1' : '0');
    }

    const desktopBgToggle = $('gzmDesktopBgToggle');
    if (desktopBgToggle) {
        desktopBgToggle.addEventListener('change', async () => {
            desktopBgToggle.disabled = true;
            try {
                const fd = new FormData();
                fd.append('allow_bg', desktopBgToggle.checked ? '1' : '0');
                const d = await apiPost('device_bg_toggle', fd);
                toast(d.message || 'تنظیمات ذخیره شد.', 'ok');
                loadDevicesList();
            } catch (err) {
                desktopBgToggle.checked = !desktopBgToggle.checked;
                toast(err.message, 'err');
            } finally {
                desktopBgToggle.disabled = false;
            }
        });
    }

    async function refreshPushState() {
        const dot = $('gzmPushDot');
        const statusText = $('gzmPushStatusText');
        const subText = $('gzmPushSubText');
        const toggleBtn = $('gzmPushToggleBtn');
        const testBtn = $('gzmPushTestBtn');
        const actionsRow = $('gzmPushActionsRow');
        const desktopBgRow = $('gzmDesktopBgRow');
        const iosGuide = $('gzmIosGuide');
        const iosSteps = $('gzmIosSteps');
        const promptBar = $('gzmPushPromptBar');
        const ua = navigator.userAgent || '';
        const isIOS = /iPad|iPhone|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        const isIOSChrome = isIOS && /CriOS/i.test(ua);
        const isStandalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
        const isDesktop = !isMobileOrPwaClient();

        try {
            pushConfig = await apiGet({ action: 'push_config' });
            if (pushConfig.prefs) {
                $('gzmQuietEnabled').checked = !!pushConfig.prefs.quiet_enabled;
                $('gzmQuietStart').value = pushConfig.prefs.quiet_start || '22:00';
                $('gzmQuietEnd').value = pushConfig.prefs.quiet_end || '07:00';
                syncQuietHoursDim();
            }
            if (desktopBgToggle) desktopBgToggle.checked = !!pushConfig.allow_bg;
        } catch (e) {}

        if (!('serviceWorker' in navigator) || !('PushManager' in window) || typeof Notification === 'undefined') {
            if (dot) dot.classList.remove('is-on');
            if (promptBar) promptBar.style.display = 'none';
            if (desktopBgRow) desktopBgRow.style.display = 'none';
            if (isIOS && !isStandalone) {
                setPushStatusBadge('is-warn');
                if (statusText) statusText.textContent = 'برای اعلان در آیفون، پنل را به صفحه اصلی اضافه کنید';
                if (subText) subText.textContent = isIOSChrome
                    ? 'در مرورگر Chrome آیفون، اعلان‌ها فقط پس از نصب پنل روی صفحه اصلی (Home Screen) فعال می‌شوند.'
                    : 'در آیفون، اعلان‌ها فقط زمانی فعال می‌شوند که پنل را روی صفحه اصلی (Home Screen) نصب کنید.';
                if (actionsRow) actionsRow.style.display = 'none';
                if (iosGuide) iosGuide.style.display = 'flex';
                if (iosSteps) {
                    const step1 = isIOSChrome
                        ? 'دکمه <strong>اشتراک‌گذاری (↑)</strong> را در نوار بالای Chrome (کنار آدرس سایت) بزنید.'
                        : 'دکمه <strong>اشتراک‌گذاری (Share)</strong> را در نوار پایین Safari بزنید.';
                    iosSteps.innerHTML =
                        '<li><span class="gzm-ios-num">۱</span><span>' + step1 + '</span></li>' +
                        '<li><span class="gzm-ios-num">۲</span><span>گزینه <strong>Add to Home Screen</strong> (افزودن به صفحه اصلی) و سپس <strong>Add</strong> را بزنید.</span></li>' +
                        '<li><span class="gzm-ios-num">۳</span><span>پنل را از <strong>آیکون روی صفحه اصلی آیفون</strong> باز کنید و دکمه فعال‌سازی اعلان را بزنید.</span></li>';
                }
            } else {
                setPushStatusBadge('is-err');
                if (actionsRow) actionsRow.style.display = '';
                if (iosGuide) iosGuide.style.display = 'none';
                if (testBtn) testBtn.disabled = true;
                if (toggleBtn) toggleBtn.disabled = true;
                if (statusText) statusText.textContent = 'مرورگر شما از Web Push پشتیبانی نمی‌کند';
                if (subText) subText.textContent = 'لطفاً از Chrome، Edge یا Safari به‌روز استفاده کنید.';
            }
            return;
        }

        if (actionsRow) actionsRow.style.display = '';
        if (iosGuide) iosGuide.style.display = 'none';

        try {
            const reg = await ensureServiceWorkerReady();
            currentSubscription = await reg.pushManager.getSubscription();
            const manualOff = localStorage.getItem('gzm_push_manual_off') === '1';

            // Auto-resubscribe silently if browser permission is already granted & user didn't manually turn it off
            if (!currentSubscription && Notification.permission === 'granted' && !manualOff && pushConfig.vapid_public) {
                try {
                    currentSubscription = await reg.pushManager.subscribe({
                        userVisibleOnly: true,
                        applicationServerKey: urlB64ToUint8Array(pushConfig.vapid_public),
                    });
                } catch (e) {}
            }

            // Always sync browser subscription to current logged-in account (only if not manually disabled)
            if (currentSubscription && !manualOff) {
                try {
                    const fd = new FormData();
                    appendPushSubFields(fd, currentSubscription);
                    await apiPost('push_subscribe', fd);
                    if (Number(pushConfig.device_count || 0) === 0) pushConfig.device_count = 1;
                } catch (e) {}
            } else if (currentSubscription && manualOff) {
                try { await currentSubscription.unsubscribe(); } catch (e) {}
                currentSubscription = null;
            }
            if (currentSubscription) {
                setPushStatusBadge('is-ok');
                if (dot) dot.classList.add('is-on');
                if (promptBar) promptBar.style.display = 'none';
                if (testBtn) testBtn.disabled = false;
                if (desktopBgRow) desktopBgRow.style.display = isDesktop ? '' : 'none';
                if (statusText) statusText.textContent = 'اعلان Push روی این دستگاه فعال است';
                if (subText) subText.textContent = isDesktop
                    ? 'روی کامپیوتر، تا زمانی که تب پنل باز باشد اعلان‌ها نمایش داده می‌شوند (با بستن تب قطع می‌شوند).'
                    : ('تعداد دستگاه‌های متصل به حساب شما: ' + Number(pushConfig.device_count || 0));
                if (toggleBtn) { toggleBtn.disabled = false; toggleBtn.textContent = 'غیرفعال‌سازی اعلان این دستگاه'; }
            } else {
                setPushStatusBadge(Notification.permission === 'denied' ? 'is-err' : '');
                if (dot) dot.classList.remove('is-on');
                if (testBtn) testBtn.disabled = true;
                if (desktopBgRow) desktopBgRow.style.display = 'none';
                const dismissed = sessionStorage.getItem('gzm_push_bar_dismissed') === '1';
                if (promptBar) {
                    promptBar.style.display = (Notification.permission !== 'denied' && !dismissed) ? 'flex' : 'none';
                }
                if (statusText) statusText.textContent = Notification.permission === 'denied' ? 'دسترسی اعلان در مرورگر مسدود شده است' : 'اعلان روی این دستگاه هنوز فعال نیست';
                if (subText) subText.textContent = Notification.permission === 'denied'
                    ? 'از تنظیمات کنار آدرس سایت (Notifications) دسترسی را روی Allow بگذارید، سپس صفحه را رفرش کنید.'
                    : 'با فعال‌سازی اعلان، پیام‌های جدید و اطلاعیه‌ها به‌صورت لحظه‌ای نمایش داده می‌شوند.';
                if (toggleBtn) { toggleBtn.disabled = Notification.permission === 'denied'; toggleBtn.textContent = 'فعال‌سازی اعلان روی این دستگاه'; }
            }
        } catch (e) {
            setPushStatusBadge('is-err');
            if (statusText) statusText.textContent = 'خطا در آماده‌سازی Service Worker';
            if (subText) subText.textContent = e && e.message ? e.message : '';
        }
    }

    async function enableOrDisablePush(triggerBtn) {
        if (typeof Notification === 'undefined') {
            toast('مرورگر شما از اعلان پشتیبانی نمی‌کند.', 'err');
            return;
        }
        // IMPORTANT: Request permission synchronously inside click gesture BEFORE any await!
        let permPromise = null;
        if (!currentSubscription && Notification.permission !== 'granted') {
            if (Notification.permission === 'denied') {
                toast('دسترسی اعلان مسدود است؛ از تنظیمات کنار آدرس سایت (Notifications) آن را Allow کنید.', 'err');
                return;
            }
            permPromise = Notification.requestPermission();
        }

        if (triggerBtn) triggerBtn.disabled = true;
        try {
            if (permPromise) {
                const perm = await permPromise;
                if (perm !== 'granted') {
                    toast('اجازه نمایش اعلان داده نشد.', 'err');
                    await refreshPushState();
                    return;
                }
            }

            const reg = await ensureServiceWorkerReady();
            currentSubscription = await reg.pushManager.getSubscription();

            if (currentSubscription && triggerBtn === $('gzmPushToggleBtn')) {
                const ep = currentSubscription.endpoint;
                await currentSubscription.unsubscribe();
                const fd = new FormData();
                fd.append('endpoint', ep);
                await apiPost('push_unsubscribe', fd);
                currentSubscription = null;
                localStorage.setItem('gzm_push_manual_off', '1');
                toast('اعلان روی این دستگاه غیرفعال شد.', 'ok');
            } else if (!currentSubscription) {
                localStorage.removeItem('gzm_push_manual_off');
                if (!pushConfig.vapid_public) {
                    pushConfig = await apiGet({ action: 'push_config' });
                }
                if (!pushConfig.vapid_public) {
                    throw new Error('کلید VAPID سرور آماده نشد. لطفاً به پشتیبانی اطلاع دهید.');
                }
                const sub = await reg.pushManager.subscribe({
                    userVisibleOnly: true,
                    applicationServerKey: urlB64ToUint8Array(pushConfig.vapid_public),
                });
                const fd = new FormData();
                appendPushSubFields(fd, sub);
                await apiPost('push_subscribe', fd);
                currentSubscription = sub;
                toast('اعلان Push با موفقیت فعال شد! می‌توانید تست بزنید.', 'ok');
                loadDevicesList();
            }
        } catch (err) {
            toast((err && err.message) || 'خطا در تنظیم اعلان', 'err');
        } finally {
            await refreshPushState();
            if (triggerBtn) triggerBtn.disabled = false;
        }
    }

    async function loadDevicesList() {
        const box = $('gzmDeviceList');
        if (!box) return;
        box.innerHTML = '<div class="gzm-empty-side" style="padding:10px;">در حال بارگذاری…</div>';
        try {
            const d = await apiGet({ action: 'device_list' });
            const items = d.devices || [];
            if (!items.length) {
                box.innerHTML = '<div class="gzm-empty-side" style="padding:10px;">هنوز دستگاه فعالی ثبت نشده است.</div>';
                return;
            }
            box.innerHTML = items.map(it => `
                <div class="gzm-device-row">
                    <div class="gzm-device-info">
                        <div class="gzm-device-name" style="flex-wrap:wrap;">
                            <bdi dir="ltr">${esc(it.label)}</bdi>
                            ${it.is_current ? '<span class="gzm-dev-cur">این دستگاه</span>' : ''}
                            ${it.status_label ? '<span class="gzm-dev-st is-' + esc(it.status_code || 'closed') + '">' + esc(it.status_label) + '</span>' : ''}
                        </div>
                        <div class="gzm-device-time">آخرین فعالیت: <bdi dir="ltr">${esc(it.last_active)}</bdi></div>
                    </div>
                    <button type="button" class="gzm-btn gzm-btn-danger gzm-btn-xs js-dev-revoke" data-id="${it.id}" data-is-cur="${it.is_current ? '1' : '0'}">${it.is_current ? 'قطع اعلان' : 'پایان نشست'}</button>
                </div>
            `).join('');
            box.querySelectorAll('.js-dev-revoke').forEach(btn => {
                btn.addEventListener('click', async () => {
                    btn.disabled = true;
                    const isCur = btn.getAttribute('data-is-cur') === '1';
                    try {
                        if (isCur) {
                            localStorage.setItem('gzm_push_manual_off', '1');
                            if (currentSubscription) {
                                await currentSubscription.unsubscribe().catch(() => {});
                                currentSubscription = null;
                            }
                        }
                        const fd = new FormData();
                        fd.append('device_id', btn.getAttribute('data-id'));
                        const res = await apiPost('device_revoke', fd);
                        if (res.is_current) {
                            localStorage.setItem('gzm_push_manual_off', '1');
                            if (currentSubscription) {
                                await currentSubscription.unsubscribe().catch(() => {});
                                currentSubscription = null;
                            }
                        }
                        toast(res.message || 'نشست پایان یافت.', 'ok');
                        await loadDevicesList();
                        await refreshPushState();
                    } catch (err) {
                        toast(err.message, 'err');
                        btn.disabled = false;
                    }
                });
            });
        } catch (err) {
            box.innerHTML = '<div class="gzm-empty-side" style="padding:10px;">' + esc(err.message) + '</div>';
        }
    }

    const devicesRefreshBtn = $('gzmDevicesRefreshBtn');
    if (devicesRefreshBtn) devicesRefreshBtn.addEventListener('click', loadDevicesList);

    const pushBtn = $('gzmPushBtn');
    if (pushBtn) {
        pushBtn.addEventListener('click', () => {
            openModal('gzmPushModal');
            refreshPushState();
            loadDevicesList();
        });
    }

    const pushToggleBtn = $('gzmPushToggleBtn');
    if (pushToggleBtn) {
        pushToggleBtn.addEventListener('click', () => enableOrDisablePush(pushToggleBtn));
    }
    const quickEnableBtn = $('gzmQuickEnablePushBtn');
    if (quickEnableBtn) {
        quickEnableBtn.addEventListener('click', () => enableOrDisablePush(quickEnableBtn));
    }
    const dismissBarBtn = $('gzmDismissPushBarBtn');
    if (dismissBarBtn) {
        dismissBarBtn.addEventListener('click', () => {
            sessionStorage.setItem('gzm_push_bar_dismissed', '1');
            if ($('gzmPushPromptBar')) $('gzmPushPromptBar').style.display = 'none';
        });
    }

    const pushTestBtn = $('gzmPushTestBtn');
    if (pushTestBtn) {
        pushTestBtn.addEventListener('click', async () => {
            pushTestBtn.disabled = true;
            try {
                // Ensure current browser subscription is synced to current user before testing
                if (currentSubscription) {
                    const sfd = new FormData();
                    appendPushSubFields(sfd, currentSubscription);
                    await apiPost('push_subscribe', sfd);
                }
                const d = await apiPost('push_test', new FormData());
                playNotifyChime();
                toast(d.message || 'اعلان تستی ارسال شد.', 'ok');
            } catch (err) {
                toast(err.message, 'err');
            } finally {
                pushTestBtn.disabled = false;
            }
        });
    }

    const savePrefsBtn = $('gzmSavePushPrefsBtn');
    if (savePrefsBtn) {
        savePrefsBtn.addEventListener('click', async () => {
            savePrefsBtn.disabled = true;
            try {
                const fd = new FormData();
                fd.append('push_enabled', '1');
                fd.append('quiet_enabled', $('gzmQuietEnabled').checked ? '1' : '0');
                fd.append('quiet_start', $('gzmQuietStart').value || '22:00');
                fd.append('quiet_end', $('gzmQuietEnd').value || '07:00');
                const d = await apiPost('push_prefs', fd);
                toast(d.message || 'ذخیره شد.', 'ok');
                closeModal('gzmPushModal');
            } catch (err) {
                toast(err.message, 'err');
            } finally {
                savePrefsBtn.disabled = false;
            }
        });
    }

    // Phase 2-B: Voice Message Recorder (All 3 Roles, Safari mp4 + Chrome/Firefox webm)
    const micBtn = $('gzmMicBtn');
    const recBar = $('gzmRecBar');
    const recTimerEl = $('gzmRecTimer');
    const recCancelBtn = $('gzmRecCancelBtn');
    const recSendBtn = $('gzmRecSendBtn');
    let mediaRec = null;
    let recStream = null;
    let recChunks = [];
    let recInterval = null;
    let recStartTs = 0;
    let recCancelled = false;

    function stopRecTracks() {
        if (recInterval) { clearInterval(recInterval); recInterval = null; }
        if (recStream) {
            recStream.getTracks().forEach(t => t.stop());
            recStream = null;
        }
        mediaRec = null;
        if (recBar) recBar.style.display = 'none';
        if (micBtn) micBtn.classList.remove('is-recording');
    }

    function pickAudioMime() {
        if (typeof MediaRecorder === 'undefined') return '';
        const candidates = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg;codecs=opus'];
        for (let i = 0; i < candidates.length; i++) {
            if (MediaRecorder.isTypeSupported && MediaRecorder.isTypeSupported(candidates[i])) return candidates[i];
        }
        return '';
    }

    if (micBtn && recBar) {
        micBtn.addEventListener('click', async () => {
            if (!state.activeId) { toast('ابتدا یک گفت‌وگو را باز کنید.', 'err'); return; }
            if (mediaRec && mediaRec.state === 'recording') {
                recCancelled = false;
                mediaRec.stop();
                return;
            }
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || typeof MediaRecorder === 'undefined') {
                toast('مرورگر شما از ضبط ویس پشتیبانی نمی‌کند.', 'err');
                return;
            }
            try {
                recStream = await navigator.mediaDevices.getUserMedia({ audio: true });
                const mime = pickAudioMime();
                mediaRec = mime ? new MediaRecorder(recStream, { mimeType: mime }) : new MediaRecorder(recStream);
                recChunks = [];
                recCancelled = false;
                recStartTs = Date.now();
                recTimerEl.textContent = '00:00';
                recBar.style.display = 'flex';
                micBtn.classList.add('is-recording');

                recInterval = setInterval(() => {
                    const sec = Math.floor((Date.now() - recStartTs) / 1000);
                    const mm = String(Math.floor(sec / 60)).padStart(2, '0');
                    const ss = String(sec % 60).padStart(2, '0');
                    recTimerEl.textContent = mm + ':' + ss;
                    if (sec >= 180 && mediaRec && mediaRec.state === 'recording') {
                        mediaRec.stop();
                    }
                }, 400);

                mediaRec.ondataavailable = e => {
                    if (e.data && e.data.size > 0) recChunks.push(e.data);
                };

                mediaRec.onstop = async () => {
                    const wasCancelled = recCancelled;
                    const actualMime = (mediaRec && mediaRec.mimeType) || mime || 'audio/webm';
                    stopRecTracks();
                    if (wasCancelled || !recChunks.length) return;

                    const blob = new Blob(recChunks, { type: actualMime });
                    if (blob.size < 400) { toast('ویس خیلی کوتاه بود.', 'err'); return; }

                    const elapsedSec = Math.max(1, Math.round((Date.now() - recStartTs) / 1000));
                    const durHint = fmtAudioTime(elapsedSec);
                    const captionText = inputEl.value.trim();
                    // Snapshot target conversation and reply BEFORE clearing UI state!
                    const targetConvId = state.activeId;
                    const targetReplyId = state.replyTo ? state.replyTo.id : 0;
                    if (!targetConvId) return;

                    // Instant optimistic "Sending voice..." bubble
                    const tempId = -Date.now();
                    const nowD = new Date();
                    const hm = String(nowD.getHours()).padStart(2, '0') + ':' + String(nowD.getMinutes()).padStart(2, '0');
                    const tempMsg = {
                        id: tempId,
                        is_mine: true,
                        is_sending: true,
                        attachment_type: 'audio',
                        attachment_path: '',
                        duration_sec: elapsedSec,
                        duration_hint: durHint,
                        reply: state.replyTo ? {
                            id: state.replyTo.id,
                            sender_name: state.replyTo.sender_name,
                            text: state.replyTo.message || state.replyTo.attachment_name || 'فایل پیوست',
                        } : null,
                        message: captionText,
                        time_hm: hm,
                    };
                    state.messages.push(tempMsg);
                    inputEl.value = '';
                    inputEl.style.height = 'auto';
                    clearReplyOrEdit();
                    appendMessageNodes([tempMsg], true);

                    // Encode to universal mono 48kbps MP3 via local lamejs (plays natively on iPhone/Safari/Android/Desktop with exact duration)
                    let uploadFile = null;
                    try {
                        if (window.lamejs && window.lamejs.Mp3Encoder) {
                            const Ctx = window.AudioContext || window.webkitAudioContext;
                            const actx = new Ctx();
                            const arrBuf = await blob.arrayBuffer();
                            const audioBuf = await actx.decodeAudioData(arrBuf);
                            const sr = audioBuf.sampleRate;
                            const ch0 = audioBuf.getChannelData(0);
                            const samples = new Int16Array(ch0.length);
                            for (let i = 0; i < ch0.length; i++) {
                                const s = Math.max(-1, Math.min(1, ch0[i]));
                                samples[i] = s < 0 ? s * 0x8000 : s * 0x7FFF;
                            }
                            const enc = new window.lamejs.Mp3Encoder(1, sr, 48);
                            const mp3Chunks = [];
                            const block = 1152;
                            for (let i = 0; i < samples.length; i += block) {
                                const part = samples.subarray(i, i + block);
                                const buf = enc.encodeBuffer(part);
                                if (buf.length > 0) mp3Chunks.push(buf);
                            }
                            const endBuf = enc.flush();
                            if (endBuf.length > 0) mp3Chunks.push(endBuf);
                            try { actx.close(); } catch (e) {}
                            const mp3Blob = new Blob(mp3Chunks, { type: 'audio/mpeg' });
                            if (mp3Blob.size > 200) {
                                uploadFile = new File([mp3Blob], 'voice-' + Date.now() + '.mp3', { type: 'audio/mpeg' });
                            }
                        }
                    } catch (encErr) {
                        // Graceful fallback to native recorded blob if decoding/encoding fails
                    }
                    if (!uploadFile) {
                        const ext = actualMime.indexOf('mp4') !== -1 ? 'mp4' : (actualMime.indexOf('ogg') !== -1 ? 'ogg' : 'webm');
                        uploadFile = new File([blob], 'voice-' + Date.now() + '.' + ext, { type: actualMime });
                    }

                    const fd = new FormData();
                    fd.append('conversation_id', String(targetConvId));
                    fd.append('message', captionText);
                    fd.append('duration_sec', String(elapsedSec));
                    if (targetReplyId > 0) fd.append('reply_to_id', String(targetReplyId));
                    fd.append('attachment', uploadFile);

                    try {
                        const d = await apiPost('send_message', fd);
                        const saved = d.message || d.message_item || null;
                        if (d.conversations) { state.conversations = d.conversations; renderConversations(); }
                        if (state.activeId !== targetConvId) return;
                        const idx = state.messages.findIndex(x => x.id === tempId);
                        if (saved) {
                            if (!saved.duration_hint) saved.duration_hint = durHint;
                            // Avoid duplicate if poll already inserted saved.id
                            const dupIdx = state.messages.findIndex(x => x.id === saved.id);
                            if (dupIdx !== -1 && idx !== -1) {
                                state.messages.splice(idx, 1);
                                const tempEl = messagesEl.querySelector('.gzm-msg-row[data-msg-id="' + tempId + '"]');
                                if (tempEl) tempEl.remove();
                            } else if (idx !== -1) {
                                state.messages[idx] = saved;
                                const tempEl = messagesEl.querySelector('.gzm-msg-row[data-msg-id="' + tempId + '"]');
                                if (tempEl) {
                                    const tmp = document.createElement('div');
                                    tmp.innerHTML = renderMessageItem(saved);
                                    if (tmp.firstElementChild) {
                                        tempEl.replaceWith(tmp.firstElementChild);
                                        bindVoicePlayers(messagesEl);
                                    }
                                }
                            } else if (dupIdx === -1) {
                                state.messages.push(saved);
                                appendMessageNodes([saved], true);
                            }
                            state.lastMsgId = Math.max(state.lastMsgId, saved.id);
                        } else if (idx !== -1) {
                            state.messages.splice(idx, 1);
                            const tempEl = messagesEl.querySelector('.gzm-msg-row[data-msg-id="' + tempId + '"]');
                            if (tempEl) tempEl.remove();
                            poll();
                        }
                    } catch (err) {
                        if (state.activeId === targetConvId) {
                            const idx = state.messages.findIndex(x => x.id === tempId);
                            if (idx !== -1) state.messages.splice(idx, 1);
                            const tempEl = messagesEl.querySelector('.gzm-msg-row[data-msg-id="' + tempId + '"]');
                            if (tempEl) tempEl.remove();
                        }
                        toast(err.message || 'خطا در ارسال ویس', 'err');
                    }
                };

                mediaRec.start(250);
            } catch (err) {
                stopRecTracks();
                toast('دسترسی میکروفن داده نشد یا میکروفن در دسترس نیست.', 'err');
            }
        });

        recCancelBtn.addEventListener('click', () => {
            recCancelled = true;
            if (mediaRec && mediaRec.state === 'recording') {
                mediaRec.stop();
            } else {
                stopRecTracks();
            }
        });

        recSendBtn.addEventListener('click', () => {
            recCancelled = false;
            if (mediaRec && mediaRec.state === 'recording') {
                mediaRec.stop();
            }
        });
    }

    // Bootstrap + Smart Polling (4s, pauses when tab hidden)
    async function bootstrap(isRefresh) {
        try {
            const d = await apiGet({ action: 'bootstrap' });
            state.conversations = d.conversations || [];
            if (d.server_now) state.serverNow = d.server_now;
            updateTotalUnread(d.total_unread || 0);
            renderPendingBroadcasts(d.pending_broadcasts || []);
            renderConversations();
            if (!isRefresh) refreshPushState();

            if (isRefresh) {
                if (state.activeId) poll();
                return;
            }

            // Support ?conv=X, ?conv_id=X, ?user_id=X, or ?class_id=X deep links
            const urlParams = new URLSearchParams(window.location.search);
            const openConvId = Number(urlParams.get('conv_id') || urlParams.get('conv') || 0);
            const openUserId = Number(urlParams.get('user_id') || 0);
            const openClassId = Number(urlParams.get('class_id') || 0);
            if (openConvId > 0) {
                openConversation(openConvId);
            } else if (openClassId > 0) {
                const grp = await apiGet({ action: 'open_class_group', class_id: openClassId });
                if (grp.conversations) state.conversations = grp.conversations;
                if (grp.conversation_id) openConversation(grp.conversation_id);
            } else if (openUserId > 0) {
                const fd = new FormData();
                fd.append('target_id', String(openUserId));
                const dm = await apiPost('start_dm', fd);
                if (dm.conversations) state.conversations = dm.conversations;
                openConversation(dm.conversation_id);
            }
        } catch (err) {
            if (!state.conversations.length) {
                convListEl.innerHTML =
                    '<div class="gzm-empty-side" style="display:flex;flex-direction:column;align-items:center;gap:10px;">' +
                        '<span>' + esc(err.message || 'خطا در دریافت گفت‌وگوها') + '</span>' +
                        '<button type="button" class="gzm-btn gzm-btn-ghost gzm-btn-xs" id="gzmRetryBootBtn">تلاش مجدد</button>' +
                    '</div>';
                const rb = $('gzmRetryBootBtn');
                if (rb) rb.addEventListener('click', () => bootstrap(false));
            }
        }
    }

    let pollDelayMs = 6000;
    function scheduleNextPoll(delay) {
        if (state.pollTimer) clearTimeout(state.pollTimer);
        state.pollTimer = setTimeout(poll, typeof delay === 'number' ? delay : pollDelayMs);
    }

    async function poll() {
        if (document.visibilityState === 'hidden' || state.pollInFlight) {
            scheduleNextPoll(pollDelayMs);
            return;
        }
        state.pollInFlight = true;
        const pollConvId = isChatVisibleOnScreen() ? state.activeId : 0;
        const pollAfterId = pollConvId ? (state.lastMsgId || 0) : 0;
        const viewingNow = (document.visibilityState === 'visible' && document.hasFocus()) ? '1' : '0';
        try {
            const d = await apiGet({
                action: 'poll',
                conversation_id: pollConvId,
                after_id: pollAfterId,
                mark_read: pollConvId ? '1' : '0',
                viewing: viewingNow,
                since_ts: state.serverNow || '',
            });
            pollDelayMs = 6000;
            if (d.server_now) state.serverNow = d.server_now;
            const prevTotal = Number(totalUnreadEl && totalUnreadEl.style.display !== 'none' ? totalUnreadEl.textContent : 0) || 0;
            if (d.conversations) {
                state.conversations = d.conversations;
                renderConversations();
            }
            if (d.pending_broadcasts) {
                renderPendingBroadcasts(d.pending_broadcasts);
            }
            const nextTotal = Number(d.total_unread || 0);
            if (nextTotal > prevTotal) {
                playNotifyChime();
                toast('پیام جدید دریافت شد!', 'ok');
            }
            updateTotalUnread(nextTotal);

            // Only apply message stream updates if user is STILL viewing the exact same conversation
            if (pollConvId > 0 && state.activeId === pollConvId && isChatVisibleOnScreen()) {
                const nearBottom = (messagesEl.scrollHeight - messagesEl.scrollTop - messagesEl.clientHeight) < 120;

                // 1. Live read-receipt sync (✓ -> ✓✓) surgically in-place (never touches voice player DOM)
                const otherRead = Number(d.other_max_read || 0);
                if (otherRead > 0) {
                    state.messages.forEach(m => {
                        if (m.is_mine && !m.is_seen && m.id > 0 && m.id <= otherRead) {
                            m.is_seen = true;
                            const seenEl = messagesEl.querySelector('.gzm-msg-row[data-msg-id="' + m.id + '"] .gzm-seen');
                            if (seenEl) {
                                seenEl.classList.add('is-seen');
                                seenEl.textContent = '✓✓';
                            }
                        }
                    });
                }

                // 2. Live edit/delete sync surgically in-place
                if (Array.isArray(d.mutated) && d.mutated.length) {
                    d.mutated.forEach(mut => {
                        const target = state.messages.find(x => x.id === mut.id);
                        if (!target) return;
                        if (mut.is_deleted && !target.is_deleted) {
                            target.is_deleted = true;
                            target.message = '';
                            target.attachment_path = '';
                            target.media_url = '';
                            patchMessageNode(target);
                        } else if (!mut.is_deleted && (target.message !== mut.message || (!target.is_edited && mut.is_edited))) {
                            target.message = mut.message;
                            target.is_edited = !!mut.is_edited;
                            patchMessageNode(target);
                        }
                    });
                }

                // 3. Append ONLY brand new messages (preserves playing voice bubbles untouched!)
                if (Array.isArray(d.messages) && d.messages.length) {
                    const existingIds = new Set(state.messages.map(m => m.id));
                    const fresh = [];
                    let hasIncomingFromOther = false;
                    d.messages.forEach(m => {
                        if (!existingIds.has(m.id)) {
                            state.messages.push(m);
                            fresh.push(m);
                            if (!m.is_mine) hasIncomingFromOther = true;
                            if (m.id > state.lastMsgId) state.lastMsgId = m.id;
                        }
                    });
                    if (fresh.length) {
                        appendMessageNodes(fresh, nearBottom);
                        if (hasIncomingFromOther) playNotifyChime();
                    }
                }
            }
        } catch (e) {
            if (e && e.isTempWaf) {
                pollDelayMs = Math.min(30000, Math.round(pollDelayMs * 1.8));
            }
        }
        finally {
            state.pollInFlight = false;
            scheduleNextPoll(pollDelayMs);
        }
    }

    bootstrap();
    scheduleNextPoll(6000);
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
            pollDelayMs = 6000;
            poll();
        }
    });
})();
