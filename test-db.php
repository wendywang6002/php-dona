<?php
require_once __DIR__.'/functions.php';

try {
  $pdo = get_pdo_connection('main');
  $r = $pdo->query('SELECT 1 AS ok')->fetch();
  echo 'DB OK: '.$r['ok'];
} catch (Throwable $e) {
  http_response_code(500);
  echo 'DB ERR: '.htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
}
