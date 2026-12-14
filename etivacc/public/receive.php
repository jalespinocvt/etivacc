<?php
require __DIR__ . '/../app/bootstrap.php';
require_role(['ADMIN', 'BHW']);
require __DIR__ . '/../app/layout.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $vaccine = (int) ($_POST['vaccine_id'] ?? 0);
    $batch = trim($_POST['batch_number'] ?? '');
    $qty = (int) ($_POST['quantity'] ?? 0);
    $received = $_POST['received_date'] ?? date('Y-m-d');
    $expiry = $_POST['expiration_date'] ?? '';
    $manufactured = $_POST['manufacturing_date'] ?? null;
    $supplier = trim($_POST['source'] ?? '');
    $unitCost = (float) ($_POST['unit_cost'] ?? 0);
    $remarks = trim($_POST['remarks'] ?? '');

    if (
        !$vaccine ||
        $batch === '' ||
        $qty <= 0 ||
        $unitCost < 0 ||
        $expiry === '' ||
        $expiry < $received
    ) {
        flash('error', 'Provide a vaccine, unique batch number, positive whole-number quantity, and valid expiration date.');
        redirect('receive.php');
    }

    $pdo = null;

    try {
        $pdo = db();
        $pdo->beginTransaction();

        // Confirm that the selected vaccine exists and is active.
        $q = $pdo->prepare('SELECT id FROM vaccines WHERE id = ? AND active = 1 FOR UPDATE');
        $q->execute([$vaccine]);

        if (!$q->fetch()) {
            throw new RuntimeException('Select an active vaccine.');
        }

        // Create the batch and record its opening stock balance.
        $q = $pdo->prepare(
            'INSERT INTO batches (
                vaccine_id,
                batch_number,
                manufacturing_date,
                received_date,
                expiration_date,
                quantity_received,
                remaining_doses,
                unit_cost,
                source,
                remarks
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $q->execute([
            $vaccine,
            $batch,
            $manufactured ?: null,
            $received,
            $expiry,
            $qty,
            $qty,
            $unitCost,
            $supplier,
            $remarks,
        ]);

        $batchId = (int) $pdo->lastInsertId();

        // Record the corresponding stock-in transaction.
        // There are seven placeholders after the literal 'stock_in'.
        $q = $pdo->prepare(
            "INSERT INTO transactions (
                type,
                vaccine_id,
                batch_id,
                quantity,
                transaction_date,
                reason,
                reference_no,
                user_id
            ) VALUES ('stock_in', ?, ?, ?, ?, ?, ?, ?)"
        );
        $q->execute([
            $vaccine,
            $batchId,
            $qty,
            $received,
            'Stock received',
            $batch,
            current_user()['id'],
        ]);

        $pdo->commit();

        audit('STOCK RECEIVED', 'batches', $batchId, "Received {$qty} doses; batch {$batch}");
        flash('success', 'Stock receipt recorded and batch balance updated.');
    } catch (Throwable $e) {
        if ($pdo instanceof PDO && $pdo->inTransaction()) {
            $pdo->rollBack();
        }

        // Keep the detailed error in the PHP error log, not in the user interface.
        error_log('Stock receipt error: ' . $e->getMessage());

        // MySQL error 1062 is a duplicate-key violation.
        if ($e instanceof PDOException && isset($e->errorInfo[1]) && (int) $e->errorInfo[1] === 1062) {
            flash('error', 'This batch number already exists for the selected vaccine. Enter a different batch number.');
        } elseif ($e instanceof RuntimeException) {
            flash('error', $e->getMessage());
        } else {
            flash('error', 'Unable to save stock receipt. Check the PHP error log and confirm that the accounting database migration has been applied.');
        }
    }

    redirect('receive.php');
}

$vaccines = db()->query('SELECT id, code, name FROM vaccines WHERE active = 1 ORDER BY code')->fetchAll();
page_header('Receive vaccine stock', 'receive');
?>
<div class="panel">
    <div class="panel-head">
        <h2>New stock receipt</h2>
        <span class="muted small">A batch and stock-in ledger entry will be created together.</span>
    </div>
    <div class="panel-body">
        <form method="post" data-confirm="Confirm this stock receipt? The quantity will be added to inventory.">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <div class="form-grid">
                <div class="field full">
                    <label>VACCINE / ANTIGEN *</label>
                    <select name="vaccine_id" required>
                        <option value="">Select vaccine</option>
                        <?php foreach ($vaccines as $v): ?>
                            <option value="<?= (int) $v['id'] ?>"><?= e($v['code'] . ' — ' . $v['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>BATCH / LOT NUMBER *</label>
                    <input name="batch_number" required maxlength="80">
                </div>
                <div class="field">
                    <label>QUANTITY RECEIVED (DOSES) *</label>
                    <input type="number" name="quantity" min="1" step="1" required>
                </div>
                <div class="field">
                    <label>UNIT COST PER DOSE (₱)</label>
                    <input type="number" name="unit_cost" min="0" step="0.0001" value="0">
                </div>
                <div class="field">
                    <label>DATE RECEIVED *</label>
                    <input type="date" name="received_date" value="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="field">
                    <label>EXPIRATION DATE *</label>
                    <input type="date" name="expiration_date" required>
                </div>
                <div class="field">
                    <label>MANUFACTURING DATE</label>
                    <input type="date" name="manufacturing_date">
                </div>
                <div class="field">
                    <label>SOURCE / SUPPLIER / DRR</label>
                    <input name="source" placeholder="Optional reference">
                </div>
                <div class="field full">
                    <label>REMARKS</label>
                    <textarea name="remarks" rows="2"></textarea>
                </div>
            </div>
            <div class="form-actions">
                <button class="btn">Review and save receipt</button>
                <a class="btn secondary" href="batches.php">Cancel</a>
            </div>
        </form>
    </div>
</div>
<?php page_footer(); ?>
