<?php
session_start();
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: dn_login.html");
  exit;
}
// 載入資料庫設定與共用函式
require_once __DIR__ . '/../src/bootstrap.php';
$pdo = get_pdo_connection($config_default_name); // PDO 連線
$table_users = 'dn_login';

$edit_mode = false; // 是否為編輯模式（預設為新增）
$edit_user = [];   // 儲存欲編輯的使用者資料

//編輯模式：依 edit_id 載入使用者資料
// 如果是透過網址 GET 並帶有 edit_id，則進入編輯模式，撈出指定使用者的資料，並存入$edit_user。
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['edit_id'])) {
  $edit_mode = true;
  $stmt = $pdo->prepare("SELECT * FROM `$table_users` WHERE id = ?");
  $stmt->execute([$_GET['edit_id']]);
  $edit_user = $stmt->fetch();
}

// ========== 處理查詢條件 ==========
$where = "";  // SQL 條件字串
$params = []; // 預備綁定參數

//當表單按下「查詢」，會組出$where查詢條件，並準備綁定參數$params與類型$types。
if ($_GET['action'] ?? '' === 'search') {
  if (!empty($_GET['username'])) {
    $where .= " AND username LIKE ?";
    $params[] = "%" . $_GET['username'] . "%";
  }
  if (!empty($_GET['name'])) {
    $where .= " AND name LIKE ?";
    $params[] = "%" . $_GET['name'] . "%";
  }

  // 查詢權限包含指定字串（JSON 中）
  if (!empty($_GET['can_data_edit']) && is_array($_GET['can_data_edit'])) {
    $allowed = ['Add', 'Modify', 'Query']; // 安全白名單，避免 SQL 注入
    foreach ($_GET['can_data_edit'] as $perm) {
      if (in_array($perm, $allowed)) {
        $where .= " AND JSON_CONTAINS(can_data_edit, '\"$perm\"')";
      }
    }
  }
    // 其餘布林類 JSON 欄位
  if (!empty($_GET['can_print_receipt'])) {
    $where .= ' AND JSON_CONTAINS(can_print_receipt, "\"Y\"")';
  }
  if (!empty($_GET['can_export_list'])) {
    $where .= ' AND JSON_CONTAINS(can_export_list, "\"Y\"")';
  }
  if (!empty($_GET['can_export_report'])) {
    $where .= ' AND JSON_CONTAINS(can_export_report, "\"Y\"")';
  }
  if (!empty($_GET['can_system_set'])) {
    $where .= " AND can_system_set = 1";
  }
  if (!empty($_GET['can_manager_set'])) {
    $where .= " AND can_manager_set = 1";
  }
}

//執行查詢，組合 SQL
$sql = "SELECT * FROM `$table_users` WHERE 1=1 $where ORDER BY id DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

// 將使用者權限欄位轉成陣列供畫面使用（若進入編輯模式）

// 根據查詢參數或編輯資料來決定哪些權限 checkbox 被勾選
$selected_data_edit = isset($_GET['can_data_edit']) ? (array)$_GET['can_data_edit'] 
  : ($edit_mode ? (array)json_decode($edit_user['can_data_edit'], true) : []);
$can_print_receipt_arr = isset($edit_user['can_print_receipt']) ? json_decode($edit_user['can_print_receipt'], true) : [];
$can_export_list_arr = isset($edit_user['can_export_list']) ? json_decode($edit_user['can_export_list'], true) : [];
$can_export_report_arr = isset($edit_user['can_export_report']) ? json_decode($edit_user['can_export_report'], true) : [];
$can_system_set = !empty($edit_user['can_system_set']);
$can_manager_set = !empty($edit_user['can_manager_set']);
?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8">
  <title>使用者管理</title>
  <style>
    body { 
      font-family: sans-serif; 
      background-color: #f9f9f9; 
      padding: 0px 0px 0px 20px; 
    }
    
    .form-container {
      max-width: 900px;
      min-width: 760px;
      margin: auto;
      margin: auto;
      background-color: #fff;
      padding: 10px;
      border-radius: 20px;
      box-shadow: 0 0 8px rgba(0,0,0,0.1);
    }
    table { border-collapse: collapse; width: 100%; margin-top: 10px; }
    th, td { border: 1px solid #ccc; padding: 6px; text-align: left; }
    form div { margin-bottom: 10px; }
    label { display: inline-block; width: 150px; }
    input[type="text"], input[type="password"] { width: 200px; padding: 5px; }
    input[type="submit"] { padding: 6px 12px; }
    .checkbox-group label { margin-right: 10px; }
    .radio-group label { margin-right: 15px; }
  </style>
</head>
<body>
  <div class="form-container">
<h2><?= $edit_mode ? '✏ 編輯使用者' : '➕ 新增 / 🔍 查詢　使用者' ?></h2>

<!-- 顯示執行成功示訊息 -->
<?php if (!empty($_SESSION['msg'])): ?>
   <div id="flash-msg" style="color:rgb(52, 77, 241); margin-bottom: 10px;">
    <?= htmlspecialchars($_SESSION['msg']) ?>
  </div>
  <?php unset($_SESSION['msg']); ?>
<?php endif; ?>

<!--錯誤代碼與帳號資料透過 save_user.php URL 帶回來 -->
<?php if (isset($_GET['error']) && $_GET['error'] == 1): ?>
  <div style="color: red; margin-bottom: 10px;">
    ❌ 帳號「<?= htmlspecialchars($_GET['username'] ?? '') ?>」已存在，請更換帳號 ❗
  </div>
<?php endif; ?>
<?php if (isset($_GET['error']) && $_GET['error'] == 2): ?> 
  <div style="color: red; margin-bottom: 10px;">
    ❌ 【新增】「姓名」、「帳號」、「密碼」為必填 ❗
  </div>
<?php endif; ?>


<!-- ✅ 單一共用表單：支援新增 / 編輯 / 查詢三種用途，透過不同按鈕送出不同動作 -->
<form method="get" action="">
  <div>
    <label>姓名：</label>
    <input type="text" name="name" value="<?= htmlspecialchars($_GET['name'] ?? $edit_user['name'] ?? '') ?>">
  </div>
  <div>
    <label>帳號：</label>
    <input type="text" name="username" value="<?= htmlspecialchars($_GET['username'] ?? $edit_user['username'] ?? '') ?>"
    onblur="checkDuplicate('username', this.value, 'username-check', '<?= $table_users ?>', '<?= $edit_user['id'] ?? '' ?>')"
    oninput="checkDuplicate('username', this.value, 'username-check', '<?= $table_users ?>', '<?= $edit_user['id'] ?? '' ?>')"> 
    <span id="username-check"></span>
  </div>
  <div>
    <label><?= $edit_mode ? '新密碼：' : '登入密碼：' ?></label>
    <input type="password" name="password" placeholder="<?= $edit_mode ? '如不變更密碼可留空' : '此欄不參與查詢' ?>">
  </div>
  <div>
    <label>資料權限：</label>
    <span class="checkbox-group">
      <label><input type="checkbox" name="can_data_edit[]" value="Add" <?= in_array('Add', $selected_data_edit) ? 'checked' : '' ?>> Add</label>
      <label><input type="checkbox" name="can_data_edit[]" value="Modify" <?= in_array('Modify', $selected_data_edit) ? 'checked' : '' ?>> Modify</label>
      <label><input type="checkbox" name="can_data_edit[]" value="Query" <?= in_array('Query', $selected_data_edit) ? 'checked' : '' ?>> Query</label>
    </span>
  </div>
  <div>
    <label>可列印收據：</label>
    <input type="checkbox" name="can_print_receipt[]" value="Y" <?= isset($_GET['can_print_receipt']) || in_array('Y',(array) $can_print_receipt_arr) ? 'checked' : '' ?>>
  </div>
  <div>
    <label>可匯出明細：</label>
    <input type="checkbox" name="can_export_list[]" value="Y" <?= isset($_GET['can_export_list']) || in_array('Y', (array)$can_export_list_arr) ? 'checked' : '' ?>>
  </div>
  <div>
    <label>可匯出報表：</label>
    <input type="checkbox" name="can_export_report[]" value="Y" <?= isset($_GET['can_export_report']) || in_array('Y', (array)$can_export_report_arr) ? 'checked' : '' ?>>
  </div>
  <div>
    <label>系統設定權限：</label>
    <input type="checkbox" name="can_system_set" value="1" <?= isset($_GET['can_system_set']) || $can_system_set ? 'checked' : '' ?>>
  </div>
  <div>
    <label>管理者設定權限：</label>
    <input type="checkbox" name="can_manager_set" value="1" <?= isset($_GET['can_manager_set']) || $can_manager_set ? 'checked' : '' ?>>
  </div>

  <div>
    <?php if ($edit_mode): ?>
      <input type="hidden" name="id" value="<?= $edit_user['id'] ?>">
      <button type="submit" formaction="save_user.php" formmethod="post" class="need-duplicate-check">更新</button>
    <?php else: ?>
      <button type="submit" formaction="save_user.php" formmethod="post" class="need-duplicate-check">新增</button>
      <button type="submit" name="action" value="search" formaction="<?= $_SERVER['PHP_SELF'] ?>" formmethod="get">查詢</button>
    <?php endif; ?>
  </div>
</form>

<div style="display: flex; align-items: center; justify-content: flex-starttween; margin-top: 20px;">
  <h3 style="display: inline-block; margin: 0;">使用者清單</h3>
  <button style="margin-left: 1em;" onclick="toggleActiveFilter()">篩掉停用否</button>
</div>

<table>
  <thead>
    <tr>
      <th>序號</th>
      <th>姓名</th>
      <th>帳號</th>
      <th>權限</th>
      <th>狀態</th>
      <th>動作</th>
    </tr>
  </thead>
  <tbody>
    <?php $i = 1; foreach ($users as $user): ?>
    <tr data-active="<?= $user['is_active'] ?>">
      <td><?= $i++ ?></td> <!-- 序號欄 -->
      <td><?= htmlspecialchars($user['name']) ?></td>
      <td><?= htmlspecialchars($user['username']) ?></td>
      <td>
    <?php
    $labels = [];

    // 解析 JSON 欄位 can_data_edit，並組出：資料：Add, Modify...
    $data_edit = json_decode($user['can_data_edit'], true);
    if (!empty($data_edit)) {
      $labels[] = '資料：' . implode(', ', $data_edit);
    }

     // 依各權限判斷是否包含 Y，則加上該說明
    if (in_array('Y', (array)json_decode($user['can_print_receipt'], true))) {
      $labels[] = '列印';
    }

    if (in_array('Y', (array)json_decode($user['can_export_list'], true))) {
      $labels[] = '明細';
    }

    if (in_array('Y', (array)json_decode($user['can_export_report'], true))) {
      $labels[] = '報表';
    }

    if (!empty($user['can_system_set'])) {
      $labels[] = '系統';
    }

    if (!empty($user['can_manager_set'])) {
      $labels[] = '管理';
    }
    // 最後將所有權限描述串起來印出
    echo implode('/ ', $labels);
  ?>
      </td>
       <td>
        <?= $user['is_active'] ? '✅ 啟用' : '⛔ 停用' ?>
        <form method="post" action="save_user.php" style="display:inline;">
          <input type="hidden" name="toggle_id" value="<?= $user['id'] ?>">
          <button type="submit"><?= $user['is_active'] ? '停用' : '啟用' ?></button>
        </form>
      </td>
      <td><a href="?edit_id=<?= $user['id'] ?>">✏ 編輯</a></td>
    </tr>
    <?php endforeach; ?>
  </tbody>
</table>

<!--篩掉停用、自動淡出、欄位重複資料檢查 -->
<script src="./js/common_ui.js"></script>
</div>
</body>
</html>
