<?php
namespace App\Services;

use PDO;
use PDOException;

class UserService
{
    private PDO $pdo;
    private string $table = 'dn_login';

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * 主入口：處理新增 / 修改 / 啟用停用
     *
     * 回傳：
     * [
     *   'success'     => bool,
     *   'redirect'    => 'mgrUser_admin_panel.php?...',
     *   'session_msg' => '要放進 $_SESSION["msg"] 的字串或 null'
     * ]
     */
    public function save(array $post, array $session): array
    {
        // 1) 停用／啟用切換
        if (isset($post['toggle_id'])) {
            $toggleId = (int)$post['toggle_id'];
            $this->toggleActive($toggleId);
            return [
                'success'     => true,
                'redirect'    => 'mgrUser_admin_panel.php',
                'session_msg' => null,
            ];
        }

        // 2) 收集欄位
        $id       = $post['id'] ?? null;
        $name     = trim($post['name'] ?? '');
        $username = trim($post['username'] ?? '');
        $password = $post['password'] ?? '';

        $can_data_edit     = json_encode((array)($post['can_data_edit'] ?? []), JSON_UNESCAPED_UNICODE);
        $can_print_receipt = json_encode((array)($post['can_print_receipt'] ?? []), JSON_UNESCAPED_UNICODE);
        $can_export_list   = json_encode((array)($post['can_export_list'] ?? []), JSON_UNESCAPED_UNICODE);
        $can_export_report = json_encode((array)($post['can_export_report'] ?? []), JSON_UNESCAPED_UNICODE);
        $can_system_set    = isset($post['can_system_set']) ? 1 : 0;
        $can_manager_set   = isset($post['can_manager_set']) ? 1 : 0;

        // 3) 帳號重複檢查
        if ($this->isUsernameExists($username, $id)) {
            $query = http_build_query([
                'error'    => 1,
                'name'     => $name,
                'username' => $username,
            ]);

            return [
                'success'     => false,
                'redirect'    => '?' . $query,
                'session_msg' => null,
            ];
        }

        // 4) 必填檢查（新增模式）
        if (!$id && (empty($name) || empty($username) || empty($password))) {
            $query = http_build_query([
                'error'    => 2,
                'name'     => $name,
                'username' => $username,
            ]);

            return [
                'success'     => false,
                'redirect'    => 'mgrUser_admin_panel.php?' . $query,
                'session_msg' => null,
            ];
        }

        // 5) 寫入資料
        try {
            if ($id) {
                // 更新
                if (!empty($password)) {
                    $hashed = password_hash($password, PASSWORD_DEFAULT);
                    $sql = "UPDATE {$this->table}
                               SET name = ?, username = ?, password = ?,
                                   can_data_edit = ?, can_print_receipt = ?, can_export_list = ?, can_export_report = ?,
                                   can_system_set = ?, can_manager_set = ?
                             WHERE id = ?";
                    $stmt = $this->pdo->prepare($sql);
                    $stmt->execute([
                        $name,
                        $username,
                        $hashed,
                        $can_data_edit,
                        $can_print_receipt,
                        $can_export_list,
                        $can_export_report,
                        $can_system_set,
                        $can_manager_set,
                        $id,
                    ]);
                } else {
                    $sql = "UPDATE {$this->table}
                               SET name = ?, username = ?,
                                   can_data_edit = ?, can_print_receipt = ?, can_export_list = ?, can_export_report = ?,
                                   can_system_set = ?, can_manager_set = ?
                             WHERE id = ?";
                    $stmt = $this->pdo->prepare($sql);
                    $stmt->execute([
                        $name,
                        $username,
                        $can_data_edit,
                        $can_print_receipt,
                        $can_export_list,
                        $can_export_report,
                        $can_system_set,
                        $can_manager_set,
                        $id,
                    ]);
                }

                $msg = "✅ 更新成功！";
            } else {
                // 新增
                $hashed = password_hash($password, PASSWORD_DEFAULT);
                $sql = "INSERT INTO {$this->table}
                          (name, username, password,
                           can_data_edit, can_print_receipt, can_export_list, can_export_report,
                           can_system_set, can_manager_set)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute([
                    $name,
                    $username,
                    $hashed,
                    $can_data_edit,
                    $can_print_receipt,
                    $can_export_list,
                    $can_export_report,
                    $can_system_set,
                    $can_manager_set,
                ]);

                $msg = "✅ 新增成功！";
            }
        } catch (PDOException $e) {
            error_log('DB Error(dn_login): ' . $e->getMessage());

            return [
                'success'     => false,
                'redirect'    => 'mgrUser_admin_panel.php',
                'session_msg' => '❌ 資料庫錯誤，請聯絡管理員',
            ];
        }

        return [
            'success'     => true,
            'redirect'    => 'mgrUser_admin_panel.php',
            'session_msg' => $msg,
        ];
    }

    private function toggleActive(int $id): void
    {
        $sql = "UPDATE {$this->table}
                   SET is_active = NOT is_active
                 WHERE id = ?";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$id]);
    }

    // 檢查帳號是否存在（可排除自己）
    private function isUsernameExists(string $username, ?string $excludeId = null): bool
    {
        if ($excludeId) {
            $sql = "SELECT COUNT(*) FROM {$this->table} WHERE username = ? AND id != ?";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([$username, $excludeId]);
        } else {
            $sql = "SELECT COUNT(*) FROM {$this->table} WHERE username = ?";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([$username]);
        }

        return (int)$stmt->fetchColumn() > 0;
    }
}
