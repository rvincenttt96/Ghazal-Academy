(function () {
  var TAB_TEACHERS = 'teachers';
  var TAB_GERMAN = 'german';
  var TAB_STAFF = 'staff';
  var tab = TAB_TEACHERS;
  var GERMAN_BASE_RATES = {
    private: { A1: 520000, A2: 550000, B1: 600000, B2: 730000 },
    group: { A1: 330000, A2: 400000, B1: 500000, B2: 600000 }
  };
  var GERMAN_A1_200K_TEACHERS = ['نیما طهرانی', 'مهران شاهین خو', 'طیبه میرزایی'];
  var GERMAN_ROSTER = ['هلیا پرتاجلی', 'نیما طهرانی', 'مهران شاهین خو', 'طیبه میرزایی'];
  var germanTeachersDb = [];
  var germanClasses = [];
  var germanAddClassTeacher = null;
  var germanDelConfirmId = null;
  var germanStudentRows = [];
  var germanDrafts = {};

  function normFa(s) {
    return String(s || '')
      .replace(/[\u200c\u200f]/g, ' ')
      .replace(/ي/g, 'ی')
      .replace(/ك/g, 'ک')
      .replace(/\s+/g, ' ')
      .trim();
  }

  function resolveGermanRate(teacherName, classType, level) {
    var tNorm = normFa(teacherName);
    var lvl = String(level || 'A1').toUpperCase();
    var cType = classType === 'private' ? 'private' : 'group';
    if (tNorm && germanTeachersDb.length) {
      for (var k = 0; k < germanTeachersDb.length; k++) {
        var row = germanTeachersDb[k];
        if (normFa(row.fullName) === tNorm) {
          var col = (cType === 'private' ? 'ratePrivate' : 'rateGroup') + lvl;
          var dbRate = Number(row[col]) || 0;
          if (dbRate > 0) {
            return { rate: dbRate, special: dbRate !== (Number((GERMAN_BASE_RATES[cType] || {})[lvl]) || 0) };
          }
        }
      }
    }
    if (lvl === 'A1' && tNorm) {
      for (var i = 0; i < GERMAN_A1_200K_TEACHERS.length; i++) {
        if (tNorm.indexOf(normFa(GERMAN_A1_200K_TEACHERS[i])) !== -1) {
          return { rate: 200000, special: true };
        }
      }
    }
    var table = GERMAN_BASE_RATES[cType] || GERMAN_BASE_RATES.group;
    return { rate: Number(table[lvl]) || 0, special: false };
  }
  var terms = [];
  var termId = '';
  var stats = null;
  var staff = [];
  var germanSalaries = [];
  var germanFormOpen = false;
  var teachers = [];
  var loading = false;
  var submitting = false;
  var submittingRow = null;
  var staffFormOpen = false;
  var editingStaff = null;
  var notice = { type: '', text: '' };
  var searchTimer = 0;
  var lastPayroll = false;
  var misses = 0;
  var origFetch = window.fetch;
  var root = null;
  var infoIdx = null;
  var infoClosing = false;
  var infoTimer = 0;
  var rateTimer = 0;
  var rateDirty = {};
  var teacherReq = 0;
  var teacherTerm = '';
  var payFetchDone = false;
  var remarksMap = {};
  var remarksTermLoaded = '';
  var remarkModalEl = null;
  var payToastEl = null;
  var payToastTimer = 0;

  var ICON_REMARK = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>';
  var ICON_NOTE_CARD = '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>';

  function remarkKey(scope, targetKey) {
    return String(scope || 'term') + '::' + normFa(targetKey || 'general');
  }

  function getRemark(scope, targetKey) {
    return remarksMap[remarkKey(scope, targetKey)] || '';
  }

  function setRemarksList(list) {
    var next = {};
    (Array.isArray(list) ? list : []).forEach(function (r) {
      if (!r) return;
      var txt = String(r.remark || '').trim();
      if (txt) next[remarkKey(r.scope, r.targetKey)] = txt;
    });
    remarksMap = next;
  }

  function loadRemarks(force) {
    if (!termId) return;
    if (!force && remarksTermLoaded === String(termId)) return;
    remarksTermLoaded = String(termId);
    api('/german-api.php?action=payroll_remarks&termId=' + encodeURIComponent(termId)).then(function (d) {
      if (d && d.ok) {
        setRemarksList(d.remarks || []);
        if (lastPayroll) render();
      }
    }).catch(function () {});
  }

  function showPayToast(type, text) {
    if (!payToastEl) {
      payToastEl = document.createElement('div');
      payToastEl.className = 'gz-pay-toast';
      payToastEl.setAttribute('role', 'status');
      payToastEl.setAttribute('aria-live', 'polite');
      document.body.appendChild(payToastEl);
    }
    payToastEl.className = 'gz-pay-toast ' + (type === 'err' ? 'is-err' : 'is-ok');
    payToastEl.textContent = text;
    payToastEl.setAttribute('data-show', '1');
    window.clearTimeout(payToastTimer);
    payToastTimer = window.setTimeout(function () {
      if (payToastEl) payToastEl.setAttribute('data-show', '0');
    }, 3200);
  }

  function closeRemarkModal() {
    if (!remarkModalEl) return;
    var ref = remarkModalEl;
    remarkModalEl = null;
    ref.setAttribute('data-open', '0');
    window.setTimeout(function () {
      if (ref.parentNode) ref.parentNode.removeChild(ref);
    }, 210);
  }

  function openRemarkModal(scope, targetKey, label) {
    closeRemarkModal();
    var existing = getRemark(scope, targetKey);
    var curT = currentTerm();
    var termLbl = curT ? curT.name : (termId || 'ترم جاری');
    var presets = scope === 'term'
      ? ['تسویه کامل ترم انجام شد', 'برخی فیش‌ها در انتظار تأیید مدیریت', 'پرداخت مرحله اول انجام شد']
      : ['کسری جلسه / غیبت', 'پاداش و اضافه تدریس', 'پرداخت علی‌الحساب', 'تسویه مرحله‌ای'];

    var wrap = document.createElement('div');
    wrap.className = 'gz-pay-rmk-bg';
    wrap.setAttribute('role', 'dialog');
    wrap.setAttribute('aria-modal', 'true');
    wrap.innerHTML =
      '<div class="gz-pay-rmk-modal">' +
        '<div class="gz-pay-rmk-head">' +
          '<div>' +
            '<h3>' + ICON_NOTE_CARD + ' یادداشت (Remark)</h3>' +
            '<p>' + esc(label) + ' • <bdi dir="ltr">' + esc(termLbl) + '</bdi></p>' +
          '</div>' +
          '<button type="button" class="gz-pay-rmk-x" data-rmk-close="1" aria-label="بستن">✕</button>' +
        '</div>' +
        '<div class="gz-pay-rmk-presets">' +
          presets.map(function (p) {
            return '<button type="button" class="gz-pay-rmk-chip" data-rmk-preset="' + esc(p) + '">+ ' + esc(p) + '</button>';
          }).join('') +
        '</div>' +
        '<form id="gzPayRemarkForm">' +
          '<textarea id="gzPayRemarkText" class="gz-pay-rmk-ta" rows="4" placeholder="یادداشت مالی، کسورات، پاداش، توضیحات واریز یا نکته مهم این ترم را بنویسید…">' + esc(existing) + '</textarea>' +
          '<div class="gz-pay-rmk-foot">' +
            (existing ? '<button type="button" class="gz-pay-btn gz-pay-btn--danger" id="gzPayRemarkClear">پاک کردن یادداشت</button>' : '<span></span>') +
            '<div class="gz-pay-rmk-acts">' +
              '<button type="button" class="gz-pay-btn gz-pay-btn--ghost" data-rmk-close="1">انصراف</button>' +
              '<button type="submit" class="gz-pay-btn" id="gzPayRemarkSave">ذخیره یادداشت</button>' +
            '</div>' +
          '</div>' +
        '</form>' +
      '</div>';

    wrap.addEventListener('click', function (ev) {
      if (ev.target === wrap || (ev.target.closest && ev.target.closest('[data-rmk-close]'))) {
        closeRemarkModal();
      }
    });
    document.body.appendChild(wrap);
    remarkModalEl = wrap;
    window.requestAnimationFrame(function () {
      window.requestAnimationFrame(function () {
        wrap.setAttribute('data-open', '1');
        var ta = wrap.querySelector('#gzPayRemarkText');
        if (ta) ta.focus();
      });
    });

    wrap.querySelectorAll('[data-rmk-preset]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var ta = wrap.querySelector('#gzPayRemarkText');
        if (!ta) return;
        var add = btn.getAttribute('data-rmk-preset') || '';
        var cur = ta.value.trim();
        ta.value = cur ? (cur + ' — ' + add) : add;
        ta.focus();
      });
    });

    function commitRemark(val) {
      var saveBtn = wrap.querySelector('#gzPayRemarkSave');
      if (saveBtn) { saveBtn.disabled = true; saveBtn.textContent = 'در حال ذخیره…'; }
      api('/german-api.php?action=save_payroll_remark', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          termId: termId || '',
          scope: scope,
          targetKey: targetKey,
          remark: val
        })
      }).then(function (res) {
        if (res && res.ok) {
          setRemarksList(res.remarks || []);
        }
        closeRemarkModal();
        showPayToast('ok', val ? 'یادداشت با موفقیت ذخیره شد.' : 'یادداشت حذف شد.');
        render();
      }).catch(function (err) {
        if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'ذخیره یادداشت'; }
        showPayToast('err', err.message || 'خطا در ذخیره یادداشت');
      });
    }

    var clearBtn = wrap.querySelector('#gzPayRemarkClear');
    if (clearBtn) {
      clearBtn.addEventListener('click', function () { commitRemark(''); });
    }
    var form = wrap.querySelector('#gzPayRemarkForm');
    if (form) {
      form.addEventListener('submit', function (ev) {
        ev.preventDefault();
        var ta = wrap.querySelector('#gzPayRemarkText');
        commitRemark(ta ? ta.value.trim() : '');
      });
    }
  }

  function remarkBtnHtml(scope, targetKey, label, compact) {
    var txt = getRemark(scope, targetKey);
    var has = txt !== '';
    var titleAttr = has ? ('یادداشت: ' + txt) : 'افزودن یادداشت (Remark)';
    return (
      '<button type="button" class="gz-pay-rmk-btn' + (has ? ' has-note' : '') + (compact ? ' is-compact' : '') + '" ' +
      'data-pay="remark" data-rscope="' + esc(scope) + '" data-rkey="' + esc(targetKey) + '" data-rlabel="' + esc(label) + '" ' +
      'title="' + esc(titleAttr) + '" aria-label="' + esc(titleAttr) + '">' +
        ICON_REMARK +
        '<span>' + (has ? 'یادداشت' : (compact ? 'نوت' : 'افزودن نوت')) + '</span>' +
      '</button>'
    );
  }

  function openGermanManualSalaryModal(teacherName) {
    injectPayrollRedesignCss();
    var old = document.getElementById('gzPayManualOverlay');
    if (old) old.remove();
    var curT = currentTerm();
    var termLbl = curT ? curT.name : 'ترم جاری';

    var wrap = document.createElement('div');
    wrap.id = 'gzPayManualOverlay';
    wrap.className = 'gz-pay-rmk-bg';
    wrap.innerHTML =
      '<div class="gz-pay-rmk-modal" role="dialog" aria-modal="true" aria-labelledby="gzPayManTitle">' +
        '<div class="gz-pay-rmk-head">' +
          '<div>' +
            '<h3 id="gzPayManTitle">ثبت حقوق دستی استاد آلمانی</h3>' +
            '<p>' + esc(teacherName) + ' • <bdi dir="ltr">' + esc(termLbl) + '</bdi></p>' +
          '</div>' +
          '<button type="button" class="gz-pay-rmk-x" id="gzPayManClose" aria-label="بستن">✕</button>' +
        '</div>' +
        '<form id="gzPayManForm">' +
          '<div style="display:flex;flex-direction:column;gap:12px;">' +
            '<label style="display:flex;flex-direction:column;gap:6px;font-size:0.82rem;color:#cbd5e1;font-weight:600;">' +
              '<span>مبلغ حقوق (تومان)</span>' +
              '<input id="gzPayManAmt" name="amount" type="text" inputmode="numeric" dir="ltr" required placeholder="مثلاً 3500000" ' +
                'style="width:100%;box-sizing:border-box;background:#0b0f19;border:1px solid rgba(255,255,255,0.16);border-radius:12px;padding:11px 14px;color:#f8fafc;font-size:1rem;font-weight:700;font-variant-numeric:tabular-nums;outline:none;">' +
              '<span id="gzPayManAmtPreview" style="font-size:0.78rem;color:#6ee7b7;font-variant-numeric:tabular-nums;min-height:18px;"></span>' +
            '</label>' +
            '<label style="display:flex;flex-direction:column;gap:6px;font-size:0.82rem;color:#cbd5e1;font-weight:600;">' +
              '<span>وضعیت پرداخت</span>' +
              '<select id="gzPayManStatus" name="status" ' +
                'style="width:100%;box-sizing:border-box;background:#0b0f19;border:1px solid rgba(255,255,255,0.16);border-radius:12px;padding:11px 12px;color:#f8fafc;font-size:0.9rem;outline:none;">' +
                '<option value="unpaid" selected>در انتظار پرداخت</option>' +
                '<option value="paid">پرداخت شده</option>' +
              '</select>' +
            '</label>' +
            '<label style="display:flex;flex-direction:column;gap:6px;font-size:0.82rem;color:#cbd5e1;font-weight:600;">' +
              '<span>توضیحات (اختیاری)</span>' +
              '<input id="gzPayManNote" name="note" type="text" placeholder="مثلاً بابت کلاس A1، جلسات جبرانی یا پاداش" ' +
                'style="width:100%;box-sizing:border-box;background:#0b0f19;border:1px solid rgba(255,255,255,0.16);border-radius:12px;padding:11px 14px;color:#f8fafc;font-size:0.9rem;outline:none;">' +
            '</label>' +
          '</div>' +
          '<div class="gz-pay-rmk-foot" style="justify-content:flex-end;">' +
            '<div class="gz-pay-rmk-acts">' +
              '<button type="button" class="gz-pay-btn gz-pay-btn--ghost" id="gzPayManCancel">انصراف</button>' +
              '<button type="submit" class="gz-pay-btn" id="gzPayManSave">ثبت فیش حقوق</button>' +
            '</div>' +
          '</div>' +
        '</form>' +
      '</div>';

    document.body.appendChild(wrap);
    window.requestAnimationFrame(function () {
      window.requestAnimationFrame(function () {
        wrap.setAttribute('data-open', '1');
        var inp = wrap.querySelector('#gzPayManAmt');
        if (inp) inp.focus();
      });
    });

    function closeMan() {
      wrap.removeAttribute('data-open');
      window.setTimeout(function () { if (wrap.parentNode) wrap.remove(); }, 210);
      document.removeEventListener('keydown', onEscMan);
    }
    function onEscMan(ev) {
      if (ev.key === 'Escape') closeMan();
    }
    document.addEventListener('keydown', onEscMan);
    wrap.addEventListener('click', function (ev) {
      if (ev.target === wrap) closeMan();
    });
    wrap.querySelector('#gzPayManClose').addEventListener('click', closeMan);
    wrap.querySelector('#gzPayManCancel').addEventListener('click', closeMan);

    var amtInp = wrap.querySelector('#gzPayManAmt');
    var preview = wrap.querySelector('#gzPayManAmtPreview');
    if (amtInp && preview) {
      amtInp.addEventListener('input', function () {
        var n = digits(amtInp.value);
        preview.textContent = n > 0 ? (money(n) + ' تومان') : '';
      });
    }

    var form = wrap.querySelector('#gzPayManForm');
    if (form) {
      form.addEventListener('submit', function (ev) {
        ev.preventDefault();
        var amt = digits(amtInp ? amtInp.value : '');
        if (amt <= 0) {
          showPayToast('err', 'لطفاً مبلغ معتبر (بیشتر از صفر) وارد کنید.');
          if (amtInp) amtInp.focus();
          return;
        }
        var stVal = (wrap.querySelector('#gzPayManStatus') || {}).value || 'unpaid';
        var noteVal = ((wrap.querySelector('#gzPayManNote') || {}).value || '').trim();
        var saveBtn = wrap.querySelector('#gzPayManSave');
        if (saveBtn) { saveBtn.disabled = true; saveBtn.textContent = 'در حال ثبت…'; }
        api('/german-api.php?action=create_salary', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            termId: termId || '',
            teacherName: teacherName,
            manualTerm: curT ? curT.name : '',
            role: 'استاد آلمانی (فیش دستی)',
            sessionsCount: 0,
            ratePerSession: 0,
            amount: amt,
            status: stVal,
            note: noteVal || 'فیش حقوق دستی'
          })
        }).then(function () {
          closeMan();
          showPayToast('ok', 'فیش حقوق دستی «' + teacherName + '» ثبت شد.');
          loadGermanSalaries();
        }).catch(function (err) {
          if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'ثبت فیش حقوق'; }
          showPayToast('err', err.message || 'ثبت فیش دستی انجام نشد');
        });
      });
    }
  }

  function remarkPreviewHtml(scope, targetKey, label) {
    var txt = getRemark(scope, targetKey);
    if (!txt) return '';
    return (
      '<button type="button" class="gz-pay-rmk-pill" data-pay="remark" data-rscope="' + esc(scope) + '" data-rkey="' + esc(targetKey) + '" data-rlabel="' + esc(label) + '" title="ویرایش یادداشت">' +
        ICON_REMARK +
        '<span>' + esc(txt) + '</span>' +
      '</button>'
    );
  }

  function termRemarkBarHtml() {
    var txt = getRemark('term', 'general');
    var curT = currentTerm();
    var termLbl = curT ? curT.name : 'این ترم';
    return (
      '<section class="gz-pay-term-remark' + (txt ? ' has-note' : '') + '" aria-label="یادداشت کلی پی‌رول">' +
        '<div class="gz-pay-term-remark__main">' +
          '<div class="gz-pay-term-remark__ico">' + ICON_NOTE_CARD + '</div>' +
          '<div class="gz-pay-term-remark__txt">' +
            '<strong>یادداشت کلی پی‌رول (<bdi dir="ltr">' + esc(termLbl) + '</bdi>)</strong>' +
            '<p>' + (txt ? esc(txt) : 'هنوز یادداشتی برای حقوق این ترم ثبت نشده — می‌توانید نکات تسویه، کسورات یا یادآوری‌ها را اینجا بنویسید.') + '</p>' +
          '</div>' +
        '</div>' +
        '<button type="button" class="gz-pay-btn ' + (txt ? 'gz-pay-btn--amber' : 'gz-pay-btn--ghost') + '" data-pay="remark" data-rscope="term" data-rkey="general" data-rlabel="یادداشت کلی پی‌رول">' +
          ICON_REMARK +
          '<span>' + (txt ? 'ویرایش یادداشت' : '+ افزودن یادداشت ترم') + '</span>' +
        '</button>' +
      '</section>'
    );
  }

  function kpiStripHtml() {
    var count = 0, total = 0, paidAmt = 0, unpaidAmt = 0, paidCnt = 0;
    if (tab === TAB_TEACHERS) {
      count = teachers.length;
      teachers.forEach(function (t) {
        var a = amountOf(t);
        total += a;
        if (t.salaryStatus === 'paid') { paidAmt += a; paidCnt++; }
        else unpaidAmt += a;
      });
    } else if (tab === TAB_GERMAN) {
      count = germanSalaries.length;
      germanSalaries.forEach(function (s) {
        var a = Number(s.amount) || 0;
        total += a;
        if (s.status === 'paid') { paidAmt += a; paidCnt++; }
        else unpaidAmt += a;
      });
    } else {
      var stRows = filteredStaff();
      count = stRows.length;
      stRows.forEach(function (s) {
        var a = Number(s.amount) || 0;
        total += a;
        if (s.status === 'paid') { paidAmt += a; paidCnt++; }
        else unpaidAmt += a;
      });
    }
    var countLabel = tab === TAB_TEACHERS ? 'تعداد اساتید' : (tab === TAB_GERMAN ? 'فیش‌های آلمانی' : 'فیش‌های کادر');
    return (
      '<section class="gz-pay-kpis" aria-label="خلاصه حقوق و دستمزد">' +
        '<div class="gz-pay-kpi"><small>' + countLabel + '</small><strong>' + count + ' <small>' + (paidCnt ? ('(' + paidCnt + ' تسویه)') : 'مورد') + '</small></strong></div>' +
        '<div class="gz-pay-kpi"><small>جمع کل حقوق</small><strong>' + money(total) + ' <small>تومان</small></strong></div>' +
        '<div class="gz-pay-kpi is-paid"><small>پرداخت‌شده</small><strong>' + money(paidAmt) + ' <small>تومان</small></strong></div>' +
        '<div class="gz-pay-kpi is-unpaid"><small>در انتظار پرداخت</small><strong>' + money(unpaidAmt) + ' <small>تومان</small></strong></div>' +
      '</section>'
    );
  }

  function injectPayrollRedesignCss() {
    if (document.getElementById('gz-pay-redesign-css')) return;
    var st = document.createElement('style');
    st.id = 'gz-pay-redesign-css';
    st.textContent =
      ':root{--gzp-ease:cubic-bezier(0.23,1,0.32,1);}' +
      '#gz-pay,#gz-pay.gz-pay--page{background:#0b0f19!important;color:#f1f5f9!important;overflow-x:clip!important;overflow-y:visible!important;height:auto!important;max-height:none!important;min-height:100%!important;-webkit-tap-highlight-color:transparent;}' +
      '#gz-pay .gz-pay__inner{max-width:1420px;margin:0 auto;width:100%;height:auto!important;max-height:none!important;overflow:visible!important;padding:18px 18px 44px;box-sizing:border-box;display:block!important;}' +
      '#gz-pay .gz-pay-scroll{flex:none!important;height:auto!important;max-height:none!important;overflow:visible!important;}' +
      '#gz-pay .gz-pay-table-wrap{overflow-x:auto!important;-webkit-overflow-scrolling:touch;max-width:100%;border-radius:14px;border:1px solid rgba(255,255,255,0.08);background:rgba(8,11,20,0.55);}' +
      '#gz-pay .gz-pay-table{width:100%!important;min-width:880px!important;border-collapse:collapse;table-layout:auto;}' +
      '#gz-pay .gz-pay-table thead th{padding:10px 5px!important;font-size:0.71rem!important;font-weight:700!important;line-height:1.4!important;color:#cbd5e1!important;text-align:center!important;vertical-align:middle!important;white-space:normal!important;background:rgba(15,23,42,0.88)!important;border-bottom:1px solid rgba(255,255,255,0.1)!important;}' +
      '#gz-pay .gz-pay-table thead th:first-child{text-align:right!important;padding-right:12px!important;min-width:144px;}' +
      '#gz-pay .gz-pay-table thead th:last-child{min-width:116px;padding-left:10px!important;}' +
      '#gz-pay .gz-pay-table tbody td{padding:10px 5px!important;font-size:0.8rem!important;text-align:center!important;vertical-align:middle!important;border-bottom:1px solid rgba(255,255,255,0.06)!important;font-variant-numeric:tabular-nums;}' +
      '#gz-pay .gz-pay-table tbody tr:last-child td{border-bottom:0!important;}' +
      '#gz-pay .gz-pay-table tbody td:first-child{text-align:right!important;padding-right:12px!important;min-width:144px;max-width:190px;}' +
      '#gz-pay .gz-pay-table tbody td:last-child{text-align:center!important;padding-left:10px!important;min-width:116px;white-space:nowrap;}' +
      '#gz-pay .gz-pay-table .gz-pay-rate{width:76px!important;min-width:72px!important;max-width:84px!important;height:34px!important;padding:0 6px!important;font-size:0.78rem!important;text-align:center!important;border-radius:9px!important;box-sizing:border-box!important;font-variant-numeric:tabular-nums;}' +
      '#gz-pay .gz-pay-table .gz-pay-amt{font-size:0.82rem!important;font-weight:800!important;white-space:nowrap!important;padding-left:6px!important;padding-right:6px!important;}' +
      '#gz-pay .gz-pay-table .gz-pay-name__tools{display:flex;flex-wrap:wrap;align-items:center;gap:5px;margin-top:5px;}' +
      '#gz-pay .gz-pay-table .gz-pay-info-btn{padding:4px 9px!important;font-size:0.72rem!important;border-radius:8px!important;}' +
      '#gz-pay .gz-pay-table .gz-pay-btn--sm{height:30px!important;padding:0 12px!important;font-size:0.74rem!important;border-radius:9px!important;margin-top:6px!important;}' +
      '#gz-pay .gz-pay-table .gz-pay-st{display:inline-flex;align-items:center;justify-content:center;padding:3px 9px!important;font-size:0.71rem!important;font-weight:700!important;border-radius:999px!important;white-space:nowrap!important;}' +
      '#gz-pay .gz-pay-table .gz-pay-mini{display:flex;flex-direction:column;align-items:center;gap:3px;margin-top:5px;}' +
      '#gz-pay .gz-pay-table .gz-pay-mini button{font-size:0.7rem!important;padding:2px 6px!important;white-space:nowrap!important;}' +
      '#gz-pay .gz-pay-th-sub{display:block;font-size:0.65rem;color:#94a3b8;font-weight:600;margin-top:1px;}' +
      '#gz-pay button,#gz-pay select,#gz-pay input,#gz-pay textarea{touch-action:manipulation;}' +
      '#gz-pay .gz-pay__head{background:linear-gradient(145deg,rgba(15,23,42,0.92),rgba(11,15,25,0.96));border:1px solid rgba(255,255,255,0.09);box-shadow:inset 0 1px 0 rgba(255,255,255,0.08),0 14px 36px rgba(0,0,0,0.32);border-radius:20px;padding:18px 20px;margin-bottom:16px;}' +
      '#gz-pay .gz-pay__head h2{font-size:1.3rem;font-weight:800;letter-spacing:-0.015em;color:#f8fafc;margin:0;}' +
      '#gz-pay .gz-pay__head p{color:#94a3b8;font-size:0.84rem;margin:4px 0 0;}' +
      '#gz-pay .gz-pay-tabs{background:rgba(2,6,23,0.7);border:1px solid rgba(255,255,255,0.09);border-radius:14px;padding:4px;gap:4px;}' +
      '#gz-pay .gz-pay-tabs button{border-radius:10px;font-weight:700;transition:transform 130ms var(--gzp-ease),background-color 150ms ease,color 150ms ease;}' +
      '#gz-pay .gz-pay-tabs button:active,#gz-pay .gz-pay-btn:active,#gz-pay .gz-pay-rmk-btn:active,#gz-pay .gz-pay-rmk-pill:active,#gz-pay .gz-pay-rmk-chip:active{transform:scale(0.97)!important;}' +
      '#gz-pay .gz-pay-tabs button.is-on{background:linear-gradient(135deg,#dc2626,#e11d48);color:#fff;box-shadow:0 6px 18px rgba(225,29,72,0.35);}' +
      /* KPI Strip */
      '.gz-pay-kpis{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-bottom:14px;}' +
      '.gz-pay-kpi{background:rgba(15,23,42,0.72);border:1px solid rgba(255,255,255,0.08);box-shadow:inset 0 1px 0 rgba(255,255,255,0.07);border-radius:16px;padding:14px 16px;transition:border-color 150ms ease;}' +
      '.gz-pay-kpi small{display:block;color:#94a3b8;font-size:0.78rem;margin-bottom:5px;font-weight:600;}' +
      '.gz-pay-kpi strong{display:block;color:#f8fafc;font-size:1.12rem;font-weight:800;font-variant-numeric:tabular-nums;}' +
      '.gz-pay-kpi strong small{display:inline;font-size:0.74rem;color:#94a3b8;margin:0 3px 0 0;font-weight:600;}' +
      '.gz-pay-kpi.is-paid{border-color:rgba(16,185,129,0.28);background:rgba(16,185,129,0.07);}' +
      '.gz-pay-kpi.is-paid strong{color:#6ee7b7;}' +
      '.gz-pay-kpi.is-unpaid{border-color:rgba(245,158,11,0.28);background:rgba(245,158,11,0.07);}' +
      '.gz-pay-kpi.is-unpaid strong{color:#fcd34d;}' +
      /* Term Remark Bar */
      '.gz-pay-term-remark{display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap;background:rgba(15,23,42,0.76);border:1px solid rgba(255,255,255,0.09);box-shadow:inset 0 1px 0 rgba(255,255,255,0.07);border-radius:16px;padding:13px 16px;margin-bottom:16px;}' +
      '.gz-pay-term-remark.has-note{border-color:rgba(245,158,11,0.38);background:linear-gradient(135deg,rgba(245,158,11,0.11),rgba(15,23,42,0.88));}' +
      '.gz-pay-term-remark__main{display:flex;align-items:flex-start;gap:12px;flex:1;min-width:220px;}' +
      '.gz-pay-term-remark__ico{width:38px;height:38px;border-radius:11px;flex-shrink:0;display:flex;align-items:center;justify-content:center;background:rgba(245,158,11,0.16);border:1px solid rgba(245,158,11,0.32);color:#fcd34d;}' +
      '.gz-pay-term-remark__txt strong{display:block;font-size:0.88rem;color:#f8fafc;margin-bottom:3px;}' +
      '.gz-pay-term-remark__txt p{margin:0;font-size:0.82rem;color:#cbd5e1;line-height:1.65;white-space:pre-line;word-break:break-word;}' +
      /* Remark Button & Pill */
      '.gz-pay-rmk-btn{display:inline-flex;align-items:center;gap:5px;border-radius:9px;padding:5px 10px;font-size:0.75rem;font-weight:700;cursor:pointer;background:rgba(255,255,255,0.06);border:1px solid rgba(255,255,255,0.13);color:#cbd5e1;transition:transform 130ms var(--gzp-ease),background-color 150ms ease,border-color 150ms ease,color 150ms ease;white-space:nowrap;}' +
      '.gz-pay-rmk-btn.has-note{background:rgba(245,158,11,0.16);border-color:rgba(245,158,11,0.42);color:#fcd34d;}' +
      '.gz-pay-rmk-btn.is-compact{padding:4px 8px;font-size:0.72rem;}' +
      '.gz-pay-rmk-pill{display:inline-flex;align-items:center;gap:6px;margin-top:6px;max-width:100%;text-align:right;background:rgba(245,158,11,0.13);border:1px solid rgba(245,158,11,0.34);color:#fde68a;border-radius:10px;padding:5px 10px;font-size:0.76rem;line-height:1.5;cursor:pointer;transition:transform 130ms var(--gzp-ease),background-color 150ms ease;}' +
      '.gz-pay-rmk-pill svg{flex-shrink:0;color:#fbbf24;}' +
      '.gz-pay-rmk-pill span{overflow:hidden;text-overflow:ellipsis;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;word-break:break-word;}' +
      '.gz-pay-btn--amber{background:rgba(245,158,11,0.18)!important;border:1px solid rgba(245,158,11,0.45)!important;color:#fde68a!important;}' +
      '.gz-pay-btn--danger{background:rgba(239,68,68,0.14)!important;border:1px solid rgba(239,68,68,0.35)!important;color:#fca5a5!important;}' +
      /* Cards & Table Polish */
      '#gz-pay .gz-pay-pane{background:rgba(15,23,42,0.55);border:1px solid rgba(255,255,255,0.08);box-shadow:inset 0 1px 0 rgba(255,255,255,0.06);border-radius:20px;padding:16px;height:auto!important;max-height:none!important;overflow:visible!important;display:block!important;}' +
      '#gz-pay .gz-pay-tcard,#gz-pay .gz-pay-card{background:rgba(15,23,42,0.88);border:1px solid rgba(255,255,255,0.09);box-shadow:inset 0 1px 0 rgba(255,255,255,0.07);border-radius:16px;}' +
      '#gz-pay .gz-pay-tcard.is-paid{border-color:rgba(16,185,129,0.32);}' +
      '#gz-pay .gz-pay-amt,#gz-pay .gz-pay-table td{font-variant-numeric:tabular-nums;}' +
      /* Interruptible CSS-Transition Remark Modal (emil-design-eng) */
      '.gz-pay-rmk-bg{position:fixed;inset:0;z-index:100020;background:rgba(2,6,23,0.74);backdrop-filter:blur(7px);-webkit-backdrop-filter:blur(7px);display:flex;align-items:center;justify-content:center;padding:16px;direction:rtl;opacity:0;transition:opacity 200ms var(--gzp-ease);}' +
      '.gz-pay-rmk-bg[data-open="1"]{opacity:1;}' +
      '.gz-pay-rmk-modal{width:100%;max-width:520px;background:#0f172a;border:1px solid rgba(255,255,255,0.14);box-shadow:0 24px 64px rgba(0,0,0,0.68),inset 0 1px 0 rgba(255,255,255,0.09);border-radius:20px;padding:20px;color:#f8fafc;transform:scale(0.95);opacity:0;transition:transform 200ms var(--gzp-ease),opacity 200ms var(--gzp-ease);max-height:88dvh;overflow-y:auto;}' +
      '.gz-pay-rmk-bg[data-open="1"] .gz-pay-rmk-modal{transform:scale(1);opacity:1;}' +
      '.gz-pay-rmk-head{display:flex;align-items:flex-start;justify-content:space-between;gap:10px;margin-bottom:14px;}' +
      '.gz-pay-rmk-head h3{margin:0;font-size:1.05rem;font-weight:800;display:flex;align-items:center;gap:7px;color:#f8fafc;}' +
      '.gz-pay-rmk-head p{margin:4px 0 0;font-size:0.8rem;color:#94a3b8;}' +
      '.gz-pay-rmk-x{width:36px;height:36px;border-radius:10px;border:1px solid rgba(255,255,255,0.12);background:rgba(255,255,255,0.06);color:#e2e8f0;cursor:pointer;font-size:0.9rem;}' +
      '.gz-pay-rmk-presets{display:flex;flex-wrap:wrap;gap:6px;margin-bottom:12px;}' +
      '.gz-pay-rmk-chip{border:1px solid rgba(255,255,255,0.14);background:rgba(255,255,255,0.05);color:#cbd5e1;border-radius:999px;padding:5px 11px;font-size:0.76rem;font-weight:600;cursor:pointer;transition:transform 130ms var(--gzp-ease),background-color 150ms ease,border-color 150ms ease;}' +
      '.gz-pay-rmk-ta{width:100%;box-sizing:border-box;background:#0b0f19;border:1px solid rgba(255,255,255,0.16);border-radius:14px;padding:12px 14px;color:#f8fafc;font-family:inherit;font-size:0.92rem;line-height:1.7;resize:vertical;min-height:110px;outline:none;transition:border-color 150ms ease,box-shadow 150ms ease;}' +
      '.gz-pay-rmk-ta:focus{border-color:#f59e0b;box-shadow:0 0 0 3px rgba(245,158,11,0.2);}' +
      '.gz-pay-rmk-foot{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;margin-top:14px;}' +
      '.gz-pay-rmk-acts{display:flex;align-items:center;gap:8px;}' +
      /* Sonner Toast */
      '.gz-pay-toast{position:fixed;bottom:calc(20px + env(safe-area-inset-bottom));left:20px;z-index:100030;min-width:240px;max-width:calc(100vw - 40px);background:#151823;border:1px solid rgba(255,255,255,0.14);border-radius:14px;padding:12px 16px;color:#f8fafc;font-size:0.86rem;font-weight:700;box-shadow:0 16px 40px rgba(0,0,0,0.58);direction:rtl;transform:translateY(140%);opacity:0;pointer-events:none;transition:transform 320ms var(--gzp-ease),opacity 220ms ease;}' +
      '.gz-pay-toast[data-show="1"]{transform:translateY(0);opacity:1;pointer-events:auto;}' +
      '.gz-pay-toast.is-ok{border-color:rgba(16,185,129,0.5);color:#6ee7b7;}' +
      '.gz-pay-toast.is-err{border-color:rgba(239,68,68,0.5);color:#fca5a5;}' +
      /* Hover only on fine-pointer desktop */
      '@media(hover:hover) and (pointer:fine){' +
        '.gz-pay-rmk-btn:hover{border-color:rgba(245,158,11,0.5);color:#fde68a;background:rgba(245,158,11,0.14);}' +
        '.gz-pay-rmk-chip:hover{background:rgba(245,158,11,0.14);border-color:rgba(245,158,11,0.4);color:#fde68a;}' +
        '.gz-pay-kpi:hover{border-color:rgba(255,255,255,0.16);}' +
      '}' +
      /* Mobile 390px Native Layout */
      '@media(max-width:768px){' +
        '#gz-pay .gz-pay__inner{padding:12px 12px calc(44px + env(safe-area-inset-bottom));}' +
        '#gz-pay .gz-pay__head{padding:14px;border-radius:16px;margin-bottom:12px;}' +
        '#gz-pay .gz-pay__head h2{font-size:1.12rem;}' +
        '#gz-pay .gz-pay__head p{font-size:0.78rem;line-height:1.6;}' +
        '.gz-pay-kpis{grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;margin-bottom:12px;}' +
        '.gz-pay-kpi{padding:11px 12px;border-radius:13px;}' +
        '.gz-pay-kpi strong{font-size:0.98rem;}' +
        '.gz-pay-term-remark{padding:12px;border-radius:14px;gap:10px;}' +
        '.gz-pay-term-remark .gz-pay-btn{width:100%;justify-content:center;min-height:44px;}' +
        '#gz-pay .gz-pay-pane{padding:12px;border-radius:16px;}' +
        '#gz-pay .gz-pay-table-wrap{display:none!important;}' +
        '#gz-pay .gz-pay-teacher-cards{display:grid!important;grid-template-columns:1fr;gap:12px;}' +
        '#gz-pay .gz-pay-tcard__rates{display:grid!important;grid-template-columns:1fr!important;gap:8px!important;}' +
        '#gz-pay input,#gz-pay select,#gz-pay textarea,.gz-pay-rmk-ta{font-size:16px!important;}' +
        '#gz-pay .gz-pay-btn,.gz-pay-rmk-btn{min-height:40px;}' +
        '#gz-pay .gz-pay-foot{flex-direction:column;align-items:stretch;gap:10px;}' +
        '#gz-pay .gz-pay-foot .gz-pay-actions{display:grid;grid-template-columns:1fr 1fr;gap:8px;}' +
        '#gz-pay .gz-pay-foot .gz-pay-btn{width:100%;justify-content:center;min-height:44px;}' +
        '.gz-pay-rmk-modal{padding:16px;border-radius:18px;}' +
        '.gz-pay-rmk-foot{flex-direction:column-reverse;align-items:stretch;}' +
        '.gz-pay-rmk-acts{display:grid;grid-template-columns:1fr 1fr;gap:8px;}' +
        '.gz-pay-rmk-acts button,.gz-pay-rmk-foot > button{width:100%;min-height:44px;justify-content:center;}' +
        '.gz-pay-toast{left:12px;right:12px;max-width:none;}' +
      '}' +
      '@media(prefers-reduced-motion:reduce){' +
        '#gz-pay *,.gz-pay-rmk-bg,.gz-pay-rmk-modal,.gz-pay-toast{transition-duration:0.01ms!important;animation-duration:0.01ms!important;}' +
      '}';
    document.head.appendChild(st);
  }

  var DIGIT_MAP = {
    '۰': '0', '۱': '1', '۲': '2', '۳': '3', '۴': '4',
    '۵': '5', '۶': '6', '۷': '7', '۸': '8', '۹': '9',
    '٠': '0', '١': '1', '٢': '2', '٣': '3', '٤': '4',
    '٥': '5', '٦': '6', '٧': '7', '٨': '8', '٩': '9'
  };

  function esc(s) {
    return String(s == null ? '' : s)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function digits(raw) {
    var s = String(raw == null ? '' : raw).replace(/[۰-۹٠-٩]/g, function (ch) {
      return DIGIT_MAP[ch] || ch;
    }).replace(/[^\d-]/g, '');
    var n = parseInt(s, 10);
    return isNaN(n) ? 0 : n;
  }

  function money(n) {
    return (Number(n) || 0).toLocaleString('en-US');
  }

  function api(url, opt) {
    opt = opt || {};
    opt.credentials = 'same-origin';
    opt.headers = Object.assign({ Accept: 'application/json' }, opt.headers || {});
    return origFetch(url, opt).then(function (res) {
      return res.json().then(function (json) {
        if (!res.ok) {
          throw new Error((json && (json.error || json.message)) || ('HTTP ' + res.status));
        }
        return json;
      });
    });
  }

  function loggedIn() {
    try {
      var raw = sessionStorage.getItem('ghazal-user');
      if (!raw) return null;
      var user = JSON.parse(raw);
      return user && user.role === 'manager' ? user : null;
    } catch (err) {
      return null;
    }
  }

  function payrollNavActive() {
    var buttons = document.querySelectorAll('#root aside button, #root nav button');
    for (var i = 0; i < buttons.length; i++) {
      var label = (buttons[i].textContent || '').replace(/\s+/g, ' ').trim();
      if (!/(^|\s)Payroll(\s|$)/.test(label)) continue;
      var cls = buttons[i].className || '';
      if (cls.indexOf('from-red-600') !== -1 || cls.indexOf('to-rose-700') !== -1) {
        return true;
      }
    }
    return false;
  }

  function headerSearch() {
    var input = document.querySelector('#root header input[type="text"]');
    return input ? String(input.value || '').trim() : '';
  }

  function savedTermId() {
    try {
      return sessionStorage.getItem('gz-acc-term') || localStorage.getItem('gz-acc-term') || '';
    } catch (e) {
      return '';
    }
  }

  function persistTermId(id) {
    if (!id) return;
    try {
      sessionStorage.setItem('gz-acc-term', String(id));
      localStorage.setItem('gz-acc-term', String(id));
    } catch (e) {}
  }

  function pinTermChoice() {
    try { sessionStorage.setItem('gz-acc-term-pinned', '1'); } catch (e) {}
  }

  function termPinned() {
    try { return sessionStorage.getItem('gz-acc-term-pinned') === '1'; } catch (e) { return false; }
  }

  function pickTermId(list) {
    if (!list || !list.length) return '';
    var saved = savedTermId();
    var teach = list.find(function (t) { return t.isTeaching; });
    var savedRow = list.find(function (t) { return String(t.id) === String(saved); });
    if (!termPinned() && teach && savedRow && String(savedRow.status || '') === 'completed') {
      persistTermId(String(teach.id));
      return String(teach.id);
    }
    if (saved && list.some(function (t) { return String(t.id) === String(saved); })) {
      return String(saved);
    }
    if (teach) return String(teach.id);
    var reg = list.find(function (t) { return t.isRegistration; });
    if (reg) return String(reg.id);
    return String(list[0].id);
  }

  function currentTerm() {
    return terms.find(function (t) { return String(t.id) === String(termId); }) || null;
  }

  function amountOf(row) {
    return (Number(row.offlineSessions) || 0) * digits(row.offlineRate)
      + (Number(row.onlineSessions) || 0) * digits(row.onlineRate)
      + (Number(row.privateSessions) || 0) * digits(row.privateRate);
  }

  function filteredTeachers() {
    var q = headerSearch().toLowerCase();
    if (!q) return teachers;
    return teachers.filter(function (t) {
      return String(t.teacherName || '').toLowerCase().indexOf(q) !== -1;
    });
  }

  function filteredStaff() {
    var q = headerSearch().toLowerCase();
    var rows = staff.filter(function (s) {
      if (termId && String(s.termId) !== String(termId)) return false;
      return (s.kind || 'staff') !== 'teacher';
    });
    if (!q) return rows;
    return rows.filter(function (s) {
      return [s.teacherName, s.role, s.month, s.status].join(' ').toLowerCase().indexOf(q) !== -1;
    });
  }

  function setNotice(type, text) {
    notice = { type: type || '', text: text || '' };
    render();
  }

  function payHost() {
    return document.querySelector('#root main')
      || (document.querySelector('#root header') && document.querySelector('#root header').parentNode)
      || document.getElementById('root');
  }

  function parkRoot() {
    if (!root) return;
    var host = payHost();
    var target = host || document.body;
    if (root.parentNode !== target) {
      target.appendChild(root);
    }
    root.classList.add('gz-pay--page');
    root.style.position = 'relative';
    root.style.minHeight = '70vh';
    root.style.background = '#08080c';
    root.style.color = '#f8fafc';
  }

  function ensureRoot() {
    if (root && document.documentElement.contains(root)) {
      parkRoot();
      return root;
    }
    root = document.getElementById('gz-pay');
    if (!root) {
      root = document.createElement('div');
      root.id = 'gz-pay';
      root.hidden = true;
    }
    parkRoot();
    if (!root._bound) {
      root._bound = true;
      root.addEventListener('click', onClick);
      root.addEventListener('input', onInput);
      root.addEventListener('change', onChange);
      root.addEventListener('blur', onRateBlur, true);
      root.addEventListener('submit', onSubmit);
    }
    return root;
  }

  function show(on) {
    var el = ensureRoot();
    var wasHidden = el.hidden;
    el.hidden = !on;
    if (on) {
      el.removeAttribute('hidden');
      el.style.setProperty('display', 'flex', 'important');
    } else {
      el.style.setProperty('display', 'none', 'important');
    }
    parkRoot();
    document.documentElement.classList.toggle('gz-pay-open', !!on);
    if (!on) {
      infoIdx = null;
      infoClosing = false;
      window.clearTimeout(infoTimer);
      dropInfoNode();
      document.documentElement.classList.remove('gz-pay-info-open');
    }
    if (on && wasHidden) {
      if (!teachers.length) loading = true;
      render();
    }
  }

  function onClick(e) {
    var t = e.target.closest('[data-pay]');
    if (!t) return;
    var act = t.getAttribute('data-pay');
    if (act === 'remark') {
      e.preventDefault();
      openRemarkModal(
        t.getAttribute('data-rscope') || 'term',
        t.getAttribute('data-rkey') || 'general',
        t.getAttribute('data-rlabel') || 'یادداشت پی‌رول'
      );
      return;
    }
    if (act === 'tab') {
      var nextTab = t.getAttribute('data-tab');
      tab = nextTab === TAB_STAFF ? TAB_STAFF : (nextTab === TAB_GERMAN ? TAB_GERMAN : TAB_TEACHERS);
      staffFormOpen = false;
      germanFormOpen = false;
      editingStaff = null;
      render();
      if (tab === TAB_TEACHERS) loadTeachers();
      else if (tab === TAB_GERMAN) loadGermanSalaries();
      else loadStaff();
      return;
    }
    if (act === 'german-new') {
      germanFormOpen = true;
      render();
      return;
    }
    if (act === 'german-cancel') {
      germanFormOpen = false;
      render();
      return;
    }
    if (act === 'german-toggle') {
      api('/german-api.php?action=toggle_salary', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id: Number(t.getAttribute('data-id')) })
      }).then(function () { loadGermanSalaries(); }).catch(function (err) { setNotice('err', err.message); });
      return;
    }
    if (act === 'german-add-class-toggle') {
      var tk = t.getAttribute('data-gkey') || '';
      germanAddClassTeacher = (germanAddClassTeacher === tk) ? null : tk;
      render();
      return;
    }
    if (act === 'german-cls-step') {
      var cid = Number(t.getAttribute('data-cid') || 0);
      var delta = Number(t.getAttribute('data-delta') || 0);
      if (cid > 0 && delta !== 0) {
        api('/german-api.php?action=update_class_sessions', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ id: cid, delta: delta })
        }).then(function () { loadGermanSalaries(); }).catch(function (err) { setNotice('err', err.message); });
      }
      return;
    }
    if (act === 'german-cls-del') {
      var delCid = Number(t.getAttribute('data-cid') || 0);
      if (delCid > 0) {
        api('/german-api.php?action=delete_class', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ id: delCid })
        }).then(function () { loadGermanSalaries(); }).catch(function (err) { setNotice('err', err.message); });
      }
      return;
    }
    if (act === 'german-issue-classes') {
      var gKeyC = t.getAttribute('data-gkey') || '';
      var myCls = germanClasses.filter(function (c) { return normFa(c.teacherName) === gKeyC; });
      if (!myCls.length) {
        setNotice('err', 'ابتدا حداقل یک کلاس برای این استاد اضافه کنید.');
        return;
      }
      var curTc = currentTerm();
      var totSess = 0;
      var totAmt = 0;
      var parts = [];
      myCls.forEach(function (c) {
        var s = Number(c.sessionsCount) || 0;
        var r = Number(c.ratePerSession) || resolveGermanRate(c.teacherName, c.classType, c.level).rate;
        totSess += s;
        totAmt += s * r;
        var ctFa = c.classType === 'private' ? 'خصوصی' : 'گروهی';
        parts.push(ctFa + ' ' + c.level + (c.title ? (' (' + c.title + ')') : '') + ': ' + s + 'ج');
      });
      if (totAmt <= 0) {
        setNotice('err', 'جمع حقوق این استاد صفر است؛ تعداد جلسات کلاس‌ها را بررسی کنید.');
        return;
      }
      submitting = true;
      render();
      api('/german-api.php?action=create_salary', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          termId: termId || '',
          teacherName: gKeyC,
          manualTerm: curTc ? curTc.name : '',
          role: 'استاد آلمانی (' + myCls.length + ' کلاس)',
          sessionsCount: totSess,
          ratePerSession: totSess > 0 ? Math.round(totAmt / totSess) : 0,
          amount: totAmt,
          status: 'unpaid',
          note: parts.join(' + ')
        })
      }).then(function () {
        submitting = false;
        setNotice('ok', 'فیش حقوق ' + gKeyC + ' صادر شد.');
        loadGermanSalaries();
      }).catch(function (err) {
        submitting = false;
        setNotice('err', err.message || 'صدور فیش انجام نشد');
      });
      return;
    }
    if (act === 'german-manual') {
      var gKeyM = t.getAttribute('data-gkey') || '';
      if (gKeyM) openGermanManualSalaryModal(gKeyM);
      return;
    }
    if (act === 'german-issue') {
      var gKey = t.getAttribute('data-gkey') || '';
      var draft = germanDrafts[gKey];
      if (!draft) return;
      var curT = currentTerm();
      var sess = digits(draft.sessions);
      var rate = digits(draft.rate);
      var amt = sess * rate;
      if (sess <= 0 || amt <= 0) {
        setNotice('err', 'لطفاً تعداد جلسات را وارد کنید.');
        return;
      }
      var cTypeFa = draft.classType === 'private' ? 'خصوصی' : 'گروهی';
      var spec = resolveGermanRate(draft.teacherName, draft.classType, draft.level);
      submitting = true;
      render();
      api('/german-api.php?action=create_salary', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          termId: termId || '',
          teacherName: draft.teacherName,
          manualTerm: curT ? curT.name : '',
          role: 'استاد آلمانی • ' + cTypeFa + ' ' + draft.level,
          sessionsCount: sess,
          ratePerSession: rate,
          amount: amt,
          status: 'unpaid',
          note: cTypeFa + ' ' + draft.level + (spec.special ? ' (۹۰ دقیقه)' : '')
        })
      }).then(function () {
        submitting = false;
        setNotice('ok', 'فیش حقوق ' + draft.teacherName + ' صادر شد.');
        loadGermanSalaries();
      }).catch(function (err) {
        submitting = false;
        setNotice('err', err.message || 'صدور فیش انجام نشد');
      });
      return;
    }
    if (act === 'german-del') {
      var delId = String(t.getAttribute('data-id') || '');
      if (germanDelConfirmId !== delId) {
        germanDelConfirmId = delId;
        render();
        return;
      }
      germanDelConfirmId = null;
      api('/german-api.php?action=delete_salary', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id: Number(delId) })
      }).then(function () { setNotice('ok', 'فیش حقوق آلمانی حذف شد.'); loadGermanSalaries(); }).catch(function (err) { setNotice('err', err.message); });
      return;
    }
    if (act === 'calc') {
      submitTeachers();
      return;
    }
    if (act === 'calc-one') {
      submitTeachers(Number(t.getAttribute('data-i')));
      return;
    }
    if (act === 'reload') {
      if (tab === TAB_TEACHERS) {
        flushRateSaves().then(function () { loadTeachers(true); });
      } else if (tab === TAB_GERMAN) {
        loadGermanSalaries();
      } else loadStaff();
      return;
    }
    if (act === 'staff-new') {
      editingStaff = null;
      staffFormOpen = true;
      render();
      return;
    }
    if (act === 'staff-cancel') {
      editingStaff = null;
      staffFormOpen = false;
      render();
      return;
    }
    if (act === 'staff-edit') {
      var id = t.getAttribute('data-id');
      editingStaff = staff.find(function (s) { return String(s.id) === String(id); }) || null;
      staffFormOpen = true;
      render();
      return;
    }
    if (act === 'staff-del') {
      removeStaff(t.getAttribute('data-id'));
      return;
    }
    if (act === 'mark') {
      markSalary(t.getAttribute('data-id'), t.getAttribute('data-status'));
      return;
    }
    if (act === 'del-teacher') {
      removeStaff(t.getAttribute('data-id'), true);
      return;
    }
    if (act === 'info-keep') {
      e.stopPropagation();
      return;
    }
    if (act === 'info') {
      e.preventDefault();
      openInfo(Number(t.getAttribute('data-i')));
      return;
    }
    if (act === 'info-close') {
      e.preventDefault();
      closeInfo();
    }
  }

  function ratePayload(row) {
    return {
      teacherName: row.teacherName,
      teacherId: row.teacherId || 0,
      offlineRate: digits(row.offlineRate),
      onlineRate: digits(row.onlineRate),
      privateRate: digits(row.privateRate)
    };
  }

  function flushRateSaves() {
    window.clearTimeout(rateTimer);
    var idxs = Object.keys(rateDirty);
    rateDirty = {};
    if (!idxs.length) return Promise.resolve();
    var rows = [];
    idxs.forEach(function (idx) {
      var row = teachers[Number(idx)];
      if (row && String(row.teacherName || '').trim()) rows.push(ratePayload(row));
    });
    if (!rows.length) return Promise.resolve();
    return api('/api/teacher_rates', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      keepalive: true,
      body: JSON.stringify({ rates: rows })
    }).catch(function (err) {
      setNotice('err', err.message || 'نرخ ذخیره نشد');
    });
  }

  function queueRateSave(idx) {
    if (idx == null || idx < 0 || !teachers[idx]) return;
    rateDirty[idx] = true;
    window.clearTimeout(rateTimer);
    rateTimer = window.setTimeout(function () { flushRateSaves(); }, 250);
  }

  function onInput(e) {
    var input = e.target;
    if (input && input.getAttribute && input.getAttribute('data-gdraft')) {
      updateGermanDraft(input.getAttribute('data-gkey'), input.getAttribute('data-gdraft'), input.value);
      return;
    }
    if (input && input.form && input.form.getAttribute('data-pay') === 'german-form') {
      syncGermanFormCalc(input.form, input.name);
      return;
    }
    if (!input.classList || !input.classList.contains('gz-pay-rate')) return;
    var idx = Number(input.getAttribute('data-i'));
    var field = input.getAttribute('data-f');
    if (!teachers[idx] || !field) return;
    teachers[idx][field] = digits(input.value);
    var amount = money(amountOf(teachers[idx]));
    var cells = root.querySelectorAll('[data-amt="' + idx + '"]');
    for (var c = 0; c < cells.length; c++) cells[c].textContent = amount;
    var total = root.querySelector('[data-pay-total]');
    if (total) total.textContent = money(teachers.reduce(function (sum, row) { return sum + amountOf(row); }, 0));
    queueRateSave(idx);
  }

  function onRateBlur(e) {
    var input = e.target;
    if (!input.classList || !input.classList.contains('gz-pay-rate')) return;
    var idx = Number(input.getAttribute('data-i'));
    if (!teachers[idx]) return;
    teachers[idx][input.getAttribute('data-f')] = digits(input.value);
    rateDirty[idx] = true;
    flushRateSaves();
  }

  function onChange(e) {
    if (e.target && e.target.getAttribute && e.target.getAttribute('data-gdraft')) {
      updateGermanDraft(e.target.getAttribute('data-gkey'), e.target.getAttribute('data-gdraft'), e.target.value);
      return;
    }
    if (e.target && e.target.form && e.target.form.getAttribute('data-pay') === 'german-class-form') {
      var cf = e.target.form;
      if (e.target.name === 'ct' || e.target.name === 'lv') {
        var rObj = resolveGermanRate(cf.getAttribute('data-gkey') || '', cf.ct.value, cf.lv.value);
        if (cf.rate && rObj.rate > 0) cf.rate.value = String(rObj.rate);
      }
      return;
    }
    if (e.target && e.target.form && e.target.form.getAttribute('data-pay') === 'german-form') {
      syncGermanFormCalc(e.target.form, e.target.name);
      return;
    }
    if (e.target && e.target.classList && e.target.classList.contains('gz-pay-rate')) {
      onRateBlur(e);
      return;
    }
    if (e.target && e.target.id === 'gz-pay-term') {
      termId = e.target.value;
      pinTermChoice();
      persistTermId(termId);
      staffFormOpen = false;
      editingStaff = null;
      if (tab === TAB_TEACHERS) loadTeachers(true);
      else if (tab === TAB_GERMAN) loadGermanSalaries();
      else loadStaff();
      loadRemarks(true);
    }
  }

  function onSubmit(e) {
    var form = e.target;
    if (!form) return;
    if (form.getAttribute('data-pay') === 'german-class-form') {
      e.preventDefault();
      var tName = form.getAttribute('data-gkey') || '';
      var ct = form.ct.value === 'private' ? 'private' : 'group';
      var lv = String(form.lv.value || 'A1').toUpperCase();
      var title = (form.ttl.value || '').trim();
      var sess = digits(form.sess.value);
      var rate = digits(form.rate.value) || resolveGermanRate(tName, ct, lv).rate;
      submitting = true;
      render();
      api('/german-api.php?action=create_class', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          termId: termId || '',
          teacherName: tName,
          title: title,
          classType: ct,
          level: lv,
          sessionsCount: sess,
          ratePerSession: rate
        })
      }).then(function () {
        submitting = false;
        germanAddClassTeacher = null;
        loadGermanSalaries();
      }).catch(function (err) {
        submitting = false;
        setNotice('err', err.message || 'ثبت کلاس انجام نشد');
      });
      return;
    }
    if (form.getAttribute('data-pay') === 'german-form') {
      e.preventDefault();
      submitGermanSalary(form);
      return;
    }
    if (form.id !== 'gz-pay-staff-form') return;
    e.preventDefault();
    saveStaff(form);
  }

  function loadTermsThen(cb) {
    if (terms.length) {
      if (!termId) termId = pickTermId(terms);
      cb && cb();
      return;
    }
    api('/api/terms').then(function (data) {
      terms = Array.isArray(data) ? data : [];
      if (!termId) termId = pickTermId(terms);
      if (!termId) {
        payFetchDone = true;
        loading = false;
      }
      cb && cb();
      if (!termId) render();
    }).catch(function (err) {
      payFetchDone = true;
      loading = false;
      setNotice('err', err.message || 'ترم‌ها نیامد');
    });
  }

  function loadTeachers(force) {
    if (!termId) {
      stats = null;
      teachers = [];
      loading = false;
      payFetchDone = true;
      render();
      return;
    }
    if (!force && stats && String(stats.termId) === String(termId) && teachers.length) {
      loading = false;
      payFetchDone = true;
      render();
      return;
    }
    if (!force && loading && teacherTerm === String(termId)) return;
    var req = ++teacherReq;
    teacherTerm = String(termId);
    loading = true;
    render();
    api('/api/teacher_stats?termId=' + encodeURIComponent(termId) + '&_t=' + Date.now()).then(function (data) {
      if (req !== teacherReq) return;
      stats = data || {};
      teachers = (stats.teachers || []).map(function (t) {
        return Object.assign({}, t, {
          offlineRate: Number(t.offlineRate) || 0,
          onlineRate: Number(t.onlineRate) || 0,
          privateRate: Number(t.privateRate) || 0
        });
      });
      loading = false;
      payFetchDone = true;
      notice = { type: '', text: '' };
      render();
    }).catch(function (err) {
      if (req !== teacherReq) return;
      stats = { ok: false, error: err.message };
      teachers = [];
      loading = false;
      payFetchDone = true;
      setNotice('err', err.message || 'آمار اساتید نیامد');
    });
  }

  function loadStaff() {
    api('/api/salaries').then(function (data) {
      staff = Array.isArray(data) ? data : [];
      render();
    }).catch(function (err) {
      setNotice('err', err.message || 'فیش‌های کادر نیامد');
    });
  }

  function submitTeachers(onlyIdx) {
    if (submitting || !termId) return;
    var source = teachers;
    if (typeof onlyIdx === 'number') {
      if (!teachers[onlyIdx]) return;
      source = [teachers[onlyIdx]];
    }
    source.forEach(function (t, i) {
      var idx = typeof onlyIdx === 'number' ? onlyIdx : teachers.indexOf(t);
      if (idx < 0) idx = i;
      rateDirty[idx] = true;
    });
    var allRows = source.map(ratePayload);
    var rows = allRows.filter(function (t) {
      return t.offlineRate > 0 || t.onlineRate > 0 || t.privateRate > 0;
    });
    if (!rows.length) {
      flushRateSaves().then(function () {
        setNotice('ok', 'نرخ صفر ذخیره شد.');
        loadTeachers(true);
      });
      return;
    }
    submitting = true;
    submittingRow = typeof onlyIdx === 'number' ? onlyIdx : -1;
    render();
    var term = currentTerm();
    var month = ((stats && stats.termTitle) || (term && term.name) || '') + ' ' + ((stats && stats.termKind) || '');
    flushRateSaves().then(function () {
    return api('/api/teacher_payroll', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ termId: termId, month: month.trim(), teachers: allRows })
    });
    }).then(function (data) {
      submitting = false;
      submittingRow = null;
      var parts = [];
      if (data.created) parts.push(data.created + ' فیش جدید');
      if (data.updated) parts.push(data.updated + ' فیش به‌روز');
      if (data.skippedPaid && data.skippedPaid.length) {
        parts.push(data.skippedPaid.length + ' فیش پرداخت‌شده دست نخورد');
      }
      var prefix = typeof onlyIdx === 'number'
        ? ('فیش «' + (source[0] && source[0].teacherName ? source[0].teacherName : '') + '» ثبت شد')
        : 'حقوق اساتید محاسبه شد';
      setNotice('ok', parts.length ? (prefix + ': ' + parts.join('، ') + '.') : (prefix + '.'));
      loadTeachers(true);
      loadStaff();
    }).catch(function (err) {
      submitting = false;
      submittingRow = null;
      setNotice('err', err.message || 'محاسبه انجام نشد');
    });
  }

  function saveStaff(form) {
    if (submitting) return;
    var payload = {
      teacherName: form.n.value.trim(),
      role: form.r.value.trim() || 'کادر',
      amount: digits(form.a.value),
      month: form.m.value.trim(),
      status: form.s.value || 'unpaid',
      termId: termId,
      kind: 'staff'
    };
    if (!payload.teacherName || !payload.amount) {
      setNotice('err', 'نام و مبلغ فیش کادر لازم است.');
      return;
    }
    submitting = true;
    render();
    var req = editingStaff
      ? api('/api/salaries/' + encodeURIComponent(editingStaff.id), {
          method: 'PATCH',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(payload)
        })
      : api('/api/salaries', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(payload)
        });
    req.then(function () {
      submitting = false;
      staffFormOpen = false;
      editingStaff = null;
      setNotice('ok', 'فیش کادر ذخیره شد.');
      loadStaff();
    }).catch(function (err) {
      submitting = false;
      setNotice('err', err.message || 'ذخیره فیش کادر انجام نشد');
    });
  }

  function removeStaff(id, isTeacher) {
    if (!id) return;
    if (!window.confirm(isTeacher ? 'این فیش استاد حذف شود؟' : 'این فیش کادر حذف شود؟')) return;
    api('/api/salaries/' + encodeURIComponent(id), { method: 'DELETE' }).then(function () {
      setNotice('ok', 'فیش حذف شد.');
      if (isTeacher) loadTeachers(true);
      loadStaff();
    }).catch(function (err) {
      setNotice('err', err.message || 'حذف انجام نشد');
    });
  }

  function markSalary(id, status) {
    if (!id) return;
    api('/api/salaries/' + encodeURIComponent(id), {
      method: 'PATCH',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ status: status })
    }).then(function () {
      if (tab === TAB_TEACHERS) loadTeachers(true);
      loadStaff();
    }).catch(function (err) {
      setNotice('err', err.message || 'وضعیت عوض نشد');
    });
  }

  function termOptionsHtml() {
    return terms.map(function (t) {
      var selected = String(t.id) === String(termId) ? ' selected' : '';
      return '<option value="' + esc(t.id) + '"' + selected + '>' + esc(t.name || '') + '</option>';
    }).join('');
  }

  function bannerHtml() {
    var term = currentTerm();
    var title = (stats && stats.termTitle) || (term && term.name) || (loading ? 'در حال بارگذاری...' : 'ترم');
    var kind = (stats && stats.termKind) || (term && term.isRegistration ? 'ثبت‌نام' : (term && term.isTeaching ? 'در حال تدریس' : ''));
    var range = (stats && stats.termRange) || '';
    return (
      '<div class="gz-pay-banner">' +
        '<span class="gz-pay-chip">TeacherStats</span>' +
        '<div class="gz-pay-banner__meta">' +
          '<span class="gz-pay-title">' + esc(title) + '</span>' +
          (kind || range
            ? '<span class="gz-pay-range">' + esc((kind ? kind + (range ? ' — ' : '') : '') + range) + '</span>'
            : '') +
        '</div>' +
      '</div>'
    );
  }

  function statusChip(status) {
    if (status === 'paid') return '<span class="gz-pay-st gz-pay-st--paid">پرداخت شده</span>';
    if (status === 'unpaid') return '<span class="gz-pay-st gz-pay-st--due">در انتظار پرداخت</span>';
    return '<span class="gz-pay-st">محاسبه نشده</span>';
  }

  function rateInputHtml(t, idx, field, paid) {
    var n = digits(t[field]);
    return '<input class="gz-pay-rate" data-i="' + idx + '" data-f="' + field + '" inputmode="numeric" value="' +
      esc(n ? String(n) : '') + '"' + (paid ? ' disabled' : '') + '>';
  }

  function teacherLevels(t) {
    var levels = Array.isArray(t && t.levels) ? t.levels.slice() : [];
    if (levels.length) return levels;
    var seen = {};
    (Array.isArray(t && t.classes) ? t.classes : []).forEach(function (c) {
      var k = String((c && (c.level || c.title)) || '').trim();
      if (k && !seen[k]) {
        seen[k] = true;
        levels.push(k);
      }
    });
    return levels;
  }

  function teacherClasses(t) {
    return Array.isArray(t && t.classes) ? t.classes : [];
  }

  function infoNode() {
    return (root && root.querySelector('.gz-pay-info')) || document.querySelector('body > .gz-pay-info');
  }

  function dropInfoNode() {
    var leftover = document.querySelector('body > .gz-pay-info');
    if (leftover && leftover.parentNode) leftover.parentNode.removeChild(leftover);
  }

  function parkInfo() {
    var ov = root && root.querySelector('.gz-pay-info');
    if (!ov) ov = document.querySelector('body > .gz-pay-info');
    if (!ov) return;
    if (ov.parentNode !== document.body) {
      document.body.appendChild(ov);
    }
    if (!ov._bound) {
      ov._bound = true;
      ov.addEventListener('click', onClick);
    }
  }

  function revealInfo() {
    parkInfo();
    var ov = infoNode();
    if (!ov) return;
    ov.setAttribute('data-open', '1');
    document.documentElement.classList.add('gz-pay-info-open');
    var closeBtn = ov.querySelector('.gz-pay-info__x');
    if (closeBtn && closeBtn.focus) closeBtn.focus();
  }

  function openInfo(idx) {
    if (!teachers[idx]) return;
    var already = infoIdx != null && !infoClosing;
    window.clearTimeout(infoTimer);
    infoClosing = false;
    infoIdx = idx;
    render();
    if (already) {
      revealInfo();
      return;
    }
    window.requestAnimationFrame(function () {
      window.requestAnimationFrame(revealInfo);
    });
  }

  function closeInfo() {
    if (infoIdx == null || infoClosing) return;
    infoClosing = true;
    var ov = infoNode();
    if (ov) ov.removeAttribute('data-open');
    document.documentElement.classList.remove('gz-pay-info-open');
    window.clearTimeout(infoTimer);
    infoTimer = window.setTimeout(function () {
      infoIdx = null;
      infoClosing = false;
      render();
    }, 250);
  }

  function infoOverlayHtml() {
    if (infoIdx == null || !teachers[infoIdx]) return '';
    var t = teachers[infoIdx];
    var levels = teacherLevels(t);
    var classes = teacherClasses(t);
    var chips = levels.length
      ? levels.map(function (lv) {
          return '<span class="gz-pay-info__chip">' + esc(lv) + '</span>';
        }).join('')
      : '<p class="gz-pay-info__empty">برای این استاد در این ترم لولی ثبت نشده.</p>';
    var rows = classes.length
      ? '<ul class="gz-pay-info__classes">' + classes.map(function (c) {
          var title = String((c && c.title) || '').trim() || 'بدون عنوان';
          var bits = [];
          if (c && c.level) bits.push(c.level);
          if (c && c.typeLabel) bits.push(c.typeLabel);
          if (c && c.schedule) bits.push(c.schedule);
          return '<li><strong>' + esc(title) + '</strong>' +
            (bits.length ? '<span>' + esc(bits.join(' · ')) + '</span>' : '') +
            '</li>';
        }).join('') + '</ul>'
      : '';
    return (
      '<div class="gz-pay-info" data-pay="info-close">' +
        '<div class="gz-pay-info__dim"></div>' +
        '<div class="gz-pay-info__panel" data-pay="info-keep" role="dialog" aria-modal="true" aria-labelledby="gz-pay-info-title">' +
          '<button type="button" class="gz-pay-info__x" data-pay="info-close" aria-label="بستن">بستن</button>' +
          '<p class="gz-pay-info__kicker">لول‌های تدریس‌شده</p>' +
          '<h3 id="gz-pay-info-title">' + esc(t.teacherName || '') + '</h3>' +
          '<div class="gz-pay-info__chips">' + chips + '</div>' +
          (rows ? '<p class="gz-pay-info__sub">کلاس‌های همین ترم</p>' + rows : '') +
        '</div>' +
      '</div>'
    );
  }

  function infoBtnHtml(idx) {
    return '<button type="button" class="gz-pay-info-btn" data-pay="info" data-i="' + idx + '">Info</button>';
  }

  function submitOneHtml(idx, paid, rowBusy) {
    if (paid) return '';
    return '<button type="button" class="gz-pay-btn gz-pay-btn--sm" data-pay="calc-one" data-i="' + idx + '"' +
      (rowBusy || loading ? ' disabled' : '') + '>' +
      (rowBusy && submittingRow === idx ? 'در حال ثبت...' : 'ثبت فیش') +
    '</button>';
  }

  function salaryMiniHtml(t, paid) {
    if (!t.salaryId) return '';
    return '<div class="gz-pay-mini">' +
      (paid
        ? '<button type="button" data-pay="mark" data-id="' + esc(t.salaryId) + '" data-status="unpaid">برگشت به انتظار</button>'
        : '<button type="button" data-pay="mark" data-id="' + esc(t.salaryId) + '" data-status="paid">پرداخت شد</button>') +
      '<button type="button" data-pay="del-teacher" data-id="' + esc(t.salaryId) + '">حذف فیش</button>' +
    '</div>';
  }

  function teacherRowsHtml() {
    var rows = filteredTeachers();
    if (!rows.length) {
      return '<div class="gz-pay-empty">برای این ترم کلاسی در پنل ثبت نشده، یا جستجو نتیجه‌ای نداشت.</div>';
    }
    var table = (
      '<div class="gz-pay-table-wrap"><table class="gz-pay-table">' +
        '<thead><tr>' +
          '<th>نام مدرس</th>' +
          '<th>کل<span class="gz-pay-th-sub">کلاس</span></th>' +
          '<th>حضوری</th>' +
          '<th>آنلاین</th>' +
          '<th>خصوصی</th>' +
          '<th>جلسه حضوری<span class="gz-pay-th-sub">×۱۳</span></th>' +
          '<th>جلسه آنلاین<span class="gz-pay-th-sub">×۱۳</span></th>' +
          '<th>جلسه خصوصی<span class="gz-pay-th-sub">×۱۰</span></th>' +
          '<th>پیمنت<span class="gz-pay-th-sub">حضوری</span></th>' +
          '<th>پیمنت<span class="gz-pay-th-sub">آنلاین</span></th>' +
          '<th>پیمنت<span class="gz-pay-th-sub">خصوصی</span></th>' +
          '<th>حقوق</th>' +
          '<th>وضعیت</th>' +
        '</tr></thead><tbody>' +
        rows.map(function (t, i) {
          var idx = teachers.indexOf(t);
          if (idx < 0) idx = i;
          var paid = t.salaryStatus === 'paid';
          var rowBusy = submitting && (submittingRow === idx || submittingRow === -1);
          return (
            '<tr class="' + (paid ? 'is-paid' : '') + '">' +
              '<td class="gz-pay-name"><div class="gz-pay-name__row">' +
                '<span>' + esc(t.teacherName) + '</span>' +
                '<div class="gz-pay-name__acts">' +
                  remarkBtnHtml('teacher', t.teacherName, 'استاد ' + t.teacherName, true) +
                  infoBtnHtml(idx) +
                  submitOneHtml(idx, paid, rowBusy) +
                '</div>' +
              '</div>' + remarkPreviewHtml('teacher', t.teacherName, 'استاد ' + t.teacherName) + '</td>' +
              '<td>' + esc(t.totalClasses) + '</td>' +
              '<td>' + esc(t.offlineClasses) + '</td>' +
              '<td>' + esc(t.onlineClasses) + '</td>' +
              '<td>' + esc(t.privateClasses) + '</td>' +
              '<td>' + esc(t.offlineSessions) + '</td>' +
              '<td>' + esc(t.onlineSessions) + '</td>' +
              '<td>' + esc(t.privateSessions) + '</td>' +
              '<td>' + rateInputHtml(t, idx, 'offlineRate', paid) + '</td>' +
              '<td>' + rateInputHtml(t, idx, 'onlineRate', paid) + '</td>' +
              '<td>' + rateInputHtml(t, idx, 'privateRate', paid) + '</td>' +
              '<td class="gz-pay-amt" data-amt="' + idx + '">' + money(amountOf(t)) + '</td>' +
              '<td>' + statusChip(t.salaryStatus) + salaryMiniHtml(t, paid) + '</td>' +
            '</tr>'
          );
        }).join('') +
      '</tbody></table></div>'
    );
    var cards = '<div class="gz-pay-teacher-cards">' + rows.map(function (t, i) {
      var idx = teachers.indexOf(t);
      if (idx < 0) idx = i;
      var paid = t.salaryStatus === 'paid';
      var rowBusy = submitting && (submittingRow === idx || submittingRow === -1);
      return (
        '<article class="gz-pay-tcard' + (paid ? ' is-paid' : '') + '">' +
          '<div class="gz-pay-tcard__top">' +
            '<strong>' + esc(t.teacherName) + '</strong>' +
            '<div class="gz-pay-tcard__top-end">' +
              statusChip(t.salaryStatus) +
              remarkBtnHtml('teacher', t.teacherName, 'استاد ' + t.teacherName, true) +
              infoBtnHtml(idx) +
            '</div>' +
          '</div>' +
          remarkPreviewHtml('teacher', t.teacherName, 'استاد ' + t.teacherName) +
          '<div class="gz-pay-tcard__stats">' +
            '<span>کل کلاس <b>' + esc(t.totalClasses) + '</b></span>' +
            '<span>حضوری <b>' + esc(t.offlineClasses) + '</b></span>' +
            '<span>آنلاین <b>' + esc(t.onlineClasses) + '</b></span>' +
            '<span>خصوصی <b>' + esc(t.privateClasses) + '</b></span>' +
            '<span>جلسه حضوری <b>' + esc(t.offlineSessions) + '</b></span>' +
            '<span>جلسه آنلاین <b>' + esc(t.onlineSessions) + '</b></span>' +
            '<span>جلسه خصوصی <b>' + esc(t.privateSessions) + '</b></span>' +
          '</div>' +
          '<div class="gz-pay-tcard__rates">' +
            '<label>پیمنت حضوری' + rateInputHtml(t, idx, 'offlineRate', paid) + '</label>' +
            '<label>پیمنت آنلاین' + rateInputHtml(t, idx, 'onlineRate', paid) + '</label>' +
            '<label>پیمنت خصوصی' + rateInputHtml(t, idx, 'privateRate', paid) + '</label>' +
          '</div>' +
          '<div class="gz-pay-tcard__pay">' +
            '<span class="gz-pay-amt" data-amt="' + idx + '">' + money(amountOf(t)) + ' <small>تومان</small></span>' +
            submitOneHtml(idx, paid, rowBusy) +
          '</div>' +
          salaryMiniHtml(t, paid) +
        '</article>'
      );
    }).join('') + '</div>';
    return table + cards;
  }

  function teacherPane() {
    var total = teachers.reduce(function (sum, row) { return sum + amountOf(row); }, 0);
    return (
      '<div class="gz-pay-pane">' +
        bannerHtml() +
        '<p class="gz-pay-help">آمار از کلاس‌های پنل آموزشی می‌آید: حذف کلاس (تکی، از کلاس‌بندی، یا با حذف ترم) جلسات را کم می‌کند؛ آرشیو تکی کلاس یا بایگانی کل ترم از حقوق کم نمی‌شود. نرخ هر استاد را وارد کنید و همان سطر را ثبت کنید.</p>' +
        '<div class="gz-pay-scroll">' +
          (loading ? '<div class="gz-pay-empty">در حال خواندن آمار اساتید از پنل آموزشی...</div>' : teacherRowsHtml()) +
        '</div>' +
        '<div class="gz-pay-foot">' +
          '<div>جمع حقوق محاسبه‌شده: <strong data-pay-total>' + money(total) + '</strong> تومان</div>' +
          '<div class="gz-pay-actions">' +
            '<button type="button" class="gz-pay-btn gz-pay-btn--ghost" data-pay="reload">تازه‌سازی آمار</button>' +
            '<button type="button" class="gz-pay-btn gz-pay-btn--ghost" data-pay="calc"' + (submitting || loading ? ' disabled' : '') + '>' +
              (submitting && submittingRow === -1 ? 'در حال ثبت همه...' : 'ثبت همه فیش‌ها') +
            '</button>' +
          '</div>' +
        '</div>' +
      '</div>'
    );
  }

  function staffFormHtml() {
    if (!staffFormOpen) return '';
    var s = editingStaff || {};
    return (
      '<form id="gz-pay-staff-form" class="gz-pay-form">' +
        '<h3>' + (editingStaff ? 'ویرایش فیش کادر' : 'فیش جدید کادر') + '</h3>' +
        '<div class="gz-pay-grid">' +
          '<label>نام و نام خانوادگی<input name="n" required value="' + esc(s.teacherName || '') + '"></label>' +
          '<label>سمت<input name="r" value="' + esc(s.role || 'کادر') + '"></label>' +
          '<label>مبلغ (تومان)<input name="a" inputmode="numeric" required value="' + esc(s.amount || '') + '"></label>' +
          '<label>توضیح / ماه<input name="m" value="' + esc(s.month || '') + '"></label>' +
          '<label>وضعیت<select name="s">' +
            '<option value="unpaid"' + (s.status !== 'paid' ? ' selected' : '') + '>در انتظار پرداخت</option>' +
            '<option value="paid"' + (s.status === 'paid' ? ' selected' : '') + '>پرداخت شده</option>' +
          '</select></label>' +
        '</div>' +
        '<div class="gz-pay-actions">' +
          '<button type="button" class="gz-pay-btn gz-pay-btn--ghost" data-pay="staff-cancel">انصراف</button>' +
          '<button type="submit" class="gz-pay-btn"' + (submitting ? ' disabled' : '') + '>' + (submitting ? 'در حال ذخیره...' : 'ذخیره فیش کادر') + '</button>' +
        '</div>' +
      '</form>'
    );
  }

  function staffPane() {
    var rows = filteredStaff();
    var total = rows.reduce(function (sum, s) { return sum + (Number(s.amount) || 0); }, 0);
    return (
      '<div class="gz-pay-pane">' +
        '<div class="gz-pay-staff-head">' +
          '<div>' +
            '<h3>حقوق کادر</h3>' +
            '<p>فیش دستی پذیرش، حسابداری و بقیهٔ پرسنل غیر از اساتید.</p>' +
          '</div>' +
          '<button type="button" class="gz-pay-btn" data-pay="staff-new">فیش جدید کادر</button>' +
        '</div>' +
        staffFormHtml() +
        '<div class="gz-pay-scroll">' +
        (rows.length
          ? '<div class="gz-pay-cards">' + rows.map(function (s) {
              return (
                '<article class="gz-pay-card">' +
                  '<div>' +
                    '<strong>' + esc(s.teacherName) + '</strong>' +
                    '<p>' + esc(s.role || 'کادر') + (s.month ? ' • ' + esc(s.month) : '') + '</p>' +
                    remarkPreviewHtml('staff', String(s.id || s.teacherName), 'کادر ' + s.teacherName) +
                  '</div>' +
                  '<div class="gz-pay-card__end">' +
                    '<b>' + money(s.amount) + ' <small>تومان</small></b>' +
                    statusChip(s.status) +
                    '<div class="gz-pay-mini">' +
                      remarkBtnHtml('staff', String(s.id || s.teacherName), 'کادر ' + s.teacherName, true) +
                      '<button type="button" data-pay="staff-edit" data-id="' + esc(s.id) + '">ویرایش</button>' +
                      (s.status === 'paid'
                        ? '<button type="button" data-pay="mark" data-id="' + esc(s.id) + '" data-status="unpaid">برگشت به انتظار</button>'
                        : '<button type="button" data-pay="mark" data-id="' + esc(s.id) + '" data-status="paid">پرداخت شد</button>') +
                      '<button type="button" data-pay="staff-del" data-id="' + esc(s.id) + '">حذف</button>' +
                    '</div>' +
                  '</div>' +
                '</article>'
              );
            }).join('') + '</div>'
          : '<div class="gz-pay-empty">برای این ترم هنوز فیش کادری صادر نشده.</div>') +
        '</div>' +
        '<div class="gz-pay-foot"><div>جمع کادر این ترم: <strong>' + money(total) + '</strong> تومان</div></div>' +
      '</div>'
    );
  }

  function loadGermanSalaries() {
    loading = true;
    render();
    var qTerm = termId ? ('&termId=' + encodeURIComponent(termId)) : '';
    api('/german-api.php?action=salaries' + qTerm).then(function (data) {
      germanSalaries = (data && data.salaries) ? data.salaries : [];
      germanTeachersDb = (data && Array.isArray(data.teachers)) ? data.teachers : [];
      germanClasses = (data && Array.isArray(data.classes)) ? data.classes : [];
      germanStudentRows = (data && data.student_rows) ? data.student_rows : [];
      loading = false;
      render();
    }).catch(function (err) {
      loading = false;
      setNotice('err', err.message || 'بارگذاری حقوق آلمانی انجام نشد');
    });
  }

  function buildGermanRosterCards() {
    var byKey = {};
    var order = [];
    function ensureTeacher(name, stu) {
      var clean = normFa(name);
      if (!clean) return;
      if (!byKey[clean]) {
        byKey[clean] = { teacherName: clean, sessions: 0, classType: 'group', level: 'A1', studentCount: 0 };
        order.push(clean);
      }
      if (stu) {
        byKey[clean].studentCount++;
        var s = Number(stu.sessionsCount) || 0;
        if (s > byKey[clean].sessions) byKey[clean].sessions = s;
        var ct = normFa(stu.classType || '');
        if (ct.indexOf('خصوصی') !== -1) byKey[clean].classType = 'private';
        var lv = String(stu.level || '').toUpperCase();
        if (lv.indexOf('B2') !== -1) byKey[clean].level = 'B2';
        else if (lv.indexOf('B1') !== -1) byKey[clean].level = 'B1';
        else if (lv.indexOf('A2') !== -1) byKey[clean].level = 'A2';
        else if (lv.indexOf('A1') !== -1) byKey[clean].level = 'A1';
      }
    }
    var baseNames = germanTeachersDb.length
      ? germanTeachersDb.map(function (t) { return t.fullName; })
      : GERMAN_ROSTER;
    baseNames.forEach(function (nm) { ensureTeacher(nm, null); });
    germanStudentRows.forEach(function (sr) { ensureTeacher(sr.teacherName, sr); });

    return order.map(function (k) {
      var base = byKey[k];
      if (!germanDrafts[k]) {
        var r = resolveGermanRate(base.teacherName, base.classType, base.level);
        germanDrafts[k] = {
          teacherName: base.teacherName,
          classType: base.classType,
          level: base.level,
          sessions: base.sessions,
          rate: r.rate
        };
      }
      var d = germanDrafts[k];
      var issued = germanSalaries.filter(function (s) { return normFa(s.teacherName) === k; });
      return { key: k, draft: d, studentCount: base.studentCount, issued: issued };
    });
  }

  function updateGermanDraft(gKey, field, val) {
    var d = germanDrafts[gKey];
    if (!d) return;
    if (field === 'classType') {
      d.classType = val === 'private' ? 'private' : 'group';
      d.rate = resolveGermanRate(d.teacherName, d.classType, d.level).rate;
      var rateInp = root && root.querySelector('[data-gdraft="rate"][data-gkey="' + gKey.replace(/"/g, '\\"') + '"]');
      if (rateInp) rateInp.value = String(d.rate);
    } else if (field === 'level') {
      d.level = String(val || 'A1').toUpperCase();
      d.rate = resolveGermanRate(d.teacherName, d.classType, d.level).rate;
      var rateInp2 = root && root.querySelector('[data-gdraft="rate"][data-gkey="' + gKey.replace(/"/g, '\\"') + '"]');
      if (rateInp2) rateInp2.value = String(d.rate);
    } else if (field === 'sessions') {
      d.sessions = digits(val);
    } else if (field === 'rate') {
      d.rate = digits(val);
    }
    var amtEl = root && root.querySelector('[data-gamt="' + gKey.replace(/"/g, '\\"') + '"]');
    if (amtEl) amtEl.textContent = money(digits(d.sessions) * digits(d.rate));
  }

  function submitGermanSalary(form) {
    var curT = currentTerm();
    var cType = form.gct ? form.gct.value : 'group';
    var lvl = form.glv ? form.glv.value : 'A1';
    var cTypeFa = cType === 'private' ? 'خصوصی' : 'گروهی';
    var autoRole = 'استاد آلمانی • ' + cTypeFa + ' ' + lvl;
    var sess = digits(form.gs.value);
    var rate = digits(form.gr.value);
    var amt = digits(form.ga.value);
    if (amt <= 0 && sess > 0 && rate > 0) amt = sess * rate;
    var rawNote = form.gn.value.trim();
    var spec = resolveGermanRate(form.gt.value.trim(), cType, lvl);
    if (!rawNote) {
      rawNote = cTypeFa + ' ' + lvl + (spec.special ? ' (نرخ اختصاصی ۹۰ دقیقه)' : '');
    }
    var payload = {
      termId: termId || '',
      teacherName: form.gt.value.trim(),
      manualTerm: form.gm.value.trim() || (curT ? curT.name : ''),
      role: autoRole,
      sessionsCount: sess,
      ratePerSession: rate,
      amount: amt,
      status: form.gst.value || 'unpaid',
      note: rawNote
    };
    if (!payload.teacherName) {
      setNotice('err', 'نام استاد آلمانی لازم است.');
      return;
    }
    submitting = true;
    render();
    api('/german-api.php?action=create_salary', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    }).then(function () {
      submitting = false;
      germanFormOpen = false;
      setNotice('ok', 'فیش حقوق استاد آلمانی ذخیره شد.');
      loadGermanSalaries();
    }).catch(function (err) {
      submitting = false;
      setNotice('err', err.message || 'ذخیره فیش آلمانی انجام نشد');
    });
  }

  function syncGermanFormCalc(form, changedName) {
    if (!form || form.getAttribute('data-pay') !== 'german-form') return;
    var teacher = form.gt ? form.gt.value : '';
    var cType = form.gct ? form.gct.value : 'group';
    var lvl = form.glv ? form.glv.value : 'A1';
    var hintEl = form.querySelector('#gz-german-rate-hint');

    if (changedName === 'gt' || changedName === 'gct' || changedName === 'glv') {
      var res = resolveGermanRate(teacher, cType, lvl);
      if (form.gr && res.rate > 0) {
        form.gr.value = String(res.rate);
      }
      if (hintEl) {
        hintEl.textContent = res.special
          ? 'نرخ اختصاصی ۹۰ دقیقه (گروهی/خصوصی) سطح A1 اعمال شد: ۲۰۰,۰۰۰ تومان'
          : ('نرخ پایه ' + (cType === 'private' ? 'خصوصی' : 'گروهی') + ' سطح ' + lvl + ': ' + money(res.rate) + ' تومان');
        hintEl.style.color = res.special ? '#6ee7b7' : '#93c5fd';
      }
    }
    if (changedName !== 'ga' && form.gs && form.gr && form.ga) {
      var s = digits(form.gs.value);
      var r = digits(form.gr.value);
      form.ga.value = String(Math.max(0, s * r));
    }
  }

  function germanFormHtml() {
    if (!germanFormOpen) return '';
    var curT = currentTerm();
    var defaultTerm = curT ? curT.name : '';
    var teacherNames = GERMAN_A1_200K_TEACHERS.slice();
    germanSalaries.forEach(function (s) {
      var nm = normFa(s.teacherName);
      if (nm && teacherNames.indexOf(nm) === -1) teacherNames.push(nm);
    });
    var datalistHtml = '<datalist id="gz-german-teachers">' +
      teacherNames.map(function (n) { return '<option value="' + esc(n) + '">'; }).join('') +
    '</datalist>';
    var defRate = GERMAN_BASE_RATES.group.A1;
    return (
      '<form class="gz-pay-form" data-pay="german-form">' +
        datalistHtml +
        '<div class="gz-pay-form__grid">' +
          '<label>نام استاد آلمانی<input name="gt" list="gz-german-teachers" required placeholder="مثلاً نیما طهرانی"></label>' +
          '<label>نوع کلاس<select name="gct">' +
            '<option value="group" selected>گروهی</option>' +
            '<option value="private">خصوصی</option>' +
          '</select></label>' +
          '<label>سطح<select name="glv">' +
            '<option value="A1" selected>A1</option>' +
            '<option value="A2">A2</option>' +
            '<option value="B1">B1</option>' +
            '<option value="B2">B2</option>' +
          '</select></label>' +
          '<label>تعداد جلسات<input name="gs" type="number" min="0" value="1" style="font-variant-numeric:tabular-nums;"></label>' +
          '<label>نرخ هر جلسه (تومان)<input name="gr" type="number" min="0" value="' + defRate + '" style="font-variant-numeric:tabular-nums;"></label>' +
          '<label>مبلغ کل (تومان)<input name="ga" type="number" min="0" value="' + defRate + '" style="font-variant-numeric:tabular-nums;"></label>' +
          '<label>ترم / ماه<input name="gm" required value="' + esc(defaultTerm) + '" placeholder="مثلاً Fall 3"></label>' +
          '<label>توضیحات<input name="gn" placeholder="اختیاری (خالی=نوع کلاس و سطح)"></label>' +
          '<label>وضعیت<select name="gst">' +
            '<option value="unpaid" selected>در انتظار پرداخت</option>' +
            '<option value="paid">پرداخت شده</option>' +
          '</select></label>' +
        '</div>' +
        '<div id="gz-german-rate-hint" style="margin:8px 0 4px;font-size:0.8rem;color:#93c5fd;font-variant-numeric:tabular-nums;">نرخ پایه گروهی سطح <bdi>A1</bdi>: ۳۳۰,۰۰۰ تومان</div>' +
        '<div class="gz-pay-actions">' +
          '<button type="button" class="gz-pay-btn gz-pay-btn--ghost" data-pay="german-cancel">انصراف</button>' +
          '<button type="submit" class="gz-pay-btn"' + (submitting ? ' disabled' : '') + '>' + (submitting ? 'در حال ذخیره...' : 'ذخیره فیش آلمانی') + '</button>' +
        '</div>' +
      '</form>'
    );
  }

  function germanPane() {
    var q = headerSearch().toLowerCase();
    var roster = buildGermanRosterCards().filter(function (item) {
      return !q || item.key.toLowerCase().indexOf(q) !== -1;
    });
    var rows = !q ? germanSalaries : germanSalaries.filter(function (s) {
      return (String(s.teacherName || '') + ' ' + String(s.manualTerm || '')).toLowerCase().indexOf(q) !== -1;
    });
    var total = rows.reduce(function (sum, s) { return sum + (Number(s.amount) || 0); }, 0);
    var ctlStyle = 'background:#0c0f18;border:1px solid rgba(255,255,255,0.13);color:#f8fafc;border-radius:9px;padding:6px 8px;font-size:0.8rem;font-variant-numeric:tabular-nums;min-height:36px;';

    var rosterHtml = '<div class="gz-pay-cards">' + roster.map(function (item) {
      var d = item.draft;
      var kEsc = esc(item.key);
      var myCls = germanClasses.filter(function (c) { return normFa(c.teacherName) === item.key; });
      var clsTotal = myCls.reduce(function (sum, c) {
        var r = Number(c.ratePerSession) || resolveGermanRate(c.teacherName, c.classType, c.level).rate;
        return sum + ((Number(c.sessionsCount) || 0) * r);
      }, 0);
      var issuedTotal = item.issued.reduce(function (sum, s) {
        return sum + (Number(s.amount) || 0);
      }, 0);
      var displayTotal = clsTotal > 0 ? clsTotal : issuedTotal;
      var isAdding = germanAddClassTeacher === item.key;
      var defAddRate = resolveGermanRate(d.teacherName, 'group', 'A1').rate;

      var clsListHtml = myCls.length
        ? '<div style="width:100%;margin-top:8px;border-top:1px solid rgba(255,255,255,0.07);padding-top:8px;display:flex;flex-direction:column;gap:6px;">' +
            myCls.map(function (c) {
              var r = Number(c.ratePerSession) || resolveGermanRate(c.teacherName, c.classType, c.level).rate;
              var s = Number(c.sessionsCount) || 0;
              var sub = s * r;
              var ctFa = c.classType === 'private' ? 'خصوصی' : 'گروهی';
              return (
                '<div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px;background:rgba(15,23,42,0.55);border:1px solid rgba(255,255,255,0.07);border-radius:10px;padding:7px 10px;font-size:0.81rem;font-variant-numeric:tabular-nums;">' +
                  '<div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">' +
                    '<span style="color:#f8fafc;font-weight:700;">' + ctFa + ' <bdi>' + esc(c.level) + '</bdi></span>' +
                    (c.title ? ('<span style="color:#94a3b8;">(' + esc(c.title) + ')</span>') : '') +
                    '<span style="color:#64748b;">• نرخ ' + money(r) + ' ت</span>' +
                  '</div>' +
                  '<div style="display:flex;align-items:center;gap:6px;">' +
                    '<button type="button" data-pay="german-cls-step" data-cid="' + esc(c.id) + '" data-delta="-1" style="' + ctlStyle + 'min-height:28px;padding:2px 9px;cursor:pointer;">−</button>' +
                    '<strong style="min-width:56px;text-align:center;">' + s + ' جلسه</strong>' +
                    '<button type="button" data-pay="german-cls-step" data-cid="' + esc(c.id) + '" data-delta="1" style="' + ctlStyle + 'min-height:28px;padding:2px 9px;cursor:pointer;">+</button>' +
                    '<strong style="min-width:96px;text-align:left;color:#6ee7b7;">' + money(sub) + ' ت</strong>' +
                    '<button type="button" data-pay="german-cls-del" data-cid="' + esc(c.id) + '" title="حذف کلاس" style="background:rgba(239,68,68,0.14);border:1px solid rgba(239,68,68,0.3);color:#fca5a5;border-radius:7px;padding:3px 8px;font-size:0.75rem;cursor:pointer;">✕</button>' +
                  '</div>' +
                '</div>'
              );
            }).join('') +
          '</div>'
        : '';

      var addFormHtml = isAdding
        ? '<form data-pay="german-class-form" data-gkey="' + kEsc + '" style="width:100%;margin-top:8px;padding-top:8px;border-top:1px dashed rgba(255,255,255,0.1);display:flex;flex-wrap:wrap;gap:6px;align-items:center;">' +
            '<select name="ct" style="' + ctlStyle + '"><option value="group" selected>گروهی</option><option value="private">خصوصی</option></select>' +
            '<select name="lv" dir="ltr" style="' + ctlStyle + '"><option value="A1" selected>A1</option><option value="A2">A2</option><option value="B1">B1</option><option value="B2">B2</option></select>' +
            '<input name="ttl" placeholder="نام کلاس (اختیاری)" style="' + ctlStyle + 'flex:1;min-width:120px;">' +
            '<input name="sess" type="number" min="0" value="10" placeholder="جلسه" title="تعداد جلسات" style="' + ctlStyle + 'width:72px;text-align:center;">' +
            '<input name="rate" type="number" min="0" value="' + defAddRate + '" placeholder="نرخ" title="نرخ هر جلسه" style="' + ctlStyle + 'width:108px;text-align:center;">' +
            '<button type="submit" class="gz-pay-btn" style="padding:7px 12px;font-size:0.79rem;">ثبت کلاس</button>' +
          '</form>'
        : '';

      return (
        '<article class="gz-pay-card" style="flex-direction:column;align-items:stretch;gap:6px;">' +
          '<div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;width:100%;">' +
            '<div>' +
              '<strong>' + esc(d.teacherName) + '</strong>' +
              '<p style="margin:2px 0 0;font-size:0.78rem;color:#94a3b8;">' +
                (myCls.length ? (myCls.length + ' کلاس در این ترم') : (item.studentCount > 0 ? (item.studentCount + ' زبان‌آموز • هنوز کلاسی تعریف نشده') : 'هنوز کلاسی تعریف نشده')) +
                (item.issued.length > 0 ? (' • ' + item.issued.length + ' فیش صادرشده') : '') +
              '</p>' +
              remarkPreviewHtml('german', d.teacherName, 'استاد آلمانی ' + d.teacherName) +
            '</div>' +
            '<div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;">' +
              '<b style="font-variant-numeric:tabular-nums;">' + money(displayTotal) + ' <small>تومان</small></b>' +
              remarkBtnHtml('german', d.teacherName, 'استاد آلمانی ' + d.teacherName, true) +
              '<button type="button" class="gz-pay-btn gz-pay-btn--ghost" data-pay="german-add-class-toggle" data-gkey="' + kEsc + '" style="padding:6px 11px;font-size:0.78rem;">' + (isAdding ? 'بستن' : '+ کلاس') + '</button>' +
              '<button type="button" class="gz-pay-btn" data-pay="german-manual" data-gkey="' + kEsc + '" style="padding:6px 12px;font-size:0.78rem;">+ فیش دستی</button>' +
              (myCls.length ? '<button type="button" class="gz-pay-btn" data-pay="german-issue-classes" data-gkey="' + kEsc + '" style="padding:6px 12px;font-size:0.78rem;"' + (submitting ? ' disabled' : '') + '>صدور از کلاس</button>' : '') +
            '</div>' +
          '</div>' +
          clsListHtml +
          addFormHtml +
        '</article>'
      );
    }).join('') + '</div>';

    var issuedHtml = rows.length
      ? '<div style="margin-top:18px;">' +
          '<h4 style="margin:0 0 10px;font-size:0.9rem;color:#cbd5e1;">فیش‌های صادرشده این ترم</h4>' +
          '<div class="gz-pay-cards">' + rows.map(function (s) {
            var isDelConfirm = germanDelConfirmId === String(s.id);
            return (
              '<article class="gz-pay-card">' +
                '<div>' +
                  '<strong>' + esc(s.teacherName) + '</strong>' +
                  '<p>' + esc(s.manualTerm || 'دپارتمان آلمانی') +
                    (Number(s.sessionsCount) > 0 ? ' • ' + s.sessionsCount + ' جلسه' : '') +
                    (Number(s.ratePerSession) > 0 ? ' × ' + money(s.ratePerSession) + ' ت' : '') +
                    (s.note ? ' • ' + esc(s.note) : '') + '</p>' +
                '</div>' +
                '<div class="gz-pay-card__end">' +
                  '<b>' + money(s.amount) + ' <small>تومان</small></b>' +
                  statusChip(s.status) +
                  '<div class="gz-pay-mini">' +
                    '<button type="button" data-pay="german-toggle" data-id="' + esc(s.id) + '">' + (s.status === 'paid' ? 'برگشت به انتظار' : 'پرداخت شد') + '</button>' +
                    '<button type="button" data-pay="german-del" data-id="' + esc(s.id) + '"' + (isDelConfirm ? ' style="background:rgba(220,38,38,0.28);color:#fca5a5;border-color:rgba(239,68,68,0.5);"' : '') + '>' + (isDelConfirm ? 'تأیید حذف؟' : 'حذف') + '</button>' +
                  '</div>' +
                '</div>' +
              '</article>'
            );
          }).join('') + '</div>' +
        '</div>'
      : '';

    return (
      '<div class="gz-pay-pane">' +
        '<div class="gz-pay-staff-head">' +
          '<div>' +
            '<h3>حقوق اساتید آلمانی</h3>' +
          '</div>' +
          '<button type="button" class="gz-pay-btn" data-pay="german-new">+ استاد جدید</button>' +
        '</div>' +
        germanFormHtml() +
        '<div class="gz-pay-scroll">' +
          rosterHtml +
          issuedHtml +
        '</div>' +
        '<div class="gz-pay-foot"><div>جمع فیش‌های صادرشده آلمانی: <strong>' + money(total) + '</strong> تومان</div></div>' +
      '</div>'
    );
  }

  function render() {
    injectPayrollRedesignCss();
    var el = ensureRoot();
    if (el.hidden) return;
    dropInfoNode();
    el.innerHTML =
      '<div class="gz-pay__inner">' +
        '<div class="gz-pay__head">' +
          '<div>' +
            '<h2>حقوق و دستمزد</h2>' +
            '<p>اساتید انگلیسی از آمار کلاس‌های پنل؛ اساتید آلمانی و کادر با فیش دستی و یادداشت اختصاصی.</p>' +
          '</div>' +
          '<div class="gz-pay__tools">' +
            '<label class="gz-pay-term">' +
              '<span>ترم</span>' +
              '<select id="gz-pay-term">' + termOptionsHtml() + '</select>' +
            '</label>' +
            '<div class="gz-pay-tabs" role="tablist">' +
              '<button type="button" class="' + (tab === TAB_TEACHERS ? 'is-on' : '') + '" data-pay="tab" data-tab="teachers">اساتید انگلیسی</button>' +
              '<button type="button" class="' + (tab === TAB_GERMAN ? 'is-on' : '') + '" data-pay="tab" data-tab="german">اساتید آلمانی</button>' +
              '<button type="button" class="' + (tab === TAB_STAFF ? 'is-on' : '') + '" data-pay="tab" data-tab="staff">حقوق کادر</button>' +
            '</div>' +
          '</div>' +
        '</div>' +
        kpiStripHtml() +
        (notice.text ? '<div class="gz-pay-msg gz-pay-msg--' + esc(notice.type) + '">' + esc(notice.text) + '</div>' : '') +
        (tab === TAB_TEACHERS ? teacherPane() : (tab === TAB_GERMAN ? germanPane() : staffPane())) +
        infoOverlayHtml() +
      '</div>';
    parkInfo();
    el.setAttribute('data-ready', (payFetchDone && !loading) ? '1' : '0');
    if (infoIdx != null && !infoClosing) {
      window.requestAnimationFrame(function () {
        window.requestAnimationFrame(revealInfo);
      });
    }
  }

  function payrollHashActive() {
    try {
      var raw = String(location.hash || '').replace(/^#\/?/, '').split('?')[0].toLowerCase();
      return raw === 'payroll';
    } catch (e) {
      return false;
    }
  }

  function persistPayroll() {
    try {
      return (sessionStorage.getItem('gz-acc-section') || localStorage.getItem('gz-acc-section')) === 'payroll';
    } catch (e) {
      return false;
    }
  }

  function wantPayroll() {
    return payrollHashActive() || persistPayroll();
  }

  function prefetchPayroll() {
    if (!isManager() || !wantPayroll()) return;
    if (!teachers.length) loading = true;
    loadTermsThen(function () {
      var saved = savedTermId();
      if (saved && terms.some(function (t) { return String(t.id) === String(saved); })) {
        termId = String(saved);
      } else if (!termId) {
        termId = pickTermId(terms);
      }
      loadTeachers(false);
      if (!staff.length) loadStaff();
    });
  }

  function reactPayrollVisible() {
    var main = document.querySelector('#root main');
    var text = (main && main.textContent) || '';
    return /حقوق و دستمزد/.test(text) && /New payslip|فیش‌های قانونی/.test(text);
  }

  function isManager() {
    if (loggedIn()) return true;
    var aside = document.querySelector('#root aside');
    var text = (aside && aside.textContent) || '';
    return /دسترسی:\s*مدیر/.test(text);
  }

  function navReady() {
    return document.querySelectorAll('#root aside button').length > 0;
  }

  function sync() {
    if (document.documentElement.classList.contains('gz-books-open')) {
      if (lastPayroll) {
        lastPayroll = false;
        misses = 0;
        show(false);
      }
      return;
    }
    var on = reactPayrollVisible()
      || ((payrollHashActive() || payrollNavActive() || persistPayroll() || (!navReady() && persistPayroll())) && isManager());
    if (document.documentElement.classList.contains('gz-booting') && isManager() && wantPayroll()) {
      on = true;
    }
    if (on) {
      misses = 0;
      if (!lastPayroll) {
        lastPayroll = true;
        if (!teachers.length) loading = true;
        show(true);
        loadTermsThen(function () {
          var saved = savedTermId();
          if (saved && terms.some(function (t) { return String(t.id) === String(saved); })) {
            termId = String(saved);
          } else if (!termId) {
            termId = pickTermId(terms);
          }
          loadTeachers(false);
          if (!staff.length) loadStaff();
          loadRemarks(false);
        });
      } else {
        parkRoot();
      }
      return;
    }
    if (lastPayroll) {
      lastPayroll = false;
      misses = 0;
      show(false);
      return;
    }
  }

  function ready(fn) {
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fn);
    else fn();
  }

  ready(function () {
    ensureRoot();
    prefetchPayroll();
    sync();
    setInterval(sync, 400);
    window.addEventListener("gz-section-change", sync);
    window.addEventListener('hashchange', sync);
    window.addEventListener('gz-app-ready', function () {
      if (!lastPayroll) return;
      parkRoot();
      render();
    });
    window.addEventListener('pagehide', function () { flushRateSaves(); });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && remarkModalEl) {
        e.preventDefault();
        closeRemarkModal();
        return;
      }
      if (e.key === 'Escape' && infoIdx != null) {
        e.preventDefault();
        closeInfo();
      }
    });
    document.addEventListener('input', function (e) {
      if (!e.target || e.target.closest('#root header') == null) return;
      window.clearTimeout(searchTimer);
      searchTimer = window.setTimeout(function () {
        if (lastPayroll) render();
      }, 120);
    });
  });
})();
