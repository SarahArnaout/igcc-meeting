<?php
/**
 * Visits view — public booking page and administrator dashboard.
 * Expects the variables prepared by VisitController.
 */

$panel = !empty($panel);

/* ---------- Labels ---------- */
$publicLabels = ['available' => 'متاح', 'pending' => 'قيد المراجعة', 'approved' => 'محجوز', 'rejected' => 'مرفوض'];
$adminLabels  = ['available' => 'متاح', 'pending' => 'قيد المراجعة', 'approved' => 'معتمد', 'rejected' => 'مرفوض'];
$labels = $panel ? $adminLabels : $publicLabels;

$weekdays = ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];

/* ---------- Helpers ---------- */
function dayLabel($d)
{
    global $weekdays;
    // U+2066/U+2069 isolate the ISO date as a left-to-right run so its digit groups never reorder in RTL text
    return $weekdays[(int) date('w', strtotime($d))] . ' ' . "\u{2066}" . $d . "\u{2069}";
}

function rangeLabel($a, $b)
{
    return substr($a, 0, 5) . ' – ' . substr($b, 0, 5);
}

/** Time range as an isolated left-to-right run so digits never reorder inside RTL text. */
function rangeHtml($a, $b)
{
    return '<bdi dir="ltr" class="time">' . e(substr($a, 0, 5)) . ' – ' . e(substr($b, 0, 5)) . '</bdi>';
}

function availText($n)
{
    if ($n === 0) return 'لا توجد مواعيد متاحة';
    if ($n === 1) return 'موعد متاح واحد';
    if ($n === 2) return 'موعدان متاحان';
    if ($n <= 10) return $n . ' مواعيد متاحة';
    return $n . ' موعداً متاحاً';
}

$counts       = $counts ?? ['pending_total' => 0, 'pending' => 0, 'approved' => 0, 'rejected' => 0];
$pageTitle    = $panel ? 'لوحة إدارة الزيارات' : 'حجز موعد زيارة';
$tabTitles    = ['create' => 'إنشاء مواعيد', 'week' => 'زيارات الأسبوع', 'all' => 'سجل الزيارات', 'mail' => 'إعدادات البريد'];

if (!$panel) { require ROOT . '/app/Views/public-booking.php'; return; }
require ROOT . '/app/Views/partials/header.php';
?>

<div class="page-head">
    <h1><?= $panel ? 'لوحة إدارة الزيارات' : 'حجز موعد زيارة' ?></h1>
    <?php if ($panel): ?>
        <p>إنشاء المواعيد، ومراجعة طلبات الزيارة، واعتمادها أو رفضها.</p>
    <?php else: ?>
        <p>حجز موعد لزيارة رئيس لجنة مكافحة الكسب غير المشروع</p>
        <ol class="steps" aria-label="خطوات الحجز">
            <li>اختر اليوم</li>
            <li>اختر موعداً متاحاً</li>
            <li>أدخل بياناتك وأرسل الطلب</li>
        </ol>
    <?php endif ?>
</div>

<?php if ($error || $notice): ?>
    <p class="notice <?= $error ? 'notice-error' : (!empty($noticeWarning) ? 'notice-info' : 'notice-success') ?>"
       role="<?= $error ? 'alert' : 'status' ?>" tabindex="-1" id="page-notice">
        <strong><?= $error ? 'تعذّر تنفيذ الطلب.' : 'تمت العملية.' ?></strong><?= e($error ?: $notice) ?>
    </p>
<?php endif ?>

<?php if ($panel): ?>
    <?php if ($approvalWaUrl): ?>
        <div class="notice notice-info"><span>تم اعتماد الطلب. افتح واتساب واضغط إرسال داخل التطبيق لإبلاغ الزائر. سيتم استخدام حساب واتساب المفتوح على جهازك.</span>
        <a id="approval-whatsapp" href="<?= e($approvalWaUrl) ?>" target="_blank" rel="noopener noreferrer">فتح واتساب وإرسال إشعار الموافقة</a></div>
    <?php elseif ($approvalWaPending): ?>
        <div class="notice notice-info">تعذر تجهيز واتساب: تحقق من رقم الزائر وحالة الطلب.</div>
    <?php endif ?>

    <?php if ($counts['pending_total'] > 0): ?>
        <div class="notice notice-info">
            <span>يوجد <strong><?= (int) $counts['pending_total'] ?></strong> طلب بانتظار قرار الإدارة.</span>
            <a href="?tab=all&amp;status=pending">عرض الطلبات قيد المراجعة</a>
        </div>
    <?php endif ?>

    <?php if (!$smtpConfigured && $tab !== 'mail'): ?>
        <div class="notice notice-info"><span>لم يتم ضبط اتصال SMTP. يرجى إعداد بريد المرسل وكلمة المرور لإرسال إشعارات البريد.</span><a href="?tab=mail">إعداد البريد</a></div>
    <?php endif ?>
    <nav class="tabs" aria-label="أقسام لوحة الإدارة">
        <?php foreach ($tabTitles as $k => $v): ?>
            <a href="?tab=<?= e($k) ?>" <?= $tab === $k ? 'aria-current="page"' : '' ?>><?= e($v) ?></a>
        <?php endforeach ?>
    </nav>

    <?php if ($tab === 'mail'): ?>
        <section class="panel smtp-panel" aria-labelledby="mail-title">
            <div class="panel-head smtp-head">
                <div><h2 id="mail-title">إعداد بريد الإشعارات</h2>
            
                </div>
                <span class="smtp-chip <?= $smtpConfigured?'ready':'missing' ?>"><?= $smtpConfigured?'الإعدادات محفوظة':'بحاجة إلى إعداد' ?></span>
            </div>
            
            <?php if (!$smtpHttps): ?>
                <p class="notice notice-info">يجب فتح لوحة الإدارة عبر HTTPS قبل إدخال كلمة مرور البريد أو اختبار الإرسال.</p>
            <?php endif ?>
            <form method="post" class="smtp-config-form">
                <input type="hidden" name="csrf" value="<?= $csrf ?>">
                <input type="hidden" name="action" value="save_mail">
                <input type="hidden" name="tab" value="mail">
                <div class="smtp-grid">
                    <div class="field"><label for="sender-email">البريد الإلكتروني المرسل <span class="req">*</span></label>
                        <input type="email" name="sender_email" id="sender-email" class="ltr" maxlength="254" value="<?= e($smtpSettings['sender_email']) ?>" required autocomplete="off" <?= !$smtpHttps?'disabled':'' ?>>
                        <span class="hint">يستخدم هذا العنوان أيضاً اسم المستخدم للمصادقة.</span>
                    </div>
                    <div class="field"><label for="sender-name">الاسم الظاهر للمرسل <span class="req">*</span></label>
                        <input type="text" name="sender_name" id="sender-name" maxlength="150" value="<?= e($smtpSettings['sender_name']) ?>" required <?= !$smtpHttps?'disabled':'' ?>>
                        <span class="hint">يظهر هذا الاسم في صندوق وارد المواطن.</span>
                    </div>
                    <div class="field"><label for="smtp-port">الاتصال المشفّر والمنفذ <span class="req">*</span></label>
                        <select name="smtp_port" id="smtp-port" required <?= !$smtpHttps?'disabled':'' ?>>
                            <option value="465" <?= (int)$smtpSettings['smtp_port']===465?'selected':'' ?>>SSL/TLS — 465 (موصى به)</option>
                            <option value="587" <?= (int)$smtpSettings['smtp_port']===587?'selected':'' ?>>STARTTLS — 587</option>
                        </select>
                        <span class="hint">يتم التحقق من الشهادة. لا يسمح النظام بالاتصال غير المشفّر.</span>
                    </div>
                    <div class="field"><label for="smtp-password">كلمة مرور صندوق البريد <?= !$smtpConfigured?'<span class="req">*</span>':'' ?></label>
                        <input type="password" name="smtp_password" id="smtp-password" class="ltr" maxlength="512" value="" autocomplete="new-password" <?= !$smtpConfigured?'required':'' ?> <?= !$smtpHttps?'disabled':'' ?> placeholder="<?= $smtpConfigured?'اتركه فارغاً للاحتفاظ بكلمة المرور':'أدخل كلمة مرور البريد' ?>">
                        <span class="hint"><?= $smtpConfigured?'كلمة المرور محفوظة مشفّرة ولا يتم إظهارها مجدداً.':'أدخل كلمة مرور البريد نفسه، وليست كلمة مرور لوحة .' ?></span>
                    </div>
                </div>
                <div class="smtp-form-foot"><span>تحفظ بيانات الاعتماد خارج نطاق وصول المستخدم العام.</span><button type="submit" <?= !$smtpHttps?'disabled':'' ?>>حفظ إعدادات SMTP</button></div>
            </form>
        </section>

        <section class="panel smtp-panel smtp-test" aria-labelledby="smtp-test-title">
            <div class="panel-head smtp-head">
                <div><h2 id="smtp-test-title">اختبار إرسال البريد</h2><p class="muted">أرسل رسالة تجريبية إلى بريد تستطيع الوصول إليه، دون التأثير على طلبات الزيارات.</p></div>
                <?php if ($smtpConfigured && $smtpSettings['last_test_state']==='sent'): ?>
                    <span class="smtp-chip ready">قبِل الخادم رسالة الاختبار</span>
                <?php elseif ($smtpSettings['last_test_state']==='failed'): ?>
                    <span class="smtp-chip missing">فشل آخر اختبار</span>
                <?php elseif ($smtpSettings['last_test_state']==='pending'): ?>
                    <span class="smtp-chip neutral">اختبار بدأ ولم تسجل نتيجته</span>
                <?php else: ?>
                    <span class="smtp-chip neutral">لم يُختبر بعد</span>
                <?php endif ?>
            </div>
            <?php if ($smtpSettings['last_test_at']): ?>
                <p class="smtp-test-time">آخر محاولة: <bdi dir="ltr"><?= e($smtpSettings['last_test_at']) ?></bdi></p>
            <?php endif ?>
            <?php if ($smtpSettings['last_test_state']==='failed'): ?>
                <p class="notice notice-info"><?= e(ApprovalMail::failureText($smtpSettings['last_test_error'])) ?></p>
            <?php endif ?>
            <form method="post" class="smtp-test-form">
                <input type="hidden" name="csrf" value="<?= $csrf ?>">
                <input type="hidden" name="action" value="test_mail">
                <input type="hidden" name="tab" value="mail">
                <div class="field"><label for="test-recipient">بريد استلام الرسالة التجريبية</label><input id="test-recipient" type="email" name="test_recipient" class="ltr" autocomplete="off" placeholder="name@example.com" required maxlength="254" <?= !$smtpConfigured||!$smtpHttps?'disabled':'' ?>></div>
                <button type="submit" <?= !$smtpConfigured||!$smtpHttps?'disabled':'' ?>>إرسال رسالة اختبار</button>
            </form>
            <p class="smtp-test-note"><?= $smtpConfigured?'استخدم بريداً آخر تملكه للتحقق من الوصول. قبول خادم SMTP للرسالة لا يضمن وصولها إلى صندوق الوارد.':'احفظ إعدادات البريد أولاً لتفعيل زر الاختبار.' ?></p>
        </section>
    <?php elseif ($tab === 'create'): ?>

        <section class="panel" aria-labelledby="create-title">
            <div class="panel-head">
                <h2 id="create-title">إنشاء مواعيد الزيارات</h2>
                <p>الحقول المعلَّمة بـ <span class="req" aria-hidden="true">*</span> إلزامية.</p>
            </div>

            <form method="post" id="schedule-form">
                <input type="hidden" name="csrf" value="<?= $csrf ?>">

                <fieldset>
                    <legend>الأسبوع وأيام الزيارة</legend>

                    <div class="field" style="max-width:420px;margin:0">
                        <label for="schedule-week">الأسبوع<span class="req" aria-hidden="true">*</span></label>
                        <select name="schedule_week" id="schedule-week" data-today="<?= date('Y-m-d') ?>" data-saved-days="<?= e(json_encode($savedScheduleDays)) ?>">
                            <?php for ($w = 0; $w < 2; $w++): ?>
                                <?php
                                $base = new DateTimeImmutable('today');
                                $base = $base->modify('-' . $base->format('w') . ' days')->modify('+' . $w . ' weeks');
                                ?>
                                <option value="<?= e($base->format('Y-m-d')) ?>">
                                    <?= $w === 0 ? 'الأسبوع الحالي' : ($w === 1 ? 'الأسبوع القادم' : 'أسبوع') ?> — <?= "\u{2066}" . e($base->format('Y-m-d')) . "\u{2069}" ?>
                                </option>
                            <?php endfor ?>
                        </select>
                    </div>

                    <div class="weekday-list" role="group" aria-label="أيام الزيارة (من الأحد إلى الخميس)">
                        <?php foreach (array_slice($weekdays, 0, 5) as $i => $name): ?>
                            <label>
                                <input type="checkbox" name="weekdays[]" value="<?= $i ?>">
                                <span><?= e($name) ?><small data-weekday="<?= $i ?>"></small></span>
                            </label>
                        <?php endforeach ?>
                    </div>
                    <span class="hint">اختر أيام الأسبوع المطلوبة كاملة. الحفظ يستبدل المواعيد المستقبلية المتاحة لهذا الأسبوع فقط، ويحافظ على الحجوزات القائمة.</span>
                </fieldset>

                <fieldset>
                    <legend>ساعات الزيارة</legend>

                    <div class="form-grid">
                        <div class="field">
                            <label for="start">من الساعة<span class="req" aria-hidden="true">*</span></label>
                            <input id="start" type="time" name="start" value="11:00" required>
                        </div>
                        <div class="field">
                            <label for="end">إلى الساعة<span class="req" aria-hidden="true">*</span></label>
                            <input id="end" type="time" name="end" value="15:00" required>
                        </div>
                        <div class="field">
                            <label for="duration">مدة الزيارة بالدقائق<span class="req" aria-hidden="true">*</span></label>
                            <input id="duration" type="text" inputmode="numeric" name="duration" pattern="[0-9٠-٩۰-۹]{1,3}" maxlength="3" value="<?= e(is_string($_POST['duration']??null)?meetingDigits($_POST['duration']):'15') ?>" required aria-describedby="duration-error"><span id="duration-error" class="inline-admin-error" aria-live="polite" <?= empty($fieldErrors['duration'])?'hidden':'' ?>><?= e($fieldErrors['duration']??'') ?></span>
                            <span class="hint">من 5 إلى 240 دقيقة.</span>
                        </div>
                    </div>
                </fieldset>
                <div class="form-actions">
                    <button type="submit" name="action" value="schedule">حفظ المواعيد</button>
                </div>
            </form>
        </section>

    <?php else: ?>

        <?php if ($tab === 'week'): ?>
            <dl class="summary" aria-label="ملخص زيارات الأسبوع">
                <div><dt>قيد المراجعة</dt><dd><?= (int) $counts['pending'] ?></dd></div>
                <div><dt>معتمدة</dt><dd><?= (int) $counts['approved'] ?></dd></div>
                <div><dt>مرفوضة</dt><dd><?= (int) $counts['rejected'] ?></dd></div>
            </dl>
        <?php endif ?>

        <section class="panel" aria-labelledby="list-title">
            <div class="panel-head">
                <h2 id="list-title"><?= $tab === 'week' ? 'زيارات الأسبوع الحالي' : 'سجل جميع الزيارات' ?></h2>
                <?php if ($tab === 'week'): ?>
                    <p>من <span class="ltr"><?= e($weekStart) ?></span> إلى <span class="ltr"><?= e(date('Y-m-d', strtotime($weekEnd . ' -1 day'))) ?></span></p>
                <?php endif ?>
            </div>

            <form method="get" class="filters" role="search" aria-label="تصفية الزيارات">
                <input type="hidden" name="tab" value="<?= e($tab) ?>">

                <div class="field">
                    <label for="f-q">بحث</label>
                    <input id="f-q" type="search" name="q" value="<?= e($search) ?>" placeholder="الاسم أو الهاتف أو البريد أو السبب">
                </div>

                <div class="field">
                    <label for="f-status">الحالة</label>
                    <select id="f-status" name="status">
                        <option value="">جميع الحالات</option>
                        <?php foreach (['pending', 'approved', 'rejected'] as $st): ?>
                            <option value="<?= $st ?>" <?= $filter === $st ? 'selected' : '' ?>><?= e($adminLabels[$st]) ?></option>
                        <?php endforeach ?>
                    </select>
                </div>

                <div class="field">
                    <label for="f-day">التاريخ</label>
                    <input id="f-day" type="date" name="filter_day" value="<?= e($filterDay) ?>">
                </div>

                <div class="form-actions">
                    <button type="submit">تطبيق</button>
                    <?php if ($search !== '' || $filter !== '' || $filterDay !== ''): ?>
                        <a class="btn btn-secondary" href="?tab=<?= e($tab) ?>">إعادة تعيين</a>
                    <?php endif ?>
                </div>
            </form>

            <?php if ($tab === 'all'): ?>

                <?php if ($visits): ?>
                    <div class="table-scroll" tabindex="0" role="region" aria-label="جدول سجل الزيارات">
                        <table>
                            <thead>
                                <tr>
                                    <th scope="col">مقدّم الطلب</th>
                                    <th scope="col">التاريخ والموعد</th>
                                    <th scope="col">بيانات التواصل</th>
                                    <th scope="col">سبب الزيارة</th>
                                    <th scope="col">الحالة</th>
                                    <th scope="col">المرفق</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($visits as $v): ?>
                                    <tr>
                                        <td><?= e($v['name']) ?></td>
                                        <td><?= e(dayLabel($v['day'])) ?><br><?= rangeHtml($v['start'], $v['end']) ?></td>
                                        <td>
                                            <span class="ltr"><?= e($v['phone']) ?></span><br>
                                            <span class="ltr"><?= e($v['email']) ?></span>
                                        </td>
                                        <td class="reason-cell"><?= e($v['reason']) ?></td>
                                        <td><span class="badge <?= e($v['status']) ?>"><?= e($adminLabels[$v['status']]) ?></span>
                                                <?php if ($v['status'] === 'approved' && ($v['mail_state'] ?? 'none') !== 'none'): ?>
                                                    <small class="mail-state <?= e($v['mail_state']) ?>"><?= e(['sent'=>'قبِل الخادم البريد للإرسال','failed'=>'تعذّر إرسال البريد','pending'=>'بانتظار الإرسال'][$v['mail_state']] ?? 'بانتظار الإرسال') ?></small>
                                                <?php endif ?><?php if ($wa = ApprovalMail::whatsappUrl($v)): ?>
                                    <a class="btn-secondary btn-sm" href="<?= e($wa) ?>" target="_blank" rel="noopener noreferrer">إرسال / إعادة إرسال عبر واتساب</a>
                                <?php endif ?>
                                <?php if ($v['status'] === 'approved' && in_array($v['mail_state'] ?? '', ['failed','pending'], true)): ?>
                                    <form method="post" class="mail-retry">
                                        <input type="hidden" name="csrf" value="<?= $csrf ?>">
                                        <input type="hidden" name="action" value="retry_mail">
                                        <input type="hidden" name="tab" value="<?= e($tab) ?>">
                                        <input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
                                        <input type="hidden" name="version" value="<?= e($v['booking_version']) ?>">
                                        <button type="submit" class="btn-secondary btn-sm">إعادة إرسال البريد</button>
                                    </form>
                                <?php endif ?>
                                <?php if (!$v['archived'] && $v['status'] === 'pending'): ?>
                                    <form method="post" class="mail-retry">
                                        <input type="hidden" name="csrf" value="<?= $csrf ?>">
                                        <input type="hidden" name="action" value="decision">
                                        <input type="hidden" name="tab" value="<?= e($tab) ?>">
                                        <input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
                                        <input type="hidden" name="version" value="<?= e($v['booking_version']) ?>">
                                        <button type="submit" name="decision" value="approved" class="btn-sm">قبول الطلب</button>
                                    </form>
                                <?php endif ?></td>
                                        <td>
                                            <?php if ($v['attachment']): ?>
                                                <button type="button" class="btn-secondary btn-sm preview"
                                                        data-url="?<?= $v['archived'] ? 'archive_file' : 'file' ?>=<?= (int) $v['id'] ?>">معاينة</button>
                                            <?php else: ?>
                                                <span class="muted">—</span>
                                            <?php endif ?>
                                        </td>
                                    </tr>
                                <?php endforeach ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif ?>

            <?php else: ?>

                <div class="records">
                    <?php foreach ($visits as $v): ?>
                        <article class="record <?= e($v['status']) ?>" aria-label="طلب زيارة <?= e($v['name']) ?>">
                            <div class="record-head">
                                <div>
                                    <h3><?= e($v['name']) ?></h3>
                                    <small>رقم الطلب <?= (int) $v['id'] ?></small>
                                </div>
                                <span class="badge <?= e($v['status']) ?>"><?= e($adminLabels[$v['status']]) ?></span>
                                                <?php if ($v['status'] === 'approved' && ($v['mail_state'] ?? 'none') !== 'none'): ?>
                                                    <small class="mail-state <?= e($v['mail_state']) ?>"><?= e(['sent'=>'قبِل الخادم البريد للإرسال','failed'=>'تعذّر إرسال البريد','pending'=>'بانتظار الإرسال'][$v['mail_state']] ?? 'بانتظار الإرسال') ?></small>
                                                <?php endif ?>
                            </div>

                            <div class="record-body">
                                <dl class="facts">
                                    <div><dt>التاريخ</dt><dd><?= e(dayLabel($v['day'])) ?></dd></div>
                                    <div><dt>الموعد</dt><dd><?= rangeHtml($v['start'], $v['end']) ?></dd></div>
                                    <div><dt>رقم الهاتف</dt><dd><a class="ltr" href="tel:<?= e($v['phone']) ?>"><?= e($v['phone']) ?></a></dd></div>
                                    <div><dt>البريد الإلكتروني</dt><dd><a class="ltr" href="mailto:<?= e($v['email']) ?>"><?= e($v['email']) ?></a></dd></div>
                                </dl>

                                <dl class="reason">
                                    <dt>سبب الزيارة</dt>
                                    <dd><?= e($v['reason']) ?></dd>
                                </dl>
                            </div>

                            <div class="record-foot">
                                <div>
                                    <?php if ($v['attachment']): ?>
                                        <button type="button" class="btn-secondary btn-sm preview"
                                                data-url="?<?= $v['archived'] ? 'archive_file' : 'file' ?>=<?= (int) $v['id'] ?>">معاينة المرفق</button>
                                    <?php else: ?>
                                        <span class="muted">لا يوجد مرفق</span>
                                    <?php endif ?>
                                </div>

                                <?php if ($wa = ApprovalMail::whatsappUrl($v)): ?>
                                    <a class="btn-secondary btn-sm" href="<?= e($wa) ?>" target="_blank" rel="noopener noreferrer">إرسال / إعادة إرسال عبر واتساب</a>
                                <?php endif ?>
                                <?php if ($v['status'] === 'approved' && in_array($v['mail_state'] ?? '', ['failed','pending'], true)): ?>
                                    <form method="post" class="mail-retry">
                                        <input type="hidden" name="csrf" value="<?= $csrf ?>">
                                        <input type="hidden" name="action" value="retry_mail">
                                        <input type="hidden" name="tab" value="<?= e($tab) ?>">
                                        <input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
                                        <input type="hidden" name="version" value="<?= e($v['booking_version']) ?>">
                                        <button type="submit" class="btn-secondary btn-sm">إعادة إرسال البريد</button>
                                    </form>
                                <?php endif ?>
                                <?php if (!$v['archived']): ?>
                                    <form method="post">
                                        <input type="hidden" name="csrf" value="<?= $csrf ?>">
                                        <input type="hidden" name="action" value="decision">
                                        <input type="hidden" name="id" value="<?= (int) $v['id'] ?>">
                                        <input type="hidden" name="version" value="<?= e($v['booking_version']) ?>">
                                        <input type="hidden" name="tab" value="<?= e($tab) ?>">

                                        <?php if ($v['status'] === 'pending'): ?>
                                            <button type="submit" name="decision" value="approved">قبول الطلب</button>
                                        <?php endif ?>

                                        <button type="submit" class="btn-danger" name="decision" value="cancel"
                                                data-confirm="<?= $v['status'] === 'pending'
                                                    ? 'سيتم رفض هذا الطلب وإتاحة الموعد للحجز من جديد.'
                                                    : 'سيتم إلغاء هذا الموعد المعتمد وإتاحته للحجز من جديد.' ?>"
                                                data-confirm-label="<?= $v['status'] === 'pending' ? 'رفض الطلب' : 'إلغاء الموعد' ?>">
                                            <?= $v['status'] === 'pending' ? 'رفض الطلب' : 'إلغاء الموعد' ?>
                                        </button>
                                    </form>
                                <?php endif ?>
                            </div>
                        </article>
                    <?php endforeach ?>
                </div>

            <?php endif ?>

            <?php if (!$visits): ?>
                <div class="empty">
                    <strong>لا توجد زيارات مطابقة.</strong>
                    <?= ($search !== '' || $filter !== '' || $filterDay !== '') ? 'جرّب تغيير معايير التصفية.' : 'ستظهر هنا طلبات الزيارة عند وصولها.' ?>
                </div>
            <?php endif ?>

            <?php if ($pages > 1): ?>
                <?php
                $pageLink = function ($n) use ($tab, $search, $filter, $filterDay) {
                    return '?' . e(http_build_query(['tab' => $tab, 'q' => $search, 'status' => $filter, 'filter_day' => $filterDay, 'p' => $n]));
                };
                $pageNumbers = array_values(array_unique(array_merge([1], range(max(1, $page - 1), min($pages, $page + 1)), [$pages])));
                sort($pageNumbers);
                $previousNumber = 0;
                ?>
                <nav class="pagination" aria-label="التنقل بين الصفحات">
                    <?php if ($page > 1): ?>
                        <a class="page-nav" href="<?= $pageLink($page - 1) ?>" rel="prev">السابق</a>
                    <?php else: ?>
                        <span class="page-disabled" aria-disabled="true">السابق</span>
                    <?php endif ?>
                    <?php foreach ($pageNumbers as $n): ?>
                        <?php if ($previousNumber && $n > $previousNumber + 1): ?><span class="page-gap" aria-hidden="true">…</span><?php endif ?>
                        <a <?= $n === $page ? 'aria-current="page"' : '' ?>
                           href="<?= $pageLink($n) ?>"><?= $n ?></a>
                        <?php $previousNumber = $n; ?>
                    <?php endforeach ?>
                    <?php if ($page < $pages): ?>
                        <a class="page-nav" href="<?= $pageLink($page + 1) ?>" rel="next">التالي</a>
                    <?php else: ?>
                        <span class="page-disabled" aria-disabled="true">التالي</span>
                    <?php endif ?>
                    <small>صفحة <?= $page ?> من <?= $pages ?></small>
                </nav>
            <?php endif ?>
        </section>

        <dialog id="attachment-modal" aria-labelledby="attachment-title">
            <div class="dialog-head">
                <h2 id="attachment-title">معاينة المرفق</h2>
                <button type="button" class="close btn-secondary" data-close aria-label="إغلاق">×</button>
            </div>
            <div class="dialog-body">
                <iframe title="محتوى المرفق" referrerpolicy="same-origin"></iframe>
                <p class="hint">إذا لم تظهر المعاينة، يمكنك فتح المرفق في تبويب مستقل.</p>
                <div class="dialog-foot">
                    <a id="open-file" class="btn btn-secondary" target="_blank" rel="noopener noreferrer">فتح في تبويب جديد</a>
                    <a id="download-file" class="btn">تنزيل المرفق</a>
                </div>
            </div>
        </dialog>

        <dialog id="confirm-modal" aria-labelledby="confirm-title">
            <div class="dialog-head"><h2 id="confirm-title">تأكيد الإجراء</h2></div>
            <div class="dialog-body">
                <p id="confirm-text"></p>
                <div class="dialog-foot">
                    <button type="button" class="btn-secondary" id="confirm-cancel">تراجع</button>
                    <button type="button" class="btn-danger" id="confirm-ok">تأكيد</button>
                </div>
            </div>
        </dialog>

    <?php endif ?>

<?php endif ?>

<?php require ROOT . '/app/Views/partials/footer.php'; ?>
