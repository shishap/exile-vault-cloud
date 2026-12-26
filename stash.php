<?php
require __DIR__ . '/app/lib.php';
layout('Stash', 'stash.php');
?>
<h1>Stash <small class="dim">what is it worth</small></h1>
<div class="note">
  <p><b>Uploaded the wrong tab?</b> The app recognises which stash tab is on your screenshot and saves it under the correct one, then tells you where it went.</p>
  <p><b>Prices are approximate.</b> They are based on poe.ninja market data for Path of Exile 2, not on actual sales.</p>
</div>
<div class="note"><p><b>Faster: press the period key (.) or Num 1 in the game.</b> With a stash tab open (Num 1 needs Num Lock), it is captured, counted and saved by itself. The item scan window (gfn-scan.bat) must be running.</p></div>
<div id="msg" class="bad" role="status"></div>
<div id="done" class="good" role="status"></div>

<section>
  <div class="head"><h2 id="total">Your stash</h2><label class="inline">League<select id="league"></select></label></div>
  <div id="zone" class="zone" tabindex="0">Ctrl+V — paste a screenshot of any stash tab</div>
  <div class="row"><label class="btn sec file">or choose files<input type="file" id="file" accept="image/*" multiple hidden></label>
  <span class="dim">The tab is recognised by itself. Click a tab below to see its value and history.</span></div>
  <div id="tiles" class="tabs"></div>
</section>

<section id="panel" hidden>
  <div class="head"><h2 id="tabname"></h2><span id="worth" class="price"></span></div>
  <div class="paste">
    <figure><img id="example" alt="Example screenshot of this stash tab"><figcaption class="dim small">Example: only the stash window</figcaption></figure>
    <div>
      <ol class="steps">
        <li>In the game open this stash tab. Move the mouse off the items.</li>
        <li>Press <b>Win+Shift+S</b> and drag a box around the stash window, as in the example.</li>
        <li>Come back here and press <b>Ctrl+V</b>. It is counted and filed by itself.</li>
      </ol>
    </div>
  </div>
</section>

<section id="changes" hidden><h3>Since the previous screenshot</h3><div id="diff"></div></section>
<section id="items" hidden><h3>Worth the most</h3><div id="top"></div>
  <h3>Sells fastest</h3><p class="dim small">Stacks worth at least 1 exalted, ordered by how much of the currency is traded.</p><div id="fast"></div>
  <p class="dim small">Prices are market averages from poe.ninja, not a promise of a sale. A “?” means the icon looks much like another one.</p></section>
<section id="historybox" hidden><h3>History of this tab</h3><div id="history"></div></section>
</main>
<script src="stash.js?v=<?= filemtime(__DIR__ . '/stash.js') ?>"></script>
</body></html>