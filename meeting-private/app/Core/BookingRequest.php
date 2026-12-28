<?php
/** Shared digit and public booking validation helpers. */
function meetingDigits(string $value): string {
    return strtr($value, [
        '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
        '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9'
    ]);
}
function bookingToken($value): ?string {
    return is_string($value) && preg_match('/^[a-f0-9]{32}$/D', $value) ? $value : null;
}
function bookingRequestHash(string $token): string {
    $_SESSION['booking_scope'] ??= bin2hex(random_bytes(32));
    return hash_hmac('sha256', $token, $_SESSION['booking_scope']);
}
function bookingReceiptUrl(string $token): string {
    return '/meeting/?receipt=' . rawurlencode($token);
}
function bookingJson(array $data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-store, max-age=0');
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
/**
 * Safe user-facing diagnostics. Never include SQL, credentials, or personal fields.
 * The reference is logged so a server administrator can correlate the error.
 */
function bookingFailure(Throwable $ex, string $phase): array {
    $driver = $ex instanceof PDOException ? (int)($ex->errorInfo[1] ?? (is_numeric($ex->getCode()) ? $ex->getCode() : 0)) : 0;
    $code = 'SERVER_ERROR';
    $message = 'حدث خطأ أثناء تنفيذ خدمة الحجز على الخادم.';
    if ($ex instanceof PDOException) {
        $code = 'DB_ERROR';
        $message = 'تعذر تنفيذ عملية قاعدة البيانات.';
        if (in_array($driver, [1146,1054], true)) {
            $code = 'DB_SCHEMA';
            $message = 'بنية قاعدة بيانات الحجز غير مكتملة. يرجى إبلاغ مسؤول الموقع.';
        } elseif (in_array($driver, [1205,1213], true)) {
            $code = 'DB_BUSY';
            $message = 'قاعدة البيانات مشغولة مؤقتاً بعملية أخرى.';
        } elseif (in_array($driver, [1045,1044,1142,1143], true)) {
            $code = 'DB_PERMISSION';
            $message = 'خدمة الحجز ليست لديها صلاحية الوصول المطلوبة إلى قاعدة البيانات.';
        } elseif (in_array($driver, [2002,2003,2006,2013], true)) {
            $code = 'DB_UNAVAILABLE';
            $message = 'تعذر على الخادم الاتصال بقاعدة البيانات.';
        }
    }
    $ref = bin2hex(random_bytes(5));
    // Error code, class and phase are enough for first-line diagnostics;
    // no visitor names, phone numbers, SQL text or bind values are logged.
    error_log('Meeting booking ref='.$ref.' phase='.$phase.' code='.$code.' exception='.get_class($ex).' sqlstate='.preg_replace('/[^A-Z0-9]/i','',(string)$ex->getCode()).' driver='.$driver);
    return ['ok'=>false,'message'=>$message,'code'=>$code,'ref'=>$ref,'uncertain'=>true];
}
function validateBookingFields(string $name, string $phone, string $email, string $reason): array {
    $errors = [];
    if ($name === '') $errors['name'] = 'يرجى إدخال الاسم الكامل.';
    elseif (preg_match('/^.{1,150}$/usD', $name) !== 1) $errors['name'] = 'الاسم المدخل يتجاوز الطول المسموح.';
    elseif (count(preg_split('/\s+/u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: []) < 2) $errors['name'] = 'يرجى كتابة اسمين على الأقل.';
    if ($phone === '') $errors['phone'] = 'يرجى إدخال رقم الهاتف المحمول.';
    elseif (!preg_match('/^09[0-9]{8}$/D', $phone)) $errors['phone'] = 'أدخل رقم موبايل سوري يبدأ بـ 09 ويتكون من 10 أرقام.';
    if ($email !== '' && (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL))) $errors['email'] = 'البريد الإلكتروني غير صحيح. يرجى التحقق منه.';
    if ($reason === '') $errors['reason'] = 'يرجى كتابة سبب الزيارة.';
    elseif (preg_match('/^.{1,3000}$/usD', $reason) !== 1) $errors['reason'] = 'سبب الزيارة يتجاوز الطول المسموح.';
    return $errors;
}
