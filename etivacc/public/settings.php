<?php
require __DIR__ . '/../app/bootstrap.php';
require_role(['ADMIN']);
require __DIR__ . '/../app/layout.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $pdo = db();
    try {
        $action = $_POST['action'] ?? '';
        if ($action === 'save_general') {
            $items = [
                'facility_name' => trim($_POST['facility_name'] ?? ''),
                'facility_address' => trim($_POST['facility_address'] ?? ''),
                'timezone' => trim($_POST['timezone'] ?? 'Asia/Manila'),
                'default_currency' => trim($_POST['default_currency'] ?? 'PHP'),
            ];
            foreach ($items as $key => $value) {
                $q = $pdo->prepare('INSERT INTO app_settings(setting_key,setting_value,updated_by) VALUES(?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by=VALUES(updated_by)');
                $q->execute([$key, $value, current_user()['id']]);
            }
            audit('CONFIG UPDATE','app_settings',null,'Updated facility and regional settings');
            flash('success','General system settings saved.');
        } elseif ($action === 'add_warehouse') {
            $code = strtoupper(trim($_POST['warehouse_code'] ?? ''));
            $name = trim($_POST['warehouse_name'] ?? '');
            $location = trim($_POST['location'] ?? '');
            if (!$code || !$name) throw new RuntimeException('Warehouse code and name are required.');
            $pdo->prepare('INSERT INTO warehouses(warehouse_code,warehouse_name,location) VALUES(?,?,?)')->execute([$code,$name,$location]);
            audit('CREATE','warehouses',(int)$pdo->lastInsertId(),'Created warehouse '.$code);
            flash('success','Warehouse added.');
        } elseif ($action === 'add_uom') {
            $code = strtoupper(trim($_POST['unit_code'] ?? ''));
            $name = trim($_POST['unit_name'] ?? '');
            $desc = trim($_POST['description'] ?? '');
            if (!$code || !$name) throw new RuntimeException('Unit code and name are required.');
            $pdo->prepare('INSERT INTO units_of_measure(unit_code,unit_name,description) VALUES(?,?,?)')->execute([$code,$name,$desc]);
            audit('CREATE','units_of_measure',(int)$pdo->lastInsertId(),'Created unit '.$code);
            flash('success','Unit of measure added.');
        } elseif ($action === 'save_sequence') {
            $id = (int)($_POST['id'] ?? 0);
            $prefix = strtoupper(trim($_POST['prefix'] ?? ''));
            $next = max(1,(int)($_POST['next_number'] ?? 1));
            $padding = min(12,max(1,(int)($_POST['padding'] ?? 5)));
            if (!$prefix) throw new RuntimeException('Document prefix is required.');
            $pdo->prepare('UPDATE document_sequences SET prefix=?,next_number=?,padding=? WHERE id=?')->execute([$prefix,$next,$padding,$id]);
            audit('UPDATE','document_sequences',$id,'Updated document numbering sequence');
            flash('success','Document numbering updated.');
        } elseif ($action === 'save_integration') {
            $id = (int)($_POST['id'] ?? 0);
            $endpoint = trim($_POST['endpoint_url'] ?? '');
            if ($endpoint !== '' && !filter_var($endpoint,FILTER_VALIDATE_URL)) throw new RuntimeException('Enter a valid integration endpoint URL.');
            $enabled = isset($_POST['enabled']) ? 1 : 0;
            $status = $enabled ? 'PENDING TEST' : 'NOT CONFIGURED';
            $notes = trim($_POST['notes'] ?? '');
            $pdo->prepare('UPDATE integration_settings SET endpoint_url=?,enabled=?,connection_status=?,notes=?,updated_by=? WHERE id=?')->execute([$endpoint ?: null,$enabled,$status,$notes,current_user()['id'],$id]);
            audit('INTEGRATION CONFIG UPDATE','integration_settings',$id,'Updated integration settings; connection test still required');
            flash('success','Integration settings saved. A connection adapter and successful test are still required for a live integration.');
        } else {
            throw new RuntimeException('Unknown configuration action.');
        }
    } catch (Throwable $e) {
        flash('error', $e instanceof PDOException ? 'Could not save. Check for duplicate codes or names.' : $e->getMessage());
    }
    redirect('settings.php');
}

$settings = db()->query('SELECT setting_key,setting_value FROM app_settings')->fetchAll(PDO::FETCH_KEY_PAIR);
$warehouses = db()->query('SELECT * FROM warehouses ORDER BY is_default DESC,warehouse_name')->fetchAll();
$units = db()->query('SELECT * FROM units_of_measure ORDER BY unit_name')->fetchAll();
$sequences = db()->query('SELECT * FROM document_sequences ORDER BY id')->fetchAll();
$integrations = db()->query('SELECT * FROM integration_settings ORDER BY integration_name')->fetchAll();
page_header('System configuration','settings');
?>
<div class="notice"><strong>Administrator control:</strong> Changes on this page are recorded in the audit trail. Integration entries are configuration placeholders until the relevant API/SMTP adapter and credentials are installed and tested.</div>
<div class="panel"><div class="panel-head"><h2>Facility and regional settings</h2><span class="muted small">System-wide defaults</span></div><div class="panel-body"><form method="post"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save_general"><div class="form-grid"><div class="field"><label>FACILITY NAME</label><input name="facility_name" value="<?= e($settings['facility_name'] ?? '') ?>" required></div><div class="field"><label>FACILITY ADDRESS</label><input name="facility_address" value="<?= e($settings['facility_address'] ?? '') ?>"></div><div class="field"><label>TIME ZONE</label><input name="timezone" value="<?= e($settings['timezone'] ?? 'Asia/Manila') ?>"></div><div class="field"><label>DEFAULT CURRENCY</label><select name="default_currency"><option value="PHP" <?= ($settings['default_currency'] ?? 'PHP')==='PHP'?'selected':'' ?>>PHP – Philippine Peso</option><option value="USD" <?= ($settings['default_currency'] ?? '')==='USD'?'selected':'' ?>>USD – US Dollar</option></select></div></div><div class="form-actions"><button class="btn">Save general settings</button></div></form></div></div>
<div class="panel"><div class="panel-head"><h2>Warehouse setup</h2><span class="muted small">Registered storage locations</span></div><div class="panel-body"><form method="post" class="form-grid"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="add_warehouse"><div class="field"><label>WAREHOUSE CODE</label><input name="warehouse_code" placeholder="e.g. MAIN" required></div><div class="field"><label>WAREHOUSE NAME</label><input name="warehouse_name" placeholder="Main Vaccine Storage" required></div><div class="field"><label>LOCATION / DESCRIPTION</label><input name="location"></div><div class="field" style="justify-content:end"><button class="btn">Add warehouse</button></div></form><div class="table-wrap" style="margin-top:14px"><table><thead><tr><th>Code</th><th>Warehouse</th><th>Location</th><th>Default</th><th>Status</th></tr></thead><tbody><?php foreach($warehouses as $w): ?><tr><td><?= e($w['warehouse_code']) ?></td><td><?= e($w['warehouse_name']) ?></td><td><?= e($w['location'] ?: '—') ?></td><td><?= $w['is_default']?'Yes':'No' ?></td><td><?= $w['active']?'Active':'Inactive' ?></td></tr><?php endforeach; ?></tbody></table></div></div></div>
<div class="panel"><div class="panel-head"><h2>Units of measure</h2><span class="muted small">Inventory quantity labels</span></div><div class="panel-body"><form method="post" class="form-grid"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="add_uom"><div class="field"><label>UNIT CODE</label><input name="unit_code" placeholder="DOSE" required></div><div class="field"><label>UNIT NAME</label><input name="unit_name" placeholder="Dose" required></div><div class="field"><label>DESCRIPTION</label><input name="description"></div><div class="field" style="justify-content:end"><button class="btn">Add unit</button></div></form><div class="table-wrap" style="margin-top:14px"><table><thead><tr><th>Code</th><th>Unit</th><th>Description</th><th>Status</th></tr></thead><tbody><?php foreach($units as $u): ?><tr><td><?= e($u['unit_code']) ?></td><td><?= e($u['unit_name']) ?></td><td><?= e($u['description'] ?: '—') ?></td><td><?= $u['active']?'Active':'Inactive' ?></td></tr><?php endforeach; ?></tbody></table></div></div></div>
<div class="panel"><div class="panel-head"><h2>Document numbering</h2><span class="muted small">Prefix, next number, and zero-padding</span></div><div class="table-wrap"><table><thead><tr><th>Document type</th><th>Prefix</th><th>Next number</th><th>Padding</th><th>Example</th><th>Save</th></tr></thead><tbody><?php foreach($sequences as $s): ?><tr><form method="post"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save_sequence"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><td><?= e($s['document_type']) ?></td><td><input style="max-width:90px" name="prefix" value="<?= e($s['prefix']) ?>" required></td><td><input style="max-width:110px" type="number" min="1" name="next_number" value="<?= (int)$s['next_number'] ?>"></td><td><input style="max-width:75px" type="number" min="1" max="12" name="padding" value="<?= (int)$s['padding'] ?>"></td><td><code><?= e($s['prefix'].str_pad((string)$s['next_number'],(int)$s['padding'],'0',STR_PAD_LEFT)) ?></code></td><td><button class="btn secondary">Save</button></td></form></tr><?php endforeach; ?></tbody></table></div></div>
<div class="panel"><div class="panel-head"><h2>Integrations</h2><span class="muted small">Endpoint registry and readiness</span></div><div class="panel-body"><?php foreach($integrations as $i): ?><form method="post" class="integration-row"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save_integration"><input type="hidden" name="id" value="<?= (int)$i['id'] ?>"><div class="form-grid"><div class="field"><label>INTEGRATION</label><input value="<?= e($i['integration_name']) ?>" disabled></div><div class="field"><label>ENDPOINT URL</label><input name="endpoint_url" value="<?= e($i['endpoint_url'] ?? '') ?>" placeholder="https://... (if applicable)"></div><div class="field"><label>NOTES</label><input name="notes" value="<?= e($i['notes'] ?? '') ?>"></div><div class="field"><label>ENABLE CONFIGURATION</label><label style="font-weight:400"><input type="checkbox" name="enabled" value="1" style="width:auto" <?= $i['enabled']?'checked':'' ?>> Enabled</label></div></div><div class="actions" style="align-items:center;margin-top:10px"><span class="badge"><?= e($i['connection_status']) ?></span><button class="btn secondary">Save integration settings</button></div></form><?php endforeach; ?></div></div>
<?php page_footer(); ?>
