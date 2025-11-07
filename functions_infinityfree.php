<?php
require_once 'config_infinityfree.php';
$config_default_name = 'main';// 預設資料庫

//get_pdo_connection():PDO 連線，支援 SSL、Port、Cache
//getOptionsForSelect():option選單內容從資料庫撈出來顯示為「code - name」
//get_permission_checker():得$has('can_data_edit', 'Modify')等

function get_pdo_connection($config_name = null, $charset = 'utf8mb4') {
    global $configs, $config_default_name;

    if ($config_name === null) $config_name = $config_default_name;
    if (!isset($configs[$config_name])) die("找不到資料庫設定：$config_name");

    $db = $configs[$config_name];
    $host    = $db['host'];
    $port    = $db['port']   ?? 3306;
    $dbname  = $db['dbname'];
    $charset = $db['charset']?? 'utf8mb4';

    $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset={$charset}";
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ];

    try {
        return new PDO($dsn, $db['user'], $db['pass'], $options);
    } catch (PDOException $e) {
        die("資料庫連線失敗：" . $e->getMessage());
    }
}

//option選單內容從資料庫撈出來顯示為「code - name」
function getOptionsForSelect(
    PDO $pdo,
    string $table,
    string $codeField,
    string $nameField,
    string $where = 'is_active = 1',
    bool $showCodeWithName = true
): array {
    $orderBy = "
      LENGTH($codeField) ASC,
      LPAD($codeField, 10, '0'),
      $codeField ";

    $stmt = $pdo->prepare("SELECT $codeField, $nameField FROM $table WHERE $where ORDER BY $orderBy");
    $stmt->execute();
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $options = [];
    foreach ($results as $row) {
        $code = $row[$codeField];
        $name = $row[$nameField];
        $label = $showCodeWithName ? "$code - $name" : $name;
        $options[$code] = $label;
    }
    return $options;
} 

function get_permission_checker() {
  $perm = $_SESSION['permissions'] ?? [];

  return function($key, $value = null) use ($perm) {
    if (!isset($perm[$key])) return false;
    if (is_array($perm[$key])) {
      return $value ? in_array($value, $perm[$key]) : count($perm[$key]) > 0;
    }
    return (bool)$perm[$key];
  };
}

// 全站公用權限函式
function has_permission($perm, $key, $value) {
    return isset($perm[$key]) && is_array($perm[$key]) && in_array($value, $perm[$key]);
}

function has_flag($perm, $key) {
    return isset($perm[$key]) && (int)$perm[$key] === 1;
}