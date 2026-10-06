<?php
/**
 * index.php — Front controller.
 *
 * Boots the application and sends visitors where they belong:
 * authenticated users get the dashboard, everyone else the login page.
 */

require __DIR__ . '/../bootstrap.php';

redirect(auth()->isLoggedIn() ? 'dashboard.php' : 'login.php');
