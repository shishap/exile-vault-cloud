<?php
require __DIR__ . '/app/lib.php';
layout('Builds', 'builds.php');
?>

<h1>Build comparer <small class="dim">work in progress</small></h1>
<div class="note"><p><b>This is only the foundation for now.</b> It compares builds as text. A simpler, visual version is planned.</p></div>
<div class="dim">Paste an export code from Path of Building (Import/Export Build → Generate). A pobb.in link also works, but the site may block the download; then paste the code.</div>

<section>
  <label for="mine">My build</label>
  <textarea id="mine" placeholder="PoB code"></textarea>
  <div id="others"></div>
  <p><button class="sec" id="add">+ Add another build to compare</button>
  <button id="go">Compare</button>
  <button class="sec" id="clear">Clear</button></p>
  <div id="err" class="bad"></div>
</section>
<div id="out"></div>
</main>
<script src="builds.js"></script>
</body></html>
