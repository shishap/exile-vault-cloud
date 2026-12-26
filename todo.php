<?php
require __DIR__ . '/app/lib.php';
layout('To do', 'todo.php');
?>
<h1>To do</h1>
<div class="tiles">
<?php foreach (TODO as $key => [$label, $text]) echo '<div class="tile planned" id="' . h($key) . '"><b>' . h($label) . '</b><small>' . h($text) . '</small></div>'; ?>
</div>
</main></body></html>
