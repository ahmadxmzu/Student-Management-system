<?php
declare(strict_types=1);

require_once __DIR__ . '/session.php';

require_once __DIR__ . '/functions.php';
$pageTitle = $pageTitle ?? 'Student Management System';
$activePage = $activePage ?? '';
$appName = 'Student Management System';
?>
<!doctype html>
<html lang="en" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle . ' | ' . $appName) ?></title>
    <link href="/Ahmad/css/style.css?v=20261121-advisor-assignment" rel="stylesheet">
    <link href="/Ahmad/css/editorial.css?v=20261121-risk-analytics" rel="stylesheet">
</head>
<body>
<div class="app-shell">
    <?php include __DIR__ . '/sidebar.php'; ?>
    <main class="main-content">
        <nav class="topbar glass-card">
            <button class="btn icon-btn d-lg-none" id="sidebarToggle" aria-label="Toggle navigation">
                <span class="plain-icon plain-icon-menu"></span>
            </button>
            <div class="page-heading">
                <p class="eyebrow mb-1">UTHM · Academic monitoring</p>
                <h1 class="page-title mb-0"><?= e($pageTitle) ?></h1>
            </div>
            <div class="topbar-actions">
                <div class="user-chip">
                    <span class="avatar" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="3.5"/><path d="M5.5 20c.5-3.5 2.7-5.3 6.5-5.3s6 1.8 6.5 5.3"/></svg></span>
                    <div class="profile-copy">
                        <strong><?= e(current_user()['name'] ?? 'Guest') ?></strong>
                        <small><?= e(current_user()['role'] ?? 'Visitor') ?></small>
                    </div>
                </div>
            </div>
        </nav>
        <section class="content-area">
