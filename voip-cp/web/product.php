<?php
require("../config/session.inc.php");
require_once("../config/products.inc.php");
$product = voip_product_id();
if ($product === 'asterisk') {
    header('Location: /cp-next/main.php?product=asterisk');
    exit;
}
if ($product === 'opensips') {
    header('Location: /cp-next/blank.php');
    exit;
}
$entry = $voip_products[$product];
header('Cache-Control: no-store');
?>
<!doctype html>
<html lang="ru" data-product="<?=htmlspecialchars($product, ENT_QUOTES, 'UTF-8')?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?=htmlspecialchars($entry['name'], ENT_QUOTES, 'UTF-8')?></title>
  <link href="products.css?v=3" rel="stylesheet">
</head>
<body class="product-page">
  <main>
    <h1><?=htmlspecialchars($entry['name'], ENT_QUOTES, 'UTF-8')?></h1>
    <p><?=htmlspecialchars($entry['description'], ENT_QUOTES, 'UTF-8')?></p>
    <section class="integration-state">
      <strong>Интеграция пока не настроена</strong>
      <p>Подключение к серверам не выполняется. Данные и команды появятся после добавления адаптера.</p>
    </section>
    <h2>Планируемые возможности</h2>
    <ul class="planned">
      <?php foreach ($entry['planned'] as $feature): ?>
        <li><?=htmlspecialchars($feature, ENT_QUOTES, 'UTF-8')?></li>
      <?php endforeach; ?>
    </ul>
  </main>
</body>
</html>
