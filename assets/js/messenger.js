(function () {
    const root = document.getElementById('gzmRoot');
    if (!root) return;

    document.body.classList.add('gzm-page-active');
    if (window.visualViewport) {
        window.visualViewport.addEventListener('resize', () => {
            if (state.activeId && messagesEl) {
                messagesEl.scrollTop = messagesEl.scrollHeight;
            }
        });
    }

    const apiBase = root.getAttribute('data-api') || '../../includes/messages/message-api.php';
    const myRole = root.getAttribute('data-role') || 'student';

    const state = {
        conversations: [],
        activeId: 0,
        activeConv: null,
        messages: [],
        lastMsgId: 0,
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

    async function apiGet(params) {
        const qs = new URLSearchParams(params).toString();
        const r = await fetch(apiBase + '?' + qs, { credentials: 'same-origin' });
        const d = await r.json();
        if (!d || !d.success) throw new Error((d && d.message) || 'خطا در ارتباط با سرور');
        return d;
    }

    async function apiPost(action, formData) {
        formData.append('action', action);
        const r = await fetch(apiBase + '?action=' + encodeURIComponent(action), {
            method: 'POST',
            body: formData,
            credentials: 'same-origin',
        });
        const d = await r.json();
        if (!d || !d.success) throw new Error((d && d.message) || 'خطا در ثبت اطلاعات');
        return d;
    }

    function initials(name) {
        const parts = String(name || '؟').trim().split(/\s+/);
        return (parts[0] ? parts[0][0] : '؟') + (parts[1] ? parts[1][0] : '');
    }

    function avatarHtml(conv) {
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
            if (state.filter === 'groups' && c.type === 'private') return false;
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
            const unreadHtml = c.unread > 0 ? '<span class="gzm-unread-pill">' + c.unread + '</span>' : '';
            const previewHtml = c.last_message ? esc(c.last_message) : (subtitleHtml(c) || 'شروع گفت‌وگو…');
            return `
                <button type="button" class="gzm-conv-item${active}" data-conv-id="${c.id}">
                    ${avatarHtml(c)}
                    <div class="gzm-conv-body">
                        <div class="gzm-conv-top">
                            <div class="gzm-conv-name"><bdi dir="auto">${esc(c.title)}</bdi>${grpTag}${pinMark}${muteMark}</div>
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
        const meta = state.conversations.find(c => c.id === state.activeId);
        if (!meta) return;
        $('gzmChatTitle').textContent = meta.title;
        $('gzmChatSub').innerHTML = subtitleHtml(meta);
        const av = $('gzmChatAvatar');
        if (meta.type !== 'private') {
            av.className = 'gzm-avatar is-group';
            av.innerHTML = '<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>';
            $('gzmMembersBtn').style.display = '';
        } else {
            av.className = 'gzm-avatar';
            av.innerHTML = meta.avatar ? '<img src="' + esc(meta.avatar) + '" alt="">' : esc(initials(meta.title));
            $('gzmMembersBtn').style.display = 'none';
        }
        $('gzmPinBtn').classList.toggle('is-active', !!meta.is_pinned);
        $('gzmMuteBtn').classList.toggle('is-active', !!meta.is_muted);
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
        return `
            <div class="gzm-vp" data-audio-src="${esc(m.attachment_path)}" data-vp-id="${m.id}">
                <button type="button" class="gzm-vp-play js-vp-play" aria-label="پخش ویس">${VP_PLAY_SVG}</button>
                <div class="gzm-vp-body">
                    <div class="gzm-vp-wave js-vp-wave">${bars}</div>
                    <div class="gzm-vp-meta">
                        <span class="js-vp-time">${esc(m.duration_hint || '0:00')}</span>
                        <button type="button" class="gzm-vp-speed js-vp-speed" title="سرعت پخش">1x</button>
                    </div>
                </div>
            </div>`;
    }

    let activeVoiceAudio = null;
    let activeVoiceEl = null;

    function resetActiveVoice() {
        if (activeVoiceAudio) {
            try { activeVoiceAudio.pause(); } catch (e) {}
            activeVoiceAudio = null;
        }
        if (activeVoiceEl) {
            const btn = activeVoiceEl.querySelector('.js-vp-play');
            if (btn) btn.innerHTML = VP_PLAY_SVG;
            activeVoiceEl = null;
        }
    }

    function updateVoiceBars(vpEl, ratio) {
        const bars = vpEl.querySelectorAll('.gzm-vp-bar');
        const filled = Math.round(Math.max(0, Math.min(1, ratio)) * bars.length);
        bars.forEach((b, idx) => b.classList.toggle('is-played', idx < filled));
    }

    function bindVoicePlayers() {
        messagesEl.querySelectorAll('.gzm-vp[data-audio-src]').forEach(vpEl => {
            if (vpEl.__vpBound) return;
            vpEl.__vpBound = true;
            const src = vpEl.getAttribute('data-audio-src');
            const playBtn = vpEl.querySelector('.js-vp-play');
            const waveEl = vpEl.querySelector('.js-vp-wave');
            const timeEl = vpEl.querySelector('.js-vp-time');
            const speedBtn = vpEl.querySelector('.js-vp-speed');
            const speeds = [1, 1.5, 2];
            let speedIdx = 0;

            const audio = new Audio();
            audio.preload = 'metadata';
            audio.src = src;

            audio.addEventListener('loadedmetadata', () => {
                if (isFinite(audio.duration) && audio.duration > 0) {
                    timeEl.textContent = fmtAudioTime(audio.duration);
                }
            });

            audio.addEventListener('timeupdate', () => {
                const dur = (isFinite(audio.duration) && audio.duration > 0) ? audio.duration : 0;
                if (dur > 0) {
                    updateVoiceBars(vpEl, audio.currentTime / dur);
                    timeEl.textContent = fmtAudioTime(audio.currentTime) + ' / ' + fmtAudioTime(dur);
                } else {
                    timeEl.textContent = fmtAudioTime(audio.currentTime);
                }
            });

            audio.addEventListener('ended', () => {
                playBtn.innerHTML = VP_PLAY_SVG;
                updateVoiceBars(vpEl, 0);
                if (isFinite(audio.duration) && audio.duration > 0) {
                    timeEl.textContent = fmtAudioTime(audio.duration);
                }
                if (activeVoiceAudio === audio) { activeVoiceAudio = null; activeVoiceEl = null; }
            });

            playBtn.addEventListener('click', () => {
                if (audio.paused) {
                    if (activeVoiceAudio && activeVoiceAudio !== audio) resetActiveVoice();
                    activeVoiceAudio = audio;
                    activeVoiceEl = vpEl;
                    audio.playbackRate = speeds[speedIdx];
                    audio.play().then(() => {
                        playBtn.innerHTML = VP_PAUSE_SVG;
                    }).catch(() => {
                        toast('پخش فایل صوتی ممکن نشد.', 'err');
                    });
                } else {
                    audio.pause();
                    playBtn.innerHTML = VP_PLAY_SVG;
                }
            });

            waveEl.addEventListener('click', ev => {
                const rect = waveEl.getBoundingClientRect();
                const ratio = Math.max(0, Math.min(1, (ev.clientX - rect.left) / rect.width));
                if (isFinite(audio.duration) && audio.duration > 0) {
                    audio.currentTime = ratio * audio.duration;
                    updateVoiceBars(vpEl, ratio);
                }
            });

            speedBtn.addEventListener('click', () => {
                speedIdx = (speedIdx + 1) % speeds.length;
                audio.playbackRate = speeds[speedIdx];
                speedBtn.textContent = speeds[speedIdx] + 'x';
            });
        });
    }

    function renderMessageItem(m) {
        const isGroup = state.activeConv && state.activeConv.type !== 'private';
        const rowCls = ['gzm-msg-row'];
        if (m.is_mine) rowCls.push('is-mine');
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
            if (m.attachment_type === 'audio' && (m.attachment_path || m.is_sending)) {
                inner += renderVoicePlayerHtml(m);
            } else if (m.attachment_path) {
                if (m.attachment_type === 'image') {
                    inner += '<img class="gzm-att-img" src="' + esc(m.attachment_path) + '" data-lightbox="' + esc(m.attachment_path) + '" alt="' + esc(m.attachment_name) + '">';
                } else {
                    inner += '<a class="gzm-att-file" href="' + esc(m.attachment_path) + '" download="' + esc(m.attachment_name) + '" target="_blank" rel="noopener">📎 <bdi dir="ltr">' + esc(m.attachment_name || 'فایل پیوست') + '</bdi></a>';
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
        if (!m.is_deleted && !m.is_sending) {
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

    function renderMessages(scrollBottom) {
        if (!state.messages.length) {
            messagesEl.innerHTML = '<div class="gzm-empty-side">هنوز پیامی ثبت نشده است. اولین پیام را بفرستید!</div>';
            return;
        }
        resetActiveVoice();
        messagesEl.innerHTML = state.messages.map(renderMessageItem).join('');
        bindVoicePlayers();
        if (scrollBottom) {
            messagesEl.scrollTop = messagesEl.scrollHeight;
        }
    }

    async function openConversation(convId) {
        if (!convId) return;
        state.activeId = convId;
        state.lastMsgId = 0;
        clearReplyOrEdit();
        placeholderEl.style.display = 'none';
        chatViewEl.style.display = 'flex';
        shell.classList.add('is-chat-open');
        messagesEl.innerHTML = '<div class="gzm-empty-side">در حال بارگذاری پیام‌ها…</div>';
        renderConversations();
        updateChatHeader();

        try {
            const d = await apiGet({ action: 'get_messages', conversation_id: convId });
            state.activeConv = d.conversation;
            state.messages = d.messages || [];
            state.lastMsgId = state.messages.length ? state.messages[state.messages.length - 1].id : 0;
            const c = state.conversations.find(x => x.id === convId);
            if (c) c.unread = 0;
            renderConversations();
            updateChatHeader();
            renderMessages(true);
            inputEl.focus();
        } catch (err) {
            toast(err.message, 'err');
        }
    }

    function clearReplyOrEdit() {
        state.replyTo = null;
        state.editingId = 0;
        $('gzmReplyBar').style.display = 'none';
    }

    function clearAttachment() {
        state.pendingFile = null;
        fileInput.value = '';
        $('gzmAttachBar').style.display = 'none';
    }

    messagesEl.addEventListener('click', e => {
        const img = e.target.closest('[data-lightbox]');
        if (img) {
            $('gzmLightboxImg').src = img.getAttribute('data-lightbox');
            openModal('gzmLightbox');
            return;
        }
        const btn = e.target.closest('[data-act]');
        if (!btn) return;
        const act = btn.getAttribute('data-act');
        const mid = Number(btn.getAttribute('data-id'));
        const msg = state.messages.find(x => x.id === mid);
        if (!msg) return;

        if (act === 'reply') {
            state.editingId = 0;
            state.replyTo = msg;
            $('gzmReplyTitle').textContent = 'پاسخ به ' + msg.sender_name;
            $('gzmReplyText').textContent = msg.message || msg.attachment_name || 'فایل پیوست';
            $('gzmReplyBar').style.display = 'flex';
            inputEl.focus();
        } else if (act === 'edit') {
            state.replyTo = null;
            state.editingId = mid;
            $('gzmReplyTitle').textContent = 'ویرایش پیام';
            $('gzmReplyText').textContent = msg.message;
            $('gzmReplyBar').style.display = 'flex';
            inputEl.value = msg.message;
            inputEl.focus();
        } else if (act === 'delete') {
            state.deleteTargetId = mid;
            openModal('gzmDeleteModal');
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
    });

    async function handleSubmit(e) {
        if (e) e.preventDefault();
        if (state.sending || !state.activeId) return;
        const text = inputEl.value.trim();

        if (state.editingId) {
            if (!text) return;
            state.sending = true;
            try {
                const fd = new FormData();
                fd.append('message_id', String(state.editingId));
                fd.append('message', text);
                await apiPost('edit_message', fd);
                const m = state.messages.find(x => x.id === state.editingId);
                if (m) { m.message = text; m.is_edited = true; }
                inputEl.value = '';
                clearReplyOrEdit();
                renderMessages(false);
                toast('پیام ویرایش شد.', 'ok');
            } catch (err) {
                toast(err.message, 'err');
            } finally {
                state.sending = false;
            }
            return;
        }

        if (!text && !state.pendingFile) return;
        state.sending = true;
        $('gzmSendBtn').disabled = true;
        try {
            const fd = new FormData();
            fd.append('conversation_id', String(state.activeId));
            fd.append('message', text);
            if (state.replyTo) fd.append('reply_to_id', String(state.replyTo.id));
            if (state.pendingFile) fd.append('attachment', state.pendingFile);

            const d = await apiPost('send_message', fd);
            inputEl.value = '';
            inputEl.style.height = 'auto';
            clearReplyOrEdit();
            clearAttachment();
            if (d.message) {
                state.messages.push(d.message);
                state.lastMsgId = d.message.id;
            }
            if (d.conversations) state.conversations = d.conversations;
            renderMessages(true);
            renderConversations();
        } catch (err) {
            toast(err.message, 'err');
        } finally {
            state.sending = false;
            $('gzmSendBtn').disabled = false;
            inputEl.focus();
        }
    }

    $('gzmComposerForm').addEventListener('submit', handleSubmit);
    inputEl.addEventListener('keydown', e => {
        if (e.key === 'Enter' && !e.shiftKey) {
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
            if (m) { m.is_deleted = true; m.message = ''; m.attachment_path = ''; }
            closeModal('gzmDeleteModal');
            renderMessages(false);
            toast('پیام حذف شد.', 'ok');
        } catch (err) {
            toast(err.message, 'err');
        }
    });

    $('gzmBackBtn').addEventListener('click', () => {
        shell.classList.remove('is-chat-open');
    });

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
        if (!state.activeConv || state.activeConv.type === 'private') return;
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
            <button type="button" class="gzm-contact-item" data-dm-id="${c.id}">
                <div>
                    <strong style="display:block;font-size:.88rem;">${esc(c.full_name)}</strong>
                    ${c.username ? '<small style="color:#94a3b8;font-size:.74rem;"><bdi dir="ltr">' + esc(c.username) + '</bdi></small>' : ''}
                </div>
                <span class="gzm-tag-mini">${esc(c.role_label)}</span>
            </button>
        `).join('');
        $('gzmContactList').querySelectorAll('[data-dm-id]').forEach(btn => {
            btn.addEventListener('click', async () => {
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
                                $('gzmMonMsgs').innerHTML = msgs.map(m => `
                                    <div class="gzm-bubble" style="border-radius:12px;">
                                        <div class="gzm-sender-line"><span>${esc(m.sender_name)}</span><span class="gzm-sender-role">${esc(m.sender_role_label)}</span></div>
                                        <div>${m.is_deleted ? '<em>پیام حذف شده</em>' : esc(m.message || m.attachment_name || '')}</div>
                                        <div class="gzm-msg-foot"><bdi dir="ltr">${esc(m.created_at)}</bdi></div>
                                    </div>
                                `).join('');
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

    async function refreshPushState() {
        const dot = $('gzmPushDot');
        const statusText = $('gzmPushStatusText');
        const subText = $('gzmPushSubText');
        const toggleBtn = $('gzmPushToggleBtn');
        const testBtn = $('gzmPushTestBtn');
        const promptBar = $('gzmPushPromptBar');
        const isIOS = /iPad|iPhone|iPod/.test(navigator.userAgent);
        const isStandalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone;

        try {
            pushConfig = await apiGet({ action: 'push_config' });
            if (pushConfig.prefs) {
                $('gzmQuietEnabled').checked = !!pushConfig.prefs.quiet_enabled;
                $('gzmQuietStart').value = pushConfig.prefs.quiet_start || '22:00';
                $('gzmQuietEnd').value = pushConfig.prefs.quiet_end || '07:00';
            }
        } catch (e) {}

        if (!('serviceWorker' in navigator) || !('PushManager' in window) || typeof Notification === 'undefined') {
            if (dot) dot.classList.remove('is-on');
            if (promptBar) promptBar.style.display = 'none';
            if (testBtn) testBtn.disabled = true;
            if (statusText) statusText.textContent = isIOS && !isStandalone ? 'برای اعلان در آیفون، پنل را به صفحه اصلی اضافه کنید' : 'مرورگر شما از Web Push پشتیبانی نمی‌کند';
            if (subText) subText.textContent = isIOS && !isStandalone
                ? 'در Safari دکمه Share را بزنید و گزینه Add to Home Screen را انتخاب کنید؛ سپس از آیکون روی صفحه وارد شوید تا اعلان‌ها فعال شوند.'
                : 'لطفاً از Chrome، Edge یا Safari جدید استفاده کنید.';
            if (toggleBtn) toggleBtn.disabled = true;
            return;
        }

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

            // Always sync browser subscription to current logged-in account (handles account switches & multi-device)
            if (currentSubscription) {
                try {
                    const fd = new FormData();
                    fd.append('endpoint', currentSubscription.endpoint);
                    fd.append('p256dh', arrayBufToB64Url(currentSubscription.getKey('p256dh')));
                    fd.append('auth', arrayBufToB64Url(currentSubscription.getKey('auth')));
                    await apiPost('push_subscribe', fd);
                    if (Number(pushConfig.device_count || 0) === 0) pushConfig.device_count = 1;
                } catch (e) {}
            }
            if (currentSubscription) {
                if (dot) dot.classList.add('is-on');
                if (promptBar) promptBar.style.display = 'none';
                if (testBtn) testBtn.disabled = false;
                if (statusText) statusText.textContent = 'اعلان Push روی این دستگاه فعال است ✓';
                if (subText) subText.textContent = 'تعداد دستگاه‌های متصل به حساب شما: ' + Number(pushConfig.device_count || 0);
                if (toggleBtn) { toggleBtn.disabled = false; toggleBtn.textContent = 'غیرفعال‌سازی اعلان این دستگاه'; }
            } else {
                if (dot) dot.classList.remove('is-on');
                if (testBtn) testBtn.disabled = true;
                const dismissed = sessionStorage.getItem('gzm_push_bar_dismissed') === '1';
                if (promptBar) {
                    promptBar.style.display = (Notification.permission !== 'denied' && !dismissed) ? 'flex' : 'none';
                }
                if (statusText) statusText.textContent = Notification.permission === 'denied' ? 'دسترسی اعلان در مرورگر مسدود شده است' : 'اعلان روی این دستگاه هنوز فعال نیست';
                if (subText) subText.textContent = Notification.permission === 'denied'
                    ? 'روی آیکون قفل/تنظیمات کنار آدرس سایت کلیک کنید و Notifications را روی Allow بگذارید، سپس صفحه را رفرش کنید.'
                    : 'با فعال‌سازی اعلان، حتی وقتی پنل بسته است پیام‌های جدید و اطلاعیه‌ها روی گوشی/سیستم نمایش داده می‌شوند.';
                if (toggleBtn) { toggleBtn.disabled = Notification.permission === 'denied'; toggleBtn.textContent = 'فعال‌سازی اعلان روی این دستگاه'; }
            }
        } catch (e) {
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
                fd.append('endpoint', sub.endpoint);
                fd.append('p256dh', arrayBufToB64Url(sub.getKey('p256dh')));
                fd.append('auth', arrayBufToB64Url(sub.getKey('auth')));
                await apiPost('push_subscribe', fd);
                currentSubscription = sub;
                toast('اعلان Push با موفقیت فعال شد! می‌توانید تست بزنید.', 'ok');
            }
        } catch (err) {
            toast((err && err.message) || 'خطا در تنظیم اعلان', 'err');
        } finally {
            await refreshPushState();
            if (triggerBtn) triggerBtn.disabled = false;
        }
    }

    const pushBtn = $('gzmPushBtn');
    if (pushBtn) {
        pushBtn.addEventListener('click', () => {
            openModal('gzmPushModal');
            refreshPushState();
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
                    sfd.append('endpoint', currentSubscription.endpoint);
                    sfd.append('p256dh', arrayBufToB64Url(currentSubscription.getKey('p256dh')));
                    sfd.append('auth', arrayBufToB64Url(currentSubscription.getKey('auth')));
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
                    const ext = actualMime.indexOf('mp4') !== -1 ? 'mp4' : (actualMime.indexOf('ogg') !== -1 ? 'ogg' : 'webm');
                    const file = new File([blob], 'voice-' + Date.now() + '.' + ext, { type: actualMime });

                    const elapsedSec = Math.max(1, Math.round((Date.now() - recStartTs) / 1000));
                    const durHint = fmtAudioTime(elapsedSec);
                    const captionText = inputEl.value.trim();
                    const fd = new FormData();
                    fd.append('conversation_id', String(state.activeId));
                    fd.append('message', captionText);
                    if (state.replyTo) fd.append('reply_to_id', String(state.replyTo.id));
                    fd.append('attachment', file);

                    // Instant optimistic "Sending voice..." bubble
                    const tempId = -Date.now();
                    const nowD = new Date();
                    const hm = String(nowD.getHours()).padStart(2, '0') + ':' + String(nowD.getMinutes()).padStart(2, '0');
                    state.messages.push({
                        id: tempId,
                        is_mine: true,
                        is_sending: true,
                        attachment_type: 'audio',
                        attachment_path: '',
                        duration_hint: durHint,
                        message: captionText,
                        time_hm: hm,
                    });
                    inputEl.value = '';
                    clearReply();
                    renderMessages(true);

                    try {
                        const d = await apiPost('send_message', fd);
                        const saved = d.message || d.message_item || null;
                        const idx = state.messages.findIndex(x => x.id === tempId);
                        if (saved) {
                            saved.duration_hint = durHint;
                            if (idx !== -1) state.messages[idx] = saved; else state.messages.push(saved);
                            state.lastMsgId = Math.max(state.lastMsgId, saved.id);
                            if (d.conversations) { state.conversations = d.conversations; renderConversations(); }
                            renderMessages(true);
                        } else if (idx !== -1) {
                            state.messages.splice(idx, 1);
                            renderMessages(true);
                            poll();
                        }
                    } catch (err) {
                        const idx = state.messages.findIndex(x => x.id === tempId);
                        if (idx !== -1) state.messages.splice(idx, 1);
                        renderMessages(false);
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
    async function bootstrap() {
        try {
            const d = await apiGet({ action: 'bootstrap' });
            state.conversations = d.conversations || [];
            updateTotalUnread(d.total_unread || 0);
            renderPendingBroadcasts(d.pending_broadcasts || []);
            renderConversations();
            refreshPushState();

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
            convListEl.innerHTML = '<div class="gzm-empty-side">' + esc(err.message) + '</div>';
        }
    }

    async function poll() {
        if (document.visibilityState === 'hidden') return;
        try {
            const d = await apiGet({
                action: 'poll',
                conversation_id: state.activeId || 0,
                after_id: state.lastMsgId || 0,
            });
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
            if (state.activeId) {
                const nearBottom = (messagesEl.scrollHeight - messagesEl.scrollTop - messagesEl.clientHeight) < 120;
                let changed = false;

                // Live read-receipt sync (✓ -> ✓✓)
                const otherRead = Number(d.other_max_read || 0);
                if (otherRead > 0) {
                    state.messages.forEach(m => {
                        if (m.is_mine && !m.is_seen && m.id <= otherRead) {
                            m.is_seen = true;
                            changed = true;
                        }
                    });
                }

                // Live edit/delete sync
                if (Array.isArray(d.mutated) && d.mutated.length) {
                    d.mutated.forEach(mut => {
                        const target = state.messages.find(x => x.id === mut.id);
                        if (!target) return;
                        if (mut.is_deleted && !target.is_deleted) {
                            target.is_deleted = true;
                            target.message = '';
                            target.attachment_path = '';
                            changed = true;
                        } else if (!mut.is_deleted && (target.message !== mut.message || (!target.is_edited && mut.is_edited))) {
                            target.message = mut.message;
                            target.is_edited = !!mut.is_edited;
                            changed = true;
                        }
                    });
                }

                // Append new messages
                let added = false;
                if (Array.isArray(d.messages) && d.messages.length) {
                    const existingIds = new Set(state.messages.map(m => m.id));
                    d.messages.forEach(m => {
                        if (!existingIds.has(m.id)) {
                            state.messages.push(m);
                            if (m.id > state.lastMsgId) state.lastMsgId = m.id;
                            added = true;
                            changed = true;
                        }
                    });
                }

                if (changed) renderMessages(added && nearBottom);
            }
        } catch (e) {}
    }

    bootstrap();
    state.pollTimer = setInterval(poll, 4000);
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') poll();
    });
})();
