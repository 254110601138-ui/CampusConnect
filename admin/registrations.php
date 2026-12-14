<?php
require_once __DIR__ . '/../config/session.php';

require_once "../config/config.php";
require_once "../config/language.php";
require_once "../config/csrf.php";
require_once __DIR__ . '/../config/event_status.php';

$adminName = $_SESSION['full_name'] ?? 'Admin';

// Token for the logout POST form in the sidebar.
$logoutToken = ccsrf_token();

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Lecturer-provided Database class with safe bound values.
$db = new Database();

$actionMessage = '';
$actionError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!ccsrf_validate($_POST['csrf_token'] ?? '')) {
        $actionError = t('session_expired');

    } elseif (isset($_POST['close_attendance'])) {

        $eventId = (int)($_POST['event_id'] ?? 0);
        $committed = false;

        try {
            $db->beginTransaction();

            $rows = $db->sql(
                "SELECT e.id, e.status, e.event_date, e.event_time, e.end_time, e.attendance_closed_at
                 FROM events e
                 WHERE e.id = :id
                 FOR UPDATE",
                [':id' => $eventId]
            );
            $event = $rows[0] ?? null;

            if ($event === null) {
                throw new RuntimeException(t('notfound'));
            }

            $state = cc_event_classify($event);

            if ($state === 'cancelled') {
                throw new RuntimeException(t('event_cancelled'));
            }

            if ($state === 'schedule_incomplete') {
                throw new RuntimeException(t('schedule_required'));
            }

            if ($state !== 'completed') {
                throw new RuntimeException(t('event_not_ended'));
            }

            if ($event['attendance_closed_at'] === null) {
                $db->save('events', [
                    'attendance_closed_at' => cc_event_now_sql()
                ], ['id' => $eventId]);
            }

            $db->commit();
            $committed = true;
            $actionMessage = t('close_attendance_success');

        } catch (Throwable $e) {
            if (!$committed) {
                try { $db->rollBack(); } catch (Throwable $ignore) {}
            }
            $actionError = $e->getMessage() !== '' ? $e->getMessage() : t('close_attendance_error');
        }

    } elseif (isset($_POST['confirm_absence'])) {

        $registrationId = (int)($_POST['registration_id'] ?? 0);
        $committed = false;

        try {
            $db->beginTransaction();

            $rows = $db->sql(
                "SELECT r.id, r.attendance_status,
                        e.id AS event_id, e.status AS event_status,
                        e.event_date, e.event_time, e.end_time, e.attendance_closed_at
                 FROM registrations r
                 JOIN events e ON r.event_id = e.id
                 WHERE r.id = :rid
                 FOR UPDATE",
                [':rid' => $registrationId]
            );
            $row = $rows[0] ?? null;

            if ($row === null) {
                throw new RuntimeException(t('notfound'));
            }

            $state = cc_event_classify([
                'status'     => $row['event_status'] ?? '',
                'event_date' => $row['event_date'] ?? '',
                'event_time' => $row['event_time'] ?? '',
                'end_time'   => $row['end_time'] ?? '',
            ]);

            if ($state === 'cancelled') {
                throw new RuntimeException(t('event_cancelled'));
            }

            if ($state === 'schedule_incomplete') {
                throw new RuntimeException(t('schedule_required'));
            }

            if ($state !== 'completed') {
                throw new RuntimeException(t('event_not_ended'));
            }

            if ($row['attendance_closed_at'] === null) {
                throw new RuntimeException(t('attendance_not_closed'));
            }

            if (($row['attendance_status'] ?? '') !== 'registered') {
                throw new RuntimeException(t('absence_confirm_error'));
            }

            $db->save('registrations', [
                'attendance_status' => 'absent'
            ], ['id' => $registrationId]);

            $db->commit();
            $committed = true;
            $actionMessage = t('absence_confirmed');

        } catch (Throwable $e) {
            if (!$committed) {
                try { $db->rollBack(); } catch (Throwable $ignore) {}
            }
            $actionError = $e->getMessage() !== '' ? $e->getMessage() : t('absence_confirm_error');
        }
    }
}

// Labels not present in config/language.php are kept local to this file,
// because this phase may only modify registrations.php.
$localLabels = [
    'en' => [
        'id' => 'ID', 'student' => 'Student Name', 'email' => 'Email',
        'event' => 'Event Title', 'date' => 'Registered At', 'status' => 'Attendance Status',
        'desc' => 'View and search student event registrations.',
        'all' => 'All Registrations', 'empty' => 'No registrations yet.',
        'results' => 'Search results for:', 'clear' => 'Clear search'
    ],
    'id' => [
        'id' => 'ID', 'student' => 'Nama Mahasiswa', 'email' => 'Email',
        'event' => 'Judul Acara', 'date' => 'Tanggal Registrasi', 'status' => 'Status Kehadiran',
        'desc' => 'Lihat dan cari pendaftaran acara mahasiswa.',
        'all' => 'Semua Pendaftaran', 'empty' => 'Belum ada pendaftaran.',
        'results' => 'Hasil pencarian untuk:', 'clear' => 'Hapus pencarian'
    ],
    'ar' => [
        'id' => 'المعرّف', 'student' => 'اسم الطالب', 'email' => 'البريد الإلكتروني',
        'event' => 'عنوان الفعالية', 'date' => 'تاريخ التسجيل', 'status' => 'حالة الحضور',
        'desc' => 'عرض تسجيلات الطلاب في الفعاليات والبحث فيها.',
        'all' => 'جميع التسجيلات', 'empty' => 'لا توجد تسجيلات بعد.',
        'results' => 'نتائج البحث عن:', 'clear' => 'مسح البحث'
    ],
];
$L = $localLabels[$lang] ?? $localLabels['en'];

// Search (all user values are bound as parameters)
$search = trim($_GET['search'] ?? '');
$params = [];
$whereSql = '';

if ($search !== '') {
    $like = '%' . $search . '%';
    $whereSql = "
        WHERE u.full_name LIKE :s0
           OR u.email LIKE :s1
           OR e.title LIKE :s2
    ";
    $params = [':s0' => $like, ':s1' => $like, ':s2' => $like];
}

// Pagination
$registrationsPerPage = 10;

$currentPage = isset($_GET['page'])
    ? max(1, (int)$_GET['page'])
    : 1;

try {
    $countRows = $db->sql(
        "SELECT COUNT(*) AS total
         FROM registrations r
         LEFT JOIN users u ON r.user_id = u.id
         LEFT JOIN events e ON r.event_id = e.id
         " . $whereSql,
        $params
    );
    $totalRegistrations = (int)$countRows[0]['total'];
} catch (RuntimeException $e) {
    $totalRegistrations = 0;
}

$totalPages = max(
    1,
    (int)ceil($totalRegistrations / $registrationsPerPage)
);

$currentPage = min($currentPage, $totalPages);
$offset = ($currentPage - 1) * $registrationsPerPage;

$listParams = $params;
$listParams[':limit'] = (int)$registrationsPerPage;
$listParams[':offset'] = (int)$offset;

try {
    $registrations = $db->sql(
        "SELECT r.id AS registration_id,
                r.registered_at,
                r.attendance_status,
                u.full_name,
                u.email,
                e.title AS event_title
         FROM registrations r
         LEFT JOIN users u ON r.user_id = u.id
         LEFT JOIN events e ON r.event_id = e.id
         " . $whereSql . "
         ORDER BY r.registered_at DESC
         LIMIT :limit OFFSET :offset",
        $listParams
    );
} catch (RuntimeException $e) {
    $registrations = [];
}

// Events available for attendance management.
try {
    $events = $db->sql(
        "SELECT e.* FROM events e ORDER BY TIMESTAMP(e.event_date, e.event_time) DESC",
        []
    );
} catch (RuntimeException $e) {
    $events = [];
}

// Registrations still awaiting an explicit absence decision after closure.
try {
    $pendingAbsences = $db->sql(
        "SELECT r.id AS registration_id, u.full_name, u.email,
                e.title AS event_title, e.id AS event_id,
                e.status AS event_status, e.event_date, e.event_time, e.end_time
         FROM registrations r
         JOIN users u ON r.user_id = u.id
         JOIN events e ON r.event_id = e.id
         WHERE r.attendance_status = :pending_status
           AND e.attendance_closed_at IS NOT NULL
         ORDER BY e.id, r.id",
        [':pending_status' => 'registered']
    );
} catch (RuntimeException $e) {
    $pendingAbsences = [];
}

// Keep filters when switching language
$queryParams = $_GET;
unset($queryParams['lang']);
$baseQuery = http_build_query($queryParams);
$langPrefix = $baseQuery !== '' ? '?' . $baseQuery . '&lang=' : '?lang=';
$searchParam = $search !== '' ? '&search=' . urlencode($search) : '';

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

<title><?= t('registrations') ?> - CampusConnect</title>

<!-- BOOTSTRAP CSS (RTL / LTR) -->
<link rel="stylesheet" href="../node_modules/bootstrap/dist/css/<?= ($lang ?? 'en') === 'ar' ? 'bootstrap.rtl.min.css' : 'bootstrap.min.css' ?>">

<!-- SHARED THEME LAYER -->
<link rel="stylesheet" href="../assets/css/app.css">

<!-- DASHBOARD JAVASCRIPT -->
<script src="../assets/js/dashboard.js" defer></script>

</head>

<body class="admin-bg">

<div class="container-fluid">

    <div class="row">

        <!-- ==================================
             SIDEBAR
        =================================== -->

        <aside class="col-12 col-lg-2 col-xl-2 p-0">

            <div id="sidebarNav" class="sidebar collapse d-lg-block">

                <div class="glass-admin d-flex flex-column p-3 min-vh-100">

                    <div class="d-flex align-items-center gap-2 mb-4">

                        <div class="stat-tile purple" style="width: 42px; height: 42px; font-size: 22px;">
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

                        <a href="dashboard.php" class="nav-link d-flex align-items-center gap-2 rounded-3 mb-1">
                            <span class="accent-icon d-inline-flex"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M9 22v-9h6v9"/></svg></span>
                            <?= t('dashboard') ?>
                        </a>

                        <a href="events.php" class="nav-link d-flex align-items-center gap-2 rounded-3 mb-1">
                            <span class="accent-icon d-inline-flex"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg></span>
                            <?= t('manage_events') ?>
                        </a>

                        <a href="registrations.php" class="nav-link active text-bg-primary d-flex align-items-center gap-2 rounded-3 mb-1">
                            <span class="accent-icon d-inline-flex"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><rect x="8" y="2" width="8" height="4" rx="1"/><path d="M8 12h8M8 16h5"/></svg></span>
                            <?= t('registrations') ?>
                        </a>

                        <p class="text-uppercase text-muted small fw-semibold mb-2 mt-4">
                            <?= t('other') ?>
                        </p>

                        <a href="qr_scanner.php" class="nav-link d-flex align-items-center gap-2 rounded-3 mb-1">
                            <span class="accent-icon d-inline-flex"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3 8V5a2 2 0 0 1 2-2h3"/><path d="M16 3h3a2 2 0 0 1 2 2v3"/><path d="M21 16v3a2 2 0 0 1-2 2h-3"/><path d="M8 21H5a2 2 0 0 1-2-2v-3"/><path d="M7 12h10"/></svg></span>
                            <?= $lang === 'ar' ? 'ماسح رمز QR' : ($lang === 'id' ? 'Pemindai QR' : 'QR Scanner') ?>
                        </a>

                        <a href="reset_student_password.php" class="nav-link d-flex align-items-center gap-2 rounded-3 mb-1">
                            <span class="accent-icon d-inline-flex"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/><path d="M12 15v2"/></svg></span>
                            <?= $lang === 'ar' ? 'إعادة تعيين كلمة مرور الطالب' : ($lang === 'id' ? 'Atur Ulang Kata Sandi Mahasiswa' : 'Reset Student Password') ?>
                        </a>

                        <a href="../index.php" class="nav-link d-flex align-items-center gap-2 rounded-3 mb-1">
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

                <div class="d-flex align-items-center gap-2 small">
                    <a href="<?= $langPrefix ?>en" class="nav-link p-0 small fw-semibold <?= $lang === 'en' ? 'text-primary' : 'text-muted' ?>">English</a>
                    <a href="<?= $langPrefix ?>id" class="nav-link p-0 small fw-semibold <?= $lang === 'id' ? 'text-primary' : 'text-muted' ?>">Indonesia</a>
                    <a href="<?= $langPrefix ?>ar" class="nav-link p-0 small fw-semibold <?= $lang === 'ar' ? 'text-primary' : 'text-muted' ?>">العربية</a>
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

                        <div class="stat-tile purple rounded-circle d-flex align-items-center justify-content-center" style="width: 46px; height: 46px; font-size: 20px;">
                            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                        </div>

                        <div class="d-none d-sm-block">
                            <strong class="d-block"><?= htmlspecialchars($adminName) ?></strong>
                            <small class="text-muted"><?= t('administrator') ?></small>
                        </div>

                    </div>

                </div>

            </header>


            <!-- PAGE HEADING -->

            <section class="welcome-section d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">

                <div>

                    <p class="text-uppercase text-muted small fw-semibold mb-1">
                        <?= t('other') ?>
                    </p>

                    <h1 class="h3 fw-bold mb-1"><?= t('registrations') ?></h1>

                    <p class="text-muted mb-0">
                        <?= htmlspecialchars($L['desc']) ?>
                    </p>

                </div>

                <div class="glass-admin rounded-4 p-3 d-flex flex-wrap align-items-center gap-4">

                    <div class="d-flex align-items-center gap-2">
                        <span class="accent-icon d-inline-flex"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg></span>
                        <p id="liveDate" class="mb-0">Loading date...</p>
                    </div>

                    <div class="d-flex align-items-center gap-2">
                        <span class="accent-icon d-inline-flex"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg></span>
                        <p id="liveClock" class="mb-0">Loading time...</p>
                    </div>

                </div>

            </section>

            <?php if ($actionMessage !== ''): ?>
                <div class="alert alert-success" role="status"><?= htmlspecialchars($actionMessage) ?></div>
            <?php endif; ?>

            <?php if ($actionError !== ''): ?>
                <div class="alert alert-danger" role="status"><?= htmlspecialchars($actionError) ?></div>
            <?php endif; ?>

            <section class="card glass-admin shadow-sm mb-4">
                <div class="card-body">

                    <h2 class="h5 card-title mb-3"><?= htmlspecialchars(t('attendance')) ?></h2>

                    <?php if (count($events) > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-4">
                                <thead>
                                    <tr>
                                        <th scope="col"><?= htmlspecialchars(t('title')) ?></th>
                                        <th scope="col"><?= htmlspecialchars(t('status')) ?></th>
                                        <th scope="col"><?= htmlspecialchars(t('attendance')) ?></th>
                                        <th scope="col"><?= htmlspecialchars(t('actions')) ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($events as $event): ?>
                                        <?php $eventState = cc_event_classify($event); ?>
                                        <tr>
                                            <td>
                                                <?= htmlspecialchars($event['title']) ?>
                                                <br>
                                                <span class="small text-body-secondary">
                                                    <?= htmlspecialchars($event['event_date']) ?>
                                                    <?= htmlspecialchars($event['event_time']) ?>
                                                    &ndash; <?= htmlspecialchars($event['end_time'] ?? '') ?>
                                                </span>
                                            </td>
                                            <td>
                                                <span class="badge text-bg-<?= htmlspecialchars(cc_event_badge_class($eventState)) ?>">
                                                    <?= htmlspecialchars(t(cc_event_label_key($eventState))) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($event['attendance_closed_at'] !== null): ?>
                                                    <?= htmlspecialchars(t('attendance_closed')) ?>
                                                <?php else: ?>
                                                    <?= htmlspecialchars(t('attendance')) ?>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($eventState === 'completed' && $event['attendance_closed_at'] === null): ?>
                                                    <form method="POST" action="registrations.php">
                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES) ?>">
                                                        <input type="hidden" name="event_id" value="<?= (int)$event['id'] ?>">
                                                        <button type="submit" name="close_attendance" class="btn btn-warning btn-sm">
                                                            <?= htmlspecialchars(t('close_attendance')) ?>
                                                        </button>
                                                    </form>
                                                <?php else: ?>
                                                    <span class="text-muted small">&mdash;</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>

                    <h3 class="h6 fw-bold mb-3"><?= htmlspecialchars(t('pending_absence')) ?></h3>

                    <?php if (count($pendingAbsences) > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th scope="col"><?= htmlspecialchars($L['student']) ?></th>
                                        <th scope="col"><?= htmlspecialchars($L['email']) ?></th>
                                        <th scope="col"><?= htmlspecialchars($L['event']) ?></th>
                                        <th scope="col"><?= htmlspecialchars($L['status']) ?></th>
                                        <th scope="col"><?= htmlspecialchars(t('actions')) ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($pendingAbsences as $pending): ?>
                                        <?php
                                        $pendingState = cc_event_classify([
                                            'status'     => $pending['event_status'] ?? '',
                                            'event_date' => $pending['event_date'] ?? '',
                                            'event_time' => $pending['event_time'] ?? '',
                                            'end_time'   => $pending['end_time'] ?? '',
                                        ]);
                                        ?>
                                        <?php if ($pendingState !== 'completed'): ?>
                                            <?php continue; ?>
                                        <?php endif; ?>
                                        <tr>
                                            <td><?= htmlspecialchars($pending['full_name']) ?></td>
                                            <td><?= htmlspecialchars($pending['email']) ?></td>
                                            <td><?= htmlspecialchars($pending['event_title']) ?></td>
                                            <td>
                                                <span class="badge text-bg-primary">
                                                    <?= htmlspecialchars(t('registered')) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <form method="POST" action="registrations.php"
                                                      onsubmit="return confirm('<?= htmlspecialchars(t('confirm_absence_prompt'), ENT_QUOTES) ?>');">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES) ?>">
                                                    <input type="hidden" name="registration_id" value="<?= (int)$pending['registration_id'] ?>">
                                                    <button type="submit" name="confirm_absence" class="btn btn-danger btn-sm">
                                                        <?= htmlspecialchars(t('confirm_absence')) ?>
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p class="text-body-secondary mb-0"><?= htmlspecialchars(t('no_pending_absence')) ?></p>
                    <?php endif; ?>

                </div>
            </section>


            <!-- REGISTRATIONS TABLE -->

            <?php if ($search !== ''): ?>

                <div class="alert alert-info d-flex flex-wrap justify-content-between align-items-center gap-2" role="status">
                    <span class="d-flex align-items-center gap-2">
                        <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
                        <?= htmlspecialchars($L['results']) ?> <strong><?= htmlspecialchars($search) ?></strong>
                    </span>
                    <a href="registrations.php" class="alert-link"><?= htmlspecialchars($L['clear']) ?></a>
                </div>

            <?php endif; ?>

                <form method="GET" action="registrations.php" class="input-group mb-3" style="max-width: 380px;">
                    <span class="input-group-text"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg></span>
                    <input
                        id="search"
                        name="search"
                        type="search"
                        class="form-control"
                        placeholder="<?= t('search_registrations') ?>"
                        aria-label="<?= t('search_registrations') ?>"
                        value="<?= htmlspecialchars($search) ?>"
                    >
                    <input type="hidden" name="lang" value="<?= htmlspecialchars($lang) ?>">
                    <button class="btn btn-grad" type="submit" aria-label="<?= t('search') ?>">
                        <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                    </button>
                </form>

            <div class="card glass-admin shadow-sm">

                <div class="card-body">

                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">

                        <h2 class="h5 card-title mb-0"><?= htmlspecialchars($L['all']) ?></h2>

                        <p class="small text-body-secondary mb-0">
                            <?= sprintf(t('showing_registrations'), count($registrations), $totalRegistrations) ?>
                        </p>

                    </div>


                    <div class="table-responsive">

                        <table class="table table-hover align-middle">

                            <thead>

                                <tr>
                                    <th scope="col"><?= htmlspecialchars($L['id']) ?></th>
                                    <th scope="col"><?= htmlspecialchars($L['student']) ?></th>
                                    <th scope="col"><?= htmlspecialchars($L['email']) ?></th>
                                    <th scope="col"><?= htmlspecialchars($L['event']) ?></th>
                                    <th scope="col"><?= htmlspecialchars($L['date']) ?></th>
                                    <th scope="col"><?= htmlspecialchars($L['status']) ?></th>
                                </tr>

                            </thead>

                            <tbody>

                                <?php if (count($registrations) > 0): ?>

                                    <?php foreach ($registrations as $row): ?>

                                        <?php
                                        $status = $row['attendance_status'] ?? '';
                                        $badge = 'primary';
                                        if ($status === 'attended') {
                                            $badge = 'success';
                                        } elseif ($status === 'absent') {
                                            $badge = 'secondary';
                                        }
                                        ?>

                                        <tr>
                                            <td class="fw-semibold"><?= (int)$row['registration_id'] ?></td>
                                            <td><?= htmlspecialchars($row['full_name'] ?? '') ?></td>
                                            <td><?= htmlspecialchars($row['email'] ?? '') ?></td>
                                            <td><?= htmlspecialchars($row['event_title'] ?? '') ?></td>
                                            <td><?= htmlspecialchars($row['registered_at'] ?? '') ?></td>
                                            <td>
                                                <span class="badge text-bg-<?= $badge ?>">
                                                    <?= htmlspecialchars($status) ?>
                                                </span>
                                            </td>
                                        </tr>

                                    <?php endforeach; ?>

                                <?php else: ?>

                                    <tr>
                                        <td colspan="6" class="text-center text-body-secondary py-5">
                                            <?= htmlspecialchars($L['empty']) ?>
                                        </td>
                                    </tr>

                                <?php endif; ?>

                            </tbody>

                        </table>

                    </div>


                    <?php if ($totalPages > 1): ?>

                        <nav aria-label="Registrations pagination">

                            <ul class="pagination justify-content-center flex-wrap mt-4 mb-3">

                                <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                                    <a class="page-link" href="?page=<?= $currentPage - 1 ?><?= $searchParam ?>&lang=<?= htmlspecialchars($lang) ?>">
                                        <?= t('previous') ?>
                                    </a>
                                </li>

                                <?php for ($i = 1; $i <= $totalPages; $i++): ?>

                                    <li class="page-item <?= $currentPage === $i ? 'active' : '' ?>">
                                        <a class="page-link" href="?page=<?= $i ?><?= $searchParam ?>&lang=<?= htmlspecialchars($lang) ?>">
                                            <?= $i ?>
                                        </a>
                                    </li>

                                <?php endfor; ?>

                                <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                                    <a class="page-link" href="?page=<?= $currentPage + 1 ?><?= $searchParam ?>&lang=<?= htmlspecialchars($lang) ?>">
                                        <?= t('next') ?>
                                    </a>
                                </li>

                            </ul>

                        </nav>

                    <?php endif; ?>


                    <div class="text-body-secondary small text-center">
                        <?= sprintf(t('page_of'), $currentPage, $totalPages) ?>
                    </div>

                </div>

            </div>


            <footer class="dashboard-footer text-center py-4 text-body-secondary small">
                &copy; 2026 CampusConnect. <?= t('footer') ?>
            </footer>

        </main>

    </div>

</div>

<!-- BOOTSTRAP JS BUNDLE (enables collapse) -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
