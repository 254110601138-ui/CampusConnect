<?php
require_once __DIR__ . '/../config/session.php';

require_once "../config/config.php";
require_once "../config/language.php";
require_once "../config/csrf.php";
require_once __DIR__ . '/../config/event_status.php';

// ==========================================
// STUDENT SECURITY
// ==========================================

if (empty($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

if (($_SESSION['role'] ?? '') === 'admin') {
    header("Location: ../admin/dashboard.php");
    exit;
}

if (($_SESSION['role'] ?? '') !== 'student') {
    header("Location: ../login.php");
    exit;
}

$studentId = (int)$_SESSION['user_id'];
$studentName = $_SESSION['full_name'] ?? '';

// Labels not present in config/language.php are local to this file.
$local = [
    'en' => [
        'my_dashboard' => 'My Dashboard', 'welcome' => 'Welcome back',
        'student' => 'Student', 'upcoming' => 'Upcoming Events',
        'registered' => 'My Registrations', 'attended' => 'Events Attended',
        'latest' => 'Latest Registrations', 'no_upcoming' => 'No upcoming events right now.',
        'no_registrations' => 'You have not registered for any event yet.',
        'view_event' => 'View Event', 'my_registrations' => 'My Registrations',
        'browse' => 'Browse all events', 'seats' => 'seats',
        'registered_on' => 'Registered On'
    ],
    'id' => [
        'my_dashboard' => 'Dasbor Saya', 'welcome' => 'Selamat datang kembali',
        'student' => 'Mahasiswa', 'upcoming' => 'Acara Mendatang',
        'registered' => 'Pendaftaran Saya', 'attended' => 'Acara Dihadiri',
        'latest' => 'Pendaftaran Terbaru', 'no_upcoming' => 'Belum ada acara mendatang.',
        'no_registrations' => 'Anda belum mendaftar acara apa pun.',
        'view_event' => 'Lihat Acara', 'my_registrations' => 'Pendaftaran Saya',
        'browse' => 'Lihat semua acara', 'seats' => 'kursi',
        'registered_on' => 'Terdaftar Pada'
    ],
    'ar' => [
        'my_dashboard' => 'لوحة الطالب', 'welcome' => 'مرحباً بعودتك',
        'student' => 'طالب', 'upcoming' => 'الفعاليات القادمة',
        'registered' => 'تسجيلاتي', 'attended' => 'الفعاليات التي حضرتها',
        'latest' => 'آخر التسجيلات', 'no_upcoming' => 'لا توجد فعاليات قادمة حالياً.',
        'no_registrations' => 'لم تسجل في أي فعالية بعد.',
        'view_event' => 'عرض الفعالية', 'my_registrations' => 'تسجيلاتي',
        'browse' => 'تصفح جميع الفعاليات', 'seats' => 'مقعد',
        'registered_on' => 'تاريخ التسجيل'
    ],
];
$L = $local[$lang] ?? $local['en'];

// Token for the logout POST form in the user dropdown.
$logoutToken = ccsrf_token();

$db = new Database();

[$upcomingSql, $upcomingParams] = cc_event_filter('upcoming');

// Statistics (read-only, all user values bound).
try {
    $upcomingCount = $db->sql(
        "SELECT COUNT(*) AS total
         FROM events e
         WHERE " . $upcomingSql,
        $upcomingParams
    );
    $totalUpcoming = (int)$upcomingCount[0]['total'];
} catch (RuntimeException $e) {
    $totalUpcoming = 0;
}

try {
    $myRegistrations = $db->countWhere('registrations', ['user_id' => $studentId]);
} catch (RuntimeException $e) {
    $myRegistrations = 0;
}

try {
    $attended = $db->countWhere('registrations', [
        'user_id'           => $studentId,
        'attendance_status' => 'attended'
    ]);
} catch (RuntimeException $e) {
    $attended = 0;
}

// Upcoming events.
try {
    $events = $db->sql(
        "SELECT e.*, c.category_name
         FROM events e
         LEFT JOIN categories c ON e.category_id = c.id
         WHERE " . $upcomingSql . "
         ORDER BY TIMESTAMP(e.event_date, e.event_time) ASC
         LIMIT :limit",
        array_merge($upcomingParams, [':limit' => 6])
    );
} catch (RuntimeException $e) {
    $events = [];
}

// Student's latest registrations.
try {
    $registrations = $db->sql(
        "SELECT r.id, r.registered_at, r.attendance_status,
                e.title AS event_title,
                e.event_date AS event_date,
                e.event_time AS event_time
         FROM registrations r
         LEFT JOIN events e ON r.event_id = e.id
         WHERE r.user_id = :uid
         ORDER BY r.registered_at DESC
         LIMIT :limit",
        [':uid' => $studentId, ':limit' => 5]
    );
} catch (RuntimeException $e) {
    $registrations = [];
}
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($lang) ?>" dir="<?= htmlspecialchars($dir) ?>">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title><?= htmlspecialchars($L['my_dashboard']) ?> - CampusConnect</title>

<link rel="stylesheet" href="../node_modules/bootstrap/dist/css/<?= ($lang ?? 'en') === 'ar' ? 'bootstrap.rtl.min.css' : 'bootstrap.min.css' ?>">
<link rel="stylesheet" href="../assets/css/app.css">

<script src="../assets/js/dashboard.js" defer></script>

</head>

<body>

<!-- NAVBAR -->

<header class="navbar navbar-expand-lg glass sticky-top">

    <div class="container-fluid">

        <a href="../index.php" class="navbar-brand fw-bold fs-4">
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
                    <a href="../index.php" class="nav-link"><?= t('home') ?></a>
                </li>
                <li class="nav-item">
                    <a href="../events.php" class="nav-link"><?= t('events') ?></a>
                </li>
                <li class="nav-item">
                    <a href="dashboard.php" class="nav-link active"><?= t('dashboard') ?></a>
                </li>
                <li class="nav-item">
                    <a href="registrations.php" class="nav-link"><?= htmlspecialchars($L['my_registrations']) ?></a>
                </li>
            </ul>

            <div class="d-flex align-items-center gap-2 flex-wrap">

                <div class="dropdown">
                    <button
                        class="btn btn-sm btn-outline-primary dropdown-toggle d-flex align-items-center gap-2"
                        type="button"
                        data-bs-toggle="dropdown"
                        aria-expanded="false"
                    >
                        <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                        <?= htmlspecialchars($studentName) ?>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><h6 class="dropdown-header"><?= htmlspecialchars($studentName) ?></h6></li>
                        <li><span class="dropdown-item-text small text-muted"><?= htmlspecialchars($L['student']) ?></span></li>
                        <li>
                            <form method="POST" action="../admin/logout.php" class="m-0">
                                <input type="hidden" name="csrf_token"
                                       value="<?= htmlspecialchars($logoutToken) ?>">
                                <button type="submit" class="dropdown-item">
                                    <?= t('logout') ?>
                                </button>
                            </form>
                        </li>
                    </ul>
                </div>

                <button
                    class="btn btn-outline-secondary rounded-circle d-inline-flex align-items-center justify-content-center"
                    id="themeToggle"
                    type="button"
                    aria-label="Toggle theme"
                    title="Switch theme">
                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
                </button>

                <div class="d-flex align-items-center gap-2 small">
                    <a href="?lang=en" class="nav-link p-0 small fw-semibold <?= $lang === 'en' ? 'text-primary' : '' ?>">English</a>
                    <a href="?lang=id" class="nav-link p-0 small fw-semibold <?= $lang === 'id' ? 'text-primary' : '' ?>">Indonesia</a>
                    <a href="?lang=ar" class="nav-link p-0 small fw-semibold <?= $lang === 'ar' ? 'text-primary' : '' ?>">العربية</a>
                </div>

            </div>

        </div>

    </div>

</header>

<!-- WELCOME + STATISTICS -->

<section class="hero-bg py-5">

    <div class="container-fluid">

        <div class="row align-items-center g-4">

            <div class="col-lg-5">
                <span class="badge rounded-pill mb-3"><?= htmlspecialchars($L['my_dashboard']) ?></span>
                <h1 class="display-6 fw-bold lh-sm mb-3">
                    <?= htmlspecialchars($L['welcome']) ?>,
                    <span><?= htmlspecialchars($studentName) ?></span>
                </h1>
                <p class="text-white-50 mb-4"><?= htmlspecialchars($L['browse']) ?></p>
                <a href="../events.php" class="btn btn-grad">
                    <?= htmlspecialchars($L['browse']) ?>
                    <svg class="icon ms-1" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                </a>
            </div>

            <div class="col-lg-7">
                <div class="row g-3">

                    <div class="col-sm-4">
                        <div class="card glass text-body h-100">
                            <div class="card-body text-center p-4">
                                <div class="stat-tile blue mx-auto mb-3">
                                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
                                </div>
                                <h2 class="h2 fw-bold mb-1"><?= (int)$totalUpcoming ?></h2>
                                <p class="small text-body-secondary mb-0"><?= htmlspecialchars($L['upcoming']) ?></p>
                            </div>
                        </div>
                    </div>

                    <div class="col-sm-4">
                        <div class="card glass text-body h-100">
                            <div class="card-body text-center p-4">
                                <div class="stat-tile purple mx-auto mb-3">
                                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><rect x="8" y="2" width="8" height="4" rx="1"/><path d="M8 12h8M8 16h5"/></svg>
                                </div>
                                <h2 class="h2 fw-bold mb-1"><?= (int)$myRegistrations ?></h2>
                                <p class="small text-body-secondary mb-0"><?= htmlspecialchars($L['registered']) ?></p>
                            </div>
                        </div>
                    </div>

                    <div class="col-sm-4">
                        <div class="card glass text-body h-100">
                            <div class="card-body text-center p-4">
                                <div class="stat-tile green mx-auto mb-3">
                                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="m22 4-10 10.01-3-3"/></svg>
                                </div>
                                <h2 class="h2 fw-bold mb-1"><?= (int)$attended ?></h2>
                                <p class="small text-body-secondary mb-0"><?= htmlspecialchars($L['attended']) ?></p>
                            </div>
                        </div>
                    </div>

                </div>
            </div>

        </div>

    </div>

</section>

<!-- UPCOMING EVENTS -->

<section class="section py-5">

    <div class="container">

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <h2 class="h3 fw-bold mb-0"><?= htmlspecialchars($L['upcoming']) ?></h2>
            <a href="../events.php" class="text-decoration-none"><?= htmlspecialchars($L['browse']) ?></a>
        </div>

        <?php if (count($events) > 0): ?>

            <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-4">

                <?php foreach ($events as $event): ?>

                    <?php
                    $image = !empty($event['image'])
                        ? '../' . $event['image']
                        : '../images/campus-bg.png';
                    ?>

                    <div class="col">
                        <article class="card h-100 glass shadow-sm">

                            <img
                                src="<?= htmlspecialchars($image) ?>"
                                alt="<?= htmlspecialchars($event['title']) ?>"
                                class="card-img-top object-fit-cover"
                                style="height: 180px;"
                                loading="lazy"
                                onerror="this.onerror=null;this.src='../images/campus-bg.png';"
                            >

                            <div class="card-body p-4">

                                <span class="badge rounded-pill text-bg-primary mb-3">
                                    <?= htmlspecialchars($event['category_name'] ?? t('campus_event')) ?>
                                </span>

                                <h3 class="h6 fw-bold mb-3"><?= htmlspecialchars($event['title']) ?></h3>

                                <p class="small text-body-secondary mb-2">
                                    <svg class="icon event-meta-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
                                    <?= htmlspecialchars($event['event_date']) ?>
                                </p>

                                <p class="small text-body-secondary mb-2">
                                    <svg class="icon event-meta-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>
                                    <?= htmlspecialchars($event['event_time']) ?>
                                    <?php if (!empty($event['end_time'])): ?>
                                        &ndash; <?= htmlspecialchars($event['end_time']) ?>
                                    <?php endif; ?>
                                </p>

                                <p class="small text-body-secondary mb-3">
                                    <svg class="icon event-meta-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0z"/><circle cx="12" cy="10" r="3"/></svg>
                                    <?= htmlspecialchars($event['location']) ?>
                                </p>

                                <a href="../event.php?id=<?= (int)$event['id'] ?>" class="btn btn-grad btn-sm">
                                    <?= htmlspecialchars($L['view_event']) ?>
                                    <svg class="icon ms-1" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                                </a>

                            </div>

                        </article>
                    </div>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <div class="glass rounded p-5 text-center">
                <p class="text-body-secondary mb-0"><?= htmlspecialchars($L['no_upcoming']) ?></p>
            </div>

        <?php endif; ?>

    </div>

</section>

<!-- LATEST REGISTRATIONS -->

<section class="section py-5 bg-body-tertiary">

    <div class="container">

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <h2 class="h3 fw-bold mb-0"><?= htmlspecialchars($L['latest']) ?></h2>
            <a href="registrations.php" class="text-decoration-none"><?= htmlspecialchars($L['my_registrations']) ?></a>
        </div>

        <div class="card glass shadow-sm">
            <div class="card-body">

                <?php if (count($registrations) > 0): ?>

                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th scope="col">#</th>
                                    <th scope="col"><?= t('title') ?></th>
                                    <th scope="col"><?= t('date_time') ?></th>
                                    <th scope="col"><?= htmlspecialchars($L['registered_on']) ?></th>
                                    <th scope="col"><?= t('status') ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($registrations as $row): ?>
                                    <tr>
                                        <td class="fw-semibold"><?= (int)$row['id'] ?></td>
                                        <td><?= htmlspecialchars($row['event_title'] ?? '') ?></td>
                                        <td><?= htmlspecialchars(trim(($row['event_date'] ?? '') . ' ' . ($row['event_time'] ?? ''))) ?></td>
                                        <td><?= htmlspecialchars($row['registered_at'] ?? '') ?></td>
                                        <td>
                                            <span class="badge text-bg-primary">
                                                <?= htmlspecialchars($row['attendance_status'] ?? '') ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                <?php else: ?>

                    <div class="text-center text-body-secondary py-4">
                        <?= htmlspecialchars($L['no_registrations']) ?>
                    </div>

                <?php endif; ?>

            </div>
        </div>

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

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>

