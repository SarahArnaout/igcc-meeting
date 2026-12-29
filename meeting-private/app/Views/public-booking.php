<?php
/** Public, account-free booking. A receipt is shown only in the originating session. */
$monthNames = ['كانون الثاني','شباط','آذار','نيسان','أيار','حزيران','تموز','آب','أيلول','تشرين الأول','تشرين الثاني','كانون الأول'];
function friendlyDate(string $date): string {
    global $weekdays, $monthNames;
    $t = strtotime($date);
    return $weekdays[(int)date('w',$t)].'، '.date('j',$t).' '.$monthNames[(int)date('n',$t)-1].' '.date('Y',$t);
}
function visitMinutes(string $a, string $b): int {
    return max(0,(int)((strtotime('2000-01-01 '.$b)-strtotime('2000-01-01 '.$a))/60));
}
function bookingLink(string $day, ?int $slot=null): string {
    $q=['day'=>$day]; if ($slot!==null) $q['slot']=$slot;
    return '/meeting/?'.http_build_query($q);
}
$receipt = !empty($bookingReceipt);
$fieldErrors = $fieldErrors ?? [];
function bookingFieldError(string $field): string {
    global $fieldErrors;
    $msg = $fieldErrors[$field] ?? '';
    return '<span class="booking-field-error" id="error-'.e($field).'" aria-live="polite"'.($msg === ''?' hidden':'').'>'.e($msg).'</span>';
}
function bookingInvalid(string $field): string {
    global $fieldErrors;
    return isset($fieldErrors[$field]) ? ' aria-invalid="true"' : '';
}
$step = $receipt ? 3 : ($selectedSlot ? 2 : 1);
$now = date('Y-m-d H:i');
$available = array_values(array_filter($slots, fn($s)=>$s['status']==='available' && $s['day'].' '.$s['start']>$now));
$nearest = $available[0] ?? null;
$monthTitle = $day ? $monthNames[(int)date('n',strtotime($day))-1].' '.date('Y',strtotime($day)) : $monthNames[(int)date('n')-1].' '.date('Y');
require ROOT.'/app/Views/partials/header.php';
?>
<div class="booking-shell" id="booking-app" data-stage="<?= $step ?>" data-day="<?= e($day) ?>" data-draft-scope="<?= e($draftScope) ?>" data-receipt-token="<?= $receipt?e($receiptToken):'' ?>" data-server-error="<?= $error?'1':'0' ?>">
    <section class="connection-card" id="connection-card" data-state="checking" hidden aria-label="حالة الاتصال">
        <span class="connection-symbol" aria-hidden="true"><i></i><i></i><i></i><b></b></span>
        <div class="connection-copy" role="status" aria-live="polite" aria-atomic="true">
            <strong id="connection-title"></strong>
            <p id="connection-message"></p>
        </div>
        <button type="button" class="connection-retry" id="connection-retry" hidden>إعادة المحاولة <span aria-hidden="true">↻</span></button>
    </section>
    <ol class="booking-progress" aria-label="مراحل طلب الزيارة">
        <?php foreach (['اختيار الموعد','بيانات الزيارة','إرسال الطلب'] as $i=>$text): ?>
            <li class="<?= $i+1<=$step ? 'reached' : '' ?>" <?= $step===$i+1 ? 'aria-current="step"' : '' ?> data-progress="<?= $i+1 ?>"><?= e($text) ?></li>
        <?php endforeach ?>
    </ol>

    <div class="notice notice-error booking-error" role="alert" id="page-notice" tabindex="-1" <?= $error?'':'hidden' ?>><?= e($error) ?></div>

    <?php if ($receipt): ?>
        <section class="receipt" aria-labelledby="receipt-title">
            <div class="receipt-check" aria-hidden="true">✓</div>
            <h1 id="receipt-title">تم إرسال طلب الزيارة</h1>
            <p class="receipt-subtitle">تم استلام طلبك بنجاح.</p>
            <div class="receipt-status">
                <div class="receipt-title"><span class="clock-icon" aria-hidden="true"></span><strong>بانتظار الموافقة</strong></div>
                <p>طلب الزيارة بانتظار قرار الإدارة. يرجى عدم الحضور قبل اعتماد الموعد.</p>
            </div>
            <div class="receipt-date">
                <span>الموعد المطلوب</span>
                <strong><?= e(friendlyDate($bookingReceipt['date'])) ?></strong>
                <div class="receipt-time"><?= rangeHtml($bookingReceipt['start'],$bookingReceipt['end']) ?><span class="duration"><?= visitMinutes($bookingReceipt['start'],$bookingReceipt['end']) ?> دقيقة</span></div>
            </div>
            <div class="email-notice">
                <span class="envelope-icon" aria-hidden="true"></span>
                <div><h2>متابعة اعتماد الموعد</h2><p>عند اعتماد الموعد ستتمكن الإدارة من إشعارك عبر واتساب على رقمك المسجل، وعبر البريد الإلكتروني إن أدخلته.</p></div>
            </div>
            <div class="receipt-actions"><a class="booking-primary" href="/meeting/">العودة إلى صفحة الحجز <span aria-hidden="true">←</span></a></div>
        </section>

    <?php else: ?>

        <div class="booking-stage" id="choose-stage" <?= $step===2 ? 'hidden' : '' ?>>
            <div class="booking-heading">
                <h1 tabindex="-1" id="choose-title">احجز موعد زيارتك</h1>
                <p>اختر اليوم والوقت المناسبين لك.</p>
                <?= bookingFieldError('id') ?>
            </div>
            <?php if (!$days): ?>
                <section class="booking-empty"><span class="calendar-icon" aria-hidden="true"></span><h2>لا توجد مواعيد متاحة حالياً</h2><p>يرجى المراجعة لاحقاً بعد إضافة مواعيد جديدة.</p><a class="booking-primary" href="/meeting/">تحديث المواعيد</a></section>
            <?php else: ?>
                <div class="booking-layout">
                    <div class="booking-main">
                        <section aria-labelledby="date-title">
                            <div class="booking-section-head">
                                <h2 id="date-title">اختر اليوم</h2>
                                <button type="button" class="calendar-button js-only" id="open-calendar"><span class="calendar-icon" aria-hidden="true"></span><?= e($monthTitle) ?></button>
                            </div>
                            <div class="date-rail" aria-label="أيام الزيارة">
                                <?php foreach ($days as $d): ?>
                                    <a class="date-card <?= $d===$day?'is-selected':'' ?> <?= !$dayCounts[$d]?'no-free':'' ?>" href="<?= e(bookingLink($d)) ?>" <?= $d===$day?'aria-current="date"':'' ?>>
                                        <span><?= e($weekdays[(int)date('w',strtotime($d))]) ?></span>
                                        <strong><?= (int)date('j',strtotime($d)) ?></strong>
                                        <small><?= $dayCounts[$d] ? (int)$dayCounts[$d].' متاح' : 'لا يوجد' ?></small>
                                    </a>
                                <?php endforeach ?>
                            </div>
                            <noscript><form method="get" class="native-picker"><label for="fallback-day">اختيار التاريخ</label><select name="day" id="fallback-day"><?php foreach($days as $d): ?><option value="<?= e($d) ?>" <?= $d===$day?'selected':'' ?>><?= e(friendlyDate($d)) ?></option><?php endforeach ?></select><button>عرض المواعيد</button></form></noscript>
                        </section>
                        <?php if ($nearest): ?>
                            <a class="quick-slot" href="<?= e(bookingLink($day,(int)$nearest['id'])) ?>" data-select-id="<?= (int)$nearest['id'] ?>">
                                <div class="quick-content"><span class="quick-icon"><span class="clock-icon" aria-hidden="true"></span></span><div><strong>أقرب موعد في هذا اليوم</strong><?= rangeHtml($nearest['start'],$nearest['end']) ?></div></div>
                                <span class="quick-action" id="quick-action">اختيار</span>
                            </a>
                        <?php endif ?>
                        <section aria-labelledby="slot-title">
                            <div class="booking-section-head slot-section-head"><div><h2 id="slot-title">مواعيد <?= e($weekdays[(int)date('w',strtotime($day))]) ?></h2><p><?= e(availText(count($available))) ?></p></div></div>
                            <?php if ($slots): ?>
                                <div class="slot-filter js-only" role="group" aria-label="عرض المواعيد">
                                    <button type="button" data-filter="available" aria-pressed="<?= $available?'true':'false' ?>">المتاح فقط</button>
                                    <button type="button" data-filter="all" aria-pressed="<?= $available?'false':'true' ?>">كل المواعيد</button>
                                </div>
                                <div class="status-legend js-only" id="status-legend" hidden>
                                    <span><i class="state-dot free-dot"></i>متاح</span><span><i class="state-dot wait-dot"></i>قيد المراجعة</span><span><i class="state-dot booked-dot"></i>محجوز</span><span><i class="state-dot ended-dot"></i>منتهٍ</span>
                                </div>
                                <div class="slot-grid" id="slot-grid">
                                    <?php foreach ($slots as $s):
                                        $past=$s['day'].' '.$s['start']<=$now;
                                        $state=$past?'past':$s['status'];
                                        $can=$state==='available';
                                        $text=$state==='past'?'منتهٍ':($publicLabels[$state]??'غير متاح');
                                        $time=rangeLabel($s['start'],$s['end']);
                                        ?>
                                        <?php if($can): ?>
                                            <a class="mobile-slot free <?= $selectedSlot && $selectedSlot['id']===$s['id']?'is-selected':'' ?>" href="<?= e(bookingLink($day,(int)$s['id'])) ?>" data-slot="<?= (int)$s['id'] ?>" data-select-id="<?= (int)$s['id'] ?>" data-time="<?= e($time) ?>" data-duration="<?= visitMinutes($s['start'],$s['end']) ?>" data-date="<?= e(friendlyDate($s['day'])) ?>" data-state="available" aria-label="<?= e($time.' متاح للحجز') ?>">
                                                <?= rangeHtml($s['start'],$s['end']) ?><span class="slot-status"><i class="free-mark" aria-hidden="true"></i><span data-slot-label>متاح</span></span>
                                            </a>
                                        <?php else: ?>
                                            <div class="mobile-slot unavailable <?= e($state) ?>" data-state="<?= e($state) ?>" aria-disabled="true">
                                                <?= rangeHtml($s['start'],$s['end']) ?><span class="slot-status"><i class="<?= $state==='pending'?'clock-icon':($state==='past'?'ended-mark':'lock-icon') ?>" aria-hidden="true"></i><?= e($text) ?></span>
                                            </div>
                                        <?php endif ?>
                                    <?php endforeach ?>
                                </div>
                                <button type="button" class="more-slots js-only" id="more-slots" hidden>عرض المزيد من المواعيد</button>
                                <p class="booking-hint">لا يمكن اختيار المواعيد المحجوزة أو قيد المراجعة.</p>
                            <?php else: ?>
                                <div class="booking-empty"><h2>لا توجد مواعيد في هذا اليوم</h2><p>اختر تاريخاً آخر.</p></div>
                            <?php endif ?>
                        </section>
                    </div>
                    <aside class="booking-summary js-only" aria-label="ملخص الموعد المختار">
                        <div class="summary-label"><span class="calendar-icon" aria-hidden="true"></span><span id="summary-date">لم يتم اختيار موعد</span></div>
                        <div class="summary-time-row"><bdi class="summary-time" dir="ltr" id="summary-time">—</bdi><span class="duration" id="summary-duration" hidden></span></div>
                        <button class="booking-primary" type="button" id="continue-booking" disabled>متابعة إلى بيانات الزيارة <span aria-hidden="true">←</span></button>
                    </aside>
                </div>
                <dialog id="calendar-sheet" class="calendar-sheet" aria-labelledby="calendar-title" data-day="<?= e($day) ?>">
                    <div class="calendar-handle" aria-hidden="true"></div>
                    <div class="calendar-head"><h2 id="calendar-title">اختر تاريخ الزيارة</h2><button class="calendar-close" type="button" id="close-calendar" aria-label="إغلاق">×</button></div>
                    <div class="calendar-nav"><button type="button" id="month-prev" aria-label="الشهر السابق">›</button><strong id="calendar-month"></strong><button type="button" id="month-next" aria-label="الشهر التالي">‹</button></div>
                    <div class="calendar-grid" id="calendar-grid"></div>
                    <div class="calendar-legend"><span><i class="state-dot free-dot"></i>تاريخ يحتوي على مواعيد</span><span><i class="state-dot ended-dot"></i>غير متاح</span></div>
                    <p class="calendar-selected" id="calendar-selected"></p>
                    <button class="booking-primary" id="apply-calendar" type="button">عرض مواعيد اليوم المحدد <span aria-hidden="true">←</span></button>
                </dialog>
                <script type="application/json" id="calendar-data"><?= json_encode($dayCounts, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE) ?></script>
            <?php endif ?>
        </div>

        <div class="booking-stage" id="details-stage" <?= $step!==2 ? 'hidden' : '' ?>>
            <div class="booking-heading"><h1 id="details-title" tabindex="-1">بيانات الزيارة</h1><p>أدخل بياناتك لإرسال طلب الموعد.</p></div>
            <div class="booking-layout details-layout">
                <form method="post" enctype="multipart/form-data" id="booking-form">
                    <div class="details-summary">
                        <div><span class="details-date"><span class="calendar-icon" aria-hidden="true"></span><span id="chosen-date"><?= $selectedSlot?e(friendlyDate($selectedSlot['day'])):'' ?></span></span><bdi id="chosen-time" class="details-time" dir="ltr"><?= $selectedSlot?e(rangeLabel($selectedSlot['start'],$selectedSlot['end'])):'' ?></bdi></div>
                        <a id="edit-slot" href="<?= e(bookingLink($day)) ?>" class="edit-slot">تعديل</a>
                    </div>
                    <div class="draft-note" id="draft-note" role="status" hidden></div>
                    <?php if($retrySlot && $error && isset($_FILES['attachment']) && ($_FILES['attachment']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE): ?><p class="booking-hint">يرجى إعادة اختيار المرفق إن وجد.</p><?php endif ?>
                    <input type="hidden" name="csrf" value="<?= $csrf ?>">
                    <input type="hidden" name="id" id="slotid" value="<?= e((string)($selectedSlot['id']??'')) ?>">
                    <input type="hidden" name="day" value="<?= e($day) ?>">
                    <input type="hidden" name="action" value="book">
                    <input type="hidden" name="request_key" id="request-key" value="<?= e($bookingRequestToken) ?>">
                    <div class="field"><label for="b-name">الاسم الكامل <span class="req">*</span></label><input id="b-name" name="name" value="<?= e($old['name']??'') ?>" required maxlength="150" autocomplete="name" placeholder="الاسم الأول واسم العائلة" aria-describedby="error-name"<?= bookingInvalid('name') ?>><?= bookingFieldError('name') ?></div>
                    <div class="field"><label for="b-phone">رقم الهاتف المحمول <span class="req">*</span></label><input id="b-phone" class="ltr" name="phone" type="tel" inputmode="numeric" pattern="[0٠۰][9٩۹][0-9٠-٩۰-۹]{8}" maxlength="10" required autocomplete="tel" placeholder="09XXXXXXXX" value="<?= e($old['phone']??'') ?>" aria-describedby="error-phone phone-hint"<?= bookingInvalid('phone') ?>><?= bookingFieldError('phone') ?><span class="hint" id="phone-hint">يرجى إدخال رقم موبايل صحيح وفعّال على واتساب، ليتم إرسال إشعار الموافقة على طلب الزيارة إليه.</span></div>
                    <div class="field"><label for="b-email">البريد الإلكتروني (اختياري)</label><input id="b-email" class="ltr" name="email" type="email" maxlength="254" autocomplete="email" placeholder="name@example.com" value="<?= e($old['email']??'') ?>" aria-describedby="error-email email-hint"<?= bookingInvalid('email') ?>><?= bookingFieldError('email') ?><span class="hint" id="email-hint">إذا أدخلت البريد، سيصلك إشعار عند اعتماد الموعد.</span></div>
                    <div class="field"><label for="b-reason">سبب الزيارة <span class="req">*</span></label><textarea id="b-reason" name="reason" required maxlength="3000" placeholder="اكتب سبب الزيارة بإيجاز" aria-describedby="error-reason"<?= bookingInvalid('reason') ?>><?= e($old['reason']??'') ?></textarea><?= bookingFieldError('reason') ?></div>
                    <div class="field attachment-field"><label for="b-file">مرفق <span class="optional">(اختياري)</span></label><input id="b-file" type="file" name="attachment" accept="image/jpeg,image/png,application/pdf" aria-describedby="error-attachment file-hint"<?= bookingInvalid('attachment') ?>><?= bookingFieldError('attachment') ?><span class="hint" id="file-hint">PDF أو JPG أو PNG — الحد الأقصى 2 ميغابايت.</span><div class="attachment-recovery" id="attachment-recovery" hidden><span>لم يتبقَّ المرفق بعد تحديث الصفحة. أعد اختياره أو تابع بدونه.</span><button type="button" id="skip-attachment">متابعة بدون مرفق</button></div></div>
                    <div class="form-submit-bar"><p><span class="info-icon" aria-hidden="true">i</span>إرسال الطلب لا يعني اعتماد الموعد.</p><button class="booking-primary" type="submit" id="send-booking"><span class="send-label" id="send-label">إرسال طلب الزيارة</span><span class="send-arrow" aria-hidden="true">←</span><i class="submit-spinner" aria-hidden="true" hidden></i></button></div>
                </form>
            </div>
        </div>
    <?php endif ?>
</div>
<?php require ROOT.'/app/Views/partials/footer.php'; ?>
