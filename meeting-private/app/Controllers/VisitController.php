
<?php

require_once ROOT . '/app/Models/ApprovalMail.php';
require_once ROOT . '/app/Core/BookingRequest.php';
$model = new Slot($db);
$mailer = new ApprovalMail($db);
$users = new User($db);
$dir = ROOT . '/storage/uploads';

header('Cache-Control: private, no-store, max-age=0');
// A same-origin, no-cache server check verifies actual connectivity, not only navigator.onLine.
if (PAGE === 'public' && $_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['connection'])) {
    $token = bookingToken($_GET['request_key'] ?? null);
    try {
        if ($token && isset($_GET['scope'])) {
            $expected = is_string($_SESSION['booking_scope'] ?? null) ? hash('sha256', $_SESSION['booking_scope']) : '';
            if (!is_string($_GET['scope']) || !$expected || !hash_equals($expected, $_GET['scope'])) {
                bookingJson(['ok'=>false,'reload'=>true,'message'=>'انتهت صلاحية الجلسة السابقة. حدّث الصفحة؛ لا يمكن التحقق من طلب الجلسة القديمة.'], 403);
            }
        }
        $receipt = $token ? $model->bookingReceipt(bookingRequestHash($token)) : null;
        bookingJson(['ok'=>true, 'receiptUrl'=>$receipt ? bookingReceiptUrl($token) : null]);
    } catch (Throwable $ex) {
        bookingJson(bookingFailure($ex, 'receipt_check'), 503);
    }
}
$admin = isset($_SESSION['admin_id'], $_SESSION['admin_seen'])
    && time() - (int) $_SESSION['admin_seen'] < 1800
    && $users->activeAdmin((int) $_SESSION['admin_id']);

if (!$admin) {
    unset($_SESSION['admin'], $_SESSION['admin_id'], $_SESSION['admin_seen']);
}

if ($admin) $_SESSION['admin_seen'] = time();

$error = '';
$bookingAttempt = PAGE === 'public' && $_SERVER['REQUEST_METHOD'] === 'POST';
$bookingAjax = $bookingAttempt && (($_SERVER['HTTP_X_BOOKING_REQUEST'] ?? '') === '1' || ($_GET['booking_submit'] ?? '') === '1');
$bookingPhase = 'request';
$fieldErrors = [];
$bookingRequestToken = bookingToken($_POST['request_key'] ?? null) ?? bin2hex(random_bytes(16));
if (PAGE === 'public') $_SESSION['booking_scope'] ??= bin2hex(random_bytes(32));
$draftScope = PAGE === 'public' ? hash('sha256', $_SESSION['booking_scope']) : '';

$smtpHttps = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;

// ==========================================
// Routing & Admin Protection
// ==========================================

if (PAGE === 'public' && isset($_GET['admin'])) {
    header('Location: /meeting/', true, 303);
    exit;
}

if (PAGE === 'admin' && !$admin) {
    header('Location: /meeting/login.php', true, 303);
    exit;
}

if (PAGE === 'login' && $admin) {
    header('Location: /meeting/admin/', true, 303);
    exit;
}

if (PAGE === 'logout' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit;
}

// ==========================================
// Secure Attachment Download
// ==========================================

if (isset($_GET['file']) || isset($_GET['archive_file'])) {
    if (!$admin || PAGE !== 'admin') {
        http_response_code(403);
        exit('غير مصرح بالوصول إلى الملف');
    }
    $id = filter_var($_GET['file'] ?? $_GET['archive_file'], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    $f = $id ? $model->file($id, isset($_GET['archive_file'])) : null;
    if (!$f || !preg_match('/^[a-f0-9]{32}\.(jpg|png|pdf)$/D', $f)) {
        http_response_code(404);
        exit('لا يوجد مرفق لهذا الموعد');
    }
    $path = $dir . '/' . $f;
    if (!is_file($path) || !is_readable($path) || is_link($path)) {
        error_log('Meeting attachment missing or unreadable: slot ' . $id);
        http_response_code(404);
        exit('المرفق غير موجود في التخزين أو لا يمكن قراءته. يرجى مراجعة الإدارة التقنية.');
    }
    $ext = pathinfo($f, PATHINFO_EXTENSION);
    $types = ['jpg'=>'image/jpeg','png'=>'image/png','pdf'=>'application/pdf'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    if ($mime !== $types[$ext]) {
        http_response_code(415);
        exit('نوع المرفق غير صالح');
    }
    session_write_close();
    header('Content-Type: ' . $mime);
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    header("Content-Security-Policy: default-src 'none'; frame-ancestors 'self'; base-uri 'none'; form-action 'none'");
    header('Content-Disposition: ' . (isset($_GET['download']) ? 'attachment' : 'inline') . '; filename="visit-' . $id . '.' . $ext . '"');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}

// ==========================================
// POST Requests
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        if (
            empty($_POST) &&
            (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0
        ) {
            $fieldErrors['attachment'] = 'حجم المرفق يتجاوز الحد المسموح. اختر ملفاً لا يتجاوز 2 ميغابايت.';
            throw new DomainException(
                'تعذر استقبال البيانات. قد يكون حجم المرفق أكبر من الحد المسموح.'
            );
        }

        if (
            !isset($_SESSION['csrf']) ||
            !is_string($_POST['csrf'] ?? null) ||
            !hash_equals($_SESSION['csrf'], $_POST['csrf'])
        ) {
            if ($bookingAjax) bookingJson(['ok'=>false,'reload'=>true,'message'=>'انتهت صلاحية الجلسة. حدّث الصفحة ثم حاول مجدداً.'], 403);
            throw new DomainException(
                'انتهت صلاحية الطلب، يرجى تحديث الصفحة والمحاولة مجدداً.'
            );
        }

        $a = $_POST['action'] ?? '';
        $bookingAttempt = $a === 'book' && in_array(PAGE, ['public', 'admin'], true);

        // ==================================
        // Admin Login
        // ==================================

        if ($a === 'login' && PAGE === 'login') {

            if (time() < ($_SESSION['login_after'] ?? 0)) {
                throw new DomainException(
                    'يرجى الانتظار قليلاً قبل إعادة المحاولة.'
                );
            }

            $username = trim((string) ($_POST['username'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');

            if ($username === '') {
                throw new DomainException('يرجى إدخال اسم المستخدم.');
            }

            if ($password === '') {
                throw new DomainException('يرجى إدخال كلمة المرور.');
            }

            $u = strlen($username) <= 100 &&
                 strlen($password) <= 1024
                ? $users->authenticate($username, $password)
                : null;

            if (!$u) {
                $_SESSION['login_after'] = time() + 3;

                throw new DomainException(
                    'اسم المستخدم أو كلمة المرور غير صحيحة.'
                );
            }

            session_regenerate_id(true);

            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            $_SESSION['admin_id'] = (int) $u['id'];
            $_SESSION['admin_seen'] = time();

            unset($_SESSION['login_after']);
        }

        // ==================================
        // Admin Logout
        // ==================================

        elseif ($a === 'logout' && PAGE === 'logout') {

            unset($_SESSION['admin'], $_SESSION['admin_id'], $_SESSION['admin_seen']);

            session_regenerate_id(true);

            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }

        // ==================================
        // Create Schedule
        // ==================================

        elseif ($a === 'schedule' && $admin && PAGE === 'admin') {

            $week = (string) ($_POST['schedule_week'] ?? '');
            $daysSelected = $_POST['weekdays'] ?? [];
            if (!is_array($daysSelected) || !$daysSelected || array_diff($daysSelected, ['0','1','2','3','4'])) throw new DomainException('اختر أيام العمل من الأحد إلى الخميس.');
            $base = DateTimeImmutable::createFromFormat('!Y-m-d', $week);
            $today = new DateTimeImmutable('today');
            $firstWeek = $today->modify('-' . $today->format('w') . ' days');
            if (!$base || $base->format('Y-m-d') !== $week || $base->format('w') !== '0' || $base < $firstWeek || $base > $firstWeek->modify('+1 week')) throw new DomainException('يرجى اختيار أسبوع صحيح.');
            $dates = [];
            foreach ($daysSelected as $weekday) {
                $candidate = $base->modify('+' . (int)$weekday . ' days');
                if ($candidate < $today) throw new DomainException('لا يمكن اختيار يوم سابق.');
                $dates[] = $candidate->format('Y-m-d');
            }
            $day = min($dates);
            $start = trim((string) ($_POST['start'] ?? ''));
            $end = trim((string) ($_POST['end'] ?? ''));
            $durationText = meetingDigits(is_string($_POST['duration'] ?? null) ? $_POST['duration'] : '');
            $duration = ctype_digit($durationText) ? (int)$durationText : 0;

            if (
                !preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) ||
                !checkdate(
                    (int) substr($day, 5, 2),
                    (int) substr($day, 8, 2),
                    (int) substr($day, 0, 4)
                )
            ) {
                throw new DomainException('يرجى اختيار تاريخ صحيح.');
            }

            if ($day < date('Y-m-d')) {
                throw new DomainException(
                    'لا يمكن إنشاء مواعيد بتاريخ سابق.'
                );
            }

            if ($duration < 5 || $duration > 240) {
                $fieldErrors['duration'] = 'مدة الزيارة يجب أن تكون بين 5 و240 دقيقة.';
                throw new DomainException(
                    'مدة الزيارة يجب أن تكون بين 5 و240 دقيقة.'
                );
            }

            if (!preg_match('/^\d{2}:\d{2}$/', $start)) {
                throw new DomainException('يرجى تحديد وقت بداية الزيارات.');
            }

            if (!preg_match('/^\d{2}:\d{2}$/', $end)) {
                throw new DomainException('يرجى تحديد وقت نهاية الزيارات.');
            }

            $s = strtotime("$day $start");
            $t = strtotime("$day $end");

            if (
                !$s || !$t ||
                date('H:i', $s) !== $start ||
                date('H:i', $t) !== $end
            ) {
                throw new DomainException('الأوقات المدخلة غير صحيحة.');
            }

            if ($t <= $s) {
                throw new DomainException(
                    'وقت النهاية يجب أن يكون بعد وقت البداية.'
                );
            }

            if (($t - $s) < $duration * 60) {
                throw new DomainException(
                    'الفترة المحددة أقصر من مدة الزيارة.'
                );
            }

            $model->scheduleDates(array_unique($dates), $start, $end, $duration, $week);

            $_SESSION['notice'] = 'تم حفظ جدول الأسبوع واستبدال المواعيد المتاحة السابقة، مع الحفاظ على الحجوزات.';
        }

        // ==================================
        // Booking
        // ==================================

        elseif (
            $a === 'book' &&
            in_array(PAGE, ['public', 'admin'], true)
        ) {

            $id = (int) ($_POST['id'] ?? 0);
            $read = static fn($key) => trim(is_string($_POST[$key] ?? null) ? $_POST[$key] : '');
            $name = $read('name');
            $phone = meetingDigits($read('phone'));
            $email = meetingDigits($read('email'));
            $reason = $read('reason');
            $requestHash = null;
            $bookingPhase = 'receipt_lookup';
            if (PAGE === 'public') {
                $token = bookingToken($_POST['request_key'] ?? null);
                if (!$token) throw new DomainException('تعذر التحقق من رقم المحاولة. حدّث الصفحة ثم أعد المحاولة.');
                $requestHash = bookingRequestHash($token);
                // Check before validating the slot: it may already be booked by this very request.
                if ($model->bookingReceipt($requestHash)) {
                    $url = bookingReceiptUrl($token);
                    if ($bookingAjax) bookingJson(['ok'=>true,'receiptUrl'=>$url]);
                    header('Location: '.$url, true, 303); exit;
                }
            }

            $bookingPhase = 'validation';
            $fieldErrors = validateBookingFields($name, $phone, $email, $reason);
            $selectedBooking = $id > 0 ? $model->details($id) : null;
            if (!$selectedBooking || $selectedBooking['status'] !== 'available' ||
                $selectedBooking['day'] >= Slot::weekLimit($admin && PAGE === 'admin') ||
                $selectedBooking['day'].' '.$selectedBooking['start'] <= date('Y-m-d H:i:s')) {
                $fieldErrors['id'] = 'الموعد المحدد لم يعد متاحاً. يرجى اختيار موعد آخر.';
            }
            if ($fieldErrors) throw new DomainException('يرجى مراجعة البيانات المحددة.');

            // ==================================
            // Attachment Upload
            // ==================================

            $bookingPhase = 'attachment';
            $attachmentError = static function(string $message) use (&$fieldErrors): void {
                $fieldErrors['attachment'] = $message;
                throw new DomainException('يرجى مراجعة المرفق.');
            };
            $file = null;
            $u = $_FILES['attachment'] ?? null;

            if ($u && (!is_array($u) || !is_int($u['error'] ?? null))) $attachmentError('المرفق غير صالح.');
            if ($u && $u['error'] !== UPLOAD_ERR_NO_FILE) {

                if (
                    $u['error'] === UPLOAD_ERR_INI_SIZE ||
                    $u['error'] === UPLOAD_ERR_FORM_SIZE
                ) {
                    $attachmentError(
                        'حجم المرفق أكبر من الحد المسموح وهو 2 MB.'
                    );
                }

                if ($u['error'] === UPLOAD_ERR_PARTIAL) {
                    $attachmentError(
                        'لم يكتمل رفع المرفق. يرجى إعادة المحاولة.'
                    );
                }

                if ($u['error'] !== UPLOAD_ERR_OK) {
                    $attachmentError(
                        'حدث خطأ أثناء رفع المرفق.'
                    );
                }

                if ($u['size'] > 2097152) {
                    $attachmentError(
                        'حجم المرفق يتجاوز 2 MB.'
                    );
                }

                if (
                    $u['size'] <= 0 ||
                    !is_uploaded_file($u['tmp_name'])
                ) {
                    $attachmentError(
                        'المرفق فارغ أو غير صالح.'
                    );
                }

                $mime = (new finfo(FILEINFO_MIME_TYPE))
                    ->file($u['tmp_name']);

                $allowed = [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'application/pdf' => 'pdf'
                ];

                $ext = $allowed[$mime] ?? null;

                if (!$ext) {
                    $attachmentError(
                        'نوع المرفق غير مدعوم. الملفات المسموحة: JPG وPNG وPDF.'
                    );
                }

                if (!is_dir($dir) || !is_writable($dir)) {
                    error_log('Meeting uploads directory unavailable');

                    $attachmentError(
                        'خدمة رفع المرفقات غير متاحة حالياً. يرجى التواصل مع الإدارة.'
                    );
                }

                $file = bin2hex(random_bytes(16)) . '.' . $ext;

                if (!move_uploaded_file(
                    $u['tmp_name'],
                    $dir . '/' . $file
                )) {
                    $attachmentError(
                        'تعذر حفظ المرفق. يرجى إعادة المحاولة.'
                    );
                }
            }

            // ==================================
            // Save Booking To Database
            // ==================================

            $bookingPhase = 'save_transaction';
            $status = $admin && PAGE === 'admin'
                ? 'approved'
                : 'pending';

            try {
                if (PAGE === 'public') {
                    $result = $model->bookOnce($requestHash, $selectedBooking, $status, $name, $phone, $email, $reason, $file);
                    if ($result) {
                        // A simultaneous replay may have staged its own attachment; it was not used.
                        if (!$result['created'] && $file && is_file($dir.'/'.$file)) unlink($dir.'/'.$file);
                        $url = bookingReceiptUrl($bookingRequestToken);
                        if ($bookingAjax) bookingJson(['ok'=>true,'receiptUrl'=>$url]);
                        header('Location: '.$url, true, 303); exit;
                    }
                    $ok = false;
                } else {
                    $ok = $model->book($id,$status,$name,$phone,$email,$reason,$file,true);
                }
            } catch (Throwable $ex) {
                // If a commit response was lost, check the durable receipt before
                // cleaning up. Never delete an attachment on an ambiguous DB failure.
                if (PAGE === 'public') {
                    try {
                        $committed = $model->bookingReceipt($requestHash);
                        if (!$committed && $file && is_file($dir.'/'.$file)) unlink($dir.'/'.$file);
                    } catch (Throwable $cleanupEx) {
                        error_log('Booking cleanup could not verify database state.');
                        $committed = null;
                    }
                    if ($committed) {
                        $url = bookingReceiptUrl($bookingRequestToken);
                        if ($bookingAjax) bookingJson(['ok'=>true,'receiptUrl'=>$url]);
                        header('Location: '.$url, true, 303); exit;
                    }
                }
                throw $ex;
            }

            if (!$ok) {
                if ($file && is_file($dir.'/'.$file)) unlink($dir.'/'.$file);
                $fieldErrors['id'] = 'الموعد المحدد لم يعد متاحاً. يرجى اختيار موعد آخر.';
                throw new DomainException('يرجى اختيار موعد آخر.');
            }

            $_SESSION['notice'] = $status === 'approved' 
                ? 'تم اعتماد الموعد بنجاح.'
                : 'تم إرسال طلب الزيارة بنجاح، وهو الآن بانتظار موافقة الإدارة.';
        }

        // ==================================
        // Approve / Cancel Booking
        // ==================================

        elseif (
            $a === 'decision' &&
            $admin &&
            PAGE === 'admin'
        ) {

            $id = (int) ($_POST['id'] ?? 0);
            $decision = $_POST['decision'] ?? '';

            if ($id <= 0) {
                throw new DomainException('الموعد المحدد غير صالح.');
            }

            if (!in_array($decision, ['approved', 'cancel'], true)) {
                throw new DomainException('القرار المحدد غير صالح.');
            }

            $version = (string)($_POST['version'] ?? '');
            $hasApprovalEmail = $model->decide($id, $decision, $version);
            $_SESSION['notice'] = 'تم تحديث حالة الطلب.';
            if ($decision === 'approved' && !$hasApprovalEmail) $_SESSION['notice'] = 'تم اعتماد الموعد. لا يوجد بريد إلكتروني لهذا الطلب.';
            if ($decision === 'approved' && $hasApprovalEmail) {
                try { $sent = $mailer->send($id, $version); }
                catch (Throwable $ex) {
                    error_log('Approval notification error for slot '.$id);
                    $sent = false;
                }
                $_SESSION['notice'] = $sent
                    ? 'تم اعتماد الموعد وقَبِل خادم البريد رسالة الاعتماد للإرسال.'
                    : 'تم اعتماد الموعد، لكن تعذّر إرسال البريد. '.$mailer->lastFailureText().' يمكن إعادة المحاولة من سجل الطلبات.';
                if (!$sent) $_SESSION['notice_warning'] = true;
            }
            if ($decision === 'approved') {
                $_SESSION['approval_wa'] = ['id'=>$id,'version'=>$version];
            }
            $f = null;

            if (
                $decision === 'cancel' &&
                $f &&
                preg_match('/^[a-f0-9]{32}\.(jpg|png|pdf)$/D', $f) &&
                is_file($dir . '/' . $f)
            ) {
                unlink($dir . '/' . $f);
            }
        }

        elseif ($a === 'save_interview' && $admin && PAGE === 'admin') {
            $notes = is_string($_POST['notes'] ?? null) ? trim($_POST['notes']) : '';
            $attendance = $_POST['attendance'] ?? '';
            if (strlen($notes)>16000 || !in_array($attendance,['unknown','attended','absent'],true)) throw new DomainException('تحقق من الملاحظات وحالة الحضور.');
            $model->saveInterview((int)($_POST['id'] ?? 0),(string)($_POST['version'] ?? ''),$notes,$attendance);
            $_SESSION['notice']='تم حفظ ملاحظات المقابلة.';
        }
        elseif ($a === 'save_mail'   && $admin && PAGE === 'admin') {
            if (!$smtpHttps) throw new DomainException('افتح لوحة الإدارة عبر HTTPS قبل إدخال كلمة مرور البريد.');
            $smtpAddress = is_string($_POST['sender_email'] ?? null) ? trim($_POST['sender_email']) : '';
            $smtpName = is_string($_POST['sender_name'] ?? null) ? trim($_POST['sender_name']) : '';
            $smtpPort = in_array($_POST['smtp_port'] ?? null,['465','587'],true) ? (int)$_POST['smtp_port'] : 0;
            $smtpPassword = is_string($_POST['smtp_password'] ?? null) ? $_POST['smtp_password'] : '';
            unset($_POST['smtp_password']);
            try {
                $mailer->saveSettings($smtpAddress,$smtpName,$smtpPort,$smtpPassword);
            } finally {
                unset($smtpPassword);
            }
            $_SESSION['notice'] = 'تم حفظ إعدادات SMTP بأمان. اختبر الإرسال للتأكد من صحة الاتصال.';
        }
        elseif ($a === 'test_mail' && $admin && PAGE === 'admin') {
            if (!$smtpHttps) throw new DomainException('افتح لوحة الإدارة عبر HTTPS لاختبار إعدادات البريد.');
            $recipient = is_string($_POST['test_recipient'] ?? null) ? trim($_POST['test_recipient']) : '';
            $sent = $mailer->test($recipient);
            $_SESSION['notice'] = $sent
                ? 'قَبِل خادم SMTP رسالة الاختبار. تحقق من وصولها إلى صندوق الوارد أو البريد غير المرغوب فيه.'
                : 'لم ينجح اختبار SMTP. '.$mailer->lastFailureText();
            if (!$sent) $_SESSION['notice_warning'] = true;
        }
        elseif ($a === 'retry_mail' && $admin && PAGE === 'admin') {
            $mailer->requireConfigured();
            $id = (int)($_POST['id'] ?? 0);
            $sent = $mailer->send($id, (string)($_POST['version'] ?? ''));
            $_SESSION['notice'] = $sent ? 'قَبِل خادم البريد رسالة الاعتماد للإرسال.' : $mailer->lastFailureText();
            if (!$sent) $_SESSION['notice_warning'] = true;
        }

        else {
            throw new DomainException(
                'ليس لديك صلاحية لتنفيذ هذه العملية.'
            );
        }

        // ==================================
        // Redirect After Success
        // ==================================

        $target = $a === 'logout'
            ? '/meeting/login.php'
            : (
                ($a === 'login' || PAGE === 'admin')
                ? '/meeting/admin/'
                : '/meeting/'
            );

        $query = '';

        if (
            in_array($a, ['schedule', 'book', 'decision'], true) &&
            !empty($_POST['day'])
        ) {
            $query = '?' . http_build_query([
                'day' => $_POST['day']
            ]);
        }

        if (PAGE === 'admin') {
            $params = ['tab' => $a === 'schedule' ? 'create' : (in_array($a,['save_mail','test_mail'],true) ? 'mail' : ($_POST['tab'] ?? 'week')), 'day' => $_POST['day'] ?? ''];
            // Keep the current page and filters after approving or cancelling a request.
            if (in_array($a, ['decision','retry_mail','save_interview'], true)) {
                foreach (['q', 'status', 'filter_day', 'p'] as $key) {
                    if (isset($_GET[$key]) && is_string($_GET[$key])) {
                        $params[$key] = $_GET[$key];
                    }
                }
            }
            $query = '?' . http_build_query($params);
        }
        header('Location: ' . $target . $query, true, 303);
        exit;

    } catch (DomainException $ex) {

        // Safe validation messages
        $error = $ex->getMessage();
        if ($bookingAjax) bookingJson(['ok'=>false,'message'=>$error,'errors'=>(object)$fieldErrors], 422);

    } catch (PDOException $ex) {

        // Database details are private; a correlation reference helps diagnosis.
        if ($bookingAjax) bookingJson(bookingFailure($ex, $bookingPhase), 503);
        error_log($ex->getMessage());
        $error = 'تعذر حفظ البيانات في قاعدة البيانات. يرجى إعادة المحاولة أو التواصل مع الإدارة.';

    } catch (Throwable $ex) {

        // Unexpected errors are private.
        if ($bookingAjax) bookingJson(bookingFailure($ex, $bookingPhase), 500);
        error_log($ex->getMessage());
        $error = 'حدث خطأ أثناء تنفيذ العملية. يرجى إعادة المحاولة.';
    }
}

// ==========================================
// Render Views
// ==========================================

$csrf = e($_SESSION['csrf']);

if (PAGE === 'logout') {
    http_response_code(403);
    exit('طلب غير صالح');
}

if (PAGE === 'login') {
    require ROOT . '/app/Views/login.php';
    exit;
}

$panel = $admin && PAGE === 'admin';

$tab = $_POST['tab'] ?? $_GET['tab'] ?? 'week';
if (!in_array($tab,['create','week','all','mail','pending','accepted','rejected','history'],true)) $tab='week';
$smtpSettings = $panel ? $mailer->displaySettings() : [];
$smtpConfigured = !empty($smtpSettings['configured']);
$weekStart = date('Y-m-d', strtotime('-'.date('w').' days'));
$weekEnd = date('Y-m-d', strtotime($weekStart.' +7 days'));

$visits = $panel && in_array($tab,['week','all','pending','accepted','rejected','history'],true) ? $model->visits($tab==='week'?$weekStart:null,$weekEnd) : [];

// Dashboard summary counts (read-only; used for the pending-requests notice and week summary)
$counts = ['pending_total' => 0, 'pending' => 0, 'approved' => 0, 'rejected' => 0];
if ($panel) {
    foreach ($model->visits(null, null) as $row) {
        if ($row['status'] === 'pending') $counts['pending_total']++;
        if ($row['day'] >= $weekStart && $row['day'] < $weekEnd && isset($counts[$row['status']])) $counts[$row['status']]++;
    }
}
$now = date('Y-m-d H:i:s');
$sections = ['pending'=>0,'accepted'=>0,'rejected'=>0,'history'=>0];
$sectionOf = static function($v) use ($now) {
    if ($v['status']==='approved') return $v['day'].' '.$v['end'] <= $now ? 'history' : 'accepted';
    return $v['status'];
};
if ($panel) foreach ($model->visits(null,null) as $row) $sections[$sectionOf($row)]++;
if (isset($sections[$tab])) $visits=array_values(array_filter($visits,fn($v)=>$sectionOf($v)===$tab));
$filter = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';
if (isset($sections[$tab])) $filter='';
$search = is_string($_GET['q'] ?? null) ? meetingDigits(trim($_GET['q'])) : '';
$filterDay = is_string($_GET['filter_day'] ?? null) ? $_GET['filter_day'] : '';
$visits = array_values(array_filter($visits,fn($v)=>(!$filter || $v['status']===$filter) && (!$filterDay || $v['day']===$filterDay) && (!$search || stripos($v['name'].' '.$v['phone'].' '.$v['email'].' '.$v['reason'],$search)!==false)));
// Six cards per page for current-week visits; keep the archive at 25 rows.
$perPage = $tab === 'all' ? 25 : 6;
$pages = max(1, (int) ceil(count($visits) / $perPage));
$requestedPage = filter_var($_GET['p'] ?? 1, FILTER_VALIDATE_INT);
$page = max(1, min($pages, $requestedPage ?: 1));
$visits = array_slice($visits, ($page - 1) * $perPage, $perPage);
$dayCounts = $model->dayCounts($panel);
$savedScheduleDays = $panel && $tab === 'create' ? $model->savedDays() : [];
$days = array_keys($dayCounts);

$requestedDay = $_POST['day'] ?? $_GET['day'] ?? '';

$day = in_array($requestedDay, $days, true)
    ? $requestedDay
    : (array_key_first(array_filter($dayCounts, fn($n)=>$n>0)) ?? ($days[0] ?? ''));

$slots = $day ? $model->list($day) : [];

foreach ($slots as &$slot) {
    $slot['start'] = substr($slot['start'], 0, 5);
    $slot['end'] = substr($slot['end'], 0, 5);
}

unset($slot);

$notice = $_SESSION['notice'] ?? '';
$noticeWarning = !empty($_SESSION['notice_warning']);
$receiptToken = PAGE === 'public' ? bookingToken($_GET['receipt'] ?? null) : null;
$bookingReceipt = null;
if ($receiptToken) {
    try { $bookingReceipt = $model->bookingReceipt(bookingRequestHash($receiptToken)); }
    catch (Throwable $ex) { error_log($ex->getMessage()); $error = 'تعذر التحقق من حالة الطلب. يرجى إعادة المحاولة.'; }
    if (!$bookingReceipt && !$error) $error = 'لا يوجد إيصال لهذا الطلب في جلستك الحالية.';
}
$approvalWaUrl = '';
$approvalWaPending = $panel && isset($_SESSION['approval_wa']);
if ($approvalWaPending) {
    $ref = $_SESSION['approval_wa'];
    unset($_SESSION['approval_wa']);
    $contact = $model->approvedContact((int)$ref['id'],(string)$ref['version']);
    if ($contact) $approvalWaUrl = ApprovalMail::whatsappUrl($contact);
}
unset($_SESSION['notice'], $_SESSION['notice_warning'], $_SESSION['booking_receipt']);

$retrySlot = null;
$old = [];
if ($error !== '' && $bookingAttempt) {
    foreach (['name', 'phone', 'email', 'reason'] as $field) {
        $old[$field] = is_string($_POST[$field] ?? null) ? $_POST[$field] : '';
    }
    foreach ($slots as $slot) {
        if ((int)$slot['id'] === (int)($_POST['id'] ?? 0)
            && $slot['status'] === 'available'
            && $slot['day'].' '.$slot['start'] > date('Y-m-d H:i')) {
            $retrySlot = $slot;
            break;
        }
    }
}
$selectedSlot = $retrySlot;
if (!$panel && !$selectedSlot && is_string($_GET['slot'] ?? null) && ctype_digit($_GET['slot'])) {
    foreach ($slots as $candidate) {
        if ((int)$candidate['id'] === (int)$_GET['slot'] && $candidate['status'] === 'available' &&
            $candidate['day'].' '.$candidate['start'] > date('Y-m-d H:i')) {
            $selectedSlot = $candidate; break;
        }
    }
}
require ROOT . '/app/Views/visits.php';
