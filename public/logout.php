<?php
/**
 * logout.php — destroy the session and return to the login page.
 */
require __DIR__ . '/../bootstrap.php';

auth()->logout();
redirect('login.php');
