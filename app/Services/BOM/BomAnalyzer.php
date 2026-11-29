<?php
declare(strict_types=1);

namespace Myar\Services\BOM;

/**
 * Server-side BOM helpers (matching, normalize). Primary parse is client-side for privacy.
 * Fuzzy matches are NEVER auto-accepted.
 */
final class BomAnalyzer
{
    public static function normalizePn(string $pn): string
    {
        $pn = strtoupper(trim($pn));
        $pn = preg_replace('/[^A-Z0-9]/', '', $pn) ?? '';
        return $pn;
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     */
    public static function detectDuplicates(array $rows, string $pnKey = 'part_number'): array
    {
        $map = [];
        foreach ($rows as $i => $row) {
            $pn = self::normalizePn((string) ($row[$pnKey] ?? ''));
            if ($pn === '') {
                continue;
            }
            $map[$pn][] = $i;
        }
        $dups = [];
        foreach ($map as $pn => $idxs) {
            if (count($idxs) > 1) {
                $dups[] = ['normalized_pn' => $pn, 'indices' => $idxs, 'count' => count($idxs)];
            }
        }
        return $dups;
    }

    /**
     * Compare BOM vs inventory. Returns shortage / missing / exact / normalized.
     * Fuzzy candidates require user confirmation.
     *
     * @param array<int, array<string, mixed>> $bom
     * @param array<int, array<string, mixed>> $inventory
     */
    public static function compareInventory(array $bom, array $inventory): array
    {
        $invIndex = [];
        foreach ($inventory as $i => $row) {
            $raw = (string) ($row['part_number'] ?? '');
            $norm = self::normalizePn($raw);
            if ($norm === '') {
                continue;
            }
            $invIndex[$norm][] = [
                'index' => $i,
                'raw' => $raw,
                'qty' => (float) ($row['qty'] ?? $row['quantity'] ?? 0),
                'manufacturer' => (string) ($row['manufacturer'] ?? ''),
            ];
        }

        $results = [];
        foreach ($bom as $bi => $brow) {
            $raw = (string) ($brow['part_number'] ?? '');
            $norm = self::normalizePn($raw);
            $need = (float) ($brow['qty'] ?? $brow['quantity'] ?? 0);
            $mfr = (string) ($brow['manufacturer'] ?? '');

            $item = [
                'bom_index' => $bi,
                'part_number' => $raw,
                'normalized' => $norm,
                'needed_qty' => $need,
                'match_level' => 'missing',
                'status' => 'missing',
                'requires_confirm' => false,
                'candidates' => [],
                'available_qty' => 0,
                'shortage' => $need,
                'manufacturer_mismatch' => false,
            ];

            if ($norm !== '' && isset($invIndex[$norm])) {
                $cands = $invIndex[$norm];
                $avail = array_sum(array_column($cands, 'qty'));
                $exact = false;
                foreach ($cands as $c) {
                    if (strcasecmp($c['raw'], $raw) === 0) {
                        $exact = true;
                    }
                    if ($mfr !== '' && $c['manufacturer'] !== '' && strcasecmp($mfr, $c['manufacturer']) !== 0) {
                        $item['manufacturer_mismatch'] = true;
                    }
                }
                $item['match_level'] = $exact ? 'exact' : 'normalized';
                $item['available_qty'] = $avail;
                $item['shortage'] = max(0, $need - $avail);
                $item['status'] = $item['shortage'] > 0 ? 'shortage' : 'ok';
                $item['candidates'] = $cands;
            } else {
                // Fuzzy candidates — NEVER auto-accept
                $fuzzy = self::fuzzyCandidates($norm, array_keys($invIndex), 0.78, 5);
                if ($fuzzy) {
                    $item['match_level'] = 'fuzzy';
                    $item['requires_confirm'] = true;
                    $item['status'] = 'fuzzy_pending';
                    foreach ($fuzzy as $f) {
                        $item['candidates'][] = [
                            'normalized' => $f['key'],
                            'score' => $f['score'],
                            'inventory' => $invIndex[$f['key']],
                        ];
                    }
                }
            }
            $results[] = $item;
        }

        return $results;
    }

    /**
     * @param list<string> $haystack
     * @return list<array{key:string, score:float}>
     */
    public static function fuzzyCandidates(string $needle, array $haystack, float $threshold = 0.78, int $limit = 5): array
    {
        if ($needle === '') {
            return [];
        }
        $out = [];
        foreach ($haystack as $h) {
            similar_text($needle, $h, $percent);
            $score = $percent / 100;
            // Also try levenshtein for short PNs
            if (strlen($needle) <= 255 && strlen($h) <= 255) {
                $maxLen = max(strlen($needle), strlen($h), 1);
                $lev = 1 - (levenshtein($needle, $h) / $maxLen);
                $score = max($score, $lev);
            }
            if ($score >= $threshold && $score < 1.0) {
                $out[] = ['key' => $h, 'score' => round($score, 4)];
            }
        }
        usort($out, static fn($a, $b) => $b['score'] <=> $a['score']);
        return array_slice($out, 0, $limit);
    }

    public static function similarPartNumbers(array $rows): array
    {
        $norms = [];
        foreach ($rows as $i => $r) {
            $n = self::normalizePn((string) ($r['part_number'] ?? ''));
            if ($n !== '') {
                $norms[$i] = $n;
            }
        }
        $pairs = [];
        $keys = array_keys($norms);
        $n = count($keys);
        for ($a = 0; $a < $n; $a++) {
            for ($b = $a + 1; $b < $n; $b++) {
                $ia = $keys[$a];
                $ib = $keys[$b];
                if ($norms[$ia] === $norms[$ib]) {
                    continue;
                }
                similar_text($norms[$ia], $norms[$ib], $p);
                if ($p >= 85) {
                    $pairs[] = [
                        'a' => $ia,
                        'b' => $ib,
                        'score' => round($p / 100, 4),
                        'requires_confirm' => true,
                    ];
                }
            }
        }
        return $pairs;
    }
}
