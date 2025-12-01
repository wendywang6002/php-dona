<?php
session_start();
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: dn_login.html");
  exit;
}
require_once __DIR__ . '/../src/bootstrap.php';

$username = $_SESSION['username'];
$perm = $_SESSION['permissions'];
//以下補健檢邏輯，以避免權限異常造成 PHP error
if (!is_array($perm)) {
  echo "權限資料錯誤，請重新登入。";
  session_destroy();
  exit;
}
//得$has('can_data_edit', 'Modify')等
$has = get_permission_checker();

?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8">
  <title>左側選單</title>
  <style>
    body {
      margin: 0;
      display: flex;
      height: 100vh;
      font-family: sans-serif;
    }
    .sidebar {
      width: 160px;
      background-color: #2c2f4a;
      color: white;
      padding: 10px;
      overflow-y: auto;
    }
    .menu-section {
      margin-bottom: 8px;
    }
    .menu-title {
      font-weight: bold;
      padding: 10px;
      background-color: #2c2f4a;
      border-bottom: 1px solid #444;
      cursor: pointer;
    }
    .submenu {
      list-style: none;
      margin: 0;
      padding: 0;
      display: none;
    }
    .menu-section.open > .submenu {
      display: block;
    }
    .submenu-label {
      position: relative;
      padding: 5px 5px 5px 30px;
      cursor: pointer;
      background-color: #bbb;
      color: #000;
    }
    .submenu-label::before {
      content: "▶";
      position: absolute;
      left: 19px;
      top: 50%;
      transform: translateY(-50%);
      font-size: 0.8em;
      transition: transform 0.2s ease;
    }
    .has-submenu.open > .submenu-label::before {
      content: "▼";
    }
    .submenu-T2 {
      display: none;
      background-color: #8893c0;
      padding-left: 0.5em;
      list-style-type: circle;
      list-style-position: inside;
    }
    .has-submenu.open > .submenu-T2 {
      display: block;
    }
    .submenu-T2 li {
      padding: 5px 10px 5px 20px;
      font-size: 0.95em;
      color: #000;
      cursor: pointer;
    }
    .submenu-T2 li:hover {
      background-color: #aab6e5;
    }
    .main-content {
      flex: 1;
      background-color: #f0f0f0;
    }
    iframe {
      width: 100%;
      height: 100%;
      border: none;
    }
  </style>
</head>
<body>
<div class="sidebar">
  <div style="padding: 10px; font-size: 0.9em; background-color: #1e1e3f;">
    歡迎：<?= htmlspecialchars($username) ?> | <a href="logout.php" style="color: red;">登出</a>
  </div>

  <?php if ($has('can_data_edit')): ?>
    <div class="menu-section">
      <?php if (!$has('can_data_edit', 'None')): ?>
        <div class="menu-title" onclick="toggleSubmenu(this)">資料</div>
      <?php endif; ?>
      <ul class="submenu">
        <?php if ($has('can_data_edit', 'Add') ): ?>
        <li class="has-submenu">
          <div class="submenu-label" onclick="toggleSubmenu(this)">新增</div>
          <ul class="submenu-T2">
            <?php if ($has('can_data_edit', 'Add')): ?><li onclick="showContent('donationFileIn')">檔案匯入</li><?php endif; ?>
            <?php if ($has('can_data_edit', 'Add')): ?><li onclick="showContent('donationKeyIn')">單筆輸入</li><?php endif; ?>
          </ul>
        </li>
        <?php endif; ?>
        <?php if ($has('can_data_edit', 'Modify')): ?>
        <li class="single-item">
          <div class="submenu-label" onclick="showContent('donationSearch')">查詢/編輯</div>
        </li>
        <?php elseif ($has('can_data_edit', 'Query')): ?>
        <li class="single-item">
          <div class="submenu-label" onclick="showContent('donationSearch')">查詢</div>
        </li>
        <?php endif; ?>
      </ul>
    </div>
  <?php endif; ?>

  <?php if ($has('can_print_receipt')): ?>
    <div class="menu-section">
      <div class="menu-title" onclick="toggleSubmenu(this)">列印</div>
    </div>
  <?php endif; ?>

  <?php if ($has('can_export_list')): ?>
    <div class="menu-section">
      <div class="menu-title" onclick="toggleSubmenu(this)">明細</div>
    </div>
  <?php endif; ?>

  <?php if ($has('can_export_report')): ?>
    <div class="menu-section">
      <div class="menu-title" onclick="toggleSubmenu(this)">報表</div>
    </div>
  <?php endif; ?>

  <?php if ($has('can_system_set')): ?>
    <div class="menu-section">
      <div class="menu-title" onclick="toggleSubmenu(this)">系統設定</div>
      <ul class="submenu">
        <li class="single-item"><div class="submenu-label" onclick="showContent('sysReceiveno')">單位設定</div></li>
        <li class="single-item"><div class="submenu-label" onclick="showContent('sysAreano')">設定B</div></li>
      </ul>
    </div>
  <?php endif; ?>

  <?php if ($has('can_manager_set')): ?>
    <div class="menu-section">
      <div class="menu-title" onclick="toggleSubmenu(this)">管理者設定</div>
      <ul class="submenu">
        <li class="single-item"><div class="submenu-label" onclick="showContent('mgrUserAdmin')">使用者管理</div></li>
        <li class="single-item"><div class="submenu-label" onclick="showContent('mgrSetB')">管理B</div></li>
      </ul>
    </div>
  <?php endif; ?>
</div>

<div class="main-content">
  <iframe id="mainFrame" src="" title="主內容區"></iframe>
</div>

<script>
function toggleSubmenu(elem) {
  const parentSection = elem.closest('.menu-section');
  const parentLi = elem.closest('.has-submenu');
  if (parentLi) {
    parentLi.classList.toggle('open');
  } else if (parentSection) {
    const isOpen = parentSection.classList.contains('open');
    parentSection.classList.toggle('open');
    if (isOpen) {
      const innerOpenItems = parentSection.querySelectorAll('.has-submenu.open');
      innerOpenItems.forEach(item => item.classList.remove('open'));
    }
  }
}

function showContent(id) {
  const map = {
    donationFileIn: "donation_import_X.php", //未完成
    donationKeyIn: "donation_manual.php?status=add",
    donationSearch: "donation_query.php",
    sysDownload: "system_export_X.php", //未完成
    sysReceiveno: "sysReceiveno_panel.php",
    sysAreano: "sysAreano_panel_X.php",//未完成
    mgrUserAdmin: "mgrUser_admin_panel.php",
    mgrSetB: "mgrSetB_panel_X.php" //未完成
  };
  const frame = document.getElementById("mainFrame");

  if (map[id] && frame) {
    frame.src = map[id];
  } else {
    frame.src = "about:blank";
    alert("功能尚未定義：" + id);
  }
}
</script>
</body>
</html>
