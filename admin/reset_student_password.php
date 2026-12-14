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
    header('Location: ../index.php');
    exit;
}

$adminId = (int)$_SESSION['user_id'];
$adminName = $_SESSION['full_name'] ?? 'Admin';
$csrfToken = ccsrf_token();

// Page-specific labels (config/language.php is not modified).
$local = [
    'en' => [
        'title' => 'Reset Student Password', 'intro' => 'Choose a student account and set a new password.',
        'nav' => 'Reset Student Password',
        'id' => 'ID', 'name' => 'Student Name', 'email' => 'Email', 'select' => 'Select',
        'new' => 'New password', 'confirm' => 'Confirm new password', 'hint' => 'Use at least 12 characters.',
        'submit' => 'Reset Password', 'back' => 'Back to Dashboard',
        'fill' => 'Please fill in all fields.', 'mismatch' => 'The new passwords do not match.',
        'short' => 'The new password must be at least 12 characters.',
        'invalid' => 'The selected account is not a valid student.',
        'csrf' => 'Your session expired. Please try again.',
        'error' => 'Password reset failed. Please try again.',
        'success' => 'The student password has been reset successfully.',
        'no_students' => 'No student accounts are available.'
    ],
    'id' => [
        'title' => 'Atur Ulang Kata Sandi Mahasiswa', 'intro' => 'Pilih akun mahasiswa dan tetapkan kata sandi baru.',
        'nav' => 'Atur Ulang Kata Sandi Mahasiswa',
        'id' => 'ID', 'name' => 'Nama Mahasiswa', 'email' => 'Email', 'select' => 'Pilih',
        'new' => 'Kata sandi baru', 'confirm' => 'Konfirmasi kata sandi baru', 'hint' => 'Gunakan minimal 12 karakter.',
        'submit' => 'Atur Ulang Kata Sandi', 'back' => 'Kembali ke Dasbor',
        'fill' => 'Harap isi semua kolom.', 'mismatch' => 'Kata sandi baru tidak cocok.',
        'short' => 'Kata sandi baru minimal 12 karakter.',
        'invalid' => 'Akun yang dipilih bukan mahasiswa yang valid.',
        'csrf' => 'Sesi Anda telah berakhir. Silakan coba lagi.',
        'error' => 'Gagal mengatur ulang kata sandi. Silakan coba lagi.',
        'success' => 'Kata sandi mahasiswa berhasil diatur ulang.',
        'no_students' => 'Tidak ada akun mahasiswa yang tersedia.'
    ],
    'ar' => [
        'title' => 'إعادة تعيين كلمة مرور الطالب', 'intro' => 'اختر حساب طالب وحدد كلمة مرور جديدة.',
        'nav' => 'إعادة تعيين كلمة مرور الطالب',
        'id' => 'المعرّف', 'name' => 'اسم الطالب', 'email' => 'البريد الإلكتروني', 'select' => 'اختيار',
        'new' => 'كلمة المرور الجديدة', 'confirm' => 'تأكيد كلمة المرور الجديدة', 'hint' => 'استخدم 12 حرفاً على الأقل.',
        'submit' => 'إعادة تعيين كلمة المرور', 'back' => 'العودة إلى لوحة التحكم',
        'fill' => 'يرجى ملء جميع الحقول.', 'mismatch' => 'كلمتا المرور الجديدتين غير متطابقتين.',
        'short' => 'يجب أن تتكون كلمة المرور الجديدة من 12 حرفاً على الأقل.',
        'invalid' => 'الحساب المحدد ليس طالباً صالحاً.',
        'csrf' => 'انتهت جلستك. يرجى المحاولة مرة أخرى.',
        'error' => 'فشل إعادة تعيين كلمة المرور. يرجى المحاولة مرة أخرى.',
        'success' => 'تمت إعادة تعيين كلمة مرور الطالب بنجاح.',
        'no_students' => 'لا توجد حسابات طلاب متاحة.'
    ],
];
$L = $local[$lang] ?? $local['en'];

$messages = [
    'success' => ['message' => $L['success'], 'class' => 'alert-success'],
    'invalid' => ['message' => $L['invalid'], 'class' => 'alert-warning'],
    'csrf' => ['message' => $L['csrf'], 'class' => 'alert-warning'],
    'error' => ['message' => $L['error'], 'class' => 'alert-danger'],
];

$flash = '';
$flashClass = 'alert-info';
if (isset($_GET['success'])) {
    $flash = $L['success'];
    $flashClass = 'alert-success';
} elseif (isset($_GET['error']) && isset($messages[$_GET['error']])) {
    $flash = $messages[$_GET['error']]['message'];
    $flashClass = $messages[$_GET['error']]['class'];
}

if (!function_exists('ccResetRedirect')) {
    function ccResetRedirect($query)
    {
        global $lang;
        header('Location: reset_student_password.php?' . $query . '&lang=' . urlencode($lang));
        exit;
    }
}

// POST is the only password-change path.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!ccsrf_validate($_POST['csrf_token'] ?? '')) {
        ccResetRedirect('error=csrf');
    }

    $studentId = (int)($_POST['student_id'] ?? 0);
    $new = (string)($_POST['new_password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');

    if ($studentId < 1 || $new === '' || $confirm === '') {
        ccResetRedirect('error=fill');
    }

    if ($new !== $confirm) {
        ccResetRedirect('error=invalid');
    }

    if (strlen($new) < 12) {
        ccResetRedirect('error=short');
    }

    try {
        $db = new Database();
        $student = $db->get('users', ['id' => $studentId]);

        if ($student === false || $student === null || ($student['role'] ?? '') !== 'student') {
            ccResetRedirect('error=invalid');
        }

        // Only the password column of the verified student is written.
        $hash = password_hash($new, PASSWORD_DEFAULT);
        $db->save('users', ['password' => $hash], ['id' => $studentId]);

        ccsrf_rotate();
        ccResetRedirect('success=1');

    } catch (Throwable $e) {
        // No technical detail, password, or hash is exposed.
        ccResetRedirect('error=error');
    }
}

$db = new Database();

try {
    $students = $db->getWhere('users', ['role' => 'student']);
} catch (RuntimeException $e) {
    $students = [];
}
?>
<!DOCTYPE html>
<html
    lang="<?= htmlspecialchars($lang) ?>"
    dir="<?= htmlspecialchars($dir) ?>"
    data-bs-theme="dark"
>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($L['title']) ?> - CampusConnect</title>
<link rel="stylesheet" href="../node_modules/bootstrap/dist/css/<?= ($lang ?? 'en') === 'ar' ? 'bootstrap.rtl.min.css' : 'bootstrap.min.css' ?>">
<link rel="stylesheet" href="../assets/css/app.css">
<script src="../assets/js/dashboard.js" defer></script>
</head>
<body class="admin-bg">
<div class="container-fluid">
    <div class="row">
        <aside class="col-12 col-lg-2 col-xl-2 p-0">
            <div id="sidebarNav" class="sidebar collapse d-lg-block">
                <div class="glass-admin d-flex flex-column p-3 min-vh-100">
                    <div class="d-flex align-items-center gap-2 mb-4">
                        <div class="stat-tile purple" style="width:42px;height:42px;font-size:22px;">
                            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M22 10v6"/><path d="M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>
                        </div>
                        <h2 class="h5 mb-0 fw-bold">Campus<span class="accent-icon">Connect</span></h2>
                    </div>
                    <nav class="nav flex-column">
                        <p class="text-uppercase text-muted small fw-semibold mb-2 mt-3"><?= t('main_menu') ?></p>
                        <a href="dashboard.php" class="nav-link d-flex align-items-center gap-2 rounded-3 mb-1">
                            <span class="accent-icon d-inline-flex"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M9 22v-9h6v9"/></svg></span>
                            <?= t('dashboard') ?>
                        </a>
                        <a href="events.php" class="nav-link d-flex align-items-center gap-2 rounded-3 mb-1">
                            <span class="accent-icon d-inline-flex"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg></span>
                            <?= t('manage_events') ?>
                        </a>
                        <a href="registrations.php" class="nav-link d-flex align-items-center gap-2 rounded-3 mb-1">
                            <span class="accent-icon d-inline-flex"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><rect x="8" y="2" width="8" height="4" rx="1"/><path d="M8 12h8M8 16h5"/></svg></span>
                            <?= t('registrations') ?>
                        </a>
                        <p class="text-uppercase text-muted small fw-semibold mb-2 mt-4"><?= t('other') ?></p>
                        <a href="change_password.php" class="nav-link d-flex align-items-center gap-2 rounded-3 mb-1">
                            <span class="accent-icon d-inline-flex"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg></span>
                            Reset My Password
                        </a>
                        <a href="reset_student_password.php" class="nav-link active text-bg-primary d-flex align-items-center gap-2 rounded-3 mb-1">
                            <span class="accent-icon d-inline-flex"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/><path d="M12 15v2"/></svg></span>
                            <?= htmlspecialchars($L['nav']) ?>
                        </a>
                        <a href="../index.php" class="nav-link d-flex align-items-center gap-2 rounded-3 mb-1">
                            <span class="accent-icon d-inline-flex"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10"/><path d="M2 12h20"/><path d="M12 2a15 15 0 0 1 4 10 15 15 0 0 1-4 10 15 15 0 0 1-4-10 15 15 0 0 1 4-10z"/></svg></span>
                            <?= t('view_website') ?>
                        </a>
                        <form method="POST" action="logout.php" class="m-0">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                            <button type="submit" class="nav-link d-flex align-items-center gap-2 rounded-3 w-100 text-start border-0 bg-transparent">
                                <span class="accent-icon d-inline-flex"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/></svg></span>
                                <?= t('logout') ?>
                            </button>
                        </form>
                    </nav>
                </div>
            </div>
        </aside>
        <main class="col">
            <header class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
                <button id="menuToggle" class="btn btn-outline-light d-lg-none" type="button" data-bs-toggle="collapse" data-bs-target="#sidebarNav" aria-controls="sidebarNav" aria-expanded="false" aria-label="Open menu">
                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3 12h18M3 6h18M3 18h18"/></svg>
                </button>
                <div class="d-flex align-items-center gap-2 small">
                    <a href="?lang=en" class="nav-link p-0 small fw-semibold <?= $lang === 'en' ? 'text-primary' : 'text-muted' ?>">English</a>
                    <a href="?lang=id" class="nav-link p-0 small fw-semibold <?= $lang === 'id' ? 'text-primary' : 'text-muted' ?>">Indonesia</a>
                    <a href="?lang=ar" class="nav-link p-0 small fw-semibold <?= $lang === 'ar' ? 'text-primary' : 'text-muted' ?>">العربية</a>
                </div>
                <div class="d-flex align-items-center gap-3">
                    <button id="themeToggle" class="btn btn-grad rounded-circle d-inline-flex align-items-center justify-content-center" type="button" style="width:46px;height:46px;" aria-label="Change theme">
                        <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>
                    </button>
                    <div class="d-flex align-items-center gap-2">
                        <div class="stat-tile purple rounded-circle d-flex align-items-center justify-content-center" style="width:46px;height:46px;font-size:20px;">
                            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                        </div>
                        <div class="d-none d-sm-block">
                            <strong class="d-block"><?= htmlspecialchars($adminName) ?></strong>
                            <small class="text-muted">Administrator</small>
                        </div>
                    </div>
                </div>
            </header>

            <section class="mb-4">
                <p class="text-uppercase text-muted small fw-semibold mb-1"><?= t('other') ?></p>
                <h1 class="h3 fw-bold mb-1"><?= htmlspecialchars($L['title']) ?></h1>
                <p class="text-muted mb-0"><?= htmlspecialchars($L['intro']) ?></p>
            </section>

            <?php if ($flash !== ''): ?>
                <div class="alert <?= htmlspecialchars($flashClass) ?>" role="status"><?= htmlspecialchars($flash) ?></div>
            <?php endif; ?>

            <form method="POST" action="reset_student_password.php">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">

                <div class="card glass-admin shadow-sm mb-4">
                    <div class="card-body">
                        <?php if (count($students) > 0): ?>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0">
                                    <thead>
                                        <tr>
                                            <th scope="col"><?= htmlspecialchars($L['select']) ?></th>
                                            <th scope="col"><?= htmlspecialchars($L['id']) ?></th>
                                            <th scope="col"><?= htmlspecialchars($L['name']) ?></th>
                                            <th scope="col"><?= htmlspecialchars($L['email']) ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($students as $student): ?>
                                            <tr>
                                                <td>
                                                    <input class="form-check-input" type="radio" name="student_id" id="student<?= (int)$student['id'] ?>" value="<?= (int)$student['id'] ?>" required>
                                                </td>
                                                <td class="fw-semibold"><?= (int)$student['id'] ?></td>
                                                <td><?= htmlspecialchars($student['full_name']) ?></td>
                                                <td><?= htmlspecialchars($student['email']) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <p class="text-muted mb-0"><?= htmlspecialchars($L['no_students']) ?></p>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="card glass-admin shadow-sm">
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="newPassword" class="form-label"><?= htmlspecialchars($L['new']) ?></label>
                                <input type="password" class="form-control" id="newPassword" name="new_password" minlength="12" autocomplete="new-password" required>
                                <div class="form-text"><?= htmlspecialchars($L['hint']) ?></div>
                            </div>
                            <div class="col-md-6">
                                <label for="confirmPassword" class="form-label"><?= htmlspecialchars($L['confirm']) ?></label>
                                <input type="password" class="form-control" id="confirmPassword" name="confirm_password" minlength="12" autocomplete="new-password" required>
                            </div>
                        </div>
                        <div class="d-flex flex-wrap gap-2 mt-4">
                            <button type="submit" class="btn btn-grad"><?= htmlspecialchars($L['submit']) ?></button>
                            <a href="dashboard.php" class="btn btn-outline-secondary"><?= htmlspecialchars($L['back']) ?></a>
                        </div>
                    </div>
                </div>
            </form>

            <footer class="dashboard-footer text-center py-4 text-body-secondary small">
                &copy; 2026 CampusConnect. <?= t('footer') ?>
            </footer>
        </main>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
