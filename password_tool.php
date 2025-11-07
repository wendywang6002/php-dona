<?php
// password_tool.php
$hashed = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $plain = $_POST['plain'] ?? '';
    if (strlen($plain) < 4) {
        $error = "密碼長度太短，建議至少 4 碼以上。";
    } else {
        $hashed = password_hash($plain, PASSWORD_DEFAULT);
    }
}
?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8">
  <title>密碼加密工具</title>
  <style>
    body {
      font-family: "微軟正黑體", sans-serif;
      background-color: #f7f7f7;
      padding: 40px;
    }
    .container {
      background: white;
      max-width: 500px;
      margin: auto;
      padding: 30px;
      border: 1px solid #ccc;
      border-radius: 10px;
    }
    input[type="text"], textarea {
      width: 100%;
      padding: 8px;
      margin-top: 5px;
      margin-bottom: 15px;
      border: 1px solid #aaa;
    }
    button {
      padding: 8px 16px;
      background-color: #2e6fe2;
      color: white;
      border: none;
      cursor: pointer;
    }
    .result {
      background: #eef;
      padding: 10px;
      border-radius: 6px;
      font-family: monospace;
    }
    .error {
      color: red;
    }
  </style>
</head>
<body>
<div class="container">
  <h2>密碼 Hash 產生器</h2>
  <form method="post">
    <label for="plain">請輸入原始密碼：</label>
    <input type="text" id="plain" name="plain" value="<?= htmlspecialchars($_POST['plain'] ?? '') ?>">

    <button type="submit">產生加密密碼</button>
  </form>

  <?php if ($error): ?>
    <p class="error"><?= $error ?></p>
  <?php elseif ($hashed): ?>
    <p>加密結果：</p>
    <textarea class="result" rows="3" readonly><?= $hashed ?></textarea>
  <?php endif; ?>
</div>
</body>
</html>