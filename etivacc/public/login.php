<?php
require __DIR__ . '/../app/bootstrap.php';
if (current_user()) redirect('index.php');
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf(); $username = trim($_POST['username'] ?? ''); $password = $_POST['password'] ?? '';
    $q = db()->prepare('SELECT * FROM users WHERE username=? LIMIT 1'); $q->execute([$username]); $user = $q->fetch();
    if ($user && $user['active'] && $user['locked_until'] && strtotime($user['locked_until']) > time()) {
        $error = 'This account is temporarily locked. Try again after ' . date('h:i A', strtotime($user['locked_until'])) . '.';
    } elseif ($user && $user['active'] && password_verify($password, $user['password_hash'])) {
        db()->prepare('UPDATE users SET failed_attempts=0, locked_until=NULL, last_login=NOW() WHERE id=?')->execute([$user['id']]);
        session_regenerate_id(true); $_SESSION['user'] = ['id'=>$user['id'],'username'=>$user['username'],'full_name'=>$user['full_name'],'role'=>$user['role']]; $_SESSION['last_activity']=time(); audit('LOGIN','users',(int)$user['id'],'Successful login'); redirect('index.php');
    } else {
        if ($user) { $attempts=(int)$user['failed_attempts']+1; $lock=$attempts >= $config['max_login_attempts'] ? date('Y-m-d H:i:s',time()+$config['lockout_minutes']*60) : null; db()->prepare('UPDATE users SET failed_attempts=?, locked_until=? WHERE id=?')->execute([$attempts,$lock,$user['id']]); }
        $error = 'Invalid username or password.';
    }
}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Sign in | EtiVacc</title><link rel="stylesheet" href="<?= e($config['base_url']) ?>/assets/style.css"></head><body class="login-page"><section class="login-box"><div class="login-brand"><div class="brand-mark">EV</div><div><strong style="color:#173b57;letter-spacing:1.8px">ETIVACC</strong><div class="muted small">Vaccine Inventory Management System</div></div></div><h1>Staff sign in</h1><p>Barangay Health Center of Medicion I-B</p><?php if (isset($_GET['expired'])): ?><div class="alert error">Your session expired after 15 minutes of inactivity. Please sign in again.</div><?php endif; ?><?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?><form method="post"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><div class="field"><label>USERNAME</label><input name="username" required autocomplete="username" autofocus></div><div class="field"><label>PASSWORD</label><input type="password" name="password" required autocomplete="current-password"></div><button class="btn" style="width:100%;margin-top:8px">Sign in</button></form><div class="login-foot">Authorized personnel only. All access and inventory activities may be recorded for audit purposes.</div></section></body></html>
