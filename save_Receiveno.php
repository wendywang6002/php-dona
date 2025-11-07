<?php
session_start();
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: dn_login.html");
  exit;
}

require_once "functions.php";

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  header("Location: sysReceiveno_panel.php");
  exit;
}

$pdo = get_pdo_connection($config_default_name);
$table = 'dn_receiveno';

// ======== 停用 / 啟用 ========
if (!empty($_POST['toggle_id'])) {
  $id = (int)$_POST['toggle_id'];
  $stmt = $pdo->prepare("UPDATE `$table` SET is_active = NOT is_active WHERE id = ?");
  $stmt->execute([$id]);
  header("Location: sysReceiveno_panel.php");
  exit;
}

// ======== 收集欄位資料 ========
$id            = isset($_POST['id']) ? (int)$_POST['id'] : null;
$code          = trim($_POST['code'] ?? '');
$short_name    = trim($_POST['short_name'] ?? '');
$full_name     = trim($_POST['full_name'] ?? '');
$transfer_code = trim($_POST['transfer_code'] ?? '');
$tax_id        = trim($_POST['tax_id'] ?? '');
$approve_no    = trim($_POST['approve_no'] ?? '');
$address       = trim($_POST['address'] ?? '');
$memo          = trim($_POST['memo'] ?? '');

// ======== 必填驗證 ========
if (empty($code) || empty($short_name) || empty($transfer_code)) {
  $query = http_build_query([
    'error' => 2,
    'code' => $code,
    'short_name' => $short_name,
    'full_name' => $full_name,
    'transfer_code' => $transfer_code,
    'tax_id' => $tax_id,
    'approve_no' => $approve_no,
    'address' => $address,
    'memo' => $memo,
  ]);
  header("Location: sysReceiveno_panel.php?$query");
  exit;
}

// ======== 檢查是否有重複的代號 / 簡稱 / 轉入代號（排除自己） ========
$fields = [
  'recv_code' => $code,
  'recv_short_name' => $short_name,
  'transfer_code' => $transfer_code,
];

foreach ($fields as $col => $value) {
  $sql = "SELECT COUNT(*) FROM `$table` WHERE `$col` = ?";
  $params = [$value];

  if (!empty($id)) {  // <== 強化這行
    $sql .= " AND id != ?";
    $params[] = $id;
  }

  $stmt = $pdo->prepare($sql);
  $stmt->execute($params);
  $count = $stmt->fetchColumn();

  if ($count > 0) {
    $displayNames = [
    'recv_code' => '代號', 
    'recv_short_name' => '簡稱',
    'transfer_code' => '轉入代號',
  ];

    $_SESSION['msg'] = "❌ 欄位【{$displayNames[$col]}】的值「{$value}」已存在，請更換！";
    $redir = !empty($id) ? "edit_id=$id" : "";
    header("Location: sysReceiveno_panel.php?$redir");
    exit;
  }
}

// ======== 寫入資料（新增 or 更新） ========
try {
  if ($id) {
    // 更新
    $stmt = $pdo->prepare("UPDATE `$table` SET 
      recv_code = ?, recv_short_name = ?, recv_full_name = ?, transfer_code = ?, 
      tax_id = ?, approve_no = ?, address = ?, memo = ?
      WHERE id = ?");
    $stmt->execute([
      $code, $short_name, $full_name, $transfer_code,
      $tax_id, $approve_no, $address, $memo,
      $id
    ]);
    $_SESSION['msg'] = "✅【{$short_name}】 更新成功！";
  } else {
    // 新增
    $stmt = $pdo->prepare("INSERT INTO `$table`
      (recv_code, recv_short_name, recv_full_name, transfer_code, tax_id, approve_no, address, memo, is_active)
      VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)");
    $stmt->execute([
      $code, $short_name, $full_name, $transfer_code,
      $tax_id, $approve_no, $address, $memo
    ]);
    $_SESSION['msg'] = "✅【{$short_name}】 新增成功！";
  }
} 
catch (PDOException $e) {
  error_log('DB Error: ' . $e->getMessage()); // 可寫入 log
  $_SESSION['msg'] = "❌ 資料庫錯誤，請聯絡管理員";
}

header("Location: sysReceiveno_panel.php");
exit;
