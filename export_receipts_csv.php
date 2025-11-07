<?php
session_start();
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: dn_login.html");
  exit;
}
require_once "functions.php";
require_once "filters.php";
date_default_timezone_set('Asia/Taipei');

$pdo = get_pdo_connection($config_default_name);

// 共用條件
sanitize_get($_GET);
$built = build_filters($_GET);
$where  = $built['where'];
$params = $built['params'];

$sql = "SELECT receipt_no, deposit_date, receiveno, department, receipt_title, amount, donor_name, area
        FROM dn_receipt
        $where
        ORDER BY deposit_date DESC, id DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);

// CSV 輸出
$filename = 'receipts_'.date('Ymd_His').'.csv';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="'.$filename.'"');
echo "\xEF\xBB\xBF"; // UTF-8 BOM

$out = fopen('php://output', 'w');
fputcsv($out, ['收據編號','入帳日期','單位','部門','收據抬頭','金額','捐款人','區別']);
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
  fputcsv($out, [
    $row['receipt_no'],
    $row['deposit_date'],
    $row['receiveno'],
    $row['department'],
    $row['receipt_title'],
    number_format((float)$row['amount'], 2, '.', ''),
    $row['donor_name'],
    $row['area']
  ]);
}
fclose($out);
exit;
