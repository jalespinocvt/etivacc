<?php require __DIR__ . '/../app/bootstrap.php'; if (current_user()) audit('LOGOUT','users',(int)current_user()['id'],'User signed out'); session_unset(); session_destroy(); redirect('login.php');
