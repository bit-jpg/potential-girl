<?php

declare(strict_types=1);

/*
 * User accounts (admin/users.php) — super_admin only.
 *
 * Lists every admin-panel employee (tbl_admin) with name, role,
 * contact, status, and last login; creates accounts for the other
 * admin roles (passwords stored via password_hash(), never plain
 * text); and suspends/reactivates accounts. Suspending flips
 * status to 'inactive' AND bumps session_version, so the account's
 * live sessions drop on their next request via admin_guard()
 * (admin_roles.php).
 *
 * Guardrails from the roles spec enforced here:
 *  - You cannot suspend your own account.
 *  - The last active super_admin cannot be suspended.
 * Every create/suspend/reactivate is written to the error log for
 * now; the append-only audit_logs table lands with the audit module.
 * Campus/department scope assignment is not offered yet — tbl_admin
 * has no scope columns (see admin_roles.php header).
 *
 * Gated on the user_accounts.manage capability, i.e. super_admin.
 */

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

require_once __DIR__ . '/../resources/php_scripts/dbconn.php';
require_once __DIR__ . '/../resources/php_scripts/admin_roles.php';
require_once __DIR__ . '/../resources/php_scripts/admin_panel.php';

/** Escape a value for safe output in HTML text and attributes. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

admin_guard();

$displayName = trim(implode(' ', array_filter([
    (string) ($_SESSION['admin_fname'] ?? ''),
    (string) ($_SESSION['admin_lname'] ?? ''),
    (string) ($_SESSION['admin_suffix'] ?? ''),
])));
if ($displayName === '') {
    $displayName = (string) ($_SESSION['admin_username'] ?? 'Admin');
}
$initials = strtoupper(
    substr((string) ($_SESSION['admin_fname'] ?? ''), 0, 1)
    . substr((string) ($_SESSION['admin_lname'] ?? ''), 0, 1)
);
if ($initials === '') {
    $initials = '?';
}

$currentRole = (string) ($_SESSION['admin_role'] ?? '');
$role = admin_role_label($currentRole);
$selfId = (int) ($_SESSION['admin_id'] ?? 0);
$canManage = admin_can($currentRole, 'user_accounts.manage');

if (empty($_SESSION['admin_csrf_token']) || !is_string($_SESSION['admin_csrf_token'])) {
    $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
}

/** Character length, multibyte-aware when the mbstring extension is available. */
$textLen = static fn (string $value): int => function_exists('mb_strlen') ? mb_strlen($value) : strlen($value);

/** Pending-enrollment count for the topbar badge; null when the DB cannot answer. */
function countRows(string $sql): ?int
{
    try {
        return (int) db_connect()->query($sql)->fetchColumn();
    } catch (PDOException $countError) {
        error_log('Admin users pending count failed: ' . $countError->getMessage());
        return null;
    }
}
$pendingCount = countRows("SELECT COUNT(*) FROM tbl_enroll WHERE enrollment_status = 'pending'");

/** Bind an empty optional value as a real SQL NULL ('' breaks nullable unique/check handling). */
function bindNullable(PDOStatement $stmt, string $name, ?string $value): void
{
    if ($value === null || $value === '') {
        $stmt->bindValue($name, null, PDO::PARAM_NULL);
    } else {
        $stmt->bindValue($name, $value, PDO::PARAM_STR);
    }
}

/** Uniqueness probe ("SELECT 1 ..."): true if a matching admin row exists. */
function adminValueExists(string $sql, string $param): bool
{
    $stmt = db_connect()->prepare($sql);
    $stmt->execute([$param]);
    return $stmt->fetchColumn() !== false;
}

$errors = [];
$generalError = '';
$flash = null;
if (isset($_SESSION['admin_users_flash']) && is_string($_SESSION['admin_users_flash'])) {
    $flash = $_SESSION['admin_users_flash'];
    unset($_SESSION['admin_users_flash']);
}

$form = [
    'fname' => '', 'mname' => '', 'lname' => '', 'suffix' => '',
    'contact_no' => '', 'email' => '', 'username' => '', 'role' => 'staff',
];
const USER_SUFFIXES = ['', 'Jr.', 'Sr.', 'II', 'III', 'IV'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    $tokenOk = isset($_POST['csrf_token'], $_SESSION['admin_csrf_token'])
        && is_string($_POST['csrf_token'])
        && hash_equals($_SESSION['admin_csrf_token'], $_POST['csrf_token']);
    $action = (string) ($_POST['action'] ?? '');

    if (!$tokenOk) {
        $generalError = 'Your session has expired. Please try again.';
    } elseif ($action === 'toggle_status') {
        $targetId = (int) ($_POST['admin_id'] ?? 0);
        try {
            $stmt = db_connect()->prepare('SELECT admin_id, username, role, status FROM tbl_admin WHERE admin_id = ?');
            $stmt->execute([$targetId]);
            $target = $stmt->fetch();

            if ($target === false) {
                $generalError = 'That account no longer exists.';
            } elseif ($target['status'] === 'active' && $targetId === $selfId) {
                $generalError = 'You cannot suspend your own account.';
            } elseif ($target['status'] === 'active' && $target['role'] === 'super_admin'
                && countRows("SELECT COUNT(*) FROM tbl_admin WHERE role = 'super_admin' AND status = 'active'") <= 1) {
                $generalError = 'Cannot suspend the last active super admin account.';
            } else {
                $suspending = $target['status'] === 'active';
                $update = db_connect()->prepare($suspending
                    ? "UPDATE tbl_admin SET status = 'inactive', session_version = session_version + 1 WHERE admin_id = ?"
                    : "UPDATE tbl_admin SET status = 'active' WHERE admin_id = ?");
                $update->execute([$targetId]);
                error_log(sprintf('Admin %s %s account %s.', $_SESSION['admin_username'] ?? $selfId, $suspending ? 'suspended' : 'reactivated', $target['username']));
                $_SESSION['admin_users_flash'] = $suspending
                    ? $target['username'] . ' suspended and signed out everywhere.'
                    : $target['username'] . ' reactivated.';
                $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
                header('Location: users.php');
                exit;
            }
        } catch (PDOException $toggleError) {
            error_log('Admin account toggle failed: ' . $toggleError->getMessage());
            $generalError = 'Could not update that account right now. Please try again later.';
        }
    } elseif ($action === 'create') {
        foreach (array_keys($form) as $field) {
            $form[$field] = trim((string) ($_POST[$field] ?? ''));
        }
        $password = (string) ($_POST['password'] ?? ''); // never trimmed, like register.php
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        if ($form['fname'] === '') {
            $errors['fname'] = 'First name is required.';
        } elseif ($textLen($form['fname']) > 100) {
            $errors['fname'] = 'First name must be at most 100 characters.';
        }
        if ($form['lname'] === '') {
            $errors['lname'] = 'Last name is required.';
        } elseif ($textLen($form['lname']) > 100) {
            $errors['lname'] = 'Last name must be at most 100 characters.';
        }
        if ($textLen($form['mname']) > 100) {
            $errors['mname'] = 'Middle name must be at most 100 characters.';
        }
        if (!in_array($form['suffix'], USER_SUFFIXES, true)) {
            $errors['suffix'] = 'Please select a valid suffix.';
        }
        if ($form['contact_no'] === '') {
            $errors['contact_no'] = 'Contact number is required.';
        } elseif ($textLen($form['contact_no']) > 25) {
            $errors['contact_no'] = 'Contact number must be at most 25 characters.';
        } elseif (!preg_match('/^\+?[0-9\s()\-]+$/', $form['contact_no'])
            || $textLen((string) preg_replace('/\D/', '', $form['contact_no'])) < 7) {
            $errors['contact_no'] = 'Please enter a valid contact number.';
        }
        if ($form['email'] === '') {
            $errors['email'] = 'Email is required.';
        } elseif ($textLen($form['email']) > 150 || filter_var($form['email'], FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Please enter a valid email address.';
        }
        if ($form['username'] === '') {
            $errors['username'] = 'Username is required.';
        } elseif ($textLen($form['username']) < 3 || $textLen($form['username']) > 60) {
            $errors['username'] = 'Username must be between 3 and 60 characters.';
        } elseif (!preg_match('/^[A-Za-z0-9_.\-]+$/', $form['username'])) {
            $errors['username'] = 'Username may only contain letters, numbers, dots, dashes and underscores.';
        }
        if (!in_array($form['role'], ADMIN_ROLES, true)) {
            $errors['role'] = 'Please select a valid role.';
        }
        if ($password === '') {
            $errors['password'] = 'Password is required.';
        } elseif (strlen($password) < 8) {
            $errors['password'] = 'Password must be at least 8 characters.';
        }
        if ($confirmPassword !== $password) {
            $errors['confirm_password'] = 'Passwords do not match.';
        }

        if ($errors === []) {
            try {
                if (adminValueExists('SELECT 1 FROM tbl_admin WHERE email = ?', $form['email'])) {
                    $errors['email'] = 'This email address is already in use.';
                }
                if (adminValueExists('SELECT 1 FROM tbl_admin WHERE username = ?', $form['username'])) {
                    $errors['username'] = 'This username is already taken.';
                }
            } catch (PDOException $probeError) {
                error_log('Admin account uniqueness check failed: ' . $probeError->getMessage());
                $generalError = 'We could not verify those details right now. Please try again later.';
            }
        }

        if ($errors === [] && $generalError === '') {
            try {
                $stmt = db_connect()->prepare(
                    'INSERT INTO tbl_admin (lname, fname, mname, suffix, contact_no, email, username, password_hash, role, status)
                     VALUES (:lname, :fname, :mname, :suffix, :contact_no, :email, :username, :password_hash, :role, \'active\')'
                );
                $stmt->bindValue(':lname', $form['lname'], PDO::PARAM_STR);
                $stmt->bindValue(':fname', $form['fname'], PDO::PARAM_STR);
                bindNullable($stmt, ':mname', $form['mname']);
                bindNullable($stmt, ':suffix', $form['suffix']);
                $stmt->bindValue(':contact_no', $form['contact_no'], PDO::PARAM_STR);
                $stmt->bindValue(':email', $form['email'], PDO::PARAM_STR);
                $stmt->bindValue(':username', $form['username'], PDO::PARAM_STR);
                $stmt->bindValue(':password_hash', password_hash($password, PASSWORD_DEFAULT), PDO::PARAM_STR);
                $stmt->bindValue(':role', $form['role'], PDO::PARAM_STR);
                $stmt->execute();

                error_log(sprintf('Admin %s created account %s (%s).', $_SESSION['admin_username'] ?? $selfId, $form['username'], $form['role']));
                $_SESSION['admin_users_flash'] = 'Account created for ' . $form['username'] . ' (' . admin_role_label($form['role']) . '). They can sign in at admin/login.php.';
                $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
                header('Location: users.php');
                exit;
            } catch (PDOException $insertError) {
                if ((string) $insertError->getCode() === '23000') {
                    // Unique key raced with another creation.
                    $message = $insertError->getMessage();
                    if (str_contains($message, 'email')) {
                        $errors['email'] = 'This email address is already in use.';
                    } elseif (str_contains($message, 'username')) {
                        $errors['username'] = 'This username is already taken.';
                    }
                    $generalError = 'One of those details is already in use. Please check the highlighted field.';
                } else {
                    error_log('Admin account creation failed: ' . $insertError->getMessage());
                    $generalError = 'Account creation is currently unavailable. Please try again later.';
                }
            }
        }

        if ($errors !== [] && $generalError === '') {
            $generalError = 'Please fix the highlighted fields below.';
        }
    } else {
        $generalError = 'Unknown action. Please try again.';
    }

    // One token per attempt: the re-rendered forms get a fresh one.
    $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
}

// Employee list (super_admin only — never fetched for other roles).
$employees = [];
$employeesUnavailable = false;
$roleCounts = array_fill_keys(ADMIN_ROLES, 0);
$activeCount = 0;
if ($canManage) {
    try {
        $stmt = db_connect()->prepare(
            'SELECT admin_id, lname, fname, mname, suffix, contact_no, email, username, role, status, last_login
             FROM tbl_admin
             ORDER BY lname, fname'
        );
        $stmt->execute();
        $employees = $stmt->fetchAll();
        foreach ($employees as $employee) {
            if (isset($roleCounts[$employee['role']])) {
                $roleCounts[$employee['role']]++;
            }
            if ($employee['status'] === 'active') {
                $activeCount++;
            }
        }
    } catch (PDOException $listError) {
        error_log('Admin employee list failed: ' . $listError->getMessage());
        $employeesUnavailable = true;
    }
}

// Render helpers (same pattern as register.php).
$val = static fn (string $field): string => e($form[$field] ?? '');
$fieldError = static function (string $field) use ($errors): string {
    if (!isset($errors[$field])) {
        return '';
    }
    return '<p class="field-error" id="err-' . e($field) . '">' . e($errors[$field]) . '</p>';
};
$invalid = static fn (string $field): string => isset($errors[$field]) ? ' is-invalid' : '';
$describedBy = static fn (string $field): string => isset($errors[$field]) ? ' aria-describedby="err-' . e($field) . '"' : '';
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <?= settings_init_script('admin') ?>
    <title>User Accounts | Admin | Baguio College of Technology</title>
    <link rel="icon" type="image/png" href="../resources/images/logos/BCTLogo.png" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
    <link rel="stylesheet" href="../resources/css/admin.css?v=<?= filemtime(__DIR__ . '/../resources/css/admin.css') ?>" />
    <link rel="stylesheet" href="../resources/css/settings.css?v=<?= filemtime(__DIR__ . '/../resources/css/settings.css') ?>" />
</head>

<body class="admin-page">
    <div class="admin-scrim" id="adminScrim" hidden></div>

    <?= admin_panel_sidebar($currentRole, $displayName, $initials, (string) ($_SESSION['admin_username'] ?? ''), 'users.php') ?>

    <div class="admin-shell">
        <?= admin_panel_topbar($displayName, $initials, $role, $pendingCount) ?>

        <main class="admin-main">
            <section class="admin-welcome" aria-labelledby="usersHeading">
                <h1 id="usersHeading">User accounts</h1>
                <p>Admin panel employees and their roles. Accounts are created with a temporary password the employee should change after first sign-in.</p>
            </section>

            <?php if ($flash !== null): ?>
                <p class="admin-message is-success" role="status"><?= e($flash) ?></p>
            <?php endif; ?>
            <?php if ($generalError !== ''): ?>
                <p class="admin-message" role="alert"><?= e($generalError) ?></p>
            <?php endif; ?>

            <?php if (!$canManage): ?>
                <section class="admin-card-panel" aria-labelledby="deniedHeading">
                    <h2 class="admin-access-title" id="deniedHeading"><i class="fas fa-lock" aria-hidden="true"></i> Super admins only</h2>
                    <p class="admin-note">Creating and suspending admin accounts is limited to the <strong>Super Admin</strong> role. Your role (<strong><?= e($role) ?></strong>) can view its own module access on the <a href="index.php">dashboard</a>.</p>
                </section>
            <?php else: ?>
                <p class="admin-users-summary">
                    <strong><?= e(number_format(count($employees))) ?></strong> employees &middot;
                    <strong><?= e(number_format($activeCount)) ?></strong> active &middot;
                    <?php foreach (ADMIN_ROLES as $roleKey): ?>
                        <?= e(ADMIN_ROLE_LABELS[$roleKey]) ?> &times;<?= e(number_format($roleCounts[$roleKey])) ?><?= $roleKey === 'accounting' ? '' : ' &middot;' ?>
                    <?php endforeach; ?>
                </p>

                <div class="users-grid">
                    <section class="admin-card-panel" aria-labelledby="createHeading">
                        <h2 class="admin-access-title" id="createHeading">Create account</h2>
                        <form class="admin-form" action="users.php" method="POST" novalidate>
                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['admin_csrf_token']) ?>" />
                            <input type="hidden" name="action" value="create" />

                            <div class="admin-field">
                                <label for="newRole">Role <span aria-hidden="true">*</span></label>
                                <select id="newRole" name="role" class="<?= $invalid('role') ?>" required<?= $describedBy('role') ?>>
                                    <?php foreach (ADMIN_ROLES as $roleKey): ?>
                                        <option value="<?= e($roleKey) ?>"<?= $form['role'] === $roleKey ? ' selected' : '' ?>><?= e(ADMIN_ROLE_LABELS[$roleKey]) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="field-hint">The account can sign in at admin/login.php with this role's access.</p>
                                <?= $fieldError('role') ?>
                            </div>

                            <div class="users-form-grid">
                                <div class="admin-field">
                                    <label for="newFname">First name <span aria-hidden="true">*</span></label>
                                    <input type="text" id="newFname" name="fname" class="<?= $invalid('fname') ?>" value="<?= $val('fname') ?>"
                                           placeholder="First name" autocomplete="off" maxlength="100" required<?= $describedBy('fname') ?> />
                                    <?= $fieldError('fname') ?>
                                </div>
                                <div class="admin-field">
                                    <label for="newLname">Last name <span aria-hidden="true">*</span></label>
                                    <input type="text" id="newLname" name="lname" class="<?= $invalid('lname') ?>" value="<?= $val('lname') ?>"
                                           placeholder="Last name" autocomplete="off" maxlength="100" required<?= $describedBy('lname') ?> />
                                    <?= $fieldError('lname') ?>
                                </div>
                            </div>

                            <div class="users-form-grid">
                                <div class="admin-field">
                                    <label for="newMname">Middle name <span class="field-hint">(optional)</span></label>
                                    <input type="text" id="newMname" name="mname" class="<?= $invalid('mname') ?>" value="<?= $val('mname') ?>"
                                           placeholder="Middle name" autocomplete="off" maxlength="100"<?= $describedBy('mname') ?> />
                                    <?= $fieldError('mname') ?>
                                </div>
                                <div class="admin-field">
                                    <label for="newSuffix">Suffix</label>
                                    <select id="newSuffix" name="suffix"<?= $describedBy('suffix') ?>>
                                        <?php foreach (USER_SUFFIXES as $suffixOption): ?>
                                            <option value="<?= e($suffixOption) ?>"<?= $form['suffix'] === $suffixOption ? ' selected' : '' ?>><?= $suffixOption === '' ? '—' : e($suffixOption) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?= $fieldError('suffix') ?>
                                </div>
                            </div>

                            <div class="admin-field">
                                <label for="newUsername">Username <span aria-hidden="true">*</span></label>
                                <input type="text" id="newUsername" name="username" class="<?= $invalid('username') ?>" value="<?= $val('username') ?>"
                                       placeholder="Username" autocomplete="off" maxlength="60" required<?= $describedBy('username') ?> />
                                <p class="field-hint">3–60 characters: letters, numbers, dots, dashes and underscores.</p>
                                <?= $fieldError('username') ?>
                            </div>

                            <div class="admin-field">
                                <label for="newEmail">Email <span aria-hidden="true">*</span></label>
                                <input type="email" id="newEmail" name="email" class="<?= $invalid('email') ?>" value="<?= $val('email') ?>"
                                       placeholder="you@example.com" autocomplete="off" maxlength="150" required<?= $describedBy('email') ?> />
                                <?= $fieldError('email') ?>
                            </div>

                            <div class="admin-field">
                                <label for="newContact">Contact no. <span aria-hidden="true">*</span></label>
                                <input type="tel" id="newContact" name="contact_no" class="<?= $invalid('contact_no') ?>" value="<?= $val('contact_no') ?>"
                                       placeholder="e.g. 0917 123 4567" autocomplete="off" maxlength="25" required<?= $describedBy('contact_no') ?> />
                                <?= $fieldError('contact_no') ?>
                            </div>

                            <div class="users-form-grid">
                                <div class="admin-field">
                                    <label for="newPassword">Password <span aria-hidden="true">*</span></label>
                                    <input type="password" id="newPassword" name="password" class="<?= $invalid('password') ?>"
                                           placeholder="Temporary password" autocomplete="new-password" required<?= $describedBy('password') ?> />
                                    <p class="field-hint">At least 8 characters.</p>
                                    <?= $fieldError('password') ?>
                                </div>
                                <div class="admin-field">
                                    <label for="newConfirmPassword">Confirm password <span aria-hidden="true">*</span></label>
                                    <input type="password" id="newConfirmPassword" name="confirm_password" class="<?= $invalid('confirm_password') ?>"
                                           placeholder="Confirm password" autocomplete="new-password" required<?= $describedBy('confirm_password') ?> />
                                    <?= $fieldError('confirm_password') ?>
                                </div>
                            </div>

                            <button type="submit" class="admin-btn">Create account</button>
                        </form>
                    </section>

                    <section class="admin-card-panel" aria-labelledby="employeesHeading">
                        <div class="admin-panel-head">
                            <h2 id="employeesHeading">All employees</h2>
                            <span class="admin-panel-sub"><?= e(number_format(count($employees))) ?> accounts</span>
                        </div>

                        <div class="admin-search users-search">
                            <i class="fas fa-magnifying-glass" aria-hidden="true"></i>
                            <label class="admin-visually-hidden" for="employeeSearch">Search employees</label>
                            <input type="search" id="employeeSearch" placeholder="Search name, username, email, or role" autocomplete="off" />
                        </div>

                        <?php if ($employeesUnavailable): ?>
                            <p class="admin-empty">Employee list is unavailable right now.</p>
                        <?php elseif ($employees === []): ?>
                            <p class="admin-empty">No admin accounts yet.</p>
                        <?php else: ?>
                            <div class="admin-table-wrap users-table-wrap">
                                <table class="admin-access" id="employeesTable">
                                    <thead>
                                        <tr>
                                            <th scope="col">Employee</th>
                                            <th scope="col">Role</th>
                                            <th scope="col">Contact</th>
                                            <th scope="col">Status</th>
                                            <th scope="col">Last login</th>
                                            <th scope="col"><span class="admin-visually-hidden">Actions</span></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($employees as $employee): ?>
                                            <?php
                                            $middleInitial = (string) ($employee['mname'] ?? '') !== ''
                                                ? strtoupper(substr(trim((string) $employee['mname']), 0, 1)) . '.'
                                                : '';
                                            $employeeName = trim(implode(' ', array_filter([
                                                (string) $employee['fname'], $middleInitial,
                                                (string) $employee['lname'], (string) ($employee['suffix'] ?? ''),
                                            ])));
                                            $employeeInitials = strtoupper(substr((string) $employee['fname'], 0, 1) . substr((string) $employee['lname'], 0, 1));
                                            $employeeId = (int) $employee['admin_id'];
                                            $isActive = $employee['status'] === 'active';
                                            ?>
                                            <tr>
                                                <td>
                                                    <span class="users-employee">
                                                        <span class="admin-avatar admin-avatar-sm" aria-hidden="true"><?= e($employeeInitials) ?></span>
                                                        <span class="users-employee-text">
                                                            <span class="users-employee-name"><?= e($employeeName) ?></span>
                                                            <span class="users-employee-sub">@<?= e($employee['username']) ?></span>
                                                        </span>
                                                    </span>
                                                </td>
                                                <td><span class="admin-role-chip<?= $employee['role'] === 'super_admin' ? ' is-super' : '' ?>"><?= e(admin_role_label((string) $employee['role'])) ?></span></td>
                                                <td>
                                                    <span class="users-cell-main"><?= e($employee['email']) ?></span>
                                                    <span class="users-cell-sub"><?= e($employee['contact_no']) ?></span>
                                                </td>
                                                <td><span class="admin-chip <?= $isActive ? 'is-active' : 'is-inactive' ?>"><?= $isActive ? 'Active' : 'Inactive' ?></span></td>
                                                <td><?= $employee['last_login'] === null ? 'Never' : e(date('M j, Y g:i A', strtotime((string) $employee['last_login']))) ?></td>
                                                <td>
                                                    <?php if ($employeeId === $selfId): ?>
                                                        <span class="users-you">You</span>
                                                    <?php else: ?>
                                                        <form class="users-action-form" action="users.php" method="POST">
                                                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['admin_csrf_token']) ?>" />
                                                            <input type="hidden" name="action" value="toggle_status" />
                                                            <input type="hidden" name="admin_id" value="<?= $employeeId ?>" />
                                                            <button type="submit" class="users-action-btn<?= $isActive ? ' is-danger' : '' ?>"
                                                                <?= $isActive ? 'onclick="return confirm(\'Suspend this account? They will be signed out immediately.\');"' : '' ?>>
                                                                <?= $isActive ? 'Suspend' : 'Reactivate' ?>
                                                            </button>
                                                        </form>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                        <tr id="noMatchesRow" hidden>
                                            <td colspan="6"><span class="admin-empty">No employees match your search.</span></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </section>
                </div>
            <?php endif; ?>

            <footer class="admin-footer">
                &copy; <?= e(date('Y')) ?> Baguio College of Technology &middot; Admin Panel
            </footer>
        </main>
    </div>

    <?= admin_panel_scripts() ?>
    <script>
        // Employee list filter (name / username / email / role).
        (function () {
            var input = document.getElementById('employeeSearch');
            var table = document.getElementById('employeesTable');
            if (!input || !table) { return; }
            var rows = table.querySelectorAll('tbody tr:not(#noMatchesRow)');
            var noMatches = document.getElementById('noMatchesRow');
            input.addEventListener('input', function () {
                var q = input.value.trim().toLowerCase();
                var visible = 0;
                rows.forEach(function (row) {
                    var show = q === '' || row.textContent.toLowerCase().indexOf(q) !== -1;
                    row.style.display = show ? '' : 'none';
                    if (show) { visible++; }
                });
                noMatches.hidden = visible !== 0;
            });
        })();
    </script>
</body>

</html>
