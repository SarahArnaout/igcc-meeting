<?php
/**
 * Shared page header. Expects: $pageTitle (string).
 * Optional: $panel (bool) — true when the administrator dashboard is shown.
 */
$isPanel = !empty($panel);
$isLogin = defined('PAGE') && PAGE === 'login';
$isPublic = defined('PAGE') && PAGE === 'public';
?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1,interactive-widget=resizes-content">
    <meta name="robots" content="noindex,nofollow">
    <title><?= e($pageTitle) ?> | لجنة مكافحة الكسب غير المشروع</title>
    <link rel="stylesheet" href="/meeting/assets/css/style.css?v=33">
<?php if ($isPublic): ?><link rel="stylesheet" href="/meeting/assets/css/booking.css?v=36"><?php endif ?>
<?php if ($isPanel): ?><link rel="stylesheet" href="/meeting/assets/css/admin.css?v=43"><?php endif ?>
</head>
<body<?= $isPublic ? ' class="public-booking"' : ($isPanel ? ' class="admin-dashboard"' : '') ?>>
<a class="skip-link" href="#main">الانتقال إلى المحتوى الرئيسي</a>

<header class="site-header">
    <div class="wrap">
        <a class="brand" href="/meeting/">
            <span class="brand-emblem">
                <img src="/meeting/assets/images/logo-formal.png" alt="شعار لجنة مكافحة الكسب غير المشروع" width="224" height="209">
            </span>
            <span class="brand-text">
                <strong>لجنة مكافحة الكسب غير المشروع</strong>
                <small><?= $isPublic ? 'حجز الزيارات' : 'نظام إدارة وتنظيم الزيارات' ?></small>
            </span>
        </a>

        <nav class="main-nav" aria-label="التنقل الرئيسي">
            <?php if ($isPanel): ?>
                <span class="admin-header-label">لوحة الإدارة</span>
                <form method="post" action="/meeting/logout.php">
                    <input type="hidden" name="csrf" value="<?= $csrf ?>">
                    <button type="submit" name="action" value="logout">تسجيل الخروج</button>
                </form>
            <?php elseif ($isLogin): ?>
                <a href="/meeting/">صفحة الحجز</a>
            <?php else: ?>
              
            <?php endif ?>
        </nav>
    </div>
</header>

<main id="main">
