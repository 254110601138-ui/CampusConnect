<?php
require_once __DIR__ . "/config/language.php";
require_once __DIR__ . "/config/config.php";
require_once __DIR__ . "/config/csrf.php";
require_once __DIR__ . "/config/event_status.php";

// Lecturer-provided Database class with a safely bound status value.
$db = new Database();

[$upcomingSql, $upcomingParams] = cc_event_filter('upcoming');

$events = $db->sql(
    "SELECT e.*, c.category_name
     FROM events e
     LEFT JOIN categories c ON e.category_id = c.id
     WHERE " . $upcomingSql . "
     ORDER BY TIMESTAMP(e.event_date, e.event_time) ASC
     LIMIT :limit",
    array_merge($upcomingParams, [':limit' => 6])
);

// Card action label (there is no existing translation key for "View Details").
$detailLabel = $lang === 'id'
    ? 'Lihat Detail'
    : ($lang === 'ar' ? 'عرض التفاصيل' : 'View Details');

// Token for the logout POST form in the user dropdown.
$logoutToken = ccsrf_token();
?>

<!DOCTYPE html>
<html lang="<?= htmlspecialchars($lang) ?>"
      dir="<?= $lang === 'ar' ? 'rtl' : 'ltr' ?>">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>CampusConnect | Discover & Connect</title>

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

                    <a href="login.php" class="btn btn-outline-primary btn-sm">
                        <?= t('login') ?>
                    </a>

                    <a href="register.php" class="btn btn-primary btn-sm">
                        <?= t('join') ?>
                    </a>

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
                    <a href="?lang=en" class="nav-link p-0 small fw-semibold <?= $lang === 'en' ? 'text-primary' : '' ?>">English</a>
                    <a href="?lang=id" class="nav-link p-0 small fw-semibold <?= $lang === 'id' ? 'text-primary' : '' ?>">Indonesia</a>
                    <a href="?lang=ar" class="nav-link p-0 small fw-semibold <?= $lang === 'ar' ? 'text-primary' : '' ?>">العربية</a>
                </div>

            </div>

        </div>

    </div>

</header>

<!-- HERO SECTION -->

<section class="hero-bg py-5">

    <div class="container-fluid">

        <div class="row align-items-center g-5">

            <div class="col-lg-7">

                <span class="badge rounded-pill text-bg-primary mb-3">
                    <?= t('tagline') ?>
                </span>

                <h1 class="display-4 fw-bold lh-sm my-4">
                    <?= t('discover') ?><br>
                    <span class="text-info"><?= t('connect') ?></span>
                </h1>

                <p class="fs-5 text-white-50 mb-4">
                    <?= t('description') ?>
                </p>

                <a href="events.php" class="btn btn-grad btn-lg">
                    <?= t('explore') ?><svg class="icon ms-2" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                </a>

            </div>

            <div class="col-lg-5">

                <div class="card glass text-body shadow-lg">

                    <div class="card-body p-4 text-center">

                        <div class="hero-icon-size mb-3 text-primary">
                            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M22 10v6"/><path d="M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>
                        </div>

                        <h2 class="h4 fw-bold">
                            <?= t('hero_card_title') ?>
                        </h2>

                        <p class="small opacity-75 mb-0">
                            <?= t('hero_card_description') ?>
                        </p>

                    </div>

                </div>

            </div>

        </div>

    </div>

</section>

<!-- EVENTS SECTION -->

<section class="section py-5" id="events">

    <div class="container">

        <div class="text-center mb-5">

            <span class="badge rounded-pill text-bg-primary mb-3">
                <?= t('whats_happening') ?>
            </span>

            <h2 class="display-6 fw-bold">
                <?= t('upcoming') ?>
            </h2>

            <p class="text-body-secondary">
                <?= t('description') ?>
            </p>

        </div>

        <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-4">

            <?php if (count($events) > 0): ?>

                <?php foreach ($events as $event): ?>

                    <?php
                    $image = !empty($event['image'])
                        ? $event['image']
                        : 'images/campus-bg.png';
                    ?>

                    <div class="col">

                        <article class="card h-100 glass shadow-sm">

                            <img
                                src="<?= htmlspecialchars($image) ?>"
                                alt="<?= htmlspecialchars($event['title']) ?>"
                                loading="lazy"
                                class="card-img-top object-fit-cover"
                                onerror="this.onerror=null;this.src='images/campus-bg.png';"
                            >

                            <div class="card-body p-4">

                                <span class="badge rounded-pill text-bg-primary mb-3">
                                    <?= htmlspecialchars(
                                        $event['category_name'] ?? t('campus_event')
                                    ) ?>
                                </span>

                                <h3 class="h5 fw-bold mb-3">
                                    <?= htmlspecialchars($event['title']) ?>
                                </h3>

                                <p class="text-body-secondary small">
                                    <?= htmlspecialchars($event['description'] ?? '') ?>
                                </p>

                                <p class="small text-body-secondary mb-2">
                                    <svg class="icon event-meta-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg><?= htmlspecialchars($event['event_date']) ?>
                                </p>

                                <p class="small text-body-secondary mb-2">
                                    <svg class="icon event-meta-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg><?= htmlspecialchars($event['event_time']) ?>
                                </p>

                                <p class="small text-body-secondary mb-3">
                                    <svg class="icon event-meta-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0z"/><circle cx="12" cy="10" r="3"/></svg><?= htmlspecialchars($event['location']) ?>
                                </p>

                                <a href="event.php?id=<?= (int)$event['id'] ?>" class="btn btn-grad btn-sm">
                                    <?= htmlspecialchars($detailLabel) ?><svg class="icon ms-1" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                                </a>

                            </div>

                        </article>

                    </div>

                <?php endforeach; ?>

            <?php else: ?>

                <div class="col-12">

                    <div class="glass rounded p-5 text-center">

                        <h3 class="fw-bold"><?= t('no_events') ?></h3>

                        <p class="text-body-secondary mb-0"><?= t('new_events') ?></p>

                    </div>

                </div>

            <?php endif; ?>

        </div>

    </div>

</section>

<!-- ABOUT SECTION -->

<section class="section py-5 bg-body-tertiary" id="about">

    <div class="container">

        <div class="row justify-content-center">

            <div class="col-lg-8 text-center">

                <h2 class="fw-bold mb-4">
                    <?= t('about_title') ?>
                </h2>

                <p class="text-body-secondary lh-lg mb-0">
                    <?= t('about_description') ?>
                </p>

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

<!-- JAVASCRIPT -->

<script>

const ICON_SUN =
    '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>';

const ICON_MOON =
    '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>';

document.addEventListener("DOMContentLoaded", function () {

    const themeButton = document.getElementById("themeToggle");

    // Read saved theme
    let savedTheme = localStorage.getItem("campusconnect-theme");

    // Use system preference if no saved theme
    if (!savedTheme) {
        savedTheme = window.matchMedia("(prefers-color-scheme: dark)").matches
            ? "dark"
            : "light";
    }

    // Apply theme
    function applyTheme(theme) {

        document.documentElement.setAttribute("data-bs-theme", theme);
        themeButton.innerHTML = theme === "dark" ? ICON_SUN : ICON_MOON;

    }

    applyTheme(savedTheme);

    // Switch theme when clicked
    themeButton.addEventListener("click", function () {

        const currentTheme = document.documentElement.getAttribute("data-bs-theme");

        const newTheme = currentTheme === "dark" ? "light" : "dark";

        applyTheme(newTheme);

        localStorage.setItem("campusconnect-theme", newTheme);

    });

});

</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
