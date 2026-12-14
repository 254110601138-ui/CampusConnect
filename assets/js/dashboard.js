
/* ==========================================
   CAMPUSCONNECT - DASHBOARD JAVASCRIPT
========================================== */

const ICON_SUN =
    '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>';

const ICON_MOON =
    '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>';

document.addEventListener("DOMContentLoaded", function () {

    const root = document.documentElement;

    const themeButton = document.getElementById("themeToggle");
    const menuButton = document.getElementById("menuToggle");
    const sidebar = document.querySelector(".sidebar");

    // ========================================
    // 1. AUTOMATIC THEME
    // ========================================

    function getAutomaticTheme() {
        return window.matchMedia("(prefers-color-scheme: dark)").matches
            ? "dark"
            : "light";
    }

    function applyTheme(theme) {

        root.setAttribute("data-bs-theme", theme);

        if (themeButton) {
            themeButton.innerHTML =
                theme === "dark" ? ICON_SUN : ICON_MOON;
        }
    }

    function initializeTheme() {

        const savedTheme = localStorage.getItem("campusconnect-theme");

        applyTheme(savedTheme || getAutomaticTheme());
    }

    if (themeButton) {

        themeButton.addEventListener("click", function () {

            const currentTheme =
                root.getAttribute("data-bs-theme");

            const newTheme =
                currentTheme === "dark" ? "light" : "dark";

            localStorage.setItem("campusconnect-theme", newTheme);

            applyTheme(newTheme);
        });
    }

    // ========================================
    // 2. LIVE DATE AND CLOCK
    // ========================================

    function updateClock() {

        const clock = document.getElementById("liveClock");
        const date = document.getElementById("liveDate");

        const now = new Date();

        if (clock) {
            clock.textContent = now.toLocaleTimeString("en-US", {
                hour: "2-digit",
                minute: "2-digit",
                second: "2-digit"
            });
        }

        if (date) {
            date.textContent = now.toLocaleDateString("en-US", {
                weekday: "long",
                year: "numeric",
                month: "long",
                day: "numeric"
            });
        }
    }

    updateClock();
    setInterval(updateClock, 1000);

    // ========================================
    // 3. MOBILE SIDEBAR
    // ========================================

    if (menuButton && sidebar) {

        menuButton.addEventListener("click", function () {
            sidebar.classList.toggle("sidebar-open");
        });

        document.addEventListener("click", function (event) {

            if (
                window.innerWidth <= 768 &&
                !sidebar.contains(event.target) &&
                !menuButton.contains(event.target)
            ) {
                sidebar.classList.remove("sidebar-open");
            }
        });
    }

    // ========================================
    // 4. DASHBOARD ANIMATIONS
    // ========================================

    const animatedItems = document.querySelectorAll(
        ".stat-card, .glass-panel, .welcome-section"
    );

    animatedItems.forEach(function (item, index) {

        item.style.opacity = "0";
        item.style.transform = "translateY(18px)";
        item.style.transition =
            "opacity 0.6s ease, transform 0.6s ease";

        setTimeout(function () {

            item.style.opacity = "1";
            item.style.transform = "translateY(0)";

        }, 100 + index * 100);
    });

    // ========================================
    // 5. REGISTRATION ANALYTICS CHART
    // ========================================

    const canvas = document.getElementById("registrationChart");

    if (canvas && typeof Chart !== "undefined") {

        let labels = [];
        let values = [];

        try {
            labels = JSON.parse(canvas.dataset.labels || "[]");
            values = JSON.parse(canvas.dataset.values || "[]");
        } catch (error) {
            console.error("Chart data error:", error);
        }

        function getChartColors() {

            const dark =
                root.getAttribute("data-bs-theme") === "dark";

            return {
                text: dark ? "#eee8ff" : "#30264a",
                line: dark ? "#b794ff" : "#7542d6",

                fill: dark
                    ? "rgba(183,148,255,0.18)"
                    : "rgba(117,66,214,0.12)",

                grid: dark
                    ? "rgba(255,255,255,0.08)"
                    : "rgba(45,30,75,0.10)"
            };
        }

        const colors = getChartColors();

        const registrationChart = new Chart(canvas, {

            type: "line",

            data: {
                labels: labels,

                datasets: [{
                    label: "Student Registrations",
                    data: values,

                    borderColor: colors.line,
                    backgroundColor: colors.fill,

                    borderWidth: 3,
                    fill: true,
                    tension: 0.4,

                    pointRadius: 5,
                    pointHoverRadius: 9,

                    pointBackgroundColor: colors.line,
                    pointBorderColor: "#ffffff",
                    pointBorderWidth: 2
                }]
            },

            options: {

                responsive: true,
                maintainAspectRatio: false,

                animation: {
                    duration: 1500,
                    easing: "easeOutQuart"
                },

                interaction: {
                    intersect: false,
                    mode: "index"
                },

                plugins: {

                    legend: {
                        labels: {
                            color: colors.text,
                            usePointStyle: true,
                            padding: 20
                        }
                    },

                    tooltip: {
                        backgroundColor: "#211538",
                        titleColor: "#ffffff",
                        bodyColor: "#eee8ff",
                        padding: 14,
                        cornerRadius: 10
                    }
                },

                scales: {

                    x: {
                        ticks: {
                            color: colors.text
                        },

                        grid: {
                            display: false
                        }
                    },

                    y: {
                        beginAtZero: true,

                        ticks: {
                            precision: 0,
                            color: colors.text
                        },

                        grid: {
                            color: colors.grid
                        }
                    }
                }
            }
        });

        // Update chart colors when theme changes

        const observer = new MutationObserver(function () {

            const newColors = getChartColors();

            registrationChart.data.datasets[0].borderColor =
                newColors.line;

            registrationChart.data.datasets[0].backgroundColor =
                newColors.fill;

            registrationChart.data.datasets[0].pointBackgroundColor =
                newColors.line;

            registrationChart.options.plugins.legend.labels.color =
                newColors.text;

            registrationChart.options.scales.x.ticks.color =
                newColors.text;

            registrationChart.options.scales.y.ticks.color =
                newColors.text;

            registrationChart.options.scales.y.grid.color =
                newColors.grid;

            registrationChart.update();
        });

        observer.observe(root, {
            attributes: true,
            attributeFilter: ["data-bs-theme"]
        });

    } else if (canvas) {

        console.error("Chart.js library was not loaded.");

        let labels = [];
        let values = [];

        try {
            labels = JSON.parse(canvas.dataset.labels || "[]");
            values = JSON.parse(canvas.dataset.values || "[]").map(Number);
        } catch (error) {
            console.error("Chart data error:", error);
        }

        const ctx = canvas.getContext("2d");

        if (!ctx) {
            return;
        }

        function drawFallbackChart() {

            const parent = canvas.parentElement;
            const width = Math.max(320, (parent && parent.clientWidth) || 600);
            const height = 320;
            const ratio = window.devicePixelRatio || 1;

            canvas.width = width * ratio;
            canvas.height = height * ratio;
            canvas.style.width = width + "px";
            canvas.style.height = height + "px";
            ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
            ctx.clearRect(0, 0, width, height);

            const dark = root.getAttribute("data-bs-theme") === "dark";
            const text = dark ? "#eee8ff" : "#30264a";
            const line = dark ? "#b794ff" : "#7542d6";
            const grid = dark
                ? "rgba(255,255,255,0.08)"
                : "rgba(45,30,75,0.10)";

            const left = 48;
            const right = 12;
            const top = 16;
            const bottom = 40;
            const plotW = width - left - right;
            const plotH = height - top - bottom;
            const safeValues = values.filter(Number.isFinite);
            const maxValue = Math.max(1, ...safeValues);

            ctx.font = "12px sans-serif";
            ctx.lineWidth = 1;

            for (let i = 0; i <= 4; i++) {
                const y = top + (plotH * i) / 4;
                ctx.strokeStyle = grid;
                ctx.beginPath();
                ctx.moveTo(left, y);
                ctx.lineTo(left + plotW, y);
                ctx.stroke();

                ctx.fillStyle = text;
                ctx.fillText(
                    String(Math.round((maxValue * (4 - i)) / 4)),
                    6,
                    y + 4
                );
            }

            if (safeValues.length === 0) {
                ctx.fillStyle = text;
                ctx.fillText("No registration data", left, top + plotH / 2);
                return;
            }

            const step =
                safeValues.length > 1 ? plotW / (safeValues.length - 1) : 0;

            const points = safeValues.map(function (value, index) {
                return {
                    x: left + step * index,
                    y: top + plotH - (value / maxValue) * plotH
                };
            });

            ctx.strokeStyle = line;
            ctx.lineWidth = 3;
            ctx.beginPath();
            points.forEach(function (point, index) {
                if (index === 0) {
                    ctx.moveTo(point.x, point.y);
                } else {
                    ctx.lineTo(point.x, point.y);
                }
            });
            ctx.stroke();

            ctx.fillStyle = line;
            points.forEach(function (point) {
                ctx.beginPath();
                ctx.arc(point.x, point.y, 4, 0, Math.PI * 2);
                ctx.fill();
            });

            ctx.fillStyle = text;
            if (labels.length === safeValues.length) {
                labels.forEach(function (label, index) {
                    const x = left + step * index;
                    ctx.fillText(String(label), x - 12, height - 12);
                });
            }
        }

        drawFallbackChart();
        window.addEventListener("resize", drawFallbackChart);

        const fallbackObserver = new MutationObserver(drawFallbackChart);
        fallbackObserver.observe(root, {
            attributes: true,
            attributeFilter: ["data-bs-theme"]
        });
    }

    // ========================================
    // 6. START DASHBOARD
    // ========================================

    initializeTheme();

    console.log("CampusConnect Dashboard Ready!");

});
