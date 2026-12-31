<?php

declare(strict_types=1);

/*
 * Shared admin shell (sidebar/topbar/scripts) so module pages render
 * identical role-aware chrome. Preconditions: session_start() first,
 * admin_roles.php required before this file.
 *
 * Nav is capability-filtered (any-of caps via admin_can(); null caps
 * = Dashboard, always shown). Settings is topbar-gear only, not a
 * sidebar item. Missing pages keep href="#" + .is-soon; the script
 * below blocks their navigation.
 *
 * The gear links to admin/settings.php (controls in
 * settings_panel.php; behavior in settings.js, loaded via
 * admin_panel_scripts()). Panel pages must also call
 * settings_init_script() in the head and load settings.css after
 * admin.css. See settings_panel.php.
 */

require_once __DIR__ . '/settings_panel.php';

/**
 * Escape for output; panel-local name avoids clashing with pages' e().
 * Casts mixed input to string first (ENT_QUOTES, UTF-8).
 */
function admin_panel_e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Sidebar items visible to $role (re-indexed list).
 * "caps" is any-of via admin_can(); null = always visible (Dashboard).
 */
function admin_nav_items(string $role): array
{
    // Only registrar has live enrollments.php yet; others keep
    // the placeholder until their enrollment modules land.
    $enrollmentHref = admin_can($role, 'enrollment.manage') ? 'enrollments.php' : '#';

    $candidates = [
        ['label' => 'Dashboard', 'icon' => 'fa-house', 'href' => 'index.php', 'caps' => null],
        ['label' => 'User accounts', 'icon' => 'fa-user-gear', 'href' => 'users.php', 'caps' => ['user_accounts.manage']],
        ['label' => 'Campuses & programs', 'icon' => 'fa-building-columns', 'href' => '#', 'caps' => ['campuses.view', 'campuses.manage']],
        ['label' => 'Terms & grading windows', 'icon' => 'fa-calendar-days', 'href' => '#', 'caps' => ['grading_windows.view', 'grading_windows.manage', 'terms.manage']],
        ['label' => 'Enrollment & records', 'icon' => 'fa-clipboard-list', 'href' => $enrollmentHref, 'caps' => ['enrollment.manage', 'enrollment.intake', 'enrollment.class_roster', 'enrollment.view_billing', 'enrollment.approve_exceptions']],
        ['label' => 'Approvals queue', 'icon' => 'fa-list-check', 'href' => '#', 'caps' => ['approvals.review', 'grade_changes.prescreen', 'grade_changes.request']],
        ['label' => 'Term grades', 'icon' => 'fa-pen-to-square', 'href' => '#', 'caps' => ['term_grades.lock_verify', 'term_grades.assigned_classes', 'term_grades.override_logged', 'term_grades.encode']],
        ['label' => 'Tuition & fees', 'icon' => 'fa-file-invoice-dollar', 'href' => '#', 'caps' => ['tuition.manage', 'tuition.approve_waivers', 'tuition.view_status']],
        ['label' => 'Payments & receipts', 'icon' => 'fa-receipt', 'href' => '#', 'caps' => ['payments.manage', 'payments.view', 'payments.view_status']],
        ['label' => 'Financial holds', 'icon' => 'fa-lock', 'href' => '#', 'caps' => ['financial_holds.manage', 'financial_holds.override', 'financial_holds.view']],
        ['label' => 'Audit logs', 'icon' => 'fa-scroll', 'href' => '#', 'caps' => ['audit_logs.view_all', 'audit_logs.view_own_department', 'audit_logs.view_own_transactions']],
        ['label' => 'Reports', 'icon' => 'fa-chart-pie', 'href' => '#', 'caps' => ['reports.view', 'reports.export', 'reports.cashier_summary']],
    ];

    return array_values(array_filter($candidates, static function (array $item) use ($role): bool {
        if ($item['caps'] === null) {
            return true;
        }
        foreach ($item['caps'] as $capability) {
            if (admin_can($role, $capability)) {
                return true;
            }
        }
        return false;
    }));
}

/**
 * Sidebar markup: brand, capability-filtered nav, identity card.
 * $activeHref gets .is-active/aria-current on a matching href.
 * Returns buffered HTML; does not echo.
 */
function admin_panel_sidebar(string $role, string $displayName, string $initials, string $username, string $activeHref = 'index.php'): string
{
    ob_start();
    ?>
    <aside class="admin-sidebar" id="adminSidebar" aria-label="Admin navigation">
        <div class="admin-brand">
            <span class="seasonal-logo-frame"><img class="admin-brand-logo" src="../resources/images/logos/BCTLogo.png" alt="" /></span>
            <span class="admin-brand-text">
                <span class="admin-brand-name">BCT Admin</span>
                <span class="admin-brand-sub">Control Panel</span>
            </span>
        </div>

        <nav class="admin-nav" aria-label="Admin modules">
            <ul>
                <?php foreach (admin_nav_items($role) as $item): ?>
                    <?php $isActive = ($item['href'] === $activeHref); ?>
                    <li>
                        <a class="admin-nav-link<?= $isActive ? ' is-active' : '' ?><?= $item['href'] === '#' ? ' is-soon' : '' ?>"
                           href="<?= admin_panel_e($item['href']) ?>"
                           <?= $item['href'] === '#' ? 'aria-label="' . admin_panel_e($item['label'] . ' (coming soon)') . '" title="Coming soon"' : '' ?>
                           <?= $isActive ? 'aria-current="page"' : '' ?>>
                            <i class="fas <?= admin_panel_e($item['icon']) ?>" aria-hidden="true"></i>
                            <span><?= admin_panel_e($item['label']) ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </nav>

        <div class="admin-sidebar-card">
            <span class="admin-avatar" aria-hidden="true"><?= admin_panel_e($initials) ?></span>
            <span class="admin-sidebar-card-text">
                <span class="admin-sidebar-card-name"><?= admin_panel_e($displayName) ?></span>
                <span class="admin-sidebar-card-sub"><?= admin_panel_e(admin_role_label($role)) ?> &middot; <?= admin_panel_e($username) ?></span>
                <span class="admin-sidebar-card-status"><span class="admin-status-dot" aria-hidden="true"></span> Active session</span>
            </span>
        </div>
    </aside>
    <?php
    return (string) ob_get_clean();
}

/**
 * Topbar markup: menu, search, pending bell, settings gear, user.
 * Badge shows only for a positive-int $pendingCount (null hides it).
 * Returns buffered HTML; does not echo.
 */
function admin_panel_topbar(string $displayName, string $initials, string $roleLabel, ?int $pendingCount): string
{
    ob_start();
    ?>
    <header class="admin-topbar">
        <button class="admin-menu-btn" type="button" id="menuToggle" aria-label="Open navigation menu" aria-expanded="false" aria-controls="adminSidebar">
            <i class="fas fa-bars" aria-hidden="true"></i>
        </button>

        <form class="admin-search" role="search" onsubmit="return false;">
            <i class="fas fa-magnifying-glass" aria-hidden="true"></i>
            <label class="admin-visually-hidden" for="adminSearch">Search panel sections</label>
            <input type="search" id="adminSearch" placeholder="Search panel sections" autocomplete="off" />
        </form>

        <div class="admin-topbar-right">
            <a class="admin-icon-btn" href="index.php#recentCard" aria-label="Pending enrollments">
                <i class="fas fa-bell" aria-hidden="true"></i>
                <?php if (is_int($pendingCount) && $pendingCount > 0): ?>
                    <span class="admin-badge"><?= admin_panel_e(number_format($pendingCount)) ?></span>
                <?php endif; ?>
            </a>
            <a class="admin-icon-btn" href="settings.php" aria-label="Settings" title="Settings">
                <i class="fas fa-gear" aria-hidden="true"></i>
            </a>
            <span class="admin-topbar-user">
                <span class="admin-avatar admin-avatar-sm" aria-hidden="true"><?= admin_panel_e($initials) ?></span>
                <span class="admin-topbar-user-text">
                    <span class="admin-topbar-user-name"><?= admin_panel_e($displayName) ?></span>
                    <span class="admin-topbar-user-role"><?= admin_panel_e($roleLabel) ?></span>
                </span>
            </span>
            <a class="admin-logout-btn" href="logout.php">
                <i class="fas fa-right-from-bracket" aria-hidden="true"></i><span>Log out</span>
            </a>
        </div>
    </header>
    <?php
    return (string) ob_get_clean();
}

/**
 * Shared drawer/search script markup, plus admin settings.js.
 * settings.js is filemtime-versioned (fallback 1) for cache
 * busting; placeholder .is-soon links are blocked from navigating.
 */
function admin_panel_scripts(): string
{
    $settingsScript = '<script data-settings-site="admin" src="../resources/js/settings.js?v='
        . (is_file(__DIR__ . '/../js/settings.js') ? filemtime(__DIR__ . '/../js/settings.js') : 1)
        . '"></script>' . "\n";

    return $settingsScript . <<<'JS'
    <script>
        // Mobile sidebar drawer + sidebar search filter (no backend).
        (function () {
            var sidebar = document.getElementById('adminSidebar');
            var scrim = document.getElementById('adminScrim');
            var toggle = document.getElementById('menuToggle');
            function setOpen(open) {
                sidebar.classList.toggle('is-open', open);
                scrim.hidden = !open;
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                toggle.setAttribute('aria-label', open ? 'Close navigation menu' : 'Open navigation menu');
            }
            toggle.addEventListener('click', function () { setOpen(!sidebar.classList.contains('is-open')); });
            scrim.addEventListener('click', function () { setOpen(false); });
            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' && sidebar.classList.contains('is-open')) { setOpen(false); }
            });

            // Placeholder module links do not navigate yet.
            sidebar.querySelectorAll('.admin-nav-link.is-soon').forEach(function (link) {
                link.addEventListener('click', function (event) { event.preventDefault(); });
            });

            var search = document.getElementById('adminSearch');
            var links = sidebar.querySelectorAll('.admin-nav-link');
            search.addEventListener('input', function () {
                var q = search.value.trim().toLowerCase();
                links.forEach(function (link) {
                    var show = q === '' || link.textContent.toLowerCase().indexOf(q) !== -1;
                    link.parentElement.style.display = show ? '' : 'none';
                });
            });
        })();
    </script>
    JS;
}
