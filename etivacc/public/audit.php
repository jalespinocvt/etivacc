<?php
require __DIR__ . '/../app/bootstrap.php';
require_role(['ADMIN']);
require __DIR__ . '/../app/layout.php';
$where=[]; $params=[];
if (!empty($_GET['username'])) { $where[]='username LIKE ?'; $params[]='%'.trim($_GET['username']).'%'; }
if (!empty($_GET['action'])) { $where[]='action LIKE ?'; $params[]='%'.trim($_GET['action']).'%'; }
if (!empty($_GET['entity'])) { $where[]='entity LIKE ?'; $params[]='%'.trim($_GET['entity']).'%'; }
if (!empty($_GET['from'])) { $where[]='created_at >= ?'; $params[]=$_GET['from'].' 00:00:00'; }
if (!empty($_GET['to'])) { $where[]='created_at <= ?'; $params[]=$_GET['to'].' 23:59:59'; }
$sql='SELECT * FROM audit_logs'.($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY created_at DESC LIMIT 500';
$q=db()->prepare($sql); $q->execute($params); $rows=$q->fetchAll();
$total=(int)db()->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();
page_header('Audit trail','audit');
?>
<div class="stats"><div class="stat"><div class="label">Total recorded events</div><div class="value"><?= number_format($total) ?></div><div class="note">Append-only audit history</div></div><div class="stat"><div class="label">Results shown</div><div class="value"><?= count($rows) ?></div><div class="note">Maximum 500 per search</div></div><div class="stat"><div class="label">Filtered view</div><div class="value" style="font-size:21px"><?= $where?'Yes':'No' ?></div><div class="note">Based on selected criteria</div></div><div class="stat"><div class="label">Integrity</div><div class="value" style="font-size:21px">READ ONLY</div><div class="note">Application cannot edit/delete entries</div></div></div>
<div class="panel"><div class="panel-head"><h2>Filter audit events</h2><span class="muted small">Who · What · When · Where</span></div><div class="panel-body"><form method="get" class="form-grid"><div class="field"><label>USERNAME</label><input name="username" value="<?= e($_GET['username']??'') ?>" placeholder="Search staff username"></div><div class="field"><label>ACTION</label><input name="action" value="<?= e($_GET['action']??'') ?>" placeholder="e.g. UPDATE, LOGIN, CREATE"></div><div class="field"><label>MODULE / RECORD TYPE</label><input name="entity" value="<?= e($_GET['entity']??'') ?>" placeholder="e.g. vaccines, users, batches"></div><div class="field"><label>DATE FROM</label><input type="date" name="from" value="<?= e($_GET['from']??'') ?>"></div><div class="field"><label>DATE TO</label><input type="date" name="to" value="<?= e($_GET['to']??'') ?>"></div><div class="form-actions" style="align-items:end"><button class="btn">Apply filters</button><a class="btn secondary" href="audit.php">Clear filters</a></div></form></div></div>
<div class="panel"><div class="panel-head"><h2>System activity history</h2><span class="muted small">Newest first · Maximum 500 matching records</span></div><div class="table-wrap"><table><thead><tr><th>Date / time</th><th>User</th><th>Action</th><th>Module / record</th><th>Record ID</th><th>Details</th><th>IP address</th></tr></thead><tbody><?php foreach($rows as $r): ?><tr><td><?= e(date('M d, Y h:i:s A',strtotime($r['created_at']))) ?></td><td><?= e($r['username']) ?></td><td><span class="badge"><?= e($r['action']) ?></span></td><td><?= e($r['entity']) ?></td><td><?= e($r['entity_id']??'—') ?></td><td><?= e($r['details']??'—') ?></td><td><?= e($r['ip_address']??'—') ?></td></tr><?php endforeach; ?><?php if(!$rows): ?><tr><td colspan="7" class="empty">No audit records match the selected filters.</td></tr><?php endif; ?></tbody></table></div></div>
<?php page_footer(); ?>
