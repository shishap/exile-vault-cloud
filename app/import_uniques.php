<?php
declare(strict_types=1);

/*
 * Copies all unique items (bonuses, roll ranges, pictures) from poe2db.tw into our own database.
 * Run it by hand after a game patch:   C:\xampp\php\php.exe C:\xampp\htdocs\poe2\app\import_uniques.php
 * The app itself never asks poe2db for anything.
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Run from the command line.'); }
$_SERVER += ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => 'localhost'];
require __DIR__ . '/lib.php';
require __DIR__ . '/catalog.php';

const LIST_PAGE = 'https://poe2db.tw/us/Unique_item';
const PICTURES = __DIR__ . '/../img/uniques';

function get(string $url): string {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 60,
                            CURLOPT_USERAGENT => 'poe2-local-tool/1.0', CURLOPT_ENCODING => '']);
    $raw = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($raw === false || $code !== 200) throw new RuntimeException("Could not download $url ($code)");
    return $raw;
}

/** Text of one bonus line, keeping line breaks and writing ranges as (1-3) */
function line(DOMNode $node): string {
    $text = '';
    foreach ($node->childNodes as $c) $text .= $c->nodeName === 'br' ? "\n" : ($c->hasChildNodes() ? line($c) : $c->textContent);
    return str_replace(['—', '–'], '-', $text);
}

$stats = statList();
$index = statIndex($stats);
// The option stats behind "Legacy of ...": a unique rolls them at random
$legacy = null;
foreach ($stats as [$id, $text]) if (str_starts_with($id, 'explicit.') && str_starts_with($text, 'Legacy of ') && str_contains($id, '|')) { $legacy = strtok($id, '|') . '|*'; break; }

$doc = new DOMDocument();
libxml_use_internal_errors(true);
$doc->loadHTML('<?xml encoding="utf-8">' . get(LIST_PAGE));
$x = new DOMXPath($doc);

if (!is_dir(PICTURES)) mkdir(PICTURES, 0777, true);
$uniques = [];
$matched = $lines = 0;
foreach ($x->query('//span[@class="uniqueName"]') as $span) {
    $entry = $x->query('ancestor::div[contains(@class,"flex-grow-1")][1]', $span)->item(0);
    if (!$entry) continue;
    $name = trim($span->textContent);
    if (isset($uniques[$name])) continue;
    $type = trim((string)$x->query('.//span[@class="uniqueTypeLine"]', $entry)->item(0)?->textContent);
    $mods = [];
    foreach ($x->query('.//div[@class="implicitMod" or @class="explicitMod"]', $entry) as $div) {
        $kind = $div->getAttribute('class') === 'implicitMod' ? 'implicit' : 'explicit';
        $text = trim(line($div));
        if ($text === '' || preg_match('/\[\d+\]$/', $text)) continue; // hidden game internals
        $id = $text === "Legacy of Mage's Legacy" ? $legacy : array_key_first(matchMod(['text' => $text, 'stats' => []], $kind, $index));
        $mods[] = ['id' => $id, 'kind' => $kind, 'text' => $text];
        $lines++;
        if ($id) $matched++;
    }

    $picture = '';
    $src = $x->query('preceding-sibling::div//img', $entry)->item(0)?->getAttribute('src');
    if ($src && str_starts_with($src, 'https://cdn.poe2db.tw/')) {
        $file = md5($src) . '.webp';
        if (!is_file(PICTURES . '/' . $file)) {
            try { file_put_contents(PICTURES . '/' . $file, get($src)); usleep(150000); } // gently
            catch (RuntimeException $e) { echo $e->getMessage(), PHP_EOL; }
        }
        if (is_file(PICTURES . '/' . $file)) $picture = 'img/uniques/' . $file;
    }
    $uniques[$name] = ['type' => $type, 'icon' => $picture, 'mods' => $mods];
}

if (count($uniques) < 100) throw new RuntimeException('Only ' . count($uniques) . ' uniques found, so the page has probably changed. Nothing was saved.');
saveStore('uniques_db', ['time' => time(), 'source' => LIST_PAGE, 'items' => $uniques]);
echo count($uniques), ' uniques saved, ', count(array_filter($uniques, fn($u) => $u['icon'] !== '')), ' with a picture; ',
     "$matched of $lines bonus lines can be searched on trade.", PHP_EOL;
