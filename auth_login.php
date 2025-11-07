<?php
require_once "functions.php"; // 需要 get_pdo_connection()

function check_login($username, $password, $config_default_name, $table) {
    // 建立 PDO 連線
    $pdo = get_pdo_connection(null, 'utf8mb4'); // 忽略 config_name，直接傳參數改法見下方補充

    // 查詢使用者
    $sql = "SELECT * FROM `$table` WHERE username = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$username]);
    $row = $stmt->fetch();

    if (!$row) {
        return ['status' => false, 'error' => '帳號不存在'];
    }

    if (!isset($row['password'])) {
        return ['status' => false, 'error' => '帳號資訊異常'];
    }

    if (!isset($row['is_active']) || (int)$row['is_active'] !== 1) {
        return ['status' => false, 'error' => '帳號已停用'];
    }

    $now = new DateTime();
    if (!empty($row['locked_until']) && new DateTime($row['locked_until']) > $now) {
        return ['status' => false, 'error' => '帳號已被鎖定，請稍後再試'];
    }

    if (password_verify($password, $row['password'])) {
        $reset = $pdo->prepare("UPDATE `$table` SET login_fail_count = 0, locked_until = NULL WHERE username = ?");
        $reset->execute([$username]);

        return [
            'status' => true,
            'username' => $row['username'],
            'permissions' => [
                'can_data_edit' => json_decode($row['can_data_edit'] ?? '[]'),
                'can_print_receipt' => json_decode($row['can_print_receipt'] ?? '[]'),
                'can_export_list' => json_decode($row['can_export_list'] ?? '[]'),
                'can_export_report' => json_decode($row['can_export_report'] ?? '[]'),
                'can_system_set' => (int) $row['can_system_set'],
                'can_manager_set' => (int) $row['can_manager_set'],
            ]
        ];
    } else {
        $fail_count = (int) $row['login_fail_count'] + 1;
        $locked_until = null;
        $last_fail_time = $now->format('Y-m-d H:i:s');

        if ($fail_count >= 5) {
            $locked_until = $now->add(new DateInterval('PT15M'))->format('Y-m-d H:i:s');
        }

        $update = $pdo->prepare("UPDATE `$table` SET login_fail_count = ?, last_fail_time = ?, locked_until = ? WHERE username = ?");
        $update->execute([$fail_count, $last_fail_time, $locked_until, $username]);

        $msg = ($fail_count >= 5)
            ? "密碼錯誤已達 $fail_count 次，帳號已暫時鎖定 15 分鐘"
            : "密碼錯誤，第 $fail_count 次，共 5 次";

        return ['status' => false, 'error' => $msg];
    }
}