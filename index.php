<?php
require __DIR__ . '/app/lib.php';
try { $count = count(loadItems()); } catch (RuntimeException $e) { $count = '? (start MySQL)'; }
layout('Dashboard', 'index.php');
?>
<h1 class="logo"><img src="logo.svg" alt="">Exile Vault Cloud</h1>
<div class="note"><p><b>Made for GeForce NOW players.</b> Exile Vault Cloud helps you when Path of Exile 2 runs in the cloud: it reads items and stash tabs from your screen, because there is nothing to copy from the game.</p><p>It is meant to be used by people who play on GeForce NOW.</p></div>
<div class="tiles">
  <a class="tile" href="shop.php"><span>🛒</span><b>Shop</b><small>Favorite searches and prices · saved: <?= $count ?></small></a>
  <a class="tile" href="stash.php"><span>💰</span><b>Stash</b><small>What your stash tabs are worth, from a screenshot</small></a>
  <a class="tile" href="currency.php"><span>💱</span><b>Currency</b><small>Rates, favorites and price alerts</small></a>
  <a class="tile" href="builds.php"><span>⚔️</span><b>Builds</b><small>Work in progress: a basic PoB comparer for now</small></a>
  <a class="tile" href="paste.php"><span>📋</span><b>Paste item</b><small>Basic test version: read an item from the screen and price it</small></a>
</div>
<h2 style="margin-top:24px">To do</h2>
<div class="tiles">
<?php foreach (TODO as $key => [$label, $text]) echo '<a class="tile planned" href="todo.php#' . h($key) . '"><b>' . h($label) . '</b><small>' . h($text) . '</small></a>'; ?>
</div>
</main></body></html>
