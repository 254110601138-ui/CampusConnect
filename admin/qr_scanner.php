<?php
require_once __DIR__ . '/../config/session.php';

require_once "../config/config.php";
require_once "../config/language.php";
require_once "../config/csrf.php";
require_once "../config/qr.php";
require_once __DIR__ . '/../config/event_status.php';

// ==========================================
// ADMIN AUTHORIZATION - server side only
// ==========================================

if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'admin'
) {
    header("Location: ../login.php");
    exit;
}

$adminName = $_SESSION['full_name'] ?? 'Admin';

// Token for the logout POST form in the sidebar.
$csrfToken = ccsrf_token();

// Page-specific labels (config/language.php is not modified).
$local = [
    'en' => [
        'title' => 'QR Attendance Scanner',
        'intro' => 'Scan a student QR code to verify and record attendance.',
        'section' => 'Camera Preview',
        'privacy' => 'Camera frames are decoded on this device. The scanned QR token is sent to the server only for attendance verification.',
        'start' => 'Start Camera', 'stop' => 'Stop Camera',
        'result_title' => 'Scan Result', 'result_idle' => 'No QR code scanned yet.',
        'idle' => 'Camera is stopped. Click Start Camera to begin.',
        'starting' => 'Starting camera...',
        'running' => 'Camera is running. Point it at a student QR code.',
        'detected' => 'QR code detected. Verifying attendance...',
        'stopped' => 'Camera stopped.',
        'permission' => 'Camera permission was denied. Allow camera access in your browser settings and try again.',
        'notfound' => 'No camera was found on this device.',
        'readerror' => 'The camera is busy or could not be started.',
        'insecure' => 'Camera access requires HTTPS or localhost, or this browser does not support it.',
        'unsupported' => 'QR decoding is unavailable because the local jsQR library did not load.',
        'error' => 'The camera could not be started. Please try again.',
        'invalid' => 'The scanned QR code is not valid.',
        'network' => 'The server could not be reached. Please try again.',
        'student' => 'Student', 'event' => 'Event', 'attendance' => 'Attendance',
        'msg_success' => 'Attendance marked successfully.',
        'msg_invalid' => 'Invalid QR code.',
        'msg_not_found' => 'No matching registration was found.',
        'msg_already' => 'Attendance has already been recorded for this registration.',
        'msg_not_eligible' => 'This event is not eligible for attendance.',
        'msg_too_early' => 'The event has not started yet.',
        'msg_csrf' => 'Your session expired. Please refresh the page and try again.',
        'msg_error' => 'Attendance verification failed. Please try again.',
        'footer_note' => 'Camera frames stay on your device; only the QR token is submitted.'
    ],
    'id' => [
        'title' => 'Pemindai Kehadiran QR',
        'intro' => 'Pindai kode QR mahasiswa untuk memverifikasi dan mencatat kehadiran.',
        'section' => 'Pratinjau Kamera',
        'privacy' => 'Gambar kamera diproses di perangkat ini. Token QR hanya dikirim ke server untuk verifikasi kehadiran.',
        'start' => 'Mulai Kamera', 'stop' => 'Hentikan Kamera',
        'result_title' => 'Hasil Pemindaian', 'result_idle' => 'Belum ada kode QR yang dipindai.',
        'idle' => 'Kamera mati. Klik Mulai Kamera untuk memulai.',
        'starting' => 'Menyiapkan kamera...',
        'running' => 'Kamera berjalan. Arahkan ke kode QR mahasiswa.',
        'detected' => 'Kode QR terdeteksi. Memverifikasi kehadiran...',
        'stopped' => 'Kamera telah dihentikan.',
        'permission' => 'Izin kamera ditolak. Izinkan akses kamera di pengaturan browser lalu coba lagi.',
        'notfound' => 'Tidak ada kamera yang ditemukan di perangkat ini.',
        'readerror' => 'Kamera sedang digunakan atau tidak dapat dimulai.',
        'insecure' => 'Akses kamera memerlukan HTTPS atau localhost, atau browser ini tidak mendukungnya.',
        'unsupported' => 'Pembacaan QR tidak tersedia karena pustaka jsQR lokal gagal dimuat.',
        'error' => 'Kamera tidak dapat dimulai. Silakan coba lagi.',
        'invalid' => 'Kode QR yang dipindai tidak valid.',
        'network' => 'Server tidak dapat dihubungi. Silakan coba lagi.',
        'student' => 'Mahasiswa', 'event' => 'Acara', 'attendance' => 'Kehadiran',
        'msg_success' => 'Kehadiran berhasil dicatat.',
        'msg_invalid' => 'Kode QR tidak valid.',
        'msg_not_found' => 'Pendaftaran yang cocok tidak ditemukan.',
        'msg_already' => 'Kehadiran untuk pendaftaran ini sudah dicatat.',
        'msg_not_eligible' => 'Acara ini tidak memenuhi syarat untuk kehadiran.',
        'msg_too_early' => 'Acara ini belum dimulai.',
        'msg_csrf' => 'Sesi Anda telah berakhir. Muat ulang halaman dan coba lagi.',
        'msg_error' => 'Verifikasi kehadiran gagal. Silakan coba lagi.',
        'footer_note' => 'Gambar kamera tetap di perangkat Anda; hanya token QR yang dikirim.'
    ],
    'ar' => [
        'title' => 'ماسح حضور رمز QR',
        'intro' => 'امسح رمز QR للطالب للتحقق من الحضور وتسجيله.',
        'section' => 'معاينة الكاميرا',
        'privacy' => 'تُفك صور الكاميرا على هذا الجهاز. يُرسل رمز QR إلى الخادم فقط للتحقق من الحضور.',
        'start' => 'تشغيل الكاميرا', 'stop' => 'إيقاف الكاميرا',
        'result_title' => 'نتيجة المسح', 'result_idle' => 'لم يتم مسح أي رمز QR بعد.',
        'idle' => 'الكاميرا متوقفة. انقر على تشغيل الكاميرا للبدء.',
        'starting' => 'جارٍ تشغيل الكاميرا...',
        'running' => 'الكاميرا تعمل. وجّهها نحو رمز QR للطالب.',
        'detected' => 'تم اكتشاف رمز QR. جارٍ التحقق من الحضور...',
        'stopped' => 'تم إيقاف الكاميرا.',
        'permission' => 'تم رفض إذن الكاميرا. اسمح بالوصول إلى الكاميرا في إعدادات المتصفح ثم حاول مرة أخرى.',
        'notfound' => 'لم يتم العثور على كاميرا على هذا الجهاز.',
        'readerror' => 'الكاميرا مشغولة أو تعذّر تشغيلها.',
        'insecure' => 'يتطلب الوصول إلى الكاميرا HTTPS أو localhost، أو أن المتصفح لا يدعمها.',
        'unsupported' => 'فك ترميز QR غير متاح لأن مكتبة jsQR المحلية لم تُحمّل.',
        'error' => 'تعذّر تشغيل الكاميرا. يرجى المحاولة مرة أخرى.',
        'invalid' => 'رمز QR الذي تم مسحه غير صالح.',
        'network' => 'تعذّر الوصول إلى الخادم. يرجى المحاولة مرة أخرى.',
        'student' => 'الطالب', 'event' => 'الفعالية', 'attendance' => 'الحضور',
        'msg_success' => 'تم تسجيل الحضور بنجاح.',
        'msg_invalid' => 'رمز QR غير صالح.',
        'msg_not_found' => 'لم يتم العثور على تسجيل مطابق.',
        'msg_already' => 'تم تسجيل حضور هذا التسجيل بالفعل.',
        'msg_not_eligible' => 'هذه الفعالية غير مؤهلة لتسجيل الحضور.',
        'msg_too_early' => 'لم تبدأ الفعالية بعد.',
        'msg_csrf' => 'انتهت جلستك. حدّث الصفحة وحاول مرة أخرى.',
        'msg_error' => 'فشل التحقق من الحضور. يرجى المحاولة مرة أخرى.',
        'footer_note' => 'تبقى صور الكاميرا على جهازك؛ يُرسل رمز QR فقط.'
    ],
];
$L = $local[$lang] ?? $local['en'];

// ==========================================
// SERVER-SIDE VERIFICATION - POST only
// The admin guard above runs on every request, including this one.
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    header('Content-Type: application/json; charset=utf-8');

    if (!function_exists('ccScanJson')) {
        function ccScanJson(array $data)
        {
            echo json_encode($data, JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    if (!function_exists('ccScanFail')) {
        function ccScanFail($code, $message)
        {
            ccScanJson(['ok' => false, 'code' => $code, 'message' => $message]);
        }
    }

    if (!ccsrf_validate($_POST['csrf_token'] ?? '')) {
        ccScanFail('csrf', $L['msg_csrf']);
    }

    // The QR payload is accepted only from the POST body. Format is exact:
    // CC1: followed by 64 lowercase hexadecimal characters.
    $rawPayload = $_POST['qr_payload'] ?? '';
    if (!is_string($rawPayload) || preg_match('/^CC1:([0-9a-f]{64})$/', $rawPayload, $matches) !== 1) {
        ccScanFail('invalid_qr', $L['msg_invalid']);
    }

    $token = $matches[1];
    if (!ccqr_valid_token($token)) {
        ccScanFail('invalid_qr', $L['msg_invalid']);
    }

    // Only the one-way hash is used from here on. The raw token is discarded
    // immediately; no secret or token generation function is used on this page.
    $qrHash = ccqr_hash($token);
    $token = null;
    $matches = null;
    $rawPayload = null;

    $db = null;
    $committed = false;

    try {
        $db = new Database();
        $db->beginTransaction();

        // Lock the exact registration row so concurrent scans cannot both mark it.
        $rows = $db->sql(
            "SELECT r.id, r.attendance_status,
                    e.status AS event_status, e.event_date, e.event_time, e.end_time,
                    e.title AS event_title, u.full_name AS student_name
             FROM registrations r
             JOIN events e ON r.event_id = e.id
             JOIN users u ON r.user_id = u.id
             WHERE r.qr_code = :hash
             FOR UPDATE",
            [':hash' => $qrHash]
        );

        $row = $rows[0] ?? null;

        if ($row === null) {
            $db->rollBack();
            ccScanFail('not_found', $L['msg_not_found']);
        }

        $eventState = cc_event_classify([
            'status'     => $row['event_status'] ?? '',
            'event_date' => $row['event_date'] ?? '',
            'event_time' => $row['event_time'] ?? '',
            'end_time'   => $row['end_time'] ?? '',
        ]);

        if ($eventState === 'cancelled') {
            $db->rollBack();
            ccScanFail('not_eligible', t('event_cancelled'));
        }

        if ($eventState === 'schedule_incomplete') {
            $db->rollBack();
            ccScanFail('not_eligible', t('schedule_required'));
        }

        if ($eventState === 'upcoming') {
            $db->rollBack();
            ccScanFail('too_early', $L['msg_too_early']);
        }

        if ($eventState === 'completed') {
            $db->rollBack();
            ccScanFail('not_eligible', t('event_ended'));
        }

        if (($row['attendance_status'] ?? '') !== 'registered') {
            $db->rollBack();
            ccScanFail('already_attended', $L['msg_already']);
        }

        // Conditional update: only a row still marked 'registered' can change.
        $changed = $db->save(
            'registrations',
            ['attendance_status' => 'attended'],
            ['id' => (int)$row['id'], 'attendance_status' => 'registered']
        );

        if ($changed !== 1) {
            $db->rollBack();
            ccScanFail('already_attended', $L['msg_already']);
        }

        $db->commit();
        $committed = true;
        $qrHash = null;
        $newCsrf = ccsrf_rotate();

        ccScanJson([
            'ok' => true,
            'code' => 'success',
            'message' => $L['msg_success'],
            'student' => (string)($row['student_name'] ?? ''),
            'event' => (string)($row['event_title'] ?? ''),
            'status' => 'attended',
            'csrf_token' => $newCsrf
        ]);

    } catch (Throwable $e) {
        if (!$committed && $db !== null) {
            try {
                $db->rollBack();
            } catch (Throwable $ignore) {
                // No technical detail is exposed to the client.
            }
        }
        ccScanFail('error', $L['msg_error']);
    }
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
                        <a href="qr_scanner.php" class="nav-link active text-bg-primary d-flex align-items-center gap-2 rounded-3 mb-1" aria-current="page">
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

            <div class="alert alert-info small" role="note">
                <?= htmlspecialchars($L['privacy']) ?>
            </div>

            <div class="card glass-admin shadow-sm mb-4">
                <div class="card-body">
                    <h2 class="h5 fw-bold mb-3"><?= htmlspecialchars($L['section']) ?></h2>
                    <div class="ratio ratio-4x3 bg-dark rounded-3 overflow-hidden mb-3">
                        <video
                            id="qrVideo"
                            class="w-100 h-100"
                            style="object-fit: cover;"
                            autoplay
                            playsinline
                            muted
                            aria-label="<?= htmlspecialchars($L['section']) ?>"
                        ></video>
                    </div>
                    <canvas id="qrCanvas" class="d-none" aria-hidden="true"></canvas>
                    <input type="hidden" id="qrCsrfToken" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES) ?>">

                    <div id="qrStatus" class="alert alert-secondary mb-3" role="status" aria-live="polite"><?= htmlspecialchars($L['idle']) ?></div>

                    <div class="d-flex flex-wrap gap-2">
                        <button
                            id="qrStart"
                            type="button"
                            class="btn btn-grad"
                            data-msg-starting="<?= htmlspecialchars($L['starting'], ENT_QUOTES) ?>"
                            data-msg-running="<?= htmlspecialchars($L['running'], ENT_QUOTES) ?>"
                            data-msg-detected="<?= htmlspecialchars($L['detected'], ENT_QUOTES) ?>"
                            data-msg-stopped="<?= htmlspecialchars($L['stopped'], ENT_QUOTES) ?>"
                            data-msg-permission="<?= htmlspecialchars($L['permission'], ENT_QUOTES) ?>"
                            data-msg-notfound="<?= htmlspecialchars($L['notfound'], ENT_QUOTES) ?>"
                            data-msg-readerror="<?= htmlspecialchars($L['readerror'], ENT_QUOTES) ?>"
                            data-msg-insecure="<?= htmlspecialchars($L['insecure'], ENT_QUOTES) ?>"
                            data-msg-unsupported="<?= htmlspecialchars($L['unsupported'], ENT_QUOTES) ?>"
                            data-msg-invalid="<?= htmlspecialchars($L['invalid'], ENT_QUOTES) ?>"
                            data-msg-network="<?= htmlspecialchars($L['network'], ENT_QUOTES) ?>"
                            data-msg-error="<?= htmlspecialchars($L['error'], ENT_QUOTES) ?>"
                        ><?= htmlspecialchars($L['start']) ?></button>
                        <button id="qrStop" type="button" class="btn btn-outline-secondary" disabled><?= htmlspecialchars($L['stop']) ?></button>
                    </div>
                </div>
            </div>

            <div class="card glass-admin shadow-sm mb-4">
                <div class="card-body">
                    <h2 class="h5 fw-bold mb-3"><?= htmlspecialchars($L['result_title']) ?></h2>
                    <p id="qrResult" class="text-muted mb-0" role="status" aria-live="polite"><?= htmlspecialchars($L['result_idle']) ?></p>
                    <div id="qrDetails" class="d-none small mt-3">
                        <div class="mb-1"><span class="text-muted"><?= htmlspecialchars($L['student']) ?>:</span> <span id="qrStudent"></span></div>
                        <div class="mb-1"><span class="text-muted"><?= htmlspecialchars($L['event']) ?>:</span> <span id="qrEvent"></span></div>
                        <div><span class="text-muted"><?= htmlspecialchars($L['attendance']) ?>:</span> <span id="qrAttendance"></span></div>
                    </div>
                </div>
            </div>

            <footer class="dashboard-footer text-center py-4 text-body-secondary small">
                &copy; 2026 CampusConnect. <?= htmlspecialchars($L['footer_note']) ?>
            </footer>
        </main>
    </div>
</div>

<script src="../node_modules/jsqr/dist/jsQR.js"></script>
<script src="../assets/js/qr-scanner.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
