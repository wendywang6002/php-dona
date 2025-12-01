<?php
header('Content-Type: application/json');

require_once __DIR__ . '/../src/bootstrap.php';

$pdo = get_pdo_connection($config_default_name);

// 表單資料
$field = $_POST['field'] ?? '';
$value = $_POST['value'] ?? '';
$table = $_POST['table'] ?? '';
$exclude_id = $_POST['exclude_id'] ?? '';

// 白名單限制（僅允許合法欄位與資料表）
$allowed_tables = ['dn_login', 'dn_receiveno'];
$allowed_fields = [
    'dn_login' => ['username', 'name'],
    'dn_receiveno' => ['recv_code', 'recv_short_name', 'transfer_code']
];

// 基本檢查
if (!$field || !$value || !$table) {
    echo json_encode(['duplicate' => false, 'error' => '缺少欄位、值或資料表']);
    exit;
}
if (!in_array($table, $allowed_tables) || !in_array($field, $allowed_fields[$table])) {
    echo json_encode(['duplicate' => false, 'error' => '不允許的欄位或資料表']);
    exit;
}

// 查詢重複
try {
    if ($exclude_id) {
        $sql = "SELECT COUNT(*) FROM `$table` WHERE `$field` = ? AND id != ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$value, (int)$exclude_id]);
    } else {
        $sql = "SELECT COUNT(*) FROM `$table` WHERE `$field` = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$value]);
    }

    $count = $stmt->fetchColumn();
    echo json_encode(['duplicate' => $count > 0]);
} catch (PDOException $e) {
    echo json_encode(['duplicate' => false, 'error' => $e->getMessage()]);
}