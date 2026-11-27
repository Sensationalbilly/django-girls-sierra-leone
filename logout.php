<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/config.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_ok()) { http_response_code(403); exit('Invalid logout request.'); }
// Signing out on purpose ends "keep me signed in" too. The account stays in this
// browser's account list so the person can sign back in with just their password.
remember_forget();
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time()-42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}
session_destroy();
session_start();
flash('success', 'You have signed out.');
header('Cache-Control: no-store, no-cache, must-revalidate');
redirect('login.php');
