<?php
session_start();
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: dn_login.html");
  exit;
}

require_once "functions.php"; // 載入共用函式
date_default_timezone_set('Asia/Taipei');

$pdo = get_pdo_connection($config_default_name); // PDO 連線

// 下拉選單「code - name」
$donate_method_options = getOptionsForSelect($pdo, 'dn_method', 'method_code', 'method_name', 'is_active = 1', true);
$receiveno_options     = getOptionsForSelect($pdo, 'dn_receiveno', 'recv_code',   'recv_short_name', 'is_active = 1', true);
$department_options    = getOptionsForSelect($pdo, 'dn_department', 'dept_code',  'dept_name', 'is_active = 1', true);
$project_options       = getOptionsForSelect($pdo, 'dn_project', 'project_code',  'project_name', 'is_active = 1', true);
$area_options          = getOptionsForSelect($pdo, 'dn_area', 'area_code',        'area_name', 'is_active = 1', true);

// 共同小工具
foreach ($_GET as $k => $v) {
  if (is_string($v)) $_GET[$k] = trim($v);
}
function likeTerm($s) {
  $s = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], (string)$s);
  return '%' . $s . '%';
}
function normalizeCommaList($s) {
  $parts = array_filter(array_map('trim', explode(',', (string)$s)), fn($x) => $x !== '');
  $seen = [];
  $out = [];
  foreach ($parts as $p) {
    if (!isset($seen[$p])) { $seen[$p] = true; $out[] = $p; }
  }
  return implode(',', $out);
}
function buildInClause($field, $input, &$conditions, &$params) {
  $input = normalizeCommaList($input);
  if ($input === '') return;
  $raw = explode(',', $input);
  $values = [];
  foreach ($raw as $v) {
    if (strlen($v) <= 32 && preg_match('/^[A-Za-z0-9_.\-]+$/', $v)) {
      $values[] = $v;
    }
  }
  if ($values) {
    $placeholders = implode(',', array_fill(0, count($values), '?'));
    $conditions[] = "$field IN ($placeholders)";
    array_push($params, ...$values);
  }
}
$normNum = function($s) {
  if ($s === null || $s === '') return $s;
  return str_replace([',','，'], '', $s);
};

// 讀取查詢條件並修正區間
$conditions = [];
$params = [];

if (!empty($_GET['receipt_no'])) {
  $conditions[] = 'receipt_no = ?';
  $params[] = $_GET['receipt_no'];
}

if (!empty($_GET['donate_date_start']) && !empty($_GET['donate_date_end']) &&
    $_GET['donate_date_start'] > $_GET['donate_date_end']) {
  [$_GET['donate_date_start'], $_GET['donate_date_end']] = [$_GET['donate_date_end'], $_GET['donate_date_start']];
}
if (!empty($_GET['donate_date_start'])) {
  $conditions[] = 'donate_date >= ?';
  $params[] = $_GET['donate_date_start'];
}
if (!empty($_GET['donate_date_end'])) {
  $conditions[] = 'donate_date <= ?';
  $params[] = $_GET['donate_date_end'];
}

if (!empty($_GET['receipt_date_start']) && !empty($_GET['receipt_date_end']) &&
    $_GET['receipt_date_start'] > $_GET['receipt_date_end']) {
  [$_GET['receipt_date_start'], $_GET['receipt_date_end']] = [$_GET['receipt_date_end'], $_GET['receipt_date_start']];
}
if (!empty($_GET['receipt_date_start'])) {
  $conditions[] = 'receipt_date >= ?';
  $params[] = $_GET['receipt_date_start'];
}
if (!empty($_GET['receipt_date_end'])) {
  $conditions[] = 'receipt_date <= ?';
  $params[] = $_GET['receipt_date_end'];
}

if (isset($_GET['amount_min'])) $_GET['amount_min'] = $normNum($_GET['amount_min']);
if (isset($_GET['amount_max'])) $_GET['amount_max'] = $normNum($_GET['amount_max']);
if ($_GET['amount_min'] !== '' && $_GET['amount_max'] !== '' && is_numeric($_GET['amount_min']) && is_numeric($_GET['amount_max'])) {
  if ((float)$_GET['amount_min'] > (float)$_GET['amount_max']) {
    [$a,$b] = [$_GET['amount_max'], $_GET['amount_min']];
    $_GET['amount_min'] = $a; $_GET['amount_max'] = $b;
  }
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
  $conditions[] = "donor_name LIKE ? ESCAPE '\\\\'";
  $params[] = likeTerm($_GET['donor_name']);
}
if (!empty($_GET['receipt_title'])) {
  $conditions[] = "receipt_title LIKE ? ESCAPE '\\\\'";
  $params[] = likeTerm($_GET['receipt_title']);
}
if (!empty($_GET['committee_name'])) {
  $conditions[] = "committee_name LIKE ? ESCAPE '\\\\'";
  $params[] = likeTerm($_GET['committee_name']);
}

// 勾選即代表 1
if (isset($_GET['upload_tax']))         $conditions[] = 'upload_tax = 1';
if (isset($_GET['not_tax_deductible'])) $conditions[] = 'not_tax_deductible = 1';
if (isset($_GET['year_adjustment']))    $conditions[] = 'year_adjustment = 1';

// 狀態（預設 final；空字串代表全部）
$status = isset($_GET['status']) ? $_GET['status'] : 'final';
if ($status !== '') {
  $conditions[] = 'status = ?';
  $params[] = $status;
}

// where
$where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';

// 分頁
$per_page = isset($_GET['per_page']) ? (int)$_GET['per_page'] : 50;
if ($per_page < 10) $per_page = 10;
if ($per_page > 200) $per_page = 200;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $per_page;

// 總筆數與總金額
$sqlCount = "SELECT COUNT(*) AS cnt, COALESCE(SUM(amount),0) AS total_amt FROM dn_receipt $where";
$stmt = $pdo->prepare($sqlCount);
$stmt->execute($params);
$meta = $stmt->fetch(PDO::FETCH_ASSOC);
$total_rows = (int)$meta['cnt'];
$total_amount = (float)$meta['total_amt'];

// 主查詢
$sql = "SELECT id, receipt_no, deposit_date, receiveno, department, receipt_title, amount, donor_name, area
        FROM dn_receipt
        $where
        ORDER BY deposit_date DESC, id DESC
        LIMIT ? OFFSET ?";
$stmt = $pdo->prepare($sql);

// 綁定一般參數
$idx = 1;
foreach ($params as $p) {
  $stmt->bindValue($idx++, $p);
}
// LIMIT/OFFSET 綁定為整數
$stmt->bindValue($idx++, (int)$per_page, PDO::PARAM_INT);
$stmt->bindValue($idx++, (int)$offset, PDO::PARAM_INT);

$stmt->execute();
$results = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 分頁網址
function buildPageUrl($page) {
  $q = $_GET;
  $q['page'] = $page;
  return '?' . http_build_query($q);
}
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
    table { width: 100%; border-collapse: collapse; margin-top: 20px; }
    th, td { border: 1px solid #aaa; padding: 8px; text-align: left; }
    th { background-color: #eee; position: sticky; top: 0; }
    .xxs { width: 60px; }
    .xs  { width: 80px; }
    .ss  { width: 100px; }
    .sm  { width: 120px; }
    .mm  { width: 140px; }
    .ll  { width: 200px; }
    input[type="date"]::-webkit-datetime-edit { font-size: 12px; }
    .summary { margin-top: 10px; }
    .pager a { margin: 0 6px; }
    .no-result { margin-top: 12px; color: #666; }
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
          <select onchange="addToInputDedup('donate_method', this.value)">
            <option value="">查詢捐款方式</option>
            <?php foreach ($donate_method_options as $code => $label): ?>
              <option value="<?= htmlspecialchars($code) ?>"><?= htmlspecialchars($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="field-group mm">
          <label>單位</label>
          <input type="text" id="receiveno" name="receiveno" value="<?= htmlspecialchars($_GET['receiveno'] ?? '') ?>">
          <select onchange="addToInputDedup('receiveno', this.value)">
            <option value="">查詢單位</option>
            <?php foreach ($receiveno_options as $code => $label): ?>
              <option value="<?= htmlspecialchars($code) ?>"><?= htmlspecialchars($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="field-group mm">
          <label>部門</label>
          <input type="text" id="department" name="department" value="<?= htmlspecialchars($_GET['department'] ?? '') ?>">
          <select onchange="addToInputDedup('department', this.value)">
            <option value="">查詢部門</option>
            <?php foreach ($department_options as $code => $label): ?>
              <option value="<?= htmlspecialchars($code) ?>"><?= htmlspecialchars($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="field-group mm">
          <label>專案</label>
          <input type="text" id="project" name="project" value="<?= htmlspecialchars($_GET['project'] ?? '') ?>">
          <select onchange="addToInputDedup('project', this.value)">
            <option value="">查詢專案</option>
            <?php foreach ($project_options as $code => $label): ?>
              <option value="<?= htmlspecialchars($code) ?>"><?= htmlspecialchars($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="field-group mm">
          <label>區別</label>
          <input type="text" id="area" name="area" value="<?= htmlspecialchars($_GET['area'] ?? '') ?>">
          <select onchange="addToInputDedup('area', this.value)">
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
      <div class="summary">
        <div>符合條件：<?= number_format($total_rows) ?> 筆，金額合計：<?= number_format($total_amount, 2) ?></div>
        <div class="pager" style="margin-top:6px;">
          每頁
          <select onchange="location.href='?' + updateQuery('per_page', this.value)">
            <?php foreach ([20,50,100,200] as $pp): ?>
              <option value="<?= $pp ?>" <?= $per_page===$pp?'selected':'' ?>><?= $pp ?></option>
            <?php endforeach; ?>
          </select>
          筆　頁次：<?= $page ?> / <?= max(1, ceil($total_rows / $per_page)) ?>
          <?php if ($page > 1): ?>
            <a href="<?= htmlspecialchars(buildPageUrl(1)) ?>">« 首頁</a>
            <a href="<?= htmlspecialchars(buildPageUrl($page-1)) ?>">‹ 上一頁</a>
          <?php endif; ?>
          <?php if ($offset + $per_page < $total_rows): ?>
            <a href="<?= htmlspecialchars(buildPageUrl($page+1)) ?>">下一頁 ›</a>
            <a href="<?= htmlspecialchars(buildPageUrl(ceil($total_rows/$per_page))) ?>">末頁 »</a>
          <?php endif; ?>
          ｜ <a href="
          ?<?= htmlspecialchars(http_build_query($_GET)) ?>" target="_blank">匯出 CSV</a>
        </div>
      </div>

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
  <script>
    function updateQuery(key, val) {
      const u = new URL(location.href);
      u.searchParams.set(key, val);
      u.searchParams.set('page', '1');
      return u.searchParams.toString();
    }
    function addToInputDedup(id, value) {
      if (!value) return;
      const input = document.getElementById(id);
      const set = new Set(input.value.split(',').map(s => s.trim()).filter(Boolean));
      set.add(value);
      input.value = Array.from(set).join(',');
    }
  </script>
</body>
</html>
