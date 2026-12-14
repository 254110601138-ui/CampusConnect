<?php
require_once __DIR__ . '/config/session.php';
require_once __DIR__ . '/config/language.php';
require_once __DIR__ . '/config/csrf.php';

// Token for the logout POST form in the user dropdown.
$logoutToken = ccsrf_token();
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($lang) ?>"
      dir="<?= $lang === 'ar' ? 'rtl' : 'ltr' ?>">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= t('about') ?> - CampusConnect</title>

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
                    <a href="about.php" class="nav-link active"><?= t('about') ?></a>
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
                            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M20 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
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
