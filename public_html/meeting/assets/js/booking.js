/* Public booking: progressive enhancement; PHP remains authoritative. */
(function () {
    'use strict';
    var app = document.getElementById('booking-app');
    if (!app || app.dataset.bookingController==='v37') return;
    app.dataset.bookingController='v37';
    document.body.classList.add('booking-js');
    var $ = function (selector, root) { return (root || document).querySelector(selector); };
    var $$ = function (selector, root) { return Array.from((root || document).querySelectorAll(selector)); };
    var draftKey = 'meeting.booking.draft.v33', completedKey = 'meeting.booking.completed.v33';
    function getStored(key) { try { return JSON.parse(sessionStorage.getItem(key) || 'null'); } catch (_) { return null; } }
    function writeStored(key, value) { try { sessionStorage.setItem(key, JSON.stringify(value)); return true; } catch (_) { return false; } }
    var priorDraft = getStored(draftKey);
    var completed = getStored(completedKey);
    var scope = app.dataset.draftScope;
    if (app.dataset.receiptToken) {
        try {
            if (priorDraft && priorDraft.token === app.dataset.receiptToken && priorDraft.scope === scope) sessionStorage.removeItem(draftKey);
            writeStored(completedKey,{scope:scope,token:app.dataset.receiptToken});
        } catch (_) {}
        return;
    }
    var choose = $('#choose-stage'), details = $('#details-stage');
    if (!choose || !details) return;
    var readyForDraft = false;
    var form = $('#booking-form'), name=$('#b-name'),phone=$('#b-phone'),email=$('#b-email'),reason=$('#b-reason'),file=$('#b-file');
    var slotInput=$('#slotid'), requestKey=$('#request-key'), send=$('#send-booking');
    var fields={name:name,phone:phone,email:email,reason:reason,attachment:file};
    var pending = false, sending = false, needsAttachment = false, draftSaved = false, leavingForDay = false, retrySubmission = false;
    var lastIssue = null, submissionIssueVerified = false; // Distinguish server faults from a genuine interruption.
    var draftNote=$('#draft-note'), attachmentRecovery=$('#attachment-recovery');
    var card=$('#connection-card'), retry=$('#connection-retry'), connectionTitle=$('#connection-title'), connectionMessage=$('#connection-message');
    var notice=$('#page-notice'), connectionTimer, sendTimer, probePromise=null, navigationTarget=null, sessionExpired=false;
    var digitMap={'٠':'0','١':'1','٢':'2','٣':'3','٤':'4','٥':'5','٦':'6','٧':'7','٨':'8','٩':'9','۰':'0','۱':'1','۲':'2','۳':'3','۴':'4','۵':'5','۶':'6','۷':'7','۸':'8','۹':'9'};
    function digits(value) { return value.replace(/[٠-٩۰-۹]/g,function(c){return digitMap[c];}); }
    function persistDraft() {
        if (!readyForDraft || leavingForDay) return;
        draftSaved = writeStored(draftKey,{
            scope:scope,token:requestKey.value,day:app.dataset.day,slot:slotInput.value,stage:Number(app.dataset.stage),
            name:name.value,phone:phone.value,email:email.value,reason:reason.value,
            hadAttachment:!!file.files[0] || needsAttachment,pending:pending,issue:pending?lastIssue:null
        });
        if (draftSaved && draftNote.hidden && [name,phone,email,reason].some(function(input){return !!input.value;})) {
            draftNote.hidden=false;draftNote.textContent='تُحفظ بياناتك تلقائياً في هذا التبويب حتى إرسال الطلب.';
        }
        if (!draftSaved) {
            draftNote.hidden=false;
            draftNote.textContent='متصفحك لا يسمح بحفظ المسودة. اترك هذه الصفحة مفتوحة كي لا تفقد بياناتك.';
        }
    }
    function setNotice(message) { notice.textContent=message || ''; notice.hidden=!message; }
    function fieldError(key,message) {
        var node=$('#error-'+key), control=fields[key];
        if (!node) return;
        node.textContent=message || ''; node.hidden=!message;
        if(control) {
            if(message) control.setAttribute('aria-invalid','true');
            else control.removeAttribute('aria-invalid');
        }
    }
    function showRecovery() { attachmentRecovery.hidden=!needsAttachment; }
    function updateUrl(stage) {
        try {
            var url = new URL(location.href);
            url.searchParams.delete('receipt');
            if (app.dataset.day) url.searchParams.set('day',app.dataset.day);
            if (stage===2 && slotInput.value) url.searchParams.set('slot',slotInput.value);
            else url.searchParams.delete('slot');
            history.replaceState(null,'',url.pathname+url.search);
        } catch (_) {}
    }
    var candidates = $$('[data-slot]');
    var entries = $$('.mobile-slot');
    var continueButton = $('#continue-booking'), more = $('#more-slots'), legend = $('#status-legend');
    var selected = candidates.find(function (s) { return s.dataset.slot === $('#slotid').value; }) || null;
    var filter = candidates.length ? 'available' : 'all', limit = 6;
    function resizeStage(stage, focus) {
        choose.hidden = stage !== 1;
        details.hidden = stage !== 2;
        app.dataset.stage = String(stage);
        $$('[data-progress]').forEach(function (step) {
            var n = Number(step.dataset.progress);
            step.classList.toggle('reached', n <= stage);
            if (n === stage) step.setAttribute('aria-current', 'step');
            else step.removeAttribute('aria-current');
        });
        if (readyForDraft) { updateUrl(stage); persistDraft(); }
        if (focus) {
            window.scrollTo({ top: 0, behavior: 'instant' });
            $(stage === 1 ? '#choose-title' : '#details-title').focus({ preventScroll: true });
        }
    }

    function updateSlots() {
        var visible = entries.filter(function (el) { return filter === 'all' || el.dataset.state === 'available'; });
        entries.forEach(function (el) {
            var index = visible.indexOf(el);
            el.hidden = index === -1 || (index >= limit && el !== selected);
        });
        $$('[data-filter]').forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.filter === filter)); });
        if (legend) legend.hidden = filter !== 'all';
        if (more) {
            more.hidden = visible.length <= limit || visible.slice(limit).every(function(s){return s===selected;});
        }
    }
    function selectSlot(slot) {
        if (!slot) return;
        selected = slot;
        candidates.forEach(function (candidate) {
            var active = candidate === slot;
            candidate.classList.toggle('is-selected', active);
            candidate.setAttribute('aria-label', candidate.dataset.time + (active ? ' تم الاختيار' : ' متاح للحجز'));
            if (active) candidate.setAttribute('aria-current','true');
            else candidate.removeAttribute('aria-current');
            var label = $('[data-slot-label]',candidate);
            if (label) label.textContent = active ? 'تم الاختيار' : 'متاح';
        });
        $('#slotid').value = slot.dataset.slot;
        $('#summary-date').textContent = slot.dataset.date;
        $('#summary-time').textContent = slot.dataset.time;
        $('#summary-duration').textContent = slot.dataset.duration + ' دقيقة';
        $('#summary-duration').hidden = false;
        $('#chosen-date').textContent = slot.dataset.date;
        $('#chosen-time').textContent = slot.dataset.time;
        continueButton.disabled = false;
        var quick = $('.quick-slot'), quickAction = $('#quick-action');
        if (quick && quickAction) quickAction.textContent = quick.dataset.selectId === slot.dataset.slot ? 'تم الاختيار' : 'اختيار';
        updateSlots();
        if(readyForDraft){fieldError('id','');persistDraft();}
    }
    $$('[data-select-id]').forEach(function (link) {
        link.addEventListener('click', function (event) {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0) return;
            var slot = candidates.find(function (candidate) { return candidate.dataset.slot === link.dataset.selectId; });
            if (!slot) return;
            event.preventDefault();
            if(pending || sending){checkConnection(false);return;}
            selectSlot(slot);
        });
    });
    $$('[data-filter]').forEach(function (button) {
        button.addEventListener('click', function () { filter = button.dataset.filter; limit = 6; updateSlots(); });
    });
    if (more) more.addEventListener('click', function () { limit += 8; updateSlots(); });
    if (continueButton) continueButton.addEventListener('click', function () {
        if (selected && !pending && !sending) resizeStage(2, true);
    });
    $('#edit-slot').addEventListener('click', function (event) {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0) return;
        event.preventDefault(); if(!pending && !sending) resizeStage(1, true);
    });
    if (selected) selectSlot(selected);
    else updateSlots();
    var dateRail = $('.date-rail'), activeDay = $('.date-card.is-selected');
    if (dateRail && activeDay) activeDay.scrollIntoView({block:'nearest',inline:'nearest',behavior:'instant'});

    // Calendar: local rendering from server-provided day availability.
    var sheet = $('#calendar-sheet'), openCalendar = $('#open-calendar');
    if (sheet && openCalendar) {
        var counts = JSON.parse($('#calendar-data').textContent);
        var months = ['كانون الثاني','شباط','آذار','نيسان','أيار','حزيران','تموز','آب','أيلول','تشرين الأول','تشرين الثاني','كانون الأول'];
        var weekdays = ['أحد','اثنين','ثلاثاء','أربعاء','خميس','جمعة','سبت'];
        var dates = Object.keys(counts).sort();
        function serial(date) { var p = date.split('-'); return Number(p[0])*12 + Number(p[1])-1; }
        var shown = serial(sheet.dataset.day), min = serial(dates[0]), max = serial(dates[dates.length - 1]);
        var calendarChosen = sheet.dataset.day;
        var grid = $('#calendar-grid'), caption = $('#calendar-selected'), apply = $('#apply-calendar');
        function renderCalendar() {
            var year = Math.floor(shown/12), month = shown%12, start = new Date(Date.UTC(year,month,1)).getUTCDay();
            var length = new Date(Date.UTC(year,month+1,0)).getUTCDate();
            $('#calendar-month').textContent = months[month] + ' ' + year;
            $('#month-prev').disabled = shown<=min;
            $('#month-next').disabled = shown>=max;
            grid.replaceChildren();
            weekdays.forEach(function (label) { var el=document.createElement('span');el.className='weekday';el.textContent=label;grid.append(el); });
            for(var i=0;i<start;i++) grid.append(document.createElement('span'));
            for(var n=1;n<=length;n++) {
                (function(dayNumber){
                    var iso = year + '-' + String(month+1).padStart(2,'0') + '-' + String(dayNumber).padStart(2,'0');
                    var button = document.createElement('button');
                    button.type='button';
                    button.textContent=String(dayNumber);
                    button.disabled = !(counts[iso]>0);
                    button.classList.toggle('active',iso===calendarChosen);
                    button.setAttribute('aria-label',iso + (counts[iso]>0 ? '، '+counts[iso]+' مواعيد متاحة' : '، غير متاح'));
                    button.setAttribute('aria-pressed',String(iso===calendarChosen));
                    button.addEventListener('click',function(){calendarChosen=iso;renderCalendar();var active=grid.querySelector('.active');if(active)active.focus();});
                    grid.append(button);
                })(n);
            }
            caption.textContent=calendarChosen ? calendarChosen + ' — ' + (counts[calendarChosen]||0) + ' مواعيد متاحة' : 'اختر تاريخاً متاحاً';
            apply.disabled=!(counts[calendarChosen]>0);
        }
        openCalendar.addEventListener('click',function(){calendarChosen=sheet.dataset.day;shown=serial(calendarChosen);renderCalendar();sheet.showModal();});
        $('#close-calendar').addEventListener('click',function(){sheet.close();openCalendar.focus();});
        $('#month-prev').addEventListener('click',function(){if(shown>min){shown--;renderCalendar();}});
        $('#month-next').addEventListener('click',function(){if(shown<max){shown++;renderCalendar();}});
        apply.addEventListener('click',function(){if(counts[calendarChosen]>0){sheet.close();navigateDay('/meeting/?day='+encodeURIComponent(calendarChosen));}});
    }

    // Restore the tab's draft; retry the original token only within its server session.
    if (priorDraft && priorDraft.scope===scope && /^[a-f0-9]{32}$/.test(priorDraft.token||'') &&
        !(completed && completed.scope===scope && completed.token===priorDraft.token)) {
        requestKey.value=priorDraft.token;
        if(app.dataset.serverError!=='1' || ![name,phone,email,reason].some(function(input){return !!input.value;})) {
            ['name','phone','email','reason'].forEach(function(key){
                if(typeof priorDraft[key]==='string') fields[key].value=priorDraft[key];
            });
        }
        pending=priorDraft.pending===true;
        if(pending && priorDraft.issue && ['server','timeout','network','offline'].indexOf(priorDraft.issue.kind)>=0){
            lastIssue={kind:priorDraft.issue.kind,message:String(priorDraft.issue.message||'').slice(0,350)};
        }
        needsAttachment=priorDraft.hadAttachment===true && !file.files[0];
        if(priorDraft.day===app.dataset.day && app.dataset.serverError!=='1') {
            var savedSlot=candidates.find(function(candidate){return candidate.dataset.slot===priorDraft.slot;});
            if(savedSlot && (!selected || selected===savedSlot)) {
                selectSlot(savedSlot);
                if(priorDraft.stage===2) resizeStage(2,false);
            } else if(priorDraft.stage===2 && !selected && priorDraft.slot && !pending) {
                fieldError('id','موعدك السابق لم يعد متاحاً. اختر موعداً جديداً؛ بياناتك محفوظة.');
            }
        }
        if(['name','phone','email','reason'].some(function(key){return !!fields[key].value;})){
            draftNote.textContent='استعدنا بياناتك من هذه الجلسة. يمكنك المتابعة من حيث توقفت.';
            draftNote.hidden=false;
        }
    } else if(priorDraft && priorDraft.scope!==scope) {
        // The same browser tab can outlive a PHP cookie/session. Restore typed
        // text only, never reuse the old scope's pending request token.
        if(![name,phone,email,reason].some(function(input){return !!input.value;})){
            ['name','phone','email','reason'].forEach(function(key){
                if(typeof priorDraft[key]==='string')fields[key].value=priorDraft[key];
            });
        }
        needsAttachment=priorDraft.hadAttachment===true && !file.files[0];
        if([name,phone,email,reason].some(function(input){return !!input.value;})){
            draftNote.hidden=false;
            draftNote.textContent=priorDraft.pending
                ? 'انتهت جلسة الخادم السابقة. استعدنا بياناتك من هذا التبويب، لكن تعذر التحقق من طلبك السابق. تحقق من حالته قبل إرسال طلب جديد.'
                : 'استعدنا بياناتك من هذا التبويب بعد تجديد الجلسة.';
        }
    }
    phone.value=digits(phone.value);
    email.value=digits(email.value);
    readyForDraft=true;
    showRecovery();
    persistDraft();

    function validate(key) {
        var value=fields[key].value.trim(), msg='';
        if(key==='name') {
            if(!value) msg='يرجى إدخال الاسم الكامل.';
            else if(value.split(/\s+/).length<2) msg='يرجى كتابة اسمين على الأقل.';
            else if(Array.from(value).length>150) msg='الاسم المدخل يتجاوز الطول المسموح.';
        } else if(key==='phone') {
            if(!value) msg='يرجى إدخال رقم الهاتف المحمول.';
            else if(!/^09[0-9]{8}$/.test(digits(value))) msg='أدخل رقم موبايل سوري يبدأ بـ 09 ويتكون من 10 أرقام.';
        } else if(key==='email') {
            if(value && (fields.email.validity.typeMismatch || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value) || value.length>254)) msg='البريد الإلكتروني غير صحيح. يرجى التحقق منه.';
        } else if(key==='reason') {
            if(!value) msg='يرجى كتابة سبب الزيارة.';
            else if(Array.from(value).length>3000) msg='سبب الزيارة يتجاوز الطول المسموح.';
        } else if(key==='attachment') {
            var chosen=file.files[0];
            if(needsAttachment && !chosen) msg='أعد اختيار المرفق السابق أو اختر المتابعة بدونه.';
            else if(chosen && chosen.size>2097152) msg='حجم المرفق يتجاوز 2 ميغابايت.';
            else if(chosen && chosen.size===0) msg='المرفق فارغ أو غير صالح.';
            else if(chosen && chosen.type && !/^(image\/(jpeg|png)|application\/pdf)$/.test(chosen.type)) msg='نوع المرفق غير مدعوم. اختر PDF أو JPG أو PNG.';
            else if(chosen && !chosen.type && !/\.(pdf|jpe?g|png)$/i.test(chosen.name)) msg='نوع المرفق غير مدعوم. اختر PDF أو JPG أو PNG.';
        }
        fieldError(key,msg); return !msg;
    }
    form.noValidate=true; // PHP still validates all data if JS is disabled.
    Object.keys(fields).forEach(function(key){
        var input=fields[key];
        input.addEventListener(key==='attachment'?'change':'input',function(){
            if(key==='phone' || key==='email') {
                var old=input.value, converted=digits(old);
                if(old!==converted) {
                    var start=input.selectionStart,end=input.selectionEnd;
                    input.value=converted;
                    try {if(start!==null)input.setSelectionRange(start,end);}catch(_){}
                }
            }
            if(key==='attachment'){needsAttachment=false;showRecovery();validate(key);}
            else if(input.getAttribute('aria-invalid')==='true') validate(key);
            persistDraft();
        });
        if(key!=='attachment')input.addEventListener('blur',function(){
            if(input.value.trim() || input.getAttribute('aria-invalid')==='true') validate(key);
            persistDraft();
        });
    });
    $('#skip-attachment').addEventListener('click',function(){
        needsAttachment=false;showRecovery();fieldError('attachment','');persistDraft();
    });
    function focusError(key){
        if(key==='id') {resizeStage(1,true);return;}
        if(fields[key]){
            if(app.dataset.stage!=='2' && selected)resizeStage(2,false);
            fields[key].focus({preventScroll:true});
            fields[key].scrollIntoView({block:'center',behavior:'smooth'});
        }
    }
    function formValid() {
        var errors=Object.keys(fields).filter(function(key){return !validate(key);});
        if(!slotInput.value || !selected){fieldError('id','يرجى اختيار موعد من المواعيد المتاحة.');focusError('id');return false;}
        if(errors.length){focusError(errors[0]);return false;}
        return true;
    }

    // Connectivity and recovery. No automatic re-submission: an explicit retry can
    // re-submit only after the server confirms the old request did not commit.
    function connectionState(state,title,message,canRetry) {
        clearTimeout(connectionTimer);
        card.hidden=false;card.dataset.state=state;
        connectionTitle.textContent=title;connectionMessage.textContent=message;
        retry.hidden=!canRetry;retry.disabled=false;if(canRetry)retry.textContent='إعادة المحاولة ↻';
        if(state==='restored')connectionTimer=setTimeout(function(){card.hidden=true;},6500);
    }
    function savedText() { return draftSaved?'بياناتك محفوظة في هذه الجلسة.':'بياناتك باقية في الصفحة الحالية.'; }
    function offlineState() {
        connectionState('offline','انقطع الاتصال مؤقتاً',
            (pending?'لم نتحقق بعد من نتيجة الإرسال. ':'')+savedText()+' حاول مجدداً عند توفر الاتصال.',true);
    }
    function faultState(issue, verified) {
        var title=issue.kind==='server'?(pending||verified?'تعذر حفظ الطلب على الخادم':'تعذر الوصول إلى خدمة الحجز'):issue.kind==='timeout'?'تأخر رد الخادم':issue.kind==='offline'?'تم التحقق من حالة الطلب':'تعذر الوصول إلى الخادم';
        var tail=pending?' نحتاج إلى التحقق من نتيجة الطلب قبل إعادة إرساله.':verified?' لم نجد إيصالاً لهذه المحاولة؛ يمكنك إعادة الإرسال من الزر نفسه.':'';
        connectionState(issue.kind==='server'?'server':'slow',title,(issue.message||'لم يصل الرد المتوقع.')+' '+savedText()+tail,pending || !verified);
        if(pending)retry.textContent='التحقق من الطلب ↻';
    }
    function issueFrom(result) {
        var status=result.response.status,info=result.data || {};
        var message=typeof info.message==='string'?info.message.slice(0,250):'';
        if(!message){
            if(status===413)message='رفض الخادم حجم الطلب أو المرفق. تحقق من حجمه وأعد المحاولة.';
            else if(status===403 || status===401)message='رفض الخادم الطلب. قد تكون هناك مشكلة في إعدادات الحماية أو الجلسة.';
            else if(status===429)message='الخادم يحد من عدد المحاولات مؤقتاً. انتظر قليلاً.';
            else if(status>=500)message='حدث خطأ في خدمة الحجز على الخادم، وليس بالضرورة في اتصالك.';
            else message='وصل رد غير متوقع من خدمة الحجز. تحقق من رفع ملفات التحديث وإعدادات الخادم.';
        }
        var code=typeof info.code==='string' && /^[A-Z0-9_]{2,30}$/.test(info.code)?info.code:'';
        var ref=typeof info.ref==='string' && /^[a-f0-9]{8,16}$/.test(info.ref)?info.ref:'';
        var suffix=[status?'HTTP '+status:'',code,ref?'مرجع '+ref:''].filter(Boolean).join(' · ');
        return {kind:'server',message:message+(suffix?' ('+suffix+')':'')};
    }
    function transportIssue(err) {
        if(navigator.onLine===false)return {kind:'offline',message:'انقطع الاتصال قبل وصول الرد.'};
        if(err && err.bookingTimeout)return {kind:'timeout',message:'لم يصل رد الحفظ ضمن المهلة المحددة. قد يكون الخادم مشغولاً أو بطيئاً.'};
        return {kind:'network',message:'لم يصل رد الحفظ. قد يكون الخادم أو مسار الشبكة غير متاح مؤقتاً.'};
    }
    function renderSendButton(text, busy) {
        if(!send)return;
        // A legacy generic submit handler (or a cached older script) can replace
        // all the button's children with text. Never dereference a detached label,
        // missing arrow or missing spinner: those decorations cannot block a POST.
        var label=$('#send-label',send);
        if(label)label.textContent=text;
        else send.textContent=text;
        var spinner=$('.submit-spinner',send), arrow=$('.send-arrow',send);
        if(spinner)spinner.hidden=!busy;
        if(arrow)arrow.hidden=busy;
        send.classList.toggle('booking-button-sending',busy);
    }
    function syncBusy() {
        // The request state is independent of decorative UI. Even a partially
        // updated template must not leave the form locked before fetch begins.
        try {
            if(send)send.disabled=sending || pending || sessionExpired;
            form.setAttribute('aria-busy',String(sending));
            form.classList.toggle('is-sending',sending);
            renderSendButton(sending?'جارٍ التأكيد…':pending?'بانتظار التحقق من الطلب…':sessionExpired?'حدّث الصفحة للمتابعة':'إرسال طلب الزيارة',sending);
            Object.keys(fields).forEach(function(key){if(fields[key])fields[key].disabled=sending;});
            var edit=$('#edit-slot');
            if(edit)edit.setAttribute('aria-disabled',String(pending||sending));
            if(continueButton)continueButton.disabled=!selected || pending || sending;
        } catch(uiError) {
            // Diagnostics do not contain personal form values.
            console.warn('Meeting: optional booking controls could not be updated.',uiError.name);
        }
    }
    function timedFetch(url,options,ms) {
        var controller=new AbortController(), timedOut=false;
        var timer=setTimeout(function(){timedOut=true;controller.abort();},ms);
        options.signal=controller.signal;
        return Promise.resolve().then(function(){return fetch(url,options);}).then(function(response){
            // Preserve HTTP status even when a proxy returns HTML, an empty body or non-JSON.
            return response.json().then(function(data){
                return {response:response,data:data && typeof data==='object'?data:null};
            },function(err){
                if(timedOut || (err && err.name==='TypeError'))throw err;
                return {response:response,data:null};
            });
        }).catch(function(err){
            if(timedOut)throw {bookingTimeout:true};
            throw err;
        }).finally(function(){clearTimeout(timer);});
    }
    function finish(receiptUrl) {
        // Keep the draft until the receipt actually loads. If navigation fails or a
        // reload occurs, we can still recover the same receipt without a new booking.
        clearTimeout(sendTimer);sending=false;pending=true;lastIssue=null;submissionIssueVerified=false;persistDraft();syncBusy();
        renderSendButton('تم التأكيد بنجاح',false);
        connectionState('restored','تم استلام طلبك','نجح إرسال الطلب. جارٍ فتح الإيصال…',false);
        location.assign(receiptUrl);
    }
    function checkConnection(manual) {
        if(sending)return Promise.resolve(false);
        if(sessionExpired) {if(manual){persistDraft();location.reload();}return Promise.resolve(false);}
        if(probePromise)return probePromise;
        if(navigator.onLine===false && !manual){offlineState();return Promise.resolve(false);}
        var wasPending=pending, wasVisible=!card.hidden;
        var previous=lastIssue;
        // Passive connectivity polling must not overwrite a server error with a green banner.
        if(wasPending && previous && previous.kind==='server'){
            connectionState('server','تعذر حفظ الطلب على الخادم',previous.message+' '+savedText()+' جارٍ التحقق من حالة المحاولة…',false);
        } else if(manual || wasPending)connectionState('checking',wasPending?'نتحقق من حالة الطلب…':'نتحقق من الاتصال…','لن نكرر إرسال طلبك.',false);
        var url='/meeting/?connection=1';
        if(wasPending)url+='&request_key='+encodeURIComponent(requestKey.value)+'&scope='+encodeURIComponent(scope||'');
        probePromise=timedFetch(url,{method:'GET',cache:'no-store',credentials:'same-origin',headers:{'Accept':'application/json'}},8000)
            .then(function(result){
                var info=result.data || {};
                if(info.reload){
                    sessionExpired=true;syncBusy();persistDraft();
                    connectionState('server','انتهت صلاحية الجلسة',info.message||'حدّث الصفحة مع الحفاظ على المسودة.',true);
                    retry.textContent='تحديث الصفحة ↻';return false;
                }
                if(!result.response.ok || info.ok!==true){
                    var problem=issueFrom(result);
                    // Preserve the original submission failure; a probe cannot prove it did not commit.
                    if(!lastIssue || lastIssue.kind!=='server')lastIssue=problem;
                    persistDraft();faultState(lastIssue,false);return false;
                }
                if(info.receiptUrl){finish(info.receiptUrl);return true;}
                if(sending || (!wasPending && pending))return true;
                if(wasPending){
                    pending=false;submissionIssueVerified=true;
                    lastIssue=previous || {kind:'timeout',message:'لم يصل رد الحفظ السابق.'};
                    syncBusy();persistDraft();
                    // A missing receipt is not a successful submission. Do not retry the POST automatically.
                    faultState(lastIssue,true);
                    return true;
                }
                if(submissionIssueVerified && lastIssue && !retrySubmission && !navigationTarget){faultState(lastIssue,true);return true;}
                if(manual || wasVisible || !card.hidden)connectionState('restored','تمت إعادة الاتصال','أنت متصل بالخادم من جديد. يمكنك المتابعة من حيث توقفت.',false);
                lastIssue=null;submissionIssueVerified=false;
                if(navigationTarget && !pending && !sending){var target=navigationTarget;navigationTarget=null;goToDay(target);}
                else if(manual && retrySubmission && !needsAttachment && selected && app.dataset.stage==='2'){retrySubmission=false;submitBooking();}
                return true;
            }).catch(function(err){
                var issue=transportIssue(err);
                if(pending && lastIssue && lastIssue.kind==='server'){faultState(lastIssue,false);}
                else if(issue.kind==='offline'){offlineState();}
                else {if(!lastIssue || !pending)lastIssue=issue;faultState(lastIssue,false);}
                persistDraft();return false;
            }).finally(function(){probePromise=null;});
        return probePromise;
    }
    function verifyAfterFailure() {
        // A heartbeat started before submission cannot verify this particular request.
        if(probePromise){
            probePromise.then(function(){if(pending && !sending && !sessionExpired)checkConnection(false);});
        } else checkConnection(false);
    }
    function submitBooking() {
        if(sending || pending || sessionExpired)return;
        setNotice('');
        phone.value=digits(phone.value);email.value=digits(email.value);persistDraft();
        if(!formValid())return;
        if(navigator.onLine===false){retrySubmission=true;lastIssue={kind:'offline',message:'انقطع الاتصال.'};offlineState();return;}
        if(navigationTarget)return;
        retrySubmission=false;lastIssue=null;submissionIssueVerified=false;
        // A text-only form does not need multipart upload: this also avoids
        // unnecessary processing of an empty file by proxies and PHP.
        var hasFile=!!file.files[0], data;
        try {
            data=new FormData(form);
            if(!hasFile && typeof URLSearchParams!=='undefined' && typeof data.forEach==='function'){
                var encoded=new URLSearchParams();
                data.forEach(function(value,key){if(typeof value==='string')encoded.append(key,value);});
                data=encoded;
            }
        } catch(dataError) {
            setNotice('تعذر تجهيز بيانات الطلب. بياناتك محفوظة؛ أعد المحاولة.');
            return;
        }
        pending=true;sending=true;persistDraft();syncBusy();
        card.hidden=true;
        sendTimer=setTimeout(function(){if(sending)connectionState('checking','جارٍ التحقق من الطلب…','قد تستغرق الاستجابة بعض الوقت. لا حاجة إلى الضغط مرة أخرى.',false);},4000);
        timedFetch('/meeting/?booking_submit=1',{method:'POST',body:data,credentials:'same-origin',cache:'no-store',headers:{'X-Booking-Request':'1','Accept':'application/json'}},hasFile?30000:15000)
            .then(function(result){
                var info=result.data || {};
                if(result.response.ok && info.ok===true && typeof info.receiptUrl==='string'){finish(info.receiptUrl);return;}
                if(info.uncertain || result.response.status>=500 || (!info.errors && !info.reload)){
                    clearTimeout(sendTimer);sending=false;pending=true;lastIssue=issueFrom(result);syncBusy();persistDraft();
                    faultState(lastIssue,false);
                    // Verify only the receipt (no second POST) as soon as the server finishes responding.
                    verifyAfterFailure();return;
                }
                clearTimeout(sendTimer);card.hidden=true;sending=false;pending=false;lastIssue=null;syncBusy();persistDraft();
                if(info.reload) {
                    sessionExpired=true;syncBusy();
                    connectionState('server','انتهت صلاحية الجلسة',info.message,true);retry.textContent='تحديث الصفحة ↻';return;
                }
                var errors=info.errors||{};
                Object.keys(errors).forEach(function(key){fieldError(key,errors[key]);});
                if(errors.id){
                    var stale=selected;
                    selected=null;slotInput.value='';if(continueButton)continueButton.disabled=true;
                    if(stale){
                        candidates=candidates.filter(function(el){return el!==stale;});
                        stale.classList.remove('is-selected','free');stale.classList.add('unavailable','pending');
                        stale.removeAttribute('aria-current');stale.removeAttribute('href');stale.setAttribute('aria-disabled','true');
                        stale.dataset.state='pending';
                        var label=$('[data-slot-label]',stale);if(label)label.textContent='غير متاح الآن';
                        var quick=$('.quick-slot');if(quick && quick.dataset.selectId===stale.dataset.slot)quick.hidden=true;
                    }
                    $('#summary-date').textContent='لم يتم اختيار موعد';
                    $('#summary-time').textContent='—';$('#summary-duration').hidden=true;
                    updateSlots();persistDraft();resizeStage(1,true);
                    setNotice(info.message||'اختر موعداً آخر.');
                } else {
                    if(!Object.keys(errors).length)setNotice(info.message||'تعذر إرسال الطلب.');
                    else focusError(Object.keys(errors)[0]);
                }
            }).catch(function(err){
                clearTimeout(sendTimer);sending=false;pending=true;lastIssue=transportIssue(err);syncBusy();persistDraft();
                if(lastIssue.kind==='offline')offlineState();else faultState(lastIssue,false);
                // Immediate status check on a reachable-looking network, never a repeated POST.
                if(navigator.onLine!==false)verifyAfterFailure();
            });
    }
    // Capture at the form before a legacy bubble-phase submit handler can
    // disable/replace the button, submit a second request or cancel this flow.
    form.addEventListener('submit',function(event){
        event.preventDefault();
        event.stopImmediatePropagation();
        submitBooking();
    },true);
    retry.addEventListener('click',function(){checkConnection(true);});
    window.addEventListener('offline',function(){offlineState();});
    window.addEventListener('online',function(){checkConnection(false);});
    window.addEventListener('pageshow',function(event){
        if(event.persisted){
            leavingForDay=false;
            var done=getStored(completedKey);
            if(done && done.scope===scope && done.token===requestKey.value){location.replace('/meeting/?receipt='+encodeURIComponent(done.token));return;}
            var latest=getStored(draftKey);
            if(latest && latest.scope===scope){ location.reload(); return; }
        }
    });
    window.addEventListener('pagehide',persistDraft);
    document.addEventListener('visibilitychange',function(){
        if(document.visibilityState==='hidden')persistDraft();
        else if(pending || (!card.hidden && (!lastIssue || lastIssue.kind!=='server')))checkConnection(false);
    });
    // Verify service availability even where the browser still reports "online".
    setInterval(function(){if(document.visibilityState==='visible' && !sending)checkConnection(false);},20000);
    function goToDay(target){
        persistDraft();
        // Keep the entered fields, but do not resurrect another day's appointment.
        var next=new URL(target,location.href);
        var stored=getStored(draftKey);
        if(stored && stored.scope===scope){stored.day=next.searchParams.get('day')||'';stored.slot='';stored.stage=1;writeStored(draftKey,stored);}
        leavingForDay=true;
        location.assign(target);
    }
    function navigateDay(target){
        if(pending || sending){checkConnection(false);return;}
        navigationTarget=target;
        connectionState('checking','جارٍ تحميل المواعيد…',savedText(),false);
        checkConnection(false);
    }
    $$('.date-card').forEach(function(link){
        link.addEventListener('click',function(event){
            if(event.ctrlKey||event.metaKey||event.shiftKey||event.altKey||event.button!==0)return;
            event.preventDefault();navigateDay(link.href);
        });
    });
    syncBusy();
    if(pending || navigator.onLine===false)checkConnection(false);

    // Keep the action bar above mobile keyboards. On very short viewports it
    // becomes an in-flow control so the user can scroll to every field and button.
    var viewport=window.visualViewport, bar=$('.form-submit-bar');
    function viewportLayout() {
        var offset=viewport?Math.max(0,window.innerHeight-viewport.height-viewport.offsetTop):0;
        var active=document.activeElement, editing=active && /^(INPUT|TEXTAREA)$/.test(active.tagName) && active.type!=='file';
        var height=viewport?viewport.height:window.innerHeight;
        document.body.classList.toggle('booking-keyboard',!!editing && (offset>80 || height<500));
        document.body.classList.toggle('booking-short-viewport',height<300);
        document.documentElement.style.setProperty('--booking-keyboard-offset',offset+'px');
        document.documentElement.style.setProperty('--booking-action-height',(bar.offsetHeight||100)+'px');
        if(editing && app.dataset.stage==='2' && height<600) {
            var rect=active.getBoundingClientRect(), top=viewport?viewport.offsetTop:0;
            var reserve=height<300?12:(bar.offsetHeight||60)+12;
            if(rect.bottom>top+height-reserve || rect.top<top+12)active.scrollIntoView({block:'center',behavior:'instant'});
        }
    }
    if(viewport){viewport.addEventListener('resize',viewportLayout);viewport.addEventListener('scroll',viewportLayout);}
    window.addEventListener('resize',viewportLayout);
    document.addEventListener('focusin',viewportLayout);
    document.addEventListener('focusout',function(){setTimeout(viewportLayout,100);});
    if(window.ResizeObserver)new ResizeObserver(viewportLayout).observe(bar);
    viewportLayout();
})();
