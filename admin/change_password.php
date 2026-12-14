<?php
require_once __DIR__ . '/../config/session.php';

require_once "../config/config.php";
require_once "../config/language.php";
require_once "../config/csrf.php";

// ==========================================
// ADMIN AUTHORIZATION - server side only
// ==========================================

if (empty($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

if (($_SESSION['role'] ?? '') !== 'admin') {
    // Students and any other role are rejected.
    header('Location: ../index.php');
    exit;
}

// Never trust an id supplied by the browser.
$adminId = (int)$_SESSION['user_id'];
$adminName = $_SESSION['full_name'] ?? 'Admin';
$csrfToken = ccsrf_token();

// Page-specific labels (config/language.php is not modified in this phase).
$labels = [
    'en' => [
        'title' => 'Change Password', 'intro' => 'Update your administrator password.',
        'current' => 'Current password', 'new' => 'New password',
        'confirm' => 'Confirm new password', 'submit' => 'Change Password',
        'hint' => 'Use at least 12 characters.',
        'fill' => 'Please fill in all fields.',
        'mismatch' => 'The new passwords do not match.',
        'short' => 'The new password must be at least 12 characters.',
        'invalid_current' => 'The current password is incorrect.',
        'same' => 'The new password must differ from the current password.',
        'csrf' => 'Your session expired. Please try again.',
        'error' => 'Password change failed. Please try again.',
        'success' => 'Your password has been changed. Please log in again with your new password.',
        'login' => 'Go to Login', 'back' => 'Back to Dashboard'
    ],
    'id' => [
        'title' => 'Ubah Kata Sandi', 'intro' => 'Perbarui kata sandi administrator Anda.',
        'current' => 'Kata sandi saat ini', 'new' => 'Kata sandi baru',
        'confirm' => 'Konfirmasi kata sandi baru', 'submit' => 'Ubah Kata Sandi',
        'hint' => 'Gunakan minimal 12 karakter.',
        'fill' => 'Harap isi semua kolom.',
        'mismatch' => 'Kata sandi baru tidak cocok.',
        'short' => 'Kata sandi baru minimal 12 karakter.',
        'invalid_current' => 'Kata sandi saat ini salah.',
        'same' => 'Kata sandi baru harus berbeda dari kata sandi saat ini.',
        'csrf' => 'Sesi Anda telah berakhir. Silakan coba lagi.',
        'error' => 'Gagal mengubah kata sandi. Silakan coba lagi.',
        'success' => 'Kata sandi Anda telah diubah. Silakan masuk lagi dengan kata sandi baru.',
        'login' => 'Ke Halaman Masuk', 'back' => 'Kembali ke Dasbor'
    ],
    'ar' => [
        'title' => 'تغيير كلمة المرور', 'intro' => 'قم بتحديث كلمة مرور المسؤول.',
        'current' => 'كلمة المرور الحالية', 'new' => 'كلمة المرور الجديدة',
        'confirm' => 'تأكيد كلمة المرور الجديدة', 'submit' => 'تغيير كلمة المرور',
        'hint' => 'استخدم 12 حرفاً على الأقل.',
        'fill' => 'يرجى ملء جميع الحقول.',
        'mismatch' => 'كلمتا المرور الجديدتين غير متطابقتين.',
        'short' => 'يجب أن تتكون كلمة المرور الجديدة من 12 حرفاً على الأقل.',
        'invalid_current' => 'كلمة المرور الحالية غير صحيحة.',
        'same' => 'يجب أن تختلف كلمة المرور الجديدة عن الحالية.',
        'csrf' => 'انتهت جلستك. يرجى المحاولة مرة أخرى.',
        'error' => 'فشل تغيير كلمة المرور. يرجى المحاولة مرة أخرى.',
        'success' => 'تم تغيير كلمة المرور. يرجى تسجيل الدخول مرة أخرى بكلمة المرور الجديدة.',
        'login' => 'الذهاب إلى تسجيل الدخول', 'back' => 'العودة إلى لوحة التحكم'
    ],
];
$L = $labels[$lang] ?? $labels['en'];

$error = '';
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // CSRF must be checked before any password verification or database write.
    if (!ccsrf_validate($_POST['csrf_token'] ?? '')) {

        $error = $L['csrf'];

    } else {

        $current = (string)($_POST['current_password'] ?? '');
        $new = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');

        if ($current === '' || $new === '' || $confirm === '') {

            $error = $L['fill'];

        } elseif ($new !== $confirm) {

            $error = $L['mismatch'];

        } elseif (strlen($new) < 12) {

            $error = $L['short'];

        } else {

            try {

                $db = new Database();
                $user = $db->get('users', ['id' => $adminId]);

                if ($user === false || $user === null) {
                    $error = $L['invalid_current'];
                } elseif (!password_verify($current, $user['password'])) {
                    $error = $L['invalid_current'];
                } elseif (password_verify($new, $user['password'])) {
                    $error = $L['same'];
                } else {
                    // Only the password column of the authenticated admin is updated.
                    $hash = password_hash($new, PASSWORD_DEFAULT);
                    $db->save('users', ['password' => $hash], ['id' => $adminId]);

                    ccsrf_rotate();

                    // Safe session teardown, following the existing logout flow.
                    $_SESSION = [];
                    session_destroy();

                    if (ini_get('session.use_cookies')) {
                        $params = session_get_cookie_params();
                        setcookie(
                            session_name(),
                            '',
                            time() - 42000,
                            $params['path'],
                            $params['domain'],
                            $params['secure'],
                            $params['httponly']
                        );
                    }

                    $success = true;
                    header('Refresh: 4; url=../login.php');
                }

            } catch (Throwable $e) {
                // No technical detail and no submitted values are exposed.
                $error = $L['error'];
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($lang) ?>" dir="<?= htmlspecialchars($dir) ?>">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title><?= htmlspecialchars($L['title']) ?> - CampusConnect</title>

<link rel="stylesheet" href="../node_modules/bootstrap/dist/css/<?= ($lang ?? 'en') === 'ar' ? 'bootstrap.rtl.min.css' : 'bootstrap.min.css' ?>">
<link rel="stylesheet" href="../assets/css/app.css">

<script src="../assets/js/dashboard.js" defer></script>

</head>

<body class="auth-page">

<div class="container py-5">

    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-6">

            <div class="card glass auth-card shadow">

                <div class="card-body p-4 p-md-5">

                    <div class="auth-brand mx-auto mb-4" aria-hidden="true">
                        <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                    </div>

                    <h1 class="h4 fw-bold text-center mb-2"><?= htmlspecialchars($L['title']) ?></h1>
                    <p class="text-body-secondary text-center mb-4"><?= htmlspecialchars($L['intro']) ?></p>

                    <div class="d-flex justify-content-center align-items-center gap-3 small mb-4">
                        <a href="?lang=en" class="text-decoration-none fw-semibold <?= $lang === 'en' ? 'text-primary' : 'text-body-secondary' ?>">English</a>
                        <span class="text-body-secondary opacity-50">|</span>
                        <a href="?lang=id" class="text-decoration-none fw-semibold <?= $lang === 'id' ? 'text-primary' : 'text-body-secondary' ?>">Indonesia</a>
                        <span class="text-body-secondary opacity-50">|</span>
                        <a href="?lang=ar" class="text-decoration-none fw-semibold <?= $lang === 'ar' ? 'text-primary' : 'text-body-secondary' ?>">العربية</a>
                    </div>

                    <?php if ($error !== ''): ?>
                        <div class="alert alert-danger" role="alert">
                            <?= htmlspecialchars($error) ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($success): ?>

                        <div class="alert alert-success" role="alert">
                            <?= htmlspecialchars($L['success']) ?>
                        </div>

                        <div class="text-center mt-4">
                            <a href="../login.php" class="btn btn-grad">
                                <?= htmlspecialchars($L['login']) ?>
                            </a>
                        </div>

                    <?php else: ?>

                        <form method="POST" action="change_password.php">

                            <input type="hidden" name="csrf_token"
                                   value="<?= htmlspecialchars($csrfToken) ?>">

                            <div class="mb-3">
                                <label for="currentPassword" class="form-label">
                                    <?= htmlspecialchars($L['current']) ?>
                                </label>
                                <input type="password" class="form-control"
                                       id="currentPassword" name="current_password"
                                       autocomplete="current-password" required>
                            </div>

                            <div class="mb-3">
                                <label for="newPassword" class="form-label">
                                    <?= htmlspecialchars($L['new']) ?>
                                </label>
                                <input type="password" class="form-control"
                                       id="newPassword" name="new_password"
                                       minlength="12" autocomplete="new-password" required>
                                <div class="form-text"><?= htmlspecialchars($L['hint']) ?></div>
                            </div>

                            <div class="mb-4">
                                <label for="confirmPassword" class="form-label">
                                    <?= htmlspecialchars($L['confirm']) ?>
                                </label>
                                <input type="password" class="form-control"
                                       id="confirmPassword" name="confirm_password"
                                       minlength="12" autocomplete="new-password" required>
                            </div>

                            <button type="submit" class="btn btn-grad w-100">
                                <?= htmlspecialchars($L['submit']) ?>
                            </button>

                        </form>

                        <div class="text-center mt-4">
                            <a href="dashboard.php" class="text-decoration-none d-inline-flex align-items-center gap-1">
                                <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M19 12H5"/><path d="m12 19-7-7 7-7"/></svg>
                                <?= htmlspecialchars($L['back']) ?>
                            </a>
                        </div>

                    <?php endif; ?>

                </div>

            </div>

        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
