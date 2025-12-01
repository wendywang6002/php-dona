<?php
session_start();
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: dn_login.html");
  exit;
}
// 載入資料庫設定與共用函式
require_once __DIR__ . '/../src/bootstrap.php';

echo "建製中"
?>
