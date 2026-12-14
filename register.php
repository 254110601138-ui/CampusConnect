
<?php
require_once 'config/language.php';
require_once 'config/config.php';
require_once 'config/csrf.php';

// CSRF error messages (there is no existing translation key for this).
$csrfErrors = [
    'en' => 'Your session has expired. Please try again.',
    'id' => 'Sesi Anda telah berakhir. Silakan coba lagi.',
    'ar' => 'انتهت جلستك. يرجى المحاولة مرة أخرى.',
];

$error = '';
$csrfToken = ccsrf_token();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // CSRF validation happens before any database query or account creation.
    if (!ccsrf_validate($_POST['csrf_token'] ?? '')) {

        $error = $csrfErrors[$lang] ?? $csrfErrors['en'];

    } else {

        $full_name = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';

        if ($full_name === '' || $email === '' || $password === '') {
            $error = t('fill_fields');

        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = t('invalid_email');

        } elseif (strlen($password) < 6) {
            $error = t('password_short');

        } elseif ($password !== $confirm_password) {
            $error = t('password_mismatch');

        } else {

            // Lecturer-provided Database class with bound values.
            $db = new Database();

            if ($db->countWhere('users', ['email' => $email]) > 0) {

                $error = t('email_exists');

            } else {

                $hashed_password = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                try {

                    $db->insert('users', [
                        'full_name' => $full_name,
                        'email'     => $email,
                        'password'  => $hashed_password,
                        'role'      => 'student'
                    ]);

                    // Rotate the token after a successful registration.
                    ccsrf_rotate();

                    header('Location: login.php?registered=1');
                    exit;

                } catch (RuntimeException $e) {

                    // The UNIQUE email index can still be hit by a parallel request.
                    // Technical details are logged privately by the Database class.
                    if ($db->countWhere('users', ['email' => $email]) > 0) {
                        $error = t('email_exists');
                    } else {
                        $error = t('fill_fields');
                    }
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="<?= htmlspecialchars($lang) ?>" dir="<?= $dir ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= t('create_account') ?> - CampusConnect</title>

    <link rel="stylesheet" href="node_modules/bootstrap/dist/css/<?= ($lang ?? 'en') === 'ar' ? 'bootstrap.rtl.min.css' : 'bootstrap.min.css' ?>">
    <link rel="stylesheet" href="assets/css/app.css">
</head>

<body class="auth-page">

<div class="container-fluid p-0">

    <div class="row g-0 min-vh-100">

        <!-- BRAND PANEL -->
        <div class="col-lg-6 d-none d-lg-flex auth-visual align-items-center">

            <div class="auth-visual-content p-5">

                <a href="index.php" class="d-inline-flex align-items-center gap-3 text-white text-decoration-none mb-5">
                    <span class="stat-tile purple" style="width:46px;height:46px;font-size:22px;">
                        <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M22 10v6"/><path d="M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>
                    </span>
                    <span class="h4 mb-0 fw-bold">Campus<span class="text-info">Connect.</span></span>
                </a>

                <p class="auth-eyebrow"><?= t('tagline') ?></p>

                <h2 class="fw-bold mb-4">
                    <?= t('discover') ?><br>
                    <span><?= t('connect') ?></span>
                </h2>

                <p class="lead opacity-75 mb-5"><?= t('description') ?></p>

                <div class="d-flex flex-column gap-3">

                    <div class="auth-feature">
                        <span class="auth-feature-icon"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg></span>
                        <span><?= t('auth_feature_1') ?></span>
                    </div>

                    <div class="auth-feature">
                        <span class="auth-feature-icon"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg></span>
                        <span><?= t('auth_feature_2') ?></span>
                    </div>

                    <div class="auth-feature">
                        <span class="auth-feature-icon"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m12 3 1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9L12 3z"/></svg></span>
                        <span><?= t('auth_feature_3') ?></span>
                    </div>

                </div>

                <p class="mt-5 pt-4 border-top border-white-25 small opacity-75 mb-0">
                    &copy; 2026 CampusConnect. <?= t('footer') ?>
                </p>

            </div>

        </div>

        <!-- FORM PANEL -->
        <div class="col-lg-6 d-flex align-items-center justify-content-center p-3 p-md-5">

            <div class="auth-form-wrap w-100">

                <div class="d-lg-none text-center mb-4">
                    <a href="index.php" class="d-inline-flex align-items-center gap-2 text-decoration-none">
                        <span class="auth-brand" style="width:46px;height:46px;font-size:22px;border-radius:14px;">
                            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 10v6"/><path d="M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>
                        </span>
                        <span class="h4 mb-0 fw-bold text-body">Campus<span class="text-primary">Connect.</span></span>
                    </a>
                </div>

                <div class="card glass auth-card shadow">

                <div class="card-body p-4 p-md-5">

                    <div class="auth-brand mx-auto mb-4" aria-hidden="true">
                        <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 10v6"/><path d="M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>
                    </div>

                    <?php if (isset($_SESSION['user_id'])): ?>
                        <div class="alert alert-info py-2 small d-flex justify-content-between align-items-center gap-2" role="status">
                            <span><?= t('hello') ?>, <strong><?= htmlspecialchars($_SESSION['full_name'] ?? '') ?></strong></span>
                            <form method="POST" action="admin/logout.php" class="m-0">
                                <input type="hidden" name="csrf_token"
                                       value="<?= htmlspecialchars($csrfToken) ?>">
                                <button type="submit" class="btn btn-link alert-link p-0 border-0 small">
                                    <?= t('logout') ?>
                                </button>
                            </form>
                        </div>
                    <?php endif; ?>

                    <!-- Language Selector -->
                    <div class="d-flex justify-content-center align-items-center gap-3 small mb-4">
                        <a href="?lang=en" class="text-decoration-none fw-semibold <?= $lang === 'en' ? 'text-primary' : 'text-body-secondary' ?>">English</a>
                        <span class="text-body-secondary opacity-50">|</span>
                        <a href="?lang=id" class="text-decoration-none fw-semibold <?= $lang === 'id' ? 'text-primary' : 'text-body-secondary' ?>">Indonesia</a>
                        <span class="text-body-secondary opacity-50">|</span>
                        <a href="?lang=ar" class="text-decoration-none fw-semibold <?= $lang === 'ar' ? 'text-primary' : 'text-body-secondary' ?>">العربية</a>
                    </div>

                    <h1 class="h3 fw-bold text-center mb-2"><?= t('create_account') ?></h1>

                    <p class="text-body-secondary text-center mb-4"><?= t('register_title') ?></p>

                    <?php if ($error): ?>
                        <div class="alert alert-danger" role="alert">
                            <?= htmlspecialchars($error) ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST">

                        <input type="hidden" name="csrf_token"
                               value="<?= htmlspecialchars($csrfToken) ?>">

                        <div class="mb-3">

                            <label for="fullName" class="form-label"><?= t('full_name') ?></label>

                            <input
                                type="text"
                                name="full_name"
                                id="fullName"
                                class="form-control"
                                placeholder="<?= t('enter_full_name') ?>"
                                value="<?= htmlspecialchars($_POST['full_name'] ?? '') ?>"
                                required
                            >

                        </div>

                        <div class="mb-3">

                            <label for="registerEmail" class="form-label"><?= t('email_address') ?></label>

                            <input
                                type="email"
                                name="email"
                                id="registerEmail"
                                class="form-control"
                                placeholder="<?= t('enter_email') ?>"
                                value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                                required
                            >

                        </div>

                        <div class="mb-3">

                            <label for="registerPassword" class="form-label"><?= t('password') ?></label>

                            <div class="input-group">

                                <input
                                    type="password"
                                    name="password"
                                    id="registerPassword"
                                    class="form-control"
                                    placeholder="<?= t('password_hint') ?>"
                                    required
                                >

                                <button
                                    type="button"
                                    class="btn btn-outline-secondary"
                                    onclick="togglePassword('registerPassword', this)"
                                    aria-label="<?= t('show_password') ?>"
                                >
                                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/></svg>
                                </button>

                            </div>

                        </div>

                        <div class="mb-4">

                            <label for="confirmPassword" class="form-label"><?= t('confirm_password') ?></label>

                            <div class="input-group">

                                <input
                                    type="password"
                                    name="confirm_password"
                                    id="confirmPassword"
                                    class="form-control"
                                    placeholder="<?= t('repeat_password') ?>"
                                    required
                                >

                                <button
                                    type="button"
                                    class="btn btn-outline-secondary"
                                    onclick="togglePassword('confirmPassword', this)"
                                    aria-label="<?= t('show_password') ?>"
                                >
                                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/></svg>
                                </button>

                            </div>

                        </div>

                        <button type="submit" class="btn btn-grad w-100">
                            <?= t('create_account') ?>
                        </button>

                    </form>

                    <p class="text-center text-body-secondary mt-4 mb-1">
                        <?= t('already_account') ?>
                        <a href="login.php" class="text-decoration-none">
                            <?= t('login') ?>
                        </a>
                    </p>

                    <p class="text-center mb-0">
                        <a href="index.php" class="text-decoration-none"><?= t('home') ?></a>
                    </p>

                </div>

                </div>

                <p class="text-center text-body-secondary small mt-4 mb-0">
                    <a href="index.php" class="text-decoration-none d-inline-flex align-items-center gap-1">
                        <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M19 12H5"/><path d="m12 19-7-7 7-7"/></svg>
                        <?= t('home') ?>
                    </a>
                </p>

            </div>

        </div>

    </div>

</div>

<script>

const ICON_EYE =
    '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/></svg>';

const ICON_EYE_OFF =
    '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M17.94 17.94A10 10 0 0 1 12 20c-6.4 0-10-7-10-7a18.4 18.4 0 0 1 5.06-5.94M9.9 4.24A9 9 0 0 1 12 4c6.4 0 10 7 10 7a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><path d="M1 1l22 22"/></svg>';

function togglePassword(inputId, button) {

    const password = document.getElementById(inputId);

    if (password.type === "password") {

        password.type = "text";
        button.innerHTML = ICON_EYE_OFF;
        button.setAttribute("aria-label", "<?= t('hide_password') ?>");

    } else {

        password.type = "password";
        button.innerHTML = ICON_EYE;
        button.setAttribute("aria-label", "<?= t('show_password') ?>");

    }
}

</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
