<?php
require_once __DIR__ . '/../config/session.php';

require_once "../config/config.php";
require_once "../config/language.php";
require_once "../config/csrf.php";
require_once __DIR__ . '/../config/event_status.php';

// ==========================================
// ADMIN SECURITY
// ==========================================

if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'admin'
) {
    header("Location: ../login.php");
    exit;
}

// ==========================================
// ADMIN INFORMATION
// ==========================================

$adminName = $_SESSION['full_name'] ?? 'Admin';

// Token for the logout POST form in the sidebar.
$logoutToken = ccsrf_token();

// ==========================================
// DASHBOARD STATISTICS
// ==========================================

$totalEvents = 0;
$totalStudents = 0;
$totalRegistrations = 0;

// Lecturer-provided Database class with safe bound values.
$db = new Database();

try {
    $totalEvents = $db->countWhere('events', []);
} catch (RuntimeException $e) {
    $totalEvents = 0;
}

$eventStateCounts = [
    'upcoming' => 0,
    'in_progress' => 0,
    'completed' => 0,
    'cancelled' => 0,
    'schedule_incomplete' => 0,
];

foreach (array_keys($eventStateCounts) as $state) {
    [$stateSql, $stateParams] = cc_event_filter($state);

    try {
        $stateRows = $db->sql(
            "SELECT COUNT(*) AS total FROM events e WHERE " . $stateSql,
            $stateParams
        );
        $eventStateCounts[$state] = (int)$stateRows[0]['total'];
    } catch (RuntimeException $e) {
        $eventStateCounts[$state] = 0;
    }
}

try {
    $totalStudents = $db->countWhere('users', ['role' => 'student']);
} catch (RuntimeException $e) {
    $totalStudents = 0;
}

try {
    $totalRegistrations = $db->countWhere('registrations', []);
} catch (RuntimeException $e) {
    $totalRegistrations = 0;
}

// ==========================================
// REGISTRATION CHART - LAST 7 DAYS
// ==========================================

$chartLabels = [];
$chartData = [];

for ($i = 6; $i >= 0; $i--) {

    $date = date('Y-m-d', strtotime("-$i days"));

    $chartLabels[] = date('D', strtotime($date));

    $chartData[$date] = 0;
}

try {

    // INTERVAL placeholders verified working on this MariaDB server.
    // NOTE: registrations uses `registered_at` (there is no `created_at` column).
    $chartRows = $db->sql(
        "SELECT
             DATE(registered_at) AS registration_date,
             COUNT(*) AS total
         FROM registrations
         WHERE registered_at >= DATE_SUB(CURDATE(), INTERVAL :days DAY)
           AND registered_at < DATE_ADD(CURDATE(), INTERVAL :next_day DAY)
         GROUP BY DATE(registered_at)
         ORDER BY registration_date",
        [':days' => 6, ':next_day' => 1]
    );

    foreach ($chartRows as $row) {

        $registrationDate = $row['registration_date'];

        if (isset($chartData[$registrationDate])) {
            $chartData[$registrationDate] = (int)$row['total'];
        }
    }

} catch (RuntimeException $e) {

    // Keep chart values at zero if the query fails.

}

$chartValues = array_values($chartData);

?>

<!DOCTYPE html>
<html
    lang="<?php echo htmlspecialchars($lang); ?>"
    dir="<?php echo htmlspecialchars($dir); ?>"
    data-bs-theme="dark"
>

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>CampusConnect | Admin Dashboard</title>

    <!-- BOOTSTRAP CSS (RTL / LTR) -->
    <link
        rel="stylesheet"
        href="../node_modules/bootstrap/dist/css/<?= ($lang ?? 'en') === 'ar' ? 'bootstrap.rtl.min.css' : 'bootstrap.min.css' ?>"
    >

    <!-- SHARED THEME LAYER -->
    <link
        rel="stylesheet"
        href="../assets/css/app.css"
    >

    <!-- CHART.JS -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <!-- DASHBOARD JAVASCRIPT -->
    <script
        src="../assets/js/dashboard.js"
        defer
    ></script>

</head>

<body class="admin-bg">

<div class="container-fluid">

    <div class="row">

        <!-- ==================================
             SIDEBAR
        =================================== -->

        <aside class="col-12 col-lg-2 col-xl-2 p-0">

            <div
                id="sidebarNav"
                class="sidebar collapse d-lg-block"
            >

                <div class="glass-admin d-flex flex-column p-3 min-vh-100">

                    <div class="d-flex align-items-center gap-2 mb-4">

                        <div
                            class="stat-tile purple"
                            style="width: 42px; height: 42px; font-size: 22px;"
                        >
                            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M22 10v6"/><path d="M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>
                        </div>

                        <h2 class="h5 mb-0 fw-bold">
                            Campus<span class="accent-icon">Connect</span>
                        </h2>

                    </div>

                    <nav class="nav flex-column">

                        <p class="text-uppercase text-muted small fw-semibold mb-2 mt-3">
                            <?= t('main_menu') ?>
                        </p>

                        <a
                            href="dashboard.php"
                            class="nav-link active text-bg-primary d-flex align-items-center gap-2 rounded-3 mb-1"
                        >
                            <span class="accent-icon d-inline-flex"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M9 22v-9h6v9"/></svg></span>
                            <?= t('dashboard') ?>
                        </a>

                        <a
                            href="events.php"
                            class="nav-link d-flex align-items-center gap-2 rounded-3 mb-1"
                        >
                            <span class="accent-icon d-inline-flex"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg></span>
                            <?= t('manage_events') ?>
                        </a>

                        <a
                            href="registrations.php"
                            class="nav-link d-flex align-items-center gap-2 rounded-3 mb-1"
                        >
                            <span class="accent-icon d-inline-flex"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><rect x="8" y="2" width="8" height="4" rx="1"/><path d="M8 12h8M8 16h5"/></svg></span>
                            <?= t('registrations') ?>
                        </a>

                        <p class="text-uppercase text-muted small fw-semibold mb-2 mt-4">
                            <?= t('other') ?>
                        </p>

                        <a
                            href="qr_scanner.php"
                            class="nav-link d-flex align-items-center gap-2 rounded-3 mb-1"
                        >
                            <span class="accent-icon d-inline-flex"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3 8V5a2 2 0 0 1 2-2h3"/><path d="M16 3h3a2 2 0 0 1 2 2v3"/><path d="M21 16v3a2 2 0 0 1-2 2h-3"/><path d="M8 21H5a2 2 0 0 1-2-2v-3"/><path d="M7 12h10"/></svg></span>
                            <?= $lang === 'ar' ? 'ماسح رمز QR' : ($lang === 'id' ? 'Pemindai QR' : 'QR Scanner') ?>
                        </a>

                        <a
                            href="reset_student_password.php"
                            class="nav-link d-flex align-items-center gap-2 rounded-3 mb-1"
                        >
                            <span class="accent-icon d-inline-flex"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/><path d="M12 15v2"/></svg></span>
                            <?= $lang === 'ar' ? 'إعادة تعيين كلمة مرور الطالب' : ($lang === 'id' ? 'Atur Ulang Kata Sandi Mahasiswa' : 'Reset Student Password') ?>
                        </a>

                        <a
                            href="../index.php"
                            class="nav-link d-flex align-items-center gap-2 rounded-3 mb-1"
                        >
                            <span class="accent-icon d-inline-flex"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10"/><path d="M2 12h20"/><path d="M12 2a15 15 0 0 1 4 10 15 15 0 0 1-4 10 15 15 0 0 1-4-10 15 15 0 0 1 4-10z"/></svg></span>
                            <?= t('view_website') ?>
                        </a>

                        <form method="POST" action="logout.php" class="m-0">
                            <input type="hidden" name="csrf_token"
                                   value="<?= htmlspecialchars($logoutToken) ?>">
                            <button type="submit" class="nav-link d-flex align-items-center gap-2 rounded-3 w-100 text-start border-0 bg-transparent">
                                <span class="accent-icon d-inline-flex"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/></svg></span>
                                <?= t('logout') ?>
                            </button>
                        </form>

                    </nav>

                </div>

            </div>

        </aside>


        <!-- ==================================
             MAIN CONTENT
        =================================== -->

        <main class="col">


            <!-- TOPBAR -->

            <header class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">

                <button
                    id="menuToggle"
                    class="btn btn-outline-light d-lg-none"
                    type="button"
                    data-bs-toggle="collapse"
                    data-bs-target="#sidebarNav"
                    aria-controls="sidebarNav"
                    aria-expanded="false"
                    aria-label="Open menu"
                >
                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3 12h18M3 6h18M3 18h18"/></svg>
                </button>

                <form method="GET" action="events.php" class="input-group" style="max-width: 380px;">

                    <span class="input-group-text"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg></span>

                    <input
                        id="search"
                        name="search"
                        type="search"
                        class="form-control"
                        placeholder="<?= t('search_anything') ?>"
                        aria-label="<?= t('search_anything') ?>"
                    >

                    <input type="hidden" name="lang" value="<?= htmlspecialchars($lang) ?>">

                    <button class="btn btn-grad" type="submit" aria-label="<?= t('search') ?>">
                        <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                    </button>

                </form>

                <div class="d-flex align-items-center gap-2 small">
                    <a href="?lang=en" class="nav-link p-0 small fw-semibold <?= $lang === 'en' ? 'text-primary' : 'text-muted' ?>">English</a>
                    <a href="?lang=id" class="nav-link p-0 small fw-semibold <?= $lang === 'id' ? 'text-primary' : 'text-muted' ?>">Indonesia</a>
                    <a href="?lang=ar" class="nav-link p-0 small fw-semibold <?= $lang === 'ar' ? 'text-primary' : 'text-muted' ?>">العربية</a>
                </div>

                <div class="d-flex align-items-center gap-3">

                    <button
                        id="themeToggle"
                        class="btn btn-grad rounded-circle d-inline-flex align-items-center justify-content-center"
                        type="button"
                        style="width: 46px; height: 46px;"
                        aria-label="Change theme"
                    >
                        <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>
                    </button>

                    <div class="d-flex align-items-center gap-2">

                        <div
                            class="stat-tile purple rounded-circle d-flex align-items-center justify-content-center"
                            style="width: 46px; height: 46px; font-size: 20px;"
                        >
                            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                        </div>

                        <div class="d-none d-sm-block">

                            <strong class="d-block">
                                <?php echo htmlspecialchars($adminName); ?>
                            </strong>

                            <small class="text-muted"><?= t('administrator') ?></small>

                        </div>

                    </div>

                </div>

            </header>


            <!-- ==================================
                 WELCOME SECTION
            =================================== -->

            <section class="welcome-section d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">

                <div>

                    <p class="welcome-label text-uppercase text-muted small fw-semibold mb-1">
                        <?= t('welcome_back_admin') ?>
                    </p>

                    <h1 class="h3 fw-bold mb-1">
                        <?= t('hello') ?>,
                        <?php echo htmlspecialchars($adminName); ?>!
                    </h1>

                    <p class="text-muted mb-0">
                        <?= t('manage_desc') ?>
                    </p>

                </div>

                <div class="glass-admin rounded-4 p-3 d-flex flex-wrap align-items-center gap-4">

                    <div class="d-flex align-items-center gap-2">

                        <span class="accent-icon d-inline-flex"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg></span>

                        <p id="liveDate" class="mb-0">
                            Loading date...
                        </p>

                    </div>

                    <div class="d-flex align-items-center gap-2">

                        <span class="accent-icon d-inline-flex"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg></span>

                        <p id="liveClock" class="mb-0">
                            Loading time...
                        </p>

                    </div>

                </div>

            </section>


            <!-- ==================================
                 STATISTICS
            =================================== -->

            <section class="row row-cols-1 row-cols-md-3 g-3 mb-3">

                <div class="col">

                    <div class="card glass-admin h-100 stat-card">

                        <div class="card-body">

                            <div class="stat-tile purple mb-3">
                                <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>
                            </div>

                            <p class="text-muted mb-1"><?= t('total_events') ?></p>

                            <h2 class="h2 fw-bold mb-1">
                                <?php echo $totalEvents; ?>
                            </h2>

                            <small class="text-muted d-block">
                                <?= t('status_upcoming') ?>: <?= $eventStateCounts['upcoming'] ?>
                                &middot; <?= t('status_in_progress') ?>: <?= $eventStateCounts['in_progress'] ?>
                                &middot; <?= t('status_completed') ?>: <?= $eventStateCounts['completed'] ?>
                            </small>
                            <small class="text-muted d-block">
                                <?= t('status_cancelled') ?>: <?= $eventStateCounts['cancelled'] ?>
                                &middot; <?= t('status_schedule_incomplete') ?>: <?= $eventStateCounts['schedule_incomplete'] ?>
                            </small>

                        </div>

                    </div>

                </div>


                <div class="col">

                    <div class="card glass-admin h-100 stat-card">

                        <div class="card-body">

                            <div class="stat-tile blue mb-3">
                                <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                            </div>

                            <p class="text-muted mb-1"><?= t('total_students') ?></p>

                            <h2 class="h2 fw-bold mb-1">
                                <?php echo $totalStudents; ?>
                            </h2>

                            <small class="text-muted"><?= t('registered_students') ?></small>

                        </div>

                    </div>

                </div>


                <div class="col">

                    <div class="card glass-admin h-100 stat-card">

                        <div class="card-body">

                            <div class="stat-tile green mb-3">
                                <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="m22 4-10 10.01-3-3"/></svg>
                            </div>

                            <p class="text-muted mb-1"><?= t('registrations') ?></p>

                            <h2 class="h2 fw-bold mb-1">
                                <?php echo $totalRegistrations; ?>
                            </h2>

                            <small class="text-muted"><?= t('total_registrations') ?></small>

                        </div>

                    </div>

                </div>

            </section>


            <!-- ==================================
                 DASHBOARD PANELS
            =================================== -->

            <section class="row g-3">


                <!-- OVERVIEW -->

                <div class="col-lg-7">

                    <div class="card glass-admin h-100 glass-panel">

                        <div class="card-body">

                            <div class="d-flex align-items-center justify-content-between mb-2">

                                <h2 class="h5 card-title mb-0"><?= t('overview') ?></h2>

                                <span class="accent-icon d-inline-flex"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m12 3 1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9L12 3z"/><path d="M19 17v4M17 19h4M5 2v3M3.5 3.5h3"/></svg></span>

                            </div>

                            <p class="card-text text-muted">
                                <?= t('overview_desc') ?>
                            </p>

                            <div class="d-flex align-items-center gap-3 mt-3">

                                <span class="accent-icon d-inline-flex"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M22 10v6"/><path d="M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg></span>

                                <span class="accent-icon d-inline-flex"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg></span>

                                <span class="accent-icon d-inline-flex"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10"/><path d="M2 12h20"/><path d="M12 2a15 15 0 0 1 4 10 15 15 0 0 1-4 10 15 15 0 0 1-4-10 15 15 0 0 1 4-10z"/></svg></span>

                            </div>

                        </div>

                    </div>

                </div>


                <!-- QUICK ACTIONS -->

                <div class="col-lg-5">

                    <div class="card glass-admin h-100 glass-panel">

                        <div class="card-body">

                            <div class="d-flex align-items-center justify-content-between mb-3">

                                <h2 class="h5 card-title mb-0"><?= t('quick_actions') ?></h2>

                                <span class="accent-icon d-inline-flex"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M13 2 3 14h9l-1 8 10-12h-9l1-8z"/></svg></span>

                            </div>

                            <div class="list-group list-group-flush">

                                <a href="events.php" class="list-group-item list-group-item-action d-flex align-items-center gap-3 bg-transparent">

                                    <span class="accent-icon d-inline-flex"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg></span>

                                    <div class="flex-grow-1">

                                        <strong class="d-block"><?= t('manage_events') ?></strong>

                                        <small class="text-muted">
                                            <?= t('create_organize') ?>
                                        </small>

                                    </div>

                                    <b class="accent-icon d-inline-flex"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg></b>

                                </a>


                                <a href="registrations.php" class="list-group-item list-group-item-action d-flex align-items-center gap-3 bg-transparent">

                                    <span class="accent-icon d-inline-flex"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><rect x="8" y="2" width="8" height="4" rx="1"/><path d="M8 12h8M8 16h5"/></svg></span>

                                    <div class="flex-grow-1">

                                        <strong class="d-block"><?= t('registrations') ?></strong>

                                        <small class="text-muted">
                                            <?= t('view_student_reg') ?>
                                        </small>

                                    </div>

                                    <b class="accent-icon d-inline-flex"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg></b>

                                </a>


                                <a href="../index.php" class="list-group-item list-group-item-action d-flex align-items-center gap-3 bg-transparent">

                                    <span class="accent-icon d-inline-flex"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10"/><path d="M2 12h20"/><path d="M12 2a15 15 0 0 1 4 10 15 15 0 0 1-4 10 15 15 0 0 1-4-10 15 15 0 0 1 4-10z"/></svg></span>

                                    <div class="flex-grow-1">

                                        <strong class="d-block"><?= t('view_website') ?></strong>

                                        <small class="text-muted">
                                            <?= t('open_public_website') ?>
                                        </small>

                                    </div>

                                    <b class="accent-icon d-inline-flex"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg></b>

                                </a>

                            </div>

                        </div>

                    </div>

                </div>

            </section>


            <!-- ==================================
                 REGISTRATION ANALYTICS
            =================================== -->

            <div class="card glass-admin mt-3 glass-panel">

                <div class="card-body">

                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">

                        <div>

                            <h2 class="h5 card-title mb-1"><?= t('registration_analytics') ?></h2>

                            <p class="card-text text-muted mb-0">
                                <?= t('analytics_desc') ?>
                            </p>

                        </div>

                        <span class="accent-icon d-inline-flex"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M18 20V10M12 20V4M6 20v-6"/></svg></span>

                    </div>

                    <div
                        class="position-relative"
                        style="height: 320px; width: 100%;"
                    >

                        <canvas
                            id="registrationChart"
                            data-labels="<?php
                                echo htmlspecialchars(
                                    json_encode($chartLabels),
                                    ENT_QUOTES,
                                    'UTF-8'
                                );
                            ?>"
                            data-values="<?php
                                echo htmlspecialchars(
                                    json_encode($chartValues),
                                    ENT_QUOTES,
                                    'UTF-8'
                                );
                            ?>"
                        ></canvas>

                    </div>

                </div>

            </div>


            <!-- ==================================
                 FOOTER
            =================================== -->

            <footer class="text-center text-muted py-4">

                © 2026 CampusConnect. All Rights Reserved.

            </footer>

        </main>

    </div>

</div>

<!-- BOOTSTRAP JS BUNDLE (enables collapse) -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
