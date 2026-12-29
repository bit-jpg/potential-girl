<?php

declare(strict_types=1);

/*
 * Shared site settings (student settings.php + admin/settings.php).
 *
 * Each site keeps its own independent preferences in localStorage
 * ("bct-settings-student-v1" / "bct-settings-admin-v1"), so changing
 * the theme on the student site does not follow to the admin site.
 * A site with no saved key yet seeds from the legacy shared key
 * ("bct-settings-v1") once; after that the two diverge.
 *   theme        "light" | "dark" | "system" (system = follow the OS
 *                prefers-color-scheme, e.g. Windows light/dark mode)
 *   reduceMotion boolean (defaults to the OS prefers-reduced-motion
 *                setting until the user makes an explicit choice;
 *                the toggle is only offered on the student site)
 *   seasonalMode "off" | "auto" | "manual" (default "auto")
 *   seasonalTheme seasonal theme id used in manual mode ("christmas")
 *
 * "auto" seasonal themes switch on by date: Christmas is active for
 * Christmas week (Dec 20-27). "manual" keeps the chosen theme on all
 * year; "off" disables seasonal themes entirely. The resolved theme
 * lands on <html> as data-seasonal ("christmas" | "none").
 *
 * settings_init_script() must run in <head> before the stylesheets so
 * the resolved theme/motion/seasonal are on <html> at first paint (no
 * flash of the wrong theme). settings.css redefines the student
 * (--ink etc.) and admin (--admin-* etc.) tokens under
 * html[data-theme-resolved="dark"] and html[data-seasonal="christmas"],
 * and kills transitions/animations under html[data-motion="reduce"].
 * resources/js/settings.js keeps the controls in sync and listens for
 * OS theme/motion changes.
 */

/**
 * Tiny synchronous <head> script resolving the saved preferences onto
 * <html> (data-theme = preference, data-theme-resolved = light/dark
 * actually rendered, data-motion = "reduce" | "full", data-seasonal =
 * "christmas" | "none"). $site selects this site's own storage key
 * ("student" default, or "admin"); settings.js must load with the
 * matching data-settings-site attribute (see the script tags).
 */
function settings_init_script(string $site = 'student'): string
{
    $key = $site === 'admin' ? 'bct-settings-admin-v1' : 'bct-settings-student-v1';
    $script = <<<'JS'
    <script>
        // Site settings (see resources/js/settings.js): applied before
        // first paint so there is no flash of the wrong theme.
        (function () {
            try {
                var saved = {};
                try {
                    saved = JSON.parse(localStorage.getItem('__SETTINGS_KEY__') || '{}') || {};
                    if (saved.theme === undefined && saved.reduceMotion === undefined && saved.seasonalMode === undefined) {
                        saved = JSON.parse(localStorage.getItem('bct-settings-v1') || '{}') || {};
                    }
                } catch (e) { saved = {}; }
                var theme = ['light', 'dark', 'system'].indexOf(saved.theme) !== -1 ? saved.theme : 'system';
                var reduce = typeof saved.reduceMotion === 'boolean'
                    ? saved.reduceMotion
                    : window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                var dark = theme === 'dark'
                    || (theme === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
                var seasonalMode = ['off', 'auto', 'manual'].indexOf(saved.seasonalMode) !== -1 ? saved.seasonalMode : 'auto';
                var seasonalTheme = saved.seasonalTheme === 'christmas' ? 'christmas' : 'christmas';
                var now = new Date();
                var christmasWeek = now.getMonth() === 11 && now.getDate() >= 20 && now.getDate() <= 27;
                var seasonal = seasonalMode === 'off' ? 'none'
                    : seasonalMode === 'manual' ? seasonalTheme
                    : (christmasWeek ? 'christmas' : 'none');
                var root = document.documentElement;
                root.dataset.theme = theme;
                root.dataset.themeResolved = dark ? 'dark' : 'light';
                root.dataset.motion = reduce ? 'reduce' : 'full';
                root.dataset.seasonal = seasonal;
                root.style.colorScheme = seasonal === 'christmas' ? 'dark' : (dark ? 'dark' : 'light');
            } catch (e) { /* fall back to the light/no-seasonal defaults in CSS */ }
        })();
    </script>
    JS;

    return str_replace('__SETTINGS_KEY__', $key, $script);
}

/**
 * Settings page sections shared by student settings.php and
 * admin/settings.php. One settings page per site, so the ids/names
 * are fixed; resources/js/settings.js binds [data-settings-*]
 * elements and applies changes live (nothing is submitted).
 *
 * $includeReduceMotion is false on the admin site for now: it has no
 * animations to reduce, so the toggle is omitted there (the shared
 * preference itself stays in settings.js/settings.css, ready to be
 * switched back on if feedback asks for it).
 */
function settings_controls_markup(bool $includeReduceMotion = true): string
{
    ob_start();
    ?>
    <section class="settings-section" aria-labelledby="settingsThemeHeading">
        <h2 class="settings-section-title" id="settingsThemeHeading">
            <i class="fas fa-palette" aria-hidden="true"></i> Site theme
        </h2>
        <p class="settings-section-desc">Light or dark, or follow your device&rsquo;s appearance.</p>
        <div class="settings-options" role="radiogroup" aria-labelledby="settingsThemeHeading">
            <label class="settings-option">
                <input type="radio" name="site-theme" value="light" data-settings-theme />
                <span><i class="fas fa-sun" aria-hidden="true"></i> Light</span>
            </label>
            <label class="settings-option">
                <input type="radio" name="site-theme" value="dark" data-settings-theme />
                <span><i class="fas fa-moon" aria-hidden="true"></i> Dark</span>
            </label>
            <label class="settings-option">
                <input type="radio" name="site-theme" value="system" data-settings-theme />
                <span><i class="fas fa-display" aria-hidden="true"></i> System</span>
            </label>
        </div>
        <p class="settings-hint" id="settingsThemeHint" data-settings-theme-hint aria-live="polite">System follows your device settings.</p>
    </section>

    <?php if ($includeReduceMotion): ?>
    <section class="settings-section" aria-labelledby="settingsMotionHeading">
        <div class="settings-row">
            <div class="settings-row-text">
                <h2 class="settings-section-title" id="settingsMotionHeading">
                    <i class="fas fa-circle-pause" aria-hidden="true"></i> Reduce motion
                </h2>
                <p class="settings-section-desc">Minimizes animations and transitions.</p>
            </div>
            <label class="settings-switch">
                <input type="checkbox" data-settings-motion aria-label="Reduce motion" />
                <span class="settings-switch-track" aria-hidden="true"></span>
            </label>
        </div>
    </section>
    <?php endif; ?>

    <section class="settings-section" aria-labelledby="settingsSeasonalHeading">
        <h2 class="settings-section-title" id="settingsSeasonalHeading">
            <i class="fas fa-gift" aria-hidden="true"></i> Seasonal theme
        </h2>
        <p class="settings-section-desc">Optional holiday touches layered over your site theme.</p>

        <span class="settings-label" id="settingsSeasonalModeLabel">Mode</span>
        <div class="settings-options" role="radiogroup" aria-labelledby="settingsSeasonalModeLabel">
            <label class="settings-option">
                <input type="radio" name="seasonal-mode" value="off" data-settings-seasonal-mode />
                <span><i class="fas fa-ban" aria-hidden="true"></i> Off</span>
            </label>
            <label class="settings-option">
                <input type="radio" name="seasonal-mode" value="auto" data-settings-seasonal-mode />
                <span><i class="fas fa-calendar-check" aria-hidden="true"></i> Automatic</span>
            </label>
            <label class="settings-option">
                <input type="radio" name="seasonal-mode" value="manual" data-settings-seasonal-mode />
                <span><i class="fas fa-hand-pointer" aria-hidden="true"></i> Manual</span>
            </label>
        </div>
        <p class="settings-hint" id="settingsSeasonalHint" data-settings-seasonal-hint aria-live="polite">Automatic turns seasonal themes on for their holiday.</p>

        <span class="settings-label settings-seasonal-picker-label" id="settingsSeasonalThemeLabel">Seasonal themes</span>
        <div class="seasonal-themes" role="radiogroup" aria-labelledby="settingsSeasonalThemeLabel">
            <label class="seasonal-card">
                <input type="radio" name="seasonal-theme" value="christmas" data-settings-seasonal-theme disabled />
                <span class="seasonal-card-preview" aria-hidden="true"><span class="seasonal-preview-ornament seasonal-preview-ornament--1"></span><span class="seasonal-preview-ornament seasonal-preview-ornament--3"></span><span class="seasonal-preview-ornament seasonal-preview-ornament--2"></span></span>
                <span class="seasonal-card-body">
                    <span class="seasonal-card-text">
                        <strong>Christmas</strong>
                        <span>Deep pine and gold with holly-red accents.</span>
                    </span>
                    <span class="seasonal-card-badge" data-settings-seasonal-badge hidden>Active now</span>
                </span>
                <span class="seasonal-swatches" aria-hidden="true">
                    <span class="seasonal-swatch seasonal-swatch--pine"></span>
                    <span class="seasonal-swatch seasonal-swatch--gold"></span>
                    <span class="seasonal-swatch seasonal-swatch--red"></span>
                    <span class="seasonal-swatch seasonal-swatch--cream"></span>
                </span>
            </label>
        </div>
        <p class="settings-hint">Pick Manual to keep a seasonal theme on any time of year.</p>
    </section>
    <?php
    return (string) ob_get_clean();
}
