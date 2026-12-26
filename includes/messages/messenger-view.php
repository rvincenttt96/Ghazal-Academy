<?php
/**
 * Shared Messenger UI template — included by supervisor/messages.php, teacher/messages.php, student/messages.php
 * Expects $msg_role ('supervisor'|'teacher'|'student') and $msg_user_id (int) to be defined.
 */
$msg_role = isset($msg_role) ? strtolower((string)$msg_role) : 'student';
$msg_user_id = isset($msg_user_id) ? (int)$msg_user_id : (int)($_SESSION['user_id'] ?? 0);
$is_sup = ($msg_role === 'supervisor');
?>
<?php if (empty($messenger_css_in_head)): ?>
<link rel="stylesheet" href="../../assets/css/messenger.css?v=msg17">
<?php endif; ?>

<div class="gzm-root" id="gzmRoot"
     data-role="<?= htmlspecialchars($msg_role, ENT_QUOTES, 'UTF-8') ?>"
     data-user-id="<?= $msg_user_id ?>"
     data-api="ajax-messages.php">

    <?php if ($is_sup): ?>
    <div class="gzm-top-tabs" role="tablist">
        <button type="button" class="gzm-tab-btn is-active" data-tab="chats">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
            <span>گفت‌وگوها</span>
        </button>
        <button type="button" class="gzm-tab-btn" data-tab="broadcast">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
            <span>اعلان همگانی</span>
        </button>
        <button type="button" class="gzm-tab-btn" data-tab="monitor">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
            <span>نظارت اساتید</span>
        </button>
    </div>
    <?php endif; ?>

    <!-- Unacknowledged Mandatory Broadcasts Banner (All Roles) -->
    <div class="gzm-bcast-banner" id="gzmBcastBanner" style="display:none;"></div>

    <!-- 1-Click Push Activation Bar (shown only if Push not yet enabled) -->
    <div class="gzm-push-bar" id="gzmPushPromptBar" style="display:none;">
        <div class="gzm-push-bar-copy">
            <strong>دریافت اعلان پیام‌های جدید حتی وقتی پنل بسته است</strong>
            <span>با یک کلیک اعلان مرورگر/گوشی را فعال کنید.</span>
        </div>
        <div style="display:flex;gap:8px;align-items:center;">
            <button type="button" class="gzm-btn gzm-btn-primary" id="gzmQuickEnablePushBtn" style="padding:7px 14px;font-size:.8rem;">فعال‌سازی فوری اعلان</button>
            <button type="button" class="gzm-icon-btn" id="gzmDismissPushBarBtn" aria-label="بستن">×</button>
        </div>
    </div>

    <!-- Main Chat Shell -->
    <div class="gzm-shell" id="gzmChatShell">
        <!-- Sidebar: Conversations List -->
        <aside class="gzm-side">
            <div class="gzm-side-head">
                <div class="gzm-side-title">
                    <h2>پیام‌رسان داخلی</h2>
                    <span class="gzm-total-badge" id="gzmTotalUnread" style="display:none;">0</span>
                </div>
                <div class="gzm-side-actions">
                    <button type="button" class="gzm-icon-btn" id="gzmRefreshBtn" title="بروزرسانی گفت‌وگوها" aria-label="بروزرسانی گفت‌وگوها">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
                    </button>
                    <button type="button" class="gzm-icon-btn gzm-push-bell" id="gzmPushBtn" title="تنظیمات اعلان Push و ساعات سکوت" aria-label="تنظیمات اعلان">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                        <span class="gzm-push-dot" id="gzmPushDot"></span>
                    </button>
                    <?php if ($is_sup): ?>
                    <button type="button" class="gzm-icon-btn" id="gzmNewGroupBtn" title="ساخت گروه جدید">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                    </button>
                    <?php endif; ?>
                    <button type="button" class="gzm-icon-btn gzm-icon-primary" id="gzmNewChatBtn" title="گفت‌وگوی جدید">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                    </button>
                </div>
            </div>

            <div class="gzm-search-wrap">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                <input type="search" id="gzmSearchInput" class="gzm-search-input" enterkeyhint="search" placeholder="جستجو در چت‌ها و پیام‌ها…" autocomplete="off">
            </div>

            <div class="gzm-filters" id="gzmFilters" role="tablist">
                <button type="button" class="gzm-pill is-active" data-filter="all">همه</button>
                <button type="button" class="gzm-pill" data-filter="unread">نخوانده</button>
                <button type="button" class="gzm-pill" data-filter="groups">گروه‌ها</button>
                <button type="button" class="gzm-pill" data-filter="private">خصوصی</button>
            </div>

            <div class="gzm-search-hits" id="gzmSearchHits" style="display:none;"></div>
            <div class="gzm-conv-list" id="gzmConvList">
                <div class="gzm-empty-side">در حال بارگذاری گفت‌وگوها…</div>
            </div>
        </aside>

        <!-- Main Pane: Active Chat -->
        <section class="gzm-main" id="gzmMainPane">
            <div class="gzm-placeholder" id="gzmPlaceholder">
                <div class="gzm-placeholder-ico">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                </div>
                <h3>یک گفت‌وگو انتخاب کنید</h3>
                <p>از لیست سمت راست یکی از گروه‌های کلاسی یا چت‌های خصوصی را باز کنید، یا با دکمهٔ «+» پیام جدید بفرستید.</p>
                <button type="button" class="gzm-btn gzm-btn-primary" id="gzmEmptyNewBtn">+ شروع گفت‌وگوی جدید</button>
            </div>

            <div class="gzm-chat-view" id="gzmChatView" style="display:none;">
                <header class="gzm-chat-head">
                    <div class="gzm-chat-head-right">
                        <button type="button" class="gzm-icon-btn gzm-back-btn" id="gzmBackBtn" aria-label="بازگشت">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
                        </button>
                        <div class="gzm-avatar" id="gzmChatAvatar"></div>
                        <div class="gzm-chat-meta" id="gzmChatMetaBtn" title="مشاهده جزئیات">
                            <h3 id="gzmChatTitle">—</h3>
                            <span id="gzmChatSub">—</span>
                        </div>
                    </div>
                    <div class="gzm-chat-head-actions">
                        <button type="button" class="gzm-icon-btn" id="gzmMembersBtn" title="اعضای گروه" style="display:none;">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                        </button>
                        <button type="button" class="gzm-icon-btn" id="gzmPinBtn" title="سنجاق کردن چت">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 17v5"/><path d="M9 10.76a2 2 0 0 1-1.11 1.79l-1.78.9A2 2 0 0 0 5 15.24V16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-.76a2 2 0 0 0-1.11-1.79l-1.78-.9A2 2 0 0 1 15 10.76V7a1 1 0 0 1 1-1 2 2 0 0 0 0-4H8a2 2 0 0 0 0 4 1 1 0 0 1 1 1z"/></svg>
                        </button>
                        <button type="button" class="gzm-icon-btn" id="gzmMuteBtn" title="بی‌صدا کردن">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                        </button>
                        <?php if ($is_sup): ?>
                        <button type="button" class="gzm-icon-btn gzm-icon-danger" id="gzmDeleteConvBtn" title="پاک کردن چت" aria-label="پاک کردن چت">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>
                        </button>
                        <?php endif; ?>
                    </div>
                </header>

                <div class="gzm-messages" id="gzmMessages"></div>

                <div class="gzm-composer-wrap">
                    <div class="gzm-reply-bar" id="gzmReplyBar" style="display:none;">
                        <div class="gzm-reply-bar-body">
                            <strong id="gzmReplyTitle">پاسخ به</strong>
                            <span id="gzmReplyText"></span>
                        </div>
                        <button type="button" class="gzm-icon-btn" id="gzmCancelReplyBtn" aria-label="لغو">×</button>
                    </div>

                    <div class="gzm-attach-bar" id="gzmAttachBar" style="display:none;">
                        <div class="gzm-attach-info">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"/></svg>
                            <span id="gzmAttachName"></span>
                        </div>
                        <button type="button" class="gzm-icon-btn" id="gzmCancelAttachBtn" aria-label="حذف پیوست">×</button>
                    </div>

                    <div class="gzm-rec-bar" id="gzmRecBar" style="display:none;">
                        <div class="gzm-rec-info">
                            <span class="gzm-rec-dot" aria-hidden="true"></span>
                            <span class="gzm-rec-label">در حال ضبط ویس…</span>
                            <span class="gzm-rec-timer" id="gzmRecTimer" dir="ltr">00:00</span>
                        </div>
                        <div class="gzm-rec-actions">
                            <button type="button" class="gzm-btn gzm-btn-ghost gzm-btn-xs" id="gzmRecCancelBtn">لغو</button>
                            <button type="button" class="gzm-btn gzm-btn-primary gzm-btn-xs" id="gzmRecSendBtn">ارسال ویس</button>
                        </div>
                    </div>

                    <div class="gzm-readonly-bar" id="gzmReadonlyBar" style="display:none;" role="status">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M9 12l2 2 4-4"/></svg>
                        <span>کانال اطلاع‌رسانی رسمی آموزشگاه غزال — پیام‌های خودکار سیستم اینجا ارسال می‌شوند و نیازی به پاسخ ندارند.</span>
                    </div>

                    <form class="gzm-composer" id="gzmComposerForm">
                        <div class="gzm-attach-menu-wrap" id="gzmAttachMenuWrap">
                            <button type="button" class="gzm-icon-btn gzm-plus-btn" id="gzmAttachMenuBtn" aria-label="پیوست و ابزارها" title="پیوست و ابزارها">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                            </button>
                            <div class="gzm-attach-popover" id="gzmAttachPopover" aria-hidden="true">
                                <label class="gzm-pop-item" for="gzmFileInput">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"/></svg>
                                    <span>پیوست فایل یا تصویر</span>
                                </label>
                                <?php if ($is_sup): ?>
                                <button type="button" class="gzm-pop-item" id="gzmSchedChatBtn">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                    <span>ارسال زمان‌بندی‌شده</span>
                                </button>
                                <?php endif; ?>
                            </div>
                            <input type="file" id="gzmFileInput" style="display:none;" accept="image/*,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.zip,audio/*">
                        </div>
                        <textarea id="gzmInput" class="gzm-input" rows="1" enterkeyhint="send" placeholder="پیام خود را بنویسید..."></textarea>
                        <button type="button" class="gzm-icon-btn gzm-mic-morph" id="gzmMicBtn" title="ضبط و ارسال پیام صوتی (MP3)" aria-label="ضبط ویس">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"/><path d="M19 10v2a7 7 0 0 1-14 0v-2"/><line x1="12" y1="19" x2="12" y2="23"/><line x1="8" y1="23" x2="16" y2="23"/></svg>
                        </button>
                        <button type="submit" class="gzm-send-btn" id="gzmSendBtn" aria-label="ارسال" style="display:none;">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
                        </button>
                    </form>
                </div>
            </div>
        </section>
    </div>

    <?php if ($is_sup): ?>
    <!-- Supervisor Broadcasts View -->
    <div class="gzm-monitor" id="gzmBroadcastView" style="display:none;">
        <div class="gzm-bcast-grid">
            <div class="gzm-bcast-form-card">
                <h3 class="gzm-bcast-sec-title">ارسال اعلان همگانی هدفمند</h3>
                <div class="gzm-field">
                    <label class="gzm-mon-label">مخاطبین هدف</label>
                    <select id="gzmBcastTarget" class="gzm-select">
                        <option value="all_teachers">همه اساتید</option>
                        <option value="no_voice_teachers">اساتید بدون ویس پلن کلی</option>
                        <option value="class">یک کلاس خاص (استاد + زبان‌آموزان)</option>
                        <option value="level">یک لول خاص</option>
                        <option value="all_students">همه زبان‌آموزان فعال</option>
                    </select>
                </div>
                <div class="gzm-field" id="gzmBcastClassWrap" style="display:none;">
                    <label class="gzm-mon-label">انتخاب کلاس</label>
                    <select id="gzmBcastClass" class="gzm-select"></select>
                </div>
                <div class="gzm-field" id="gzmBcastLevelWrap" style="display:none;">
                    <label class="gzm-mon-label">انتخاب لول</label>
                    <select id="gzmBcastLevel" class="gzm-select"></select>
                </div>
                <div class="gzm-field">
                    <label class="gzm-mon-label">عنوان اطلاعیه</label>
                    <input type="text" id="gzmBcastTitle" class="gzm-search-input" style="padding-inline-start:12px !important;" placeholder="مثلاً: مهلت ثبت ویس پلن کلی ترم">
                </div>
                <div class="gzm-field">
                    <label class="gzm-mon-label">متن اطلاعیه / بخشنامه</label>
                    <textarea id="gzmBcastBody" class="gzm-input" rows="4" placeholder="متن کامل اعلان را بنویسید..."></textarea>
                </div>
                <div class="gzm-field">
                    <label class="gzm-mon-label">زمان ارسال (اختیاری — خالی بماند یعنی ارسال فوری)</label>
                    <input type="datetime-local" id="gzmBcastSendAt" class="gzm-select" dir="ltr" style="width:100%;">
                </div>
                <label class="gzm-check-row">
                    <input type="checkbox" id="gzmBcastReqAck" checked>
                    <span>الزام به تأیید «خوانده شد» (نمایش لیست نخوانده‌ها)</span>
                </label>
                <button type="button" class="gzm-btn gzm-btn-primary" id="gzmBcastSendBtn" style="width:100%;margin-top:10px;">ارسال اعلان همگانی + نوتیف Push</button>
            </div>
            <div class="gzm-bcast-list-col">
                <h3 class="gzm-bcast-sec-title">اطلاعیه‌های ارسال‌شده و وضعیت تأیید</h3>
                <div class="gzm-bcast-list" id="gzmBcastList">
                    <div class="gzm-empty-side">در حال بارگذاری…</div>
                </div>
                <h3 class="gzm-bcast-sec-title" style="margin-top:14px;">صف پیام‌ها و اطلاعیه‌های زمان‌بندی‌شده</h3>
                <div class="gzm-bcast-list" id="gzmSchedList" style="max-height:240px;">
                    <div class="gzm-empty-side">موردی در صف زمان‌بندی نیست.</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Supervisor Monitoring View -->
    <div class="gzm-monitor" id="gzmMonitorView" style="display:none;">
        <div class="gzm-monitor-grid">
            <div class="gzm-monitor-col">
                <label class="gzm-mon-label">۱. انتخاب استاد</label>
                <select id="gzmMonTeacher" class="gzm-select">
                    <option value="">یک استاد انتخاب کنید…</option>
                </select>
                <div class="gzm-mon-list" id="gzmMonConvList">
                    <div class="gzm-empty-side">برای مشاهده گفت‌وگوها، یک استاد را انتخاب کنید.</div>
                </div>
            </div>
            <div class="gzm-monitor-col gzm-monitor-msgs-col">
                <label class="gzm-mon-label">۲. متن گفت‌وگو (فقط خواندنی)</label>
                <div class="gzm-mon-msgs" id="gzmMonMsgs">
                    <div class="gzm-empty-side">یک گفت‌وگو از لیست انتخاب کنید.</div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- Modal: New Private Chat -->
<div class="gzm-modal-bg" id="gzmNewChatModal" aria-hidden="true">
    <div class="gzm-modal" role="dialog" aria-modal="true">
        <div class="gzm-modal-head">
            <h3>شروع گفت‌وگوی جدید</h3>
            <button type="button" class="gzm-icon-btn" data-close-modal="gzmNewChatModal">×</button>
        </div>
        <div class="gzm-modal-body">
            <input type="search" id="gzmContactSearch" class="gzm-search-input" enterkeyhint="search" style="padding-right:12px;margin-bottom:12px;" placeholder="جستجوی نام یا کد کاربری...">
            <div class="gzm-contact-list" id="gzmContactList"></div>
        </div>
    </div>
</div>

<?php if ($is_sup): ?>
<!-- Modal: Create Group (Supervisor Only) -->
<div class="gzm-modal-bg" id="gzmGroupModal" aria-hidden="true">
    <div class="gzm-modal" role="dialog" aria-modal="true">
        <div class="gzm-modal-head">
            <h3>ساخت گروه جدید</h3>
            <button type="button" class="gzm-icon-btn" data-close-modal="gzmGroupModal">×</button>
        </div>
        <div class="gzm-modal-body">
            <input type="text" id="gzmGroupTitle" class="gzm-search-input" style="padding-right:12px;margin-bottom:10px;" placeholder="عنوان گروه (مثلاً گروه اساتید ترم بهار)">
            <input type="search" id="gzmGroupMemberSearch" class="gzm-search-input" style="padding-right:12px;margin-bottom:10px;" placeholder="فیلتر اعضا...">
            <div class="gzm-contact-list" id="gzmGroupMemberList"></div>
        </div>
        <div class="gzm-modal-foot">
            <button type="button" class="gzm-btn gzm-btn-ghost" data-close-modal="gzmGroupModal">انصراف</button>
            <button type="button" class="gzm-btn gzm-btn-primary" id="gzmCreateGroupSubmit">ساخت گروه</button>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Modal: Group Members -->
<div class="gzm-modal-bg" id="gzmMembersModal" aria-hidden="true">
    <div class="gzm-modal" role="dialog" aria-modal="true">
        <div class="gzm-modal-head">
            <h3 id="gzmMembersTitle">اعضای گروه</h3>
            <button type="button" class="gzm-icon-btn" data-close-modal="gzmMembersModal">×</button>
        </div>
        <div class="gzm-modal-body">
            <div class="gzm-contact-list" id="gzmMembersList"></div>
        </div>
    </div>
</div>

<!-- Modal: Delete Confirmation -->
<div class="gzm-modal-bg" id="gzmDeleteModal" aria-hidden="true">
    <div class="gzm-modal gzm-modal-sm" role="dialog" aria-modal="true">
        <div class="gzm-modal-head">
            <h3>حذف پیام</h3>
            <button type="button" class="gzm-icon-btn" data-close-modal="gzmDeleteModal">×</button>
        </div>
        <div class="gzm-modal-body">
            <p style="margin:0;color:#cbd5e1;font-size:.9rem;line-height:1.7;">آیا از حذف این پیام مطمئن هستید؟</p>
        </div>
        <div class="gzm-modal-foot">
            <button type="button" class="gzm-btn gzm-btn-ghost" data-close-modal="gzmDeleteModal">انصراف</button>
            <button type="button" class="gzm-btn gzm-btn-danger" id="gzmDeleteConfirmBtn">حذف پیام</button>
        </div>
    </div>
</div>

<?php if ($is_sup): ?>
<!-- Modal: Delete / Clear Conversation Confirmation (Supervisor Only) -->
<div class="gzm-modal-bg" id="gzmDeleteConvModal" aria-hidden="true">
    <div class="gzm-modal gzm-modal-sm" role="dialog" aria-modal="true" aria-labelledby="gzmDelConvTitle">
        <div class="gzm-modal-head">
            <h3 id="gzmDelConvTitle">پاک کردن چت</h3>
            <button type="button" class="gzm-icon-btn" data-close-modal="gzmDeleteConvModal" aria-label="بستن">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <div class="gzm-modal-body">
            <p id="gzmDelConvDesc" style="margin:0;color:#cbd5e1;font-size:.88rem;line-height:1.75;">آیا از پاک کردن کامل این گفت‌وگو و تمام پیام‌ها و فایل‌های آن مطمئن هستید؟ این عملیات قابل بازگشت نیست.</p>
        </div>
        <div class="gzm-modal-foot">
            <button type="button" class="gzm-btn gzm-btn-ghost" data-close-modal="gzmDeleteConvModal">انصراف</button>
            <button type="button" class="gzm-btn gzm-btn-danger" id="gzmDeleteConvConfirmBtn">بله، پاک شود</button>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Lightbox for Images -->
<div class="gzm-modal-bg" id="gzmLightbox" aria-hidden="true">
    <div class="gzm-lightbox-box">
        <button type="button" class="gzm-icon-btn gzm-lightbox-close" data-close-modal="gzmLightbox">×</button>
        <img id="gzmLightboxImg" src="" alt="پیش‌نمایش تصویر">
    </div>
</div>

<!-- Modal: Push Notifications & Quiet Hours (Redesigned Apple/OLED Sheet) -->
<div class="gzm-modal-bg gzm-push-modal-bg" id="gzmPushModal" aria-hidden="true">
    <div class="gzm-modal gzm-push-modal" role="dialog" aria-modal="true" aria-labelledby="gzmPushModalTitle">
        <div class="gzm-pm-handle" aria-hidden="true"></div>
        <div class="gzm-modal-head gzm-pm-head">
            <div class="gzm-pm-head-title">
                <span class="gzm-pm-head-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                </span>
                <div>
                    <h3 id="gzmPushModalTitle">اعلان‌ها و ساعات سکوت</h3>
                    <span class="gzm-pm-head-sub">مدیریت نوتیفیکیشن دستگاه‌ها و سکوت شبانه</span>
                </div>
            </div>
            <button type="button" class="gzm-icon-btn gzm-pm-close" data-close-modal="gzmPushModal" aria-label="بستن">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>

        <div class="gzm-modal-body gzm-pm-body">
            <!-- Section 1: Device Push Status & Actions -->
            <section class="gzm-pm-card" id="gzmPushStatusBox">
                <div class="gzm-pm-status-row">
                    <span class="gzm-pm-status-ico" id="gzmPushStatusIco" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                    </span>
                    <div class="gzm-pm-status-copy">
                        <div id="gzmPushStatusText" class="gzm-pm-status-title">در حال بررسی وضعیت دستگاه…</div>
                        <div id="gzmPushSubText" class="gzm-pm-status-sub"></div>
                    </div>
                </div>

                <!-- Standard Push Action Buttons (Hidden on non-installed iOS browser tabs) -->
                <div class="gzm-pm-actions" id="gzmPushActionsRow">
                    <button type="button" class="gzm-btn gzm-btn-primary gzm-pm-primary-btn" id="gzmPushToggleBtn">فعال‌سازی اعلان روی این دستگاه</button>
                    <button type="button" class="gzm-btn gzm-btn-ghost gzm-pm-test-btn" id="gzmPushTestBtn">ارسال تست</button>
                </div>

                <!-- Desktop-only opt-in toggle for notifications when ALL panel tabs are closed (OFF by default) -->
                <div class="gzm-pm-bg-opt" id="gzmDesktopBgRow" style="display:none;">
                    <label class="gzm-switch-row" for="gzmDesktopBgToggle">
                        <div class="gzm-switch-copy">
                            <div class="gzm-pm-bg-title">اعلان روی کامپیوتر پس از بستن تب</div>
                            <span class="gzm-switch-sub">به‌صورت پیش‌فرض با بستن تب پنل، هیچ نوتیفی روی این مرورگر نمی‌آید.</span>
                        </div>
                        <span class="gzm-switch">
                            <input type="checkbox" id="gzmDesktopBgToggle" class="gzm-switch-input">
                            <span class="gzm-switch-track" aria-hidden="true"><span class="gzm-switch-thumb"></span></span>
                        </span>
                    </label>
                </div>

                <!-- Dedicated iOS Home-Screen Setup Guide (Shown only on iOS Chrome/Safari tabs) -->
                <div class="gzm-ios-guide" id="gzmIosGuide" style="display:none;">
                    <div class="gzm-ios-guide-title">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="2" width="14" height="20" rx="2" ry="2"/><line x1="12" y1="18" x2="12.01" y2="18"/></svg>
                        <span>۳ مرحله تا فعال‌سازی اعلان در آیفون</span>
                    </div>
                    <ol class="gzm-ios-steps" id="gzmIosSteps"></ol>
                    <div class="gzm-ios-note">اپل در آیفون (چه Chrome و چه Safari) اجازهٔ اعلان را فقط پس از «افزودن به صفحه اصلی» فعال می‌کند.</div>
                </div>
            </section>

            <!-- Section 2: Connected Devices / Sessions -->
            <section class="gzm-pm-card">
                <div class="gzm-pm-sec-head">
                    <div class="gzm-pm-sec-title">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg>
                        <span>دستگاه‌های متصل</span>
                    </div>
                    <button type="button" class="gzm-btn gzm-btn-ghost gzm-btn-xs" id="gzmDevicesRefreshBtn">بروزرسانی</button>
                </div>
                <div class="gzm-device-list" id="gzmDeviceList">
                    <div class="gzm-empty-side" style="padding:12px;">در حال بارگذاری…</div>
                </div>
            </section>

            <!-- Section 3: Quiet Hours (Redesigned Tactile Switch + Separated Time Tiles) -->
            <section class="gzm-pm-card">
                <label class="gzm-switch-row" for="gzmQuietEnabled">
                    <div class="gzm-switch-copy">
                        <div class="gzm-pm-sec-title">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
                            <span>ساعات سکوت شبانه</span>
                        </div>
                        <span class="gzm-switch-sub">عدم ارسال اعلان چت در بازهٔ انتخابی</span>
                    </div>
                    <span class="gzm-switch">
                        <input type="checkbox" id="gzmQuietEnabled" class="gzm-switch-input">
                        <span class="gzm-switch-track" aria-hidden="true"><span class="gzm-switch-thumb"></span></span>
                    </span>
                </label>

                <div class="gzm-quiet-grid" id="gzmQuietGrid">
                    <label class="gzm-time-card" for="gzmQuietStart">
                        <span class="gzm-time-lbl">از ساعت</span>
                        <input type="time" id="gzmQuietStart" class="gzm-time-input" value="22:00" step="60">
                    </label>
                    <label class="gzm-time-card" for="gzmQuietEnd">
                        <span class="gzm-time-lbl">تا ساعت</span>
                        <input type="time" id="gzmQuietEnd" class="gzm-time-input" value="07:00" step="60">
                    </label>
                </div>
            </section>
        </div>

        <div class="gzm-modal-foot gzm-pm-foot">
            <button type="button" class="gzm-btn gzm-btn-ghost" data-close-modal="gzmPushModal">بستن</button>
            <button type="button" class="gzm-btn gzm-btn-primary" id="gzmSavePushPrefsBtn">ذخیره تنظیمات</button>
        </div>
    </div>
</div>

<?php if ($is_sup): ?>
<!-- Modal: Edit Broadcast -->
<div class="gzm-modal-bg" id="gzmBcastEditModal" aria-hidden="true">
    <div class="gzm-modal" role="dialog" aria-modal="true">
        <div class="gzm-modal-head">
            <h3>ویرایش اطلاعیه</h3>
            <button type="button" class="gzm-icon-btn" data-close-modal="gzmBcastEditModal">×</button>
        </div>
        <div class="gzm-modal-body" style="display:flex;flex-direction:column;gap:10px;">
            <div class="gzm-field">
                <label class="gzm-mon-label">عنوان اطلاعیه</label>
                <input type="text" id="gzmBcastEditTitle" class="gzm-search-input">
            </div>
            <div class="gzm-field">
                <label class="gzm-mon-label">متن اطلاعیه</label>
                <textarea id="gzmBcastEditBody" class="gzm-input" rows="4"></textarea>
            </div>
        </div>
        <div class="gzm-modal-foot">
            <button type="button" class="gzm-btn gzm-btn-ghost" data-close-modal="gzmBcastEditModal">انصراف</button>
            <button type="button" class="gzm-btn gzm-btn-primary" id="gzmBcastEditSaveBtn">ذخیره تغییرات</button>
        </div>
    </div>
</div>

<!-- Modal: Delete Broadcast Confirmation -->
<div class="gzm-modal-bg" id="gzmBcastDelModal" aria-hidden="true">
    <div class="gzm-modal gzm-modal-sm" role="dialog" aria-modal="true">
        <div class="gzm-modal-head">
            <h3>حذف اطلاعیه</h3>
            <button type="button" class="gzm-icon-btn" data-close-modal="gzmBcastDelModal">×</button>
        </div>
        <div class="gzm-modal-body">
            <p style="margin:0;color:#cbd5e1;font-size:.9rem;line-height:1.7;">آیا از حذف این اطلاعیه مطمئن هستید؟ این عملیات از پنل همه مخاطبین حذف می‌شود.</p>
        </div>
        <div class="gzm-modal-foot">
            <button type="button" class="gzm-btn gzm-btn-ghost" data-close-modal="gzmBcastDelModal">انصراف</button>
            <button type="button" class="gzm-btn gzm-btn-danger" id="gzmBcastDelConfirmBtn">حذف اطلاعیه</button>
        </div>
    </div>
</div>

<!-- Modal: Broadcast Read-Ack Details -->
<div class="gzm-modal-bg" id="gzmBcastDetailModal" aria-hidden="true">
    <div class="gzm-modal" role="dialog" aria-modal="true">
        <div class="gzm-modal-head">
            <h3 id="gzmBcastDetailTitle">وضعیت خواندن اطلاعیه</h3>
            <button type="button" class="gzm-icon-btn" data-close-modal="gzmBcastDetailModal">×</button>
        </div>
        <div class="gzm-modal-body" id="gzmBcastDetailBody"></div>
        <div class="gzm-modal-foot">
            <button type="button" class="gzm-btn gzm-btn-ghost" data-close-modal="gzmBcastDetailModal">بستن</button>
            <button type="button" class="gzm-btn gzm-btn-primary" id="gzmBcastDetailRemindBtn">ارسال یادآوری به نخوانده‌ها</button>
        </div>
    </div>
</div>
<!-- Modal: Schedule Message in Active Chat (Supervisor Only) -->
<div class="gzm-modal-bg" id="gzmSchedChatModal" aria-hidden="true">
    <div class="gzm-modal" role="dialog" aria-modal="true">
        <div class="gzm-modal-head">
            <h3>زمان‌بندی پیام در این گفت‌وگو</h3>
            <button type="button" class="gzm-icon-btn" data-close-modal="gzmSchedChatModal">×</button>
        </div>
        <div class="gzm-modal-body" style="display:flex;flex-direction:column;gap:12px;">
            <div class="gzm-field">
                <label class="gzm-mon-label">تاریخ و ساعت ارسال (به وقت ایران)</label>
                <input type="datetime-local" id="gzmSchedChatAt" class="gzm-select" dir="ltr" style="width:100%;">
            </div>
            <div class="gzm-field">
                <label class="gzm-mon-label">متن پیام</label>
                <textarea id="gzmSchedChatBody" class="gzm-input" rows="4" placeholder="پیامی که در زمان مشخص‌شده ارسال شود..."></textarea>
            </div>
        </div>
        <div class="gzm-modal-foot">
            <button type="button" class="gzm-btn gzm-btn-ghost" data-close-modal="gzmSchedChatModal">انصراف</button>
            <button type="button" class="gzm-btn gzm-btn-primary" id="gzmSchedChatSubmit">ثبت در صف زمان‌بندی</button>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Bottom Sheet: Mobile Message Actions (Reply / Edit / Delete) -->
<div class="gzm-modal-bg gzm-sheet-bg" id="gzmMsgSheet" aria-hidden="true">
    <div class="gzm-sheet" role="dialog" aria-modal="true">
        <div class="gzm-sheet-handle" aria-hidden="true"></div>
        <div class="gzm-sheet-actions" id="gzmMsgSheetActions"></div>
        <button type="button" class="gzm-btn gzm-btn-ghost" style="width:100%;margin-top:8px;" data-close-modal="gzmMsgSheet">انصراف</button>
    </div>
</div>

<div class="gzm-toast-wrap" id="gzmToastWrap" aria-live="polite"></div>
<script src="../../assets/js/vendor/lame.min.js?v=1.2.1"></script>
<script src="../../assets/js/messenger.js?v=msg21"></script>
