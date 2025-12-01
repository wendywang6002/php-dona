<?php
session_start();
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: dn_login.html");
  exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  header("Location: donation_manual.php");
  exit;
}

require_once __DIR__ . '/../src/bootstrap.php';

use App\Services\DonationService;

$pdo = get_pdo_connection($config_default_name);

// 建立 Service
$service = new DonationService($pdo);

// 呼叫 Service 處理
$result = $service->save($_POST, $_SESSION);

// 依結果處理
if (!empty($result['success']) && !empty($result['redirect'])) {
    header("Location: " . $result['redirect']);
    exit;
}

// 若沒有 redirect，顯示錯誤訊息
$message = $result['message'] ?? '未知錯誤';
echo htmlspecialchars($message);
exit;
