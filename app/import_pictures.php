<?php
declare(strict_types=1);

/*
 * Saves the pictures of all ordinary (base) items in img/bases, so the Shop does not load them from the internet.
 * Run it by hand after a game patch:   C:\xampp\php\php.exe C:\xampp\htdocs\poe2\app\import_pictures.php
 * Pictures which are already saved are skipped.
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Run from the command line.'); }
$_SERVER += ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => 'localhost'];
require __DIR__ . '/lib.php';
require __DIR__ . '/catalog.php';
set_time_limit(0);

$folder = __DIR__ . '/../img/bases/';
$paths = array_unique(array_filter(array_column(catalog()['bases'], 'img')));
$ch = curl_init(); // one handle, so the connection is reused
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_USERAGENT => 'poe2-local-tool/1.0']);
$new = $kept = 0;
$failed = [];
foreach ($paths as $path) {
    // The path comes from downloaded data, so it must stay inside the folder
    if (!preg_match('#^Art/[\w\-/ \']+\.png$#', $path) || str_contains($path, '..')) { $failed[] = $path; continue; }
    if (is_file($folder . $path)) { $kept++; continue; }
    curl_setopt($ch, CURLOPT_URL, GAME_DATA . implode('/', array_map('rawurlencode', explode('/', $path))));
    $raw = curl_exec($ch);
    if ($raw === false || curl_getinfo($ch, CURLINFO_HTTP_CODE) !== 200 || !str_starts_with($raw, "\x89PNG")) { $failed[] = $path; continue; }
    if (!is_dir(dirname($folder . $path))) mkdir(dirname($folder . $path), 0777, true);
    file_put_contents($folder . $path, $raw);
    $new++;
    usleep(50000);
}
echo count($paths), " pictures: $new downloaded, $kept already saved, ", count($failed), ' not available', PHP_EOL;
foreach (array_slice($failed, 0, 8) as $f) echo "  $f", PHP_EOL;
