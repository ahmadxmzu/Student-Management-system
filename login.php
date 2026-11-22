<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/functions.php';
verify_csrf_token();

if (current_user()) {
    redirect(role_home());
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $role = $_POST['role'] ?? '';

    $stmt = db()->prepare('SELECT * FROM users WHERE username = ? AND role = ? LIMIT 1');
    $stmt->execute([$username, $role]);
    $user = $stmt->fetch();

    $storedHash = (string) ($user['password_hash'] ?? '');
    $isModernHash = $user && password_verify($password, $storedHash);
    $isLegacyHash = $user
        && preg_match('/^[a-f0-9]{64}$/i', $storedHash) === 1
        && hash_equals(strtolower($storedHash), hash('sha256', $password));

    if ($user && ($isModernHash || $isLegacyHash)) {
        if ($isLegacyHash || password_needs_rehash($storedHash, PASSWORD_DEFAULT)) {
            $rehash = db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
            $rehash->execute([password_hash($password, PASSWORD_DEFAULT), (int) $user['id']]);
        }
        session_regenerate_id(true);
        unset($_SESSION['_csrf_token']);
        $_SESSION['user'] = [
            'id' => (int) $user['id'],
            'name' => $user['name'],
            'username' => $user['username'],
            'role' => $user['role'],
            'student_id' => $user['student_id'] ? (int) $user['student_id'] : null,
        ];
        redirect(role_home());
    }

    $error = 'Invalid username, password, or role.';
}
?>
<!doctype html>
<html lang="en" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login | Student Management System</title>
    <link href="/Ahmad/css/style.css?v=20261118-global-button-system" rel="stylesheet">
    <link href="/Ahmad/css/editorial.css?v=20261118-global-button-system" rel="stylesheet">
    <style>
        :root {
            --login-primary: #8B1E3F;
            --login-secondary: #A3284D;
            --login-accent: #C0395B;
            --login-text: #1F2937;
            --login-border: #E5E7EB;
        }
        body.login-body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: clamp(24px, 5vw, 72px);
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Arial, sans-serif;
            color: var(--login-text);
            background:
                linear-gradient(rgba(26, 34, 38, .46), rgba(26, 34, 38, .46)),
                url("/Ahmad/assets/ptta-building.jpg") center 56% / cover fixed;
            position: relative;
            overflow-x: hidden;
        }
        .login-wrap {
            width: min(1160px, 100%);
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(360px, 440px);
            align-items: center;
            column-gap: clamp(44px, 8vw, 120px);
        }
        .login-brand {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            justify-content: center;
            gap: 22px;
            margin: 0;
            color: #fff;
            text-align: left;
        }
        .login-logo { display: block; width: min(300px, 100%); height: auto; }
        .login-brand strong {
            display: block;
            max-width: 520px;
            font-size: clamp(2.4rem, 4.5vw, 4.5rem);
            line-height: .98;
            letter-spacing: -.035em;
            text-shadow: none;
        }
        .login-brand small {
            display: block;
            margin-top: 12px;
            color: #f2e8d8;
            opacity: 1;
            font-size: 1rem;
            letter-spacing: .015em;
        }
        .login-intro { max-width: 440px; margin: 0; color: #f3eee5; font-size: 1rem; line-height: 1.7; }
        .login-campus-note { display:flex; align-items:center; gap:13px; margin-top:8px; color:#f1e8dc; font-size:.72rem; letter-spacing:.13em; text-transform:uppercase; }
        .login-campus-note::before { content:""; width:42px; height:1px; background:#d6a184; }
        .login-card {
            position: relative;
            width: 100%;
            padding: 42px 40px 38px;
            border: 1px solid #ddcdbb;
            border-radius: 4px;
            background: #f5eee2;
            box-shadow: none;
            backdrop-filter: none;
            transition: none;
        }
        .login-card::before {
            display: none;
        }
        .login-card::after {
            display: none;
        }
        .login-card:hover {
            box-shadow: none;
        }
        .login-card-head { margin-bottom: 30px; text-align: left; }
        .login-card-head h2 {
            margin: 0;
            color: #642a30;
            font-family: 'Newsreader', Georgia, serif;
            font-size: 2.35rem;
            line-height: 1.1;
            font-weight: 600;
            letter-spacing: -.02em;
        }
        .login-card-head p {
            margin: 10px 0 0;
            color: #71665e;
            font-size: .92rem;
        }
        .login-form { position: relative; z-index: 1; display: grid; gap: 18px; }
        .form-label {
            display: block;
            margin-bottom: 8px;
            color: #493b37;
            font-size: .9rem;
            font-weight: 800;
        }
        .login-field {
            position: relative;
        }
        .field-icon {
            position: absolute;
            left: 16px;
            bottom: 14px;
            width: 20px;
            height: 20px;
            color: var(--login-primary);
            opacity: .78;
            pointer-events: none;
        }
        .field-icon svg {
            width: 20px;
            height: 20px;
            stroke: currentColor;
            stroke-width: 2;
            fill: none;
            stroke-linecap: round;
            stroke-linejoin: round;
        }
        .form-control, .form-select {
            width: 100%;
            height: 50px;
            border: 1px solid var(--login-border);
            border-radius: 4px;
            padding: 0 16px 0 48px;
            color: var(--login-text);
            background: #fbf7ef;
            font: inherit;
            outline: none;
            transition: border-color .2s ease, background-color .2s ease;
        }
        .form-control:hover, .form-select:hover {
            background: #fffaf2;
            border-color: #a8786c;
        }
        .form-control:focus, .form-select:focus {
            background: #fffaf2;
            border-color: var(--login-primary);
            box-shadow: 0 0 0 2px rgba(139, 30, 63, .12);
        }
        .btn-primary {
            width: 100%;
            border: 0;
            height: 52px;
            border-radius: 4px;
            padding: 0 1rem;
            color: #fff;
            background: var(--login-primary);
            font-size: 1rem;
            font-weight: 900;
            letter-spacing: .01em;
            cursor: pointer;
            box-shadow: none;
            transition: background-color .2s ease;
        }
        .btn-primary:hover {
            background: #6f3035;
        }
        .btn-primary:active {
            background: #57252a;
        }
        .alert-danger {
            padding: 12px;
            margin-bottom: 18px;
            border-radius: 12px;
            color: #991b1b;
            background: rgba(239, 68, 68, .12);
        }
        .login-legal {
            grid-column: 2;
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px 16px;
            margin: 16px 0 0;
            color: #f1e8dc;
        }
        .login-legal a { color: #fff4e5; }
        .login-legal span { color: #ead9c7; }
        @media (max-width: 820px) {
            body.login-body { padding: 30px 22px; }
            .login-wrap { max-width: 520px; grid-template-columns: 1fr; gap: 28px; }
            .login-brand { gap: 14px; }
            .login-logo { width: min(230px, 75%); }
            .login-brand strong { font-size: clamp(2rem, 8vw, 3rem); }
            .login-intro, .login-campus-note { display: none; }
            .login-card { padding: 34px 30px; }
            .login-legal { grid-column: 1; margin-top: -12px; }
        }
        @media (max-width: 480px) {
            body.login-body { padding: 22px 12px; }
            .login-card { padding: 28px 22px; }
            .login-card-head { margin-bottom: 22px; }
            .login-card-head h2 { font-size: 2rem; }
        }
    </style>
</head>
<body class="login-body">
<main class="login-wrap">
    <div class="login-brand">
        <img class="login-logo" src="/Ahmad/assets/uthm-logo.png" alt="Universiti Tun Hussein Onn Malaysia">
        <span>
            <strong>Academic Monitoring System</strong>
            <small>Student performance and records</small>
        </span>
        <p class="login-intro">Review academic results, follow progress over time, and stay connected to the support that helps students move forward.</p>
        <div class="login-campus-note">Universiti Tun Hussein Onn Malaysia</div>
    </div>
    <section class="login-card glass-card">
        <div class="login-card-head">
            <h2>Welcome back</h2>
            <p>Sign in to continue to your academic workspace.</p>
        </div>
        <?php if ($error): ?>
            <div class="alert alert-danger"><?= e($error) ?></div>
        <?php endif; ?>
        <form method="post" class="login-form">
            <?= csrf_field() ?>
            <div class="login-field user">
                <label class="form-label">Username</label>
                <span class="field-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><path d="M20 21a8 8 0 0 0-16 0"></path><circle cx="12" cy="8" r="4"></circle></svg>
                </span>
                <input type="text" name="username" class="form-control form-control-lg" required autofocus>
            </div>
            <div class="login-field lock">
                <label class="form-label">Password</label>
                <span class="field-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><rect x="5" y="10" width="14" height="10" rx="2"></rect><path d="M8 10V7a4 4 0 0 1 8 0v3"></path></svg>
                </span>
                <input type="password" name="password" class="form-control form-control-lg" required>
            </div>
            <div class="login-field role">
                <label class="form-label">Role</label>
                <span class="field-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><path d="M12 3l7 3v5c0 5-3 8-7 10-4-2-7-5-7-10V6l7-3z"></path><path d="M9 12l2 2 4-4"></path></svg>
                </span>
                <select name="role" class="form-select form-select-lg" required>
                    <option value="Academic Advisor">Academic Advisor</option>
                    <option value="Admin">Admin</option>
                    <option value="Student">Student</option>
                </select>
            </div>
            <button class="btn btn-primary btn-lg login-submit">Login</button>
        </form>
    </section>
    <nav class="login-legal"><a href="/Ahmad/demo.php">Explore the interactive preview</a><span><a href="/Ahmad/pages/privacy.php">Privacy</a> · <a href="/Ahmad/pages/terms.php">Terms</a></span></nav>
</main>
</body>
</html>
