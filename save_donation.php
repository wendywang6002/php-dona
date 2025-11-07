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

require_once "functions.php";
$pdo = get_pdo_connection($config_default_name);
$table = 'dn_receipt';
$post = $_POST;// 1. 收集表單資料

// 狀態與 ID
$status = $post['status'] ?? 'add';
$id = $post['id'] ?? null;
$is_add = ($status === 'add');
$is_edit_to_draft = ($status === 'edit_to_draft');
$is_edit_to_final= ($status === 'edit_to_final');
$is_draft = ($status === 'draft');
$is_void = ($status === 'void');
$is_unvoid = ($status === 'unvoid');

// ✅ 只改狀態為draft，不更新其他欄位
if ($is_edit_to_draft) {
  if (!$id) die("無法切換為編輯模式：缺少 id");
  $sql = "UPDATE $table SET status = 'draft', modifier = ?, modify_dt = ? WHERE id = ?";
  $stmt = $pdo->prepare($sql);
  $stmt->execute([
    $_SESSION['username'] ?? '',
    date('Y-m-d H:i:s'),
    $id
  ]);

  header("Location: donation_manual.php?id=$id&status=draft");  // 轉回編輯頁面（狀態=draft）
  exit;
}

// ✅ 只改狀態為final，不更新其他欄位
if ($is_edit_to_final) {
  if (!$id) die("無法切換為編輯模式：缺少 id");
  $sql = "UPDATE $table SET status = 'final', modifier = ?, modify_dt = ? WHERE id = ?";
  $stmt = $pdo->prepare($sql);
  $stmt->execute([
    $_SESSION['username'] ?? '',
    date('Y-m-d H:i:s'),
    $id
  ]);

  header("Location: donation_manual.php?id=$id&status=final");  // 轉回編輯頁面（狀態=final）
  exit;
}

// ✅ 只改狀態為void，不更新其他欄位
if ($is_void) {
  if (!$id) die("無法作廢：缺少 id");
  $sql = "UPDATE $table SET status = 'void', modifier = ?, modify_dt = ? WHERE id = ?";
  $stmt = $pdo->prepare($sql);
  $stmt->execute([
    $_SESSION['username'] ?? '',
    date('Y-m-d H:i:s'),
    $id
  ]);
  header("Location: donation_manual.php?id=$id&status=void");
  exit;
}

// ✅ 只取消作廢，不更新其他欄位
if ($is_unvoid) {
    if (!$id) die("無法取消作廢：缺少 id");
    $sql = "UPDATE $table SET status = 'draft', modifier = ?, modify_dt = ? WHERE id = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        $_SESSION['username'] ?? '',
        date('Y-m-d H:i:s'),
        $id
    ]);

    header("Location: donation_manual.php?id=$id&status=draft");
    exit;
}

// 前置欄位處理（add 與 draft 共用）
$receiveno = trim($post['receiveno'] ?? '');
$deposit_date = trim($post['deposit_date'] ?? '');
$receipt_date = $deposit_date;
$receipt_ymd = str_replace('-', '', $receipt_date);
$issue_method = $post['issue_method'] ?? '';
$receipt_title_id = trim($post['receipt_title_id'] ?? '');
$donor_id = trim($post['donor_id'] ?? '');
$delivery_method = $post['delivery_method'] ?? '';

if (empty($post['donor_name']) && !empty($post['receipt_title'])) {
  $post['donor_name'] = $post['receipt_title'];
}

$year_code = '';
if (strlen($receipt_title_id) >= 4) {
  $year_code = substr($receipt_title_id, -4);
} elseif (strlen($donor_id) >= 4) {
  $year_code = substr($donor_id, -4);
}

// extract_code 工具函式,只取 code 部分（若有 '1-xxx' 只取 '1'）
function extract_code($val) {
  if (is_array($val)) return $val;
  if (strpos($val, '-') !== false) return explode('-', $val)[0];
  return $val;
}

// 取得外鍵代碼
$donate_method_code = extract_code($post['donate_method'] ?? null);
$receiveno_code = extract_code($receiveno);
$department_code = extract_code($post['department'] ?? null);
$area_code = extract_code($post['area'] ?? null);

// 後端驗證金額格式（保守寫法）
$amount = trim($post['amount'] ?? '');
if (!preg_match('/^\d+(\.\d{1,2})?$/', $amount)) {
  die('錯誤：金額格式不正確，請輸入有效的數字，例如 100 或 100.00');
}
$amount = (float)$amount;

// 建立欄位對應（可共用）
$fields = [
  'amount' => $amount,
  'donate_method' => $donate_method_code,
  'check_no' => $post['check_no'] ?? null,
  'writeoff_no' => $post['writeoff_no'] ?? null,
  'data_source' => $post['data_source'] ?? null,
  'year_adjustment' => isset($post['year_adjustment']) ? 1 : 0,
  'receiveno' => $receiveno_code,
  'department' => $department_code,
  'project' => $post['project'] ?: null,
  'sub_project' => $post['sub_project'] ?: null,
  'project_detail' => $post['project_detail'] ?? null,
  'area' => $area_code,
  'committee_no' => $post['committee_no'] ?? null,
  'committee_name' => $post['committee_name'] ?? null,
  'receipt_proof' => $post['receipt_proof'] ?? null,
  'donor_name' => $post['donor_name'] ?? null,
  'donor_id' => $donor_id,
  'correction_no' => $post['correction_no'] ?? null,
  'correction_item' => $post['correction_item'] ?? null,
  'issue_method' => $issue_method,
  'delivery_method' => $delivery_method,
  'receipt_type' => $post['receipt_type'] ?? null,
  'upload_tax' => isset($post['upload_tax']) ? 1 : 0,
  'not_tax_deductible' => isset($post['not_tax_deductible']) ? 1 : 0,
  'publicity' => isset($post['publicity']) ? 1 : 0,
  'receipt_title' => $post['receipt_title'] ?? null,
  'receipt_title_id' => $receipt_title_id,
  'send_date' => $post['send_date'] ?? null,
  'recipient' => $post['recipient'] ?? null,
  'class' => $post['class'] ?? null,
  'address' => $post['address'] ?? null,
  'mobile' => $post['mobile'] ?? null,
  'home_phone' => $post['home_phone'] ?? null,
  'company_phone' => $post['company_phone'] ?? null,
  'email' => $post['email'] ?? null,
  'memo' => $post['note'] ?? null,
  'print_item' => $post['print_item'] ?? null,
  'light_position' => $post['light_position'] ?? null,
  'yangshang' => $post['yangshang'] ?? null,
  'is_student' => isset($post['is_student']) ? 1 : 0,
  'student_name' => $post['student_name'] ?? null,
  'student_no' => $post['student_no'] ?? null,
  'member_no_corp' => $post['member_no_corp'] ?? null,
  'member_no_tx' => $post['member_no_tx'] ?? null,
  'member_no' => $post['member_no'] ?? null,
  'year_code' => $year_code
];

// ➤ 若是新增模式（status=add）
if ($is_add) {
  // 產生入帳編號
  $stmt = $pdo->prepare("SELECT account_no FROM $table WHERE receiveno = ? AND receipt_date = ? ORDER BY account_no DESC LIMIT 1");
  $stmt->execute([$receiveno, $receipt_date]);
  $last_account_no = $stmt->fetchColumn();
  $next_sn = $last_account_no ? str_pad(((int)substr($last_account_no, -4)) + 1, 4, '0', STR_PAD_LEFT) : '0001';
  $account_no = $receiveno . '-' . $receipt_ymd . $next_sn;

  // 產生收據編號（非年開）
  $receipt_no = null;
  if ($issue_method !== '2') {
    $stmt = $pdo->prepare("SELECT receipt_no FROM $table WHERE receiveno = ? AND receipt_date = ? AND receipt_no IS NOT NULL ORDER BY receipt_no DESC LIMIT 1");
    $stmt->execute([$receiveno, $receipt_date]);
    $last_receipt_no = $stmt->fetchColumn();
    $next_rno = $last_receipt_no && preg_match('/(\d{4})$/', $last_receipt_no, $m) ? str_pad(((int)$m[1]) + 1, 4, '0', STR_PAD_LEFT) : '0001';
    $receipt_no = $receiveno . '-' . $receipt_ymd . $next_rno;
  }

  // 列印狀態
  $print_status = ($delivery_method === '3') ? 'none' : (($issue_method === '2') ? 'annual' : 'ready');

  // 新增欄位補齊
  $fields += [
    'account_no' => $account_no,
    'donate_date' => $post['donate_date'] ?? null,
    'deposit_date' => $deposit_date,
    'receipt_date' => $receipt_date,
    'receipt_no' => $receipt_no,
    'transfer_dt' => $post['transfer_dt'] ?? null,
    'transfer_filename' => $post['transfer_filename'] ?? null,
    'creator' => $_SESSION['username'] ?? '',
    'create_dt' => date('Y-m-d H:i:s'),
    'print_count' => 0,
    'status' => 'final',
    'print_status' => $print_status
  ];

  $columns = array_keys($fields);
  $sql = "INSERT INTO $table (" . implode(',', $columns) . ") VALUES (:" . implode(',:', $columns) . ")";
  $stmt = $pdo->prepare($sql);
  $stmt->execute($fields);
  $newId = $pdo->lastInsertId();
  header("Location: donation_manual.php?id=$newId&status=final");
  exit;

// ➤ 若是編輯模式（status=draft）
} elseif ($is_draft && $id) {
  // 移除特定欄位（避免覆蓋）
  unset($fields['donate_date']);
  unset($fields['deposit_date']);
  unset($fields['amount']);
  unset($fields['receiveno']);

  $fields += [
    'modifier' => $_SESSION['username'] ?? '',
    'modify_dt' => date('Y-m-d H:i:s'),
    'status' => 'final'
  ];

  $set_clause = implode(', ', array_map(fn($col) => "$col = :$col", array_keys($fields)));
  $sql = "UPDATE $table SET $set_clause WHERE id = :id";
  $stmt = $pdo->prepare($sql);
  $fields['id'] = $id;
 // var_dump($fields['receiveno']); exit;
  $stmt->execute($fields);
  header("Location: donation_manual.php?id=$id&status=final");
  exit;
}

// 防呆
die("無效的操作");