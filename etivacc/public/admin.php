<?php
require __DIR__ . '/../app/bootstrap.php';
require_role(['ADMIN']);
require __DIR__ . '/../app/layout.php';
$modules = [
 ['Inventory dashboard','index.php','Overview and operational alerts'],
 ['Vaccine catalog','vaccines.php','Create and maintain vaccine records'],
 ['Batch inventory','batches.php','Review batch quantities and expiry dates'],
 ['Receive stock','receive.php','Record incoming vaccine stock'],
 ['Issue / use stock','issue.php','Record authorized stock issuance'],
 ['Wastage / adjustment','wastage.php','Record corrections with reasons'],
 ['Transaction ledger','transactions.php','Review stock movement history'],
 ['Stock alerts','alerts.php','Review low-stock and expiry alerts'],
 ['Reports','reports.php','Generate inventory reports'],
 ['Accounting','accounting.php','Inventory valuation, invoices, payments, and GL'],
 ['User accounts','users.php','Manage staff accounts and roles'],
 ['System configuration','settings.php','Manage facility settings, warehouses, UOM, numbering, integrations'],
 ['Audit trail','audit.php','Review who changed what and when'],
];
page_header('Administrator control center','admin');
?>
<div class="notice"><strong>Full administrator access:</strong> The ADMIN role can open every listed module for supervision and troubleshooting. Sensitive changes must still use the module's normal validation and confirmation workflow. Audit records and inventory transaction history remain append-only; the administrator cannot silently rewrite or erase historical records.</div>
<div class="stats"><div class="stat"><div class="label">Accessible modules</div><div class="value"><?= count($modules) ?></div><div class="note">Available to the ADMIN role</div></div><div class="stat"><div class="label">Active staff accounts</div><div class="value"><?= (int)db()->query('SELECT COUNT(*) FROM users WHERE active=1')->fetchColumn() ?></div><div class="note">Across assigned system roles</div></div><div class="stat"><div class="label">Audit events</div><div class="value"><?= (int)db()->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn() ?></div><div class="note">Recorded system activities</div></div><div class="stat"><div class="label">Access level</div><div class="value" style="font-size:21px">ADMIN</div><div class="note">Full module access</div></div></div>
<div class="panel"><div class="panel-head"><h2>All system modules</h2><span class="muted small">Select a module to inspect or troubleshoot</span></div><div class="module-grid"><?php foreach($modules as $m): ?><a class="module-card" href="<?= e($config['base_url'].'/'.$m[1]) ?>"><strong><?= e($m[0]) ?></strong><span><?= e($m[2]) ?></span><small>Open module →</small></a><?php endforeach; ?></div></div>
<div class="panel"><div class="panel-head"><h2>Administrative safeguards</h2></div><div class="panel-body"><ul class="admin-safeguards"><li>All administrator configuration and account changes are written to the audit trail.</li><li>Inventory transactions and audit records cannot be edited or deleted through the application.</li><li>Stock corrections require a recorded reason and remain visible in the transaction history.</li><li>Use a dedicated administrator account; do not share administrator credentials with routine inventory staff.</li></ul></div></div>
<?php page_footer(); ?>
