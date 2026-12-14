<?php
require_once __DIR__ . '/config/session.php';

require_once __DIR__ . "/config/config.php";
require_once __DIR__ . "/config/language.php";
require_once __DIR__ . "/config/csrf.php";
require_once __DIR__ . "/config/event_status.php";

// Page-specific labels (config/language.php is not modified in this phase).
$labels = [
    'en' => [
        'details' => 'Event Details', 'not_found' => 'Event Not Found',
        'not_found_desc' => 'The event you are looking for does not exist or is no longer available.',
        'back' => 'Back to Events', 'description' => 'Description',
        'seats' => 'seats', 'view_all' => 'View all events',
        'login_register' => 'Login to Register', 'register' => 'Register for Event',
        'admin_note' => 'Admin accounts cannot register for events.',
        'status' => 'Status', 'missing' => 'No event was specified.'
    ],
    'id' => [
        'details' => 'Detail Acara', 'not_found' => 'Acara Tidak Ditemukan',
        'not_found_desc' => 'Acara yang Anda cari tidak ada atau sudah tidak tersedia.',
        'back' => 'Kembali ke Acara', 'description' => 'Deskripsi',
        'seats' => 'kursi', 'view_all' => 'Lihat semua acara',
        'login_register' => 'Masuk untuk Mendaftar', 'register' => 'Daftar Acara',
        'admin_note' => 'Akun admin tidak dapat mendaftar acara.',
        'status' => 'Status', 'missing' => 'Tidak ada acara yang ditentukan.'
    ],
    'ar' => [
        'details' => 'تفاصيل الفعالية', 'not_found' => 'الفعالية غير موجودة',
        'not_found_desc' => 'الفعالية التي تبحث عنها غير موجودة أو لم تعد متاحة.',
        'back' => 'العودة إلى الفعاليات', 'description' => 'الوصف',
        'seats' => 'مقعد', 'view_all' => 'عرض جميع الفعاليات',
        'login_register' => 'تسجيل الدخول للتسجيل', 'register' => 'التسجيل في الفعالية',
        'admin_note' => 'لا يمكن لحسابات المسؤول التسجيل في الفعاليات.',
        'status' => 'الحالة', 'missing' => 'لم يتم تحديد فعالية.'
    ],
];
$L = $labels[$lang] ?? $labels['en'];

// Token for the logout POST form in the user dropdown.
$logoutToken = ccsrf_token();

$db = new Database();

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$event = null;

if ($id > 0) {
    try {
        $rows = $db->sql(
            "SELECT e.*, c.category_name
             FROM events e
             LEFT JOIN categories c ON e.category_id = c.id
             WHERE e.id = :id",
            [':id' => $id]
        );
        $event = $rows[0] ?? null;
    } catch (RuntimeException $e) {
        $event = null;
    }
}

if ($event === null) {
    http_response_code(404);
}

$langBase = $id > 0 ? '?id=' . $id . '&lang=' : '?lang=';
$image = !empty($event['image'])
    ? $event['image']
    : 'images/campus-bg.png';

$status = $event ? cc_event_classify($event) : 'schedule_incomplete';
$statusClass = cc_event_badge_class($status);

$loggedIn = isset($_SESSION['user_id']);
$isAdmin = ($_SESSION['role'] ?? '') === 'admin';
$capacity = (int)($event['capacity'] ?? 100);
?>

<!DOCTYPE html>
<html lang="<?= htmlspecialchars($lang) ?>" dir="<?= htmlspecialchars($dir) ?>">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title><?= htmlspecialchars($event['title'] ?? $L['not_found']) ?> - CampusConnect</title>

<link rel="stylesheet" href="node_modules/bootstrap/dist/css/<?= ($lang ?? 'en') === 'ar' ? 'bootstrap.rtl.min.css' : 'bootstrap.min.css' ?>">
<link rel="stylesheet" href="assets/css/app.css">

</head>

<body>

<!-- NAVBAR -->

<header class="navbar navbar-expand-lg glass sticky-top">

    <div class="container-fluid">

        <a href="index.php" class="navbar-brand fw-bold fs-4">
            Campus<span class="text-primary">Connect.</span>
        </a>

        <button
            class="navbar-toggler"
            type="button"
            data-bs-toggle="collapse"
            data-bs-target="#mainNav"
            aria-controls="mainNav"
            aria-expanded="false"
            aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="mainNav">

            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <li class="nav-item">
                    <a href="index.php" class="nav-link"><?= t('home') ?></a>
                </li>
                <li class="nav-item">
                    <a href="events.php" class="nav-link"><?= t('events') ?></a>
                </li>
                <li class="nav-item">
                    <a href="about.php" class="nav-link"><?= t('about') ?></a>
                </li>
            </ul>

            <div class="d-flex align-items-center gap-2 flex-wrap">

                <?php if ($loggedIn): ?>

                    <div class="dropdown">
                        <button
                            class="btn btn-sm btn-outline-primary dropdown-toggle d-flex align-items-center gap-2"
                            type="button"
                            data-bs-toggle="dropdown"
                            aria-expanded="false"
                        >
                            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                            <?= htmlspecialchars($_SESSION['full_name'] ?? t('hello')) ?>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><h6 class="dropdown-header"><?= htmlspecialchars($_SESSION['full_name'] ?? '') ?></h6></li>
                            <?php if ($isAdmin): ?>
                                <li><a class="dropdown-item" href="admin/dashboard.php"><?= t('dashboard') ?></a></li>
                            <?php elseif (($_SESSION['role'] ?? '') === 'student'): ?>
                                <li><a class="dropdown-item" href="student/registrations.php"><?= $lang === 'ar' ? 'تسجيلاتي' : ($lang === 'id' ? 'Pendaftaran Saya' : 'My Registrations') ?></a></li>
                            <?php endif; ?>
                            <li>
                                <form method="POST" action="admin/logout.php" class="m-0">
                                    <input type="hidden" name="csrf_token"
                                           value="<?= htmlspecialchars($logoutToken) ?>">
                                    <button type="submit" class="dropdown-item">
                                        <?= t('logout') ?>
                                    </button>
                                </form>
                            </li>
                        </ul>
                    </div>

                <?php else: ?>

                    <a href="login.php" class="btn btn-outline-primary btn-sm"><?= t('login') ?></a>
                    <a href="register.php" class="btn btn-primary btn-sm"><?= t('join') ?></a>

                <?php endif; ?>

                <button
                    class="btn btn-outline-secondary rounded-circle d-inline-flex align-items-center justify-content-center"
                    id="themeToggle"
                    type="button"
                    aria-label="Toggle theme"
                    title="Switch theme">
                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
                </button>

                <div class="d-flex align-items-center gap-2 small">
                    <a href="<?= $langBase ?>en" class="nav-link p-0 small fw-semibold <?= $lang === 'en' ? 'text-primary' : '' ?>">English</a>
                    <a href="<?= $langBase ?>id" class="nav-link p-0 small fw-semibold <?= $lang === 'id' ? 'text-primary' : '' ?>">Indonesia</a>
                    <a href="<?= $langBase ?>ar" class="nav-link p-0 small fw-semibold <?= $lang === 'ar' ? 'text-primary' : '' ?>">العربية</a>
                </div>

            </div>

        </div>

    </div>

</header>

<!-- EVENT DETAILS -->

<section class="hero-bg py-5">

    <div class="container">

        <?php if ($event === null): ?>

            <div class="row justify-content-center">
                <div class="col-lg-8">
                    <div class="card glass text-center shadow-lg">
                        <div class="card-body p-5">
                            <div class="display-1 mb-3 text-primary">
                                <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg>
                            </div>
                            <h1 class="h2 fw-bold mb-3"><?= htmlspecialchars($L['not_found']) ?></h1>
                            <p class="text-body-secondary mb-4">
                                <?= htmlspecialchars($id > 0 ? $L['not_found_desc'] : $L['missing']) ?>
                            </p>
                            <a href="events.php" class="btn btn-grad">
                                <?= htmlspecialchars($L['view_all']) ?>
                            </a>
                        </div>
                    </div>
                </div>
            </div>

        <?php else: ?>

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                <a href="events.php" class="btn btn-outline-light btn-sm">
                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M19 12H5"/><path d="m12 19-7-7 7-7"/></svg>
                    <?= htmlspecialchars($L['back']) ?>
                </a>
                <span class="badge rounded-pill text-bg-primary">
                    <?= htmlspecialchars($L['details']) ?>
                </span>
            </div>

            <div class="row g-4 align-items-start">

                <div class="col-lg-5">
                    <div class="card glass shadow-lg overflow-hidden">
                        <img
                            src="<?= htmlspecialchars($image) ?>"
                            alt="<?= htmlspecialchars($event['title']) ?>"
                            class="card-img-top object-fit-cover"
                            style="height: 320px;"
                            onerror="this.onerror=null;this.src='images/campus-bg.png';"
                        >
                        <div class="card-body">
                            <div class="d-flex flex-wrap gap-2">
                                <span class="badge rounded-pill text-bg-primary">
                                    <?= htmlspecialchars($event['category_name'] ?? t('campus_event')) ?>
                                </span>
                <span class="badge rounded-pill text-bg-<?= $statusClass ?>">
                                    <?= htmlspecialchars(t(cc_event_label_key($status))) ?>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-7">
                    <div class="card glass shadow-lg">
                        <div class="card-body p-4 p-md-5">

                            <h1 class="h2 fw-bold mb-3"><?= htmlspecialchars($event['title']) ?></h1>

                            <div class="row g-3 mb-4">

                                <div class="col-sm-6">
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="text-primary"><svg class="icon event-meta-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg></span>
                                        <div>
                                            <small class="text-body-secondary d-block"><?= t('event_date') ?></small>
                                            <span class="fw-semibold"><?= htmlspecialchars($event['event_date']) ?></span>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-sm-6">
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="text-primary"><svg class="icon event-meta-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg></span>
                                        <div>
                                            <small class="text-body-secondary d-block"><?= t('event_time') ?> &ndash; <?= t('end_time') ?></small>
                                            <span class="fw-semibold">
                                                <?= htmlspecialchars($event['event_time']) ?>
                                                &ndash; <?= htmlspecialchars($event['end_time'] ?? '') ?>
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-sm-6">
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="text-primary"><svg class="icon event-meta-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0z"/><circle cx="12" cy="10" r="3"/></svg></span>
                                        <div>
                                            <small class="text-body-secondary d-block"><?= t('location') ?></small>
                                            <span class="fw-semibold"><?= htmlspecialchars($event['location']) ?></span>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-sm-6">
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="text-primary"><svg class="icon event-meta-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/></svg></span>
                                        <div>
                                            <small class="text-body-secondary d-block"><?= t('capacity') ?></small>
                                            <span class="fw-semibold"><?= $capacity ?> <?= htmlspecialchars($L['seats']) ?></span>
                                        </div>
                                    </div>
                                </div>

                            </div>

                            <h2 class="h5 fw-bold mb-2"><?= htmlspecialchars($L['description']) ?></h2>
                            <p class="text-body-secondary lh-lg mb-4">
                                <?= nl2br(htmlspecialchars($event['description'] ?? '')) ?>
                            </p>

                            <?php if (!$loggedIn): ?>

                                <a href="login.php" class="btn btn-grad btn-lg">
                                    <?= htmlspecialchars($L['login_register']) ?>
                                    <svg class="icon ms-1" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                                </a>

                            <?php elseif ($isAdmin): ?>

                                <div class="alert alert-secondary mb-0" role="status">
                                    <?= htmlspecialchars($L['admin_note']) ?>
                                </div>

                            <?php elseif ($status === 'upcoming'): ?>

                                <a href="register_event.php?id=<?= (int)$event['id'] ?>" class="btn btn-grad btn-lg">
                                    <?= htmlspecialchars($L['register']) ?>
                                    <svg class="icon ms-1" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                                </a>

                            <?php elseif ($status === 'cancelled'): ?>
                                <div class="alert alert-danger mb-0" role="status"><?= htmlspecialchars(t('event_cancelled')) ?></div>
                            <?php elseif ($status === 'schedule_incomplete'): ?>
                                <div class="alert alert-warning mb-0" role="status"><?= htmlspecialchars(t('schedule_incomplete')) ?></div>
                            <?php elseif ($status === 'completed'): ?>
                                <div class="alert alert-info mb-0" role="status"><?= htmlspecialchars(t('event_ended')) ?></div>
                            <?php else: ?>
                                <div class="alert alert-info mb-0" role="status"><?= htmlspecialchars(t('already_started')) ?></div>
                            <?php endif; ?>

                        </div>
                    </div>
                </div>

            </div>

        <?php endif; ?>

    </div>

</section>

<!-- FOOTER -->

<footer class="bg-dark text-white text-center py-4">
    <div class="container">
        <p class="mb-0">
            &copy; 2026 CampusConnect.
            <?= t('footer') ?>
        </p>
    </div>
</footer>

<!-- JAVASCRIPT -->

<script>
const ICON_SUN =
    '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>';
const ICON_MOON =
    '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>';

document.addEventListener("DOMContentLoaded", function () {
    const themeButton = document.getElementById("themeToggle");
    let savedTheme = localStorage.getItem("campusconnect-theme");
    if (!savedTheme) {
        savedTheme = window.matchMedia("(prefers-color-scheme: dark)").matches ? "dark" : "light";
    }
    function applyTheme(theme) {
        document.documentElement.setAttribute("data-bs-theme", theme);
        themeButton.innerHTML = theme === "dark" ? ICON_SUN : ICON_MOON;
    }
    applyTheme(savedTheme);
    themeButton.addEventListener("click", function () {
        const current = document.documentElement.getAttribute("data-bs-theme");
        const next = current === "dark" ? "light" : "dark";
        applyTheme(next);
        localStorage.setItem("campusconnect-theme", next);
    });
});
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>

