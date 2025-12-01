<?php
namespace App\Services;

use PDO;
use PDOException;

class ReceivenoService
{
    private PDO $pdo;
    private string $table = 'dn_receiveno';

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * 主入口：處理新增 / 修改 / 啟用停用
     *
     * 回傳格式：
     * [
     *   'success'     => bool,
     *   'redirect'    => 'sysReceiveno_panel.php?...',
     *   'session_msg' => '要放到 $_SESSION["msg"] 的字串（可為 null）'
     * ]
     */
    public function save(array $post, array $session): array
    {
        // 1) 啟用 / 停用（toggle）
        if (!empty($post['toggle_id'])) {
            $id = (int)$post['toggle_id'];
            $this->toggleActive($id);
            return [
                'success'     => true,
                'redirect'    => 'sysReceiveno_panel.php',
                'session_msg' => null
            ];
        }

        // 2) 收集欄位資料（對應你原本的欄位）
        $id            = isset($post['id']) ? (int)$post['id'] : null;
        $code          = trim($post['code']          ?? '');
        $short_name    = trim($post['short_name']    ?? '');
        $full_name     = trim($post['full_name']     ?? '');
        $transfer_code = trim($post['transfer_code'] ?? '');
        $tax_id        = trim($post['tax_id']        ?? '');
        $approve_no    = trim($post['approve_no']    ?? '');
        $address       = trim($post['address']       ?? '');
        $memo          = trim($post['memo']          ?? '');

        // 3) 必填驗證（代號 / 簡稱 / 轉入代號）
        if (empty($code) || empty($short_name) || empty($transfer_code)) {
            $query = http_build_query([
                'error'         => 2,
                'code'          => $code,
                'short_name'    => $short_name,
                'full_name'     => $full_name,
                'transfer_code' => $transfer_code,
                'tax_id'        => $tax_id,
                'approve_no'    => $approve_no,
                'address'       => $address,
                'memo'          => $memo,
            ]);
            return [
                'success'     => false,
                'redirect'    => 'sysReceiveno_panel.php?' . $query,
                'session_msg' => null
            ];
        }

        // 4) 檢查代號 / 簡稱 / 轉入代號是否重複
        $fieldsToCheck = [
            'recv_code'       => $code,
            'recv_short_name' => $short_name,
            'transfer_code'   => $transfer_code,
        ];
        $displayNames = [
            'recv_code'       => '代號',
            'recv_short_name' => '簡稱',
            'transfer_code'   => '轉入代號',
        ];

        foreach ($fieldsToCheck as $col => $value) {
            if ($this->isDuplicate($col, $value, $id)) {
                $msg = "❌ 欄位的值「{$value}」已存在，請更換！";
                $redir = !empty($id) ? "sysReceiveno_panel.php?edit_id={$id}" : "sysReceiveno_panel.php";
                return [
                    'success'     => false,
                    'redirect'    => $redir,
                    'session_msg' => $msg
                ];
            }
        }

        // 5) 寫入資料（新增或更新）
        try {
            if ($id) {
                // 更新
                $sql = "UPDATE {$this->table} SET 
                            recv_code       = :code,
                            recv_short_name = :short_name,
                            recv_full_name  = :full_name,
                            transfer_code   = :transfer_code,
                            tax_id          = :tax_id,
                            approve_no      = :approve_no,
                            address         = :address,
                            memo            = :memo
                        WHERE id = :id";
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute([
                    ':code'          => $code,
                    ':short_name'    => $short_name,
                    ':full_name'     => $full_name !== '' ? $full_name : null,
                    ':transfer_code' => $transfer_code,
                    ':tax_id'        => $tax_id !== '' ? $tax_id : null,
                    ':approve_no'    => $approve_no !== '' ? $approve_no : null,
                    ':address'       => $address !== '' ? $address : null,
                    ':memo'          => $memo !== '' ? $memo : null,
                    ':id'            => $id
                ]);

                $msg = "✅ 更新成功！";
            } else {
                // 新增
                $sql = "INSERT INTO {$this->table}
                          (recv_code, recv_short_name, recv_full_name, transfer_code,
                           tax_id, approve_no, address, memo, is_active)
                        VALUES
                          (:code, :short_name, :full_name, :transfer_code,
                           :tax_id, :approve_no, :address, :memo, 1)";
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute([
                    ':code'          => $code,
                    ':short_name'    => $short_name,
                    ':full_name'     => $full_name !== '' ? $full_name : null,
                    ':transfer_code' => $transfer_code,
                    ':tax_id'        => $tax_id !== '' ? $tax_id : null,
                    ':approve_no'    => $approve_no !== '' ? $approve_no : null,
                    ':address'       => $address !== '' ? $address : null,
                    ':memo'          => $memo !== '' ? $memo : null,
                ]);

                $msg = "✅ 新增成功！";
            }
        } catch (PDOException $e) {
            error_log('DB Error(dn_receiveno): ' . $e->getMessage());
            return [
                'success'     => false,
                'redirect'    => 'sysReceiveno_panel.php',
                'session_msg' => '❌ 資料庫錯誤，請聯絡管理員'
            ];
        }

        return [
            'success'     => true,
            'redirect'    => 'sysReceiveno_panel.php',
            'session_msg' => $msg
        ];
    }

    // 啟用 / 停用 切換
    private function toggleActive(int $id): void
    {
        $sql = "UPDATE {$this->table} SET is_active = NOT is_active WHERE id = ?";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$id]);
    }

    // 檢查欄位是否重複（排除自己）
    private function isDuplicate(string $column, string $value, ?int $excludeId = null): bool
    {
        $sql    = "SELECT COUNT(*) FROM {$this->table} WHERE {$column} = ?";
        $params = [$value];

        if (!empty($excludeId)) {
            $sql .= " AND id != ?";
            $params[] = $excludeId;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn() > 0;
    }
}
