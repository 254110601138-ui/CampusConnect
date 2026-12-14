<?php
require_once __DIR__ . '/../config/session.php';

require_once "../config/config.php";
require_once "../config/language.php";
require_once "../config/csrf.php";
require_once "../config/qr.php";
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
        'title' => 'My Registrations', 'intro' => 'Events you have registered for.',
        'all' => 'All', 'registered' => 'Registered', 'attended' => 'Attended', 'absent' => 'Absent',
        'empty' => 'You have not registered for any event yet.',
        'no_filter' => 'No registrations match this filter.',
        'event' => 'Event', 'registered_at' => 'Registered At', 'status' => 'Status',
        'view_event' => 'View Event', 'home' => 'Home',
        'actions' => 'Actions', 'cancel' => 'Cancel Registration',
        'cancel_confirm' => 'Cancel this registration? This cannot be undone.',
        'cancelled' => 'Registration cancelled successfully.',
        'cancel_notfound' => 'This registration was not found or was already cancelled.',
        'cancel_closed' => 'Registrations for this event are closed and cannot be cancelled.',
        'cancel_error' => 'Cancellation failed. Please try again.',
        'csrf' => 'Your session expired. Please try again.',
        'qr_code' => 'QR Code', 'qr_missing' => 'QR code not available.',
        'qr_zoom' => 'Click to enlarge', 'qr_close' => 'Close'
    ],
    'id' => [
        'title' => 'Pendaftaran Saya', 'intro' => 'Acara-acara yang telah Anda daftari.',
        'all' => 'Semua', 'registered' => 'Terdaftar', 'attended' => 'Dihadiri', 'absent' => 'Tidak Hadir',
        'empty' => 'Anda belum mendaftar acara apa pun.',
        'no_filter' => 'Tidak ada pendaftaran yang cocok dengan filter ini.',
        'event' => 'Acara', 'registered_at' => 'Tanggal Registrasi', 'status' => 'Status',
        'view_event' => 'Lihat Acara', 'home' => 'Beranda',
        'actions' => 'Aksi', 'cancel' => 'Batalkan Pendaftaran',
        'cancel_confirm' => 'Batalkan pendaftaran ini? Tindakan ini tidak dapat dibatalkan.',
        'cancelled' => 'Pendaftaran berhasil dibatalkan.',
        'cancel_notfound' => 'Pendaftaran tidak ditemukan atau sudah dibatalkan.',
        'cancel_closed' => 'Pendaftaran untuk acara ini sudah ditutup dan tidak dapat dibatalkan.',
        'cancel_error' => 'Pembatalan gagal. Silakan coba lagi.',
        'csrf' => 'Sesi Anda telah berakhir. Silakan coba lagi.',
        'qr_code' => 'Kode QR', 'qr_missing' => 'Kode QR tidak tersedia.',
        'qr_zoom' => 'Klik untuk memperbesar', 'qr_close' => 'Tutup'
    ],
    'ar' => [
        'title' => 'تسجيلاتي', 'intro' => 'الفعاليات التي سجلت فيها.',
        'all' => 'الكل', 'registered' => 'مسجل', 'attended' => 'حضر', 'absent' => 'غائب',
        'empty' => 'لم تسجل في أي فعالية بعد.',
        'no_filter' => 'لا توجد تسجيلات تطابق هذا المرشح.',
        'event' => 'الفعالية', 'registered_at' => 'تاريخ التسجيل', 'status' => 'الحالة',
        'view_event' => 'عرض الفعالية', 'home' => 'الرئيسية',
        'actions' => 'الإجراءات', 'cancel' => 'إلغاء التسجيل',
        'cancel_confirm' => 'إلغاء هذا التسجيل؟ لا يمكن التراجع عن هذا الإجراء.',
        'cancelled' => 'تم إلغاء التسجيل بنجاح.',
        'cancel_notfound' => 'لم يتم العثور على التسجيل أو أنه ألغي بالفعل.',
        'cancel_closed' => 'التسجيل لهذه الفعالية مغلق ولا يمكن إلغاؤه.',
        'cancel_error' => 'فشل الإلغاء. يرجى المحاولة مرة أخرى.',
        'csrf' => 'انتهت جلستك. يرجى المحاولة مرة أخرى.',
        'qr_code' => 'رمز QR', 'qr_missing' => 'رمز QR غير متاح.',
        'qr_zoom' => 'انقر للتكبير', 'qr_close' => 'إغلاق'
    ],
];
$L = $local[$lang] ?? $local['en'];

// One shared CSRF token for the logout and cancellation forms.
$csrfToken = ccsrf_token();

$cancelMessages = [
    'cancelled' => ['message' => $L['cancelled'], 'class' => 'alert-success'],
    'notfound'  => ['message' => $L['cancel_notfound'], 'class' => 'alert-warning'],
    'closed'    => ['message' => $L['cancel_closed'], 'class' => 'alert-warning'],
    'csrf'      => ['message' => $L['csrf'], 'class' => 'alert-warning'],
    'error'     => ['message' => $L['cancel_error'], 'class' => 'alert-danger'],
];

$flash = '';
$flashClass = 'alert-info';

if (isset($_GET['cancelled'])) {
    $flash = $cancelMessages['cancelled']['message'];
    $flashClass = $cancelMessages['cancelled']['class'];
} elseif (isset($_GET['error']) && isset($cancelMessages[$_GET['error']])) {
    $flash = $cancelMessages[$_GET['error']]['message'];
    $flashClass = $cancelMessages[$_GET['error']]['class'];
}

if (!function_exists('ccCancelRedirect')) {
    function ccCancelRedirect($query)
    {
        global $lang;
        header('Location: registrations.php?' . $query . '&lang=' . urlencode($lang));
        exit;
    }
}

$db = new Database();

// POST is the only cancellation path.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!ccsrf_validate($_POST['csrf_token'] ?? '')) {
        ccCancelRedirect('error=csrf');
    }

    $registrationId = (int)($_POST['registration_id'] ?? 0);

    if ($registrationId < 1) {
        ccCancelRedirect('error=notfound');
    }

    $committed = false;

    try {

        // Lock the owned registration row while checking the event status.
        $db->beginTransaction();

        $rows = $db->sql(
            "SELECT r.id, r.user_id, r.event_id,
                    e.status AS event_status, e.event_date, e.event_time, e.end_time
             FROM registrations r
             JOIN events e ON r.event_id = e.id
             WHERE r.id = :rid AND r.user_id = :uid
             FOR UPDATE",
            [':rid' => $registrationId, ':uid' => $studentId]
        );

        $registration = $rows[0] ?? null;

        if ($registration === null) {
            throw new RuntimeException('notfound');
        }

        $eventState = cc_event_classify([
            'status'     => $registration['event_status'] ?? '',
            'event_date' => $registration['event_date'] ?? '',
            'event_time' => $registration['event_time'] ?? '',
            'end_time'   => $registration['end_time'] ?? '',
        ]);

        if ($eventState !== 'upcoming') {
            throw new RuntimeException('closed');
        }

        // Both conditions are bound, so another student's row cannot be deleted.
        $db->del('registrations', [
            'id'      => $registrationId,
            'user_id' => $studentId
        ]);

        $db->commit();
        $committed = true;

        // Rotate the token only after a successful cancellation.
        $csrfToken = ccsrf_rotate();

        ccCancelRedirect('cancelled=1');

    } catch (Throwable $e) {

        if (!$committed) {
            try {
                $db->rollBack();
            } catch (Throwable $ignore) {
                // Nothing else to do; no technical detail is shown.
            }
        }

        $code = $e->getMessage();
        if (!in_array($code, ['notfound', 'closed'], true)) {
            $code = 'error';
        }

        // A repeated submission finds no row and is reported as already cancelled.
        ccCancelRedirect('error=' . $code);
    }
}

// Strict, allow-listed status filter.
$status = $_GET['status'] ?? '';
if (!in_array($status, ['registered', 'attended', 'absent'], true)) {
    $status = '';
}

$params = [':uid' => $studentId];
$whereSql = 'WHERE r.user_id = :uid';

if ($status !== '') {
    $whereSql .= ' AND r.attendance_status = :status';
    $params[':status'] = $status;
}

// Pagination
$perPage = 8;

$currentPage = isset($_GET['page'])
    ? max(1, (int)$_GET['page'])
    : 1;

try {
    $countRows = $db->sql(
        "SELECT COUNT(*) AS total
         FROM registrations r
         LEFT JOIN events e ON r.event_id = e.id
         LEFT JOIN categories c ON e.category_id = c.id
         " . $whereSql,
        $params
    );
    $total = (int)$countRows[0]['total'];
} catch (RuntimeException $e) {
    $total = 0;
}

$totalPages = max(1, (int)ceil($total / $perPage));
$currentPage = min($currentPage, $totalPages);
$offset = ($currentPage - 1) * $perPage;

$listParams = $params;
$listParams[':limit'] = (int)$perPage;
$listParams[':offset'] = (int)$offset;

try {
    $registrations = $db->sql(
        "SELECT r.id AS registration_id,
                r.registered_at,
                r.attendance_status,
                r.qr_code,
                e.id AS event_id,
                e.title AS event_title,
                e.status AS event_status,
                e.event_date,
                e.event_time,
                e.end_time,
                e.location,
                e.image,
                c.category_name
         FROM registrations r
         LEFT JOIN events e ON r.event_id = e.id
         LEFT JOIN categories c ON e.category_id = c.id
         " . $whereSql . "
         ORDER BY r.registered_at DESC
         LIMIT :limit OFFSET :offset",
        $listParams
    );
} catch (RuntimeException $e) {
    $registrations = [];
}

// Link helpers
$queryParams = $_GET;
unset($queryParams['lang']);
$baseQuery = http_build_query($queryParams);
$langPrefix = $baseQuery !== '' ? '?' . $baseQuery . '&lang=' : '?lang=';

$filterParams = $_GET;
unset($filterParams['lang'], $filterParams['status'], $filterParams['page']);
$filterBase = http_build_query($filterParams);
$filterPrefix = $filterBase !== '' ? '?' . $filterBase . '&' : '?';

$filterQuery = $status !== '' ? '&status=' . urlencode($status) : '';
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($lang) ?>" dir="<?= htmlspecialchars($dir) ?>">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title><?= htmlspecialchars($L['title']) ?> - CampusConnect</title>

<link rel="stylesheet" href="../node_modules/bootstrap/dist/css/<?= ($lang ?? 'en') === 'ar' ? 'bootstrap.rtl.min.css' : 'bootstrap.min.css' ?>">
<link rel="stylesheet" href="../assets/css/app.css">

<style>
.cc-qr { cursor: pointer; border-radius: 8px; padding: 2px; }
.cc-qr:hover, .cc-qr:focus-visible { outline: 2px solid var(--bs-primary, #0d6efd); outline-offset: 2px; }
.cc-qr svg { display: block; }
.cc-qr-modal[hidden] { display: none !important; }
.cc-qr-modal {
    position: fixed; inset: 0; z-index: 1080;
    display: flex; align-items: center; justify-content: center; padding: 1rem;
}
.cc-qr-backdrop { position: absolute; inset: 0; background: rgba(0, 0, 0, .75); }
.cc-qr-dialog {
    position: relative; z-index: 1; width: 100%;
    max-width: min(92vw, 520px); max-height: 92vh; overflow: auto;
    background: var(--bs-body-bg, #fff); color: var(--bs-body-color, #212529);
    border-radius: 1rem; padding: 1.5rem; text-align: center;
    box-shadow: 0 1rem 3rem rgba(0, 0, 0, .35);
}
.cc-qr-close {
    position: absolute; top: .5rem; inset-inline-end: .5rem;
    border: 0; background: transparent; font-size: 1.75rem; line-height: 1;
    color: inherit; cursor: pointer;
}
.cc-qr-large { display: flex; justify-content: center; }
.cc-qr-large svg { max-width: 100%; height: auto; }
</style>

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
                    <a href="dashboard.php" class="nav-link"><?= t('dashboard') ?></a>
                </li>
                <li class="nav-item">
                    <a href="registrations.php" class="nav-link active"><?= htmlspecialchars($L['title']) ?></a>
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
                        <li>
                            <form method="POST" action="../admin/logout.php" class="m-0">
                                <input type="hidden" name="csrf_token"
                                       value="<?= htmlspecialchars($csrfToken) ?>">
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
                    <a href="<?= $langPrefix ?>en" class="nav-link p-0 small fw-semibold <?= $lang === 'en' ? 'text-primary' : '' ?>">English</a>
                    <a href="<?= $langPrefix ?>id" class="nav-link p-0 small fw-semibold <?= $lang === 'id' ? 'text-primary' : '' ?>">Indonesia</a>
                    <a href="<?= $langPrefix ?>ar" class="nav-link p-0 small fw-semibold <?= $lang === 'ar' ? 'text-primary' : '' ?>">العربية</a>
                </div>

            </div>

        </div>

    </div>

</header>

<!-- PAGE HEADING -->

<section class="hero-bg py-5">

    <div class="container-fluid">

        <span class="badge rounded-pill mb-3"><?= htmlspecialchars($L['title']) ?></span>

        <h1 class="display-6 fw-bold mb-3"><?= htmlspecialchars($L['title']) ?></h1>

        <p class="text-white-50 mb-4"><?= htmlspecialchars($L['intro']) ?></p>

        <a href="../events.php" class="btn btn-grad">
            <?= htmlspecialchars(t('events')) ?>
            <svg class="icon ms-1" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
        </a>

    </div>

</section>

<!-- REGISTRATIONS -->

<section class="section py-5">

    <div class="container">

        <?php if ($flash !== ''): ?>
            <div class="alert <?= htmlspecialchars($flashClass) ?>" role="status">
                <?= htmlspecialchars($flash) ?>
            </div>
        <?php endif; ?>

        <!-- FILTERS -->

        <div class="d-flex flex-wrap gap-2 mb-4">

            <a href="<?= $filterPrefix ?>lang=<?= htmlspecialchars($lang) ?>"
               class="btn btn-sm <?= $status === '' ? 'btn-grad' : 'btn-outline-secondary' ?>">
                <?= htmlspecialchars($L['all']) ?>
            </a>

            <a href="<?= $filterPrefix ?>status=registered&lang=<?= htmlspecialchars($lang) ?>"
               class="btn btn-sm <?= $status === 'registered' ? 'btn-grad' : 'btn-outline-secondary' ?>">
                <?= htmlspecialchars($L['registered']) ?>
            </a>

            <a href="<?= $filterPrefix ?>status=attended&lang=<?= htmlspecialchars($lang) ?>"
               class="btn btn-sm <?= $status === 'attended' ? 'btn-grad' : 'btn-outline-secondary' ?>">
                <?= htmlspecialchars($L['attended']) ?>
            </a>

            <a href="<?= $filterPrefix ?>status=absent&lang=<?= htmlspecialchars($lang) ?>"
               class="btn btn-sm <?= $status === 'absent' ? 'btn-grad' : 'btn-outline-secondary' ?>">
                <?= htmlspecialchars($L['absent']) ?>
            </a>

        </div>

        <div class="card glass shadow-sm">

            <div class="card-body">

                <?php if (count($registrations) > 0): ?>

                    <div class="table-responsive">

                        <table class="table table-hover align-middle mb-0">

                            <thead>
                                <tr>
                                    <th scope="col"><?= t('image') ?></th>
                                    <th scope="col"><?= htmlspecialchars($L['event']) ?></th>
                                    <th scope="col"><?= t('category') ?></th>
                                    <th scope="col"><?= t('date_time') ?></th>
                                    <th scope="col"><?= t('location') ?></th>
                                    <th scope="col"><?= htmlspecialchars($L['registered_at']) ?></th>
                                    <th scope="col"><?= htmlspecialchars($L['qr_code']) ?></th>
                                    <th scope="col"><?= htmlspecialchars(t('status')) ?></th>
                                    <th scope="col"><?= htmlspecialchars(t('attendance')) ?></th>
                                    <th scope="col"><?= htmlspecialchars($L['actions']) ?></th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php foreach ($registrations as $row): ?>

                                    <?php
                                    $image = !empty($row['image'])
                                        ? '../' . $row['image']
                                        : '../images/campus-bg.png';

                                    $attendance = $row['attendance_status'] ?? '';
                                    $eventState = cc_event_classify([
                                        'status'     => $row['event_status'] ?? '',
                                        'event_date' => $row['event_date'] ?? '',
                                        'event_time' => $row['event_time'] ?? '',
                                        'end_time'   => $row['end_time'] ?? '',
                                    ]);
                                    $badge = 'primary';
                                    $attendanceLabel = t('registered');
                                    if ($attendance === 'attended') {
                                        $badge = 'success';
                                        $attendanceLabel = t('attended');
                                    } elseif ($attendance === 'absent') {
                                        $badge = 'secondary';
                                        $attendanceLabel = t('absent');
                                    }
                                    ?>

                                    <tr>
                                        <td>
                                            <img
                                                src="<?= htmlspecialchars($image) ?>"
                                                alt="<?= htmlspecialchars($row['event_title']) ?>"
                                                class="img-fluid rounded object-fit-cover"
                                                style="width: 72px; height: 54px;"
                                                loading="lazy"
                                                onerror="this.onerror=null;this.src='../images/campus-bg.png';"
                                            >
                                        </td>
                                        <td>
                                            <a href="../event.php?id=<?= (int)$row['event_id'] ?>" class="text-decoration-none fw-semibold">
                                                <?= htmlspecialchars($row['event_title']) ?>
                                            </a>
                                        </td>
                                        <td>
                                            <span class="badge text-bg-primary">
                                                <?= htmlspecialchars($row['category_name'] ?? t('campus_event')) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?= htmlspecialchars($row['event_date']) ?>
                                            <br>
                                            <span class="small text-body-secondary">
                                                <?= htmlspecialchars($row['event_time']) ?>
                                                <?php if (!empty($row['end_time'])): ?>
                                                    &ndash; <?= htmlspecialchars($row['end_time']) ?>
                                                <?php endif; ?>
                                            </span>
                                        </td>
                                        <td><?= htmlspecialchars($row['location']) ?></td>
                                        <td><?= htmlspecialchars($row['registered_at']) ?></td>
                                        <td>
                                            <?php if (!empty($row['qr_code'])): ?>
                                                <?php
                                                $qrPayload = 'CC1:' . ccqr_token((int)$row['registration_id']);
                                                ?>
                                                <div class="cc-qr"
                                                     role="button"
                                                     tabindex="0"
                                                     title="<?= htmlspecialchars($L['qr_zoom'], ENT_QUOTES) ?>"
                                                     aria-label="<?= htmlspecialchars($L['qr_zoom'], ENT_QUOTES) ?>"
                                                     data-qr-payload="<?= htmlspecialchars($qrPayload, ENT_QUOTES) ?>"
                                                     data-qr-error="<?= htmlspecialchars($L['qr_missing'], ENT_QUOTES) ?>"
                                                     data-event-title="<?= htmlspecialchars($row['event_title'], ENT_QUOTES) ?>"></div>
                                            <?php else: ?>
                                                <span class="small text-muted">
                                                    <?= htmlspecialchars($L['qr_missing']) ?>
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge text-bg-<?= htmlspecialchars(cc_event_badge_class($eventState)) ?>">
                                                <?= htmlspecialchars(t(cc_event_label_key($eventState))) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="badge text-bg-<?= $badge ?>">
                                                <?= htmlspecialchars($attendanceLabel) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if ($eventState === 'upcoming'): ?>
                                                <form method="POST" action="registrations.php"
                                                      onsubmit="return confirm('<?= htmlspecialchars($L['cancel_confirm'], ENT_QUOTES) ?>');">
                                                    <input type="hidden" name="csrf_token"
                                                           value="<?= htmlspecialchars($csrfToken) ?>">
                                                    <input type="hidden" name="registration_id"
                                                           value="<?= (int)$row['registration_id'] ?>">
                                                    <button type="submit" class="btn btn-danger btn-sm">
                                                        <?= htmlspecialchars($L['cancel']) ?>
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <span class="small text-muted">&mdash;</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                <?php else: ?>

                    <div class="text-center text-body-secondary py-5">
                        <?= htmlspecialchars($status === '' ? $L['empty'] : $L['no_filter']) ?>
                    </div>

                <?php endif; ?>


                <?php if ($totalPages > 1): ?>

                    <nav aria-label="Registrations pagination">
                        <ul class="pagination justify-content-center flex-wrap mt-4 mb-3">

                            <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                                <a class="page-link" href="?page=<?= $currentPage - 1 ?><?= $filterQuery ?>&lang=<?= htmlspecialchars($lang) ?>">
                                    <?= t('previous') ?>
                                </a>
                            </li>

                            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                                <li class="page-item <?= $currentPage === $i ? 'active' : '' ?>">
                                    <a class="page-link" href="?page=<?= $i ?><?= $filterQuery ?>&lang=<?= htmlspecialchars($lang) ?>">
                                        <?= $i ?>
                                    </a>
                                </li>
                            <?php endfor; ?>

                            <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                                <a class="page-link" href="?page=<?= $currentPage + 1 ?><?= $filterQuery ?>&lang=<?= htmlspecialchars($lang) ?>">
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

        <div class="text-center mt-4">
            <a href="../index.php" class="text-decoration-none d-inline-flex align-items-center gap-1">
                <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M19 12H5"/><path d="m12 19-7-7 7-7"/></svg>
                <?= htmlspecialchars($L['home']) ?>
            </a>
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

<div id="ccQrModal" class="cc-qr-modal" role="dialog" aria-modal="true"
     aria-labelledby="ccQrModalTitle" aria-hidden="true" hidden
     dir="<?= htmlspecialchars($dir) ?>">
    <div class="cc-qr-backdrop" data-cc-qr-close></div>
    <div class="cc-qr-dialog">
        <button type="button" class="cc-qr-close" data-cc-qr-close
                aria-label="<?= htmlspecialchars($L['qr_close'], ENT_QUOTES) ?>"
                title="<?= htmlspecialchars($L['qr_close'], ENT_QUOTES) ?>">&times;</button>
        <h2 id="ccQrModalTitle" class="h5 fw-bold mb-3"><?= htmlspecialchars($L['qr_code']) ?></h2>
        <div id="ccQrModalQr" class="cc-qr-large"></div>
        <p id="ccQrModalEvent" class="fw-semibold mb-0 mt-3"></p>
    </div>
</div>

<script src="../node_modules/qrcode-generator/qrcode.js"></script>

<script>
document.addEventListener("DOMContentLoaded", function () {
    var modal = document.getElementById("ccQrModal");
    var modalQr = document.getElementById("ccQrModalQr");
    var modalEvent = document.getElementById("ccQrModalEvent");
    var closeButton = modal ? modal.querySelector(".cc-qr-close") : null;
    var lastFocused = null;

    function makeQr(payload, cellSize, margin) {
        var qr = qrcode(0, "M");
        qr.addData(payload);
        qr.make();
        return qr.createSvgTag({ cellSize: cellSize, margin: margin });
    }

    function closeModal() {
        if (!modal || modal.hidden) return;
        modal.hidden = true;
        modal.setAttribute("aria-hidden", "true");
        if (modalQr) modalQr.innerHTML = "";
        if (modalEvent) modalEvent.textContent = "";
        document.body.style.overflow = "";
        if (lastFocused && typeof lastFocused.focus === "function") lastFocused.focus();
        lastFocused = null;
    }

    function openModal(source) {
        if (!modal || !modalQr || !modalEvent) return;
        var payload = source.getAttribute("data-qr-payload");
        if (!payload || typeof qrcode !== "function") return;

        try {
            modalQr.innerHTML = makeQr(payload, 10, 4);
        } catch (e) {
            modalQr.textContent = source.getAttribute("data-qr-error") || "";
        }
        modalEvent.textContent = source.getAttribute("data-event-title") || "";
        lastFocused = document.activeElement;
        modal.hidden = false;
        modal.setAttribute("aria-hidden", "false");
        document.body.style.overflow = "hidden";
        if (closeButton) closeButton.focus();
    }

    document.querySelectorAll(".cc-qr").forEach(function (element) {
        var payload = element.getAttribute("data-qr-payload");
        var fallback = element.getAttribute("data-qr-error") || "QR code not available.";

        if (!payload || typeof qrcode !== "function") {
            element.textContent = fallback;
            return;
        }

        try {
            element.innerHTML = makeQr(payload, 3, 2);
        } catch (e) {
            element.textContent = fallback;
            return;
        }

        element.addEventListener("click", function () {
            openModal(element);
        });
        element.addEventListener("keydown", function (event) {
            if (event.key === "Enter" || event.key === " ") {
                event.preventDefault();
                openModal(element);
            }
        });
    });

    if (modal) {
        modal.querySelectorAll("[data-cc-qr-close]").forEach(function (element) {
            element.addEventListener("click", closeModal);
        });
    }
    document.addEventListener("keydown", function (event) {
        if (event.key === "Escape") closeModal();
    });
});
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>

