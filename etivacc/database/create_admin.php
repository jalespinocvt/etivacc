<?php
// Run once from command line after importing schema.sql: php database/create_admin.php
$config = require __DIR__ . '/../config/config.php';
$d=$config['db'];$pdo=new PDO("mysql:host={$d['host']};dbname={$d['name']};charset={$d['charset']}",$d['user'],$d['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$username='admin';$password='ChangeMe@12345';$hash=password_hash($password,PASSWORD_DEFAULT);
$check=$pdo->prepare('SELECT id FROM users WHERE username=?');$check->execute([$username]);
if($check->fetch()){echo "Admin account already exists. No changes made.\n";exit;}
$pdo->prepare("INSERT INTO users(username,full_name,role,password_hash) VALUES(?,?, 'ADMIN', ?)")->execute([$username,'System Administrator',$hash]);
echo "Created initial administrator. Username: {$username}\nTemporary password: {$password}\nCHANGE THIS PASSWORD immediately after first login.\n";
