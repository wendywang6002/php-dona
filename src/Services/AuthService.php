<?php
namespace App\Services;

class AuthService
{
    public function checkLogin(string $username, string $password, string $table = 'dn_login')
    {
        // 使用 bootstrap 已經提供的連線方法
        $pdo = get_pdo_connection();

        // 查詢使用者
        $sql = "SELECT * FROM `$table` WHERE username = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$username]);
        $row = $stmt->fetch();

        if (!$row) {
            return ['status' => false, 'error' => '帳號不存在'];
        }

        if ((int)$row['is_active'] !== 1) {
            return ['status' => false, 'error' => '帳號已停用'];
        }

        // 密碼檢查
        if (!password_verify($password, $row['password'])) {
            return $this->handleFail($pdo, $table, $username, $row);
        }

        // 成功：重置錯誤次數
        $reset = $pdo->prepare("UPDATE `$table` SET login_fail_count = 0, locked_until = NULL WHERE username = ?");
        $reset->execute([$username]);

        return [
            'status' => true,
            'username' => $row['username'],
            'permissions' => [
                'can_data_edit'      => json_decode($row['can_data_edit'] ?? '[]'),
                'can_print_receipt'  => json_decode($row['can_print_receipt'] ?? '[]'),
                'can_export_list'    => json_decode($row['can_export_list'] ?? '[]'),
                'can_export_report'  => json_decode($row['can_export_report'] ?? '[]'),
                'can_system_set'     => (int) $row['can_system_set'],
                'can_manager_set'    => (int) $row['can_manager_set'],
            ]
        ];
    }

    private function handleFail($pdo, $table, $username, $row)
    {
        $now = new \DateTime();
        $fail_count = (int)$row['login_fail_count'] + 1;

        $locked_until = null;
        if ($fail_count >= 5) {
            $locked_until = $now->add(new \DateInterval('PT15M'))->format('Y-m-d H:i:s');
        }

        $update = $pdo->prepare(
            "UPDATE `$table` SET login_fail_count = ?, last_fail_time = ?, locked_until = ? WHERE username = ?"
        );
        $update->execute([$fail_count, $now->format('Y-m-d H:i:s'), $locked_until, $username]);

        $msg = ($fail_count >= 5)
            ? "密碼錯誤已達 $fail_count 次，帳號已暫時鎖定 15 分鐘"
            : "密碼錯誤，第 $fail_count 次，共 5 次";

        return ['status' => false, 'error' => $msg];
    }
}
