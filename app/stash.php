<?php
declare(strict_types=1);

/* Values a stash tab from a screenshot: counts and icons are read by stash.ps1, prices come from poe.ninja. */

require_once __DIR__ . '/price.php';

const STASH_TYPES = ['Currency', 'Essences', 'Delirium', 'Breach', 'Ritual', 'Abyss', 'Expedition', 'Verisium', 'Runes', 'SoulCores', 'Idols', 'Fragments'];

/** The game's stash tabs: what can lie in each (fewer candidates, fewer mistakes) and an example picture */
const STASH_TABS = [
    'currency' => ['Currency', ['Currency'], 'currency.webp'],
    'essences' => ['Essences', ['Essences'], 'essences.webp'],
    'delirium' => ['Delirium', ['Delirium'], 'delirium.webp'],
    'breach' => ['Breach', ['Breach'], 'breach.webp'],
    'ritual' => ['Ritual', ['Ritual'], 'ritual.webp'],
    'abyss' => ['Abyss', ['Abyss', 'Ritual'], 'abyss.png'],
    'expedition' => ['Expedition', ['Expedition', 'Verisium'], 'expedition.webp'],
    'augments' => ['Augments', ['Runes', 'SoulCores', 'Idols'], 'augments.webp'],
];

/** Orbs which share their picture with the Greater (II) and Perfect (III) version */
const TIERS = [
    'transmute' => ['transmute', 'greater-orb-of-transmutation', 'perfect-orb-of-transmutation'],
    'aug' => ['aug', 'greater-orb-of-augmentation', 'perfect-orb-of-augmentation'],
    'regal' => ['regal', 'greater-regal-orb', 'perfect-regal-orb'],
    'exalted' => ['exalted', 'greater-exalted-orb', 'perfect-exalted-orb'],
    'chaos' => ['chaos', 'greater-chaos-orb', 'perfect-chaos-orb'],
];

/** id => [name, image, value in exalted, 7 day change, volume, category] */
function stashPrices(string $league): array {
    $out = [];
    foreach (STASH_TYPES as $type) {
        try { $r = rates($league, $type); } catch (RuntimeException $e) { continue; }
        foreach ($r['lines'] as $l) $out[$l['id']] = ['name' => $l['name'], 'image' => $l['image'], 'ex' => $l['ex'],
            'change' => $l['change'], 'volume' => $l['volume'] ?? null, 'type' => $type];
        if ($type === 'Currency') $out['exalted'] ??= ['name' => 'Exalted Orb', 'image' => '', 'ex' => 1, 'change' => null, 'volume' => null, 'type' => $type];
    }
    return $out;
}

/** The tab the picture shows: the chosen one, unless another explains clearly more of the stacks */
function stashTab(array $rows, string $chosen): string {
    $fits = fn($key) => $key === '' ? 0 : count(array_filter($rows, fn($r) => in_array($r['type'], STASH_TABS[$key][1], true)));
    $best = $chosen;
    foreach (array_keys(STASH_TABS) as $key) if ($fits($key) > $fits($best)) $best = $key;
    // The Abyss tab holds omens too, but never only omens
    if ($best === 'abyss' && !array_filter($rows, fn($r) => $r['type'] === 'Abyss')) $best = 'ritual';
    return $best;
}

function readStash(string $bytes, string $league, string $tab, float $scale = 0): array {
    // Compared with everything, so that a picture of another tab is noticed instead of forced into this one
    $prices = stashPrices($league);
    if (!$prices) throw new RuntimeException('Could not get prices from poe.ninja.');
    $icons = [];
    $twins = array_merge(...array_map(fn($f) => array_slice($f, 1), array_values(TIERS))); // same picture, told apart by II / III
    foreach ($prices as $id => $p) if (!in_array((string)$id, $twins, true) && $p['image'] && ($file = iconFile((string)$id, $p['image']))) $icons[] = ['id' => (string)$id, 'file' => $file];

    $path = str_replace('/', DIRECTORY_SEPARATOR, DATA . '/stash_' . bin2hex(random_bytes(6)) . '.img');
    $list = $path . '.json';
    file_put_contents($path, $bytes);
    file_put_contents($list, json_encode($icons));
    $native = fn(string $f) => str_replace('/', DIRECTORY_SEPARATOR, __DIR__ . '/' . $f);
    $raw = shell_exec('powershell.exe -NoProfile -NonInteractive -ExecutionPolicy RemoteSigned -File ' . escapeshellarg($native('stash.ps1'))
        . ' ' . escapeshellarg($path) . ' -Icons ' . escapeshellarg($list) . ' -Scale ' . sprintf('%.4F', $scale) . ' -Digits ' . escapeshellarg($native('digits.json')));
    @unlink($path);
    @unlink($list);
    $data = json_decode((string)$raw, true);
    if (!isset($data['slots'])) throw new RuntimeException('The picture could not be read.');

    $rows = [];
    foreach ($data['slots'] as $s) {
        $id = $s['id'];
        foreach (TIERS as $family) if (in_array($id, $family, true)) { $id = $family[min(3, max(1, $s['tier'])) - 1]; break; }
        $p = $prices[$id] ?? null;
        if (!$p) continue;
        $rows[] = ['id' => $id, 'name' => $p['name'], 'count' => $s['count'], 'each' => $p['ex'], 'total' => $p['ex'] * $s['count'],
            'change' => $p['change'], 'volume' => $p['volume'], 'type' => $p['type'], 'crop' => $s['crop'],
            // a look-alike is close: worth a glance
            'unsure' => $s['error'] > 24 || $s['margin'] < 1.5];
    }
    if (!$rows) throw new RuntimeException('No stacks found. Is the picture at full resolution, with nothing covering the items?');
    $real = stashTab($rows, $tab);
    $rows = array_values(array_filter($rows, fn($r) => in_array($r['type'], STASH_TABS[$real][1], true)));
    return ['time' => time(), 'rows' => $rows, 'tab' => $real];
}

/** Past readings, newest last. Only the newest of a tab keeps its little pictures. */
function addStash(string $tab, array $scan): void {
    $all = readJson('stash_history.json', []);
    $list = $all[$tab] ?? [];
    foreach ($list as &$old) foreach ($old['rows'] as &$r) unset($r['crop']);
    unset($old, $r);
    $list[] = $scan;
    $all[$tab] = array_slice($list, -60);
    writeJson('stash_history.json', $all);
}

function deleteStash(string $tab, int $time): void {
    $all = readJson('stash_history.json', []);
    $all[$tab] = array_values(array_filter($all[$tab] ?? [], fn($s) => $s['time'] !== $time));
    writeJson('stash_history.json', $all);
}