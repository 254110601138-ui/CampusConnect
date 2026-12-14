<?php
require_once __DIR__ . '/config/session.php';

require_once __DIR__ . "/config/config.php";
require_once __DIR__ . "/config/language.php";
require_once __DIR__ . "/config/csrf.php";
require_once __DIR__ . "/config/qr.php";
require_once __DIR__ . "/config/event_status.php";

// Page-specific messages. config/language.php is not modified in this phase.
$labels = [
    'en' => [
        'title' => 'Register for Event', 'intro' => 'Confirm your registration below.',
        'submit' => 'Confirm Registration', 'back' => 'Back to Event',
        'invalid' => 'Invalid event ID.', 'notfound' => 'This event no longer exists.',
        'closed' => 'Registration is not open for this event.',
        'cancelled' => 'This event was cancelled.',
        'schedule_incomplete' => 'Registration is temporarily unavailable because the event schedule is incomplete.',
        'ended' => 'This event has ended. Registration is no longer available.',
        'already_started' => 'Registration is closed because this event has already started.',
        'duplicate' => 'You are already registered for this event.',
        'full' => 'This event has reached its capacity.',
        'success' => 'You have been registered successfully.',
        'error' => 'Registration failed. Please try again.',
        'admin' => 'Administrator accounts cannot register for events.',
        'csrf' => 'Your session expired. Please try again.',
        'available' => 'Available places'
    ],
    'id' => [
        'title' => 'Daftar Acara', 'intro' => 'Konfirmasi pendaftaran Anda di bawah ini.',
        'submit' => 'Konfirmasi Pendaftaran', 'back' => 'Kembali ke Acara',
        'invalid' => 'ID acara tidak valid.', 'notfound' => 'Acara ini sudah tidak ada.',
        'closed' => 'Pendaftaran tidak dibuka untuk acara ini.',
        'cancelled' => 'Acara ini dibatalkan.',
        'schedule_incomplete' => 'Pendaftaran sementara tidak tersedia karena jadwal acara belum lengkap.',
        'ended' => 'Acara ini telah berakhir. Pendaftaran tidak lagi tersedia.',
        'already_started' => 'Pendaftaran ditutup karena acara ini sudah dimulai.',
        'duplicate' => 'Anda sudah terdaftar untuk acara ini.',
        'full' => 'Acara ini sudah mencapai kapasitasnya.',
        'success' => 'Pendaftaran Anda berhasil.',
        'error' => 'Pendaftaran gagal. Silakan coba lagi.',
        'admin' => 'Akun administrator tidak dapat mendaftar acara.',
        'csrf' => 'Sesi Anda telah berakhir. Silakan coba lagi.',
        'available' => 'Tempat tersedia'
    ],
    'ar' => [
        'title' => 'التسجيل في الفعالية', 'intro' => 'أكّد تسجيلك أدناه.',
        'submit' => 'تأكيد التسجيل', 'back' => 'العودة إلى الفعالية',
        'invalid' => 'معرّف الفعالية غير صالح.', 'notfound' => 'هذه الفعالية لم تعد موجودة.',
        'closed' => 'التسجيل غير مفتوح لهذه الفعالية.',
        'cancelled' => 'تم إلغاء هذه الفعالية.',
        'schedule_incomplete' => 'التسجيل غير متاح مؤقتاً لأن جدول الفعالية غير مكتمل.',
        'ended' => 'انتهت هذه الفعالية. التسجيل غير متاح الآن.',
        'already_started' => 'التسجيل مغلق لأن هذه الفعالية قد بدأت بالفعل.',
        'duplicate' => 'أنت مسجل بالفعل في هذه الفعالية.',
        'full' => 'لقد وصلت هذه الفعالية إلى سعتها القصوى.',
        'success' => 'تم تسجيلك بنجاح.',
        'error' => 'فشل التسجيل. يرجى المحاولة مرة أخرى.',
        'admin' => 'لا يمكن لحسابات المسؤول التسجيل في الفعاليات.',
        'csrf' => 'انتهت جلستك. يرجى المحاولة مرة أخرى.',
        'available' => 'المقاعد المتاحة'
    ],
];
$L = $labels[$lang] ?? $labels['en'];

function ccRedirect($url)
{
    header('Location: ' . $url);
    exit;
}

// Strict positive integer event id (GET or POST hidden field).
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

// Authentication and role checks.
if (empty($_SESSION['user_id'])) {
    ccRedirect('login.php');
}

if (($_SESSION['role'] ?? '') !== 'student') {
    ccRedirect('event.php?id=' . $id . '&error=admin');
}

// Shared session CSRF token (see config/csrf.php).
$csrfToken = ccsrf_token();

$errorMap = [
    'invalid'   => $L['invalid'],
    'notfound'  => $L['notfound'],
    'closed'    => $L['closed'],
    'cancelled' => $L['cancelled'],
    'schedule_incomplete' => $L['schedule_incomplete'],
    'ended'     => $L['ended'],
    'already_started' => $L['already_started'],
    'duplicate' => $L['duplicate'],
    'full'      => $L['full'],
    'success'   => $L['success'],
    'error'     => $L['error'],
    'admin'     => $L['admin'],
    'csrf'      => $L['csrf']
];

// Results are returned to this page as short codes, never technical errors.
$flash = '';
if (isset($_GET['error'])) {
    $code = $_GET['error'];
    $flash = isset($errorMap[$code]) ? $errorMap[$code] : $L['error'];
} elseif (isset($_GET['registered'])) {
    $flash = $L['success'];
}

// One Database instance shared by the POST action and the read-only GET view.
$db = new Database();

// POST is the only action path.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!ccsrf_validate($_POST['csrf_token'] ?? '')) {
        ccRedirect('register_event.php?id=' . $id . '&error=csrf');
    }

    if ($id < 1) {
        ccRedirect('register_event.php?id=0&error=invalid');
    }

    $committed = false;

    try {

        // Lock the event row so concurrent registrations cannot exceed capacity.
        $db->beginTransaction();

        $rows = $db->sql(
            "SELECT e.id, e.status, e.event_date, e.event_time, e.end_time, e.capacity
             FROM events e
             WHERE e.id = :id
             FOR UPDATE",
            [':id' => $id]
        );

        $event = $rows[0] ?? null;

        if ($event === null) {
            throw new RuntimeException('notfound');
        }

        $state = cc_event_classify($event);

        if ($state === 'cancelled') {
            throw new RuntimeException('cancelled');
        }

        if ($state === 'schedule_incomplete') {
            throw new RuntimeException('schedule_incomplete');
        }

        if ($state === 'completed') {
            throw new RuntimeException('ended');
        }

        if ($state === 'in_progress') {
            throw new RuntimeException('already_started');
        }

        $studentId = (int)$_SESSION['user_id'];

        // Early duplicate check; the UNIQUE(user_id, event_id) index is final.
        if ($db->countWhere('registrations', [
            'user_id'  => $studentId,
            'event_id' => $id
        ]) > 0) {
            throw new RuntimeException('duplicate');
        }

        $countRows = $db->sql(
            "SELECT COUNT(*) AS total FROM registrations WHERE event_id = :eid",
            [':eid' => $id]
        );
        $registered = (int)$countRows[0]['total'];

        // Project rule: NULL capacity behaves like the default of 100.
        $capacity = $event['capacity'] === null ? 100 : (int)$event['capacity'];

        if ($capacity > 0 && $registered >= $capacity) {
            throw new RuntimeException('full');
        }

        // registered_at is filled by its database default.
        $db->insert('registrations', [
            'user_id'           => $studentId,
            'event_id'          => $id,
            'attendance_status' => 'registered'
        ]);

        // QR: derive a unique token from the new registration id and store
        // only its SHA-256 hash. The raw token is never stored or logged.
        $registrationId = (int)$db->lastInsertId();
        $token = ccqr_token($registrationId);
        $qrHash = ccqr_hash($token);

        if (!ccqr_valid_token($token) || $db->countWhere('registrations', ['qr_code' => $qrHash]) > 0) {
            throw new RuntimeException('error');
        }

        $db->save('registrations', ['qr_code' => $qrHash], ['id' => $registrationId]);

        $db->commit();
        $committed = true;

        // Rotate the token only after a successful registration and commit.
        $csrfToken = ccsrf_rotate();

        ccRedirect('event.php?id=' . $id . '&registered=1');

    } catch (Throwable $e) {

        if (!$committed) {
            try {
                $db->rollBack();
            } catch (Throwable $ignore) {
                // Nothing else to do; no technical details are shown.
            }
        }

        $code = $e->getMessage();

        if (!in_array($code, ['notfound', 'closed', 'cancelled', 'schedule_incomplete', 'ended', 'already_started', 'duplicate', 'full'], true)) {
            $code = 'error';

            // A UNIQUE-key race is reported as a normal duplicate.
            try {
                if ($db->countWhere('registrations', [
                    'user_id'  => (int)$_SESSION['user_id'],
                    'event_id' => $id
                ]) > 0) {
                    $code = 'duplicate';
                }
            } catch (Throwable $ignore) {
                // Keep the generic message.
            }
        }

        ccRedirect('register_event.php?id=' . $id . '&error=' . $code);
    }
}

// GET: show a read-only confirmation form.
$event = null;
$remaining = 0;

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

if ($event !== null) {
    try {
        $countRows = $db->sql(
            "SELECT COUNT(*) AS total FROM registrations WHERE event_id = :eid",
            [':eid' => $id]
        );
        $capacity = $event['capacity'] === null ? 100 : (int)$event['capacity'];
        $remaining = max(0, $capacity - (int)$countRows[0]['total']);
    } catch (RuntimeException $e) {
        $remaining = 0;
    }
}

$langBase = '?id=' . $id . '&lang=';
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($lang) ?>" dir="<?= htmlspecialchars($dir) ?>">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title><?= htmlspecialchars($L['title']) ?> - CampusConnect</title>

<link rel="stylesheet" href="node_modules/bootstrap/dist/css/<?= ($lang ?? 'en') === 'ar' ? 'bootstrap.rtl.min.css' : 'bootstrap.min.css' ?>">
<link rel="stylesheet" href="assets/css/app.css">

</head>

<body class="auth-page">

<div class="container py-5">

    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-6">

            <div class="card glass auth-card shadow">

                <div class="card-body p-4 p-md-5">

                    <div class="auth-brand mx-auto mb-4" aria-hidden="true">
                        <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><rect x="8" y="2" width="8" height="4" rx="1"/><path d="M8 12h8M8 16h5"/></svg>
                    </div>

                    <h1 class="h4 fw-bold text-center mb-2"><?= htmlspecialchars($L['title']) ?></h1>
                    <p class="text-body-secondary text-center mb-4"><?= htmlspecialchars($L['intro']) ?></p>

                    <div class="d-flex justify-content-center align-items-center gap-3 small mb-4">
                        <a href="<?= $langBase ?>en" class="text-decoration-none fw-semibold <?= $lang === 'en' ? 'text-primary' : 'text-body-secondary' ?>">English</a>
                        <span class="text-body-secondary opacity-50">|</span>
                        <a href="<?= $langBase ?>id" class="text-decoration-none fw-semibold <?= $lang === 'id' ? 'text-primary' : 'text-body-secondary' ?>">Indonesia</a>
                        <span class="text-body-secondary opacity-50">|</span>
                        <a href="<?= $langBase ?>ar" class="text-decoration-none fw-semibold <?= $lang === 'ar' ? 'text-primary' : 'text-body-secondary' ?>">العربية</a>
                    </div>

                    <?php if ($flash !== ''): ?>
                        <div class="alert alert-info" role="status">
                            <?= htmlspecialchars($flash) ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($event === null): ?>

                        <div class="alert alert-warning" role="alert">
                            <?= htmlspecialchars($L['notfound']) ?>
                        </div>

                    <?php else: ?>

                        <div class="border rounded-4 p-3 mb-4">

                            <h2 class="h5 fw-bold mb-2"><?= htmlspecialchars($event['title']) ?></h2>

                            <p class="small text-body-secondary mb-2">
                                <svg class="icon event-meta-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
                                <?= htmlspecialchars($event['event_date']) ?>
                            </p>

                            <p class="small text-body-secondary mb-2">
                                <svg class="icon event-meta-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>
                                <?= htmlspecialchars($event['event_time']) ?>
                            </p>

                            <p class="small text-body-secondary mb-2">
                                <svg class="icon event-meta-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0z"/><circle cx="12" cy="10" r="3"/></svg>
                                <?= htmlspecialchars($event['location']) ?>
                            </p>

                            <p class="small text-body-secondary mb-0">
                                <svg class="icon event-meta-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/></svg>
                                <?= htmlspecialchars($L['available']) ?>: <?= $remaining ?>
                            </p>

                        </div>

                        <form method="POST" action="register_event.php?id=<?= (int)$id ?>">

                            <input type="hidden" name="id" value="<?= (int)$id ?>">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">

                            <button type="submit" class="btn btn-grad w-100">
                                <?= htmlspecialchars($L['submit']) ?>
                            </button>

                        </form>

                    <?php endif; ?>

                    <div class="text-center mt-4">
                        <a href="event.php?id=<?= (int)$id ?>" class="text-decoration-none d-inline-flex align-items-center gap-1">
                            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M19 12H5"/><path d="m12 19-7-7 7-7"/></svg>
                            <?= htmlspecialchars($L['back']) ?>
                        </a>
                    </div>

                </div>

            </div>

        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>

