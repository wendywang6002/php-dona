<?php
session_start();
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: dn_login.html");
  exit;
}

require_once "functions.php";

// 僅接受 POST 請求
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  header("Location: user_admin_panel.php");
  exit;
}

$pdo = get_pdo_connection($config_default_name); // PDO 連線
$table_users = 'dn_login';

// ✅ 1. 停用／啟用切換
if (isset($_POST['toggle_id'])) {
  $toggle_id = (int)$_POST['toggle_id'];
  $stmt = $pdo->prepare("UPDATE `$table_users` SET is_active = NOT is_active WHERE id = ?");
  $stmt->execute([$toggle_id]);
  header("Location: user_admin_panel.php");
  exit;
}

// ✅ 2. 收集表單資料
$id = $_POST['id'] ?? null;
$name = trim($_POST['name'] ?? '');
$username = trim($_POST['username'] ?? '');
$password = $_POST['password'] ?? '';
$can_data_edit     = json_encode((array)($_POST['can_data_edit'] ?? []));
$can_print_receipt = json_encode((array)($_POST['can_print_receipt'] ?? []));
$can_export_list   = json_encode((array)($_POST['can_export_list'] ?? []));
$can_export_report = json_encode((array)($_POST['can_export_report'] ?? []));
$can_system_set    = isset($_POST['can_system_set']) ? 1 : 0;
$can_manager_set   = isset($_POST['can_manager_set']) ? 1 : 0;

// ✅ 3. 帳號是否重複檢查（新增或更新）
if ($id) {
  $stmt = $pdo->prepare("SELECT COUNT(*) FROM `$table_users` WHERE username = ? AND id != ?");
  $stmt->execute([$username, $id]);
} else {
  $stmt = $pdo->prepare("SELECT COUNT(*) FROM `$table_users` WHERE username = ?");
  $stmt->execute([$username]);
}
$count = $stmt->fetchColumn();

if ($count > 0) {
  $query = http_build_query([
    'error' => 1,
    'name' => $name,
    'username' => $username,
  ]);
  header("Location: user_admin_panel.php?$query");
  exit;
}

// ✅ 4. 必填檢查（新增模式）「姓名」、「帳號」、「密碼」為必填 ❗
if (!$id && (empty($name) || empty($username) || empty($password))) {
  $query = http_build_query([
    'error' => 2,
    'name' => $name,
    'username' => $username,
  ]);
  header("Location: user_admin_panel.php?$query");
  exit;
}

// ✅ 5. 寫入資料新增 / 更新使用者
if ($id) {
  // 更新
  if (!empty($password)) {
    $hashed = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare("UPDATE `$table_users` SET name=?, username=?, password=?, can_data_edit=?, can_print_receipt=?, can_export_list=?, can_export_report=?, can_system_set=?, can_manager_set=? WHERE id=?");
    $stmt->execute([$name, $username, $hashed, $can_data_edit, $can_print_receipt, $can_export_list, $can_export_report, $can_system_set, $can_manager_set, $id]);
  } else {
    $stmt = $pdo->prepare("UPDATE `$table_users` SET name=?, username=?, can_data_edit=?, can_print_receipt=?, can_export_list=?, can_export_report=?, can_system_set=?, can_manager_set=? WHERE id=?");
    $stmt->execute([$name, $username, $can_data_edit, $can_print_receipt, $can_export_list, $can_export_report, $can_system_set, $can_manager_set, $id]);
  }
  $_SESSION['msg'] = "✅【{$username}】 更新成功！";
} else {
  // 新增
  $hashed = password_hash($password, PASSWORD_DEFAULT);
  $stmt = $pdo->prepare("INSERT INTO `$table_users` (name, username, password, can_data_edit, can_print_receipt, can_export_list, can_export_report, can_system_set, can_manager_set) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
  $stmt->execute([$name, $username, $hashed, $can_data_edit, $can_print_receipt, $can_export_list, $can_export_report, $can_system_set, $can_manager_set]);
  $_SESSION['msg'] = "✅【{$username}】 新增成功！";
}

header("Location: user_admin_panel.php");
exit;
?>