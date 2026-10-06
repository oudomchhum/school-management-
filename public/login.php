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
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Login · <?= e(school()) ?></title>
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="login-body">
    <div class="login-card">
        <h1 class="brand-mark"><?= sms_icon('globe', 26) ?> <?= e(school()) ?></h1>
        <p>Sign in with your account</p>
        <?php if ($error): ?><div class="login-error"><?= e($error) ?></div><?php endif; ?>
        <?php if (isset($_GET['error']) && $_GET['error'] === 'auth'): ?>
            <div class="login-error">Please sign in first.</div>
        <?php endif; ?>
        <form method="post">
            <?= csrf_field() ?>
            <div class="field">
                <label for="username">Username or email</label>
                <input id="username" type="text" name="username" required autofocus
                       value="<?= e($_POST['username'] ?? '') ?>">
            </div>
            <div class="field">
                <label for="password">Password</label>
                <input id="password" type="password" name="password" required>
            </div>
            <button class="btn" type="submit">Sign in</button>
        </form>
    </div>
</body>
</html>
