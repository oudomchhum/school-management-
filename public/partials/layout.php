<?php
/**
 * partials/layout.php — shared chrome for every authenticated page.
 *
 * Usage:
 *   require __DIR__ . '/partials/layout.php';
 *   layout_start('Page title', 'module-key');
 *   ... page HTML ...
 *   layout_end();
 */

use App\Middleware\PermissionMiddleware;

/**
 * Sidebar definition: [module key, label, icon-name, page file].
 * Icons are bold inline SVGs rendered by sms_icon(); entries are
 * filtered against the role/permission matrix.
 */
function sms_nav(): array
{
    return [
        ['dashboard',    'Dashboard',          'home',            'dashboard.php'],
        ['students',     'Students',           'graduation-cap',  'students.php'],
        ['teachers',     'Teachers',           'presentation',    'teachers.php'],
        ['workers',      'Workers',            'wrench',          'workers.php'],
        ['parents',      'Parents',            'users',           'parents.php'],
        ['visitor_log',  'Visitor Log',        'file-text',       'visitors.php'],
        ['inquiries',    'Inquiries',          'clipboard-list',  'inquiries.php'],
        ['classes',      'Classes',            'school',          'classes.php'],
        ['subjects',     'Subjects',           'book-open',       'subjects.php'],
        ['enrollments',  'Enrollments',        'clipboard-list',  'enrollments.php'],
        ['schedules',    'Timetable',          'calendar',        'schedules.php'],
        ['attendance',   'Attendance',         'calendar-check',  'attendance.php'],
        ['staff_attendance', 'Staff Attendance', 'clock',          'staff_attendance.php'],
        ['qr_checkin',   'QR Check-In',        'calendar-check',  'qr_checkin.php'],
        ['staff_attendance', 'Staff QR Code',  'page',            'qr_code.php'],
        ['grades',       'Grades',             'award',           'grades.php'],
        ['reports',      'Reports',            'bar-chart-3',     'reports.php'],
        ['investor_report', 'Investor Report', 'trending-up',     'investor_report.php'],
        ['fees',         'Fees & Payments',    'credit-card',     'fees.php'],
        ['books',        'Book Store',         'library',         'books.php'],
        ['teacher_payments', 'Teacher Payments', 'banknote',      'teacher_payments.php'],
        ['school_payments', 'School Payments', 'wallet',         'school_payments.php'],
        ['transfers',    'Transfers',          'arrow-left-right', 'transfers.php'],
        ['notifications','Notifications',      'bell',            'notifications.php'],
        ['users',        'Users & Roles',      'key-round',       'users.php'],
        ['sms_logs',     'SMS Log',            'file-text',       'sms_logs.php'],
        ['settings',     'System Settings',    'pen-line',        'settings.php'],
        ['audit',        'Audit Log',          'scroll-text',     'audit.php'],
        ['backup',       'Backups',            'database',        'backup.php'],
        ['profile',      'My Profile',         'user-round',      'profile.php'],
    ];
}

function layout_start(string $title, string $module): void
{
    $user = auth()->user();
    $permissions = new PermissionMiddleware(auth());
    $unread = (new App\Controllers\NotificationController(db()))->unreadCount((int) $user['id']);

    // Students with an outstanding fee balance get a "!" on the Fees nav
    // item, so unpaid status follows them on every page.
    $feeAlert = false;
    if ($user['role'] === 'student' && $permissions->allows('fees')) {
        $sid = auth()->studentId();
        if ($sid !== null) {
            $sum = (new App\Models\FeeInvoice(db()))->studentSummary($sid);
            $feeAlert = (float) $sum['balance'] > 0.005;
        }
    }

    $current = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $flash = flash();
    $lang = function_exists('current_lang') ? current_lang() : 'km';
    ?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" data-lang="<?= e($lang) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(__($title)) ?> · <?= e(school()) ?></title>
<link rel="icon" type="image/png" href="<?= e(school('logo')) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Battambang:wght@400;700&family=Inter:wght@400;500;600;700&family=Kantumruy+Pro:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/style.css?v=<?= @filemtime(PUBLIC_PATH . '/assets/css/style.css') ?: date('Ymd') ?>">
</head>
<body class="lang-<?= e($lang) ?>">
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>
<aside class="sidebar" id="appSidebar">
    <div class="brand">
        <div class="brand-logo"><img src="<?= e(school('logo')) ?>" alt="<?= e(school('short')) ?> Logo"></div>
        <div class="brand-text">
            <span><?= e(school()) ?></span>
            <small data-no-i18n>ប្រព័ន្ធគ្រប់គ្រងសាលារៀន</small>
        </div>
    </div>
    <nav>
        <?php foreach (sms_nav() as [$key, $label, $icon, $page]):
            if (!$permissions->allows($key)) { continue; } ?>
        <a href="<?= e($page) ?>" class="<?= $page === $current ? 'active' : '' ?>">
            <span class="icon"><?= sms_icon($icon, 20) ?></span><span class="nav-label"><?= e($label) ?></span>
            <?php if ($key === 'notifications' && $unread > 0): ?>
                <span class="nav-badge"><?= (int) $unread ?></span>
            <?php endif; ?>
            <?php if ($key === 'fees' && $feeAlert): ?>
                <span class="nav-badge" title="You have outstanding school fees">!</span>
            <?php endif; ?>
        </a>
        <?php endforeach; ?>
    </nav>
    <div class="sidebar-footer">
        <span class="role-tag"><?= e(ucfirst($user['role'])) ?></span>
    </div>
</aside>
<div class="main">
    <header class="topbar">
        <div class="topbar-left">
            <button type="button" class="btn btn-outline btn-sm mobile-menu-btn" id="mobileMenuBtn" aria-label="Toggle menu">
                <?= sms_icon('menu', 18) ?>
            </button>
            <div>
                <h1><?= e($title) ?></h1>
            </div>
        </div>
        <div class="user-box">
            <div class="lang-switch" role="group" aria-label="Language switcher" data-no-i18n>
                <button type="button" class="lang-btn <?= $lang === 'km' ? 'active' : '' ?>" data-set-lang="km" title="ភាសាខ្មែរ (Khmer)">
                    ខ្មែរ
                </button>
                <button type="button" class="lang-btn <?= $lang === 'en' ? 'active' : '' ?>" data-set-lang="en" title="English">
                    EN
                </button>
            </div>
            <div class="user-meta">
                <strong data-no-i18n><?= e($user['full_name'] ?: $user['username']) ?></strong>
                <small data-no-i18n>@<?= e($user['username']) ?></small>
            </div>
            <a class="btn btn-outline btn-sm" href="logout.php">Logout</a>
        </div>
    </header>
    <?php if ($flash): ?>
        <div class="flash flash-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
    <?php endif; ?>
    <main class="content">
<?php
}

function layout_end(): void
{
    ?>
    </main>
    <footer class="footer">
        <span><?= e(school()) ?> — <span data-no-i18n>ប្រព័ន្ធគ្រប់គ្រងសាលារៀន · School Management System</span></span>
        <span class="muted" data-no-i18n>PHP <?= e(PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION) ?></span>
    </footer>
</div>
<script src="assets/js/i18n.js?v=<?= @filemtime(PUBLIC_PATH . '/assets/js/i18n.js') ?: date('Ymd') ?>"></script>
<script>
(function () {
    'use strict';

    // Mobile sidebar drawer toggle
    document.addEventListener('click', function (e) {
        var btn = e.target && e.target.closest ? e.target.closest('#mobileMenuBtn') : null;
        var backdrop = e.target && e.target.closest ? e.target.closest('#sidebarBackdrop') : null;
        var sidebar = document.getElementById('appSidebar');
        var bd = document.getElementById('sidebarBackdrop');
        if (btn && sidebar) {
            sidebar.classList.toggle('open');
            if (bd) { bd.classList.toggle('open', sidebar.classList.contains('open')); }
        } else if (backdrop && sidebar) {
            sidebar.classList.remove('open');
            if (bd) { bd.classList.remove('open'); }
        }
    });

    // Ancient browser without fetch/DOMParser → keep classic page loads.
    if (!('fetch' in window) || !('DOMParser' in window)) { return; }

    var FORM_NODES = ['INPUT', 'SELECT', 'TEXTAREA', 'BUTTON', 'OPTION'];
    var navId = 0; // guards against out-of-order responses when clicking quickly

    // Links that must keep doing a full-page load (downloads, prints, logout…).
    function isNormalNavigation(a) {
        var href = a.getAttribute('href');
        if (!href || href.charAt(0) === '#') { return true; }
        if (/^(javascript|mailto|tel):/i.test(href)) { return true; }
        if (a.target === '_blank' || a.hasAttribute('download')) { return true; }

        var url;
        try { url = new URL(a.href, window.location.href); } catch (e) { return true; }
        if (url.origin !== window.location.origin) { return true; } // external link

        var q = url.searchParams;
        if (q.has('export') || q.has('template') || q.has('download')) { return true; } // CSV / backup downloads
        if (q.has('edit')) { return true; } // CRUD edit pages load as real pages — the URL is the source of truth
        if (/logout\.php$/i.test(url.pathname)) { return true; } // session reset → real reload

        return false;
    }

    // Fetch a page, swap in its content/nav/title, and update the URL.
    function loadPage(url, push) {
        var id = ++navId;

        fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (res) {
                if (!res.ok) { throw new Error('HTTP ' + res.status); }
                var ct = res.headers.get('Content-Type') || '';
                if (ct.indexOf('text/html') === -1 && ct.indexOf('text/plain') === -1) {
                    throw new Error('non-html response'); // e.g. a download stream
                }
                return res.text();
            })
            .then(function (html) {
                if (id !== navId) { return; } // superseded by a newer click

                var doc = new DOMParser().parseFromString(html, 'text/html');
                var newMain = doc.querySelector('.main');
                var newNav  = doc.querySelector('.sidebar nav');
                var main    = document.querySelector('.main');
                var nav     = document.querySelector('.sidebar nav');
                var sidebar = document.querySelector('.sidebar');
                if (!newMain || !newNav || !main || !nav) {
                    throw new Error('missing layout'); // e.g. redirected to the login page
                }

                // Remember where the user was so we never throw them back to the top.
                var keepY   = window.pageYOffset || 0;
                var keepX   = window.pageXOffset || 0;
                var keepSid = sidebar ? sidebar.scrollTop : 0;

                nav.innerHTML  = newNav.innerHTML;   // fresh active state + badges
                main.innerHTML = newMain.innerHTML;  // title bar, flash, content, footer
                document.title = doc.title;

                // innerHTML never executes <script> blocks, so re-run any that
                // came with the new page (price prefill, reset-pwd prompt, …).
                var freshScripts = main.querySelectorAll('script');
                for (var i = 0; i < freshScripts.length; i++) {
                    var oldScript = freshScripts[i];
                    var newScript = document.createElement('script');
                    if (oldScript.src) { newScript.src = oldScript.src; }
                    else { newScript.textContent = oldScript.textContent; }
                    oldScript.parentNode.replaceChild(newScript, oldScript);
                }

                if (push) { history.pushState({ url: url }, '', url); }
                if (sidebar) { sidebar.classList.remove('open'); }
                var bd = document.getElementById('sidebarBackdrop');
                if (bd) { bd.classList.remove('open'); }
                if (window.SMS_I18N) { window.SMS_I18N.refresh(); }

                // Restore scroll, clamped so it can't overshoot a shorter page.
                var maxX = Math.max(0, document.documentElement.scrollWidth - window.innerWidth);
                var maxY = Math.max(0, document.documentElement.scrollHeight - window.innerHeight);
                window.scrollTo(Math.min(keepX, maxX), Math.min(keepY, maxY));
                if (sidebar) { sidebar.scrollTop = keepSid; }
            })
            .catch(function () {
                if (id !== navId) { return; }
                // Session expired, download headers, anything unexpected → fall back
                // to a classic full-page navigation.
                window.location.href = url;
            });
    }

    // 1) Clicking an in-app link → swap content without reloading the page.
    document.addEventListener('click', function (e) {
        if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) { return; }
        var target = e.target;
        var a = target && target.closest ? target.closest('a') : null;
        if (!a) { return; }
        if (FORM_NODES.indexOf(target.nodeName) !== -1) { return; } // controls inside a link
        if (isNormalNavigation(a)) { return; }

        e.preventDefault();
        loadPage(a.href, true);
    });

    // 2) GET filter/search forms also reload — do them without a page refresh.
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form || !form.matches || !form.matches('form')) { return; }
        if (form.method && form.method.toUpperCase() !== 'GET') { return; } // POST keeps normal reload

        var action;
        try { action = new URL(form.getAttribute('action') || window.location.href, window.location.href); }
        catch (err) { return; }
        if (action.origin !== window.location.origin) { return; }

        e.preventDefault();
        var params = new URLSearchParams(new FormData(form));
        action.search = params.toString();
        loadPage(action.href, true);
    });

    // 2b) Dropdowns with onchange="this.form.submit()" never fire the submit
    // event (programmatic submit), so they would still reload — catch them in
    // the capture phase and load the filtered page without a refresh.
    document.addEventListener('change', function (e) {
        var sel = e.target;
        if (!sel || sel.nodeName !== 'SELECT') { return; }
        var oc = sel.getAttribute('onchange') || '';
        if (oc.indexOf('form.submit') === -1) { return; } // e.g. fillSuggestion()

        var form = sel.form;
        if (!form || (form.method && form.method.toUpperCase() !== 'GET')) { return; }
        var action;
        try { action = new URL(form.getAttribute('action') || window.location.href, window.location.href); }
        catch (err) { return; }
        if (action.origin !== window.location.origin) { return; }

        e.stopPropagation(); // stop the inline onchange from calling form.submit()
        e.preventDefault();

        var params = new URLSearchParams(new FormData(form));
        action.search = params.toString();
        loadPage(action.href, true);
    }, true);

    // 3) Back / forward buttons keep working through the history API.
    window.addEventListener('popstate', function (e) {
        if (e.state && typeof e.state.url === 'string') {
            loadPage(e.state.url, false);
        } else {
            window.location.reload();
        }
    });
})();
</script>
</body>
</html>
<?php
}

/**
 * Small helper for <select> options.
 */
function select_options(array $rows, $valueField, $labelField, $selected = null): string
{
    $html = '';
    foreach ($rows as $row) {
        $value = (string) ($row[$valueField] ?? '');
        $label = (string) ($row[$labelField] ?? '');
        $html .= sprintf(
            '<option value="%s"%s>%s</option>',
            e($value),
            $selected !== null && (string) $selected === $value ? ' selected' : '',
            e($label)
        );
    }
    return $html;
}

/**
 * Big at-a-glance "have I paid the school or not?" banner from a
 * FeeInvoice::studentSummary() row. Four states:
 *   paid · partially paid · not paid yet · no invoices yet
 * (rendered with bold SVG status icons — check, warning, cross, info)
 */
function fee_status_banner(array $summary): string
{
    $status   = App\Models\FeeInvoice::overallStatusOf($summary);
    $paid     = max((float) $summary['paid'] - (float) $summary['refunded'], 0);
    $total    = (float) $summary['total'];
    $balance  = max((float) $summary['balance'], 0);
    $overdue  = $summary['next_due'] !== null && $summary['next_due'] < date('Y-m-d');
    $dueText  = $summary['next_due'] !== null ? ' · due ' . e((string) $summary['next_due']) : '';
    $overTag  = $overdue ? ' <span class="badge badge-danger">overdue</span>' : '';
    $link     = '<a class="btn" href="fees.php">Invoices &amp; receipts</a>';

    $banner = static function (string $css, string $icon, string $title, string $detail, string $btn) use ($link): string {
        return '<div class="pay-banner ' . $css . '" role="status">'
            . '<span class="pay-icon">' . $icon . '</span>'
            . '<div class="pay-text"><strong>' . $title . '</strong><span>' . $detail . '</span></div>'
            . $btn . '</div>';
    };

    return match ($status) {
        'paid'    => $banner('pay-paid', sms_icon('check-circle', 28, 'icon-success'), 'School fees fully paid',
                         'Paid ' . e(money($paid)) . ' of ' . e(money($total)) . ' — nothing outstanding. Thank you!',
                         '<a class="btn" href="fees.php">View receipts</a>'),
        'partial' => $banner('pay-partial' . ($overdue ? ' pay-overdue' : ''), sms_icon('alert-triangle', 28, 'icon-warning'), 'School fees partially paid' . $overTag,
                         'Paid ' . e(money($paid)) . ' of ' . e(money($total)) . ' · ' . e(money($balance)) . ' still outstanding' . $dueText,
                         $link),
        'unpaid'  => $banner('pay-unpaid' . ($overdue ? ' pay-overdue' : ''), sms_icon('x-circle', 28, 'icon-danger'), 'School fees not paid yet' . $overTag,
                         'Total due: ' . e(money($total)) . $dueText . ' — please pay at the school office.',
                         $link),
        default   => $banner('pay-none', sms_icon('info', 28, 'icon-info'), 'No fee invoices yet',
                         'The office will issue your invoices for the term.',
                         ''),
    };
}
