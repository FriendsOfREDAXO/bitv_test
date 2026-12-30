<?php

/** BITV-Test: Medienpool prüfen (Alt-Text und Titel bei Bildern, Hinweise bei PDFs, manuelle Bewertung für PDF, Video, Audio, Dokumente). */
namespace FriendsOfRedaxo\BitvTest;

use Redaxo\Core\Config;
use Redaxo\Core\Core;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\ExtensionPoint\Extension;
use Redaxo\Core\Filesystem\Path;
use Redaxo\Core\Language\Language;
use Redaxo\Core\MediaPool\ExtensionPoint\MediaUpdated;
use Redaxo\Core\MediaPool\Media;
use Redaxo\Core\MediaPool\MediaHandler;
use Redaxo\Core\MediaPool\MediaPool;
use Redaxo\Core\MediaPool\MediaPoolCache;
use Redaxo\Core\MetaInfo\MetaEntity;
use Redaxo\Core\MetaInfo\MetaSchema;

use function array_column;
use function in_array;
use function is_bool;
use function Redaxo\Core\View\escape;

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

    /** @var list<string> Meta-Spalten, die nie ein Alt-Text sind */
    private const NO_ALT_COLUMNS = ['meta_focuspoint', 'meta_ki_status', 'meta_decorative'];

    /**
     * Alle Felder des Medienpools, die einen Alt-Text enthalten können (Meta-Spalten). Felder der Übersetzungstabelle stehen zuerst.
     *
     * @return array<string,'media'|'translation'> Spaltenname => Tabelle; 'translation' = je Sprache pflegbar
     */
    public static function altFields(): array
    {
        $out = [];
        foreach (['translation' => 'media_translation', 'media' => 'media'] as $type => $table) {
            foreach (Sql::showColumns(Core::TABLE_PREFIX . $table) as $column) {
                $name = (string) $column['name'];
                if (str_starts_with($name, 'meta_') && !in_array($name, self::NO_ALT_COLUMNS, true)) {
                    $out[$name] ??= $type;
                }
            }
        }
        return $out;
    }

    /**
     * Spalte des Medienpools, die den Alt-Text enthält. Hauptsprache: Einstellung media_alt_field, sonst meta_alt, sonst ein Feld mit
     * „alt“, sonst eines mit „desc“ im Namen. Weitere Sprachen: Einstellung media_alt_field_<clang>; leer (oder Feld nicht vorhanden) = wie das Hauptfeld.
     * Aus REDAXO 5 übernommene Einstellungen (med_…) gelten für die gleichnamige Meta-Spalte (meta_…).
     *
     * @param int|null $clang Sprache (Standard: BitvService::clang(), im Frontend die Frontend-Sprache)
     * @return string|null null, wenn die Website kein solches Metainfo-Feld hat
     */
    public static function altField(?int $clang = null): ?string
    {
        $cols = self::altFields();
        $c = $clang ?? BitvSettings::currentClang();
        if ($c !== BitvService::mainClang()) {
            $own = self::columnName((string) BitvSettings::getLang('media_alt_field', $c));
            if (isset($cols[$own])) {
                return $own;
            }
        }
        $set = self::columnName((string) BitvSettings::get('media_alt_field'));
        if (isset($cols[$set])) {
            return $set;
        }
        if (isset($cols['meta_alt'])) {
            return 'meta_alt';
        }
        foreach (['alt', 'desc'] as $needle) {
            foreach (array_keys($cols) as $column) {
                if (str_contains(strtolower($column), $needle)) {
                    return $column;
                }
            }
        }
        return null;
    }

    private static function columnName(string $setting): string
    {
        return (string) preg_replace('~^med_~', 'meta_', trim($setting));
    }

    /**
     * Daten aus Version 1.x einmalig übernehmen: „dekorativ“ stand als „|1|“ in med_decorative. Läuft, sobald die neue Spalte
     * meta_decorative angelegt ist; solange sie fehlt, versucht es der nächste Aufruf erneut.
     */
    public static function takeOverDecorative(): void
    {
        if (Config::get(BitvSettings::NS, 'decorative_taken_over', false)) {
            return;
        }
        $columns = array_column(Sql::showColumns(Core::TABLE_PREFIX . 'media'), 'name');
        if (!in_array('meta_decorative', $columns, true)) {
            return;
        }
        if (!in_array('med_decorative', $columns, true)) {
            return; // noch keine alten Daten da: beim nächsten migrate erneut prüfen
        }
        Sql::factory()->setQuery('UPDATE ' . Core::TABLE_PREFIX . "media SET meta_decorative = 1 WHERE med_decorative LIKE '%1%'");
        Config::set(BitvSettings::NS, 'decorative_taken_over', true);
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
        $perField = [];
        $out = [];
        $fields = self::altFields();
        foreach (Language::getAllIds() as $c) {
            $field = self::altField($c);
            // ein Feld je Sprache zählt je Sprache, ein sprachunabhängiges Feld nur einmal
            $k = null !== $field && 'translation' === $fields[$field] ? $field . '|' . $c : (string) $field;
            if (!isset($perField[$k])) {
                $cnt = ['field' => $field, 'total' => 0, 'missing' => 0, 'warning' => 0];
                foreach (self::rows($c) as $m) {
                    if ('image' !== self::kind($m['filename'])) {
                        continue;
                    }
                    ++$cnt['total'];
                    $i = self::altIssue($m['alt'], $m['filename'], $m['decorative'], null !== $field);
                    if ($i) {
                        ++$cnt['error' === $i[0] ? 'missing' : 'warning'];
                    }
                }
                $perField[$k] = $cnt;
            }
            $out[$c] = $perField[$k];
        }
        return $out;
    }

    /**
     * Alle Dateien des Medienpools mit Titel und Alt-Text der Sprache, zuletzt geänderte zuerst.
     *
     * @return list<array{id:int,filename:string,originalname:string,title:string,category_id:?int,alt:string,decorative:bool,width:int,height:int,filesize:int}>
     */
    public static function rows(int $clang): array
    {
        $field = self::altField($clang);
        $alt = "''";
        if (null !== $field) {
            $alt = ('translation' === self::altFields()[$field] ? 't.' : 'm.') . Sql::factory()->escapeIdentifier($field);
        }
        $decorative = Sql::showColumns(Core::TABLE_PREFIX . 'media');
        $decorative = in_array('meta_decorative', array_column($decorative, 'name'), true) ? 'm.meta_decorative' : '0';

        $out = [];
        $sql = 'SELECT m.id, m.filename, m.originalname, t.title, m.category_id, ' . $alt . ' AS alt, ' . $decorative . ' AS decorative, m.width, m.height, m.filesize
            FROM ' . Core::TABLE_PREFIX . 'media m
            LEFT JOIN ' . Core::TABLE_PREFIX . 'media_translation t ON t.media_id = m.id AND t.language_id = :l
            ORDER BY m.updatedate DESC, m.id DESC';
        foreach (Sql::factory()->getArray($sql, ['l' => $clang]) as $r) {
            $out[] = [
                'id' => (int) $r['id'],
                'filename' => (string) $r['filename'],
                'originalname' => (string) $r['originalname'],
                'title' => (string) $r['title'],
                'category_id' => null === $r['category_id'] ? null : (int) $r['category_id'],
                'alt' => (string) $r['alt'],
                'decorative' => (bool) $r['decorative'],
                'width' => (int) $r['width'],
                'height' => (int) $r['height'],
                'filesize' => (int) $r['filesize'],
            ];
        }
        return $out;
    }

    /** Darf der angemeldete Benutzer diese Datei bearbeiten (Rechte auf die Medienkategorie)? */
    public static function mayEdit(string $filename): bool
    {
        $user = Core::getUser();
        $media = Media::get($filename);
        if (!$user || !$media) {
            return false;
        }
        return $user->admin || (bool) $user->getComplexPerm('media')?->hasCategoryPerm($media->categoryId);
    }

    /**
     * Alt-Text speichern. Ist das Feld je Sprache pflegbar, nur für diese Sprache.
     * Ohne angemeldeten Benutzer (Konsole) wird nicht geprüft, sonst müssen die Medienrechte passen.
     *
     * @return bool true, wenn geändert
     */
    public static function saveAlt(string $filename, int $clang, string $alt): bool
    {
        $field = self::altField($clang);
        return null !== $field && self::saveMetaColumn($filename, $clang, $field, mb_substr(trim($alt), 0, 255));
    }

    /** Titel einer Datei in einer Sprache speichern. @return bool true, wenn geändert */
    public static function saveTitle(string $filename, int $clang, string $title): bool
    {
        $media = Media::get($filename, $clang);
        $title = mb_substr(trim($title), 0, 255);
        if (!$media || $media->title === $title || (Core::getUser() && !self::mayEdit($filename))) {
            return false;
        }
        MediaHandler::edit($filename, $clang, ['title' => $title]);
        return true;
    }

    /** Bild als dekorativ kennzeichnen (gilt für alle Sprachen). @return bool true, wenn geändert */
    public static function saveDecorative(string $filename, bool $decorative): bool
    {
        return self::saveMetaColumn($filename, Language::getStartId(), 'meta_decorative', $decorative);
    }

    private static function saveMetaColumn(string $filename, int $clang, string $column, string|bool $value): bool
    {
        $media = Media::get($filename, $clang);
        if (!$media || (Core::getUser() && !self::mayEdit($filename))) {
            return false;
        }
        $translated = 'translation' === (self::altFields()[$column] ?? 'media');
        $table = Core::TABLE_PREFIX . ($translated ? 'media_translation' : 'media');
        $where = $translated ? 'media_id = :id AND language_id = :l' : 'id = :id';
        $params = $translated ? ['id' => $media->id, 'l' => $clang] : ['id' => $media->id];
        $columnSql = Sql::factory()->escapeIdentifier($column);
        $old = Sql::factory()->getArray('SELECT ' . $columnSql . ' AS v FROM ' . $table . ' WHERE ' . $where, $params);
        if (!$old || (is_bool($value) ? (bool) $old[0]['v'] === $value : (string) $old[0]['v'] === $value)) {
            return false;
        }

        foreach (MetaSchema::getFields(MetaEntity::Media) as $metaField) {
            if ($metaField->column === $column) {
                MediaHandler::edit($filename, $clang, [], [$metaField->definition->key => $value]);
                return true;
            }
        }
        // Meta-Spalte ohne Schema (zum Beispiel aus REDAXO 5 übernommen)
        Sql::factory()->setQuery('UPDATE ' . $table . ' SET ' . $columnSql . ' = :v WHERE ' . $where, ['v' => is_bool($value) ? (int) $value : $value] + $params);
        self::touch($filename);
        return true;
    }

    /** @return array<string,array{status:?string,note:?string,checked_at:?string,checked_by:?string}> */
    public static function ratings(): array
    {
        $out = [];
        foreach (Sql::factory()->getArray('SELECT filename, status, note, checked_at, checked_by FROM ' . Core::TABLE_PREFIX . 'bitv_test_media') as $r) {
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
     * Wo wird die Datei verwendet? Artikel-Inhalte, Metadaten und alles, was AddOns über die Prüfung des Medienpools
     * (Extension Point MediaUsageCheck) melden.
     *
     * @return list<string> HTML-Fragmente mit Links
     */
    public static function usage(string $filename): array
    {
        $media = Media::get($filename);
        if (!$media) {
            return [];
        }
        $out = [];
        foreach (MediaPool::findUsages($media)->groups as $usages) {
            foreach ($usages as ['label' => $label, 'url' => $url]) {
                $out[] = null === $url ? escape($label) : '<a href="' . escape($url) . '">' . escape($label) . '</a>';
            }
        }
        return array_slice($out, 0, 30);
    }

    public static function save(string $filename, ?string $status, string $note): void
    {
        $sql = Sql::factory();
        $sql->setTable(Core::TABLE_PREFIX . 'bitv_test_media');
        $sql->setValue('filename', $filename);
        $sql->setValue('status', isset(self::STATUS[(string) $status]) ? $status : null);
        $sql->setValue('note', '' !== $note ? $note : null);
        $sql->setValue('checked_at', Sql::datetime());
        $sql->setValue('checked_by', Core::getUser()?->login);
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
        $path = Path::media($filename);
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
     * Nach einer direkten Änderung an einer Datei „Geändert am/von“ setzen, den Cache leeren und MediaUpdated melden.
     */
    public static function touch(string $filename): void
    {
        $clang = Language::getCurrentId();
        $previous = Media::get($filename, $clang);
        if (!$previous) {
            return;
        }
        Sql::factory()->setQuery('UPDATE ' . Core::TABLE_PREFIX . 'media SET updatedate = :d, updateuser = :u WHERE filename = :f', ['d' => Sql::datetime(), 'u' => (string) Core::getUser()?->login, 'f' => $filename]);
        MediaPoolCache::delete($filename);
        $media = Media::get($filename, $clang);
        if ($media) {
            Extension::dispatch(new MediaUpdated($media, $previous));
        }
    }
}
