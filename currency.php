<?php
require __DIR__ . '/app/lib.php';
layout('Currency', 'currency.php');
?>
<h1>Currency</h1>
<div id="msg" class="bad" role="status"></div>
<section class="bar">
  <label>League<select id="league"></select></label>
  <label>Show prices in<select id="unit"><option value="exalted">Exalted Orbs</option><option value="chaos">Chaos Orbs</option><option value="divine">Divine Orbs</option></select></label>
  <div id="updated" class="dim"></div>
</section>
<section>
  <div class="head"><h2>My currencies</h2><span class="dim">Set “alert below / above” to be notified while the app is open.</span></div>
  <div id="favs" class="cards"></div>
</section>
<section>
  <div class="head"><h2>All rates</h2><input id="find" class="find" placeholder="🔍 Search by name" aria-label="Search by name"></div>
  <div id="types" class="tabs"></div>
  <div class="scroll"><table><thead><tr><th></th><th>Name</th><th>Price</th><th>Last 7 days</th></tr></thead><tbody id="rows"></tbody></table></div>
  <div class="dim small">Rates come from poe.ninja (Currency Exchange data, updated about hourly), so very short price swings do not show. Refreshed every 15–18 minutes.</div>
</section>
</main>
<script src="currency.js?v=<?= filemtime(__DIR__ . '/currency.js') ?>"></script>
</body></html>
