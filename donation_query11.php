<?php
session_start();
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: dn_login.html");
  exit;
}

require_once "functions.php";// 載入共用函式
$pdo = get_pdo_connection($config_default_name); // PDO 連線

// 下拉選單資料從資料庫撈出來顯示為「code - name」
$donate_method_options = getOptionsForSelect($pdo, 'dn_method', 'method_code', 'method_name', 'is_active = 1', true);
$receiveno_options     = getOptionsForSelect($pdo, 'dn_receiveno', 'recv_code', 'recv_short_name', 'is_active = 1', true);
$department_options    = getOptionsForSelect($pdo, 'dn_department', 'dept_code', 'dept_name', 'is_active = 1', true);
$project_options       = getOptionsForSelect($pdo, 'dn_project', 'project_code', 'project_name', 'is_active = 1', true);
$area_options          = getOptionsForSelect($pdo, 'dn_area', 'area_code', 'area_name', 'is_active = 1', true);

// 處理多選查詢條件 function
function buildInClause($field, $input, &$conditions, &$params) {
  $values = array_filter(array_map('trim', explode(',', $input)));
  if ($values) {
    $placeholders = implode(',', array_fill(0, count($values), '?'));
    $conditions[] = "$field IN ($placeholders)";
    array_push($params, ...$values);
  }
}

// 讀取查詢條件
$conditions = [];
$params = [];

if (!empty($_GET['receipt_no'])) {
  $conditions[] = 'receipt_no = ?';
  $params[] = $_GET['receipt_no'];
}
if (!empty($_GET['donate_date_start'])) {
  $conditions[] = 'donate_date >= ?';
  $params[] = $_GET['donate_date_start'];
}
if (!empty($_GET['donate_date_end'])) {
  $conditions[] = 'donate_date <= ?';
  $params[] = $_GET['donate_date_end'];
}
if (!empty($_GET['receipt_date_start'])) {
  $conditions[] = 'receipt_date >= ?';
  $params[] = $_GET['receipt_date_start'];
}
if (!empty($_GET['receipt_date_end'])) {
  $conditions[] = 'receipt_date <= ?';
  $params[] = $_GET['receipt_date_end'];
}
if (!empty($_GET['amount_min'])) {
  $conditions[] = 'amount >= ?';
  $params[] = $_GET['amount_min'];
}
if (!empty($_GET['amount_max'])) {
  $conditions[] = 'amount <= ?';
  $params[] = $_GET['amount_max'];
}
if (!empty($_GET['donate_method'])) {
  buildInClause('donate_method', $_GET['donate_method'], $conditions, $params);
}
if (!empty($_GET['receiveno'])) {
  buildInClause('receiveno', $_GET['receiveno'], $conditions, $params);
}
if (!empty($_GET['department'])) {
  buildInClause('department', $_GET['department'], $conditions, $params);
}
if (!empty($_GET['project'])) {
  buildInClause('project', $_GET['project'], $conditions, $params);
}
if (!empty($_GET['area'])) {
  buildInClause('area', $_GET['area'], $conditions, $params);
}
if (!empty($_GET['donor_name'])) {
  $conditions[] = 'donor_name LIKE ?';
  $params[] = '%' . $_GET['donor_name'] . '%';
}
if (!empty($_GET['receipt_title'])) {
  $conditions[] = 'receipt_title LIKE ?';
  $params[] = '%' . $_GET['receipt_title'] . '%';
}
if (!empty($_GET['committee_name'])) {
  $conditions[] = 'committee_name LIKE ?';
  $params[] = '%' . $_GET['committee_name'] . '%';
}
if (!empty($_GET['memo'])) {
  $conditions[] = 'memo LIKE ?';
  $params[] = '%' . $_GET['memo'] . '%';
}

if (!empty($_GET['upload_tax'])) {
  $conditions[] = 'upload_tax LIKE ?';
  $params[] = '%' . $_GET['upload_tax'] . '%';
}

if (!empty($_GET['not_tax_deductible'])) {
  $conditions[] = 'not_tax_deductible LIKE ?';
  $params[] = '%' . $_GET['not_tax_deductible'] . '%';
}

if (!empty($_GET['year_adjustment'])) {
  $conditions[] = 'year_adjustment LIKE ?';
  $params[] = '%' . $_GET['year_adjustment'] . '%';
}



// 狀態處理（預設為 final）
$status = $_GET['status'] ?? 'final';
// 只有非空字串才查詢狀態條件
if ($status !== '') {
  $conditions[] = 'status = ?';
  $params[] = $status;
}

// 組合 SQL
$where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
$sql = "SELECT id, receipt_no, deposit_date, donate_method, receiveno, department, receipt_title, amount, donor_name, area FROM dn_receipt $where ORDER BY deposit_date DESC LIMIT 100";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$results = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8">
  <title>捐款查詢</title>
  <style>
    body { font-family: "微軟正黑體", sans-serif; padding: 20px; background-color: #f9f9f9; }
    .container { max-width: 900px; min-width: 820px; margin: auto; }
    .row { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 10px; }
    .field { flex: 1 1 150px; display: flex; flex-direction: column; }
    label { font-size: 14px; margin-bottom: 4px; }
    table { width: 100%; border-collapse: collapse; margin-top: 30px; }
    th, td { border: 1px solid #aaa; padding: 8px; text-align: left; }
    th { background-color: #eee; }
    input, select { padding: 6px; font-size: 14px; height: 36px; }
    .row.inline-label { align-items: flex-end; }
    .delimiter { padding: 0 6px; margin-top: 26px; }
    input[type="checkbox"] {
      transform: scale(1.2);
      margin-top: 0px;
      align-self: flex-start;
    }
    .field-group {
      flex: 1 1 100px;
      width: 100%;
      min-width: 10px;
      display: flex;
      flex-direction: column;
    }

    /* 欄位寬度等級 */
    .field-group.xxs { flex: 0 0 15px; max-width: 15px;}
    .field-group.xss { flex: 0 0 60px; max-width: 60px;}
    .field-group.xs { flex: 0 0 80px; max-width: 80px;}
    .field-group.ss { flex: 0 0 100px; max-width: 100px;}
    .field-group.sm { flex: 0 0 120px; min-width: 120px;}
    .field-group.smd { flex: 1 1 120px; min-width: 120px;}
    .field-group.mm { flex: 0 0 140px; min-width: 120px;}
    .field-group.ll { flex: 0 0 200px; min-width: 200px;}
    .field-group.lg { flex: 2 1 200px; min-width: 200px; }

    /* 特別處理 Chrome/Edge 的日期欄位內文字大小 */
    input[type="date"]::-webkit-datetime-edit {
    font-size: 12px;
    }

    input[type="text"],
    input[type="date"],
    input[type="email"],
    select {
      padding: 6px 8px;
      font-size: 14px;
      height: 36px;
      line-height: 1.2;
      box-sizing: border-box;
      width: 100%;
      min-width: 0px;
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
    }

      .chip-container {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-top: 6px;
  }
  .chip {
    display: inline-block;
    padding: 4px 10px;
    font-size: 13px;
    border: 1px solid #ccc;
    background-color: #f2f2f2;
    border-radius: 15px;
    cursor: pointer;
    user-select: none;
  }
  .chip.selected {
    background-color: #337ab7;
    color: #fff;
    border-color: #2e6da4;
  }
  </style>
</head>
<body>
  <h2>捐款查詢</h2>
  <div class="container">
    <form method="get">
     <div class="row">
      <div class="field-group mm">
        <label>收據編號</label>
        <input type="text" name="receipt_no" value="<?= htmlspecialchars($_GET['receipt_no'] ?? '') ?>">
      </div>

      <div class="field-group sm">
        <label>捐款日期</label>
        <input type="date" name="donate_date_start" value="<?= htmlspecialchars($_GET['donate_date_start'] ?? '') ?>">
      </div>
       <div style="margin-top: 30px;">~</div>
      <div style="margin-top: 22px;" class="field-group sm">
        <input type="date" name="donate_date_end" value="<?= htmlspecialchars($_GET['donate_date_end'] ?? '') ?>">
      </div>

       <div class="field-group sm">
        <label>收據日期</label>
        <input type="date" name="receipt_date_start" value="<?= htmlspecialchars($_GET['receipt_date_start'] ?? '') ?>">
       </div>
       <div style="margin-top: 30px;">~</div>
       <div style="margin-top: 22px;" class="field-group sm">
        <input type="date" name="receipt_date_end" value="<?= htmlspecialchars($_GET['receipt_date_end'] ?? '') ?>">
       </div>

      <div class="field-group ss">
        <label>收據狀態</label>
        <select name="status">
          <option value="" <?= $status === '' ? 'selected' : '' ?>>全部</option>
          <option value="draft" <?= $status === 'draft' ? 'selected' : '' ?>>編輯中</option>
          <option value="final" <?= $status === 'final' ? 'selected' : '' ?>>正式</option>
          <option value="void"  <?= $status === 'void' ? 'selected' : '' ?>>作廢</option>
        </select>
      </div>
     </div>
      <!--下一行-->
      <div class="row">
        <div class="field-group mm">
          <label>捐款方式</label>
          <input type="text" id="donate_method" name="donate_method" value="<?= htmlspecialchars($_GET['donate_method'] ?? '') ?>">
          <select onchange="addToInput('donate_method', this.value)">
            <option value="">查詢捐款方式</option>
            <?php foreach ($donate_method_options as $code => $label): ?>
              <option value="<?= $code ?>"><?= $label ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="field-group mm">
          <label>單位</label>
          <input type="text" id="receiveno" name="receiveno" value="<?= htmlspecialchars($_GET['receiveno'] ?? '') ?>">
          <div class="chip-container" id="receiveno-chips">
            <?php foreach ($receiveno_options as $code => $label): ?>
              <span class="chip" data-code="<?= htmlspecialchars($code) ?>"><?= htmlspecialchars($label) ?></span>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="field-group mm">
          <label>部門</label>
          <input type="text" id="department" name="department" value="<?= htmlspecialchars($_GET['department'] ?? '') ?>">
          <select onchange="addToInput('department', this.value)">
            <option value="">查詢部門</option>
            <?php foreach ($department_options as $code => $label): ?>
              <option value="<?= $code ?>"><?= $label ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="field-group mm">
          <label>專案</label>
          <input type="text" id="project" name="project" value="<?= htmlspecialchars($_GET['project'] ?? '') ?>">
          <select onchange="addToInput('project', this.value)">
            <option value="">查詢專案</option>
            <?php foreach ($project_options as $code => $label): ?>
              <option value="<?= $code ?>"><?= $label ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="field-group mm">
          <label>區別</label>
          <input type="text" id="area" name="area" value="<?= htmlspecialchars($_GET['area'] ?? '') ?>">
          <select onchange="addToInput('area', this.value)">
            <option value="">查詢區別</option>
            <?php foreach ($area_options as $code => $label): ?>
              <option value="<?= $code ?>"><?= $label ?></option>
            <?php endforeach; ?>
          </select>
        </div>

       <div class="field-group xxs">
        <label style="line-height: 1;">上傳國稅</label>
        <input type="checkbox" name="upload_tax" value="1" <?= isset($_GET['upload_tax']) ? 'checked' : '' ?>>
       </div>

       <div class="field-group xxs">
        <label style="line-height: 1;">不可抵稅</label>
        <input type="checkbox" name="not_tax_deductible" value="1" <?= isset($_GET['not_tax_deductible']) ? 'checked' : '' ?>>
       </div>

       <div class="field-group xxs">
        <label style="line-height: 1;">年度調帳</label>
        <input type="checkbox" name="year_adjustment" value="1" <?= isset($_GET['year_adjustment']) ? 'checked' : '' ?>>
       </div>

      </div>

        <!--下一行-->
        <div class="row">
         <div class="field-group mm">
          <label>捐款人</label>
          <input type="text" name="donor_name" value="<?= htmlspecialchars($_GET['donor_name'] ?? '') ?>">
         </div>
         
         <div class="field-group mm">
          <label>收據抬頭</label>
          <input type="text" name="receipt_title" value="<?= htmlspecialchars($_GET['receipt_title'] ?? '') ?>">
         </div>

         <div class="field-group xs">
          <label>金額</label>
          <input type="text" inputmode="decimal" name="amount_min" value="<?= htmlspecialchars($_GET['amount_min'] ?? '') ?>">
         </div>
         <div style="margin-top: 30px;">~</div>
         <div style="margin-top: 22px;" class="field-group xs">
          <input type="text" inputmode="decimal" name="amount_max" value="<?= htmlspecialchars($_GET['amount_max'] ?? '') ?>">
         </div>

         <div class="field">
        <label>委員姓名</label>
        <input type="text" name="committee_name" value="<?= htmlspecialchars($_GET['committee_name'] ?? '') ?>">
        </div>

     </div>
    </div>

      <button type="submit">查詢</button>
    </form>

    <?php if ($_GET): ?>
      <?php if ($results): ?>
        <table>
          <tr>
            <th>收據編號</th><th>入帳日期</th><th>單位</th><th>部門</th><th>收據抬頭</th><th>金額</th><th>捐款人</th><th>區別</th><th>查詢</th>
          </tr>
          <?php foreach ($results as $row): ?>
            <tr>
              <td><?= htmlspecialchars($row['receipt_no']) ?></td>
              <td><?= htmlspecialchars($row['deposit_date']) ?></td>
              <td><?= htmlspecialchars($row['receiveno']) ?></td>
              <td><?= htmlspecialchars($row['department']) ?></td>
              <td><?= htmlspecialchars($row['receipt_title']) ?></td>
              <td><?= htmlspecialchars(number_format($row['amount'], 2)) ?></td>
              <td><?= htmlspecialchars($row['donor_name']) ?></td>
              <td><?= htmlspecialchars($row['area']) ?></td>
              <td><a href="donation_manual.php?id=<?= $row['id'] ?>" target="_blank">查看</a></td>
            </tr>
          <?php endforeach; ?>
        </table>
      <?php else: ?>
        <div class="no-result">找不到符合條件的資料。</div>
      <?php endif; ?>
    <?php endif; ?>
  </div>

  <script>
    function addToInput(fieldId, value) {
      if (!value) return;
      const input = document.getElementById(fieldId);
      const current = input.value.trim();
      const list = current ? current.split(',').map(v => v.trim()) : [];
      if (!list.includes(value)) {
        list.push(value);
        input.value = list.join(',');
      }
    }
  </script>
</body>
</html>
