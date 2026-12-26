<?php
require __DIR__ . '/app/lib.php';
header('Content-Type: application/json; charset=utf-8');

try {
    // The custom header cannot be sent by another website without permission
    if (($_SERVER['HTTP_X_APP'] ?? '') !== 'poe2') { http_response_code(403); exit('{"error":"Forbidden"}'); }
    $action = $_GET['action'] ?? '';
    $in = json_decode(file_get_contents('php://input'), true) ?: [];
    $items = loadItems();
    $post =$_SERVER['REQUEST_METHOD'] === 'POST';

    if ($action === 'init') {
        $out = ['items' => array_values($items), 'leagues' => leagues(), 'stats' => statList(), 'filters' => filterList(), 'catalog' => catalog(), 'uniques' => uniqueList()];
} elseif ($action === 'unique' && $post) {
        $str = fn($k) => mb_substr(trim((string)($in[$k] ?? '')), 0, 80);
        $out = uniqueInfo($str('name'), $str('type'), $str('league'));
    } elseif ($action === 'read' && $post) {
        require_once __DIR__ . '/app/item.php';
        set_time_limit(90);
        $bytes = base64_decode((string)($in['image'] ?? ''), true);
        if (!$bytes || strlen($bytes) > 20e6) throw new RuntimeException('No picture received.');
        $scan = ['id' => random_int(1, PHP_INT_MAX >> 12), 'time' => time(), 'item' => readItem(ocrImage($bytes, true), catalog(), statList())];
        if (!empty($in['overlay'])) $scan['hot'] = true; // the hotkey asks for the price itself
        writeJson('last_scan.json', $scan);
        $out = $scan;
    } elseif ($action === 'autoprice' && $post) {
        require_once __DIR__ . '/app/price.php';
        set_time_limit(90);
        $scan = readJson('last_scan.json', ['id' => 0]);
        if (($scan['id'] ?? 0) !== ($in['id'] ?? null)) throw new RuntimeException('A newer item was scanned.');
        $league = readJson('league.json', [])['league'] ?? '';
        $scan['check'] = priceScan($scan['item'], in_array($league, leagues(), true) ? $league : leagues()[0],
            is_array($in['edit'] ?? null) ? $in['edit'] : null);
        if ((readJson('last_scan.json', [])['id'] ?? 0) === $scan['id']) writeJson('last_scan.json', $scan);
        $out = $scan['check'];
    } elseif ($action === 'league' && $post) {
        writeJson('league.json', ['league' => mb_substr((string)($in['league'] ?? ''), 0, 60)]);
        $out = ['ok' => true];
    } elseif ($action === 'stash' && $post) {
        require_once __DIR__ . '/app/stash.php';
        set_time_limit(300);
        $tab = (string)($in['tab'] ?? '');
        if ($tab !== '' && !isset(STASH_TABS[$tab])) throw new RuntimeException('Unknown stash tab.'); // empty: recognise it
        $bytes = base64_decode((string)($in['image'] ?? ''), true);
        if (!$bytes || strlen($bytes) > 20e6) throw new RuntimeException('No picture received.');
        $hotkey = !empty($in['hotkey']);
        $asked = $hotkey ? (readJson('league.json', [])['league'] ?? '') : ($in['league'] ?? '');
        $league = in_array($asked, leagues(), true) ? $asked : leagues()[0];
        $unknown = 'This stash tab is not recognised, so it cannot be checked. Nothing was saved. Supported: '
            . implode(', ', array_column(STASH_TABS, 0)) . '.';
        try { $scan = readStash($bytes, $league, $tab, max(0.0, min(3.0, (float)($in['scale'] ?? 0)))); }
        catch (RuntimeException $e) { throw $hotkey && str_starts_with($e->getMessage(), 'No stacks') ? new RuntimeException($unknown) : $e; }
        // A screenshot taken in the game may show no stash at all: save it only when most stacks were clearly recognised
        $sure = count(array_filter($scan['rows'], fn($r) => !$r['unsure']));
        if ($hotkey && $sure < max(2, count($scan['rows']) / 2)) throw new RuntimeException($unknown);
        // Far fewer stacks than recent pictures of this tab means a bad read: keep it out of the history
        $usual = $hotkey ? max([0, ...array_map(fn($s) => count($s['rows']), array_slice(readJson('stash_history.json', [])[$scan['tab']] ?? [], -3))]) : 0;
        if (count($scan['rows']) < 0.9 * $usual) throw new RuntimeException('Only ' . count($scan['rows']) . " of about $usual stacks were read, so nothing was saved.");
        $real = $scan['tab'];
        unset($scan['tab']);
        $divine = exaltedValues($league)['divine'] ?? 0;
        if (empty($in['dry'])) addStash($real, $scan + ['divine' => $divine, 'league' => $league]); // dry: test without saving
        $out = ['history' => readJson('stash_history.json', []), 'tab' => $real, 'moved' => $tab !== '' && $real !== $tab];
        if ($hotkey) $out = ['name' => STASH_TABS[$real][0], 'stacks' => count($scan['rows']), 'unsure' => count($scan['rows']) - $sure,
            'ex' => round(array_sum(array_column($scan['rows'], 'total'))), 'divine' => $divine ? round(array_sum(array_column($scan['rows'], 'total')) / $divine, 1) : 0];
    } elseif ($action === 'stashdata') {
        require_once __DIR__ . '/app/stash.php';
        $tabs = [];
        foreach (STASH_TABS as $key => [$name, , $example]) $tabs[$key] = ['name' => $name, 'example' => 'stash-examples/' . $example];
        $out = ['tabs' => $tabs, 'history' => readJson('stash_history.json', (object)[]), 'leagues' => leagues()];
    } elseif ($action === 'stashdelete' && $post) {
        require_once __DIR__ . '/app/stash.php';
        deleteStash((string)($in['tab'] ?? ''), (int)($in['time'] ?? 0));
        $out = ['history' => readJson('stash_history.json', [])];
    } elseif ($action === 'scan') {
        $out = readJson('last_scan.json', ['id' => 0]);
    } elseif ($action === 'quick' && $post) {
        require_once __DIR__ . '/app/price.php';
        $f = cleanItem($in);
        $out = ['check' => decorate(priceCached($f), $f['league'])];
    } elseif ($action === 'rates') {
        $out = rates((string)($_GET['league'] ?? ''), (string)($_GET['type'] ?? 'Currency'));
    } elseif ($action === 'watch') {
        // Everything the alert checker and the currency page need
        $alerts = [];
        foreach ($items as $i)
            $alerts[] = ['id' => $i['id'], 'title' => $i['title'], 'alert' => $i['alert'] ?? null, 'league' => $i['league'],
                'checked' => !empty($i['history']) ? end($i['history'])['time'] : 0];
        $out = ['items' => $alerts, 'currency' => loadStore('currency'), 'leagues' => leagues(), 'types' => RATE_TYPES];
    } elseif ($action === 'currency' && $post) {
        $num = fn($v) => is_numeric($v) && $v > 0 ? $v + 0 : null;
        $list = [];
        foreach (array_slice((array)($in['list'] ?? []), 0, 60) as $c) {
            if (!isset(RATE_TYPES[$c['type'] ?? '']) || !preg_match('/^[\w\-]{1,80}$/', (string)($c['id'] ?? ''))) continue;
            $list[] = ['type' => $c['type'], 'id' => $c['id'], 'below' => $num($c['below'] ?? null), 'above' => $num($c['above'] ?? null),
                'unit' => in_array($c['unit'] ?? '', ['exalted', 'chaos', 'divine'], true) ? $c['unit'] : 'exalted'];
        }
        saveStore('currency', $list);
        $out = ['ok' => true];
    } elseif ($action === 'alert' && $post) {
        $item = $items[$in['id'] ?? ''] ?? null;
        if (!$item) throw new RuntimeException('Item not found.');
        $amount = $in['amount'] ?? null;
        $item['alert'] = is_numeric($amount) && $amount > 0
            ? ['amount' => $amount + 0, 'currency' => in_array($in['currency'] ?? '', ['exalted', 'chaos', 'divine'], true) ? $in['currency'] : 'exalted']
            : null;
        saveItem($item);
        $out = ['item' => $item];
    } elseif ($action === 'save' && $post) {
        $item = cleanItem($in);
        $old = $items[$item['id']] ?? null;
        // Keep the price history only while the search itself is unchanged
        $item['history'] = $old && buildQuery($old) === buildQuery($item) && $old['league'] === $item['league'] ? $old['history'] : [];
        $item['alert'] = $old['alert'] ?? null;
        saveItem($item);
        $out = ['item' => $item];
    } elseif ($action === 'delete' && $post) {
        deleteItem((string)($in['id'] ?? ''));
        $out = ['ok' => true];
    } elseif (($action === 'open' || $action === 'price') && $post) {
        $item = $items[$in['id'] ?? ''] ?? null;
        if (!$item) throw new RuntimeException('Item not found.');
        if ($action === 'open') {
            $out = ['url' => runSearch($item)['url']];
        } else {
            $check = checkPrice($item);
            // Read again: the item may have changed while the price was being fetched
            $fresh = loadItems()[$item['id']] ?? null;
            if ($fresh) {
                $fresh['history'] = array_slice(array_merge($fresh['history'] ?? [], [$check]), -200);
                saveItem($fresh);
            }
            $out = ['check' => $check];
        }
    } else {
        http_response_code(400);
        $out = ['error' => 'Unknown action'];
    }
    echo json_encode($out, JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(502);
    echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
