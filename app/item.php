<?php
declare(strict_types=1);

/* Turns the OCR words of a game screenshot into an item: base, item level, mods with trade stat ids. */

require_once __DIR__ . '/catalog.php';

function ocrImage(string $bytes, bool $keep = false): array {
    $head = substr($bytes, 0, 12);
    $ext = str_starts_with($head, "\x89PNG") ? 'png' : (str_starts_with($head, "\xFF\xD8") ? 'jpg' : (substr($head, 8, 4) === 'WEBP' ? 'webp' : ''));
    if ($ext === '') throw new RuntimeException('This is not a PNG, JPG or WEBP picture.');
    $path = DATA . DIRECTORY_SEPARATOR . 'scan_' . bin2hex(random_bytes(6)) . '.' . $ext;
    $path = str_replace('/', DIRECTORY_SEPARATOR, $path);
    file_put_contents($path, $bytes);
    $script = str_replace('/', DIRECTORY_SEPARATOR, __DIR__ . '/ocr.ps1');
    // RemoteSigned applies to this one process only and lets the local script run
    $process = proc_open(['powershell.exe', '-NoProfile', '-NonInteractive', '-ExecutionPolicy', 'RemoteSigned', '-File', $script, $path, '-Serve'],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', 'NUL', 'w']], $pipes);
    if (!$process) throw new RuntimeException('Windows OCR could not be started.');
    $data = json_decode((string)fgets($pipes[1]), true);
    $run = function (string $ask) use ($pipes) {
        fwrite($pipes[0], $ask . "\n");
        fflush($pipes[0]);
        return json_decode((string)fgets($pipes[1]), true);
    };
    if (isset($data['words']) && $ext !== 'webp') $data = addRowReadings($data, $run);
    fclose($pipes[0]); // no (more) questions: the script ends
    fclose($pipes[1]);
    proc_close($process);
    if ($keep) {
        // Only the newest screenshot stays, to see why something was not read
        foreach (glob(DATA . '/last_picture.*') ?: [] as $old) @unlink($old);
        @rename($path, DATA . DIRECTORY_SEPARATOR . 'last_picture.' . $ext);
    } else @unlink($path);
    if (!isset($data['words'])) throw new RuntimeException('Windows OCR did not return any text.');
    return $data;
}

/** Reads every line below "Item Level" again, one by one */
function addRowReadings(array $data, callable $run): array {
    try { $tip = tooltipLines($data); } catch (RuntimeException $e) { return $data; }
    $u = $data['width'] / 1920;
    $ys = [];
    $last = null;
    foreach ($tip['below'] as $line) {
        // A line of which nothing was read leaves a double gap
        if ($last !== null && $line['y'] - $last > 34 * $u && $line['y'] - $last < 50 * $u) $ys[] = (int)round(($line['y'] + $last) / 2);
        $ys[] = (int)round($line['y']);
        $last = $line['y'];
    }
    if (!$ys) return $data;
    // The last lines can be lost altogether, so also look a few line heights further down
    $steps = [];
    for ($i = 1; $i < count($ys); $i++) if ($ys[$i] - $ys[$i - 1] < 30 * $u) $steps[] = $ys[$i] - $ys[$i - 1];
    sort($steps);
    $step = $steps ? $steps[intdiv(count($steps), 2)] : 22 * $u;
    $end = end($ys);
    for ($i = 1; $i <= 4; $i++) $ys[] = (int)round($end + $i * $step);
    $second = $run(sprintf('%s %d %.3F', implode(',', $ys), (int)$tip['center'], $u));
    if (empty($second['variants'])) return $data;
    $data['rows'] = [];
    foreach ($ys as $i => $y) $data['rows'][] = ['y' => $y, 'texts' => array_map(fn($v) => (string)($v[$i] ?? ''), $second['variants'])];
    return $data;
}

/** Words to pieces of rows: words on one height, split where there is a wide gap */
function textSegments(array $words, float $u): array {
    // Affix labels printed beside the lines in the advanced view
    $words = array_values(array_filter($words, fn($w) => !preg_match('/^(prefix|suffix|implicit)$/i', $w['t'])));
    usort($words, fn($a, $b) => ($a['y'] + $a['h'] / 2) <=> ($b['y'] + $b['h'] / 2));
    $rows = [];
    foreach ($words as $w) {
        $mid = $w['y'] + $w['h'] / 2;
        $last = count($rows) - 1;
        if ($last >= 0 && $mid - $rows[$last]['mid'] < 10 * $u) {
            $rows[$last]['words'][] = $w;
            $rows[$last]['mid'] += ($mid - $rows[$last]['mid']) / count($rows[$last]['words']);
        } else $rows[] = ['mid' => $mid, 'words' => [$w]];
    }
    $out = [];
    foreach ($rows as $row) {
        usort($row['words'], fn($a, $b) => $a['x'] <=> $b['x']);
        $parts = [];
        $end = null;
        foreach ($row['words'] as $w) {
            if ($end === null || $w['x'] - $end > 30 * $u) $parts[] = [];
            $parts[count($parts) - 1][] = $w;
            $end = $w['x'] + $w['w'];
        }
        $out[] = ['y' => $row['mid'], 'parts' => $parts];
    }
    return $out;
}

/** Of each row, the run of neighbouring pieces which sits best in the middle of the tooltip.
    A word lost by OCR leaves a gap inside a line; a label beside the line pulls it off centre. */
function centred(array $rows, float $center, float $reach, float $u): array {
    $out = [];
    foreach ($rows as $row) {
        $best = null;
        $n = count($row['parts']);
        for ($i = 0; $i < $n; $i++) {
            $words = [];
            for ($j = $i; $j < $n; $j++) {
                // Only small gaps are a lost word; a wide one is something else on the same height
                if ($words && $row['parts'][$j][0]['x'] - (end($words)['x'] + end($words)['w']) > 65 * $u) break;
                $words = array_merge($words, $row['parts'][$j]);
                $last = end($words);
                $off = abs(($words[0]['x'] + $last['x'] + $last['w']) / 2 - $center);
                if ($off <= $reach && (!$best || $off < $best['off'])) $best = ['off' => $off, 'y' => $row['y'], 'text' => implode(' ', array_column($words, 't'))];
            }
        }
        // A line whose number was lost sits off centre, but still covers the middle
        if (!$best) foreach ($row['parts'] as $part) {
            $last = end($part);
            if ($part[0]['x'] < $center && $last['x'] + $last['w'] > $center && abs(($part[0]['x'] + $last['x'] + $last['w']) / 2 - $center) <= 90 * $u)
                $best = ['y' => $row['y'], 'text' => implode(' ', array_column($part, 't'))];
        }
        if ($best) $out[] = $best;
    }
    return $out;
}

/** The tooltip is a column of centred lines around the "Item Level" line */
function tooltipLines(array $ocr): array {
    $u = $ocr['width'] / 1920; // sizes below are for a 1920 px wide screen
    $rows = textSegments($ocr['words'], $u);
    $anchor = null;
    foreach ($rows as $row) foreach ($row['parts'] as $part) {
        $text = implode(' ', array_column($part, 't'));
        if (!$anchor && preg_match('/item\s*level\s*:?\s*\d+/i', $text)) {
            $last = end($part);
            $anchor = ['y' => $row['y'], 'center' => ($part[0]['x'] + $last['x'] + $last['w']) / 2, 'text' => $text];
        }
    }
    if (!$anchor) throw new RuntimeException('No "Item Level" found. Hover the item so the whole description is visible (English game language).');
    $column = centred($rows, $anchor['center'], $ocr['width'] * 0.028, $u);
    $above = array_values(array_filter($column, fn($s) => $s['y'] < $anchor['y'] && $anchor['y'] - $s['y'] < 90 * $u));
    $top = $above ? min(array_column($above, 'y')) : $anchor['y'];
    $below = [];
    $y = $anchor['y'];
    foreach ($column as $s) {
        if ($s['y'] <= $anchor['y']) continue;
        if ($s['y'] - $y > 45 * $u) break;
        $below[] = ['y' => $s['y'], 'text' => $s['text']];
        $y = $s['y'];
    }
    return ['center' => $anchor['center'], 'top' => $top, 'level' => $anchor['text'], 'above' => array_column($above, 'text'), 'below' => $below];
}

function findBase(array $lines, array $bases): array {
    foreach (array_reverse($lines) as $line) {
        $best = null;
        $near = null;
        $distance = 3;
        $low = mb_strtolower($line);
        foreach ($bases as $name => $b) {
            $n = mb_strtolower((string)$name);
            // A name which is really there beats one which only looks similar
            if (str_contains($low, $n)) { if (strlen($n) > strlen((string)$best)) $best = (string)$name; }
            elseif (($d = levenshtein($low, $n)) < $distance) { $distance = $d; $near = (string)$name; }
        }
        if ($best ?? $near) return [$best ?? $near, $line];
    }
    return [null, null];
}

/** Closest stat from the candidates; OCR drops or changes a letter now and then */
function closestStat(string $line, array $candidates, float $limit = 0.2): ?array {
    $variants = [$line];
    if (str_contains($line, 'reduced')) $variants[] = str_replace('reduced', 'increased', $line);
    $best = null;
    $score = $limit; // by default at most one letter in five may differ
    foreach ($candidates as [$id, $text, $norm]) {
        foreach ($variants as $v) {
            $d = levenshtein(looseStat($v), looseStat($norm)) / max(1, strlen($v), strlen($norm));
            if ($d < $score || ($d === $score && $best === null)) { $score = $d; $best = [$id, $text]; }
        }
        if ($score === 0.0) break;
    }
    return $best;
}

/** Unique items as [name, base] */
function uniqueList(): array {
    return cached('uniques.json', 86400, function () {
        $out = [];
        foreach (trade('/data/items')['result'] as $group)
            foreach ($group['entries'] as $e)
                if (!empty($e['flags']['unique']) && isset($e['name'], $e['type'])) $out[] = [$e['name'], $e['type']];
        return $out;
    });
}

/** One mod line to a stat and its value, or null when it is not a mod */
function parseLine(string $raw, array $candidates, array $everything): ?array {
    // Affix labels, tier marks and stack counts from behind the tooltip
    $line = trim(preg_replace(['/\b(prefix|suffix|implicit)\b/i', '/\s+T\d\S{0,2}$/'], '', $raw));
    // Junk from windows showing through, before the first number or word
    $line = preg_replace('/^(?:(?!to\s|of\s)[^\s\d]{1,2}\s+|[^\w+\-]+|[A-Za-z](?=[+\-]\d)|\d{1,3}\s+(?=[+\-]?\d))+/iu', '', $line);
    $ranged = (bool)preg_match('/(\d+(?:\.\d+)?)\s*\(\s*(-?[\d.]+)\s*-\s*(-?[\d.]+)\s*\)/', $line, $r);
    $plain = preg_replace('/(\d)\s*\(\s*-?[\d.]+\s*-\s*-?[\d.]+\s*\)/', '$1', $line);
    $plain = preg_replace('/(\d)(to)\b/i', '$1 $2', $plain);
    // The note after a fixed unique mod is not part of its text
    $plain = preg_replace('/\s*\S{0,2}\s*unsc\S*\s+v\S*$/iu', '', $plain);
    $norm = normalizeStat($plain);
    if (strlen($norm) < 8) return null;
    $hit = closestStat($norm, $candidates) ?? closestStat($norm, $everything, 0.12); // flavour text is too different to pass
    if (!$hit) return null;
    preg_match_all('/\d+(?:\.\d+)?/', $plain, $n);
    $value = null;
    if ($n[0]) $value = substr_count($hit[1], '#') >= 2 && count($n[0]) >= 2 ? ($n[0][0] + $n[0][1]) / 2 : $n[0][0] + 0;
    if ($value !== null && str_contains($norm, 'reduced') && str_contains(mb_strtolower($hit[1]), 'increased')) $value = -$value;
    // A roll inside its own range was surely read right
    $sure = $ranged && $r[1] >= min($r[2], $r[3]) && $r[1] <= max($r[2], $r[3]);
    return ['id' => $hit[0], 'text' => $hit[1], 'value' => $value, 'ranged' => $ranged, 'score' => ($value !== null ? 10 : 0) + ($sure ? 20 : 0)];
}

/** The reading of one line which the versions agree on */
function bestReading(array $texts, array $candidates, array $everything): ?array {
    $seen = [];
    foreach ($texts as $text) {
        $p = parseLine($text, $candidates, $everything);
        if (!$p) continue;
        $key = $p['id'] . '|' . $p['value'];
        if (isset($seen[$key])) { $seen[$key]['score']++; $seen[$key]['ranged'] = $seen[$key]['ranged'] || $p['ranged']; }
        else $seen[$key] = $p;
    }
    usort($seen, fn($a, $b) => $b['score'] <=> $a['score']);
    return $seen[0] ?? null;
}

function readItem(array $ocr, array $catalog, array $stats): array {
    $tip = tooltipLines($ocr);
    [$base, $baseLine] = findBase($tip['above'] ?: [$tip['level']], $catalog['bases']);
    $info = $base !== null ? $catalog['bases'][$base] : null;
    $name = '';
    foreach ($tip['above'] as $line) if ($line !== $baseLine) $name = $line;
    preg_match('/level\s*:?\s*(\d+)/i', $tip['level'], $lv);

    // Only stats which can be on this base, implicits first so they win a tie
    $allowed = $info ? ($info['i'] + ($catalog['pools'][$info['p']] ?? [])) : null;
    $candidates = [];
    foreach (['implicit', 'explicit', 'desecrated', 'fractured'] as $type)
        foreach ($stats as [$id, $text]) {
            if (!str_starts_with($id, $type . '.')) continue;
            if ($allowed !== null && !isset($allowed[$id])) continue;
            if ($allowed === null && $type !== 'explicit') continue;
            $candidates[] = [$id, $text, normalizeStat($text)];
        }

    // Some mods (essences for example) are missing from the base lists: search all of them, but strictly
    $everything = [];
    foreach ($stats as [$id, $text]) if (str_starts_with($id, 'explicit.')) $everything[] = [$id, $text, normalizeStat($text)];
    $found = []; $unknown = []; $phys = null; $aps = null;
    // Unique items: the trade site knows each one by name and base
    $unique = null;
    foreach (uniqueList() as [$uName, $uType])
        if ($uType === $base && levenshtein(mb_strtolower($uName), mb_strtolower($name)) <= 2) { $unique = $uName; break; }
    $header = '/^(quality|physical damage|elemental damage|fire damage:|cold damage:|lightning damage:|chaos damage:|critical|attacks per|reload|requires|armour:|evasion|energy shield:|block|spirit:|limit|corrupted)/i';
    foreach ($tip['below'] as $l) {
        if (preg_match('/physical damage\s*:\s*(\d+)\s*-\s*(\d+)/i', $l['text'], $m)) $phys = ($m[1] + $m[2]) / 2;
        if (preg_match('/attacks per second\s*:\s*([\d.]+)/i', $l['text'], $m)) $aps = (float)$m[1];
    }
    $lines = [];
    foreach ($tip['below'] as $l) $lines[(int)round($l['y'])] = [$l['text']];
    foreach ($ocr['rows'] ?? [] as $row) $lines[$row['y']] = array_merge($lines[$row['y']] ?? [''], $row['texts']);
    ksort($lines);
    foreach ($lines as $texts) {
        if (preg_match($header, trim($texts[0]))) continue;
        $p = bestReading($texts, $candidates, $everything);
        if ($p) $found[] = $p;
        elseif (strlen(normalizeStat($texts[0])) >= 8) $unknown[] = $texts[0];
    }
    // Lines without a roll range above the first rolled mod come from runes, not from the item itself
    $first = null;
    foreach ($found as $i => $f) if ($f['ranged']) { $first = $i; break; }
    $merged = [];
    foreach ($found as $i => $f) {
        $rune = $first !== null && $i < $first;
        $key = $f['id'] . ($rune ? '#rune' : '');
        if (isset($merged[$key])) { $merged[$key]['value'] += $f['value']; continue; } // hybrid mods add up
        $merged[$key] = ['id' => $f['id'], 'text' => $f['text'], 'value' => $f['value'], 'rune' => $rune];
    }

    if (!$merged && $base === null) throw new RuntimeException('The description could not be read. Try again with the tooltip fully visible.');
    return [
        'base' => $base ?? '', 'category' => $info['c'] ?? '', 'name' => $unique ?? mb_convert_case($name, MB_CASE_TITLE), 'unique' => $unique !== null,
        'ilvl' => isset($lv[1]) ? (int)$lv[1] : null,
        'pdps' => $phys && $aps ? (int)round($phys * $aps) : null,
        'stats' => array_values($merged), 'unknown' => $unknown,
        'at' => ['x' => (int)$tip['center'], 'y' => (int)$tip['top']], // where the tooltip is on the picture
    ];
}
