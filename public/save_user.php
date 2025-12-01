<?php
session_start();
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: dn_login.html");
  exit;
}

require_once __DIR__ . '/../src/bootstrap.php';

// 僅接受 POST 請求
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  header("Location: mgrUser_admin_panel.php");
  exit;
}

use App\Services\UserService;

$pdo     = get_pdo_connection($config_default_name);
$service = new UserService($pdo);

$result = $service->save($_POST, $_SESSION);

// 有訊息就寫入 session，給 mgrUser_admin_panel.php 顯示
if (!empty($result['session_msg'])) {
    $_SESSION['msg'] = $result['session_msg'];
}

// 有 redirect 就導回
if (!empty($result['redirect'])) {
    header('Location: ' . $result['redirect']);
    exit;
}

// 理論上不會到這裡，保險用
echo htmlspecialchars($result['message'] ?? '未知錯誤');
exit;
