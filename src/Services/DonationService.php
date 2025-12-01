<?php
namespace App\Services;

use PDO;

class DonationService
{
    private PDO $pdo;
    private string $table = 'dn_receipt';

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    // 對外唯一入口：負責處理新增 / 編輯 / 作廢 / 取消作廢
    public function save(array $post, array $session): array
    {
        $status = $post['status'] ?? 'add';
        $id     = $post['id'] ?? null;

        $is_add           = ($status === 'add');
        $is_edit_to_draft = ($status === 'edit_to_draft');
        $is_edit_to_final = ($status === 'edit_to_final');
        $is_draft         = ($status === 'draft');
        $is_void          = ($status === 'void');
        $is_unvoid        = ($status === 'unvoid');

        // 只改狀態為 draft，不更新其他欄位
        if ($is_edit_to_draft) {
            if (!$id) {
                return ['success' => false, 'message' => '無法切換為編輯模式：缺少 id'];
            }

            $this->updateStatusOnly($id, 'draft', $session['username'] ?? '');
            return [
                'success'  => true,
                'redirect' => "donation_manual.php?id={$id}&status=draft"
            ];
        }

        // 只改狀態為 final，不更新其他欄位
        if ($is_edit_to_final) {
            if (!$id) {
                return ['success' => false, 'message' => '無法切換為正式：缺少 id'];
            }

            $this->updateStatusOnly($id, 'final', $session['username'] ?? '');
            return [
                'success'  => true,
                'redirect' => "donation_manual.php?id={$id}&status=final"
            ];
        }

        // 只改狀態為 void
        if ($is_void) {
            if (!$id) {
                return ['success' => false, 'message' => '無法作廢：缺少 id'];
            }

            $this->updateStatusOnly($id, 'void', $session['username'] ?? '');
            return [
                'success'  => true,
                'redirect' => "donation_manual.php?id={$id}&status=void"
            ];
        }

        // 取消作廢 → 改回 draft
        if ($is_unvoid) {
            if (!$id) {
                return ['success' => false, 'message' => '無法取消作廢：缺少 id'];
            }

            $this->updateStatusOnly($id, 'draft', $session['username'] ?? '');
            return [
                'success'  => true,
                'redirect' => "donation_manual.php?id={$id}&status=draft"
            ];
        }

        // 下面開始是「新增」與「編輯(draft→final)」共用邏輯
        // 前置欄位處理
        $receiveno     = trim($post['receiveno'] ?? '');
        $deposit_date  = trim($post['deposit_date'] ?? '');
        $receipt_date  = $deposit_date;
        $receipt_ymd   = str_replace('-', '', $receipt_date);
        $issue_method  = $post['issue_method'] ?? '';
        $receipt_title_id = trim($post['receipt_title_id'] ?? '');
        $donor_id      = trim($post['donor_id'] ?? '');
        $delivery_method = $post['delivery_method'] ?? '';

        // 若未填捐款人，預設為抬頭
        if (empty($post['donor_name']) && !empty($post['receipt_title'])) {
            $post['donor_name'] = $post['receipt_title'];
        }

        // 年開四碼
        $year_code = '';
        if (strlen($receipt_title_id) >= 4) {
            $year_code = substr($receipt_title_id, -4);
        } elseif (strlen($donor_id) >= 4) {
            $year_code = substr($donor_id, -4);
        }

        // 金額驗證
        $amount = trim($post['amount'] ?? '');
        if (!preg_match('/^\d+(\.\d{1,2})?$/', $amount)) {
            return ['success' => false, 'message' => '錯誤：金額格式不正確，請輸入有效的數字，例如 100 或 100.00'];
        }
        $amount = (float)$amount;

        // 外鍵代碼處理
        $donate_method_code = $this->extractCode($post['donate_method'] ?? null);
        $receiveno_code     = $this->extractCode($receiveno);
        $department_code    = $this->extractCode($post['department'] ?? null);
        $area_code          = $this->extractCode($post['area'] ?? null);

        // 建立欄位對應
        $fields = [
            'amount'            => $amount,
            'donate_method'     => $donate_method_code,
            'check_no'          => $post['check_no']        ?? null,
            'writeoff_no'       => $post['writeoff_no']     ?? null,
            'data_source'       => $post['data_source']     ?? null,
            'year_adjustment'   => isset($post['year_adjustment']) ? 1 : 0,
            'receiveno'         => $receiveno_code,
            'department'        => $department_code,
            'project'           => $post['project']         ?: null,
            'sub_project'       => $post['sub_project']     ?: null,
            'project_detail'    => $post['project_detail']  ?? null,
            'area'              => $area_code,
            'committee_no'      => $post['committee_no']    ?? null,
            'committee_name'    => $post['committee_name']  ?? null,
            'receipt_proof'     => $post['receipt_proof']   ?? null,
            'donor_name'        => $post['donor_name']      ?? null,
            'donor_id'          => $donor_id,
            'correction_no'     => $post['correction_no']   ?? null,
            'correction_item'   => $post['correction_item'] ?? null,
            'issue_method'      => $issue_method,
            'delivery_method'   => $delivery_method,
            'receipt_type'      => $post['receipt_type']    ?? null,
            'upload_tax'        => isset($post['upload_tax'])        ? 1 : 0,
            'not_tax_deductible'=> isset($post['not_tax_deductible'])? 1 : 0,
            'publicity'         => isset($post['publicity'])         ? 1 : 0,
            'receipt_title'     => $post['receipt_title']   ?? null,
            'receipt_title_id'  => $receipt_title_id,
            'send_date'         => $post['send_date']       ?? null,
            'recipient'         => $post['recipient']       ?? null,
            'class'             => $post['class']           ?? null,
            'address'           => $post['address']         ?? null,
            'mobile'            => $post['mobile']          ?? null,
            'home_phone'        => $post['home_phone']      ?? null,
            'company_phone'     => $post['company_phone']   ?? null,
            'email'             => $post['email']           ?? null,
            'memo'              => $post['note']            ?? null,
            'print_item'        => $post['print_item']      ?? null,
            'light_position'    => $post['light_position']  ?? null,
            'yangshang'         => $post['yangshang']       ?? null,
            'is_student'        => isset($post['is_student']) ? 1 : 0,
            'student_name'      => $post['student_name']    ?? null,
            'student_no'        => $post['student_no']      ?? null,
            'member_no_corp'    => $post['member_no_corp']  ?? null,
            'member_no_tx'      => $post['member_no_tx']    ?? null,
            'member_no'         => $post['member_no']       ?? null,
            'year_code'         => $year_code
        ];

        // 新增
        if ($is_add) {
            $newId = $this->insertNew($fields, $post, $session, $receiveno, $receipt_date, $receipt_ymd, $issue_method, $delivery_method);
            return [
                'success'  => true,
                'redirect' => "donation_manual.php?id={$newId}&status=final"
            ];
        }

        // 編輯（draft → final）
        if ($is_draft && $id) {
            $this->updateFromDraftToFinal($id, $fields, $session);
            return [
                'success'  => true,
                'redirect' => "donation_manual.php?id={$id}&status=final"
            ];
        }

        return ['success' => false, 'message' => '無效的操作'];
    }

    // 只修改狀態的簡單更新
    private function updateStatusOnly($id, string $newStatus, string $username): void
    {
        $sql = "UPDATE {$this->table} SET status = ?, modifier = ?, modify_dt = ? WHERE id = ?";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            $newStatus,
            $username,
            date('Y-m-d H:i:s'),
            $id
        ]);
    }

    // 新增模式：處理入帳編號 / 收據編號 / 列印狀態
    private function insertNew(array $fields, array $post, array $session, string $receiveno, string $receipt_date, string $receipt_ymd, string $issue_method, string $delivery_method): int
    {
        // 產生入帳編號
        $stmt = $this->pdo->prepare("SELECT account_no FROM {$this->table} WHERE receiveno = ? AND receipt_date = ? ORDER BY account_no DESC LIMIT 1");
        $stmt->execute([$receiveno, $receipt_date]);
        $last_account_no = $stmt->fetchColumn();

        $next_sn   = $last_account_no
            ? str_pad(((int)substr($last_account_no, -4)) + 1, 4, '0', STR_PAD_LEFT)
            : '0001';
        $account_no = $receiveno . '-' . $receipt_ymd . $next_sn;

        // 產生收據編號（非年開）
        $receipt_no = null;
        if ($issue_method !== '2') {
            $stmt = $this->pdo->prepare("SELECT receipt_no FROM {$this->table} WHERE receiveno = ? AND receipt_date = ? AND receipt_no IS NOT NULL ORDER BY receipt_no DESC LIMIT 1");
            $stmt->execute([$receiveno, $receipt_date]);
            $last_receipt_no = $stmt->fetchColumn();

            if ($last_receipt_no && preg_match('/(\d{4})$/', $last_receipt_no, $m)) {
                $next_rno = str_pad(((int)$m[1]) + 1, 4, '0', STR_PAD_LEFT);
            } else {
                $next_rno = '0001';
            }
            $receipt_no = $receiveno . '-' . $receipt_ymd . $next_rno;
        }

        // 列印狀態
        $print_status = ($delivery_method === '3')
            ? 'none'
            : (($issue_method === '2') ? 'annual' : 'ready');

        // 新增欄位補齊
        $fields += [
            'account_no'       => $account_no,
            'donate_date'      => $post['donate_date'] ?? null,
            'deposit_date'     => $post['deposit_date'] ?? null,
            'receipt_date'     => $receipt_date,
            'receipt_no'       => $receipt_no,
            'transfer_dt'      => $post['transfer_dt'] ?? null,
            'transfer_filename'=> $post['transfer_filename'] ?? null,
            'creator'          => $session['username'] ?? '',
            'create_dt'        => date('Y-m-d H:i:s'),
            'print_count'      => 0,
            'status'           => 'final',
            'print_status'     => $print_status
        ];

        $columns = array_keys($fields);
        $sql = "INSERT INTO {$this->table} (" . implode(',', $columns) . ")
                VALUES (:" . implode(',:', $columns) . ")";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($fields);

        return (int)$this->pdo->lastInsertId();
    }

    // 編輯模式：draft → final
    private function updateFromDraftToFinal(string $id, array $fields, array $session): void
    {
        // 移除特定欄位（避免覆蓋）
        unset($fields['donate_date'], $fields['deposit_date'], $fields['amount'], $fields['receiveno']);

        $fields += [
            'modifier' => $session['username'] ?? '',
            'modify_dt'=> date('Y-m-d H:i:s'),
            'status'   => 'final'
        ];

        $set_clause = implode(', ', array_map(fn($col) => "$col = :$col", array_keys($fields)));
        $sql = "UPDATE {$this->table} SET $set_clause WHERE id = :id";
        $stmt = $this->pdo->prepare($sql);
        $fields['id'] = $id;
        $stmt->execute($fields);
    }

    // extract_code 工具函式：只取 code 部分（若有 "1-xxx" 只取 "1"）
    private function extractCode($val)
    {
        if (is_array($val)) {
            return $val;
        }
        if ($val === null) {
            return null;
        }
        if (strpos($val, '-') !== false) {
            $parts = explode('-', $val);
            return $parts[0];
        }
        return $val;
    }
}
