<?php
declare(strict_types=1);

namespace Myar\Services\KiCad;

/** Minimal PHP S-expr parser for server-side fixture tests / light validation */
final class Sexpr
{
    public static function parse(string $src): mixed
    {
        $tokens = self::tokenize($src);
        $i = 0;
        $read = function () use (&$tokens, &$i, &$read) {
            if ($i >= count($tokens)) {
                throw new \RuntimeException('Unexpected EOF');
            }
            $t = $tokens[$i++];
            if ($t === '(') {
                $list = [];
                while ($i < count($tokens) && $tokens[$i] !== ')') {
                    $list[] = $read();
                }
                if (($tokens[$i] ?? null) !== ')') {
                    throw new \RuntimeException('Unclosed');
                }
                $i++;
                return $list;
            }
            if ($t === ')') {
                throw new \RuntimeException('Unexpected )');
            }
            return $t;
        };
        $trees = [];
        while ($i < count($tokens)) {
            $trees[] = $read();
        }
        return count($trees) === 1 ? $trees[0] : $trees;
    }

    public static function tokenize(string $s): array
    {
        $tokens = [];
        $len = strlen($s);
        $i = 0;
        while ($i < $len) {
            $c = $s[$i];
            if ($c === '(' || $c === ')') {
                $tokens[] = $c;
                $i++;
                continue;
            }
            if (ctype_space($c)) {
                $i++;
                continue;
            }
            if ($c === '"') {
                $i++;
                $str = '';
                while ($i < $len) {
                    if ($s[$i] === '\\' && $i + 1 < $len) {
                        $str .= $s[$i + 1];
                        $i += 2;
                        continue;
                    }
                    if ($s[$i] === '"') {
                        $i++;
                        break;
                    }
                    $str .= $s[$i++];
                }
                $tokens[] = $str;
                continue;
            }
            $atom = '';
            while ($i < $len && !ctype_space($s[$i]) && $s[$i] !== '(' && $s[$i] !== ')') {
                $atom .= $s[$i++];
            }
            if ($atom !== '') {
                $tokens[] = $atom;
            }
        }
        return $tokens;
    }

    public static function findAll(mixed $node, string $name): array
    {
        $out = [];
        $walk = function ($n) use (&$walk, &$out, $name) {
            if (!is_array($n)) {
                return;
            }
            if (($n[0] ?? null) === $name) {
                $out[] = $n;
            }
            foreach ($n as $i => $child) {
                if ($i === 0) {
                    continue;
                }
                $walk($child);
            }
        };
        $walk($node);
        return $out;
    }
}