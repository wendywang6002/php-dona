<?php
session_start();
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: dn_login.html");
  exit;
}

require_once "functions.php";// 載入共用函式
$pdo = get_pdo_connection($config_default_name); // PDO 連線
$table = 'dn_receipt';
//得$has('can_data_edit', 'Modify')等
$has = get_permission_checker();

// 下拉選單資料從資料庫撈出來顯示為「code - name」(此支在functions.php)
$donate_method_options = getOptionsForSelect($pdo, 'dn_method', 'method_code', 'method_name', 'is_active = 1', true);
$receiveno_options     = getOptionsForSelect($pdo, 'dn_receiveno', 'recv_code', 'recv_short_name', 'is_active = 1', true);
$department_options    = getOptionsForSelect($pdo, 'dn_department', 'dept_code', 'dept_name', 'is_active = 1', true);
$project_options       = ['' => ''] + getOptionsForSelect($pdo, 'dn_project', 'project_code', 'project_name', 'is_active = 1', true);
$sub_project_options   = ['' => ''] + getOptionsForSelect($pdo, 'dn_sub_project', 'sub_project_code', 'sub_project_name', 'is_active = 1', true);
$area_options          = getOptionsForSelect($pdo, 'dn_area', 'area_code', 'area_name', 'is_active = 1', true);

// 程式設定的陣列選項
$data_source_options = [ //資料來源
    '1' => '1-手動輸入',
    '2' => '2-匯入檔案',
    '3' => '3-API 介接',
    '4' => '4-掃描匯入'
];

$correction_item_options = [ //更正項目
    '1' => '1-補發',
    '2' => '2-資料異動',
    '3' => '3-作癈',
];

$issue_method_options = [ //開立方式
    '1' => '1-單次開',
    '2' => '2-年開',
    '3' => '3-立開',
];

$delivery_method_options = [ //遞送方式
    '1' => '1-區窗口',
    '2' => '2-郵寄',
    '3' => '3-免列印',
    '4' => '4-班級',
    '5' => '5-電子郵件',
    '6' => '6-自取',
];

$receipt_type_options = [ //收據類別
    '1' => '1-個人',
    '2' => '2-公司',
];

$print_item_options = [ //列印捐款項目
    '1' => '1-全部項目',
    '2' => '2-主要項目',
    '3' => '3-詳細項目',
    '4' => '4-摘要項目'
];

// 狀態選項
$status_options = [
  'add' => '新增中',
  'draft' => '編輯中',
  'final' => '正式',
  'void' => '作廢'
];

$status_colors = [
  'add'   => 'black',
  'draft' => 'blue',
  'final' => 'green',
  'void'  => 'red'
];

// 取得目前狀態
$status = $_GET['status'] ?? 'add';
$id = $_GET['id'] ?? null;
$record = [];
// 若有 id，讀取該筆資料填入表單
if ($id) {
  $stmt = $pdo->prepare("SELECT * FROM dn_receipt WHERE id = ?");
  $stmt->execute([$id]);
  $record = $stmt->fetch(PDO::FETCH_ASSOC);
  if (!$record) die("找不到資料");

  // ✅ 以資料庫狀態為準
  $status = $record['status'];
}

$status_label = getStatusLabel($status, $status_options);
$status_color = getStatusColor($status, $status_colors);

// 狀態標籤
function getStatusLabel($status, $options) {
  return $options[$status] ?? '未知';
}
// 狀態顏色
function getStatusColor($status, $colors) {
  return $colors[$status] ?? 'gray';
}

// 狀態按鈕 function
function renderActionButtons($status, $id = null, $has = null) {
  echo '<div class="mt-3">';

  switch ($status) {
    case 'add':
      if ($has && $has('can_data_edit', 'Add')) {
        echo '<button type="submit">提交</button>';
        echo '<button type="button" onclick="clearForm()">取消</button>';
      }
      break;

    case 'draft':
      if ($has && $has('can_data_edit', 'Modify')) {
        echo '<button type="submit">編輯完成</button>';
        echo '<button type="button" onclick="setStatusAndSubmit(\'edit_to_final\')">編輯取消</button>';
      }
      break;

    case 'final':
      if ($has && $has('can_data_edit', 'Modify')) {
        echo '<button type="button" onclick="setStatusAndSubmit(\'edit_to_draft\')">編輯</button>';
        echo '<button type="button" onclick="setStatusAndSubmit(\'void\')">作廢</button>';
      }
      break;

    case 'void':
      if ($has && $has('can_data_edit', 'Modify')) {
        echo '<button type="button" onclick="setStatusAndSubmit(\'unvoid\')">取消作廢</button>';
      }
      break;
  }

  echo '</div>';
}

// 狀態切換流程 function
function getNextStatus($action, $currentStatus) {
  $map = [
    'submit' => 'final',
    'edit' => 'draft',
    'void' => 'void',
    'unvoid' => 'draft',
    'cancel' => 'final'
  ];
  return $map[$action] ?? $currentStatus;
}

if ($record) {
  $checkboxFields = ['year_adjustment', 'upload_tax', 'not_tax_deductible', 'publicity', 'is_student'];

  echo "<script>
    document.addEventListener('DOMContentLoaded', function () {";
  
  foreach ($record as $key => $value) {
    if (is_null($value)) continue;

    $escaped = htmlspecialchars($value, ENT_QUOTES);

    if (in_array($key, $checkboxFields)) {
      echo "
        var cb_$key = document.getElementsByName('$key')[0];
        if (cb_$key) cb_$key.checked = " . ($value ? 'true' : 'false') . ";";
    } else {
      echo "
        var el_$key = document.getElementsByName('$key')[0];
        if (el_$key) el_$key.value = \"$escaped\";";
    }
  }

  echo "
    });
  </script>";
}

?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8">
  <title>捐款收據資料表單</title>
  <style>
    body {
      font-family: "微軟正黑體", sans-serif;
      padding: 20px;
      background-color: #f9f9f9;
    }

    .container {
      max-width: 900px;
      min-width: 760px;
      margin: auto;
    }

    form {
      display: flex;
      flex-direction: column;
      gap: 20px;
    }

    .section {
      padding: 15px;
      border: 1px solid #ccc;
      background: #fff;
      border-radius: 4px;
    }

    .section-title {
      font-weight: bold;
      margin-bottom: 10px;
    }

    .row {
      display: flex;
      flex-wrap: wrap;
      gap: 10px;
      margin-bottom: 10px;
    }

    .field-group {
      flex: 1 1 100px;
      width: 100%;
      min-width: 50px;
      display: flex;
      flex-direction: column;
    }

    /* 欄位寬度等級 */
    .field-group.xss { flex: 0 0 40px; max-width: 40px;}
    .field-group.xs { flex: 0 0 80px; max-width: 80px;}
    .field-group.ss { flex: 0 0 100px; max-width: 100px;}
    .field-group.sm { flex: 0 0 120px; min-width: 120px;}
    .field-group.md { flex: 1 1 120px; min-width: 120px;}
    .field-group.ll { flex: 0 0 200px; min-width: 200px;}
    .field-group.lg { flex: 2 1 200px; min-width: 200px; }

    label {
      margin-bottom: 4px;
      font-size: 14px;
    }

    /* 整組欄位壓縮用 */
    .compact-field label {
      font-size: 12px;
      color: #555;
    }

    .compact-field input[type="text"],
    .compact-field input[type="date"],
    .compact-field input[type="email"],
    .compact-field select {
      font-size: 9px !important;
      height: 24px;
      padding: 4px 6px;
      box-sizing: border-box;
    }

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

    input[type="checkbox"] {
      transform: scale(1.2);
      margin-top: 8px;
      align-self: flex-start;
    }
    
    button {
      padding: 6px 10px;
      font-size: 16px;
      height: 30px;
      line-height: 1;
      align-self: flex-start;
    }

    input[readonly]{
      background-color: #eee !important;
      color: #888;
      cursor: not-allowed;
      border: 1px dashed #bbb;
    }

    select[readonly] {
      background-color: #eee !important;
      color: #888;
      cursor: not-allowed;
      border: 1px dashed #bbb;
    }

    input[readonly], select[readonly] {
      background-color: #eee !important;
      color: #888;
      cursor: not-allowed;
      border: 1px dashed #bbb;
    }
  </style>
</head>
<body>
  <?php
echo "<pre>ID: $id\nStatus: $status</pre>";
?>
  <div class="container">
    <form id="donationForm" method="post" action="save_donation.php"> 
      <input type="hidden" name="id" value="<?= htmlspecialchars($id) ?>">
      <input type="hidden" name="status" id="statusField" value="<?= htmlspecialchars($status) ?>"> 

      <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px;">
      <div style="display: flex; align-items: center; gap: 10px;">
        <h2 style="margin: 0;">捐款收據資料表單</h2>
        <?php renderActionButtons($status, $id, $has); ?>
        <span id="statusText" style="color: green; font-size: 14px;"></span>
      </div>
      <div style="border: 2px solid #ccc; padding: 6px 6px; font-size: 22px; font-weight: bold; letter-spacing: 1px; color: <?= $status_color ?>;">
        <?= $status_label ?>
      </div>
    </div>

      <div class="section">
        <div class="row">
          <div class="field-group md">
            <label>入帳編號：</label><input type="text" name="account_no" class="always-readonly">
          </div>
          <div class="field-group sm">
            <label>*捐款日期：</label><input type="date" name="donate_date" required>
          </div>
          <div class="field-group sm">
            <label>*入帳日期：</label><input type="date" name="deposit_date" required>
          </div>
          <div class="field-group sm">
            <label>收據日期：</label><input type="date" name="receipt_date" class="always-readonly">
          </div>
          <div class="field-group md">
            <label>收據編號：</label><input type="text" name="receipt_no" class="always-readonly">
          </div>
        </div>
        <div class="row">
          <div class="field-group">
            <label>*捐款方式：</label>
            <select name="donate_method" required>
              <option value="">請選擇捐款方式</option>
              <?php foreach ($donate_method_options as $value => $label): ?>
                <option value="<?php echo $value; ?>"><?php echo $label; ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field-group xs">
            <label>*金額：</label><input type="text" name="amount" inputmode="decimal" pattern="^\d+(\.\d{1,2})?$" required>
          </div>
          <div class="field-group sm">
            <label>支票號碼：</label><input type="text" name="check_no">
          </div>
          <div class="field-group">
            <label>銷帳編號：</label><input type="text" name="writeoff_no">
          </div>
          <div class="field-group ss">
            <label>資料來源：</label>
            <select name="data_source">
              <option value=""></option>
              <?php foreach ($data_source_options as $value => $label): ?>
                <option value="<?php echo $value; ?>"><?php echo $label; ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field-group xs">
            <label>年度調帳：</label><input type="checkbox" name="year_adjustment">
          </div>
        </div>
        <div class="row">
          <div class="field-group">
            <label>*單位：</label>
            <select name="receiveno" required>
              <option value="">請選擇單位</option>
              <?php foreach ($receiveno_options as $value => $label): ?>
                <option value="<?php echo $value; ?>"><?php echo $label; ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field-group">
            <label>*部門：</label>
            <select name="department" required>
              <option value="">請選擇部門</option>
              <?php foreach ($department_options as $value => $label): ?>
                <option value="<?php echo $value; ?>"><?php echo $label; ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field-group">
            <label>專案：</label>
            <select name="project">
              <?php foreach ($project_options as $value => $label): ?>
                <option value="<?php echo $value; ?>"><?php echo $label; ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field-group">
            <label>子專案：</label>
            <select name="sub_project">
              <?php foreach ($sub_project_options as $value => $label): ?>
                <option value="<?php echo $value; ?>"><?php echo $label; ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="row">
          <div class="field-group">
            <label>*區別：</label>
            <select name="area" required>
              <option value="">請選擇區別</option>
              <?php foreach ($area_options as $value => $label): ?>
                <option value="<?php echo $value; ?>"><?php echo $label; ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field-group">
            <label>委員編號：</label><input type="text" name="committee_no">
          </div>
          <div class="field-group">
            <label>委員姓名：</label><input type="text" name="committee_name">
          </div>
          <div class="field-group">
            <label>收款證明單：</label><input type="text" name="receipt_proof">
          </div>
          <div class="field-group lg">
            <label>專案細項：</label><input type="text" name="project_detail">
          </div>
        </div>
      </div>

      <div style="display: flex; gap: 20px;">
        <div class="section" style="flex: 1;">
          <div class="section-title">---捐款人資料---</div>
          <div class="row">
            <div class="field-group">
              <label>姓名：</label><input type="text" name="donor_name">
            </div>
            <div class="field-group sm">
              <label>ID或末四碼：</label><input type="text" name="donor_id">
            </div>
          </div>
        </div>

        <div class="section" style="flex: 1;">
          <div class="section-title">---更正資訊---</div>
          <div class="row">
            <div class="field-group">
              <label>更正單號：</label><input type="text" name="correction_no" readonly>
            </div>
            <div class="field-group">
              <label>更正項目：</label>
              <select name="correction_item" readonly>
                <option value=""></option>
                <?php foreach ($correction_item_options as $value => $label): ?>
                  <option value="<?php echo $value; ?>"><?php echo $label; ?></option>
                <?php endforeach; ?>
             </select>
            </div>
          </div>
        </div>
      </div>

      <div class="section">
        <div class="section-title">---收據資料---</div>
        <div class="row">
          <div class="field-group">
            <label>*開立方式：</label>
            <select name="issue_method" required>
              <option value="">請選擇開立方式</option>
              <?php foreach ($issue_method_options as $value => $label): ?>
                <option value="<?php echo $value; ?>"><?php echo $label; ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field-group">
            <label>*遞送方式：</label>
            <select name="delivery_method" required>
              <option value="">請選擇遞送方式</option>
              <?php foreach ($delivery_method_options as $value => $label): ?>
                <option value="<?php echo $value; ?>"><?php echo $label; ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field-group ss">
            <label>*收據類別：</label>
            <select name="receipt_type" required>
              <?php foreach ($receipt_type_options as $value => $label): ?>
                <option value="<?php echo $value; ?>"><?php echo $label; ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field-group xs">
            <label>上傳國稅：</label><input type="checkbox" name="upload_tax">
          </div>
          <div class="field-group xs">
            <label>不可抵稅：</label><input type="checkbox" name="not_tax_deductible">
          </div>
          <div class="field-group xs">
            <label>徵信：</label><input type="checkbox" name="publicity">
          </div>
        </div>
        <div class="row">
          <div class="field-group">
            <label>*抬頭：</label><input type="text" name="receipt_title" required>
          </div>
          <div class="field-group sm">
            <label>ID或末四碼：</label><input type="text" name="receipt_title_id">
          </div>
          <div class="field-group sm">
            <label>寄送日期：</label><input type="date" name="send_date">
          </div>
        </div>
        <div class="row">
          <div class="field-group">
            <label>收件人：</label><input type="text" name="recipient">
          </div>
          <div class="field-group">
            <label>班級：</label><input type="text" name="class">
          </div>
          <div class="field-group lg">
            <label>地址：</label><input type="text" name="address">
          </div>
        </div>
      </div>

      <div class="section">
        <div class="section-title">---聯絡資訊---</div>
        <div class="row">
          <div class="field-group sm">
            <label>手機號碼：</label><input type="text" name="mobile">
          </div>
          <div class="field-group sm">
            <label>住家電話：</label><input type="text" name="home_phone">
          </div>
          <div class="field-group sm">
            <label>公司電話：</label><input type="text" name="company_phone">
          </div>
          <div class="field-group lg">
            <label>EMAIL：</label><input type="email" name="email">
          </div>
        </div>
      </div>

      <div class="section">
        <div class="row">
          <div class="field-group lg">
            <label>備註：</label><input type="text" name="note">
          </div>
          <div class="field-group sm">
            <label>收件編號：</label><input type="text" name="receive_no">
          </div>
        </div>

        <div class="row">
          <div class="field-group md">
            <label>列印捐款項目：</label>
            <select name="print_item">
              <option value=""></option>
              <?php foreach ($print_item_options as $value => $label): ?>
                <option value="<?php echo $value; ?>"><?php echo $label; ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field-group md">
            <label>點燈牌位：</label><input type="text" name="light_position">
          </div>
          <div class="field-group sm">
            <label>陽上：</label><input type="text" name="yangshang">
          </div>
        </div>
      </div>

      <div class="section">
        <div class="row">
          <div class="field-group xss">
            <label>學員：</label><input type="checkbox" name="is_student">
          </div>
          <div class="field-group sm">
            <label>學員姓名：</label><input type="text" name="student_name">
          </div>
          <div class="field-group">
            <label>學員編號：</label><input type="text" name="student_no">
          </div>
          <div class="field-group">
            <label>法人網捐會員編號：</label><input type="text" name="member_no_corp">
          </div>
          <div class="field-group">
            <label>傳心會員編號：</label><input type="text" name="member_no_tx">
          </div>
          <div class="field-group">
            <label>會員編號：</label><input type="text" name="member_no">
          </div>
        </div>
      </div>

      <div class="section">
        <div class="row">
          <div class="field-group ll compact-field">
            <label>轉檔日期/時間：</label><input type="datetime-local"  name="transfer_dt" class="always-readonly">
          </div>
          <div class="field-group lg compact-field">
            <label>轉檔檔名：</label><input type="text" name="transfer_filename" class="always-readonly">
          </div>
          <div class="field-group xs compact-field">
            <label>年開四碼：</label><input type="text" name="year_code" class="always-readonly">
          </div>
          <div class="field-group xs compact-field">
            <label>列印次數：</label><input type="text" name="print_count" class="always-readonly">
          </div>
        </div>
        <div class="row">
          <div class="field-group ll compact-field">
            <label>建檔日期/時間：</label><input type="datetime-local" name="create_dt" class="always-readonly">
          </div>
          <div class="field-group compact-field">
            <label>建檔人：</label><input type="text" name="creator" class="always-readonly">
            </div>
            <div class="field-group ll compact-field">
            <label>修改日期/時間：</label><input type="datetime-local" name="modify_dt" class="always-readonly">
          </div>
          <div class="field-group compact-field">
            <label>修改人：</label><input type="text" name="modifier" class="always-readonly">
          </div>
        </div>
      </div>
    </form>
  </div>
<script>
//狀態控制欄位是否唯讀

const status = <?= json_encode($status) ?>;

const statusFieldRules = {
  draft: {
    readonly: ['donate_date', 'deposit_date', 'amount', 'receiveno'],
    editable: ['correction_no', 'correction_item']
  },
  final: {
    readonly: 'all',
    editable: []
  },
  void: {
    readonly: 'all',
    editable: []
  },
  add: {
    readonly: [],
    editable: []
  }
};
document.addEventListener('DOMContentLoaded', function () {
  const form = document.getElementById('donationForm');
  const statusText = document.getElementById('statusText');
  const submitBtn = form.querySelector('button[type="submit"]');

  // ✅ 設定 checkbox 為 readonly 效果
  function setCheckboxReadonly(checkbox) {
    if (!checkbox.classList.contains('checkbox-readonly')) {
      checkbox.addEventListener('click', e => e.preventDefault());
      checkbox.classList.add('checkbox-readonly');
    }
  }

  // 1. 永遠唯讀欄位
  function setAlwaysReadonlyFields() {
    form.querySelectorAll('.always-readonly').forEach(el => {
      el.setAttribute('readonly', true);
      if (el.tagName === 'SELECT') el.setAttribute('disabled', true);
      if (el.type === 'checkbox') setCheckboxReadonly(el);
    });
  }

  // 2. 狀態控制欄位唯讀
  function applyStatusReadonlyControl() {
    const rule = statusFieldRules[status] || { readonly: [], editable: [] };
    const isReadonlyAll = rule.readonly === 'all';

    form.querySelectorAll('input, select, textarea').forEach(el => {
      const name = el.name;
      const tag = el.tagName;

      // 永遠只讀欄位維持只讀
      if (el.classList.contains('always-readonly')) {
        el.setAttribute('readonly', true);
        if (tag === 'SELECT') el.setAttribute('disabled', true);
        if (el.type === 'checkbox') setCheckboxReadonly(el);
        return;
      }

      // 全欄位只讀（final/void 狀態）
      if (isReadonlyAll) {
        if (el.type === 'checkbox') {
          setCheckboxReadonly(el);
        } else {
          el.setAttribute('readonly', true);
          if (tag === 'SELECT') el.setAttribute('disabled', true);
        }
        return;
      }

      // 特定欄位唯讀
      if (rule.readonly.includes(name)) {
        if (el.type === 'checkbox') {
          setCheckboxReadonly(el);
        } else {
          el.setAttribute('readonly', true);
          if (tag === 'SELECT') el.setAttribute('disabled', true);
        }
      } else if (rule.editable.includes(name)) {
        el.removeAttribute('readonly');
        el.removeAttribute('disabled');
      } else {
        // 其餘欄位回到可編輯狀態
        el.removeAttribute('readonly');
        el.removeAttribute('disabled');
      }
    });
  }

  // 3. 新增狀態時更正欄位唯讀
  function setCorrectionReadonlyInAdd() {
    if (status === 'add') {
      ['correction_no', 'correction_item'].forEach(name => {
        const field = form.elements[name];
        if (field) {
          field.setAttribute('readonly', true);
          if (field.tagName === 'SELECT') field.setAttribute('disabled', true);
          if (field.type === 'checkbox') setCheckboxReadonly(field);
        }
      });
    }
  }

  // 4. 自動補值：捐款日期 = 入帳日期
  function handleDepositToDonateDate() {
    const depositDate = form.elements['deposit_date'];
    const donateDate = form.elements['donate_date'];
    depositDate.addEventListener('change', () => {
      if (!donateDate.value) donateDate.value = depositDate.value;
    });
  }

  // 5. 自動補值：捐款人 = 收據抬頭
  function handleDonorFromTitle() {
    const donorName = form.elements['donor_name'];
    const receiptTitle = form.elements['receipt_title'];
    receiptTitle.addEventListener('blur', () => {
      if (!donorName.value) donorName.value = receiptTitle.value;
    });
  }

  // 6. 自動補值：年開四碼
  function handleYearCodeAutofill() {
    function updateYearCode() {
      const receiptId = form.elements['receipt_title_id'].value;
      const donorId = form.elements['donor_id'].value;
      const source = receiptId || donorId;
      if (source.length >= 4) {
        form.elements['year_code'].value = source.slice(-4);
      }
    }

    form.elements['receipt_title_id'].addEventListener('blur', updateYearCode);
    form.elements['donor_id'].addEventListener('blur', updateYearCode);
  }

  // 7. 表單驗證
  function validateForm() {
  const requiredFields = [
    { name: 'donate_date', label: '捐款日期' },
    { name: 'deposit_date', label: '入帳日期' },
    { name: 'donate_method', label: '捐款方式' },
    { name: 'amount', label: '金額' },
    { name: 'receiveno', label: '單位' },
    { name: 'department', label: '部門' },
    { name: 'area', label: '區別' },
    { name: 'issue_method', label: '開立方式' },
    { name: 'delivery_method', label: '遞送方式' },
    { name: 'receipt_title', label: '抬頭' },
  ];

  // 通用必填欄位檢查
  for (const field of requiredFields) {
    const el = form.elements[field.name];
    if (!el || el.value.trim() === '') {
      alert(`${field.label} 為必填欄位`);
      el?.focus();
      return false;
    }
  }

  const issueMethod = form.elements['issue_method'].value;
  const deliveryMethod = form.elements['delivery_method'].value;
  const address = form.elements['address'].value.trim();
  const classField = form.elements['class'].value.trim();
  const sendDate = form.elements['send_date'].value.trim();
  const receiptTitleId = form.elements['receipt_title_id'].value.trim();
  const donorId = form.elements['donor_id'].value.trim();

  // 年開不能選擇免列印
  if (issueMethod === '2' && deliveryMethod === '3') {
    alert('開立方式為年開時，不能選擇免列印');
    return false;
  }

  // 郵寄需填地址
  if (deliveryMethod === '2' && address === '') {
    alert('遞送方式為郵寄時，地址為必填');
    return false;
  }

  // 班級遞送需填班級欄
  if (deliveryMethod === '4' && classField === '') {
    alert('遞送方式為班級時，班級欄為必填');
    return false;
  }

  // 不是免列印，寄送日期必填
  if (deliveryMethod !== '3' && issueMethod !== '2' && sendDate === '') {
    alert('非免列印的情況下，寄送日期為必填');
    return false;
  }

  // 年開必須填 ID（receipt_title_id 或 donor_id）
  if (issueMethod === '2' && receiptTitleId === '' && donorId === '') {
    alert('開立方式為年開時，抬頭 ID 或捐款人 ID 至少填寫一個');
    return false;
  }

  // 新增：donor_id 與 receipt_title_id 至少4碼檢查
  if (donorId && donorId.length < 4) {
    alert('捐款人 ID 或末四碼請至少輸入4碼');
    form.elements['donor_id'].focus();
    return false;
  }
  if (receiptTitleId && receiptTitleId.length < 4) {
    alert('抬頭 ID 或末四碼請至少輸入4碼');
    form.elements['receipt_title_id'].focus();
    return false;
  }

  return true;
}

  // 8. 表單送出處理
  function handleFormSubmit() {
     form.addEventListener('submit', function (e) {
      e.preventDefault();
      console.log('送出處理開始...');

      if (!validateForm()) return;

      submitBtn.disabled = true;
      submitBtn.textContent = '送出中...';
      statusText.textContent = '送出中...';
      statusText.style.color = 'gray';

      setTimeout(() => {
        statusText.textContent = '已送出';
        statusText.style.color = 'green';

        // ✅ 使用原生 submit 避免事件重複觸發
        HTMLFormElement.prototype.submit.call(form);
      }, 1000);
    });
  }

  // === 初始化 ===
  setAlwaysReadonlyFields();
  applyStatusReadonlyControl();
  setCorrectionReadonlyInAdd();
  handleDepositToDonateDate();
  handleDonorFromTitle();
  handleYearCodeAutofill();
  handleFormSubmit();
});

function clearForm() {
  const form = document.getElementById('donationForm');
  if (!form) return;
  Array.from(form.elements).forEach(el => {
    if (el.type === 'checkbox' || el.type === 'radio') {
      el.checked = false;
    } else if (
      el.tagName === 'SELECT' ||
      el.tagName === 'TEXTAREA' ||
      el.type === 'text' ||
      el.type === 'date' ||
      el.type === 'email' ||
      el.type === 'number' ||
      el.type === 'datetime-local'
    ) {
      el.value = '';
    }
  });

  // 收據類別預設為 1-個人
  if (form.elements['receipt_type']) {
    form.elements['receipt_type'].value = '1';
  }
}

function setStatusAndSubmit(newStatus) {
  const statusField = document.getElementById('statusField');
  const form = document.getElementById('donationForm');

  if (!statusField || !form) {
    alert('找不到狀態欄或表單');
    return;
  }

  statusField.value = newStatus;
  console.log('切換狀態：', newStatus); // 可以加這行觀察 log
  form.submit();
}
</script>
</body>
</html>