<?php
session_start();
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: dn_login.html");
  exit;
}

require_once __DIR__ . '/../src/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  header("Location: sysReceiveno_panel.php");
  exit;
}

use App\Services\ReceivenoService;

$pdo     = get_pdo_connection($config_default_name);
$service = new ReceivenoService($pdo);

// 把 POST 和 SESSION 傳給 Service
$result = $service->save($_POST, $_SESSION);

// 有 session_msg 的話，寫回 $_SESSION['msg']（給 sysReceiveno_panel.php 顯示）
if (!empty($result['session_msg'])) {
    $_SESSION['msg'] = $result['session_msg'];
}

// 有 redirect 就導回去（預設都是 sysReceiveno_panel.php 或帶參數版）
if (!empty($result['redirect'])) {
    header('Location: ' . $result['redirect']);
    exit;
}

// 理論上不會走到這裡，如果真的走到，印個簡單訊息
echo htmlspecialchars($result['message'] ?? '未知錯誤');
exit;
