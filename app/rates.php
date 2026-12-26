<?php
declare(strict_types=1);

/* Currency rates from poe.ninja. Cached 15-18 minutes, so reloading the page sends nothing new. */

const RATE_TYPES = ['Currency' => 'Currency', 'Fragments' => 'Fragments', 'Essences' => 'Essences', 'Ritual' => 'Omens & Ritual',
    'Runes' => 'Runes', 'SoulCores' => 'Soul Cores', 'UncutGems' => 'Uncut Gems', 'Delirium' => 'Delirium', 'Breach' => 'Breach',
    'Abyss' => 'Abyss', 'Expedition' => 'Expedition', 'Verisium' => 'Verisium', 'Idols' => 'Idols', 'LineageSupportGems' => 'Lineage Gems'];

function rates(string $league, string $type): array {
    if (!isset(RATE_TYPES[$type]) || !in_array($league, leagues(), true)) throw new RuntimeException('Unknown league or category.');
    $file = 'rates_' . md5($league . '|' . $type) . '.json';
    $old = readJson($file, null);
    if ($old && $old['next'] > time()) return $old;

    $url = 'https://poe.ninja/poe2/api/economy/exchange/current/overview?' . http_build_query(['league' => $league, 'type' => $type]);
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_USERAGENT => 'poe2-local-tool/1.0', CURLOPT_ENCODING => '']);
    $raw = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $json = $raw === false ? null : json_decode($raw, true);

    if ($code !== 200 || !isset($json['lines'], $json['items'], $json['core'])) {
        if (!$old) throw new RuntimeException('Could not get rates from poe.ninja (' . $code . ').');
        // Keep showing the last known rates and wait before asking again
        $old['next'] = time() + 600;
        $old['stale'] = true;
        writeJson($file, $old);
        return $old;
    }

    $names = array_column($json['items'], null, 'id');
    $primary = $json['core']['primary'];
    $per = $json['core']['rates'] + [$primary => 1];
    $exPerPrimary = $per['exalted'] ?? 1;
    $lines = [];
    foreach ($json['lines'] as $l) {
        $item = $names[$l['id']] ?? null;
        if (!$item || !isset($l['primaryValue'])) continue;
        $image = (string)$item['image'];
        $lines[] = [
            'id' => $l['id'],
            'name' => $item['name'],
            'image' => str_starts_with($image, '/') ? 'https://web.poecdn.com' . $image : $image,
            'ex' => $l['primaryValue'] * $exPerPrimary,
            'change' => $l['sparkline']['totalChange'] ?? null,
            'volume' => $l['volumePrimaryValue'] ?? null,
            'spark' => $l['sparkline']['data'] ?? [],
        ];
    }
    $units = ['exalted' => 1];
    foreach ($per as $id => $amount) if ($amount > 0) $units[$id] = $exPerPrimary / $amount; // value of one unit in exalted

    $out = ['updated' => time(), 'next' => time() + 900 + random_int(0, 180), 'units' => $units, 'lines' => $lines];
    writeJson($file, $out);
    return $out;
}

/** Value in exalted orbs of every currency, used to compare listings priced in different currencies */
function exaltedValues(string $league): array {
    try {
        $r = rates($league, 'Currency');
        return array_column($r['lines'], 'ex', 'id') + $r['units'];
    } catch (RuntimeException $e) {
        return [];
    }
}
