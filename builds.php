<?php
require __DIR__ . '/app/lib.php';
layout('Buildy', 'builds.php');
?>

<h1>PoE2 – porównywarka buildów</h1>
<div class="dim">Wklej kod eksportu z Path of Building (Import/Export Build → Generate). Możesz też wkleić link pobb.in, ale strona może zablokować pobranie, wtedy wklej kod.</div>

<section>
  <label for="mine">Mój build</label>
  <textarea id="mine" placeholder="Kod PoB"></textarea>
  <div id="others"></div>
  <p><button class="sec" id="add">+ Dodaj kolejny build do porównania</button>
  <button id="go">Porównaj</button>
  <button class="sec" id="clear">Wyczyść</button></p>
  <div id="err" class="bad"></div>
</section>
<div id="out"></div>
</main>
<script src="builds.js"></script>
</body></html>
