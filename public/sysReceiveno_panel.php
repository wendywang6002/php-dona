<?php
//如果沒有登入，會被導向 dn_login.html
session_start();
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: dn_login.html");
  exit;
}

require_once __DIR__ . '/../src/bootstrap.php';

$pdo = get_pdo_connection($config_default_name); // PDO 連線
$table_users = 'dn_receiveno';

$edit_mode = false;
$edit_user = [];

// ========== 處理查詢條件 ==========
$where = "";
$params = [];

// 查詢條件
if (!empty($_GET['code'])) {
  $where .= " AND recv_code LIKE ?";
  $params[] = "%" . $_GET['code'] . "%";
}
if (!empty($_GET['short_name'])) {
  $where .= " AND recv_short_name LIKE ?";
  $params[] = "%" . $_GET['short_name'] . "%";
}
if (!empty($_GET['full_name'])) {
  $where .= " AND recv_full_name LIKE ?";
  $params[] = "%" . $_GET['full_name'] . "%";
}
if (!empty($_GET['transfer_code'])) {
  $where .= " AND transfer_code LIKE ?";
  $params[] = "%" . $_GET['transfer_code'] . "%";
}
if (!empty($_GET['tax_id'])) {
  $where .= " AND tax_id LIKE ?";
  $params[] = "%" . $_GET['tax_id'] . "%";
}
if (!empty($_GET['approve_no'])) {
  $where .= " AND approve_no LIKE ?";
  $params[] = "%" . $_GET['approve_no'] . "%";
}
if (!empty($_GET['address'])) {
  $where .= " AND address LIKE ?";
  $params[] = "%" . $_GET['address'] . "%";
}
if (!empty($_GET['memo'])) {
  $where .= " AND memo LIKE ?";
  $params[] = "%" . $_GET['memo'] . "%";
}

//執行查詢語句，取得使用者清單
$orderBy = "
  LENGTH(recv_code) ASC,
  LPAD(recv_code, 10, '0'),
  recv_code";
$sql = "SELECT id, recv_code, recv_short_name, transfer_code, is_active FROM `$table_users` WHERE 1=1 $where ORDER BY $orderBy";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

//編輯模式：依 edit_id 載入使用者資料
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['edit_id'])) {
  $edit_mode = true;
  $edit_id = intval($_GET['edit_id']);
  $stmt = $pdo->prepare("SELECT * FROM `$table_users` WHERE id = ?");
  $stmt->execute([$edit_id]);
  $edit_user = $stmt->fetch();
}

?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8">
  <title>單位代號設定</title>
  <style>
    body {
      font-family: "微軟正黑體", sans-serif;
      background-color: #f5f5f5;
      padding: 40px;
    }
    .form-container {
      max-width: 900px;
      min-width: 760px;
      margin: auto;
      background-color: #fff;
      padding: 10px;
      border-radius: 20px;
      box-shadow: 0 0 8px rgba(0,0,0,0.1);
    }
    h2 {
      text-align: center;
      margin-bottom: 25px;
      color: #333;
    }
    .form-row {
      display: flex;
      gap: 20px;
      margin-bottom: 10px;
    }
    .form-group {
      margin-right: 20px;
      margin-bottom: 10px;
      flex: 1;
    }
    .form-group label {
      display: block;
      font-weight: bold;
      margin-bottom: 5px;
    }
    .form-group input[type="text"] {
      width: 100%;
      padding: 6px;
      border: 1px solid #ccc;
      border-radius: 4px;
    }
    .small-input input[type="text"] {
      width: 68px;
    }
    table {
      width: 100%;
      margin-top: 20px;
      border-collapse: collapse;
    }
    table th, table td {
      border: 1px solid #ccc;
      padding: 6px;
      text-align: center;
    }
  </style>
</head>
<body>
<div class="form-container">
<h2><?= $edit_mode ? '✏ 編輯使用者' : '➕ 新增 / 🔍 查詢　單位' ?></h2>
<?php if (!empty($_SESSION['msg'])): ?>
<div id="flash-msg" style="color: rgb(52, 77, 241); margin-bottom: 10px;">
<?= htmlspecialchars($_SESSION['msg']) ?>
</div>
<?php unset($_SESSION['msg']); endif; ?>
<?php if (isset($_GET['error']) && $_GET['error'] == 1): ?>
<div style="color: red; margin-bottom: 10px;">
❌ 帳號「<?= htmlspecialchars($_GET['username'] ?? '') ?>」已存在，請更換帳號 ❗
</div>
<?php endif; ?>
<?php if (isset($_GET['error']) && $_GET['error'] == 2): ?>
<div style="color: red; margin-bottom: 10px;">
❌ 【新增】「代號」、「簡稱」、「轉入代號」為必填 ❗
</div>
<?php endif; ?>

<form method="get" action="" data-table="<?= $table_users ?>">
<div class="form-row">
  <div class="form-group small-input">
    <label for="code">代號：</label>
    <input type="text" id="code" name="code" data-check="recv_code" value="<?= htmlspecialchars($_GET['code'] ?? $edit_user['recv_code'] ?? '') ?>" placeholder="新增必填">
    <span id="code-check"></span>
  </div>
  <div class="form-group" style="flex: 2;">
    <label for="short_name">簡稱：</label>
    <input type="text" id="short_name" name="short_name" data-check="recv_short_name" value="<?= htmlspecialchars($_GET['short_name'] ?? $edit_user['recv_short_name'] ?? '') ?>" placeholder="新增必填">
    <span id="short_name-check"></span>
  </div>
  <div class="form-group" style="flex: 3;">
    <label for="full_name">全名：</label>
    <input type="text" id="full_name" name="full_name" value="<?= htmlspecialchars($_GET['full_name'] ?? $edit_user['recv_full_name'] ?? '') ?>">
  </div>
  <div class="form-group small-input">
    <label for="transfer_code">轉入代號：</label>
    <input type="text" id="transfer_code" name="transfer_code" data-check="transfer_code" value="<?= htmlspecialchars($_GET['transfer_code'] ?? $edit_user['transfer_code'] ?? '') ?>" placeholder="新增必填">
    <span id="transfer_code-check"></span>
  </div>
</div>
<div class="form-row">
  <div class="form-group">
    <label for="tax_id">統編：</label>
    <input type="text" id="tax_id" name="tax_id" value="<?= htmlspecialchars($_GET['tax_id'] ?? $edit_user['tax_id'] ?? '') ?>">
  </div>
  <div class="form-group" style="flex: 2;">
    <label for="approve_no">核准文號：</label>
    <input type="text" id="approve_no" name="approve_no" value="<?= htmlspecialchars($_GET['approve_no'] ?? $edit_user['approve_no'] ?? '') ?>">
  </div>
  <div class="form-group" style="flex: 3;">
    <label for="address">登記地址：</label>
    <input type="text" id="address" name="address" value="<?= htmlspecialchars($_GET['address'] ?? $edit_user['address'] ?? '') ?>">
  </div>
</div>
<div class="form-row">
  <div class="form-group" style="flex: 1;">
    <label for="memo">備註：</label>
    <input type="text" id="memo" name="memo" value="<?= htmlspecialchars($_GET['memo'] ?? $edit_user['memo'] ?? '') ?>">
  </div>
</div>
<?php if ($edit_mode): ?>
  <input type="hidden" name="id" value="<?= htmlspecialchars($edit_user['id']) ?>">
  <input type="hidden" name="original_code" value="<?= htmlspecialchars($edit_user['recv_code']) ?>">
  <button type="submit" formaction="save_Receiveno.php" formmethod="post" class="need-duplicate-check">更新</button>
<?php else: ?>
  <button type="submit" formaction="save_Receiveno.php" formmethod="post" class="need-duplicate-check">新增</button>
  <button type="submit" name="action" value="search" formaction="<?= $_SERVER['PHP_SELF'] ?>" formmethod="get">查詢</button>
<?php endif; ?>
</form>

<div style="display: flex; align-items: center; justify-content: space-between; margin-top: 20px;">
  <h3>使用者清單</h3>
  <button onclick="toggleActiveFilter()">篩掉停用否</button>
</div>

<table>
<thead>
  <tr>
    <th>代號</th>
    <th>簡稱</th>
    <th>轉入代號</th>
    <th>狀態</th>
    <th>動作</th>
  </tr>
</thead>
<tbody>
<?php foreach ($users as $user): ?>
<tr data-active="<?= $user['is_active'] ?>">
  <td><?= htmlspecialchars($user['recv_code']) ?></td>
  <td><?= htmlspecialchars($user['recv_short_name']) ?></td>
  <td><?= htmlspecialchars($user['transfer_code']) ?></td>
  <td>
    <?= $user['is_active'] ? '✅ 啟用' : '⛔ 停用' ?>
    <form method="post" action="save_Receiveno.php" style="display:inline;">
      <input type="hidden" name="toggle_id" value="<?= $user['id'] ?>">
      <button type="submit"><?= $user['is_active'] ? '停用' : '啟用' ?></button>
    </form>
  </td>
  <td><a href="?edit_id=<?= $user['id'] ?>">✏ 編輯</a></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
<script src="./js/common_ui.js"></script>
</body>
</html>

