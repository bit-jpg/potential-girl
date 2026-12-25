<?php

declare(strict_types=1);

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

require_once __DIR__ . '/resources/php_scripts/dbconn.php';

/*
 * Step-by-step registration wizard (this file renders the form AND
 * handles every submission).
 *
 * Step 1 - Student information  (tbl_students: id_no, fname, mname, lname, suffix)
 * Step 2 - Contact details      (tbl_students: birth_date, contact_no, email)
 * Step 3 - Account              (tbl_student_accounts: username, password)
 * Step 4 - Review and confirm   (both rows inserted in one transaction)
 *
 * How it flows:
 *  - GET renders the current step from session state.
 *  - POST (action = next / back / clear / confirm) validates that step,
 *    stores the values in $_SESSION['reg_data'], then moves on.
 *  - Confirm writes to the database and redirects (Post/Redirect/Get)
 *    to a one-time success message, so refreshing never resubmits.
 *
 * Notes for maintainers:
 *  - Form field names intentionally match the database column names.
 *  - Progress lives in the session; the password is only ever stored
 *    as a hash, never in plain text.
 *  - Every POST must carry the session CSRF token (see "Wizard state").
 */

// Step metadata: full title for the step heading, short label for the stepper.
const REG_STEPS = [
    1 => ['title' => 'Student Information', 'short' => 'Student info'],
    2 => ['title' => 'Contact Details', 'short' => 'Contact'],
    3 => ['title' => 'Account', 'short' => 'Account'],
    4 => ['title' => 'Review & Confirm', 'short' => 'Review'],
];

// Which input fields belong to each step (Step 4 is review-only: no inputs).
const REG_STEP_FIELDS = [
    1 => ['id_no', 'fname', 'mname', 'lname', 'suffix'],
    2 => ['birth_date', 'contact_no', 'email'],
    3 => ['username'],
];

// Allowed suffix values; '' means "none selected" and is stored as NULL.
const REG_SUFFIXES = ['', 'Jr.', 'Sr.', 'II', 'III', 'IV'];

/** Escape a value for safe output in HTML text and attributes. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/** Character length, multibyte-aware when the mbstring extension is available. */
function textLen(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value) : strlen($value);
}

/** Uniqueness probe ("SELECT 1 ..."): true if a matching row exists. Throws PDOException if the DB is unreachable; callers catch it. */
function rowExists(string $sql, string $param): bool
{
    $stmt = db_connect()->prepare($sql);
    $stmt->execute([$param]);

    return $stmt->fetchColumn() !== false;
}

/** Step 1: student ID + name. Returns field => error message ([] = valid). */
function validateStep1(array $in): array
{
    $errors = [];

    if ($in['id_no'] === '') {
        $errors['id_no'] = 'ID No. is required.';
    } elseif (textLen($in['id_no']) > 32) {
        $errors['id_no'] = 'ID No. must be at most 32 characters.';
    } elseif (!preg_match('/^[A-Za-z0-9][A-Za-z0-9\-]*$/', $in['id_no'])) {
        $errors['id_no'] = 'ID No. may only contain letters, numbers and dashes.';
    } elseif (rowExists('SELECT 1 FROM tbl_students WHERE id_no = ?', $in['id_no'])) {
        $errors['id_no'] = 'This ID No. is already registered.';
    }

    if ($in['fname'] === '') {
        $errors['fname'] = 'First name is required.';
    } elseif (textLen($in['fname']) > 100) {
        $errors['fname'] = 'First name must be at most 100 characters.';
    }

    if ($in['lname'] === '') {
        $errors['lname'] = 'Last name is required.';
    } elseif (textLen($in['lname']) > 100) {
        $errors['lname'] = 'Last name must be at most 100 characters.';
    }

    if (textLen($in['mname']) > 100) {
        $errors['mname'] = 'Middle name must be at most 100 characters.';
    }

    if (!in_array($in['suffix'], REG_SUFFIXES, true)) {
        $errors['suffix'] = 'Please select a valid suffix.';
    }

    return $errors;
}

/** Step 2: birth date + contact number + optional email. */
function validateStep2(array $in): array
{
    $errors = [];

    if ($in['birth_date'] === '') {
        $errors['birth_date'] = 'Birth date is required.';
    } else {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $in['birth_date']);
        if ($date === false || $date->format('Y-m-d') !== $in['birth_date']) {
            $errors['birth_date'] = 'Please enter a valid birth date.';
        } elseif ($date > new DateTimeImmutable('today')) {
            $errors['birth_date'] = 'Birth date cannot be in the future.';
        } elseif ($date < new DateTimeImmutable('1900-01-01')) {
            $errors['birth_date'] = 'Please enter a valid birth date.';
        }
    }

    if ($in['contact_no'] === '') {
        $errors['contact_no'] = 'Contact number is required.';
    } elseif (textLen($in['contact_no']) > 25) {
        $errors['contact_no'] = 'Contact number must be at most 25 characters.';
    } elseif (!preg_match('/^\+?[0-9\s()\-]+$/', $in['contact_no'])
        || textLen((string) preg_replace('/\D/', '', $in['contact_no'])) < 7) {
        $errors['contact_no'] = 'Please enter a valid contact number.';
    }

    if ($in['email'] !== '') {
        if (textLen($in['email']) > 150 || filter_var($in['email'], FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Please enter a valid email address.';
        } elseif (rowExists('SELECT 1 FROM tbl_students WHERE email = ?', $in['email'])) {
            $errors['email'] = 'This email address is already registered.';
        }
    }

    return $errors;
}

/** Step 3: username + password (password is never trimmed). */
function validateStep3(array $in, string $password, string $confirmPassword): array
{
    $errors = [];

    if ($in['username'] === '') {
        $errors['username'] = 'Username is required.';
    } elseif (textLen($in['username']) < 3 || textLen($in['username']) > 60) {
        $errors['username'] = 'Username must be between 3 and 60 characters.';
    } elseif (!preg_match('/^[A-Za-z0-9_.\-]+$/', $in['username'])) {
        $errors['username'] = 'Username may only contain letters, numbers, dots, dashes and underscores.';
    } elseif (rowExists('SELECT 1 FROM tbl_student_accounts WHERE username = ?', $in['username'])) {
        $errors['username'] = 'This username is already taken.';
    }

    if ($password === '') {
        $errors['password'] = 'Password is required.';
    } elseif (strlen($password) < 8) {
        $errors['password'] = 'Password must be at least 8 characters.';
    } 

    if ($confirmPassword !== $password) {
        $errors['confirm_password'] = 'Passwords do not match.';
    }

    return $errors;
}

/** Bind an empty optional value as a real SQL NULL (PDO would otherwise send '', which breaks the email CHECK constraint and NULL-unique handling). */
function bindNullable(PDOStatement $stmt, string $name, ?string $value): void
{
    if ($value === null || $value === '') {
        $stmt->bindValue($name, null, PDO::PARAM_NULL);
    } else {
        $stmt->bindValue($name, $value, PDO::PARAM_STR);
    }
}

/** Inserts the student + account rows in one transaction. */
function insertRegistration(array $data, string $passwordHash): int
{
    $pdo = db_connect();
    $pdo->beginTransaction();

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO tbl_students
                (id_no, lname, fname, mname, suffix, birth_date, contact_no, email)
             VALUES
                (:id_no, :lname, :fname, :mname, :suffix, :birth_date, :contact_no, :email)'
        );
        $stmt->bindValue(':id_no', $data['id_no'], PDO::PARAM_STR);
        $stmt->bindValue(':lname', $data['lname'], PDO::PARAM_STR);
        $stmt->bindValue(':fname', $data['fname'], PDO::PARAM_STR);
        bindNullable($stmt, ':mname', $data['mname'] ?? null);
        bindNullable($stmt, ':suffix', $data['suffix'] ?? null);
        $stmt->bindValue(':birth_date', $data['birth_date'], PDO::PARAM_STR);
        $stmt->bindValue(':contact_no', $data['contact_no'], PDO::PARAM_STR);
        bindNullable($stmt, ':email', $data['email'] ?? null);
        $stmt->execute();

        $studentId = (int) $pdo->lastInsertId();

        $stmt = $pdo->prepare(
            'INSERT INTO tbl_student_accounts (student_id, username, password_hash)
             VALUES (:student_id, :username, :password_hash)'
        );
        $stmt->bindValue(':student_id', $studentId, PDO::PARAM_INT);
        $stmt->bindValue(':username', $data['username'], PDO::PARAM_STR);
        $stmt->bindValue(':password_hash', $passwordHash, PDO::PARAM_STR);
        $stmt->execute();

        $pdo->commit();

        return $studentId;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

// --- Wizard state ---------------------------------------------------------
// Session keys: reg_data (values entered so far), reg_completed (highest
// validated step), reg_step (current step), csrf_token (POST protection),
// reg_success (one-time flash shown after a successful registration).

if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$data = is_array($_SESSION['reg_data'] ?? null) ? $_SESSION['reg_data'] : [];
$completed = (int) ($_SESSION['reg_completed'] ?? 0);
$errors = [];
$generalError = '';
$success = null;

$maxStep = $completed >= 3 ? 4 : $completed + 1;
$step = (int) ($_GET['step'] ?? $_SESSION['reg_step'] ?? 1);
$step = max(1, min($step, $maxStep));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Every POST must present the CSRF token issued with the form.
    $tokenOk = isset($_POST['csrf_token'], $_SESSION['csrf_token'])
        && is_string($_POST['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']);

    if (!$tokenOk) {
        $generalError = 'Your session has expired. Please start the registration again.';
        $data = [];
        $completed = 0;
        $step = 1;
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    } else {
        $postedStep = max(1, min((int) ($_POST['step'] ?? 1), $maxStep));
        $action = (string) ($_POST['action'] ?? 'next');

        // Keep whatever was typed on this step (except passwords).
        foreach (REG_STEP_FIELDS[$postedStep] ?? [] as $field) {
            $data[$field] = trim((string) ($_POST[$field] ?? ''));
        }

        if ($action === 'clear') {
            // Wipe everything entered so far and start over from step 1.
            $data = [];
            $completed = 0;
            $step = 1;
        } elseif ($action === 'back') {
            $step = max(1, $postedStep - 1);
        } elseif ($postedStep === 4) {
            // Review step: every previous step must be complete.
            $missingStep = null;
            if (empty($data['id_no']) || empty($data['fname']) || empty($data['lname'])) {
                $missingStep = 1;
            } elseif (empty($data['birth_date']) || empty($data['contact_no'])) {
                $missingStep = 2;
            } elseif (empty($data['username']) || empty($data['password_hash'])) {
                $missingStep = 3;
            }

            if ($missingStep !== null) {
                $generalError = 'Please complete the highlighted step first.';
                $completed = $missingStep - 1;
                $step = $missingStep;
            } else {
                try {
                    insertRegistration($data, $data['password_hash']);
                    $_SESSION['reg_success'] = [
                        'id_no' => $data['id_no'],
                        'username' => $data['username'],
                    ];
                    $data = [];
                    $completed = 0;
                    // Persist the cleared state now: the redirect exits
                    // before the session is saved at the bottom.
                    $_SESSION['reg_data'] = [];
                    $_SESSION['reg_completed'] = 0;
                    $_SESSION['reg_step'] = 1;
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                    header('Location: register.php');
                    exit;
                } catch (PDOException $e) {
                    if ((string) $e->getCode() === '23000') {
                        // Unique key raced with another registration.
                        $message = $e->getMessage();
                        if (str_contains($message, 'id_no')) {
                            $step = 1;
                            $errors['id_no'] = 'This ID No. is already registered.';
                        } elseif (str_contains($message, 'email')) {
                            $step = 2;
                            $errors['email'] = 'This email address is already registered.';
                        } elseif (str_contains($message, 'username')) {
                            $step = 3;
                            $errors['username'] = 'This username is already taken.';
                        } else {
                            $step = 1;
                        }
                        $completed = $step - 1;
                        $generalError = 'One of your details is already registered. Please check the highlighted field.';
                    } else {
                        error_log('Registration failed: ' . $e->getMessage());
                        $step = 4;
                        $generalError = 'Registration is currently unavailable. Please try again later.';
                    }
                }
            }
        } else {
            $step = $postedStep;
            try {
                $errors = match ($postedStep) {
                    1 => validateStep1($data),
                    2 => validateStep2($data),
                    // Passwords are hashed/compared exactly as typed (no trim).
                    default => validateStep3(
                        $data,
                        (string) ($_POST['password'] ?? ''),
                        (string) ($_POST['confirm_password'] ?? '')
                    ),
                };
            } catch (PDOException $e) {
                error_log('Registration validation failed: ' . $e->getMessage());
                $errors = [];
                $generalError = 'We could not verify your details right now. Please try again later.';
            }

            if ($errors === [] && $generalError === '') {
                if ($postedStep === 3) {
                    $data['password_hash'] = password_hash((string) $_POST['password'], PASSWORD_DEFAULT);
                }
                $completed = max($completed, $postedStep);
                $step = $postedStep + 1;
            } elseif ($errors !== []) {
                $generalError = 'Please fix the highlighted fields below.';
            }
        }
    }
} elseif (isset($_SESSION['reg_success']) && is_array($_SESSION['reg_success'])) {
    $success = $_SESSION['reg_success'];
    unset($_SESSION['reg_success']);
}

$_SESSION['reg_data'] = $data;
$_SESSION['reg_completed'] = $completed;
$_SESSION['reg_step'] = $step;

// Render helpers: escaped values to repopulate inputs after a failed
// step, plus per-field error text. aria-describedby (in $describedBy)
// links each input to its error message for screen readers.
$val = static fn (string $field): string => e($data[$field] ?? '');
$fieldError = static function (string $field) use ($errors): string {
    if (!isset($errors[$field])) {
        return '';
    }
    return '<p class="field-error" id="err-' . e($field) . '">' . e($errors[$field]) . '</p>';
};
$invalid = static fn (string $field): string => isset($errors[$field]) ? ' is-invalid' : '';
$describedBy = static fn (string $field): string => isset($errors[$field]) ? ' aria-describedby="err-' . e($field) . '"' : '';

$reviewRows = [
    'ID No.' => $data['id_no'] ?? '',
    'First name' => $data['fname'] ?? '',
    'Middle name' => ($data['mname'] ?? '') !== '' ? $data['mname'] : '—',
    'Last name' => $data['lname'] ?? '',
    'Suffix' => ($data['suffix'] ?? '') !== '' ? $data['suffix'] : '—',
    'Birth date' => isset($data['birth_date']) && $data['birth_date'] !== ''
        ? (new DateTimeImmutable($data['birth_date']))->format('F j, Y')
        : '—',
    'Contact no.' => $data['contact_no'] ?? '',
    'Email' => ($data['email'] ?? '') !== '' ? $data['email'] : 'Not provided',
    'Username' => $data['username'] ?? '',
    'Password' => '••••••••',
];
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Baguio College of Technology | Student Registration</title>
    <link rel="icon" type="image/png" href="resources/images/logos/BCTLogo.png" />

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
    <link rel="stylesheet" href="resources/css/default.css?v=<?= filemtime(__DIR__ . '/resources/css/default.css') ?>" />
    <link rel="stylesheet" href="resources/css/style.css?v=<?= filemtime(__DIR__ . '/resources/css/style.css') ?>" />
    <link rel="stylesheet" href="resources/css/overrides.css?v=<?= filemtime(__DIR__ . '/resources/css/overrides.css') ?>" />
    <link rel="stylesheet" href="resources/css/animations.css?v=<?= filemtime(__DIR__ . '/resources/css/animations.css') ?>" />
</head>

<body class="page-register">
    <div class="bg-slideshow" id="bgSlideshow" aria-hidden="true">
        <div class="bg-slide bg-slide-1 active"></div>
        <div class="bg-slide bg-slide-2"></div>
        <div class="bg-slide bg-slide-3"></div>
    </div>

    <div class="bg-overlay" aria-hidden="true"></div>

    <main class="login-stage">
        <section class="login-panel" aria-labelledby="schoolName">
            <div class="panel-content">
                <header class="register-header">
                    <img class="register-seal" src="resources/images/logos/BCTLogo.png"
                        alt="Baguio College of Technology seal" />
                    <div class="register-heading">
                        <h1 style="color: var(--accent);"id="schoolName">Baguio College of Technology</h1>
                        <p>Leader in Technical Education since 1972</p>
                    </div>
                </header>

                <?php if ($success !== null): ?>
                    <!-- Shown once after a successful registration (the flash is consumed on render). -->
                    <div class="result-box success" role="status">
                        <span class="icon"><i class="fas fa-check-circle"></i></span>
                        <h2>Registration successful!</h2>
                        <p>
                            You are registered with ID No. <strong><?= e($success['id_no'] ?? '') ?></strong>
                            and username <strong><?= e($success['username'] ?? '') ?></strong>.
                            You can now log in with your ID No. or username and password.
                        </p>
                        <p style="margin-top: .75rem;">
                            <a href="LoginPage.html" data-transition>Go to Login</a>
                        </p>
                        <p style="margin-top: .5rem;">
                            <a href="register.php">Register another student</a>
                        </p>
                    </div>
                <?php else: ?>
                    <!-- Progress indicator: completed steps are clickable, upcoming ones are not. -->
                    <ol class="register-stepper" aria-label="Registration progress">
                        <?php foreach (REG_STEPS as $i => $meta): ?>
                            <?php $state = $i < $step ? 'is-complete' : ($i === $step ? 'is-current' : ''); ?>
                            <li class="<?= $state ?>">
                                <?php if ($i < $step || $i <= $completed): ?>
                                    <a class="stepper-link" href="register.php?step=<?= $i ?>">
                                <?php endif; ?>
                                <span class="stepper-num" aria-hidden="true">
                                    <?= $i < $step ? '<i class="fas fa-check"></i>' : $i ?>
                                </span>
                                <span class="stepper-label"<?= $i === $step ? ' aria-current="step"' : '' ?>>
                                    <?= e($meta['short']) ?>
                                </span>
                                <?php if ($i < $step || $i <= $completed): ?>
                                    </a>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ol>

                    <?php if ($generalError !== ''): ?>
                        <div class="result-box error form-alert" role="alert">
                            <span class="icon"><i class="fas fa-exclamation-circle"></i></span>
                            <?= e($generalError) ?>
                        </div>
                    <?php endif; ?>

                    <!-- One form for all steps; only the current step's fields are rendered below. -->
                    <form id="registerForm" class="register-form" action="register.php" method="POST" novalidate>
                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>" />
                        <input type="hidden" name="step" value="<?= $step ?>" />

                        <?php if ($step === 1): ?>
                            <!-- Step 1: student ID + name (tbl_students) -->
                            <div class="register-step-head">
                                <h2>Student Information</h2>
                                <p>Enter your student ID and full name exactly as they appear on your school records.</p>
                            </div>
                            <div class="register-grid register-step-grid">
                                <div class="register-field">
                                    <label class="field-label" for="regIdNo">ID No. <span class="required" aria-hidden="true">*</span></label>
                                    <input type="text" class="dark-input<?= $invalid('id_no') ?>" id="regIdNo" name="id_no"
                                        value="<?= $val('id_no') ?>" placeholder="e.g. 2026-0001" autocomplete="off"
                                        maxlength="32" required<?= $describedBy('id_no') ?> />
                                    <p class="field-hint">As printed on your school ID or registration form.</p>
                                    <?= $fieldError('id_no') ?>
                                </div>

                                <div class="register-field">
                                    <label class="field-label" for="regFirstName">First name <span class="required" aria-hidden="true">*</span></label>
                                    <input type="text" class="dark-input<?= $invalid('fname') ?>" id="regFirstName" name="fname"
                                        value="<?= $val('fname') ?>" placeholder="First name" autocomplete="given-name"
                                        maxlength="100" required<?= $describedBy('fname') ?> />
                                    <?= $fieldError('fname') ?>
                                </div>

                                <div class="register-field">
                                    <label class="field-label" for="regMiddleName">Middle name <span class="field-hint">(optional)</span></label>
                                    <input type="text" class="dark-input<?= $invalid('mname') ?>" id="regMiddleName" name="mname"
                                        value="<?= $val('mname') ?>" placeholder="Middle name" autocomplete="additional-name"
                                        maxlength="100"<?= $describedBy('mname') ?> />
                                    <?= $fieldError('mname') ?>
                                </div>

                                <div class="register-field name-with-suffix">
                                    <div class="name-with-suffix-main">
                                        <label class="field-label" for="regLastName">Last name <span class="required" aria-hidden="true">*</span></label>
                                        <input type="text" class="dark-input<?= $invalid('lname') ?>" id="regLastName" name="lname"
                                            value="<?= $val('lname') ?>" placeholder="Last name / Surname" autocomplete="family-name"
                                            maxlength="100" required<?= $describedBy('lname') ?> />
                                        <?= $fieldError('lname') ?>
                                    </div>
                                    <div class="name-with-suffix-side">
                                        <label class="field-label" for="regSuffix">Suffix</label>
                                        <select class="suffix-input" id="regSuffix" name="suffix" aria-label="Suffix">
                                            <option value=""<?= ($data['suffix'] ?? '') === '' ? ' selected' : '' ?>>—</option>
                                            <?php foreach (['Jr.', 'Sr.', 'II', 'III', 'IV'] as $suffixOption): ?>
                                                <option value="<?= e($suffixOption) ?>"<?= ($data['suffix'] ?? '') === $suffixOption ? ' selected' : '' ?>>
                                                    <?= e($suffixOption) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <?= $fieldError('suffix') ?>
                            </div>
                        <?php elseif ($step === 2): ?>
                            <!-- Step 2: birth date + contact details (tbl_students) -->
                            <div class="register-step-head">
                                <h2>Contact Details</h2>
                                <p>Your birth date and contact number are required. An email address is optional.</p>
                            </div>
                            <div class="register-grid register-step-grid">
                                <div class="register-field">
                                    <label class="field-label" for="regBirthDate">Birth date <span class="required" aria-hidden="true">*</span></label>
                                    <input type="date" class="dark-input<?= $invalid('birth_date') ?>" id="regBirthDate" name="birth_date"
                                        value="<?= $val('birth_date') ?>" autocomplete="bday" required<?= $describedBy('birth_date') ?> />
                                    <?= $fieldError('birth_date') ?>
                                </div>

                                <div class="register-field">
                                    <label class="field-label" for="regContactNo">Contact no. <span class="required" aria-hidden="true">*</span></label>
                                    <input type="tel" class="dark-input<?= $invalid('contact_no') ?>" id="regContactNo" name="contact_no"
                                        value="<?= $val('contact_no') ?>" placeholder="e.g. 0917 123 4567" autocomplete="tel"
                                        maxlength="25" required<?= $describedBy('contact_no') ?> />
                                    <?= $fieldError('contact_no') ?>
                                </div>

                                <div class="register-field">
                                    <label class="field-label" for="regEmail">Email <span class="field-hint">(optional)</span></label>
                                    <input type="email" class="dark-input<?= $invalid('email') ?>" id="regEmail" name="email"
                                        value="<?= $val('email') ?>" placeholder="you@example.com" autocomplete="email"
                                        maxlength="150"<?= $describedBy('email') ?> />
                                    <p class="field-hint">Leave blank if you have none. If provided, it must not be registered to another account.</p>
                                    <?= $fieldError('email') ?>
                                </div>
                            </div>
                        <?php elseif ($step === 3): ?>
                            <!-- Step 3: username + password (tbl_student_accounts) -->
                            <div class="register-step-head">
                                <h2>Account</h2>
                                <p>Choose a username and password for the student portal.</p>
                            </div>
                            <div class="register-grid register-step-grid">
                                <div class="register-field">
                                    <label class="field-label" for="regUsername">Username <span class="required" aria-hidden="true">*</span></label>
                                    <input type="text" class="dark-input<?= $invalid('username') ?>" id="regUsername" name="username"
                                        value="<?= $val('username') ?>" placeholder="Username" autocomplete="username"
                                        maxlength="60" required<?= $describedBy('username') ?> />
                                    <p class="field-hint">3–60 characters: letters, numbers, dots, dashes and underscores.</p>
                                    <?= $fieldError('username') ?>
                                </div>

                                <div class="register-field">
                                    <label class="field-label" for="regPassword">Password <span class="required" aria-hidden="true">*</span></label>
                                    <div class="dark-password<?= $invalid('password') ?>">
                                        <input type="password" id="regPassword" name="password" placeholder="Password"
                                            autocomplete="new-password" required<?= $describedBy('password') ?> />
                                        <button class="toggle-password" type="button" id="toggleRegPassword"
                                            aria-label="Toggle password visibility" aria-pressed="false">
                                            <i class="fas fa-eye" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                    <p class="field-hint">At least 8 characters.</p>
                                    <?= $fieldError('password') ?>
                                </div>

                                <div class="register-field">
                                    <label class="field-label" for="regConfirmPassword">Confirm password <span class="required" aria-hidden="true">*</span></label>
                                    <div class="dark-password<?= $invalid('confirm_password') ?>">
                                        <input type="password" id="regConfirmPassword" name="confirm_password"
                                            placeholder="Confirm password" autocomplete="new-password" required<?= $describedBy('confirm_password') ?> />
                                        <button class="toggle-password" type="button" id="toggleConfirmPassword"
                                            aria-label="Toggle password visibility" aria-pressed="false">
                                            <i class="fas fa-eye" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                    <?= $fieldError('confirm_password') ?>
                                </div>
                            </div>
                        <?php else: ?>
                            <!-- Step 4: review everything entered before confirming -->
                            <div class="register-step-head">
                                <h2>Review &amp; Confirm</h2>
                                <p>Check your details below. Go back to any step to correct them.</p>
                            </div>
                            <dl class="review-list">
                                <?php foreach ($reviewRows as $label => $value): ?>
                                    <div class="review-row">
                                        <dt><?= e($label) ?></dt>
                                        <dd><?= e($value) ?></dd>
                                    </div>
                                <?php endforeach; ?>
                            </dl>
                        <?php endif; ?>

                        <div class="register-actions<?= $step > 1 ? ' is-row' : '' ?>">
                            <?php if ($step > 1): ?>
                                <button type="submit" name="action" value="back" class="btn-back" formnovalidate>
                                    <i class="fas fa-arrow-left" aria-hidden="true"></i> Back
                                </button>
                            <?php endif; ?>
                            <?php if ($step === 4): ?>
                                <button type="submit" name="action" value="confirm" class="btn-signup">Confirm registration</button>
                            <?php else: ?>
                                <button type="submit" name="action" value="next" class="btn-signup">
                                    Next <i class="fas fa-arrow-right" aria-hidden="true"></i>
                                </button>
                            <?php endif; ?>
                        </div>

                        <div class="register-clear">
                            <button type="submit" name="action" value="clear" class="btn-clear-form" formnovalidate
                                onclick="return confirm('Clear all entered details and start over?');">
                                <i class="fas fa-eraser" aria-hidden="true"></i> Clear form
                            </button>
                        </div>
                    </form>

                    <p class="existing-account">
                        Already have an account? <a href="LoginPage.html" data-transition>Login</a>.
                    </p>
                <?php endif; ?>

                <p class="panel-footer">
                    &copy; 2026 Baguio College of Technology &middot; Student Portal
                </p>
            </div>
        </section>
    </main>

    <script src="resources/js/script.js?v=<?= filemtime(__DIR__ . '/resources/js/script.js') ?>"></script>
</body>

</html>
