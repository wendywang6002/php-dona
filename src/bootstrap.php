<?php
define('BASE_PATH', dirname(__DIR__));
//定議BASE_PATH=dirname(__DIR__)回到這檔案目錄的上一層D:\xampp\htdocs\upload\php-dona

// -----------------------------------------------------
//自動載入類別（autoload）
// -----------------------------------------------------
spl_autoload_register(function ($class) {

    // 只處理 App\ 開頭的類別
    if (strpos($class, 'App\\') !== 0) {
        return;
    }

    // App\Services\AuthService → src/Services/AuthService.php
    $path = str_replace('App\\', 'src/', $class);
    $path = str_replace('\\', '/', $path);

    $file = BASE_PATH . '/' . $path . '.php';

    if (file_exists($file)) {
        require_once $file;
    }
});

// -----------------------------------------------------
// 載入對應環境設定-判斷現在在哪種環境
// -----------------------------------------------------
$host = $_SERVER['HTTP_HOST'] ?? 'cli';

if (strpos($host, 'localhost') !== false) {
    // 本機
    require_once BASE_PATH . '/src/config_local.php';
} elseif (strpos($host, 'rf.gd') !== false || strpos($host, 'epizy.com') !== false) {
    // InfinityFree（rf.gd / epizy.com 網域）
    require_once BASE_PATH . '/src/config_infinityfree.php';
} else {
    // 其他環境（之後要用 Aiven、Render 的時候，可以改這裡）
    require_once BASE_PATH . '/src/config_aiven.php';
}

// -----------------------------------------------------
// 再載入共用函式
// -----------------------------------------------------
require_once BASE_PATH . '/src/Helpers/Filters.php';
require_once BASE_PATH . '/src/Helpers/Functions.php';
