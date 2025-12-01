<?php
session_start();
header('Content-Type: application/json');

require_once __DIR__ . '/../src/bootstrap.php';

use App\Services\AuthService;

// 取得輸入
$username = trim($_POST['username'] ?? '');
$password = trim($_POST['password'] ?? '');

// 建立 Service
$auth = new AuthService();

// 呼叫登入邏輯
$result = $auth->checkLogin($username, $password);

// 成功 → 設定 session
if ($result['status'] === true) {
    $_SESSION['logged_in'] = true;
    $_SESSION['username']   = $result['username'];
    $_SESSION['permissions'] = $result['permissions'];
}

// 一律回傳 JSON
echo json_encode($result);
exit;

