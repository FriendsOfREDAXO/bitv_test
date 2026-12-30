<?php

/**
 * Einfache Diagramme als SVG (ohne Bibliothek): Linien und gestapelte Säulen.
 * Farben sind feste Werte, damit die Diagramme auch in E-Mail und PDF stimmen; Achsen und Beschriftung erben die Textfarbe (currentColor).
 */
namespace FriendsOfRedaxo\BitvTest;

final class BitvCharts
{
    private const W_DEFAULT = 640;
    private static int $w = self::W_DEFAULT;
    private const H = 220;
    private const PAD_L = 40;
    private const PAD_R = 12;
    private const PAD_T = 12;
    private const PAD_B = 28;

    /**
     * Liniendiagramm.
     *
     * @param list<string> $labels Beschriftung der x-Achse
     * @param array<string,array{color:string,values:list<?float>}> $series Name => Farbe und Werte (null = Lücke)
     */
    public static function lines(string $title, array $labels, array $series, ?float $max = null, string $unit = '', int $width = self::W_DEFAULT, bool $withTable = true): string
    {
        self::$w = $width;
        $all = [];
        foreach ($series as $s) {
            foreach ($s['values'] as $v) {
                if (null !== $v) {
                    $all[] = (float) $v;
                }
            }
        }
        $top = $max ?? self::niceMax($all ? max($all) : 1);
        $n = count($labels);
        [$x, $y] = self::scales($n, $top);
        $svg = self::open($title) . self::grid($labels, $top, $x, $y, $unit);
        foreach ($series as $name => $s) {
            $pts = [];
            $dots = '';
            foreach ($s['values'] as $i => $v) {
                if (null === $v) {
                    continue;
                }
                $pts[] = round($x($i), 1) . ',' . round($y((float) $v), 1);
                $dots .= '<circle cx="' . round($x($i), 1) . '" cy="' . round($y((float) $v), 1) . '" r="3.5" fill="' . $s['color'] . '"><title>' . self::e($name . ', ' . $labels[$i] . ': ' . self::fmt((float) $v) . $unit) . '</title></circle>';
            }
            if ($pts) {
                $svg .= '<polyline points="' . implode(' ', $pts) . '" fill="none" stroke="' . $s['color'] . '" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/>' . $dots;
            }
        }
        return $svg . '</svg>' . self::legend($series) . ($withTable ? self::table($labels, $series, $unit) : '');
    }

    /**
     * Gestapeltes Säulendiagramm.
     *
     * @param list<string> $labels
     * @param array<string,array{color:string,values:list<int|float>}> $series
     */
    public static function bars(string $title, array $labels, array $series, int $width = self::W_DEFAULT): string
    {
        self::$w = $width;
        $n = count($labels);
        $sum = array_fill(0, $n, 0.0);
        foreach ($series as $s) {
            foreach ($s['values'] as $i => $v) {
                $sum[$i] += (float) $v;
            }
        }
        $top = self::niceMax($sum ? max($sum) : 1);
        [$x, $y] = self::scales($n, $top);
        $bw = max(6, min(36, (self::$w - self::PAD_L - self::PAD_R) / max(1, $n) * 0.6));
        $svg = self::open($title) . self::grid($labels, $top, $x, $y, '');
        $base = array_fill(0, $n, 0.0);
        foreach ($series as $name => $s) {
            foreach ($s['values'] as $i => $v) {
                if ($v <= 0) {
                    continue;
                }
                $y0 = $y($base[$i]);
                $y1 = $y($base[$i] + (float) $v);
                $svg .= '<rect x="' . round($x($i) - $bw / 2, 1) . '" y="' . round($y1, 1) . '" width="' . round($bw, 1) . '" height="' . round(max(1, $y0 - $y1), 1) . '" fill="' . $s['color'] . '"><title>' . self::e($name . ', ' . $labels[$i] . ': ' . self::fmt((float) $v)) . '</title></rect>';
                $base[$i] += (float) $v;
            }
        }
        return $svg . '</svg>' . self::legend($series) . self::table($labels, $series, '');
    }

    private static function open(string $title): string
    {
        return '<svg viewBox="0 0 ' . self::$w . ' ' . self::H . '" width="100%" role="img" aria-label="' . self::e($title) . '" style="display:block;max-width:100%;height:auto"><title>' . self::e($title) . '</title>';
    }

    /** @return array{0:callable(int):float,1:callable(float):float} */
    private static function scales(int $n, float $top): array
    {
        $w = self::$w - self::PAD_L - self::PAD_R;
        $h = self::H - self::PAD_T - self::PAD_B;
        $x = static fn (int $i): float => self::PAD_L + ($n > 1 ? $w * ($i + 0.5) / $n : $w / 2);
        $y = static fn (float $v): float => self::PAD_T + $h - ($top > 0 ? $h * min($v, $top) / $top : 0);
        return [$x, $y];
    }

    /** @param list<string> $labels */
    private static function grid(array $labels, float $top, callable $x, callable $y, string $unit): string
    {
        $o = '<g font-size="11" fill="currentColor" stroke="none">';
        foreach ([0, 0.5, 1] as $f) {
            $v = $top * $f;
            $o .= '<line x1="' . self::PAD_L . '" x2="' . (self::$w - self::PAD_R) . '" y1="' . round($y($v), 1) . '" y2="' . round($y($v), 1) . '" stroke="currentColor" stroke-opacity=".18"/>'
                . '<text x="' . (self::PAD_L - 6) . '" y="' . round($y($v) + 4, 1) . '" text-anchor="end" fill-opacity=".75">' . self::fmt($v) . $unit . '</text>';
        }
        $n = count($labels);
        $step = max(1, (int) ceil($n / 8));
        foreach ($labels as $i => $l) {
            if (0 === $i % $step || $i === $n - 1) {
                $o .= '<text x="' . round($x($i), 1) . '" y="' . (self::H - 8) . '" text-anchor="middle" fill-opacity=".75">' . self::e($l) . '</text>';
            }
        }
        return $o . '</g>';
    }

    /** @param array<string,array{color:string}> $series */
    private static function legend(array $series): string
    {
        $o = '<p class="ui-legend" style="margin:8px 0 0;font-size:13px">';
        foreach ($series as $name => $s) {
            $o .= '<span style="display:inline-flex;align-items:center;gap:6px;margin-right:16px"><span aria-hidden="true" style="width:12px;height:12px;border-radius:3px;background:' . $s['color'] . '"></span>' . self::e($name) . '</span>';
        }
        return $o . '</p>';
    }

    /**
     * Die Zahlen als Tabelle (für Screenreader und zum Nachlesen), eingeklappt.
     *
     * @param list<string> $labels
     * @param array<string,array{values:list<mixed>}> $series
     */
    private static function table(array $labels, array $series, string $unit): string
    {
        $o = '<details class="ui-help"><summary>Zahlen anzeigen</summary><div class="ui-table-wrap"><table class="ui-table"><thead><tr><th scope="col">Woche</th>';
        foreach (array_keys($series) as $name) {
            $o .= '<th scope="col">' . self::e($name) . '</th>';
        }
        $o .= '</tr></thead><tbody>';
        foreach ($labels as $i => $l) {
            $o .= '<tr><th scope="row">' . self::e($l) . '</th>';
            foreach ($series as $s) {
                $v = $s['values'][$i] ?? null;
                $o .= '<td>' . (null === $v ? '–' : self::fmt((float) $v) . $unit) . '</td>';
            }
            $o .= '</tr>';
        }
        return $o . '</tbody></table></div></details>';
    }

    private static function niceMax(float $v): float
    {
        if ($v <= 5) {
            return 5;
        }
        $mag = 10 ** floor(log10($v));
        foreach ([1, 2, 2.5, 5, 10] as $m) {
            if ($v <= $m * $mag) {
                return $m * $mag;
            }
        }
        return 10 * $mag;
    }

    private static function fmt(float $v): string
    {
        return rtrim(rtrim(number_format($v, 1, ',', ''), '0'), ',');
    }

    private static function e(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Diagramm ohne Bild für E-Mail: je Zeitpunkt eine Zeile mit Balken aus Tabellenzellen (funktioniert in jedem Mailprogramm).
     *
     * @param list<string> $labels
     * @param array<string,array{color:string,values:list<?float>}> $series
     */
    public static function mailBars(string $title, array $labels, array $series, string $unit = ''): string
    {
        $all = [];
        foreach ($series as $s) {
            foreach ($s['values'] as $v) {
                if (null !== $v) {
                    $all[] = (float) $v;
                }
            }
        }
        $top = max(1.0, $all ? max($all) : 1.0);
        $o = '<table role="presentation" style="width:100%;border-collapse:collapse;font-size:13px" aria-label="' . self::e($title) . '">';
        foreach ($labels as $i => $l) {
            foreach ($series as $name => $s) {
                $v = $s['values'][$i] ?? null;
                if (null === $v) {
                    continue;
                }
                $w = max(1, (int) round(100 * (float) $v / $top));
                $o .= '<tr><td style="padding:2px 8px 2px 0;white-space:nowrap;color:#52606d;width:1%">' . self::e($l) . ' · ' . self::e($name) . '</td>'
                    . '<td style="padding:2px 0"><table role="presentation" style="width:' . $w . '%;border-collapse:collapse"><tr><td style="background:' . $s['color'] . ';height:10px;font-size:1px;line-height:10px">&nbsp;</td></tr></table></td>'
                    . '<td style="padding:2px 0 2px 8px;white-space:nowrap;width:1%">' . self::fmt((float) $v) . $unit . '</td></tr>';
            }
        }
        return $o . '</table>';
    }
}
