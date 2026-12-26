<?php declare(strict_types=1);
/**
 * The module boots beside the modeller: its roles are declared, the release filter answers «every» while its switch is off,
 * and the generated markup is blocks WordPress reads back with the section's checksum intact (§7 of the concept).
 *
 *     php scripts/dev/boot-check.php [path/to/wordpress]
 *
 * Needs the Taxonomy Modeller and this module active. Writes nothing.
 */

$wordpress = $argv[1] ?? (getenv('WP_ROOT') ?: '/home/user/wordpress');

define('WP_USE_THEMES', false);

require rtrim($wordpress, '/') . '/wp-load.php';

use TaxmodDevelopment\Core\Structure;
use TaxmodDevelopment\Core\Template\Checksum;
use TaxmodDevelopment\Core\Template\Outline;
use TaxmodDevelopment\Core\Template\Renderer;
use TaxmodDevelopment\Core\Template\Revision;
use TaxmodDevelopment\Core\Template\Section;
use TaxmodDevelopment\WordPress\Hooks;

$bad    = 0;
$pruefe = static function (bool $ok, string $what) use (&$bad): void {
    echo ($ok ? '  OK   ' : '  FAIL ') . $what . "\n";
    $bad += $ok ? 0 : 1;
};

if (! class_exists(Hooks::class)) {
    echo "boot-check: FAIL, Taxmod Development is not active\n";
    exit(1);
}

$declared = array_filter((array) apply_filters('taxmod_roles', []), static fn ($r): bool => is_array($r) && ($r['module'] ?? '') === 'development');
$pruefe(count($declared) === count(Structure::NODES) + count(Structure::FIELDS) + count(Structure::FORMS) + count(Structure::SOURCES), 'every role of the module is declared to the modeller');

$switch = get_option(Hooks::RELEASE_ACTIVE_OPTION, null);
delete_option(Hooks::RELEASE_ACTIVE_OPTION);
$pruefe(apply_filters(Hooks::RELEASED_FILTER, null, ['revisions' => [1, 2]]) === null, 'release switch off: the filter answers «every revision»');
$pruefe(apply_filters(Hooks::RELEASED_FILTER, [7], ['revisions' => [1, 2]]) === [7], 'an answer given before is kept');

if ($switch !== null) {
    update_option(Hooks::RELEASE_ACTIVE_OPTION, $switch, false);
}

$outline = Outline::compose([[new Section('intro', 'Einleitung', required: true), new Section('conclusion', 'Fazit', form: 'table'), new Section('revisions', 'Revisionen', form: 'data')]]);
$markup  = (new Renderer())->render($outline, ['intro' => "Text mit <Zeichen> & -- Strichen", 'conclusion' => "Wert | Ergebnis\nPreis | 3 €"], ['revision:2' => '<!-- wp:paragraph --><p>R2</p><!-- /wp:paragraph -->'], [new Revision(2, 'Rev 2', true), new Revision(1, 'Rev 1', true, 'erste')]);
$blocks  = array_values(array_filter(parse_blocks($markup), static fn (array $b): bool => $b['blockName'] !== null));

$pruefe(count($blocks) === 3 && $blocks[0]['blockName'] === 'core/group', 'three sections read back as groups');
$pruefe(($blocks[0]['attrs']['metadata']['taxmodDev']['sum'] ?? '') === Checksum::of('Text mit <Zeichen> & -- Strichen'), 'the checksum survives parse_blocks, «--» included');
$pruefe(str_contains(serialize_blocks($blocks), '<!-- wp:details'), 'the older revision is a core/details block');
$pruefe(trim(render_block($blocks[1])) !== '' && str_contains(render_block($blocks[1]), '<td>3 €</td>'), 'the table renders');

echo $bad === 0 ? "boot-check: OK\n" : "boot-check: FAIL ($bad)\n";
exit($bad === 0 ? 0 : 1);
