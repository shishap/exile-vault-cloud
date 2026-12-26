<?php
require __DIR__ . '/app/lib.php';
layout('Shop', 'shop.php');
?>
<h1>Shop</h1>
<div id="msg" class="bad" role="status"></div>

<section>
  <div class="head"><h2>Favorites</h2><button id="checkAll" class="sec">Check all prices</button></div>
  <div class="auto">
    <label class="switch"><input type="checkbox" id="autoOn"><span></span><b>Automatic price check</b></label>
    <label class="inline">every<select id="autoMinutes"><option value="15">15 minutes</option><option value="30">30 minutes</option><option value="60">1 hour</option><option value="120">2 hours</option><option value="240">4 hours</option></select></label>
    <span id="autoInfo" class="dim small"></span>
  </div>
  <div id="list" class="cards">Loading… (the first run downloads item data, this can take a moment)</div>
  <div class="dim small">Prices are current listings on trade (asking prices), not completed sales.</div>
</section>

<form id="form">
  <input type="hidden" name="id"><input type="hidden" name="type">

  <div class="finder">
  <section>
    <div class="head"><h2 id="formTitle">New search</h2><button type="reset" class="sec">Clear</button></div>
    <div class="picker">
      <input id="itemSearch" class="big" autocomplete="off" placeholder="🔍 What are you looking for? e.g. ring, crossbow, ruby or a unique like Mageblood" aria-label="Search item">
      <div id="itemResults" class="results"></div>
    </div>
    <div id="tiles" class="cats"></div>
    <div id="picked"></div>
    <div id="baseGrid" class="bases"></div>
  </section>

  <section>
    <div class="head"><h2>Stats</h2><span id="scope" class="dim"></span></div>
    <div id="groups"></div>
    <button type="button" class="sec" id="addGroup">+ Add stat group</button>
  </section>
  </div>

  <section>
    <div class="head"><h2>Filters</h2><label class="unique">Looking for a unique? Type its name<input name="name" placeholder="e.g. Blackflame"></label></div>
    <div id="filters"></div>
  </section>

  <section class="savebar">
    <label>Name on the list<input name="title" placeholder="empty = item name"></label>
    <label>Last price paid<input name="paid" placeholder="e.g. 3 divine"></label>
    <label>League<select name="league"></select></label>
    <label>Trade type<select name="status"></select></label>
    <button class="main">★ Save to favorites</button>
  </section>
</form>
</main>
<script src="shop.js?v=<?= filemtime(__DIR__ . '/shop.js') ?>"></script>
</body></html>