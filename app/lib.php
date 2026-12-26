<?php
declare(strict_types=1);

const API = 'https://www.pathofexile.com/api/trade2';
const DATA = __DIR__ . '/data';
require __DIR__ . '/rates.php';

// Only answer requests addressed to this computer
$host = preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? '');
if (!in_array($host, ['127.0.0.1', 'localhost'], true)) { http_response_code(403); exit('Forbidden'); }
if (!is_dir(DATA)) mkdir(DATA, 0777, true);

function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function readJson(string $file, $default) {
    $p = DATA . '/' . $file;
    if (!is_file($p)) return $default;
    $d = json_decode(file_get_contents($p), true);
    return $d === null ? $default : $d;
}

function writeJson(string $file, $data): void {
    file_put_contents(DATA . '/' . $file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
}

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    try {
        // Default XAMPP account
        $pdo = new PDO('mysql:host=127.0.0.1;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    } catch (PDOException $e) {
        throw new RuntimeException('No database connection. Start MySQL in XAMPP Control Panel.');
    }
    $pdo->exec('CREATE DATABASE IF NOT EXISTS poe2_tools CHARACTER SET utf8mb4');
    $pdo->exec('USE poe2_tools');
    $pdo->exec('CREATE TABLE IF NOT EXISTS favorites (id CHAR(12) PRIMARY KEY, data LONGTEXT NOT NULL, created TIMESTAMP DEFAULT CURRENT_TIMESTAMP)');
    return $pdo;
}

function loadItems(): array {
    $out = [];
    foreach (db()->query('SELECT id, data FROM favorites ORDER BY created, id') as $row)
        $out[$row['id']] = json_decode($row['data'], true);
    return $out;
}

function saveItem(array $item): void {
    db()->prepare('INSERT INTO favorites (id, data) VALUES (?, ?) ON DUPLICATE KEY UPDATE data = VALUES(data)')
        ->execute([$item['id'], json_encode($item, JSON_UNESCAPED_UNICODE)]);
}

function deleteItem(string $id): void {
    db()->prepare('DELETE FROM favorites WHERE id = ?')->execute([$id]);
}

/** Small named values kept in the database (watched currencies) */
function store(): PDO {
    $pdo = db();
    $pdo->exec('CREATE TABLE IF NOT EXISTS store (k VARCHAR(40) PRIMARY KEY, v LONGTEXT NOT NULL)');
    return $pdo;
}

function loadStore(string $key): array {
    $q = store()->prepare('SELECT v FROM store WHERE k = ?');
    $q->execute([$key]);
    return json_decode((string)$q->fetchColumn(), true) ?: [];
}

function saveStore(string $key, array $value): void {
    store()->prepare('INSERT INTO store (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)')
        ->execute([$key, json_encode($value, JSON_UNESCAPED_UNICODE)]);
}

/** Request to the official trade site, at most one every 2 seconds. */
/** Seconds until one more request fits every [max, period] rule, given when the earlier ones were sent */
function rateWait(array $sent, array $rules, float $now): float {
    $wait = 0.0;
    foreach ($rules as [$max, $period]) {
        $inside = array_values(array_filter($sent, fn($t) => $t > $now - $period));
        $allowed = max(1, $max - 1); // one spare for your own searching on the site
        if (count($inside) >= $allowed) $wait = max($wait, $inside[count($inside) - $allowed] + $period - $now);
    }
    return $wait;
}

function trade(string $path, ?array $body = null): array {
    // The site counts searches, fetches and data lists separately
    $kind = str_starts_with($path, '/fetch/') ? 'fetch' : (str_starts_with($path, '/search/') ? 'search' : 'data');
    $lock = fopen(DATA . '/rate_' . $kind . '.lock', 'c+');
    flock($lock, LOCK_EX);
    $state = json_decode((string)stream_get_contents($lock), true) ?: [];
    $sent = $state['sent'] ?? [];
    $rules = $state['rules'] ?? ['search' => [[5, 10], [15, 60], [30, 300]], 'fetch' => [[12, 4], [16, 12]], 'data' => [[5, 10]]][$kind];
    $blockedUntil = (int)@file_get_contents(DATA . '/blocked.txt');
    if ($blockedUntil > time()) throw new RuntimeException('Trade is rate limiting requests. Try again in ' . ($blockedUntil - time()) . ' s.');
    $now = microtime(true);
    $gap = ['search' => 1.0, 'fetch' => 0.5, 'data' => 1.0][$kind];
    $wait = max(rateWait($sent, $rules, $now), ($sent ? end($sent) + $gap - $now : 0), ($state['hold'] ?? 0) - $now);
    // Better to say so than to make the game wait, or to get blocked
    if ($wait > 12) throw new RuntimeException('Trade limit is almost used up. Try again in ' . (int)ceil($wait) . ' s.');
    if ($wait > 0) usleep((int)($wait * 1e6));
    $head = [];
    $retry = 0;
    $ch = curl_init(API . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_USERAGENT => 'poe2-local-tool/1.0',
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
        CURLOPT_HEADERFUNCTION => function ($c, $line) use (&$retry, &$head) {
            if (str_contains($line, ':')) { [$k, $v] = explode(':', $line, 2); $head[strtolower($k)] = trim($v); }
            if (stripos($line, 'Retry-After:') === 0) $retry = (int)trim(substr($line, 12));
            return strlen($line);
        },
    ]);
    if ($body !== null) curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body)]);
    $raw = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    // Learn the rules from the answer: "max:period:penalty", and how much of each is already used
    $now = microtime(true);
    $sent[] = $now;
    $sent = array_values(array_filter($sent, fn($t) => $t > $now - 1800));
    $seen = []; $hold = 0;
    foreach (explode(',', $head['x-rate-limit-rules'] ?? '') as $name) {
        $limits = explode(',', $head['x-rate-limit-' . strtolower(trim($name))] ?? '');
        $used = explode(',', $head['x-rate-limit-' . strtolower(trim($name)) . '-state'] ?? '');
        foreach ($limits as $i => $limit) {
            $p = array_map('intval', explode(':', $limit));
            if (count($p) < 2 || $p[0] < 1) continue;
            $seen[] = [$p[0], $p[1]];
            // Used up by something else too (the site in your browser): slow down
            if ((int)($used[$i] ?? 0) >= $p[0] - 1) $hold = max($hold, $now + $p[1] / 4);
        }
    }
    ftruncate($lock, 0); rewind($lock);
    fwrite($lock, json_encode(['sent' => $sent, 'rules' => $seen ?: $rules, 'hold' => $hold]));
    fclose($lock);

    if ($raw === false) throw new RuntimeException('Cannot reach trade: ' . $err);
    if ($code === 429) {
        file_put_contents(DATA . '/blocked.txt', (string)(time() + max($retry, 30)));
        throw new RuntimeException('Too many requests. Wait ' . max($retry, 30) . ' s.');
    }
    $json = json_decode($raw, true);
    if ($code !== 200 || !is_array($json)) throw new RuntimeException('Trade returned error ' . $code . ': ' . ($json['error']['message'] ?? ''));
    return $json;
}

function cached(string $file, int $ttl, callable $make) {
    $p = DATA . '/' . $file;
    if (is_file($p) && time() - filemtime($p) < $ttl) return readJson($file, []);
    try { $d = $make(); }
    catch (RuntimeException $e) { if (is_file($p)) return readJson($file, []); throw $e; } // old data is better than none
    writeJson($file, $d);
    return $d;
}

function leagues(): array {
    return cached('leagues.json', 3600, fn() => array_column(trade('/data/leagues')['result'], 'id'));
}

/** Stat filters as [id, text, type] */
function statList(): array {
    return cached('stats.json', 86400, function () {
        $out = [];
        foreach (trade('/data/stats')['result'] as $group)
            foreach ($group['entries'] as $e)
                $out[] = [$e['id'], $e['text'], $group['label']];
        return $out;
    });
}

/** Filter groups of the trade site (type, equipment, requirements...) */
/** Unique items as [name, base type] */
function uniqueList(): array {
    return cached('uniques.json', 86400, function () {
        $out = [];
        foreach (trade('/data/items')['result'] as $group)
            foreach ($group['entries'] as $e)
                if (!empty($e['flags']['unique']) && isset($e['name'], $e['type'])) $out[] = [$e['name'], $e['type']];
        return $out;
    });
}

/** Picture and bonuses of a unique, from our database or else from its cheapest listing (kept for a day). */
function uniqueInfo(string $name, string $type, string $league): array {
    // Our own copy of the unique database (see import_uniques.php); trade is only asked for uniques missing there
    $own = loadStore('uniques_db')['items'][$name] ?? null;
    if ($own) return ['local' => true, 'icon' => $own['icon'], 'mods' => $own['mods']];
    $all = readJson('unique_info.json', []);
    $key = "$league|$name";
    if (isset($all[$key]) && time() - $all[$key]['time'] < 86400) return $all[$key];
    $r = runSearch(cleanItem(['league' => $league, 'status' => 'any', 'name' => $name, 'type' => $type]));
    if (empty($r['result'])) throw new RuntimeException('Nobody is selling this item right now, so there is nothing to show.');
    $item = trade('/fetch/' . $r['result'][0] . '?query=' . rawurlencode($r['id']))['result'][0]['item'];
    $plain = fn($t) => preg_replace('/\[(?:[^\]|]*\|)?([^\]]*)\]/', '$1', (string)$t);
    $mods = [];
    foreach (['implicit', 'explicit'] as $kind)
        foreach ($item[$kind . 'Mods'] ?? [] as $m) {
            if (!is_array($m)) { $mods[] = ['id' => null, 'kind' => $kind, 'text' => $plain($m), 'range' => null]; continue; }
            $sizes = $m['mods'][0]['magnitudes'] ?? [];
            $range = count($sizes) === 1 && $sizes[0]['min'] != $sizes[0]['max'] ? $sizes[0]['min'] . '–' . $sizes[0]['max'] : null;
            $mods[] = ['id' => preg_replace('/^stat\./', '', (string)($m['hash'] ?? '')) ?: null, 'kind' => $kind,
                       'text' => $plain($m['description'] ?? ''), 'range' => $range];
        }
    $all[$key] = ['time' => time(), 'icon' => (string)($item['icon'] ?? ''), 'corrupted' => !empty($item['corrupted']), 'mods' => $mods];
    writeJson('unique_info.json', $all);
    return $all[$key];
}

function filterList(): array {
    return cached('filters.json', 86400, fn() => trade('/data/filters')['result']);
}

function catalog(): array {
    return cached('catalog2.json', 7 * 86400, function () {
        require_once __DIR__ . '/catalog.php';
        return buildCatalog(statList());
    });
}

/** Validates what came from the form */
function cleanItem(array $in): array {
    $str = fn($k, $max = 80) => mb_substr(trim((string)($in[$k] ?? '')), 0, $max);
    $num = fn($v) => is_numeric($v) ? $v + 0 : null;

    $groups = [];
    foreach (array_slice((array)($in['groups'] ?? []), 0, 8) as $g) {
        $stats = [];
        foreach (array_slice((array)($g['stats'] ?? []), 0, 20) as $s) {
            if (!preg_match('/^[a-z]+\.[A-Za-z0-9_|]+$/', (string)($s['id'] ?? ''))) continue;
            $stats[] = ['id' => $s['id'], 'text' => mb_substr((string)($s['text'] ?? ''), 0, 200),
                        'min' => $num($s['min'] ?? null), 'max' => $num($s['max'] ?? null), 'off' => !empty($s['off'])];
        }
        $type = in_array($g['type'] ?? '', ['and', 'not', 'count'], true) ? $g['type'] : 'and';
        if ($stats) $groups[] = ['type' => $type, 'min' => $num($g['min'] ?? null), 'max' => $num($g['max'] ?? null), 'stats' => $stats];
    }

    $filters = [];
    foreach ((array)($in['filters'] ?? []) as $group => $list) {
        if (!preg_match('/^[a-z_]+_filters$/', (string)$group)) continue;
        foreach ((array)$list as $key => $v) {
            if (!preg_match('/^[a-z0-9_]+$/', (string)$key) || !is_array($v)) continue;
            $value = [];
            foreach (['min', 'max'] as $k) if ($num($v[$k] ?? null) !== null) $value[$k] = $num($v[$k]);
            if (preg_match('/^[\w.\-]{1,60}$/', (string)($v['option'] ?? ''))) $value['option'] = (string)$v['option'];
            if (trim((string)($v['input'] ?? '')) !== '') $value['input'] = mb_substr(trim((string)$v['input']), 0, 60);
            if ($value) $filters[$group][$key] = $value;
        }
    }

    return [
        'id' => preg_match('/^[a-f0-9]{12}$/', $str('id')) ? $str('id') : bin2hex(random_bytes(6)),
        'title' => $str('title') ?: 'Unnamed',
        'league' => $str('league'),
        'status' => preg_match('/^[a-z]+$/', $str('status')) ? $str('status') : 'securable',
        'name' => $str('name'),
        'type' => $str('type'),
        'paid' => $str('paid', 40),
        'filters' => $filters,
        'groups' => $groups,
    ];
}

function buildQuery(array $f): array {
    $q = ['status' => ['option' => $f['status']], 'stats' => []];
    foreach ($f['groups'] as $g) {
        $group = ['type' => $g['type'], 'filters' => []];
        foreach ($g['stats'] as $s) {
            $filter = ['id' => $s['id'], 'disabled' => $s['off']];
            $range = array_filter(['min' => $s['min'], 'max' => $s['max']], fn($v) => $v !== null);
            if ($range) $filter['value'] = $range;
            $group['filters'][] = $filter;
        }
        $count = array_filter(['min' => $g['min'], 'max' => $g['max']], fn($v) => $v !== null);
        if ($g['type'] === 'count' && $count) $group['value'] = $count;
        $q['stats'][] = $group;
    }
    if (!$q['stats']) $q['stats'] = [['type' => 'and', 'filters' => []]];
    if ($f['name'] !== '') $q['name'] = $f['name'];
    if ($f['type'] !== '') $q['type'] = $f['type'];
    foreach ($f['filters'] as $group => $list) $q['filters'][$group] = ['filters' => $list];
    return ['query' => $q, 'sort' => ['price' => 'asc']];
}

function runSearch(array $f): array {
    if (!in_array($f['league'], leagues(), true)) throw new RuntimeException('Pick a league from the list and save the item.');
    $r = trade('/search/poe2/' . rawurlencode($f['league']), buildQuery($f));
    $r['url'] = 'https://www.pathofexile.com/trade2/search/poe2/' . rawurlencode($f['league']) . '/' . rawurlencode($r['id']);
    return $r;
}

/** Cheapest current listings. These are asking prices, not completed sales. */
function checkPrice(array $f): array {
    $r = runSearch($f);
    $offers = [];
    $values = [];
    $worth = exaltedValues($f['league']);
    if (!empty($r['result'])) {
        $ids = implode(',', array_slice($r['result'], 0, 10));
        foreach (trade('/fetch/' . $ids . '?query=' . rawurlencode($r['id']))['result'] as $row) {
            $p = $row['listing']['price'] ?? null;
            if (!$p) continue;
            $offers[] = $p['amount'] . ' ' . $p['currency'];
            if (isset($worth[$p['currency']])) $values[] = $p['amount'] * $worth[$p['currency']];
        }
    }
    sort($values);
    // In exalted orbs: the cheapest listing, and the middle of the cheapest ones (ignores single bait prices)
    return ['time' => time(), 'total' => $r['total'] ?? 0, 'offers' => $offers, 'url' => $r['url'],
        'low' => $values[0] ?? null, 'typical' => $values ? $values[intdiv(count($values), 2)] : null,
        'divine' => $worth['divine'] ?? null];
}

/** Planned, not built yet */
const TODO = [
    'farm' => ['Farm tracker', 'Cost of tablets and waystones against the drops: profit per hour for each strategy.'],
    'builds' => ['Builds → Shop', 'Compare your build with a better one and get trade searches for the missing items within your budget.'],
];

function layout(string $title, string $active): void {
    $nav = ['index.php' => '🏠 Dashboard', 'shop.php' => '🛒 Shop', 'stash.php' => '💰 Stash', 'currency.php' => '💱 Currency', 'builds.php' => '⚔️ Builds', 'paste.php' => '📋 Paste item'];
    $asset = fn(string $f) => $f . '?v=' . filemtime(dirname(__DIR__) . '/' . $f);
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<title>' . h($title) . ' – Exile Vault Cloud</title><link rel="icon" type="image/svg+xml" href="logo.svg"><link rel="stylesheet" href="' . $asset('style.css') . '"></head><body><nav><a class="brand" href="index.php"><img src="logo.svg" alt=""><b>Exile Vault Cloud</b></a>';
    foreach ($nav as $file => $label) echo '<a href="' . $file . '"' . ($file === $active ? ' class="on"' : '') . '>' . $label . '</a>';
    echo '<span class="todo-label">To do</span>';
    foreach (TODO as $key => [$label]) echo '<a class="todo" href="todo.php#' . $key . '">' . h($label) . '</a>';
    echo '</nav><div class="legal">This product isn\'t affiliated with or endorsed by Grinding Gear Games in any way.</div>'
       . '<script src="' . $asset('alerts.js') . '"></script><main>';
}
