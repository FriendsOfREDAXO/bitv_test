<?php

namespace FriendsOfRedaxo\BitvTest\Meta;

use Redaxo\Core\Form\Field\Checkbox;
use Redaxo\Core\MetaInfo\AsMetaSchema;
use Redaxo\Core\MetaInfo\MetaEntity;
use Redaxo\Core\MetaInfo\MetaSchema;
use Redaxo\Core\Translation\Translatable;

/** Medienpool: Bild ist dekorativ und braucht keinen Alt-Text. Spalte `meta_decorative` in `rex_media`, angelegt von `console migrate`. */
#[AsMetaSchema(MetaEntity::Media)]
final class DecorativeMeta extends MetaSchema
{
    #[Checkbox(new Translatable('bitv_test_media_decorative'))]
    public bool $decorative = false;
}
