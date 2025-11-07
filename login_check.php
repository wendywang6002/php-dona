<?php
session_start();
header('Content-Type: application/json');

require_once "auth_login.php";

// 表單輸入
$username = $_POST['username'] ?? '';
$password = $_POST['password'] ?? '';

// 設定資料表
$table_users = 'dn_login';

// 呼叫登入檢查
$result = check_login($username, $password, $config_default_name, $table_users);

// 如果登入成功，設 session
if ($result['status']) {
    $_SESSION['logged_in'] = true;
    $_SESSION['username'] = $result['username'];
    $_SESSION['permissions'] = $result['permissions'];
}

echo json_encode($result);
