<?php
require __DIR__ . '/app/lib.php';
layout('Paste item', 'paste.php');
?>
<h1>Paste item <small class="dim">GeForce NOW</small></h1>
<div class="note"><p><b>Basic version, still being tested.</b> There are better tools for pricing single items. A better version of this page will come later.</p></div>
<div id="msg" class="bad" role="status"></div>

<section>
  <div class="head"><h2>Get the item</h2><label class="inline">League<select id="league"></select></label></div>
  <ol class="steps">
    <li><b>Fastest:</b> start <code>gfn-scan.bat</code> once. In game hold <b>Alt</b> over an item and, still holding it, press <b>G</b>. The result shows up here.</li>
    <li>Or take a screenshot (<b>Win+Shift+S</b>) and press <b>Ctrl+V</b> on this page.</li>
  </ol>
  <div class="row">
    <button type="button" id="capture" class="sec">Share the game window</button>
    <button type="button" id="grab" hidden>Read item now</button>
    <label class="btn sec file">Choose a picture<input type="file" id="file" accept="image/*" hidden></label>
  </div>
  <video id="video" muted playsinline hidden></video>
  <div class="dim small">The picture is read on this computer by Windows. Only the last one is kept (in app/data), to check reading mistakes. The game language has to be English.</div>
</section>

<section id="result" hidden>
  <div class="head"><div><h2 id="title"></h2><div id="sub" class="dim"></div></div>
    <label class="inline">Min. roll<select id="strict"><option value="1">same or better</option><option value="0.9" selected>at least 90%</option><option value="0.8">at least 80%</option></select></label></div>
  <div id="stats"></div>
  <div id="unknown" class="dim small"></div>
  <div class="row">
    <label class="inline">Match<select id="match"><option value="0">all checked stats</option><option value="1">all but one</option><option value="2">all but two</option></select></label>
    <button type="button" id="check">Check price</button>
    <button type="button" id="save" class="sec">★ Save to Shop</button>
  </div>
  <div id="price"></div>
</section>
</main>
<script src="paste.js?v=<?= filemtime(__DIR__ . '/paste.js') ?>"></script>
</body></html>
