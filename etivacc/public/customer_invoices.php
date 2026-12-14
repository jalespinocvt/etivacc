<?php
require __DIR__ . '/../app/bootstrap.php';
require_role(['ADMIN', 'ACCOUNTANT']);

function customer_gl_account_id(string $code): int {
    $q = db()->prepare('SELECT id FROM gl_accounts WHERE account_code = ?');
    $q->execute([$code]);
    $id = $q->fetchColumn();
    if (!$id) {
        throw new RuntimeException('Missing general-ledger account ' . $code . '. Import database/accounting_schema.sql.');
    }
    return (int)$id;
}

function customer_post_journal(string $sourceType, int $sourceId, string $date, string $reference, string $description, array $lines): void {
    $pdo = db();
    $debit = 0.0;
    $credit = 0.0;
    foreach ($lines as $line) {
        $debit += round((float)$line[1], 2);
        $credit += round((float)$line[2], 2);
    }
    if (abs($debit - $credit) > 0.009) {
        throw new RuntimeException('The general-ledger entry is not balanced.');
    }

    $q = $pdo->prepare('INSERT INTO gl_journals (journal_date, source_type, source_id, reference_no, description, created_by) VALUES (?, ?, ?, ?, ?, ?)');
    $q->execute([$date, $sourceType, $sourceId, $reference, $description, current_user()['id']]);
    $journalId = (int)$pdo->lastInsertId();

    $q = $pdo->prepare('INSERT INTO gl_journal_lines (journal_id, account_id, debit, credit) VALUES (?, ?, ?, ?)');
    foreach ($lines as $line) {
        $q->execute([$journalId, customer_gl_account_id($line[0]), $line[1], $line[2]]);
    }
}

// Printable invoice view: customer_invoices.php?print=INVOICE_ID
if (isset($_GET['print'])) {
    $invoiceId = (int)$_GET['print'];
    $q = db()->prepare("SELECT ci.*, so.order_number, so.order_date, c.customer_name, c.contact_person, c.email, c.phone
        FROM customer_invoices ci
        JOIN sales_orders so ON so.id = ci.order_id
        JOIN customers c ON c.id = so.customer_id
        WHERE ci.id = ?");
    $q->execute([$invoiceId]);
    $invoice = $q->fetch();
    if (!$invoice) {
        http_response_code(404);
        exit('Invoice not found.');
    }
    $q = db()->prepare('SELECT soi.quantity, soi.unit_price, v.code, v.name FROM sales_order_items soi JOIN vaccines v ON v.id = soi.vaccine_id WHERE soi.order_id = ?');
    $q->execute([$invoice['order_id']]);
    $items = $q->fetchAll();
    $q = db()->prepare('SELECT COALESCE(SUM(amount), 0) FROM customer_payments WHERE invoice_id = ?');
    $q->execute([$invoiceId]);
    $paid = (float)$q->fetchColumn();
    $balance = (float)$invoice['subtotal'] - $paid;
    ?>
    <!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Invoice <?= e($invoice['invoice_number']) ?> | EtiVacc</title>
    <style>body{font:14px Arial,sans-serif;color:#172033;margin:32px auto;max-width:900px;padding:0 24px}.top{display:flex;justify-content:space-between;border-bottom:2px solid #243b63;padding-bottom:18px}.muted{color:#64748b}.meta{display:flex;justify-content:space-between;margin:28px 0}.box{padding:14px;background:#f4f7fb;border-radius:8px;min-width:42%}table{width:100%;border-collapse:collapse;margin-top:20px}th,td{padding:12px;border-bottom:1px solid #dbe2ea;text-align:left}th{background:#f4f7fb}.num{text-align:right}.totals{margin:20px 0 0 auto;width:300px}.totals div{display:flex;justify-content:space-between;padding:7px}.grand{font-size:18px;font-weight:bold;border-top:2px solid #243b63}.actions{margin:20px 0}.actions a,.actions button{padding:9px 14px;border:0;border-radius:6px;background:#243b63;color:white;text-decoration:none;cursor:pointer;margin-right:8px}@media print{body{margin:0 auto}.actions{display:none}}</style></head><body>
    <div class="actions"><button onclick="window.print()">Print invoice</button><a href="accounting.php?tab=customers">Back to accounting</a></div>
    <div class="top"><div><h1>ETIVACC</h1><div class="muted">Vaccine Inventory Management System</div><div class="muted">Barangay Health Center · Medicion I-B</div></div><div><h1>INVOICE</h1><strong><?= e($invoice['invoice_number']) ?></strong><div class="muted">Status: <?= e($invoice['status']) ?></div></div></div>
    <div class="meta"><div class="box"><strong>Bill to</strong><p><?= e($invoice['customer_name']) ?></p><?php if ($invoice['contact_person']): ?><div><?= e($invoice['contact_person']) ?></div><?php endif; ?><?php if ($invoice['email']): ?><div><?= e($invoice['email']) ?></div><?php endif; ?><?php if ($invoice['phone']): ?><div><?= e($invoice['phone']) ?></div><?php endif; ?></div><div class="box"><div><strong>Invoice date:</strong> <?= e($invoice['invoice_date']) ?></div><div><strong>Due date:</strong> <?= e($invoice['due_date']) ?></div><div><strong>Sales order:</strong> <?= e($invoice['order_number']) ?></div></div></div>
    <table><thead><tr><th>Item</th><th class="num">Quantity</th><th class="num">Unit price</th><th class="num">Line total</th></tr></thead><tbody><?php foreach ($items as $item): ?><tr><td><?= e($item['code'] . ' — ' . $item['name']) ?></td><td class="num"><?= number_format($item['quantity']) ?></td><td class="num">₱<?= number_format($item['unit_price'], 2) ?></td><td class="num">₱<?= number_format($item['quantity'] * $item['unit_price'], 2) ?></td></tr><?php endforeach; ?></tbody></table>
    <div class="totals"><div><span>Invoice total</span><strong>₱<?= number_format($invoice['subtotal'], 2) ?></strong></div><div><span>Payments received</span><strong>₱<?= number_format($paid, 2) ?></strong></div><div class="grand"><span>Balance due</span><span>₱<?= number_format($balance, 2) ?></span></div></div>
    <p class="muted" style="margin-top:48px">Thank you. Please quote the invoice number when making payment.</p></body></html>
    <?php
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $pdo = db();
    try {
        $pdo->beginTransaction();

        if ($action === 'customer') {
            $name = trim($_POST['customer_name'] ?? '');
            if ($name === '') throw new RuntimeException('Customer name is required.');
            $q = $pdo->prepare('INSERT INTO customers (customer_name, contact_person, email, phone) VALUES (?, ?, ?, ?)');
            $q->execute([$name, trim($_POST['contact_person'] ?? ''), trim($_POST['email'] ?? ''), trim($_POST['phone'] ?? '')]);
            audit('CUSTOMER CREATED', 'customers', (int)$pdo->lastInsertId(), $name);

        } elseif ($action === 'order') {
            $customerId = (int)($_POST['customer_id'] ?? 0);
            $vaccineId = (int)($_POST['vaccine_id'] ?? 0);
            $quantity = (int)($_POST['quantity'] ?? 0);
            $unitPrice = (float)($_POST['unit_price'] ?? -1);
            $orderNumber = trim($_POST['order_number'] ?? '');
            if (!$customerId || !$vaccineId || $quantity < 1 || $unitPrice < 0 || $orderNumber === '') {
                throw new RuntimeException('Enter a customer, vaccine, order number, positive quantity, and valid unit price.');
            }
            $q = $pdo->prepare('SELECT id FROM customers WHERE id = ?');
            $q->execute([$customerId]);
            if (!$q->fetchColumn()) throw new RuntimeException('Select a valid customer.');
            $q = $pdo->prepare('SELECT id FROM vaccines WHERE id = ? AND active = 1');
            $q->execute([$vaccineId]);
            if (!$q->fetchColumn()) throw new RuntimeException('Select an active vaccine.');

            $q = $pdo->prepare("INSERT INTO sales_orders (customer_id, order_number, order_date, status, notes, created_by) VALUES (?, ?, ?, 'OPEN', ?, ?)");
            $q->execute([$customerId, $orderNumber, $_POST['order_date'], trim($_POST['notes'] ?? ''), current_user()['id']]);
            $orderId = (int)$pdo->lastInsertId();
            $pdo->prepare('INSERT INTO sales_order_items (order_id, vaccine_id, quantity, unit_price) VALUES (?, ?, ?, ?)')->execute([$orderId, $vaccineId, $quantity, $unitPrice]);
            audit('SALES ORDER CREATED', 'sales_orders', $orderId, $orderNumber);

        } elseif ($action === 'invoice') {
            $orderId = (int)($_POST['order_id'] ?? 0);
            $q = $pdo->prepare("SELECT id, order_number FROM sales_orders WHERE id = ? AND status = 'OPEN' FOR UPDATE");
            $q->execute([$orderId]);
            $order = $q->fetch();
            if (!$order) throw new RuntimeException('Select an open sales order.');
            $q = $pdo->prepare('SELECT COALESCE(SUM(quantity * unit_price), 0) FROM sales_order_items WHERE order_id = ?');
            $q->execute([$orderId]);
            $total = (float)$q->fetchColumn();
            if ($total <= 0) throw new RuntimeException('The sales order total must be greater than zero before invoicing.');
            $invoiceNumber = trim($_POST['invoice_number'] ?? '');
            if ($invoiceNumber === '') throw new RuntimeException('Invoice number is required.');
            $invoiceDate = $_POST['invoice_date'] ?? '';
            $dueDate = $_POST['due_date'] ?? '';
            if (!$invoiceDate || !$dueDate || $dueDate < $invoiceDate) throw new RuntimeException('Enter valid invoice and due dates. The due date cannot be earlier than the invoice date.');

            $q = $pdo->prepare('INSERT INTO customer_invoices (order_id, invoice_number, invoice_date, due_date, subtotal, created_by) VALUES (?, ?, ?, ?, ?, ?)');
            $q->execute([$orderId, $invoiceNumber, $invoiceDate, $dueDate, $total, current_user()['id']]);
            $invoiceId = (int)$pdo->lastInsertId();
            $pdo->prepare("UPDATE sales_orders SET status = 'INVOICED' WHERE id = ?")->execute([$orderId]);
            customer_post_journal('CUSTOMER_INVOICE', $invoiceId, $invoiceDate, $invoiceNumber, 'Customer invoice ' . $invoiceNumber, [['1100', $total, 0], ['4000', 0, $total]]);
            audit('CUSTOMER INVOICE CREATED', 'customer_invoices', $invoiceId, $invoiceNumber . ' from order ' . $order['order_number']);

        } elseif ($action === 'payment') {
            $invoiceId = (int)($_POST['invoice_id'] ?? 0);
            $amount = round((float)($_POST['amount'] ?? 0), 2);
            if ($amount <= 0) throw new RuntimeException('Payment must be greater than zero.');
            $q = $pdo->prepare('SELECT id, invoice_number, invoice_date, subtotal FROM customer_invoices WHERE id = ? FOR UPDATE');
            $q->execute([$invoiceId]);
            $invoice = $q->fetch();
            if (!$invoice) throw new RuntimeException('Select a valid customer invoice.');
            $q = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM customer_payments WHERE invoice_id = ?');
            $q->execute([$invoiceId]);
            $alreadyPaid = (float)$q->fetchColumn();
            $balance = round((float)$invoice['subtotal'] - $alreadyPaid, 2);
            if ($balance <= 0) throw new RuntimeException('This invoice is already fully paid.');
            if ($amount > $balance + 0.001) throw new RuntimeException('Payment exceeds the outstanding invoice balance of ₱' . number_format($balance, 2) . '.');
            $paymentDate = $_POST['payment_date'] ?? '';
            if (!$paymentDate) throw new RuntimeException('Payment date is required.');
            $reference = trim($_POST['reference_no'] ?? '');
            $q = $pdo->prepare('INSERT INTO customer_payments (invoice_id, payment_date, amount, reference_no, created_by) VALUES (?, ?, ?, ?, ?)');
            $q->execute([$invoiceId, $paymentDate, $amount, $reference, current_user()['id']]);
            $paymentId = (int)$pdo->lastInsertId();
            $newPaid = round($alreadyPaid + $amount, 2);
            $status = $newPaid + 0.001 >= (float)$invoice['subtotal'] ? 'PAID' : 'PARTIAL';
            $pdo->prepare('UPDATE customer_invoices SET status = ? WHERE id = ?')->execute([$status, $invoiceId]);
            customer_post_journal('CUSTOMER_PAYMENT', $paymentId, $paymentDate, $reference, 'Receipt for invoice ' . $invoice['invoice_number'], [['1000', $amount, 0], ['1100', 0, $amount]]);
            audit('CUSTOMER PAYMENT RECORDED', 'customer_payments', $paymentId, 'Invoice ' . $invoice['invoice_number'] . '; amount ' . number_format($amount, 2));

        } else {
            throw new RuntimeException('Unknown customer invoicing action.');
        }

        $pdo->commit();
        flash('success', 'Customer transaction saved successfully. The corresponding journal entry was posted.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Customer invoicing error: ' . $e->getMessage());
        if ($e instanceof PDOException && isset($e->errorInfo[1]) && (int)$e->errorInfo[1] === 1062) {
            flash('error', 'That order number or invoice number already exists. Use a unique number.');
        } else {
            flash('error', $e->getMessage());
        }
    }
    redirect('customer_invoices.php');
}

require __DIR__ . '/../app/layout.php';
$customers = db()->query('SELECT id, customer_name FROM customers ORDER BY customer_name')->fetchAll();
$vaccines = db()->query('SELECT id, code, name FROM vaccines WHERE active = 1 ORDER BY code')->fetchAll();
$openOrders = db()->query("SELECT so.id, so.order_number, c.customer_name, (SELECT COALESCE(SUM(i.quantity * i.unit_price), 0) FROM sales_order_items i WHERE i.order_id = so.id) total FROM sales_orders so JOIN customers c ON c.id = so.customer_id WHERE so.status = 'OPEN' ORDER BY so.id DESC")->fetchAll();
$invoices = db()->query("SELECT ci.*, so.order_number, c.customer_name, (SELECT COALESCE(SUM(p.amount), 0) FROM customer_payments p WHERE p.invoice_id = ci.id) paid FROM customer_invoices ci JOIN sales_orders so ON so.id = ci.order_id JOIN customers c ON c.id = so.customer_id ORDER BY ci.id DESC")->fetchAll();
$payments = db()->query("SELECT cp.*, ci.invoice_number, c.customer_name FROM customer_payments cp JOIN customer_invoices ci ON ci.id = cp.invoice_id JOIN sales_orders so ON so.id = ci.order_id JOIN customers c ON c.id = so.customer_id ORDER BY cp.id DESC LIMIT 100")->fetchAll();
page_header('Customer invoicing & payments', 'accounting');
?>
<div class="account-tabs"><a class="selected" href="customer_invoices.php">Customer invoicing & payments</a><a href="accounting.php?tab=customers">Accounting customer tab</a><a href="accounting.php?tab=ledger">General ledger</a></div>
<div class="notice">Workflow: register the customer → create a sales order → generate its invoice → record one or more customer receipts. Invoice and receipt transactions are automatically posted to the general ledger. Sales orders do not deduct vaccine stock; use the authorized stock-issuance workflow separately.</div>
<div class="panel"><div class="panel-head"><h2>1. Register customer</h2></div><div class="panel-body"><form method="post" class="form-grid"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="customer"><div class="field"><label>Customer / recipient name *</label><input name="customer_name" required maxlength="180"></div><div class="field"><label>Contact person</label><input name="contact_person" maxlength="160"></div><div class="field"><label>Email</label><input name="email" type="email" maxlength="180"></div><div class="field"><label>Phone</label><input name="phone" maxlength="60"></div><div class="field full"><button class="btn">Save customer</button></div></form></div></div>
<div class="panel"><div class="panel-head"><h2>2. Create sales order</h2></div><div class="panel-body"><form method="post" class="form-grid"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="order"><div class="field"><label>Customer *</label><select name="customer_id" required><option value="">Select customer</option><?php foreach ($customers as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['customer_name']) ?></option><?php endforeach; ?></select></div><div class="field"><label>Order number *</label><input name="order_number" required maxlength="100" placeholder="SO-2026-001"></div><div class="field"><label>Order date *</label><input type="date" name="order_date" value="<?= date('Y-m-d') ?>" required></div><div class="field"><label>Vaccine / item *</label><select name="vaccine_id" required><?php foreach ($vaccines as $v): ?><option value="<?= (int)$v['id'] ?>"><?= e($v['code'] . ' — ' . $v['name']) ?></option><?php endforeach; ?></select></div><div class="field"><label>Quantity *</label><input type="number" name="quantity" min="1" step="1" required></div><div class="field"><label>Unit price (₱) *</label><input type="number" name="unit_price" min="0" step="0.01" required></div><div class="field full"><label>Notes</label><textarea name="notes" rows="2"></textarea></div><div class="field full"><button class="btn">Save sales order</button></div></form></div></div>
<div class="panel"><div class="panel-head"><h2>3. Generate invoice from sales order</h2></div><div class="panel-body"><form method="post" class="form-grid"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="invoice"><div class="field"><label>Open sales order *</label><select name="order_id" required><option value="">Select open order</option><?php foreach ($openOrders as $o): ?><option value="<?= (int)$o['id'] ?>"><?= e($o['order_number'] . ' · ' . $o['customer_name'] . ' · ₱' . number_format($o['total'], 2)) ?></option><?php endforeach; ?></select></div><div class="field"><label>Invoice number *</label><input name="invoice_number" required maxlength="100" placeholder="INV-2026-001"></div><div class="field"><label>Invoice date *</label><input type="date" name="invoice_date" value="<?= date('Y-m-d') ?>" required></div><div class="field"><label>Due date *</label><input type="date" name="due_date" value="<?= date('Y-m-d', strtotime('+30 days')) ?>" required></div><div class="field full"><button class="btn">Generate invoice & post receivable</button></div></form></div></div>
<div class="panel"><div class="panel-head"><h2>4. Record customer receipt / payment</h2></div><div class="panel-body"><form method="post" class="form-grid"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="payment"><div class="field"><label>Unpaid / partially paid invoice *</label><select name="invoice_id" required><option value="">Select invoice</option><?php foreach ($invoices as $i): $balance = round((float)$i['subtotal'] - (float)$i['paid'], 2); if ($balance > 0): ?><option value="<?= (int)$i['id'] ?>"><?= e($i['invoice_number'] . ' · ' . $i['customer_name'] . ' · balance ₱' . number_format($balance, 2)) ?></option><?php endif; endforeach; ?></select></div><div class="field"><label>Amount received (₱) *</label><input name="amount" type="number" min="0.01" step="0.01" required></div><div class="field"><label>Payment date *</label><input name="payment_date" type="date" value="<?= date('Y-m-d') ?>" required></div><div class="field"><label>Reference / OR number</label><input name="reference_no" maxlength="100" placeholder="OR-2026-001"></div><div class="field full"><button class="btn">Record receipt & post to ledger</button></div></form></div></div>
<div class="panel"><div class="panel-head"><h2>Customer invoice register</h2></div><div class="table-wrap"><table><thead><tr><th>Invoice</th><th>Sales order</th><th>Customer</th><th>Date</th><th>Due</th><th>Amount</th><th>Paid</th><th>Balance</th><th>Status</th><th>Action</th></tr></thead><tbody><?php foreach ($invoices as $i): $balance = round((float)$i['subtotal'] - (float)$i['paid'], 2); ?><tr><td><?= e($i['invoice_number']) ?></td><td><?= e($i['order_number']) ?></td><td><?= e($i['customer_name']) ?></td><td><?= e($i['invoice_date']) ?></td><td><?= e($i['due_date']) ?></td><td>₱<?= number_format($i['subtotal'], 2) ?></td><td>₱<?= number_format($i['paid'], 2) ?></td><td>₱<?= number_format($balance, 2) ?></td><td><?= e($i['status']) ?></td><td><a href="customer_invoices.php?print=<?= (int)$i['id'] ?>" target="_blank">View / print</a></td></tr><?php endforeach; ?><?php if (!$invoices): ?><tr><td colspan="10">No customer invoices recorded yet.</td></tr><?php endif; ?></tbody></table></div></div>
<div class="panel"><div class="panel-head"><h2>Customer receipts register</h2></div><div class="table-wrap"><table><thead><tr><th>Payment date</th><th>Receipt / reference</th><th>Invoice</th><th>Customer</th><th>Amount received</th></tr></thead><tbody><?php foreach ($payments as $p): ?><tr><td><?= e($p['payment_date']) ?></td><td><?= e($p['reference_no'] ?: '—') ?></td><td><?= e($p['invoice_number']) ?></td><td><?= e($p['customer_name']) ?></td><td>₱<?= number_format($p['amount'], 2) ?></td></tr><?php endforeach; ?><?php if (!$payments): ?><tr><td colspan="5">No customer receipts recorded yet.</td></tr><?php endif; ?></tbody></table></div></div>
<?php page_footer(); ?>
