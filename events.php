<?php
require_once __DIR__ . '/config/session.php';

require_once __DIR__ . "/config/language.php";
require_once __DIR__ . "/config/config.php";
require_once __DIR__ . "/config/csrf.php";
require_once __DIR__ . "/config/event_status.php";

// Page-specific labels (config/language.php is not modified in this phase).
$labels = [
    'en' => [
        'title' => 'All Events', 'intro' => 'Browse every campus event — upcoming, completed and cancelled.',
        'all' => 'All', 'all_categories' => 'All Categories',
        'upcoming' => 'Upcoming', 'in_progress' => 'In Progress', 'completed' => 'Completed',
        'cancelled' => 'Cancelled', 'schedule_incomplete' => 'Schedule Incomplete',
        'status' => 'Status',
        'search' => 'Search', 'clear' => 'Clear Filters',
        'no_match' => 'No events match your search or filters.',
        'no_events' => 'No events are available yet.',
        'view' => 'View Details', 'found' => 'events found'
    ],
    'id' => [
        'title' => 'Semua Acara', 'intro' => 'Jelajahi semua acara kampus — mendatang, selesai, dan dibatalkan.',
        'all' => 'Semua', 'all_categories' => 'Semua Kategori',
        'upcoming' => 'Mendatang', 'in_progress' => 'Sedang Berlangsung', 'completed' => 'Selesai',
        'cancelled' => 'Dibatalkan', 'schedule_incomplete' => 'Jadwal Belum Lengkap',
        'status' => 'Status',
        'search' => 'Cari', 'clear' => 'Hapus Filter',
        'no_match' => 'Tidak ada acara yang cocok dengan pencarian atau filter Anda.',
        'no_events' => 'Belum ada acara yang tersedia.',
        'view' => 'Lihat Detail', 'found' => 'acara ditemukan'
    ],
    'ar' => [
        'title' => 'جميع الفعاليات', 'intro' => 'تصفح جميع فعاليات الجامعة — القادمة والمنتهية والملغاة.',
        'all' => 'الكل', 'all_categories' => 'جميع الفئات',
        'upcoming' => 'قادمة', 'in_progress' => 'قيد التنفيذ', 'completed' => 'منتهية',
        'cancelled' => 'ملغاة', 'schedule_incomplete' => 'الجدول غير مكتمل',
        'status' => 'الحالة',
        'search' => 'بحث', 'clear' => 'مسح المرشحات',
        'no_match' => 'لا توجد فعاليات تطابق بحثك أو مرشحاتك.',
        'no_events' => 'لا توجد فعاليات متاحة بعد.',
        'view' => 'عرض التفاصيل', 'found' => 'فعالية موجودة'
    ],
];
$L = $labels[$lang] ?? $labels['en'];

// Token for the logout POST form in the user dropdown.
$logoutToken = ccsrf_token();

$db = new Database();

// Categories for the filter (read-only).
try {
    $categories = $db->show('categories');
} catch (RuntimeException $e) {
    $categories = [];
}

// Strictly validated filters.
$search = trim($_GET['search'] ?? '');
$status = $_GET['status'] ?? '';
if (!in_array($status, ['upcoming', 'in_progress', 'completed', 'cancelled', 'schedule_incomplete'], true)) {
    $status = '';
}
$categoryId = (int)($_GET['category'] ?? 0);
$validCategoryIds = array_column($categories, 'id');
if ($categoryId > 0 && !in_array($categoryId, $validCategoryIds, true)) {
    $categoryId = 0;
}

$conditions = [];
$params = [];

if ($search !== '') {
    // Distinct placeholders so the class can match each bound value exactly.
    $conditions[] = '(e.title LIKE :q0 OR e.location LIKE :q1)';
    $like = '%' . $search . '%';
    $params[':q0'] = $like;
    $params[':q1'] = $like;
}

if ($status !== '') {
    [$statusSql, $statusParams] = cc_event_filter($status);
    if ($statusSql !== '') {
        $conditions[] = $statusSql;
        $params = array_merge($params, $statusParams);
    }
}

if ($categoryId > 0) {
    $conditions[] = 'e.category_id = :cat';
    $params[':cat'] = $categoryId;
}

$whereSql = '';
if (!empty($conditions)) {
    $whereSql = ' WHERE ' . implode(' AND ', $conditions);
}

try {
    $events = $db->sql(
        "SELECT e.*, c.category_name
         FROM events e
         LEFT JOIN categories c ON e.category_id = c.id
         " . $whereSql . "
         ORDER BY e.event_date ASC",
        $params
    );
} catch (RuntimeException $e) {
    $events = [];
}

// Status badge colour and translated label.
function ccStatusBadge($value, $lang)
{
    $class = cc_event_badge_class($value);
    $text = t(cc_event_label_key($value));
    return '<span class="badge rounded-pill text-bg-' . htmlspecialchars($class) . '">'
        . htmlspecialchars($text) . '</span>';
}

// Keep filters when switching language.
$queryParams = $_GET;
unset($queryParams['lang']);
$baseQuery = http_build_query($queryParams);
$langPrefix = $baseQuery !== '' ? '?' . $baseQuery . '&lang=' : '?lang=';
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($lang) ?>"
      dir="<?= $lang === 'ar' ? 'rtl' : 'ltr' ?>">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title><?= htmlspecialchars($L['title']) ?> - CampusConnect</title>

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
                    <a href="events.php" class="nav-link active"><?= t('events') ?></a>
                </li>
                <li class="nav-item">
                    <a href="about.php" class="nav-link"><?= t('about') ?></a>
                </li>
            </ul>

            <div class="d-flex align-items-center gap-2 flex-wrap">

                <?php if (isset($_SESSION['user_id'])): ?>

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
                            <?php if (($_SESSION['role'] ?? '') === 'admin'): ?>
                                <li><a class="dropdown-item" href="admin/dashboard.php"><?= t('dashboard') ?></a></li>
                            <?php elseif (($_SESSION['role'] ?? '') === 'student'): ?>
                                <li><a class="dropdown-item" href="student/dashboard.php"><?= t('dashboard') ?></a></li>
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
                    <a href="<?= $langPrefix ?>en" class="nav-link p-0 small fw-semibold <?= $lang === 'en' ? 'text-primary' : '' ?>">English</a>
                    <a href="<?= $langPrefix ?>id" class="nav-link p-0 small fw-semibold <?= $lang === 'id' ? 'text-primary' : '' ?>">Indonesia</a>
                    <a href="<?= $langPrefix ?>ar" class="nav-link p-0 small fw-semibold <?= $lang === 'ar' ? 'text-primary' : '' ?>">العربية</a>
                </div>

            </div>

        </div>

    </div>

</header>

<!-- HEADING -->

<section class="hero-bg py-5">

    <div class="container-fluid">

        <span class="badge rounded-pill mb-3"><?= t('events') ?></span>

        <h1 class="display-6 fw-bold mb-3"><?= htmlspecialchars($L['title']) ?></h1>

        <p class="text-white-50 mb-0"><?= htmlspecialchars($L['intro']) ?></p>

    </div>

</section>

<!-- SEARCH + FILTERS -->

<section class="section py-4">

    <div class="container">

        <form method="GET" action="events.php" class="card glass shadow-sm mb-4">

            <div class="card-body p-3 p-md-4">

                <div class="row g-3 align-items-end">

                    <div class="col-md-5">
                        <label for="eventSearch" class="form-label small fw-semibold"><?= htmlspecialchars($L['search']) ?></label>
                        <input
                            type="search"
                            class="form-control"
                            id="eventSearch"
                            name="search"
                            placeholder="<?= t('search_anything') ?>"
                            value="<?= htmlspecialchars($search) ?>"
                        >
                    </div>

                    <div class="col-md-3">
                        <label for="categoryFilter" class="form-label small fw-semibold"><?= t('category') ?></label>
                        <select class="form-select" id="categoryFilter" name="category">
                            <option value="0"><?= htmlspecialchars($L['all_categories']) ?></option>
                            <?php foreach ($categories as $category): ?>
                                <option value="<?= (int)$category['id'] ?>"
                                    <?= $categoryId === (int)$category['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($category['category_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-2">
                        <label for="statusFilter" class="form-label small fw-semibold"><?= htmlspecialchars($L['status']) ?></label>
                        <select class="form-select" id="statusFilter" name="status">
                            <option value="" <?= $status === '' ? 'selected' : '' ?>><?= htmlspecialchars($L['all']) ?></option>
                            <option value="upcoming" <?= $status === 'upcoming' ? 'selected' : '' ?>><?= htmlspecialchars($L['upcoming']) ?></option>
                            <option value="in_progress" <?= $status === 'in_progress' ? 'selected' : '' ?>><?= htmlspecialchars($L['in_progress']) ?></option>
                            <option value="completed" <?= $status === 'completed' ? 'selected' : '' ?>><?= htmlspecialchars($L['completed']) ?></option>
                            <option value="cancelled" <?= $status === 'cancelled' ? 'selected' : '' ?>><?= htmlspecialchars($L['cancelled']) ?></option>
                            <option value="schedule_incomplete" <?= $status === 'schedule_incomplete' ? 'selected' : '' ?>><?= htmlspecialchars($L['schedule_incomplete']) ?></option>
                        </select>
                    </div>

                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-grad w-100">
                            <?= htmlspecialchars($L['search']) ?>
                        </button>
                        <a href="events.php" class="btn btn-outline-secondary" title="<?= htmlspecialchars($L['clear']) ?>">
                            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6"/><path d="M10 11v5M14 11v5"/></svg>
                        </a>
                    </div>

                </div>

                <input type="hidden" name="lang" value="<?= htmlspecialchars($lang) ?>">

            </div>

        </form>

        <?php if (count($events) > 0): ?>

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h2 class="h5 fw-bold mb-0"><?= t('events') ?></h2>
                <span class="small text-body-secondary">
                    <?= count($events) ?> <?= htmlspecialchars($L['found']) ?>
                </span>
            </div>

            <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-4">

                <?php foreach ($events as $event): ?>

                    <?php
                    $image = !empty($event['image'])
                        ? $event['image']
                        : 'images/campus-bg.png';
                    $statusValue = cc_event_classify($event);
                    ?>

                    <div class="col">
                        <article class="card h-100 glass shadow-sm">

                            <img
                                src="<?= htmlspecialchars($image) ?>"
                                alt="<?= htmlspecialchars($event['title']) ?>"
                                class="card-img-top object-fit-cover"
                                style="height: 200px;"
                                loading="lazy"
                                onerror="this.onerror=null;this.src='images/campus-bg.png';"
                            >

                            <div class="card-body p-4">

                                <div class="d-flex flex-wrap gap-2 mb-3">
                                    <span class="badge rounded-pill text-bg-primary">
                                        <?= htmlspecialchars($event['category_name'] ?? t('campus_event')) ?>
                                    </span>
                                    <?= ccStatusBadge($statusValue, $lang) ?>
                                </div>

                                <h3 class="h5 fw-bold mb-3">
                                    <?= htmlspecialchars($event['title']) ?>
                                </h3>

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

                                <a href="event.php?id=<?= (int)$event['id'] ?>" class="btn btn-grad btn-sm">
                                    <?= htmlspecialchars($L['view']) ?>
                                    <svg class="icon ms-1" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                                </a>

                            </div>

                        </article>
                    </div>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <div class="glass rounded p-5 text-center">
                <h3 class="h5 fw-bold mb-3"><?= t('no_events') ?></h3>
                <p class="text-body-secondary mb-0">
                    <?= htmlspecialchars($search !== '' || $status !== '' || $categoryId > 0 ? $L['no_match'] : $L['no_events']) ?>
                </p>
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

