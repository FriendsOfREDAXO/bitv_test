<?php

/** BITV-Test: Medienpool prüfen (Alt-Text und Titel bei Bildern, Hinweise bei PDFs, manuelle Bewertung für PDF, Video, Audio, Dokumente). */
namespace FriendsOfRedaxo\BitvTest;

use rex;
use rex_article;
use rex_extension;
use rex_extension_point;
use rex_path;
use rex_sql;

final class BitvMedia
{
    public const STATUS = ['ok' => 'barrierefrei', 'partial' => 'teilweise', 'no' => 'nicht barrierefrei'];

    /** @return 'image'|'pdf'|'av'|'doc'|'other' */
    public static function kind(string $filename): string
    {
        return match (strtolower(pathinfo($filename, PATHINFO_EXTENSION))) {
            'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'avif' => 'image',
            'pdf' => 'pdf',
            'mp4', 'webm', 'mov', 'mp3', 'wav', 'ogg', 'm4a' => 'av',
            'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp' => 'doc',
            default => 'other',
        };
    }

    /**
     * Spalte des Medienpools, die den Alt-Text enthält. Hauptsprache: Einstellung media_alt_field, sonst med_description, sonst ein Feld mit
     * „alt“, sonst eines mit „desc“ im Namen. Weitere Sprachen: Einstellung media_alt_field_<clang>; leer (oder Feld nicht vorhanden) = wie das Hauptfeld.
     * @param int|null $clang Sprache (Standard: BitvService::clang(), im Frontend die Frontend-Sprache)
     * @return string|null null, wenn die Website kein solches Metainfo-Feld hat
     */
    public static function altField(?int $clang = null): ?string
    {
        $cols = array_column(rex_sql::factory()->getArray('SHOW COLUMNS FROM ' . rex::getTable('media')), 'Field');
        $c = $clang ?? BitvSettings::currentClang();
        if ($c !== BitvService::mainClang()) {
            $own = trim((string) BitvSettings::getLang('media_alt_field', $c));
            if ('' !== $own && in_array($own, $cols, true)) {
                return $own;
            }
        }
        $set = trim((string) BitvSettings::get('media_alt_field'));
        if ('' !== $set && in_array($set, $cols, true)) {
            return $set;
        }
        if (in_array('med_description', $cols, true)) {
            return 'med_description';
        }
        foreach (['alt', 'desc'] as $needle) {
            foreach ($cols as $c2) {
                if (str_starts_with((string) $c2, 'med_') && str_contains(strtolower((string) $c2), $needle)) {
                    return (string) $c2;
                }
            }
        }
        return null;
    }

    /** Befund zu einem Alt-Text (Bild): [Schwere 'error'|'warning', Hinweistext] oder null, wenn in Ordnung. @return array{0:string,1:string}|null */
    public static function altIssue(string $alt, string $filename, bool $decorative, bool $hasField): ?array
    {
        $alt = trim($alt);
        if ($decorative) {
            return null; // dekorativ: kein Alt-Text nötig
        }
        if ('' === $alt) {
            return ['error', $hasField ? 'Alt-Text fehlt (oder als dekorativ kennzeichnen).' : 'Alt-Text fehlt. Es gibt kein Alt-Feld im Medienpool, bitte in den Einstellungen wählen.'];
        }
        if (preg_match('~\.(jpe?g|png|gif|webp|svg)$~i', $alt) || strtolower($alt) === strtolower(pathinfo($filename, PATHINFO_FILENAME))) {
            return ['warning', 'Der Alt-Text ist ein Dateiname.'];
        }
        if (mb_strlen($alt) > 150) {
            return ['warning', 'Der Alt-Text ist mit ' . mb_strlen($alt) . ' Zeichen sehr lang (Richtwert: bis 150).'];
        }
        return null;
    }

    /**
     * Alt-Text-Befunde der Bilder je Sprache (ohne dekorative Bilder). Sprachen mit gleichem Alt-Feld teilen sich das Ergebnis.
     * @return array<int,array{field:?string,total:int,missing:int,warning:int}> clang_id => Zähler
     */
    public static function missingAltByLang(): array
    {
        $hasDeco = (bool) rex_sql::factory()->getArray('SHOW COLUMNS FROM ' . rex::getTable('media') . " LIKE 'med_decorative'");
        $perField = [];
        $out = [];
        foreach (\rex_clang::getAllIds() as $c) {
            $field = self::altField((int) $c);
            $k = (string) $field;
            if (!isset($perField[$k])) {
                $cnt = ['field' => $field, 'total' => 0, 'missing' => 0, 'warning' => 0];
                $sql = 'SELECT filename, ' . (null !== $field ? '`' . $field . '`' : "''") . ' AS alt, ' . ($hasDeco ? 'med_decorative' : "''") . ' AS deco FROM ' . rex::getTable('media');
                foreach (rex_sql::factory()->getArray($sql) as $m) {
                    if ('image' !== self::kind((string) $m['filename'])) {
                        continue;
                    }
                    ++$cnt['total'];
                    $i = self::altIssue((string) $m['alt'], (string) $m['filename'], str_contains((string) $m['deco'], '1'), null !== $field);
                    if ($i) {
                        ++$cnt['error' === $i[0] ? 'missing' : 'warning'];
                    }
                }
                $perField[$k] = $cnt;
            }
            $out[(int) $c] = $perField[$k];
        }
        return $out;
    }

    /** @return array<string,array{status:?string,note:?string,checked_at:?string,checked_by:?string}> */
    public static function ratings(): array
    {
        $out = [];
        foreach (rex_sql::factory()->getArray('SELECT filename, status, note, checked_at, checked_by FROM ' . rex::getTable('bitv_test_media')) as $r) {
            $out[$r['filename']] = $r;
        }
        return $out;
    }

    /** Bewertung des PDFs, auf das eine Adresse zeigt (Dateiname aus dem Pfad), oder null. */
    public static function statusForUrl(string $href): ?string
    {
        return self::forUrl($href)['status'] ?? null;
    }

    public static function noteForUrl(string $href): string
    {
        return (string) (self::forUrl($href)['note'] ?? '');
    }

    /** @return array<string,mixed>|null */
    private static function forUrl(string $href): ?array
    {
        static $all = null;
        $all ??= self::ratings();
        return $all[rawurldecode(basename((string) parse_url($href, PHP_URL_PATH)))] ?? null;
    }

    /**
     * Wo wird die Datei verwendet? Artikel-Inhalte (auch GridBuilder-JSON) direkt, dazu alle weiteren Stellen, die AddOns
     * über den Extension Point MEDIA_IS_IN_USE melden (YForm-Tabellen, Metadaten).
     *
     * @return list<string> HTML-Fragmente mit Links
     */
    public static function usage(string $filename): array
    {
        static $cols = null;
        if (null === $cols) {
            $cols = [];
            foreach (rex_sql::showColumns(rex::getTable('article_slice')) as $c) {
                if (preg_match('~^(value|media|medialist)\d+$~', $c['name'])) {
                    $cols[] = $c['name'];
                }
            }
        }
        $out = [];
        $where = implode(' OR ', array_map(static fn (string $c): string => '`' . $c . '` LIKE :f', $cols));
        $like = '%' . addcslashes($filename, '%_\\') . '%';
        foreach (rex_sql::factory()->getArray('SELECT DISTINCT article_id, clang_id FROM ' . rex::getTable('article_slice') . ' WHERE ' . $where . ' LIMIT 30', ['f' => $like]) as $r) {
            $a = rex_article::get((int) $r['article_id'], (int) $r['clang_id']);
            if ($a) {
                $out[] = '<a href="' . rex_escape(BitvTools::editUrl($a->getId(), $a->getClangId())) . '">' . rex_escape($a->getName()) . '</a>';
            }
        }
        $ep = rex_extension::registerPoint(new rex_extension_point('MEDIA_IS_IN_USE', [], ['filename' => $filename]));
        foreach (is_array($ep) ? $ep : [] as $h) {
            $out[] = (string) $h;
        }
        return $out;
    }

    public static function save(string $filename, ?string $status, string $note): void
    {
        $sql = rex_sql::factory();
        $sql->setTable(rex::getTable('bitv_test_media'));
        $sql->setValue('filename', $filename);
        $sql->setValue('status', isset(self::STATUS[(string) $status]) ? $status : null);
        $sql->setValue('note', '' !== $note ? $note : null);
        $sql->setValue('checked_at', rex_sql::datetime());
        $sql->setValue('checked_by', rex::getUser()?->getLogin());
        $sql->insertOrUpdate();
    }

    /**
     * Hinweise zu einem PDF aus der Datei selbst. Nur Anzeichen: Viele PDFs legen diese Angaben in komprimierten
     * Bereichen ab, dann ist „nicht erkennbar“ keine Aussage über das Dokument.
     *
     * @return array{title:bool,lang:bool,tagged:bool,structure:bool}|null
     */
    public static function pdfHints(string $filename): ?array
    {
        $path = rex_path::media($filename);
        if (!is_file($path) || filesize($path) > 20 * 1024 * 1024) {
            return null;
        }
        $raw = (string) file_get_contents($path);
        return [
            'title' => (bool) preg_match('~/Title\s*[(<]~', $raw) || str_contains($raw, '<dc:title>'),
            'lang' => (bool) preg_match('~/Lang\s*[(<]~', $raw),
            'tagged' => (bool) preg_match('~/Marked\s+true~', $raw),
            'structure' => str_contains($raw, '/StructTreeRoot'),
        ];
    }

    /**
     * Nach einer Änderung an einer Datei den Cache leeren und MEDIA_UPDATED melden (mit allen Feldern, die andere AddOns wie search_it erwarten, zum Beispiel „id“).
     */
    public static function touch(string $filename): void
    {
        \rex_sql::factory()->setQuery('UPDATE ' . \rex::getTable('media') . ' SET updatedate = :d, updateuser = :u WHERE filename = :f', ['d' => \rex_sql::datetime(), 'u' => (string) \rex::getUser()?->getLogin(), 'f' => $filename]); // „Geändert am/von“ im Medienpool
        $row = \rex_sql::factory()->getArray('SELECT * FROM ' . \rex::getTable('media') . ' WHERE filename = :f', ['f' => $filename])[0] ?? null;
        \rex_media_cache::delete($filename);
        if ($row) {
            $row['id'] = (int) $row['id'];
            \rex_extension::registerPoint(new \rex_extension_point('MEDIA_UPDATED', '', $row));
        }
    }
}
