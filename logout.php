<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/functions.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    ?>
    <!doctype html>
    <html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Sign out | UTHM Academic Monitoring</title>
        <link rel="stylesheet" href="/Ahmad/css/style.css?v=20261118-global-button-system">
        <link rel="stylesheet" href="/Ahmad/css/editorial.css?v=20261118-global-button-system">
    </head>
    <body>
        <main class="logout-confirmation">
            <p class="eyebrow">UTHM · Academic monitoring</p>
            <h1>Sign out</h1>
            <p>Choose the button below to end your session.</p>
            <form method="post" action="/Ahmad/logout.php">
                <?= csrf_field() ?>
                <button class="header-logout-button" type="submit">Sign out now</button>
                <a href="<?= e(role_home()) ?>">Return to dashboard</a>
            </form>
        </main>
    </body>
    </html>
    <?php
    exit;
}
verify_csrf_token();

$cookie = session_get_cookie_params();
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    setcookie(session_name(), '', [
        'expires' => time() - 42000,
        'path' => $cookie['path'],
        'domain' => $cookie['domain'],
        'secure' => $cookie['secure'],
        'httponly' => $cookie['httponly'],
        'samesite' => $cookie['samesite'] ?? 'Lax',
    ]);
}
session_destroy();
redirect('/Ahmad/login.php');
