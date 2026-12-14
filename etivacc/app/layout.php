
<?php
// Shared institutional layout. Include after bootstrap.php.
function page_header(string $title, string $active = ''): void {
    global $config;
    $u = current_user();
    $flash = get_flash();
    ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> | <?= e($config['app_name']) ?></title>
<link rel="stylesheet" href="<?= e($config['base_url']) ?>/assets/style.css">
<link rel="stylesheet" href="<?= e($config['base_url']) ?>/accounting.css">
</head>
<body>

<header class="topbar">
    <div class="brand">
        <div class="brand-mark">EV</div>
        <div>
            <strong>ETIVACC</strong>
            <small>Vaccine Inventory Management System</small>
        </div>
    </div>

    <div class="topbar-right">
        <span class="facility">Barangay Health Center · Medicion I-B</span>
        <span class="user-chip">
            <?= e($u['full_name'] ?? '') ?>
            <small><?= e($u['role'] ?? '') ?></small>
        </span>
        <a class="logout" href="<?= e($config['base_url']) ?>/logout.php">Sign out</a>
    </div>
</header>

<div class="shell">
<aside class="sidebar">

    <div class="nav-label">WORKSPACE</div>

    <a class="nav-link <?= $active==='dashboard'?'active':'' ?>" href="<?= e($config['base_url']) ?>/index.php">▦ <span>Dashboard</span></a>

    <a class="nav-link <?= $active==='vaccines'?'active':'' ?>" href="<?= e($config['base_url']) ?>/vaccines.php">▤ <span>Vaccine catalog</span></a>

    <a class="nav-link <?= $active==='batches'?'active':'' ?>" href="<?= e($config['base_url']) ?>/batches.php">▥ <span>Batch inventory</span></a>

    <a class="nav-link <?= $active==='receive'?'active':'' ?>" href="<?= e($config['base_url']) ?>/receive.php">＋ <span>Receive stock</span></a>

    <a class="nav-link <?= $active==='issue'?'active':'' ?>" href="<?= e($config['base_url']) ?>/issue.php">↗ <span>Issue / use stock</span></a>

    <a class="nav-link <?= $active==='transactions'?'active':'' ?>" href="<?= e($config['base_url']) ?>/transactions.php">☷ <span>Transaction ledger</span></a>

    <a class="nav-link <?= $active==='corrections'?'active':'' ?>" href="<?= e($config['base_url']) ?>/wastage.php">↘ <span>Wastage / adjustment</span></a>

    <a class="nav-link <?= $active==='alerts'?'active':'' ?>" href="<?= e($config['base_url']) ?>/alerts.php">⚑ <span>Stock alerts</span></a>

    <a class="nav-link <?= $active==='reports'?'active':'' ?>" href="<?= e($config['base_url']) ?>/reports.php">▧ <span>Reports</span></a>

    <?php if (in_array(($u['role'] ?? ''), ['ADMIN','ACCOUNTANT'], true)): ?>

        <a class="nav-link <?= $active==='accounting'?'active':'' ?>"
           href="<?= e($config['base_url']) ?>/accounting.php">
            ₱ <span>Accounting</span>
        </a>

        <a class="nav-link <?= $active==='customer_invoices'?'active':'' ?>"
           href="<?= e($config['base_url']) ?>/customer_invoices.php">
            ₱ <span>Customer Invoicing &amp; Payments</span>
        </a>

    <?php endif; ?>

    <?php if (($u['role'] ?? '') === 'ADMIN'): ?>

        <div class="nav-label nav-spaced">ADMINISTRATION</div>

        <a class="nav-link <?= $active==='admin'?'active':'' ?>" href="<?= e($config['base_url']) ?>/admin.php">▣ <span>Admin control center</span></a>

        <a class="nav-link <?= $active==='settings'?'active':'' ?>" href="<?= e($config['base_url']) ?>/settings.php">⚙ <span>System configuration</span></a>

        <a class="nav-link <?= $active==='users'?'active':'' ?>" href="<?= e($config['base_url']) ?>/users.php">♙ <span>User accounts</span></a>

        <a class="nav-link <?= $active==='audit'?'active':'' ?>" href="<?= e($config['base_url']) ?>/audit.php">⌕ <span>Audit trail</span></a>

    <?php endif; ?>

    <div class="sidebar-foot">
        Version 1.0 · Inventory module<br>
        For authorized health-center use
    </div>

</aside>

<main class="main">

    <div class="page-heading">
        <div>
            <div class="eyebrow">HEALTH CENTER OPERATIONS</div>
            <h1><?= e($title) ?></h1>
        </div>
        <div class="today"><?= date('l, F j, Y') ?></div>
    </div>

    <?php if ($flash): ?>
        <div class="alert <?= e($flash['type']) ?>">
            <?= e($flash['message']) ?>
        </div>
    <?php endif; ?>

<?php
}
