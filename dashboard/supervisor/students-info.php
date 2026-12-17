<?php
$title = "Students' Information";
require_once 'layout.php';
require_once '../../includes/db.php';
require_once '../../includes/students-info.php';
require_role('supervisor');

$students = students_info_list($pdo);
$ok = trim((string)($_GET['success'] ?? ''));
$err = trim((string)($_GET['error'] ?? ''));
?>

<style>
:root { --si-ease-out: cubic-bezier(0.23, 1, 0.32, 1); }
.si-toolbar { display:flex; flex-wrap:wrap; gap:10px; align-items:center; justify-content:space-between; margin-bottom:16px; }
.si-actions { display:flex; flex-wrap:wrap; gap:8px; }
.si-card { background:rgba(14,14,22,.78); border:1px solid rgba(255,255,255,.1); box-shadow:inset 0 1px 0 rgba(255,255,255,.08); border-radius:20px; color:#f8fafc; backdrop-filter:blur(24px); }
.si-card .card-header { background:linear-gradient(90deg,rgba(127,29,29,.55),rgba(190,18,60,.32)); border:0; border-radius:20px 20px 0 0; }
.si-table { color:#f1f5f9; margin:0; }
.si-table thead th { white-space:nowrap; background:rgba(255,255,255,.06); color:#cbd5e1; font-size:.84rem; }
@media (hover: hover) and (pointer: fine) {
  .si-table tbody tr:hover { background:rgba(211,47,47,.12); }
  .si-phone-pill:hover { border-color:rgba(255,255,255,.32); background:rgba(255,255,255,.12); }
}
.si-empty { text-align:center; padding:48px 16px; color:#cbd5e1; }
.si-search { max-width:400px; }
.si-file { font-variant-numeric: tabular-nums; font-weight:700; }
.si-row-actions { display:flex; flex-wrap:wrap; gap:6px; }
.si-phones { display:flex; flex-direction:column; gap:5px; min-width:175px; }
.si-phone-pill { display:inline-flex; align-items:center; justify-content:space-between; gap:8px; padding:4px 9px; border-radius:9px; font-size:.78rem; text-decoration:none; color:#f1f5f9; background:rgba(255,255,255,.06); border:1px solid rgba(255,255,255,.11); touch-action:manipulation; transition:transform 130ms var(--si-ease-out), background-color 150ms var(--si-ease-out), border-color 150ms var(--si-ease-out); }
.si-phone-pill:active { transform:scale(0.97); }
.si-phone-pill bdi { font-variant-numeric:tabular-nums; font-weight:700; letter-spacing:.02em; }
.si-phone-tag { font-size:.7rem; font-weight:800; padding:1px 6px; border-radius:6px; white-space:nowrap; }
.si-phone-tag.is-self { background:rgba(81,181,178,.18); color:#99f6e4; }
.si-phone-tag.is-father { background:rgba(56,189,248,.18); color:#bae6fd; }
.si-phone-tag.is-mother { background:rgba(244,114,182,.18); color:#fbcfe8; }
.si-phone-empty { color:#64748b; font-size:.82rem; }
.si-actions .btn, .si-row-actions .btn { touch-action:manipulation; transition:transform 130ms var(--si-ease-out), opacity 150ms var(--si-ease-out); }
.si-actions .btn:active, .si-row-actions .btn:active { transform:scale(0.97); }
/* Custom Confirm Modal & Sonner Toast */
.si-confirm-bg { position:fixed; inset:0; z-index:9900; background:rgba(6,8,16,.72); backdrop-filter:blur(6px); display:flex; align-items:center; justify-content:center; padding:16px; opacity:0; pointer-events:none; transition:opacity 200ms var(--si-ease-out); }
.si-confirm-bg.open { opacity:1; pointer-events:auto; }
.si-confirm-box { width:100%; max-width:400px; background:#0f172a; border:1px solid rgba(255,255,255,.12); box-shadow:0 24px 60px rgba(0,0,0,.6), inset 0 1px 0 rgba(255,255,255,.08); border-radius:18px; padding:20px; transform:scale(0.95); opacity:0; transition:transform 200ms var(--si-ease-out), opacity 200ms var(--si-ease-out); }
.si-confirm-bg.open .si-confirm-box { transform:scale(1); opacity:1; }
.si-toast-wrap { position:fixed; bottom:20px; left:20px; z-index:9950; display:flex; flex-direction:column; gap:8px; max-width:340px; pointer-events:none; }
.si-toast { pointer-events:auto; background:#0f172a; color:#f8fafc; border:1px solid rgba(255,255,255,.14); border-radius:12px; padding:10px 14px; font-size:.84rem; font-weight:700; box-shadow:0 14px 36px rgba(0,0,0,.5); opacity:0; transform:translateY(8px) scale(0.97); transition:opacity 200ms var(--si-ease-out), transform 200ms var(--si-ease-out); }
.si-toast.show { opacity:1; transform:translateY(0) scale(1); }
.si-toast.ok { border-color:rgba(16,185,129,.45); background:#0c231c; color:#a7f3d0; }
.si-toast.err { border-color:rgba(239,68,68,.45); background:#2a1219; color:#fecaca; }
@media (max-width: 767.98px) {
  .si-toolbar { align-items:stretch; }
  .si-search { max-width:none; font-size:16px !important; }
  .modal input.form-control { font-size:16px !important; }
  .si-actions .btn { flex:1 1 46%; }
  .si-toast-wrap { left:12px; right:12px; bottom:14px; max-width:none; }
}
@media (prefers-reduced-motion: reduce) {
  .si-phone-pill, .si-actions .btn, .si-row-actions .btn, .si-confirm-bg, .si-confirm-box, .si-toast { transition:none !important; }
}
</style>

<?php if ($ok !== ''): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <?= nl2br(htmlspecialchars($ok)) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>
<?php if ($err !== ''): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <?= nl2br(htmlspecialchars($err)) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<div class="si-toolbar">
    <div class="d-flex gap-2 flex-grow-1 si-search-wrap">
        <input type="search" id="siLiveSearch" class="form-control si-search" placeholder="جستجو: شماره پرونده، اسم، فامیل یا شماره خودش/پدر/مادر" autocomplete="off">
    </div>
    <div class="si-actions">
        <a class="btn btn-success" href="students-info-export.php">خروجی اکسل</a>
        <a class="btn btn-outline-light" href="students-info-export.php?template=1">نمونه اکسل</a>
        <button type="button" class="btn btn-warning" data-bs-toggle="modal" data-bs-target="#siAddModal">Add Student</button>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#siImportModal">ورود گروهی اکسل</button>
    </div>
</div>

<div class="card si-card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0">Students' Information</h5>
        <span class="badge bg-light text-dark" id="siCount" data-suffix=" دانش‌آموز"><?= count($students) ?> دانش‌آموز</span>
    </div>
    <div class="card-body p-0">
        <?php if (!$students): ?>
            <div class="si-empty">
                <div style="font-size:2.4rem;margin-bottom:8px;">👩‍🎓</div>
                <h5>دانش‌آموزی پیدا نشد</h5>
                <p class="mb-0">با Add Student یا ورود گروهی اکسل دانش‌آموز اضافه کنید، یا جستجو را عوض کنید.</p>
            </div>
        <?php else: ?>
            <div class="si-empty" id="siNoMatch" style="display:none">
                <h5>موردی پیدا نشد</h5>
                <p class="mb-0">عبارت جستجو را عوض کنید.</p>
            </div>
            <div class="table-responsive" id="siTableWrap">
                <table class="table table-bordered si-table align-middle">
                    <thead>
                        <tr>
                            <th>شماره پرونده</th>
                            <th>اسم</th>
                            <th>فامیل</th>
                            <th>شماره‌های تماس</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($students as $s):
                            $phSelf = trim((string)($s['phone'] ?? ''));
                            $phFather = trim((string)($s['father_phone'] ?? ''));
                            $phMother = trim((string)($s['mother_phone'] ?? ''));
                            $search_blob = trim($s['file_number'] . ' ' . $s['first_name'] . ' ' . $s['last_name'] . ' ' . ($s['full_name'] ?? '') . ' ' . $phSelf . ' ' . $phFather . ' ' . $phMother);
                        ?>
                        <tr data-search="<?= htmlspecialchars($search_blob, ENT_QUOTES, 'UTF-8') ?>">
                            <td class="si-file"><bdi dir="ltr"><?= htmlspecialchars($s['file_number']) ?></bdi></td>
                            <td><?= htmlspecialchars($s['first_name'] !== '' ? $s['first_name'] : '—') ?></td>
                            <td><?= htmlspecialchars($s['last_name'] !== '' ? $s['last_name'] : '—') ?></td>
                            <td>
                                <?php if ($phSelf === '' && $phFather === '' && $phMother === ''): ?>
                                    <span class="si-phone-empty">—</span>
                                <?php else: ?>
                                    <div class="si-phones">
                                        <?php if ($phSelf !== ''): ?>
                                            <a class="si-phone-pill js-si-phone" href="tel:<?= htmlspecialchars($phSelf, ENT_QUOTES, 'UTF-8') ?>" data-copy="<?= htmlspecialchars($phSelf, ENT_QUOTES, 'UTF-8') ?>" title="کلیک برای کپی / تماس">
                                                <span class="si-phone-tag is-self">خودش</span>
                                                <bdi dir="ltr"><?= htmlspecialchars($phSelf) ?></bdi>
                                            </a>
                                        <?php endif; ?>
                                        <?php if ($phFather !== ''): ?>
                                            <a class="si-phone-pill js-si-phone" href="tel:<?= htmlspecialchars($phFather, ENT_QUOTES, 'UTF-8') ?>" data-copy="<?= htmlspecialchars($phFather, ENT_QUOTES, 'UTF-8') ?>" title="کلیک برای کپی / تماس">
                                                <span class="si-phone-tag is-father">پدر</span>
                                                <bdi dir="ltr"><?= htmlspecialchars($phFather) ?></bdi>
                                            </a>
                                        <?php endif; ?>
                                        <?php if ($phMother !== ''): ?>
                                            <a class="si-phone-pill js-si-phone" href="tel:<?= htmlspecialchars($phMother, ENT_QUOTES, 'UTF-8') ?>" data-copy="<?= htmlspecialchars($phMother, ENT_QUOTES, 'UTF-8') ?>" title="کلیک برای کپی / تماس">
                                                <span class="si-phone-tag is-mother">مادر</span>
                                                <bdi dir="ltr"><?= htmlspecialchars($phMother) ?></bdi>
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="si-row-actions">
                                    <a class="btn btn-sm btn-outline-light" href="students-info-view.php?id=<?= (int)$s['id'] ?>">Student Profile</a>
                                    <button type="button" class="btn btn-sm btn-info si-edit"
                                        data-id="<?= (int)$s['id'] ?>"
                                        data-file="<?= htmlspecialchars($s['file_number'], ENT_QUOTES, 'UTF-8') ?>"
                                        data-first="<?= htmlspecialchars($s['first_name'], ENT_QUOTES, 'UTF-8') ?>"
                                        data-last="<?= htmlspecialchars($s['last_name'], ENT_QUOTES, 'UTF-8') ?>"
                                        data-phone="<?= htmlspecialchars($phSelf, ENT_QUOTES, 'UTF-8') ?>"
                                        data-father="<?= htmlspecialchars($phFather, ENT_QUOTES, 'UTF-8') ?>"
                                        data-mother="<?= htmlspecialchars($phMother, ENT_QUOTES, 'UTF-8') ?>">Edit</button>
                                    <button type="button" class="btn btn-sm btn-danger si-delete"
                                        data-id="<?= (int)$s['id'] ?>"
                                        data-name="<?= htmlspecialchars(trim($s['first_name'] . ' ' . $s['last_name']), ENT_QUOTES, 'UTF-8') ?>">Delete</button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="modal fade" id="siImportModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="background:rgba(15,15,24,.96);color:#fff;border:1px solid rgba(239,68,68,.3);border-radius:24px;">
            <form method="post" action="students-info-import.php" enctype="multipart/form-data">
                <div class="modal-header border-secondary">
                    <h5 class="modal-title">ورود گروهی اکسل</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="text-white-50">ستون‌های برگه Students: شماره پرونده، اسم، فامیل، شماره دانش‌آموز (`phone`)، شماره پدر (`father_phone`)، شماره مادر (`mother_phone`). اگر شماره پرونده خالی باشد ساخته می‌شود. دانش‌آموز تکراری به‌روز می‌شود.</p>
                    <input type="file" name="excel_file" class="form-control" accept=".xlsx" required>
                </div>
                <div class="modal-footer border-secondary">
                    <button type="button" class="btn btn-outline-light" data-bs-dismiss="modal">انصراف</button>
                    <button type="submit" class="btn btn-primary">ورود فایل</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="siAddModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="background:rgba(15,15,24,.96);color:#fff;border:1px solid rgba(239,68,68,.3);border-radius:24px;">
            <form id="siAddForm">
                <div class="modal-header border-secondary">
                    <h5 class="modal-title">Add Student</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">شماره پرونده</label>
                        <input type="text" name="file_number" id="siAddFile" class="form-control" placeholder="خالی بماند تا خودکار ساخته شود">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">اسم</label>
                        <input type="text" name="first_name" id="siAddFirst" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">فامیل</label>
                        <input type="text" name="last_name" id="siAddLast" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">شماره همراه دانش‌آموز (خودش)</label>
                        <input type="tel" inputmode="tel" dir="ltr" name="phone" id="siAddPhone" class="form-control" placeholder="09...">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">شماره همراه پدر</label>
                        <input type="tel" inputmode="tel" dir="ltr" name="father_phone" id="siAddFather" class="form-control" placeholder="09...">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">شماره همراه مادر</label>
                        <input type="tel" inputmode="tel" dir="ltr" name="mother_phone" id="siAddMother" class="form-control" placeholder="09...">
                    </div>
                    <p class="text-white-50 small mb-0">رمز ورود همان شماره پرونده است.</p>
                </div>
                <div class="modal-footer border-secondary">
                    <button type="button" class="btn btn-outline-light" data-bs-dismiss="modal">انصراف</button>
                    <button type="submit" class="btn btn-warning">ثبت</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="siEditModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="background:rgba(15,15,24,.96);color:#fff;border:1px solid rgba(239,68,68,.3);border-radius:24px;">
            <form id="siEditForm">
                <div class="modal-header border-secondary">
                    <h5 class="modal-title">Edit</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="user_id" id="siEditId">
                    <div class="mb-3">
                        <label class="form-label">شماره پرونده</label>
                        <input type="text" name="file_number" id="siEditFile" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">اسم</label>
                        <input type="text" name="first_name" id="siEditFirst" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">فامیل</label>
                        <input type="text" name="last_name" id="siEditLast" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">شماره همراه دانش‌آموز (خودش)</label>
                        <input type="tel" inputmode="tel" dir="ltr" name="phone" id="siEditPhone" class="form-control" placeholder="09...">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">شماره همراه پدر</label>
                        <input type="tel" inputmode="tel" dir="ltr" name="father_phone" id="siEditFather" class="form-control" placeholder="09...">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">شماره همراه مادر</label>
                        <input type="tel" inputmode="tel" dir="ltr" name="mother_phone" id="siEditMother" class="form-control" placeholder="09...">
                    </div>
                </div>
                <div class="modal-footer border-secondary">
                    <button type="button" class="btn btn-outline-light" data-bs-dismiss="modal">انصراف</button>
                    <button type="submit" class="btn btn-info">ذخیره</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="si-confirm-bg" id="siConfirmModal" role="dialog" aria-modal="true" aria-labelledby="siConfirmTitle">
    <div class="si-confirm-box">
        <h5 class="mb-2 text-white" id="siConfirmTitle">حذف دانش‌آموز</h5>
        <p class="text-white-50 mb-4" id="siConfirmBody"></p>
        <div class="d-flex justify-content-end gap-2">
            <button type="button" class="btn btn-outline-light" id="siConfirmCancel">انصراف</button>
            <button type="button" class="btn btn-danger" id="siConfirmOk">حذف</button>
        </div>
    </div>
</div>
<div class="si-toast-wrap" id="siToastWrap" aria-live="polite"></div>

<script>
(function () {
    function siToast(msg, kind) {
        var wrap = document.getElementById('siToastWrap');
        if (!wrap) return;
        var el = document.createElement('div');
        el.className = 'si-toast' + (kind ? ' ' + kind : '');
        el.textContent = msg;
        wrap.appendChild(el);
        requestAnimationFrame(function () { el.classList.add('show'); });
        setTimeout(function () {
            el.classList.remove('show');
            setTimeout(function () { el.remove(); }, 220);
        }, 3200);
    }

    function siConfirm(title, body) {
        return new Promise(function (resolve) {
            var bg = document.getElementById('siConfirmModal');
            var t = document.getElementById('siConfirmTitle');
            var b = document.getElementById('siConfirmBody');
            var ok = document.getElementById('siConfirmOk');
            var cancel = document.getElementById('siConfirmCancel');
            if (!bg) { resolve(true); return; }
            t.textContent = title || 'تایید';
            b.textContent = body || '';
            var done = function (val) {
                bg.classList.remove('open');
                ok.onclick = null;
                cancel.onclick = null;
                bg.onclick = null;
                document.removeEventListener('keydown', onKey);
                resolve(val);
            };
            var onKey = function (e) { if (e.key === 'Escape') done(false); };
            ok.onclick = function () { done(true); };
            cancel.onclick = function () { done(false); };
            bg.onclick = function (e) { if (e.target === bg) done(false); };
            document.addEventListener('keydown', onKey);
            bg.classList.add('open');
        });
    }

    function siNorm(s) {
        return String(s || '').toLowerCase()
            .replace(/ي/g, 'ی')
            .replace(/ك/g, 'ک')
            .replace(/[۰-۹]/g, function (d) { return '0123456789'['۰۱۲۳۴۵۶۷۸۹'.indexOf(d)]; })
            .replace(/[٠-٩]/g, function (d) { return '0123456789'['٠١٢٣٤٥٦٧٨٩'.indexOf(d)]; });
    }

    // On desktop (fine pointer), copy phone number with a toast instead of opening empty tel: app
    var isDesktop = window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches;
    document.querySelectorAll('.js-si-phone').forEach(function (a) {
        a.addEventListener('click', function (e) {
            if (!isDesktop) return;
            var num = a.getAttribute('data-copy') || '';
            if (num && navigator.clipboard) {
                e.preventDefault();
                navigator.clipboard.writeText(num).then(function () {
                    siToast('شماره ' + num + ' کپی شد.', 'ok');
                });
            }
        });
    });

    const searchInput = document.getElementById('siLiveSearch');
    const countEl = document.getElementById('siCount');
    const emptyEl = document.getElementById('siNoMatch');
    const tableWrap = document.getElementById('siTableWrap');
    const rows = document.querySelectorAll('#siTableWrap tbody tr');
    function filterRows() {
        if (!searchInput || !rows.length) return;
        const q = siNorm(searchInput.value).trim();
        let n = 0;
        rows.forEach(function (row) {
            const hay = siNorm(row.getAttribute('data-search') || row.textContent);
            const show = !q || hay.indexOf(q) !== -1;
            row.style.display = show ? '' : 'none';
            if (show) n++;
        });
        if (countEl) countEl.textContent = n + (countEl.getAttribute('data-suffix') || '');
        if (emptyEl) emptyEl.style.display = n === 0 ? '' : 'none';
        if (tableWrap) tableWrap.style.display = n === 0 ? 'none' : '';
    }
    if (searchInput) {
        searchInput.addEventListener('input', filterRows);
        searchInput.addEventListener('search', filterRows);
    }

    const editModalEl = document.getElementById('siEditModal');
    const editModal = editModalEl ? new bootstrap.Modal(editModalEl) : null;

    document.querySelectorAll('.si-edit').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('siEditId').value = btn.getAttribute('data-id') || '';
            document.getElementById('siEditFile').value = btn.getAttribute('data-file') || '';
            document.getElementById('siEditFirst').value = btn.getAttribute('data-first') || '';
            document.getElementById('siEditLast').value = btn.getAttribute('data-last') || '';
            document.getElementById('siEditPhone').value = btn.getAttribute('data-phone') || '';
            document.getElementById('siEditFather').value = btn.getAttribute('data-father') || '';
            document.getElementById('siEditMother').value = btn.getAttribute('data-mother') || '';
            if (editModal) editModal.show();
        });
    });

    const form = document.getElementById('siEditForm');
    if (form) {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            const payload = {
                action: 'edit',
                user_id: document.getElementById('siEditId').value,
                file_number: document.getElementById('siEditFile').value,
                first_name: document.getElementById('siEditFirst').value,
                last_name: document.getElementById('siEditLast').value,
                phone: document.getElementById('siEditPhone').value,
                father_phone: document.getElementById('siEditFather').value,
                mother_phone: document.getElementById('siEditMother').value
            };
            fetch('students-info-save.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                siToast(data.message || (data.success ? 'ذخیره شد.' : 'خطا'), data.success ? 'ok' : 'err');
                if (data.success) setTimeout(function () { location.reload(); }, 550);
            })
            .catch(function () { siToast('خطا در ذخیره اطلاعات.', 'err'); });
        });
    }

    const addForm = document.getElementById('siAddForm');
    if (addForm) {
        addForm.addEventListener('submit', function (e) {
            e.preventDefault();
            fetch('students-info-save.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'add',
                    file_number: document.getElementById('siAddFile').value,
                    first_name: document.getElementById('siAddFirst').value,
                    last_name: document.getElementById('siAddLast').value,
                    phone: document.getElementById('siAddPhone').value,
                    father_phone: document.getElementById('siAddFather').value,
                    mother_phone: document.getElementById('siAddMother').value
                })
            })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                siToast(data.message || (data.success ? 'ثبت شد.' : 'خطا'), data.success ? 'ok' : 'err');
                if (data.success) setTimeout(function () { location.reload(); }, 550);
            })
            .catch(function () { siToast('خطا در ثبت دانش‌آموز.', 'err'); });
        });
    }

    document.querySelectorAll('.si-delete').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const name = btn.getAttribute('data-name') || '';
            siConfirm('حذف دانش‌آموز', 'آیا مطمئن هستید که دانش‌آموز «' + name + '» حذف شود؟').then(function (ok) {
                if (!ok) return;
                fetch('students-info-save.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'delete', user_id: btn.getAttribute('data-id') })
                })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    siToast(data.message || (data.success ? 'حذف شد.' : 'خطا'), data.success ? 'ok' : 'err');
                    if (data.success) setTimeout(function () { location.reload(); }, 550);
                })
                .catch(function () { siToast('خطا در حذف دانش‌آموز.', 'err'); });
            });
        });
    });
})();
</script>

<?php require_once 'layout-end.php'; ?>
