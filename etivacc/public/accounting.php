<?php
require __DIR__ . '/../app/bootstrap.php';
require_role(['ADMIN','ACCOUNTANT']);
require __DIR__ . '/../app/layout.php';

function gl_account_id(string $code): int {
    $q=db()->prepare('SELECT id FROM gl_accounts WHERE account_code=?'); $q->execute([$code]);
    $id=$q->fetchColumn(); if(!$id) throw new RuntimeException("Missing GL account {$code}. Run accounting_schema.sql."); return (int)$id;
}
function post_journal(string $sourceType,int $sourceId,string $date,string $ref,string $description,array $lines): void {
    $pdo=db(); $sumD=0.0; $sumC=0.0;
    foreach($lines as $l){$sumD+=round((float)$l[1],2);$sumC+=round((float)$l[2],2);}
    if(abs($sumD-$sumC)>0.009) throw new RuntimeException('Journal is not balanced.');
    $q=$pdo->prepare('INSERT INTO gl_journals(journal_date,source_type,source_id,reference_no,description,created_by) VALUES(?,?,?,?,?,?)');
    $q->execute([$date,$sourceType,$sourceId,$ref,$description,current_user()['id']]); $jid=(int)$pdo->lastInsertId();
    $q=$pdo->prepare('INSERT INTO gl_journal_lines(journal_id,account_id,debit,credit) VALUES(?,?,?,?)');
    foreach($lines as $l)$q->execute([$jid,gl_account_id($l[0]),$l[1],$l[2]]);
}
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf(); $action=$_POST['action']??'';
 try {
  $pdo=db(); $pdo->beginTransaction();
  if($action==='standard_cost'){
   $v=(int)$_POST['vaccine_id'];$cost=(float)$_POST['standard_cost'];if(!$v||$cost<0)throw new RuntimeException('Enter a valid standard cost.');
   $pdo->prepare('UPDATE vaccines SET standard_cost=? WHERE id=?')->execute([$cost,$v]);audit('STANDARD COST UPDATED','vaccines',$v,'Standard cost '.$cost);
  } elseif($action==='supplier_add'){
   $name=trim($_POST['supplier_name']??''); if($name==='')throw new RuntimeException('Supplier name is required.');
   $q=$pdo->prepare('INSERT INTO suppliers(supplier_name,contact_person,email,phone) VALUES(?,?,?,?)');
   $q->execute([$name,trim($_POST['contact_person']??''),trim($_POST['email']??''),trim($_POST['phone']??'')]);audit('SUPPLIER CREATED','suppliers',(int)$pdo->lastInsertId());
  } elseif($action==='supplier'){
   $supplier=(int)($_POST['supplier_id']??0); $tx=(int)($_POST['transaction_id']??0);
   $q=$pdo->prepare("SELECT t.*,b.unit_cost,v.name FROM transactions t LEFT JOIN batches b ON b.id=t.batch_id JOIN vaccines v ON v.id=t.vaccine_id WHERE t.id=? AND t.type='stock_in' FOR UPDATE");$q->execute([$tx]);$receipt=$q->fetch();
   if(!$supplier||!$receipt)throw new RuntimeException('Choose a valid supplier and an existing stock receipt.');
   $amount=(float)($_POST['amount']??0); if($amount<=0)throw new RuntimeException('Invoice amount must be greater than zero.');
   $q=$pdo->prepare('INSERT INTO supplier_invoices(supplier_id,transaction_id,invoice_number,invoice_date,due_date,amount,notes,created_by) VALUES(?,?,?,?,?,?,?,?)');
   $q->execute([$supplier,$tx,trim($_POST['invoice_number']),$_POST['invoice_date'],$_POST['due_date'],$amount,trim($_POST['notes']??''),current_user()['id']]);$id=(int)$pdo->lastInsertId();
   post_journal('SUPPLIER_INVOICE',$id,$_POST['invoice_date'],$_POST['invoice_number'],'Supplier invoice '.$_POST['invoice_number'],[['1200',$amount,0],['2000',0,$amount]]);
   $pdo->prepare('UPDATE batches SET unit_cost=? WHERE id=?')->execute([$amount/max(1,(int)$receipt['quantity']),$receipt['batch_id']]);
   audit('SUPPLIER INVOICE CREATED','supplier_invoices',$id,'Matched to stock receipt transaction '.$tx);
  } elseif($action==='customer'){
   $q=$pdo->prepare('INSERT INTO customers(customer_name,contact_person,email,phone) VALUES(?,?,?,?)');
   $q->execute([trim($_POST['customer_name']),trim($_POST['contact_person']??''),trim($_POST['email']??''),trim($_POST['phone']??'')]);audit('CUSTOMER CREATED','customers',(int)$pdo->lastInsertId());
  } elseif($action==='order'){
   $customer=(int)$_POST['customer_id'];$vaccine=(int)$_POST['vaccine_id'];$qty=(int)$_POST['quantity'];$price=(float)$_POST['unit_price'];
   if(!$customer||!$vaccine||$qty<1||$price<0)throw new RuntimeException('Complete the order fields with a positive quantity and valid price.');
   $number=trim($_POST['order_number']);$q=$pdo->prepare("INSERT INTO sales_orders(customer_id,order_number,order_date,notes,created_by) VALUES(?,?,?,?,?)");$q->execute([$customer,$number,$_POST['order_date'],trim($_POST['notes']??''),current_user()['id']]);$oid=(int)$pdo->lastInsertId();
   $pdo->prepare('INSERT INTO sales_order_items(order_id,vaccine_id,quantity,unit_price) VALUES(?,?,?,?)')->execute([$oid,$vaccine,$qty,$price]);audit('SALES ORDER CREATED','sales_orders',$oid,$number);
  } elseif($action==='invoice'){
   $oid=(int)$_POST['order_id'];$q=$pdo->prepare("SELECT so.*,SUM(i.quantity*i.unit_price) total FROM sales_orders so JOIN sales_order_items i ON i.order_id=so.id WHERE so.id=? AND so.status='OPEN' GROUP BY so.id FOR UPDATE");$q->execute([$oid]);$order=$q->fetch();
   if(!$order)throw new RuntimeException('Select an open sales order.');
   $number=trim($_POST['invoice_number']);$q=$pdo->prepare('INSERT INTO customer_invoices(order_id,invoice_number,invoice_date,due_date,subtotal,created_by) VALUES(?,?,?,?,?,?)');$q->execute([$oid,$number,$_POST['invoice_date'],$_POST['due_date'],$order['total'],current_user()['id']]);$iid=(int)$pdo->lastInsertId();
   $pdo->prepare("UPDATE sales_orders SET status='INVOICED' WHERE id=?")->execute([$oid]);
   post_journal('CUSTOMER_INVOICE',$iid,$_POST['invoice_date'],$number,'Customer invoice '.$number,[['1100',$order['total'],0],['4000',0,$order['total']]]);
   audit('CUSTOMER INVOICE CREATED','customer_invoices',$iid,$number);
  } elseif($action==='payment'){
   $iid=(int)$_POST['invoice_id'];$amount=(float)$_POST['amount'];if($amount<=0)throw new RuntimeException('Payment must be greater than zero.');
   $q=$pdo->prepare('SELECT ci.*,COALESCE((SELECT SUM(amount) FROM customer_payments WHERE invoice_id=ci.id),0) paid FROM customer_invoices ci WHERE ci.id=? FOR UPDATE');$q->execute([$iid]);$inv=$q->fetch();
   if(!$inv||$amount>(float)$inv['subtotal']-(float)$inv['paid']+0.001)throw new RuntimeException('Payment exceeds the outstanding invoice balance.');
   $pdo->prepare('INSERT INTO customer_payments(invoice_id,payment_date,amount,reference_no,created_by) VALUES(?,?,?,?,?)')->execute([$iid,$_POST['payment_date'],$amount,trim($_POST['reference_no']??''),current_user()['id']]);$pid=(int)$pdo->lastInsertId();
   $paid=(float)$inv['paid']+$amount;$status=$paid+0.001 >= (float)$inv['subtotal']?'PAID':'PARTIAL';$pdo->prepare('UPDATE customer_invoices SET status=? WHERE id=?')->execute([$status,$iid]);
   post_journal('CUSTOMER_PAYMENT',$pid,$_POST['payment_date'],trim($_POST['reference_no']??''),'Receipt for invoice '.$inv['invoice_number'],[['1000',$amount,0],['1100',0,$amount]]);
   audit('CUSTOMER PAYMENT RECORDED','customer_payments',$pid,'Invoice '.$inv['invoice_number']);
  } else throw new RuntimeException('Unknown accounting action.');
  $pdo->commit();flash('success','Accounting transaction saved and journal entry posted.');
 } catch(Throwable $e){if(db()->inTransaction())db()->rollBack();flash('error',$e instanceof PDOException?'Unable to save. Check required fields and ensure the invoice/order number is unique.':$e->getMessage());}
 redirect('accounting.php');
}
$tab=$_GET['tab']??'valuation';
$stock=db()->query("SELECT v.id,v.code,v.name,v.standard_cost,COALESCE(SUM(b.remaining_doses),0) qty,COALESCE(SUM(b.remaining_doses*b.unit_cost),0) fifo_value,COALESCE(SUM(b.remaining_doses*b.unit_cost)/NULLIF(SUM(b.remaining_doses),0),0) avg_cost FROM vaccines v LEFT JOIN batches b ON b.vaccine_id=v.id AND b.status='active' GROUP BY v.id ORDER BY v.code")->fetchAll();
$suppliers=db()->query('SELECT * FROM suppliers ORDER BY supplier_name')->fetchAll();
$receipts=db()->query("SELECT t.id,t.transaction_date,t.reference_no,v.code,v.name,t.quantity FROM transactions t JOIN vaccines v ON v.id=t.vaccine_id WHERE t.type='stock_in' ORDER BY t.id DESC LIMIT 100")->fetchAll();
$customers=db()->query('SELECT * FROM customers ORDER BY customer_name')->fetchAll();
$orders=db()->query("SELECT so.id,so.order_number,c.customer_name,SUM(i.quantity*i.unit_price) total FROM sales_orders so JOIN customers c ON c.id=so.customer_id JOIN sales_order_items i ON i.order_id=so.id WHERE so.status='OPEN' GROUP BY so.id ORDER BY so.id DESC")->fetchAll();
$invoices=db()->query("SELECT ci.*,c.customer_name,COALESCE(SUM(p.amount),0) paid FROM customer_invoices ci JOIN sales_orders so ON so.id=ci.order_id JOIN customers c ON c.id=so.customer_id LEFT JOIN customer_payments p ON p.invoice_id=ci.id GROUP BY ci.id ORDER BY ci.id DESC")->fetchAll();
$payable=db()->query("SELECT si.*,s.supplier_name FROM supplier_invoices si JOIN suppliers s ON s.id=si.supplier_id ORDER BY si.id DESC")->fetchAll();
$journals=db()->query("SELECT j.*,SUM(l.debit) debit,SUM(l.credit) credit FROM gl_journals j JOIN gl_journal_lines l ON l.journal_id=j.id GROUP BY j.id ORDER BY j.id DESC LIMIT 100")->fetchAll();
$vaccines=db()->query('SELECT id,code,name FROM vaccines WHERE active=1 ORDER BY code')->fetchAll();
page_header('Accounting module','accounting');
?>
<div class="account-tabs">
<a class="<?= $tab==='valuation'?'selected':'' ?>" href="?tab=valuation">Inventory valuation</a>
<a class="<?= $tab==='suppliers'?'selected':'' ?>" href="?tab=suppliers">Supplier invoices</a>
<a class="<?= $tab==='customers'?'selected':'' ?>" href="?tab=customers">Customer invoices & payments</a>
<a class="<?= $tab==='ledger'?'selected':'' ?>" href="?tab=ledger">General ledger</a>
</div>
<?php if($tab==='valuation'): ?>
<div class="notice">Valuation uses recorded batch unit costs. FIFO is presented as the value of remaining batch layers; average cost is the weighted average of remaining batch costs. Standard cost uses the standard cost configured per vaccine.</div>
<div class="panel"><div class="panel-head"><h2>Inventory valuation report</h2><span class="muted small">As of <?= date('M d, Y') ?></span></div><div class="table-wrap"><table><thead><tr><th>Antigen</th><th>Vaccine</th><th>Qty on hand</th><th>FIFO value</th><th>Weighted avg. cost / dose</th><th>Average value</th><th>Standard cost / dose</th><th>Standard value</th></tr></thead><tbody>
<?php foreach($stock as $r): ?><tr><td><?=e($r['code'])?></td><td><?=e($r['name'])?></td><td><?=number_format($r['qty'])?></td><td>₱<?=number_format($r['fifo_value'],2)?></td><td>₱<?=number_format($r['avg_cost'],4)?></td><td>₱<?=number_format($r['qty']*$r['avg_cost'],2)?></td><td>₱<?=number_format($r['standard_cost'],4)?></td><td>₱<?=number_format($r['qty']*$r['standard_cost'],2)?></td></tr><?php endforeach; ?>
</tbody></table></div></div>
<div class="panel"><div class="panel-head"><h2>Maintain standard cost</h2></div><div class="panel-body"><form method="post" class="form-grid"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="standard_cost"><div class="field"><label>Vaccine</label><select name="vaccine_id" required><?php foreach($vaccines as $v):?><option value="<?=$v['id']?>"><?=e($v['code'].' · '.$v['name'])?></option><?php endforeach;?></select></div><div class="field"><label>Standard cost per dose (₱)</label><input type="number" name="standard_cost" min="0" step="0.0001" required></div><div class="field full"><button class="btn">Save standard cost</button></div></form><p class="muted small">Batch unit costs are entered during stock receipt or updated when a supplier invoice is matched.</p></div></div>
<?php elseif($tab==='suppliers'): ?>
<div class="panel"><div class="panel-head"><h2>Supplier directory</h2></div><div class="panel-body"><form method="post" class="form-grid"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="supplier_add"><div class="field"><label>Supplier name</label><input name="supplier_name" required></div><div class="field"><label>Contact person</label><input name="contact_person"></div><div class="field"><label>Email</label><input name="email" type="email"></div><div class="field"><label>Phone</label><input name="phone"></div><div class="field full"><button class="btn">Save supplier</button></div></form></div></div>
<div class="panel"><div class="panel-head"><h2>Process supplier invoice · match to stock receipt</h2></div><div class="panel-body"><form method="post" class="form-grid"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="supplier"><div class="field"><label>Supplier</label><select name="supplier_id" required><option value="">Select supplier</option><?php foreach($suppliers as $sp):?><option value="<?=$sp['id']?>"><?=e($sp['supplier_name'])?></option><?php endforeach;?></select></div><div class="field"><label>Goods receipt / stock-in transaction</label><select name="transaction_id" required><option value="">Select receipt</option><?php foreach($receipts as $r):?><option value="<?=$r['id']?>">#<?=$r['id']?> · <?=e($r['code'].' '.$r['name'])?> · <?=e($r['transaction_date'])?> · <?=$r['quantity']?> doses</option><?php endforeach;?></select></div><div class="field"><label>Supplier invoice number</label><input name="invoice_number" required></div><div class="field"><label>Invoice amount (₱)</label><input name="amount" type="number" min="0.01" step="0.01" required></div><div class="field"><label>Invoice date</label><input name="invoice_date" type="date" value="<?=date('Y-m-d')?>" required></div><div class="field"><label>Due date</label><input name="due_date" type="date" value="<?=date('Y-m-d')?>" required></div><div class="field full"><label>Notes</label><textarea name="notes"></textarea></div><div class="field full"><button class="btn">Match receipt & record liability</button></div></form></div></div>
<div class="panel"><div class="panel-head"><h2>Accounts payable register</h2></div><div class="table-wrap"><table><thead><tr><th>Supplier</th><th>Invoice</th><th>Date</th><th>Due</th><th>Amount</th><th>Status</th></tr></thead><tbody><?php foreach($payable as $p):?><tr><td><?=e($p['supplier_name'])?></td><td><?=e($p['invoice_number'])?></td><td><?=e($p['invoice_date'])?></td><td><?=e($p['due_date'])?></td><td>₱<?=number_format($p['amount'],2)?></td><td><?=e($p['status'])?></td></tr><?php endforeach;?></tbody></table></div></div>
<?php elseif($tab==='customers'): ?>
<div class="panel"><div class="panel-head"><h2>Register customer</h2></div><div class="panel-body"><form method="post" class="form-grid"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="customer"><div class="field"><label>Customer / recipient name</label><input name="customer_name" required></div><div class="field"><label>Contact person</label><input name="contact_person"></div><div class="field"><label>Email</label><input name="email" type="email"></div><div class="field"><label>Phone</label><input name="phone"></div><div class="field full"><button class="btn">Save customer</button></div></form></div></div>
<div class="panel"><div class="panel-head"><h2>Create sales order</h2></div><div class="panel-body"><form method="post" class="form-grid"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="order"><div class="field"><label>Customer</label><select name="customer_id" required><option value="">Select</option><?php foreach($customers as $c):?><option value="<?=$c['id']?>"><?=e($c['customer_name'])?></option><?php endforeach;?></select></div><div class="field"><label>Order number</label><input name="order_number" required></div><div class="field"><label>Order date</label><input type="date" name="order_date" value="<?=date('Y-m-d')?>" required></div><div class="field"><label>Vaccine / item</label><select name="vaccine_id" required><?php foreach($vaccines as $v):?><option value="<?=$v['id']?>"><?=e($v['code'].' · '.$v['name'])?></option><?php endforeach;?></select></div><div class="field"><label>Quantity</label><input type="number" name="quantity" min="1" required></div><div class="field"><label>Unit price (₱)</label><input type="number" name="unit_price" min="0" step="0.01" required></div><div class="field full"><button class="btn">Save sales order</button></div></form></div></div>
<div class="panel"><div class="panel-head"><h2>Generate invoice from sales order</h2></div><div class="panel-body"><form method="post" class="form-grid"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="invoice"><div class="field"><label>Open sales order</label><select name="order_id" required><?php foreach($orders as $o):?><option value="<?=$o['id']?>"><?=e($o['order_number'].' · '.$o['customer_name'].' · ₱'.number_format($o['total'],2))?></option><?php endforeach;?></select></div><div class="field"><label>Invoice number</label><input name="invoice_number" required></div><div class="field"><label>Invoice date</label><input type="date" name="invoice_date" value="<?=date('Y-m-d')?>" required></div><div class="field"><label>Due date</label><input type="date" name="due_date" value="<?=date('Y-m-d')?>" required></div><div class="field full"><button class="btn">Generate invoice & post receivable</button></div></form></div></div>
<div class="panel"><div class="panel-head"><h2>Record customer payment</h2></div><div class="panel-body"><form method="post" class="form-grid"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="payment"><div class="field"><label>Invoice</label><select name="invoice_id" required><?php foreach($invoices as $i):if($i['status']!=='PAID'):?><option value="<?=$i['id']?>"><?=e($i['invoice_number'].' · '.$i['customer_name'].' · balance ₱'.number_format($i['subtotal']-$i['paid'],2))?></option><?php endif;endforeach;?></select></div><div class="field"><label>Payment amount (₱)</label><input name="amount" type="number" min="0.01" step="0.01" required></div><div class="field"><label>Payment date</label><input name="payment_date" type="date" value="<?=date('Y-m-d')?>" required></div><div class="field"><label>Reference / OR number</label><input name="reference_no"></div><div class="field full"><button class="btn">Record receipt</button></div></form></div></div>
<div class="panel"><div class="panel-head"><h2>Customer invoice register</h2></div><div class="table-wrap"><table><thead><tr><th>Invoice</th><th>Customer</th><th>Date</th><th>Amount</th><th>Paid</th><th>Balance</th><th>Status</th></tr></thead><tbody><?php foreach($invoices as $i):?><tr><td><?=e($i['invoice_number'])?></td><td><?=e($i['customer_name'])?></td><td><?=e($i['invoice_date'])?></td><td>₱<?=number_format($i['subtotal'],2)?></td><td>₱<?=number_format($i['paid'],2)?></td><td>₱<?=number_format($i['subtotal']-$i['paid'],2)?></td><td><?=e($i['status'])?></td></tr><?php endforeach;?></tbody></table></div></div>
<?php else: ?>
<div class="panel"><div class="panel-head"><h2>General ledger · journal register</h2><span class="muted small">Automatically posted source transactions</span></div><div class="table-wrap"><table><thead><tr><th>Date</th><th>Source</th><th>Reference</th><th>Description</th><th>Debit</th><th>Credit</th></tr></thead><tbody><?php foreach($journals as $j):?><tr><td><?=e($j['journal_date'])?></td><td><?=e($j['source_type'])?> #<?=$j['source_id']?></td><td><?=e($j['reference_no'])?></td><td><?=e($j['description'])?></td><td>₱<?=number_format($j['debit'],2)?></td><td>₱<?=number_format($j['credit'],2)?></td></tr><?php endforeach;?></tbody></table></div></div>
<div class="panel"><div class="panel-head"><h2>Chart of accounts</h2></div><div class="table-wrap"><table><thead><tr><th>Code</th><th>Account name</th><th>Type</th></tr></thead><tbody><?php foreach(db()->query('SELECT * FROM gl_accounts ORDER BY account_code') as $a):?><tr><td><?=e($a['account_code'])?></td><td><?=e($a['account_name'])?></td><td><?=e($a['account_type'])?></td></tr><?php endforeach;?></tbody></table></div></div>
<?php endif; page_footer(); ?>
