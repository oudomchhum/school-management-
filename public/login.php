<?php
/**
 * login.php — the AUTHENTICATION entry point.
 */
require __DIR__ . '/../bootstrap.php';

if (auth()->isLoggedIn()) {
    redirect('dashboard.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    if ($username === '' || $password === '') {
        $error = 'Please fill in both fields.';
    } elseif (auth()->login($username, $password)) {
        // Arrived by scanning the staff QR code? Send the user back to
        // the check-in page instead of the dashboard (flag is set by
        // qr_checkin.php when it sees a valid scan token).
        if (!empty($_SESSION['qr_after_login'])) {
            unset($_SESSION['qr_after_login']);
            redirect('qr_checkin.php');
        }
        redirect('dashboard.php');
    } else {
        // One generic message for every failure (wrong credentials,
        // locked account, inactive account) so attackers can't use the
        // error text to enumerate accounts or lockout state.
        $error = 'Invalid username or password.';
    }
}

// Check if user was logged out due to session timeout
if (isset($_SESSION['session_timed_out']) && $_SESSION['session_timed_out'] === true) {
    $error = 'Your session has expired due to inactivity. Please log in again.';
    unset($_SESSION['session_timed_out']);
}

$lang = function_exists('current_lang') ? current_lang() : 'km';
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" data-lang="<?= e($lang) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(__('Login')) ?> · <?= e(school()) ?></title>
<link rel="icon" type="image/png" href="<?= e(school('logo')) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Battambang:wght@400;700&family=Inter:wght@400;500;600;700&family=Kantumruy+Pro:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/style.css?v=<?= @filemtime(PUBLIC_PATH . '/assets/css/style.css') ?: date('Ymd') ?>">
</head>
<body class="login-body lang-<?= e($lang) ?>">
    <div class="login-shell">
        <div class="login-card">
            <div class="login-topbar">
                <span class="login-badge-pill">
                    <?= sms_icon('shield-check', 14) ?>
                    <span>School Portal</span>
                </span>
                <div class="lang-switch" role="group" aria-label="Language switcher" data-no-i18n>
                    <button type="button" class="lang-btn <?= $lang === 'km' ? 'active' : '' ?>" data-set-lang="km">ខ្មែរ</button>
                    <button type="button" class="lang-btn <?= $lang === 'en' ? 'active' : '' ?>" data-set-lang="en">EN</button>
                </div>
            </div>

            <div class="login-brand">
                <div class="login-brand-logo">
                    <img src="<?= e(school('logo')) ?>" alt="<?= e(school('short')) ?> Logo">
                </div>
                <div class="login-brand-text">
                    <h1><?= e(school()) ?></h1>
                    <span class="login-kh-sub" data-no-i18n>ប្រព័ន្ធគ្រប់គ្រងសាលារៀន</span>
                </div>
            </div>

            <div class="login-welcome">
                <h2>Sign in</h2>
                <p>Sign in with your account</p>
            </div>

            <?php if ($error): ?>
                <div class="login-error" role="alert">
                    <?= sms_icon('alert-triangle', 16) ?>
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>
            <?php if (isset($_GET['error']) && $_GET['error'] === 'auth'): ?>
                <div class="login-error" role="alert">
                    <?= sms_icon('alert-triangle', 16) ?>
                    <span>Please sign in first.</span>
                </div>
            <?php endif; ?>

            <form method="post" class="login-form">
                <?= csrf_field() ?>
                <div class="field">
                    <label for="username">Username or email</label>
                    <div class="login-input-wrap">
                        <span class="login-input-icon"><?= sms_icon('user-round', 17) ?></span>
                        <input id="username" type="text" name="username" required autofocus
                               autocomplete="username"
                               placeholder="Enter username or email…"
                               value="<?= e($_POST['username'] ?? '') ?>">
                    </div>
                </div>
                <div class="field">
                    <label for="password">Password</label>
                    <div class="login-input-wrap">
                        <span class="login-input-icon"><?= sms_icon('key-round', 17) ?></span>
                        <input id="password" type="password" name="password" required
                               autocomplete="current-password"
                               placeholder="Enter password…">
                        <button type="button" class="login-pwd-toggle" id="toggleLoginPwd" aria-label="Show password" title="Show password">
                            <span>Show</span>
                        </button>
                    </div>
                </div>
                <button class="btn login-submit-btn" type="submit">
                    <span>Sign in</span>
                </button>
            </form>
        </div>
    </div>
    <script src="assets/js/i18n.js?v=<?= @filemtime(PUBLIC_PATH . '/assets/js/i18n.js') ?: date('Ymd') ?>"></script>
    <script>
    (function () {
        var pwdInput = document.getElementById('password');
        var toggleBtn = document.getElementById('toggleLoginPwd');
        if (pwdInput && toggleBtn) {
            toggleBtn.addEventListener('click', function () {
                var isPwd = pwdInput.type === 'password';
                pwdInput.type = isPwd ? 'text' : 'password';
                var span = toggleBtn.querySelector('span');
                if (span) {
                    span.__origText = isPwd ? 'Hide' : 'Show';
                    span.textContent = isPwd ? 'Hide' : 'Show';
                    if (window.SMS_I18N && window.SMS_I18N.refresh) {
                        window.SMS_I18N.refresh();
                    }
                }
            });
        }
    })();
    </script>
</body>
</html>
