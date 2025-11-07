<?php
session_start();
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: dn_login.html");
  exit;
}

require_once "functions.php"; // 載入共用函式
$pdo = get_pdo_connection($config_default_name); //PDO 連線

// 下拉選單「code - name」
$donate_method_options = getOptionsForSelect($pdo, 'dn_method', 'method_code', 'method_name', 'is_active = 1', true);
$receiveno_options     = getOptionsForSelect($pdo, 'dn_receiveno', 'recv_code',   'recv_short_name', 'is_active = 1', true);
$department_options    = getOptionsForSelect($pdo, 'dn_department', 'dept_code',  'dept_name', 'is_active = 1', true);
$project_options       = getOptionsForSelect($pdo, 'dn_project', 'project_code',  'project_name', 'is_active = 1', true);
$area_options          = getOptionsForSelect($pdo, 'dn_area', 'area_code',        'area_name', 'is_active = 1', true);

// 處理多選查詢條件（逗號分隔）
function buildInClause($field, $input, &$conditions, &$params) {
  $raw = array_map('trim', explode(',', (string)$input));
  $values = [];
  foreach ($raw as $v) {
    if ($v === '') continue;
    // 安全：限制長度與允許字元（依你實際 code 規則調整）
    if (strlen($v) <= 32 && preg_match('/^[A-Za-z0-9_\-]+$/', $v)) {
      $values[] = $v;
    }
  }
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

if (isset($_GET['amount_min']) && $_GET['amount_min'] !== '' && is_numeric($_GET['amount_min'])) {
  $conditions[] = 'amount >= ?';
  $params[] = (float)$_GET['amount_min'];
}
if (isset($_GET['amount_max']) && $_GET['amount_max'] !== '' && is_numeric($_GET['amount_max'])) {
  $conditions[] = 'amount <= ?';
  $params[] = (float)$_GET['amount_max'];
}

if (!empty($_GET['donate_method'])) buildInClause('donate_method', $_GET['donate_method'], $conditions, $params);
if (!empty($_GET['receiveno']))     buildInClause('receiveno',     $_GET['receiveno'],     $conditions, $params);
if (!empty($_GET['department']))    buildInClause('department',    $_GET['department'],    $conditions, $params);
if (!empty($_GET['project']))       buildInClause('project',       $_GET['project'],       $conditions, $params);
if (!empty($_GET['area']))          buildInClause('area',          $_GET['area'],          $conditions, $params);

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

// 勾選即代表 1
if (isset($_GET['upload_tax']))        { $conditions[] = 'upload_tax = 1'; }
if (isset($_GET['not_tax_deductible'])){ $conditions[] = 'not_tax_deductible = 1'; }
if (isset($_GET['year_adjustment']))   { $conditions[] = 'year_adjustment = 1'; }

// 狀態（預設 final；空字串代表全部）
$status = isset($_GET['status']) ? $_GET['status'] : 'final';
if ($status !== '') {
  $conditions[] = 'status = ?';
  $params[] = $status;
}

// SQL
$where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
$sql = "SELECT id, receipt_no, deposit_date, receiveno, department, receipt_title, amount, donor_name, area
        FROM dn_receipt
        $where
        ORDER BY deposit_date DESC
        LIMIT 100";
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
    .row { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 10px; align-items: flex-end; }
    .field-group { display: flex; flex-direction: column; }
    label { font-size: 14px; margin-bottom: 4px; }
    input, select { padding: 6px; font-size: 14px; height: 36px; line-height: 1.2; }
    table { width: 100%; border-collapse: collapse; margin-top: 30px; }
    th, td { border: 1px solid #aaa; padding: 8px; text-align: left; }
    th { background-color: #eee; }
    .xxs { width: 60px; }
    .xs  { width: 80px; }
    .ss  { width: 100px; }
    .sm  { width: 120px; }
    .mm  { width: 140px; }
    .ll  { width: 200px; }
    input[type="date"]::-webkit-datetime-edit { font-size: 12px; }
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
        <div>~</div>
        <div class="field-group sm">
          <input type="date" name="donate_date_end" value="<?= htmlspecialchars($_GET['donate_date_end'] ?? '') ?>">
        </div>

        <div class="field-group sm">
          <label>收據日期</label>
          <input type="date" name="receipt_date_start" value="<?= htmlspecialchars($_GET['receipt_date_start'] ?? '') ?>">
        </div>
        <div>~</div>
        <div class="field-group sm">
          <input type="date" name="receipt_date_end" value="<?= htmlspecialchars($_GET['receipt_date_end'] ?? '') ?>">
        </div>

        <div class="field-group ss">
          <label>收據狀態</label>
          <select name="status">
            <option value=""      <?= $status === ''       ? 'selected' : '' ?>>全部</option>
            <option value="draft" <?= $status === 'draft'  ? 'selected' : '' ?>>編輯中</option>
            <option value="final" <?= $status === 'final'  ? 'selected' : '' ?>>正式</option>
            <option value="void"  <?= $status === 'void'   ? 'selected' : '' ?>>作廢</option>
          </select>
        </div>
      </div>

      <div class="row">
        <div class="field-group mm">
          <label>捐款方式</label>
          <input type="text" id="donate_method" name="donate_method" value="<?= htmlspecialchars($_GET['donate_method'] ?? '') ?>">
          <select onchange="addToInput('donate_method', this.value)">
            <option value="">查詢捐款方式</option>
            <?php foreach ($donate_method_options as $code => $label): ?>
              <option value="<?= htmlspecialchars($code) ?>"><?= htmlspecialchars($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="field-group mm">
          <label>單位</label>
          <input type="text" id="receiveno" name="receiveno" value="<?= htmlspecialchars($_GET['receiveno'] ?? '') ?>">
          <select onchange="addToInput('receiveno', this.value)">
            <option value="">查詢單位</option>
            <?php foreach ($receiveno_options as $code => $label): ?>
              <option value="<?= htmlspecialchars($code) ?>"><?= htmlspecialchars($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="field-group mm">
          <label>部門</label>
          <input type="text" id="department" name="department" value="<?= htmlspecialchars($_GET['department'] ?? '') ?>">
          <select onchange="addToInput('department', this.value)">
            <option value="">查詢部門</option>
            <?php foreach ($department_options as $code => $label): ?>
              <option value="<?= htmlspecialchars($code) ?>"><?= htmlspecialchars($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="field-group mm">
          <label>專案</label>
          <input type="text" id="project" name="project" value="<?= htmlspecialchars($_GET['project'] ?? '') ?>">
          <select onchange="addToInput('project', this.value)">
            <option value="">查詢專案</option>
            <?php foreach ($project_options as $code => $label): ?>
              <option value="<?= htmlspecialchars($code) ?>"><?= htmlspecialchars($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="field-group mm">
          <label>區別</label>
          <input type="text" id="area" name="area" value="<?= htmlspecialchars($_GET['area'] ?? '') ?>">
          <select onchange="addToInput('area', this.value)">
            <option value="">查詢區別</option>
            <?php foreach ($area_options as $code => $label): ?>
              <option value="<?= htmlspecialchars($code) ?>"><?= htmlspecialchars($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="field-group xxs">
          <label style="line-height:1;">上傳國稅</label>
          <input type="checkbox" name="upload_tax" value="1" <?= isset($_GET['upload_tax']) ? 'checked' : '' ?>>
        </div>

        <div class="field-group xxs">
          <label style="line-height:1;">不可抵稅</label>
          <input type="checkbox" name="not_tax_deductible" value="1" <?= isset($_GET['not_tax_deductible']) ? 'checked' : '' ?>>
        </div>

        <div class="field-group xxs">
          <label style="line-height:1;">年度調帳</label>
          <input type="checkbox" name="year_adjustment" value="1" <?= isset($_GET['year_adjustment']) ? 'checked' : '' ?>>
        </div>
      </div>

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
        <div>~</div>
        <div class="field-group xs">
          <input type="text" inputmode="decimal" name="amount_max" value="<?= htmlspecialchars($_GET['amount_max'] ?? '') ?>">
        </div>

        <div class="field-group mm">
          <label>委員姓名</label>
          <input type="text" name="committee_name" value="<?= htmlspecialchars($_GET['committee_name'] ?? '') ?>">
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
              <td><?= htmlspecialchars(number_format((float)$row['amount'], 2)) ?></td>
              <td><?= htmlspecialchars($row['donor_name']) ?></td>
              <td><?= htmlspecialchars($row['area']) ?></td>
              <td><a href="donation_manual.php?id=<?= (int)$row['id'] ?>" target="_blank">查看</a></td>
            </tr>
          <?php endforeach; ?>
        </table>
      <?php else: ?>
        <div class="no-result">找不到符合條件的資料。</div>
      <?php endif; ?>
    <?php endif; ?>
  </div>

  <script src="common_ui.js"></script>
</body>
</html>
