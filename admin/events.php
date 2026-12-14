<?php
require_once __DIR__ . '/../config/session.php';

require_once "../config/config.php";
require_once "../config/language.php";
require_once "../config/csrf.php";
require_once __DIR__ . '/../config/event_status.php';

// Lecturer-provided Database class with safe bound values.
$db = new Database();

$adminName = $_SESSION['full_name'] ?? 'Admin';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// CSRF error messages (there is no existing translation key for this).
$csrfErrors = [
    'en' => 'Your session has expired. Please try again.',
    'id' => 'Sesi Anda telah berakhir. Silakan coba lagi.',
    'ar' => 'انتهت جلستك. يرجى المحاولة مرة أخرى.',
];

$message = "";
$error = "";
$csrfError = "";
$csrfToken = ccsrf_token();

// Validate before any database write, file upload, or file deletion.
// Admin authentication has already been checked above.
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!ccsrf_validate($_POST['csrf_token'] ?? '')) {
        $csrfError = $csrfErrors[$lang] ?? $csrfErrors['en'];
    }
}

$uploadDir = "../uploads/events/";

if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

// Image Upload Function
function uploadEventImage($file, $uploadDir) {

    if (!isset($file) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new Exception("Image upload failed.");
    }

    if ($file['size'] > 5 * 1024 * 1024) {
        throw new Exception("Image must not exceed 5 MB.");
    }

    $allowedTypes = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ];

    $mimeType = mime_content_type($file['tmp_name']);

    if (!isset($allowedTypes[$mimeType])) {
        throw new Exception("Only JPG, PNG and WEBP images are allowed.");
    }

    $fileName = bin2hex(random_bytes(16)) . "." . $allowedTypes[$mimeType];

    if (!move_uploaded_file($file['tmp_name'], $uploadDir . $fileName)) {
        throw new Exception("Could not save the uploaded image.");
    }

    return "uploads/events/" . $fileName;
}

// Add Event
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['add_event']) && $csrfError === "") {

    $imagePath = null;

    try {

        $title = trim($_POST['title'] ?? "");
        $description = trim($_POST['description'] ?? "");
        $eventDate = $_POST['event_date'] ?? "";
        $eventTime = $_POST['event_time'] ?? "";
        $endTime = $_POST['end_time'] ?? "";
        $location = trim($_POST['location'] ?? "");
        $capacity = (int)($_POST['capacity'] ?? 100);
        $categoryId = (int)($_POST['category_id'] ?? 0);

        if (
            $title === "" || $eventDate === "" ||
            $eventTime === "" || $location === "" ||
            $categoryId < 1 || $capacity < 1
        ) {
            throw new Exception("Please fill in all required fields.");
        }

        if ($endTime === "") {
            throw new Exception(t('schedule_required'));
        }

        $tz = new DateTimeZone('Asia/Jakarta');

        try {
            $startDt = new DateTimeImmutable($eventDate . ' ' . $eventTime, $tz);
            $endDt = new DateTimeImmutable($eventDate . ' ' . $endTime, $tz);
        } catch (Throwable $e) {
            throw new Exception(t('schedule_required'));
        }

        if ($endDt <= $startDt) {
            throw new Exception(t('schedule_required'));
        }

        $imagePath = uploadEventImage(
            $_FILES['event_image'] ?? null,
            $uploadDir
        );

        $db->insert('events', [
            'title'       => $title,
            'description' => $description,
            'event_date'  => $eventDate,
            'event_time'  => $eventTime,
            'end_time'    => $endTime,
            'location'    => $location,
            'capacity'    => $capacity,
            'status'      => 'upcoming',
            'category_id' => $categoryId,
            'created_by'  => $_SESSION['user_id'],
            'image'       => $imagePath
        ]);

        $message = "Event added successfully!";
        $csrfToken = ccsrf_rotate();

    } catch (Exception $e) {

        if ($imagePath !== null && is_file("../" . $imagePath)) {
            unlink("../" . $imagePath);
        }

        $error = $e->getMessage();
    }
}

// Edit Event
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['edit_event']) && $csrfError === "") {

    $newImagePath = null;

    try {

        $eventId = (int)($_POST['event_id'] ?? 0);
        $title = trim($_POST['title'] ?? "");
        $description = trim($_POST['description'] ?? "");
        $eventDate = $_POST['event_date'] ?? "";
        $eventTime = $_POST['event_time'] ?? "";
        $endTime = $_POST['end_time'] ?? "";
        $location = trim($_POST['location'] ?? "");
        $capacity = (int)($_POST['capacity'] ?? 100);
        $categoryId = (int)($_POST['category_id'] ?? 0);
        $status = (string)($_POST['status'] ?? 'upcoming');

        if (
            $eventId < 1 || $title === "" ||
            $eventDate === "" || $eventTime === "" ||
            $location === "" || $categoryId < 1 ||
            $capacity < 1
        ) {
            throw new Exception("Please fill in all required fields.");
        }

        if (!in_array($status, ['upcoming', 'completed', 'cancelled'], true)) {
            throw new Exception("Invalid event status.");
        }

        if ($endTime !== "") {
            $tz = new DateTimeZone('Asia/Jakarta');

            try {
                $startDt = new DateTimeImmutable($eventDate . ' ' . $eventTime, $tz);
                $endDt = new DateTimeImmutable($eventDate . ' ' . $endTime, $tz);
            } catch (Throwable $e) {
                throw new Exception(t('schedule_required'));
            }

            if ($endDt <= $startDt) {
                throw new Exception(t('schedule_required'));
            }
        }

        $oldEvent = $db->get('events', ['id' => $eventId]);

        if (!$oldEvent) {
            throw new Exception("Event not found.");
        }

        $newImagePath = uploadEventImage(
            $_FILES['event_image'] ?? null,
            $uploadDir
        );

        $setvals = [
            'title'       => $title,
            'description' => $description,
            'event_date'  => $eventDate,
            'event_time'  => $eventTime,
            'end_time'    => ($endTime === "" ? null : $endTime),
            'location'    => $location,
            'capacity'    => $capacity,
            'category_id' => $categoryId,
            'status'      => $status
        ];

        if ($newImagePath !== null) {
            $setvals['image'] = $newImagePath;
        }

        $db->save('events', $setvals, ['id' => $eventId]);

        if ($newImagePath !== null && !empty($oldEvent['image'])) {

            $oldImage = "../" . $oldEvent['image'];

            if (is_file($oldImage)) {
                unlink($oldImage);
            }
        }

        $message = "Event updated successfully!";
        $csrfToken = ccsrf_rotate();

    } catch (Exception $e) {

        if ($newImagePath !== null && is_file("../" . $newImagePath)) {
            unlink("../" . $newImagePath);
        }

        $error = $e->getMessage();
    }
}

// Delete Event
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['delete_event']) && $csrfError === "") {

    $eventId = (int)($_POST['event_id'] ?? 0);

    try {

        $event = $db->get('events', ['id' => $eventId]);

        if ($event) {

            $db->del('events', ['id' => $eventId]);

            if (!empty($event['image'])) {

                $imageFile = "../" . $event['image'];

                if (is_file($imageFile)) {
                    unlink($imageFile);
                }
            }

            $message = "Event deleted successfully!";
            $csrfToken = ccsrf_rotate();
        }

    } catch (RuntimeException $e) {

        $error = "Cannot delete this event. It may have registrations.";
    }
}

// Load Event for Editing
$editEvent = null;

if (isset($_GET['edit'])) {

    $editId = (int)$_GET['edit'];

    $editEvent = $db->get('events', ['id' => $editId]);
}

// Get Categories (hard-coded ORDER BY, no user input)
$categories = $db->sql("SELECT * FROM categories ORDER BY category_name");


// Search
$search = trim($_GET['search'] ?? '');

$whereSql = "";
$searchParams = [];

if ($search !== '') {
    // Distinct placeholders so the Database class can match each value exactly.
    $whereSql = "
        WHERE e.title LIKE :search0
           OR e.description LIKE :search1
           OR e.location LIKE :search2
           OR c.category_name LIKE :search3
           OR e.event_date LIKE :search4
    ";
    $like = '%' . $search . '%';
    $searchParams = [
        ':search0' => $like,
        ':search1' => $like,
        ':search2' => $like,
        ':search3' => $like,
        ':search4' => $like
    ];
}

// Pagination
$eventsPerPage = 6;

$currentPage = isset($_GET['page'])
    ? max(1, (int)$_GET['page'])
    : 1;

$countRows = $db->sql(
    "SELECT COUNT(*) AS total
     FROM events e
     LEFT JOIN categories c ON e.category_id = c.id
     " . $whereSql,
    $searchParams
);
$totalEvents = (int)$countRows[0]['total'];

$totalPages = max(
    1,
    (int)ceil($totalEvents / $eventsPerPage)
);

$currentPage = min($currentPage, $totalPages);

$offset = ($currentPage - 1) * $eventsPerPage;


// Get Events for Current Page
$params = $searchParams;
$params[':limit'] = (int)$eventsPerPage;
$params[':offset'] = (int)$offset;

$events = $db->sql(
    "SELECT e.*, c.category_name
     FROM events e
     LEFT JOIN categories c ON e.category_id = c.id
     " . $whereSql . "
     ORDER BY e.event_date DESC
     LIMIT :limit OFFSET :offset",
    $params
);

// Keep the current filters when switching language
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

<title>Manage Events - CampusConnect</title>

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

                        <a href="events.php" class="nav-link active text-bg-primary d-flex align-items-center gap-2 rounded-3 mb-1">
                            <span class="accent-icon d-inline-flex"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg></span>
                            <?= t('manage_events') ?>
                        </a>

                        <a href="registrations.php" class="nav-link d-flex align-items-center gap-2 rounded-3 mb-1">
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
                                   value="<?= htmlspecialchars($csrfToken) ?>">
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
                        value="<?= htmlspecialchars($search) ?>"
                    >
                    <input type="hidden" name="lang" value="<?= htmlspecialchars($lang) ?>">
                    <button class="btn btn-grad" type="submit" aria-label="<?= t('search') ?>">
                        <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                    </button>
                </form>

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
                        <?= t('event_management') ?>
                    </p>

                    <h1 class="h3 fw-bold mb-1"><?= t('manage_events') ?></h1>

                    <p class="text-muted mb-0">
                        <?= t('manage_events_desc') ?>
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


    <?php if ($message): ?>

        <div class="alert alert-success" role="alert">
            <?= htmlspecialchars($message) ?>
        </div>

    <?php endif; ?>


    <?php if ($error): ?>

        <div class="alert alert-danger" role="alert">
            <?= htmlspecialchars($error) ?>
        </div>

    <?php endif; ?>


    <?php if ($csrfError): ?>

        <div class="alert alert-warning" role="alert">
            <?= htmlspecialchars($csrfError) ?>
        </div>

    <?php endif; ?>


    <?php if ($search !== ''): ?>

        <div class="alert alert-info d-flex flex-wrap justify-content-between align-items-center gap-2" role="status">
            <span class="d-flex align-items-center gap-2">
                <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
                <?= t('search_results') ?> <strong><?= htmlspecialchars($search) ?></strong>
            </span>
            <a href="events.php" class="alert-link"><?= t('clear_search') ?></a>
        </div>

    <?php endif; ?>


    <!-- Add / Edit Event -->

    <div class="card glass-admin shadow-sm mb-4">

        <div class="card-body">

            <h2 class="h5 card-title mb-4">
                <?= $editEvent ? t('edit_event') : t('add_new_event') ?>
            </h2>

            <form method="POST" enctype="multipart/form-data">

                <input type="hidden" name="csrf_token"
                       value="<?= htmlspecialchars($csrfToken) ?>">

                <?php if ($editEvent): ?>

                    <input type="hidden" name="event_id"
                           value="<?= (int)$editEvent['id'] ?>">

                <?php endif; ?>


                <div class="row g-3">

                    <div class="col-md-6">

                        <label for="eventTitle" class="form-label"><?= t('event_title') ?> *</label>

                        <input type="text"
                            class="form-control"
                            id="eventTitle"
                            name="title"
                            required
                            value="<?= htmlspecialchars($editEvent['title'] ?? '') ?>">

                    </div>


                    <div class="col-md-6">

                        <label for="categoryId" class="form-label"><?= t('category') ?> *</label>

                        <select class="form-select" id="categoryId" name="category_id" required>

                            <option value=""><?= t('select_category') ?></option>

                            <?php foreach ($categories as $category): ?>

                                <option value="<?= (int)$category['id'] ?>"
                                    <?= isset($editEvent['category_id']) &&
                                        $editEvent['category_id'] == $category['id']
                                        ? 'selected' : '' ?>>

                                    <?= htmlspecialchars($category['category_name']) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <div class="col-md-6">

                        <label for="eventStatus" class="form-label"><?= t('status') ?></label>

                        <select class="form-select" id="eventStatus" name="status">
                            <option value="upcoming" <?= ($editEvent['status'] ?? 'upcoming') === 'upcoming' ? 'selected' : '' ?>>
                                <?= t('status_upcoming') ?>
                            </option>
                            <option value="completed" <?= ($editEvent['status'] ?? '') === 'completed' ? 'selected' : '' ?>>
                                <?= t('status_completed') ?>
                            </option>
                            <option value="cancelled" <?= ($editEvent['status'] ?? '') === 'cancelled' ? 'selected' : '' ?>>
                                <?= t('status_cancelled') ?>
                            </option>
                        </select>

                    </div>


                    <div class="col-md-6">

                        <label for="eventDate" class="form-label"><?= t('event_date') ?> *</label>

                        <input type="date"
                            class="form-control"
                            id="eventDate"
                            name="event_date"
                            required
                            value="<?= htmlspecialchars($editEvent['event_date'] ?? '') ?>">

                    </div>


                    <div class="col-md-6">

                        <label for="eventTime" class="form-label"><?= t('event_time') ?> *</label>

                        <input type="time"
                            class="form-control"
                            id="eventTime"
                            name="event_time"
                            required
                            value="<?= htmlspecialchars(substr($editEvent['event_time'] ?? '', 0, 5)) ?>">

                    </div>


                    <div class="col-md-6">

                        <label for="eventEndTime" class="form-label"><?= t('end_time') ?> *</label>

                        <input type="time"
                            class="form-control"
                            id="eventEndTime"
                            name="end_time"
                            required
                            value="<?= htmlspecialchars(substr($editEvent['end_time'] ?? '', 0, 5)) ?>">

                        <?php if ($editEvent && empty($editEvent['end_time'])): ?>
                            <div class="small text-warning mt-1"><?= t('status_schedule_incomplete') ?></div>
                        <?php endif; ?>

                    </div>


                    <div class="col-md-6">

                        <label for="eventLocation" class="form-label"><?= t('location') ?> *</label>

                        <input type="text"
                            class="form-control"
                            id="eventLocation"
                            name="location"
                            required
                            value="<?= htmlspecialchars($editEvent['location'] ?? '') ?>">

                    </div>


                    <div class="col-md-6">

                        <label for="eventCapacity" class="form-label"><?= t('capacity') ?></label>

                        <input type="number"
                            class="form-control"
                            id="eventCapacity"
                            name="capacity"
                            min="1"
                            value="<?= htmlspecialchars((string)($editEvent['capacity'] ?? 100)) ?>">

                    </div>


                    <div class="col-12">

                        <label for="eventDescription" class="form-label"><?= t('form_description') ?></label>

                        <textarea class="form-control"
                                  id="eventDescription"
                                  name="description"
                                  rows="3"><?= htmlspecialchars($editEvent['description'] ?? '') ?></textarea>

                    </div>


                    <div class="col-12">

                        <label for="eventImage" class="form-label"><?= t('event_image') ?></label>

                        <?php if ($editEvent && !empty($editEvent['image'])): ?>

                            <p class="small text-body-secondary mb-1">Current Image:</p>

                            <div class="mb-3">
                                <img class="img-fluid rounded object-fit-cover"
                                     style="max-width: 220px; max-height: 150px;"
                                     src="../<?= htmlspecialchars($editEvent['image']) ?>"
                                     alt="Current Event Image">
                            </div>

                        <?php endif; ?>


                        <input type="file"
                            class="form-control"
                            name="event_image"
                            id="eventImage"
                            accept="image/jpeg,image/png,image/webp">

                        <div class="form-text">
                            <?= $editEvent ? t('leave_empty') : t('choose_image') ?>
                        </div>

                        <img id="imagePreview"
                             class="img-fluid rounded object-fit-contain mt-3"
                             style="display: none; max-width: 300px; max-height: 200px;"
                             alt="Image Preview">

                    </div>


                    <div class="col-12 d-flex flex-wrap gap-2">

                        <?php if ($editEvent): ?>

                            <button type="submit" name="edit_event" class="btn btn-primary">
                                <?= t('save_changes') ?>
                            </button>

                            <a href="events.php" class="btn btn-outline-secondary">
                                <?= t('cancel_edit') ?>
                            </a>

                        <?php else: ?>

                            <button type="submit" name="add_event" class="btn btn-primary">
                                <?= t('add_event') ?>
                            </button>

                        <?php endif; ?>

                    </div>

                </div>

            </form>

        </div>

    </div>


    <!-- All Events -->

    <div class="card glass-admin shadow-sm">

        <div class="card-body">

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">

                <h2 class="h5 card-title mb-0"><?= t('all_events_small') ?></h2>

                <p class="small text-body-secondary mb-0">
                    <?= sprintf(t('showing_events'), count($events), $totalEvents) ?>
                </p>

            </div>


            <div class="table-responsive">

                <table class="table table-hover align-middle">

                    <thead>

                        <tr>
                            <th scope="col"><?= t('image') ?></th>
                            <th scope="col"><?= t('title') ?></th>
                            <th scope="col"><?= t('category') ?></th>
                            <th scope="col"><?= t('date_time') ?></th>
                            <th scope="col"><?= t('location') ?></th>
                            <th scope="col"><?= t('capacity') ?></th>
                            <th scope="col"><?= t('actions') ?></th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if (count($events) > 0): ?>
                            <?php foreach ($events as $event): ?>

                            <tr>

                                <td>

                                    <?php if (!empty($event['image']) && is_file("../" . $event['image'])): ?>

                                        <img class="img-fluid rounded object-fit-cover"
                                             style="width: 72px; height: 54px;"
                                             src="../<?= htmlspecialchars($event['image']) ?>"
                                             alt="Event Image">

                                    <?php else: ?>

                                        <img class="img-fluid rounded object-fit-cover"
                                             style="width: 72px; height: 54px;"
                                             src="../images/campus-bg.png"
                                             alt="Default Event Image">

                                    <?php endif; ?>

                                </td>

                                <td class="fw-semibold">
                                    <?= htmlspecialchars($event['title']) ?>
                                </td>

                                <td>
                                    <span class="badge text-bg-secondary">
                                        <?= htmlspecialchars($event['category_name'] ?? 'Uncategorized') ?>
                                    </span>
                                </td>

                                <td>
                                    <?= htmlspecialchars($event['event_date']) ?>
                                    <br>
                                    <span class="small text-body-secondary">
                                        <?= htmlspecialchars($event['event_time']) ?>
                                        &ndash; <?= htmlspecialchars($event['end_time'] ?? '') ?>
                                    </span>
                                    <?php if (cc_event_classify($event) === 'schedule_incomplete'): ?>
                                        <br>
                                        <span class="badge text-bg-warning small">
                                            <?= t('status_schedule_incomplete') ?>
                                        </span>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($event['location']) ?>
                                </td>

                                <td>
                                    <?= (int)$event['capacity'] ?>
                                </td>

                                <td>

                                    <div class="d-flex flex-wrap gap-2">

                                        <a class="btn btn-warning btn-sm"
                                           href="events.php?edit=<?= (int)$event['id'] ?>&page=<?= $currentPage ?><?= $searchParam ?>&lang=<?= htmlspecialchars($lang) ?>">
                                            <?= t('edit') ?>
                                        </a>

                                        <form method="POST"
                                              onsubmit="return confirm('Delete this event?');">

                                            <input type="hidden" name="csrf_token"
                                                   value="<?= htmlspecialchars($csrfToken) ?>">

                                            <input type="hidden"
                                                   name="event_id"
                                                   value="<?= (int)$event['id'] ?>">

                                            <button type="submit"
                                                    name="delete_event"
                                                    class="btn btn-danger btn-sm">
                                                <?= t('delete') ?>
                                            </button>

                                        </form>

                                    </div>

                                </td>

                            </tr>

                            <?php endforeach; ?>
                        <?php else: ?>

                            <tr>
                                <td colspan="7" class="text-center text-body-secondary py-5">
                                    <?= t('no_events_found') ?>
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>


            <!-- Pagination Navigation -->

            <?php if ($totalPages > 1): ?>

                <nav aria-label="Events pagination">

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

        </main>

    </div>

</div>

<!-- BOOTSTRAP JS BUNDLE (enables collapse) -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js"></script>


<script>

// Image Preview
const imageInput = document.getElementById("eventImage");
const preview = document.getElementById("imagePreview");

imageInput.addEventListener("change", function () {

    const file = this.files[0];

    if (!file) {
        preview.style.display = "none";
        return;
    }

    if (file.size > 5 * 1024 * 1024) {

        alert("Image must not exceed 5 MB.");

        this.value = "";
        preview.style.display = "none";

        return;
    }

    const allowedTypes = [
        "image/jpeg",
        "image/png",
        "image/webp"
    ];

    if (!allowedTypes.includes(file.type)) {

        alert("Please select a JPG, PNG or WEBP image.");

        this.value = "";
        preview.style.display = "none";

        return;
    }

    preview.src = URL.createObjectURL(file);
    preview.style.display = "block";

});

</script>

</body>
</html>
