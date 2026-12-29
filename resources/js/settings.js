// Shared site settings behaviour (student settings.php + admin
// settings.php; every change applies live, nothing is submitted):
//   1. Site theme: Light / Dark / System (follows the OS colour
//      scheme, e.g. Windows light/dark mode, live when "System").
//   2. Reduce motion (student page only): kills transitions/
//      animations via html[data-motion="reduce"] (defaults to the
//      OS preference).
//   3. Seasonal theme: Off / Automatic / Manual. Automatic switches
//      a theme on for its holiday window (Christmas: Dec 20-27);
//      Manual keeps the chosen theme on all year. The resolved
//      theme lands on <html> as data-seasonal.
// Preferences persist per site in localStorage
// ("bct-settings-student-v1" / "bct-settings-admin-v1" via the script
// tag's data-settings-site), so the two sites stay independent; a
// site with no key yet seeds from the legacy shared key. The <head>
// init script (settings_panel.php) applies the same values before
// first paint; this file keeps them in sync after.
(function () {
    var currentScript = document.currentScript;
    var scriptSite = currentScript && currentScript.dataset ? currentScript.dataset.settingsSite : null;
    var SITE = (scriptSite === "admin" || scriptSite === "student")
        ? scriptSite
        : (window.location.pathname.split("/").indexOf("admin") !== -1 ? "admin" : "student");
    var STORAGE_KEY = "bct-settings-" + SITE + "-v1";
    var LEGACY_STORAGE_KEY = "bct-settings-v1";
    var THEMES = ["light", "dark", "system"];
    var SEASONAL_MODES = ["off", "auto", "manual"];
    var SEASONAL_THEMES = ["christmas"];

    var root = document.documentElement;
    var schemeQuery = window.matchMedia("(prefers-color-scheme: dark)");
    var motionQuery = window.matchMedia("(prefers-reduced-motion: reduce)");

    var hasStoredMotion = false;
    var prefs = {
        theme: "system",
        reduceMotion: motionQuery.matches,
        seasonalMode: "auto",
        seasonalTheme: "christmas",
    };

    function readStored(key) {
        try { return JSON.parse(localStorage.getItem(key) || "{}") || {}; }
        catch (e) { return {}; }
    }

    function loadPrefs() {
        try {
            var saved = readStored(STORAGE_KEY);
            if (saved.theme === undefined && saved.reduceMotion === undefined && saved.seasonalMode === undefined) {
                saved = readStored(LEGACY_STORAGE_KEY);
            }
            if (THEMES.indexOf(saved.theme) !== -1) prefs.theme = saved.theme;
            if (typeof saved.reduceMotion === "boolean") {
                prefs.reduceMotion = saved.reduceMotion;
                hasStoredMotion = true;
            }
            if (SEASONAL_MODES.indexOf(saved.seasonalMode) !== -1) prefs.seasonalMode = saved.seasonalMode;
            if (SEASONAL_THEMES.indexOf(saved.seasonalTheme) !== -1) prefs.seasonalTheme = saved.seasonalTheme;
        } catch (e) { /* keep defaults (system theme + OS motion + automatic seasonal) */ }
    }

    function resolveTheme() {
        if (prefs.theme === "dark") return "dark";
        if (prefs.theme === "light") return "light";
        return schemeQuery.matches ? "dark" : "light";
    }

    // Christmas week: Dec 20-27 inclusive (local time).
    function isChristmasWeek(date) {
        return date.getMonth() === 11 && date.getDate() >= 20 && date.getDate() <= 27;
    }

    function resolveSeasonal() {
        if (prefs.seasonalMode === "off") return "none";
        if (prefs.seasonalMode === "manual") return prefs.seasonalTheme;
        return isChristmasWeek(new Date()) ? "christmas" : "none";
    }

    function applyPrefs(persist) {
        var resolved = resolveTheme();
        var seasonal = resolveSeasonal();
        root.dataset.theme = prefs.theme;
        root.dataset.themeResolved = resolved;
        root.dataset.motion = prefs.reduceMotion ? "reduce" : "full";
        root.dataset.seasonal = seasonal;
        root.dataset.seasonalMode = prefs.seasonalMode;
        root.style.colorScheme = seasonal === "christmas" ? "dark" : resolved;
        updateSeasonalLayer();
        if (persist) {
            hasStoredMotion = true;
            try {
                localStorage.setItem(STORAGE_KEY, JSON.stringify(prefs));
            } catch (e) { /* storage unavailable; preference lasts for this page */ }
        }
        return resolved;
    }

    function syncControls() {
        var resolved = resolveTheme();
        var seasonal = resolveSeasonal();
        document.querySelectorAll("[data-settings-theme]").forEach(function (input) {
            input.checked = input.value === prefs.theme;
        });
        document.querySelectorAll("[data-settings-motion]").forEach(function (input) {
            input.checked = prefs.reduceMotion;
        });
        document.querySelectorAll("[data-settings-seasonal-mode]").forEach(function (input) {
            input.checked = input.value === prefs.seasonalMode;
        });
        document.querySelectorAll("[data-settings-seasonal-theme]").forEach(function (input) {
            // The picker only applies in Manual mode; in Auto/Off the
            // stored choice is kept but shown unselected + disabled.
            input.disabled = prefs.seasonalMode !== "manual";
            input.checked = prefs.seasonalMode === "manual" && input.value === prefs.seasonalTheme;
        });
        document.querySelectorAll("[data-settings-theme-hint]").forEach(function (hint) {
            hint.textContent = prefs.theme === "system"
                ? "Following your device (currently " + (resolved === "dark" ? "Dark" : "Light") + ")."
                : (resolved === "dark" ? "Dark theme is on." : "Light theme is on.");
        });
        document.querySelectorAll("[data-settings-seasonal-hint]").forEach(function (hint) {
            if (prefs.seasonalMode === "off") {
                hint.textContent = "Seasonal themes are off.";
            } else if (prefs.seasonalMode === "manual") {
                hint.textContent = "Manual: Christmas stays on all year.";
            } else {
                hint.textContent = seasonal === "christmas"
                    ? "Automatic: Christmas is on now (Dec 20–27)."
                    : "Automatic: Christmas turns on Dec 20–27.";
            }
        });
        document.querySelectorAll("[data-settings-seasonal-badge]").forEach(function (badge) {
            var card = badge.closest(".seasonal-card");
            var input = card ? card.querySelector("[data-settings-seasonal-theme]") : null;
            badge.hidden = !(input && seasonal === input.value);
        });
    }

    // --- Christmas decor + falling snow ----------------------------------
    // Built lazily and only while Christmas resolves; removed again
    // when it turns off, so other seasons/visits pay nothing. Snow is
    // a single canvas (dpr capped at 1.5, ~40-110 flakes by viewport
    // area, no shadowBlur), paused while the tab is hidden, and never
    // started under Reduce Motion. Decor motifs are the PNGs in
    // resources/images/Christmas, applied as CSS backgrounds in
    // settings.css (.seasonal-decor--*), so no per-site paths here.
    var DECOR_ITEMS = ["bells", "ornament1", "ornament3", "ornament2", "sock", "bell2", "ornament4"];

    var decorEl = null;
    var snowCanvas = null;
    var snowCtx = null;
    var snowFlakes = [];
    var snowRaf = 0;
    var snowRunning = false;
    var snowLast = 0;

    function shouldSnow() {
        return resolveSeasonal() === "christmas" && !prefs.reduceMotion;
    }

    // Ornament 1 and 3 hang from the topbar garland, in front of it,
    // so they live in a separate front layer above the topbars
    // (z-index in settings.css) instead of the background decor layer.
    var FRONT_DECOR_ITEMS = ["ornament1", "ornament3"];
    var frontDecorEl = null;

    function ensureDecor() {
        if (!document.body || (decorEl && document.body.contains(decorEl))) return;
        decorEl = document.createElement("div");
        decorEl.className = "seasonal-decor";
        decorEl.setAttribute("aria-hidden", "true");
        frontDecorEl = document.createElement("div");
        frontDecorEl.className = "seasonal-decor-front";
        frontDecorEl.setAttribute("aria-hidden", "true");
        DECOR_ITEMS.forEach(function (key, index) {
            var item = document.createElement("div");
            item.className = "seasonal-decor-item seasonal-decor--" + key;
            item.style.animationDelay = (-index * 0.9) + "s";
            if (FRONT_DECOR_ITEMS.indexOf(key) !== -1) {
                frontDecorEl.appendChild(item);
            } else {
                decorEl.appendChild(item);
            }
        });
        document.body.appendChild(decorEl);
        document.body.appendChild(frontDecorEl);
    }

    function removeDecor() {
        if (decorEl) { decorEl.remove(); decorEl = null; }
        if (frontDecorEl) { frontDecorEl.remove(); frontDecorEl = null; }
    }

    function sizeSnowCanvas() {
        if (!snowCanvas || !snowCtx) return;
        var dpr = Math.min(window.devicePixelRatio || 1, 1.5);
        snowCanvas.width = Math.round(window.innerWidth * dpr);
        snowCanvas.height = Math.round(window.innerHeight * dpr);
        snowCanvas.style.width = window.innerWidth + "px";
        snowCanvas.style.height = window.innerHeight + "px";
        snowCtx.setTransform(dpr, 0, 0, dpr, 0, 0);
    }

    function makeFlakes() {
        var w = window.innerWidth;
        var h = window.innerHeight;
        var count = Math.min(110, Math.max(38, Math.round((w * h) / 16000)));
        snowFlakes = [];
        for (var i = 0; i < count; i++) {
            var r = 0.9 + Math.random() * 2.3;
            snowFlakes.push({
                x: Math.random() * w,
                y: Math.random() * h,
                r: r,
                vy: 20 + r * 16,
                sway: 6 + Math.random() * 16,
                freq: 0.4 + Math.random() * 0.7,
                phase: Math.random() * Math.PI * 2,
                rot: Math.random() * Math.PI,
                vr: (Math.random() - 0.5) * 1.2,
                alpha: 0.35 + Math.random() * 0.45,
                big: r > 2.1,
            });
        }
    }

    function drawSnow(timestamp) {
        if (!snowRunning || !snowCtx) return;
        var dt = Math.min((timestamp - snowLast) / 1000, 0.05);
        snowLast = timestamp;
        var w = window.innerWidth;
        var h = window.innerHeight;
        var ctx = snowCtx;
        ctx.clearRect(0, 0, w, h);
        var t = timestamp / 1000;
        snowFlakes.forEach(function (f) {
            f.y += f.vy * dt;
            f.rot += f.vr * dt;
            if (f.y > h + 8) { f.y = -8; f.x = Math.random() * w; }
            var x = f.x + Math.sin(t * f.freq + f.phase) * f.sway;
            if (f.big) {
                ctx.save();
                ctx.translate(x, f.y);
                ctx.rotate(f.rot);
                ctx.globalAlpha = f.alpha;
                ctx.strokeStyle = "#fff8ea";
                ctx.lineWidth = 1.1;
                ctx.beginPath();
                for (var a = 0; a < 3; a++) {
                    var ang = a * Math.PI / 3;
                    ctx.moveTo(Math.cos(ang) * -f.r, Math.sin(ang) * -f.r);
                    ctx.lineTo(Math.cos(ang) * f.r, Math.sin(ang) * f.r);
                }
                ctx.stroke();
                ctx.restore();
            } else {
                ctx.globalAlpha = f.alpha;
                ctx.fillStyle = "#fff8ea";
                ctx.beginPath();
                ctx.arc(x, f.y, f.r, 0, Math.PI * 2);
                ctx.fill();
            }
        });
        ctx.globalAlpha = 1;
        snowRaf = window.requestAnimationFrame(drawSnow);
    }

    function startSnowLoop() {
        if (snowRunning || !snowCanvas) return;
        snowRunning = true;
        snowLast = performance.now();
        snowRaf = window.requestAnimationFrame(drawSnow);
    }

    function stopSnowLoop() {
        snowRunning = false;
        if (snowRaf) window.cancelAnimationFrame(snowRaf);
        snowRaf = 0;
    }

    function onSnowResize() { sizeSnowCanvas(); }

    function onSnowVisibility() {
        if (document.hidden) { stopSnowLoop(); }
        else if (shouldSnow()) { startSnowLoop(); }
    }

    function startSnow() {
        if (!document.body || snowCanvas) return;
        snowCanvas = document.createElement("canvas");
        snowCanvas.className = "seasonal-snow";
        snowCanvas.setAttribute("aria-hidden", "true");
        document.body.appendChild(snowCanvas);
        snowCtx = snowCanvas.getContext("2d");
        if (!snowCtx) { snowCanvas.remove(); snowCanvas = null; return; }
        sizeSnowCanvas();
        makeFlakes();
        window.addEventListener("resize", onSnowResize, { passive: true });
        document.addEventListener("visibilitychange", onSnowVisibility);
        startSnowLoop();
    }

    function stopSnow() {
        stopSnowLoop();
        window.removeEventListener("resize", onSnowResize);
        document.removeEventListener("visibilitychange", onSnowVisibility);
        if (snowCanvas) { snowCanvas.remove(); snowCanvas = null; }
        snowCtx = null;
        snowFlakes = [];
    }

    function updateSeasonalLayer() {
        if (resolveSeasonal() !== "christmas") {
            stopSnow();
            removeDecor();
            return;
        }
        ensureDecor();
        if (shouldSnow()) { startSnow(); }
        else { stopSnow(); }
    }

    function init() {
        loadPrefs();
        applyPrefs(false);
        syncControls();

        document.querySelectorAll("[data-settings-theme]").forEach(function (input) {
            input.addEventListener("change", function () {
                if (THEMES.indexOf(input.value) !== -1) {
                    prefs.theme = input.value;
                    applyPrefs(true);
                    syncControls();
                }
            });
        });

        document.querySelectorAll("[data-settings-motion]").forEach(function (input) {
            input.addEventListener("change", function () {
                prefs.reduceMotion = input.checked;
                applyPrefs(true);
                syncControls();
            });
        });

        document.querySelectorAll("[data-settings-seasonal-mode]").forEach(function (input) {
            input.addEventListener("change", function () {
                if (SEASONAL_MODES.indexOf(input.value) !== -1) {
                    prefs.seasonalMode = input.value;
                    applyPrefs(true);
                    syncControls();
                }
            });
        });

        document.querySelectorAll("[data-settings-seasonal-theme]").forEach(function (input) {
            input.addEventListener("change", function () {
                if (SEASONAL_THEMES.indexOf(input.value) !== -1) {
                    prefs.seasonalTheme = input.value;
                    applyPrefs(true);
                    syncControls();
                }
            });
        });

        // "System" follows OS flips live; an unset reduce-motion
        // preference keeps following the OS setting too.
        function onSystemChange() {
            if (prefs.theme === "system") { applyPrefs(false); syncControls(); }
        }
        if (typeof schemeQuery.addEventListener === "function") {
            schemeQuery.addEventListener("change", onSystemChange);
        } else if (typeof schemeQuery.addListener === "function") {
            schemeQuery.addListener(onSystemChange);
        }

        function onMotionOsChange() {
            if (hasStoredMotion) return;
            prefs.reduceMotion = motionQuery.matches;
            applyPrefs(false);
            syncControls();
        }
        if (typeof motionQuery.addEventListener === "function") {
            motionQuery.addEventListener("change", onMotionOsChange);
        } else if (typeof motionQuery.addListener === "function") {
            motionQuery.addEventListener(onMotionOsChange);
        }
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", init);
    } else {
        init();
    }
})();
