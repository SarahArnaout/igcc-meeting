<?php
$pageTitle = 'تسجيل دخول الإدارة';
$panel = false;
require __DIR__ . '/partials/header.php';
?>

<div class="auth">
    <section class="panel" aria-labelledby="login-title">
        <h1 id="login-title">تسجيل دخول الإدارة</h1>
        <p class="lead">هذه الصفحة مخصصة للمخوّلين بإدارة الزيارات. أدخل بيانات حسابك للمتابعة.</p>

        <?php if ($error): ?>
            <p class="notice notice-error" role="alert" tabindex="-1" id="page-notice"><strong>تعذّر تسجيل الدخول.</strong><?= e($error) ?></p>
        <?php endif ?>

        <form method="post" action="/meeting/login.php">
            <input type="hidden" name="csrf" value="<?= $csrf ?>">

            <div class="field">
                <label for="username">اسم المستخدم</label>
                <input id="username" name="username" autocomplete="username" maxlength="100" required autofocus>
            </div>

            <div class="field">
                <label for="password">كلمة المرور</label>
                <input id="password" type="password" name="password" autocomplete="current-password" required>
            </div>

            <button class="btn-block" type="submit" name="action" value="login">تسجيل الدخول</button>
        </form>
    </section>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
