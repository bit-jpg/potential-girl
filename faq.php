<?php

declare(strict_types=1);

/*
 * FAQ / Helper page: school facts from the BCT enrollment flyer
 * (programs, scholarships & discounts, college admission
 * requirements, no entrance examination) plus the draft FAQ
 * (address/contact details, Senior High School tracks, class
 * resumption date). Flyer wording wins where the two conflict.
 *
 * Informational only, so both tiers may view it: 'limited'
 * (pending enrollment) students get this page instead of the
 * settings.php bounce, since applicants need these answers most.
 * Native <details> accordions keep it usable without JS;
 * faq.js only adds keyword filtering.
 */

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

require_once __DIR__ . '/resources/php_scripts/dbconn.php';
require_once __DIR__ . '/resources/php_scripts/student_guard.php';
require_once __DIR__ . '/resources/php_scripts/settings_panel.php';

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Guard sends guests/no access to login; limited tier stays
// (informational FAQ, unlike settings.php).
$accessTier = student_guard();
$isLimited = $accessTier === 'limited';

// Drawer links mirror index.php; FAQ is live here.
$quickLinks = [
    ['icon' => 'fa-calendar-days', 'label' => 'Class Schedule', 'href' => '#'],
    ['icon' => 'fa-credit-card', 'label' => 'Payment', 'href' => '#'],
    ['icon' => 'fa-circle-question', 'label' => 'FAQ / Helper', 'href' => 'faq.php'],
    ['icon' => 'fa-star', 'label' => 'Grades', 'href' => '#'],
];

$todayLabel = date('l, F j, Y');
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <?= settings_init_script('student') ?>
    <title>FAQ / Helper | Baguio College of Technology</title>
    <link rel="icon" type="image/png" href="resources/images/logos/BCTLogo.png" />

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
    <link rel="stylesheet" href="resources/css/default.css?v=<?= filemtime(__DIR__ . '/resources/css/default.css') ?>" />
    <link rel="stylesheet" href="resources/css/dashboard.css?v=<?= is_file(__DIR__ . '/resources/css/dashboard.css') ? filemtime(__DIR__ . '/resources/css/dashboard.css') : 1 ?>" />
    <link rel="stylesheet" href="resources/css/settings.css?v=<?= is_file(__DIR__ . '/resources/css/settings.css') ? filemtime(__DIR__ . '/resources/css/settings.css') : 1 ?>" />
    <link rel="stylesheet" href="resources/css/faq.css?v=<?= is_file(__DIR__ . '/resources/css/faq.css') ? filemtime(__DIR__ . '/resources/css/faq.css') : 1 ?>" />
</head>

<body class="page-dashboard">
    <header class="dash-topbar">
        <div class="dash-topbar-left">
            <button class="dash-menu-btn" type="button" id="menuToggle"
                aria-label="Open navigation menu" aria-expanded="false" aria-controls="dashDrawer">
                <i class="fas fa-bars" aria-hidden="true"></i>
            </button>
        </div>

        <div class="dash-topbar-school">
            <span class="dash-school-text">
                <span class="dash-school-name">Baguio College of Technology</span>
                <span class="dash-school-motto">Leader in Technical Education since 1972</span>
            </span>
            <span class="seasonal-logo-frame"><img class="dash-school-logo" src="resources/images/logos/BCTLogo.png"
                alt="Baguio College of Technology seal" /></span>
        </div>
    </header>

    <div class="dash-scrim" id="dashScrim" hidden></div>

    <nav class="dash-drawer" id="dashDrawer" aria-label="Student portal navigation" aria-hidden="true" inert>
        <div class="dash-drawer-head">
            <span class="dash-drawer-title">Menu</span>
            <button class="dash-drawer-close" type="button" id="menuClose" aria-label="Close navigation menu">
                <i class="fas fa-xmark" aria-hidden="true"></i>
            </button>
        </div>

        <ul class="dash-drawer-links">
            <li>
                <a href="index.php">
                    <i class="fas fa-house" aria-hidden="true"></i> Home
                </a>
            </li>
            <?php foreach ($quickLinks as $link): ?>
                <li>
                    <a href="<?= e($link['href']) ?>"<?= $link['href'] === '#' ? ' class="quick-link-placeholder"' : '' ?><?= $link['label'] === 'FAQ / Helper' ? ' aria-current="page"' : '' ?>>
                        <i class="fas <?= e($link['icon']) ?>" aria-hidden="true"></i> <?= e($link['label']) ?>
                    </a>
                </li>
            <?php endforeach; ?>
            <?php if (!$isLimited): ?>
                <li>
                    <a href="settings.php">
                        <i class="fas fa-gear" aria-hidden="true"></i> Settings
                    </a>
                </li>
            <?php endif; ?>
        </ul>

        <div class="dash-drawer-foot">
            <a href="logout.php">
                <i class="fas fa-right-from-bracket" aria-hidden="true"></i> Log out
            </a>
        </div>
    </nav>

    <main class="dash-main">
        <section class="dash-welcome" aria-labelledby="faqHeading">
            <div class="dash-welcome-text">
                <h1 id="faqHeading">FAQ / Helper</h1>
            </div>
            <p class="dash-date">
                <i class="fas fa-calendar" aria-hidden="true"></i>
                <time datetime="<?= e(date('Y-m-d')) ?>"><?= e($todayLabel) ?></time>
            </p>
        </section>

        <div class="faq-page">
            <section class="faq-intro" aria-label="About Baguio College of Technology">
                <p>
                    Baguio College of Technology (BCT) is a technical and higher education
                    institution in Baguio City, founded in 1972. &ldquo;Leader in
                    Technological Education Since 1972.&rdquo; It offers Senior High School,
                    degree and associate programs, and TESDA accredited technical courses,
                    with <strong>no entrance examination</strong> for admission.
                </p>
            </section>

            <div class="faq-search">
                <label for="faqSearchInput">
                    <i class="fas fa-magnifying-glass" aria-hidden="true"></i> Search the FAQ
                </label>
                <input type="search" id="faqSearchInput" placeholder="e.g. scholarship, requirements, programs&hellip;"
                    autocomplete="off" />
                <p class="faq-search-hint">Tap a question to expand its answer.</p>
            </div>
            <p class="faq-no-results" id="faqNoResults" role="status" hidden>
                No questions match your search yet. Try another keyword, or contact the school below.
            </p>

            <h2 class="faq-group-title"><i class="fas fa-clipboard-check" aria-hidden="true"></i> Admission</h2>

            <details class="faq-item">
                <summary>Is there an entrance examination?</summary>
                <div class="faq-answer">
                    <p>No. BCT does <strong>not</strong> require an entrance examination for admission.</p>
                </div>
            </details>

            <details class="faq-item">
                <summary>What are the admission requirements for college freshmen?</summary>
                <div class="faq-answer">
                    <ul>
                        <li>Form 138 (Senior High School card: Grade 12)</li>
                        <li>Certificate of Good Moral Character</li>
                        <li>Photocopy of birth certificate</li>
                        <li>2 copies of 2&times;2 ID picture</li>
                    </ul>
                    <p>You will also be asked to complete an application form. Please confirm the latest checklist for your program with the school.</p>
                </div>
            </details>

            <details class="faq-item">
                <summary>What are the admission requirements for transferees?</summary>
                <div class="faq-answer">
                    <ul>
                        <li>Transfer credentials</li>
                        <li>True copy of grades</li>
                        <li>Certificate of Good Moral Character</li>
                        <li>Photocopy of birth certificate</li>
                        <li>2 copies of 2&times;2 ID picture</li>
                    </ul>
                </div>
            </details>

            <details class="faq-item">
                <summary>What are the requirements for Senior High School and TESDA applicants?</summary>
                <div class="faq-answer">
                    <ul>
                        <li>Form 138 (report card) or Senior High School transcript / Junior High School completion documents</li>
                        <li>Certificate of Good Moral Character</li>
                        <li>Photocopy of birth certificate</li>
                        <li>2&times;2 ID photos and a completed application form</li>
                    </ul>
                    <p>TESDA applicants may also be asked for a valid ID or barangay clearance, a health certificate, and a TESDA enrollment form.</p>
                </div>
            </details>

            <h2 class="faq-group-title"><i class="fas fa-graduation-cap" aria-hidden="true"></i> Programs and Courses</h2>

            <details class="faq-item">
                <summary>What programs and courses are offered?</summary>
                <div class="faq-answer">
                    <h3>Degree Courses (College)</h3>
                    <ul>
                        <li>B.S. Industrial Engineering</li>
                        <li>B.S. Computer Engineering</li>
                        <li>B.S. Information Technology</li>
                        <li>B.S. Industrial Technology: Major in Electronics or Electricity</li>
                        <li>B.S. Industrial Education: Major in Computer, Electronics or Electricity</li>
                    </ul>

                    <h3>Associate Courses (College)</h3>
                    <ul>
                        <li>Associate in Computer Technology</li>
                        <li>Associate in Electrical Technology</li>
                        <li>Associate in Electronics Technology</li>
                    </ul>

                    <h3>TESDA Registered Programs</h3>
                    <ul>
                        <li>Electrical Installation and Maintenance NC II</li>
                        <li>Electronic Products Assembly and Servicing NC II</li>
                    </ul>

                    <h3>Senior High School (Grades 11 to 12)</h3>
                    <ul>
                        <li><strong>Academic Track:</strong> STEM, HUMSS</li>
                        <li><strong>TVL Track (Industrial Arts):</strong> Electrical Installation &amp; Maintenance NC II; Electronic Products Assembly and Servicing NC II</li>
                        <li><strong>TVL Track (ICT):</strong> Computer Programming NC; Computer Systems Servicing NC</li>
                    </ul>
                </div>
            </details>

            <h2 class="faq-group-title"><i class="fas fa-tag" aria-hidden="true"></i> Scholarships &amp; Discounts</h2>

            <details class="faq-item">
                <summary>Are scholarships or discounts available?</summary>
                <div class="faq-answer">
                    <p>Yes. BCT offers the following scholarships and discounts, subject to eligibility:</p>

                    <h3>Academics</h3>
                    <ul>
                        <li>Any student who excels in academics in any semester may apply for a scholarship.</li>
                        <li>Honor students from High School may be granted scholarships and discounts depending on the classification and evaluation of the school attended.</li>
                    </ul>

                    <h3>Athletics</h3>
                    <ul>
                        <li>Deserving school athletes may be granted discounts.</li>
                    </ul>

                    <h3>Family Discounts</h3>
                    <ul>
                        <li>Brothers and/or sisters enrolled at the same time are granted a special discount of <strong>10% each</strong>.</li>
                    </ul>

                    <h3>Dependents of Classroom Teachers</h3>
                    <ul>
                        <li>Dependents of classroom teachers (public or private) are granted a <strong>10% discount</strong>.</li>
                    </ul>
                </div>
            </details>

            <h2 class="faq-group-title"><i class="fas fa-school" aria-hidden="true"></i> School Information</h2>

            <details class="faq-item">
                <summary>When do classes resume for the 2nd Semester (SY 2026 to 2027)?</summary>
                <div class="faq-answer">
                    <p>
                        Following the holiday break from
                        <time datetime="2026-12-23">December 23, 2026</time> to
                        <time datetime="2027-01-03">January 3, 2027</time>,
                        classes are scheduled to resume on
                        <time datetime="2027-01-04">January 4, 2027</time>.
                    </p>
                </div>
            </details>

            <details class="faq-item">
                <summary>How do I contact or visit BCT?</summary>
                <div class="faq-answer">
                    <ul class="faq-contact-list">
                        <li>
                            <i class="fas fa-location-dot" aria-hidden="true"></i>
                            <span><strong>Address:</strong> 37 Harrison Road, Baguio City, Philippines, 2600</span>
                        </li>
                        <li>
                            <i class="fas fa-phone" aria-hidden="true"></i>
                            <span><strong>Phone:</strong> <a href="tel:+63744242036">+63 74 424 2036</a></span>
                        </li>
                        <li>
                            <i class="fas fa-envelope" aria-hidden="true"></i>
                            <span><strong>Email:</strong> <a href="mailto:bctbaguio@gmail.com">bctbaguio@gmail.com</a></span>
                        </li>
                        <li>
                            <i class="fas fa-thumbs-up" aria-hidden="true"></i>
                            <span><strong>Website &amp; Updates:</strong> Visit the Baguio College of Technology website or the Baguio College of Technology Facebook page for current enrollment announcements.</span>
                        </li>
                    </ul>
                </div>
            </details>

            <h2 class="faq-group-title"><i class="fas fa-circle-question" aria-hidden="true"></i> Student Portal</h2>

            <details class="faq-item">
                <summary>My portal access is &ldquo;Pending&rdquo; / limited: what does that mean?</summary>
                <div class="faq-answer">
                    <p>
                        It means your enrollment is still pending: you have limited access
                        to the portal. Full access unlocks once the registrar finalizes
                        your enrollment to <em>Enrolled</em>. If your status stays pending, please
                        contact the school through the details above.
                    </p>
                </div>
            </details>
        </div>

        <footer class="dash-footer">
            &copy; <?= e(date('Y')) ?> Baguio College of Technology &middot; Student Portal
        </footer>
    </main>

    <script src="resources/js/dashboard.js?v=<?= is_file(__DIR__ . '/resources/js/dashboard.js') ? filemtime(__DIR__ . '/resources/js/dashboard.js') : 1 ?>"></script>
    <script data-settings-site="student" src="resources/js/settings.js?v=<?= is_file(__DIR__ . '/resources/js/settings.js') ? filemtime(__DIR__ . '/resources/js/settings.js') : 1 ?>"></script>
    <script src="resources/js/faq.js?v=<?= is_file(__DIR__ . '/resources/js/faq.js') ? filemtime(__DIR__ . '/resources/js/faq.js') : 1 ?>"></script>
</body>

</html>
