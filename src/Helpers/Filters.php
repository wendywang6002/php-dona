<?php
// 共用：清洗 GET、組 WHERE 條件與參數

function sanitize_get(array &$src): void {
  foreach ($src as $k => $v) {
    if (is_string($v)) $src[$k] = trim($v);
  }
}

function likeTerm(string $s): string {
  // 先跳脫 \ 再跳脫 % _
  $s = str_replace(['\\','%','_'], ['\\\\','\\%','\\_'], $s);
  return '%'.$s.'%';
}

function normalizeCommaList(string $s): string {
  $parts = array_filter(array_map('trim', explode(',', $s)), fn($x)=>$x!=='');
  // 去重保留原順序
  $seen = [];
  $out  = [];
  foreach ($parts as $p) { if (!isset($seen[$p])) { $seen[$p]=true; $out[]=$p; } }
  return implode(',', $out);
}

function buildInClause(string $field, ?string $input, array &$conditions, array &$params): void {
  $input = $input ?? '';
  $input = normalizeCommaList($input);
  if ($input === '') return;
  $vals = explode(',', $input);
  $ok = [];
  foreach ($vals as $v) {
    if (strlen($v) <= 32 && preg_match('/^[A-Za-z0-9_.\-]+$/', $v)) $ok[] = $v;
  }
  if ($ok) {
    $ph = implode(',', array_fill(0, count($ok), '?'));
    $conditions[] = "$field IN ($ph)";
    array_push($params, ...$ok);
  }
}

function normNum($s) {
  if ($s === null || $s === '') return $s;
  return str_replace([',','，'], '', $s);
}

/**
 * 回傳:
 * - where: 字串（可能為空）
 * - params: 陣列（與 where 中 ? 對應）
 * - status: 狀態值（給前端選單預設）
 */
function build_filters(array $src): array {
  $conditions = [];
  $params = [];

  // 收據編號
  $receipt_no = $src['receipt_no'] ?? '';
  if ($receipt_no !== '') { $conditions[] = 'receipt_no = ?'; $params[] = $receipt_no; }

  // 捐款日期
  $donate_date_start = $src['donate_date_start'] ?? '';
  $donate_date_end   = $src['donate_date_end']   ?? '';
  if ($donate_date_start !== '' && $donate_date_end !== '' && $donate_date_start > $donate_date_end) {
    [$donate_date_start, $donate_date_end] = [$donate_date_end, $donate_date_start];
  }
  if ($donate_date_start !== '') { $conditions[] = 'donate_date >= ?'; $params[] = $donate_date_start; }
  if ($donate_date_end   !== '') { $conditions[] = 'donate_date <= ?'; $params[] = $donate_date_end; }

  // 收據日期
  $receipt_date_start = $src['receipt_date_start'] ?? '';
  $receipt_date_end   = $src['receipt_date_end']   ?? '';
  if ($receipt_date_start !== '' && $receipt_date_end !== '' && $receipt_date_start > $receipt_date_end) {
    [$receipt_date_start, $receipt_date_end] = [$receipt_date_end, $receipt_date_start];
  }
  if ($receipt_date_start !== '') { $conditions[] = 'receipt_date >= ?'; $params[] = $receipt_date_start; }
  if ($receipt_date_end   !== '') { $conditions[] = 'receipt_date <= ?'; $params[] = $receipt_date_end; }

  // 金額（允許 0，用 isset 判斷是否有帶參數）
  $minRaw = isset($src['amount_min']) ? normNum($src['amount_min']) : '';
  $maxRaw = isset($src['amount_max']) ? normNum($src['amount_max']) : '';
  if ($minRaw !== '' && $maxRaw !== '' && is_numeric($minRaw) && is_numeric($maxRaw) && (float)$minRaw > (float)$maxRaw) {
    [$minRaw, $maxRaw] = [$maxRaw, $minRaw];
  }
  if ($minRaw !== '' && is_numeric($minRaw)) { $conditions[] = 'amount >= ?'; $params[] = (float)$minRaw; }
  if ($maxRaw !== '' && is_numeric($maxRaw)) { $conditions[] = 'amount <= ?'; $params[] = (float)$maxRaw; }

  // 多選 IN
  buildInClause('donate_method', $src['donate_method'] ?? '', $conditions, $params);
  buildInClause('receiveno',     $src['receiveno']     ?? '', $conditions, $params);
  buildInClause('department',    $src['department']    ?? '', $conditions, $params);
  buildInClause('project',       $src['project']       ?? '', $conditions, $params);
  buildInClause('area',          $src['area']          ?? '', $conditions, $params);

  // LIKE 模糊查詢（加 ESCAPE）
  $donor_name     = $src['donor_name']     ?? '';
  $receipt_title  = $src['receipt_title']  ?? '';
  $committee_name = $src['committee_name'] ?? '';
  if ($donor_name !== '')     { $conditions[] = "donor_name LIKE ? ESCAPE '\\\\'";     $params[] = likeTerm($donor_name); }
  if ($receipt_title !== '')  { $conditions[] = "receipt_title LIKE ? ESCAPE '\\\\'";  $params[] = likeTerm($receipt_title); }
  if ($committee_name !== '') { $conditions[] = "committee_name LIKE ? ESCAPE '\\\\'"; $params[] = likeTerm($committee_name); }

  // Checkbox
  if (isset($src['upload_tax']))         $conditions[] = 'upload_tax = 1';
  if (isset($src['not_tax_deductible'])) $conditions[] = 'not_tax_deductible = 1';
  if (isset($src['year_adjustment']))    $conditions[] = 'year_adjustment = 1';

  // 狀態（預設 final；空字串=全部）
  $status = $src['status'] ?? 'final';
  if ($status !== '') { $conditions[] = 'status = ?'; $params[] = $status; }

  $where = $conditions ? 'WHERE '.implode(' AND ', $conditions) : '';

  return ['where' => $where, 'params' => $params, 'status' => $status];
}
