<?php
declare(strict_types=1);

/* Prices a scanned item (for the in-game card) and puts currency names and icons to the offers. */

/** Currency id => [name, icon url], from the rates which are kept anyway */
function currencyList(string $league): array {
    $out = [];
    try {
        foreach (rates($league, 'Currency')['lines'] as $l) $out[$l['id']] = [$l['name'], $l['image']];
    } catch (RuntimeException $e) { /* names only */ }
    return $out;
}

/** Local copy of an icon, for the card drawn over the game */
function iconFile(string $id, string $url): ?string {
    $dir = DATA . '/icons';
    $path = $dir . '/' . preg_replace('/[^\w\-]/', '', $id) . '.img';
    if (!is_file($path)) {
        if (!preg_match('#^https://(assets\.poe\.ninja|web\.poecdn\.com)/#', $url)) return null;
        if (!is_dir($dir)) mkdir($dir);
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_USERAGENT => 'poe2-local-tool/1.0']);
        $raw = curl_exec($ch);
        $ok = curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200 && is_string($raw) && $raw !== '';
        curl_close($ch);
        if (!$ok) return null;
        file_put_contents($path, $raw);
    }
    return str_replace('/', DIRECTORY_SEPARATOR, $path);
}

/** The same item scanned again within 5 minutes costs no new search */
function priceCached(array $f): array {
    $key = md5(json_encode($f));
    $all = array_filter(readJson('prices.json', []), fn($c) => $c['time'] > time() - 300);
    if (isset($all[$key])) return $all[$key];
    $all[$key] = checkPrice($f);
    writeJson('prices.json', $all);
    return $all[$key];
}

function money(float|int $amount, string $id, array $list, bool $files): array {
    [$name, $url] = $list[$id] ?? [$id, null];
    return ['amount' => $amount + 0, 'id' => $id, 'name' => $name, 'icon' => $url, 'file' => $files && $url ? iconFile($id, $url) : null];
}

/** Adds "shown": the offers as amount + currency, and "usual": the middle of the cheapest ones */
function decorate(array $check, string $league, bool $files = false): array {
    $list = currencyList($league);
    $check['shown'] = [];
    foreach (array_slice($check['offers'], 0, 8) as $offer) {
        [$amount, $id] = explode(' ', $offer, 2) + [1 => ''];
        $check['shown'][] = money((float)$amount, $id, $list, $files);
    }
    $check['usual'] = null;
    if ($check['typical'] !== null) {
        $divine = $check['divine'] ?: 0;
        $check['usual'] = $divine && $check['typical'] >= $divine
            ? money(round($check['typical'] / $divine, 1), 'divine', $list, $files)
            : money(round($check['typical'], $check['typical'] < 10 ? 1 : 0), 'exalted', $list, $files);
    }
    return $check;
}

/** The lines shown in the card: what is searched and from which number */
function scanRows(array $item): array {
    $low = function ($value) { // 90% of the roll
        $v = $value * 0.9;
        return abs($value) < 10 ? floor(abs($v)) * ($v < 0 ? -1 : 1) : round($v);
    };
    $rows = [];
    if ($item['pdps']) $rows[] = ['i' => -1, 'text' => 'Physical DPS', 'value' => $item['pdps'], 'on' => false, 'min' => $low($item['pdps'])];
    foreach ($item['stats'] as $i => $s) $rows[] = [
        'i' => $i, 'text' => $s['text'] . ($s['rune'] ? ' (rune)' : ''), 'value' => $s['value'],
        'on' => !$s['rune'] && !$item['unique'] && !($s['value'] === null && str_contains($s['text'], '#')),
        'min' => $s['value'] === null ? null : $low($s['value']),
    ];
    return $rows;
}

/** Without $edit: rolled mods at 90% or better, loosened until something is for sale.
    With $edit (from the card): exactly the ticked lines, numbers and match. */
function priceScan(array $item, string $league, ?array $edit = null): array {
    $rows = scanRows($item);
    if ($edit) {
        $changes = array_column((array)($edit['mods'] ?? []), null, 'i');
        foreach ($rows as &$r) if (isset($changes[$r['i']])) {
            $r['on'] = !empty($changes[$r['i']]['on']);
            $min = $changes[$r['i']]['min'] ?? null;
            $r['min'] = is_numeric($min) ? $min + 0 : null;
        }
        unset($r);
    }

    $stats = [];
    $equipment = [];
    foreach ($rows as $r) {
        if (!$r['on']) continue;
        if ($r['i'] < 0) { if ($r['min']) $equipment = ['equipment_filters' => ['pdps' => ['min' => $r['min']]]]; continue; }
        $s = $item['stats'][$r['i']];
        $negative = $s['value'] !== null && $s['value'] < 0; // "reduced": the lower the better
        $stats[] = ['id' => $s['id'], 'text' => $s['text'], 'min' => $negative ? null : $r['min'], 'max' => $negative ? $r['min'] : null];
    }

    // Mods which make the item what it is are never dropped when the match is loosened
    $key = fn($s) => (bool)preg_match('/^Adds |to Level of|increased .*Damage|as Extra |Movement Speed|to Spirit/i', $s['text']);
    $must = array_values(array_filter($stats, $key));
    $rest = array_values(array_filter($stats, fn($s) => !$key($s)));
    $count = count($rest);
    $most = max(0, min(2, $must ? $count : $count - 1));
    $tries = $edit ? [max(0, min($most, (int)($edit['match'] ?? 0)))] : array_unique([0, $most]);
    $spare = 0;
    try {
        if (!$stats && !$equipment && !$item['unique']) throw new RuntimeException('Tick at least one mod.');
        foreach ($tries as $spare) {
            $filters = $item['category'] ? ['type_filters' => ['category' => ['option' => $item['category']]]] : [];
            $check = priceCached(cleanItem([
                'title' => 'scan', 'league' => $league, 'status' => 'securable',
                'name' => $item['unique'] ? $item['name'] : '', 'type' => $item['unique'] ? $item['base'] : '',
                'filters' => $filters + $equipment,
                'groups' => !$spare ? ($stats ? [['type' => 'and', 'stats' => $stats]] : [])
                    : array_merge($must ? [['type' => 'and', 'stats' => $must]] : [], $count > $spare ? [['type' => 'count', 'min' => $count - $spare, 'stats' => $rest]] : []),
            ]));
            if ($check['offers']) break;
        }
        $check['note'] = !$edit && $spare && $check['offers'] ? "Rough: " . ($must ? "damage mods kept, " : "") . "only " . ($count - $spare) . " of $count others" : '';
        $check = decorate($check, $league, true);
    } catch (RuntimeException $e) {
        $check = ['error' => $e->getMessage()]; // the mods stay on the card, to change and try again
    }
    return $check + ['rows' => $rows, 'match' => $spare];
}
