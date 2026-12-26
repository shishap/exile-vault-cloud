<?php
declare(strict_types=1);

/* Builds "which stats can appear on which base" from the public game data export (RePoE). */

const GAME_DATA = 'https://repoe-fork.github.io/poe2/';

const CLASS_CATEGORY = [
    'Ring' => 'accessory.ring', 'Amulet' => 'accessory.amulet', 'Belt' => 'accessory.belt',
    'Helmet' => 'armour.helmet', 'Body Armour' => 'armour.chest', 'Gloves' => 'armour.gloves', 'Boots' => 'armour.boots',
    'Quiver' => 'armour.quiver', 'TowerShield' => 'armour.towershield', 'Targe' => 'armour.targe',
    'CrestShield' => 'armour.crestshield', 'Buckler' => 'armour.buckler', 'Focus' => 'armour.focus',
    'Claw' => 'weapon.claw', 'Dagger' => 'weapon.dagger', 'One Hand Sword' => 'weapon.onesword', 'One Hand Axe' => 'weapon.oneaxe',
    'One Hand Mace' => 'weapon.onemace', 'Spear' => 'weapon.spear', 'Flail' => 'weapon.flail',
    'Two Hand Sword' => 'weapon.twosword', 'Two Hand Axe' => 'weapon.twoaxe', 'Two Hand Mace' => 'weapon.twomace',
    'Warstaff' => 'weapon.warstaff', 'Talisman' => 'weapon.talisman', 'Bow' => 'weapon.bow', 'Crossbow' => 'weapon.crossbow',
    'Wand' => 'weapon.wand', 'Sceptre' => 'weapon.sceptre', 'Staff' => 'weapon.staff',
    'Jewel' => 'jewel', 'LifeFlask' => 'flask.life', 'ManaFlask' => 'flask.mana', 'UtilityFlask' => 'flask.charm',
    'TowerAugmentation' => 'map.tablet', 'Map' => 'map.waystone', 'Relic' => 'sanctum.relic',
];

function download(string $name): array {
    $ch = curl_init(GAME_DATA . $name);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120, CURLOPT_USERAGENT => 'poe2-local-tool/1.0', CURLOPT_ENCODING => '']);
    $raw = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $data = $raw === false ? null : json_decode($raw, true);
    if ($code !== 200 || !is_array($data)) throw new RuntimeException('Could not download game data: ' . $name);
    return $data;
}

/** "+(5-8) to [Strength|Strength]" and "+# to Strength" both become "# to strength" */
function normalizeStat(string $t): string {
    $t = preg_replace('/\[(?:[^\]|]*\|)?([^\]]*)\]/', '$1', $t);
    $t = str_replace('(Local)', '', $t);
    $t = preg_replace('/[+\-]?\(\-?[\d.]+\-\-?[\d.]+\)/', '#', $t);
    $t = preg_replace('/[+\-]?\d+(\.\d+)?/', '#', $t);
    $t = str_replace(['+#', '-#'], '#', $t);
    return mb_strtolower(trim(preg_replace('/\s+/', ' ', $t)));
}

/** Ignores plural endings: "contains 2 additional Shrines" matches "contains an additional Shrine" */
function looseStat(string $n): string {
    return preg_replace('/(\p{L}{3,})s\b/u', '$1', str_replace('an additional', '# additional', $n));
}

/** Trade stat ids for one game mod, of the given trade type (explicit, implicit...) */
function matchMod(array $mod, string $type, array $index): array {
    $text = (string)($mod['text'] ?? '');
    if ($text === '') return [];
    $local = false;
    $lo = null; $hi = null;
    foreach ($mod['stats'] as $s) {
        if (str_contains($s['id'], 'local')) $local = true;
        $lo ??= $s['min'] ?? null; $hi ??= $s['max'] ?? null;
    }
    $find = function (string $line) use ($index, $type, $local) {
        $n = normalizeStat($line);
        $variants = [$n];
        if (str_contains($n, 'reduced')) $variants[] = str_replace('reduced', 'increased', $n);
        if (str_contains($n, 'increased')) $variants[] = str_replace('increased', 'reduced', $n);
        foreach ($variants as $v) {
            $hit = $index[$type][$v] ?? null;
            $hit ??= $index[$type]['~' . looseStat($v)] ?? null;
            if ($hit) return $local ? ($hit['local'] ?? $hit['global']) : ($hit['global'] ?? $hit['local']);
        }
        return null;
    };
    $ids = [];
    $whole = $find($text);
    foreach ($whole ? [$whole] : array_map($find, explode("\n", $text)) as $id) if ($id) $ids[$id] = [$lo, $hi];
    return $ids;
}

/** Trade stats arranged for looking them up by their text */
function statIndex(array $stats): array {
    $index = [];
    foreach ($stats as [$id, $text]) {
        $type = strtok($id, '.');
        $n = normalizeStat($text);
        $scope = str_contains($text, '(Local)') ? 'local' : 'global';
        $index[$type][$n][$scope] = $id;
        $index[$type]['~' . looseStat($n)][$scope] ??= $id;
    }
    return $index;
}

function buildCatalog(array $stats): array {
    ini_set('memory_limit', '1G');
    set_time_limit(300);
    $bases = download('base_items.min.json');
    $mods = download('mods.min.json');

    $index = statIndex($stats);

    $byDomain = [];
    foreach ($mods as $key => $m) {
        $prefix = in_array($m['generation_type'], ['prefix', 'suffix'], true);
        if ($prefix || $m['generation_type'] === 'corrupted') $byDomain[$m['domain']][$key] = $m;
    }

    // First matching tag decides whether a mod can spawn
    $spawns = function (array $mod, array $tags): bool {
        foreach ($mod['spawn_weights'] as $w) if (in_array($w['tag'], $tags, true)) return $w['weight'] > 0;
        return false;
    };

    $pools = []; $affixes = []; $out = [];
    foreach ($bases as $b) {
        $cat = CLASS_CATEGORY[$b['item_class']] ?? null;
        if (!$cat || ($b['release_state'] ?? '') !== 'released' || ($b['name'] ?? '') === '') continue;
        $sig = md5($b['domain'] . '|' . implode(',', $b['tags']));
        if (!isset($pools[$sig])) {
            $ids = [];
            $affix = []; // stat id => 1 prefix, 2 suffix, 3 either
            $mark = function (array $found, array $m) use (&$affix) {
                $bit = ['prefix' => 1, 'suffix' => 2][$m['generation_type']] ?? 0;
                if ($bit) foreach ($found as $id => $range) $affix[$id] = ($affix[$id] ?? 0) | $bit;
            };
            $add = function (array $found) use (&$ids) {
                foreach ($found as $id => [$lo, $hi]) {
                    $old = $ids[$id] ?? [$lo, $hi];
                    $ids[$id] = [min($old[0], $lo), max($old[1], $hi)];
                }
            };
            foreach ($byDomain[$b['domain']] ?? [] as $m) {
                if (!$spawns($m, $b['tags'])) continue;
                if ($m['generation_type'] === 'corrupted') { $add(matchMod($m, 'enchant', $index)); continue; }
                foreach (['explicit', 'fractured'] as $type) {
                    $found = matchMod($m, $type, $index);
                    $add($found); $mark($found, $m);
                }
            }
            // Desecrated mods live in their own domain
            foreach ($byDomain['desecrated'] ?? [] as $m)
                if (in_array($b['domain'], ['item', 'misc'], true) && $spawns($m, $b['tags'])) {
                    $found = matchMod($m, 'desecrated', $index);
                    $add($found); $mark($found, $m);
                }
            $pools[$sig] = $ids;
            $affixes[$sig] = $affix;
        }
        $implicit = [];
        foreach ($b['implicits'] as $key)
            if (isset($mods[$key])) $implicit += matchMod($mods[$key], 'implicit', $index);
        $out[$b['name']] = ['c' => $cat, 'p' => $sig, 'i' => $implicit,
            'img' => preg_replace('/\.dds$/', '.png', (string)($b['visual_identity']['dds_file'] ?? ''))];
    }
    ksort($out);
    return ['built' => time(), 'bases' => $out, 'pools' => $pools, 'affixes' => $affixes];
}
