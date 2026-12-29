/* Visit Management Portal — interface behaviour.
   Progressive enhancement only: every form still works without JavaScript. */
(function () {
  'use strict';

  var $  = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  /* Generic: close buttons inside dialogs */
  $$('[data-close]').forEach(function (b) {
    b.addEventListener('click', function () { b.closest('dialog').close(); });
  });

  /* Day selector submits on change (a button is provided inside <noscript>) */
  $$('[data-autosubmit]').forEach(function (s) {
    s.addEventListener('change', function () { s.form.submit(); });
  });

  /* One hour group open at a time */
  $$('.hour').forEach(function (h) {
    h.addEventListener('toggle', function () {
      if (h.open) $$('.hour[open]').forEach(function (o) { if (o !== h) o.open = false; });
    });
  });

  /* ---------- Administration ---------- */
  var preview = $('#attachment-modal');
  if (preview) {
    $$('.preview').forEach(function (b) {
      b.addEventListener('click', function () {
        $('iframe', preview).src = b.dataset.url;
        $('#download-file').href = b.dataset.url + '&download=1';
        $('#open-file').href = b.dataset.url;
        preview.showModal();
      });
    });
    preview.addEventListener('close', function () { $('iframe', preview).src = 'about:blank'; });
  }

  /* In-page confirmation; lock from the very first click. */
  var confirmBox = $('#confirm-modal');
  if (confirmBox) {
    var pending = null, confirming = false;
    var confirmOk=$('#confirm-ok'), confirmCancel=$('#confirm-cancel');
    $$('[data-confirm]').forEach(function (b) {
      b.addEventListener('click', function (e) {
        e.preventDefault();
        if(confirming || b.form.dataset.submitting==='1')return;
        pending = b;
        $('#confirm-text').textContent = b.dataset.confirm;
        confirmOk.textContent = b.dataset.confirmLabel || 'تأكيد';
        confirmBox.showModal();
        confirmCancel.focus();
      });
    });
    confirmCancel.addEventListener('click', function () { if(!confirming){confirmBox.close();pending=null;} });
    confirmBox.addEventListener('cancel',function(event){if(confirming)event.preventDefault();else pending=null;});
    confirmOk.addEventListener('click', function () {
      var b=pending;
      if(confirming || !b || !b.form)return;
      if(!b.form.checkValidity()){confirmBox.close();b.form.reportValidity();return;}
      confirming=true;pending=null;
      confirmOk.disabled=true;confirmCancel.disabled=true;confirmOk.textContent='جارٍ التأكيد…';
      b.form.requestSubmit(b);
    });
  }

  // Other POST forms (admin/login) also block consecutive submits. Preserve the
  // submitter's name/value before disabling it. The public booking has its own
  // recoverable AJAX flow and idempotent database receipt.
  $$('form[method="post"]').forEach(function(form){
    if(form.id==='booking-form')return;
    form.addEventListener('submit',function(event){
      if(form.dataset.submitting==='1'){event.preventDefault();return;}
      var submitter=event.submitter;
      if(submitter && submitter.name==='decision' && submitter.value==='approved'){
        try {
          var name='meetingApprovalWa'+Date.now();
          var win=window.open('about:blank',name);
          if(win){
            sessionStorage.setItem('meeting.approval.window',name);
            var d=win.document;
            d.documentElement.lang='ar';d.documentElement.dir='rtl';
            d.title='جارٍ اعتماد الطلب';
            var meta=d.createElement('meta');meta.name='viewport';meta.content='width=device-width, initial-scale=1';d.head.appendChild(meta);
            var style=d.createElement('style');
            style.textContent='*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:20px;background:#15392e;font-family:Tahoma,Arial,sans-serif;color:#173e32}main{width:100%;max-width:460px;background:#fffdf7;border:1px solid #c5aa72;border-top:5px solid #bca16a;border-radius:20px;padding:36px 24px;text-align:center;box-shadow:0 20px 60px #0003}h1{font-size:23px;line-height:1.6;margin:20px 0 10px}p{font-size:15px;line-height:1.9;color:#53645b}small{display:block;color:#806738;line-height:1.8}.spinner{width:54px;height:54px;border:4px solid #e9dfc9;border-top-color:#927641;border-radius:50%;margin:auto;animation:spin 1s linear infinite}@keyframes spin{to{transform:rotate(360deg)}}@media(prefers-reduced-motion:reduce){.spinner{animation:none}}';
            d.head.appendChild(style);
            d.body.innerHTML='<main role="status" aria-live="polite"><small>لجنة مكافحة الكسب غير المشروع</small><div class="spinner" aria-hidden="true" style="margin-top:24px"></div><h1>جارٍ اعتماد الطلب</h1><p>يرجى الانتظار ريثما تتم معالجة الموافقة وتجهيز إشعار واتساب.</p><small>لا تغلق هذه النافذة. إذا لم يفتح واتساب، ارجع إلى لوحة الإدارة وتحقق من حالة الطلب قبل إعادة المحاولة.</small></main>';
          }
        } catch (_) {}
      }

      form.dataset.submitting='1';
      form.setAttribute('aria-busy','true');
      if(submitter && submitter.name){
        var hidden=document.createElement('input');hidden.type='hidden';hidden.name=submitter.name;hidden.value=submitter.value;
        form.appendChild(hidden);
      }
      $$('button[type="submit"],button:not([type]),input[type="submit"]',form).forEach(function(button){
        if(button===submitter){if(button.tagName==='INPUT')button.value='جارٍ التأكيد…';else button.textContent='جارٍ التأكيد…';}
        button.disabled=true;
      });
    });
  });
  window.addEventListener('pageshow',function(event){
    if(event.persisted && $('form[data-submitting="1"]'))location.reload();
  });

  /* ---------- Schedule creation ---------- */
  var week = $('#schedule-week');
  if (week) {
    var boxes = $$('[name="weekdays[]"]');
    var savedDays = JSON.parse(week.dataset.savedDays || '[]');
    var syncDates = function () {
      var base = new Date(week.value + 'T00:00:00Z');
      $$('[data-weekday]').forEach(function (el) {
        var d = new Date(base.getTime() + Number(el.dataset.weekday) * 86400000).toISOString().slice(0, 10);
        el.textContent = d;
        el.classList.add('ltr');
        var box = el.closest('label').querySelector('input');
        box.disabled = d < week.dataset.today;
        box.checked = !box.disabled && savedDays.indexOf(d) > -1;
      });
    };
    week.addEventListener('change', syncDates);
    syncDates();
    var duration=$('#duration'), durationError=$('#duration-error');
    if(duration && durationError){
      function checkDuration(){
        var value=duration.value.replace(/[٠-٩۰-۹]/g,function(c){var code=c.charCodeAt(0);return String(code>0x6ef?code-0x6f0:code-0x660);});
        if(duration.value!==value)duration.value=value;
        var valid=/^[0-9]+$/.test(value) && Number(value)>=5 && Number(value)<=240;
        var message=valid?'':'مدة الزيارة يجب أن تكون بين 5 و240 دقيقة.';
        duration.setCustomValidity(message);durationError.textContent=message;durationError.hidden=valid;
        if(valid)duration.removeAttribute('aria-invalid');else duration.setAttribute('aria-invalid','true');
        return valid;
      }
      duration.addEventListener('input',checkDuration);
      duration.addEventListener('invalid',checkDuration);
      duration.addEventListener('blur',checkDuration);
      // Capture before the generic form lock, including keyboard submission.
      duration.form.addEventListener('submit',function(event){if(!checkDuration()){event.preventDefault();event.stopImmediatePropagation();duration.focus();}},true);
    }
  }

  try {
    var waLink=$('#approval-whatsapp');
    var waName=sessionStorage.getItem('meeting.approval.window');
    sessionStorage.removeItem('meeting.approval.window');
    if(waName && /^meetingApprovalWa[0-9]+$/.test(waName)){
      var waWin=window.open('',waName);
      if(waWin){
        if(waLink){waWin.opener=null;waWin.location.replace(waLink.href);}
        else waWin.close();
      }
    }
  } catch (_) { /* The visible link remains available if the browser blocks the tab. */ }

  /* Move focus to the status message after a redirect or error */
  var notice = $('#page-notice');
  if (notice && !notice.hidden && !$('#booking-app')) notice.focus();
})();
