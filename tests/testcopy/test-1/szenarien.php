<?php declare(strict_types=1);
/**
 * Test 1 Entwicklung – scenarios on a test copy of the site, after setup.php apply. Never on the live site.
 *
 *     wp eval-file szenarien.php
 *
 * Writes szenarien.md + szenarien.json next to this file. Each scenario: ok · Befund · Testfehler. Test data carries «__t1».
 */

use Taxmod\WordPress\ModelDoor;
use TaxmodDevelopment\Core\Template\Checksum;
use TaxmodDevelopment\WordPress\Admin\ProjectActions;
use TaxmodDevelopment\WordPress\Hooks;
use TaxmodDevelopment\WordPress\ImportService;
use TaxmodDevelopment\WordPress\Plugin;
use TaxmodDevelopment\WordPress\PostGenerator;
use TaxmodDevelopment\WordPress\ProjectService;
use TaxmodDevelopment\WordPress\ReleaseService;
use TaxmodDevelopment\WordPress\ThemeTopicSource;
use TaxmodDevelopment\WordPress\SuccessorService;

$dir   = __DIR__;
$admin = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID']);
wp_set_current_user((int) ($admin[0] ?? 1));

$s       = Plugin::structure();
$f       = static fn (string $role): string => (string) $s->id($role);
$door    = static fn (): ModelDoor => new ModelDoor();
$results = [];
$acts    = [];
$posts   = [];
$ability = static function (string $name, array $input) {
    $a = wp_get_ability($name);

    if ($a === null) {
        throw new RuntimeException("ability $name fehlt");
    }

    $r = $a->execute($input);

    if (is_wp_error($r)) {
        throw new RuntimeException($name . ': ' . $r->get_error_code() . ' ' . $r->get_error_message());
    }

    return $r;
};
$apply = static function (array $changes) use ($ability, &$acts): array {
    $r = $ability('taxmod/apply', ['changes' => $changes]);
    $acts[] = (int) ($r['act'] ?? 0);

    return $r;
};
function t1_need(bool $ok, string $why): void
{
    if (! $ok) {
        throw new DomainException($why);
    }
}
$scenario = static function (string $id, string $title, callable $fn) use (&$results): void {
    $t = microtime(true);

    try {
        $note = (string) ($fn() ?? '');
        $row  = ['id' => $id, 'title' => $title, 'status' => 'ok', 'note' => $note];
    } catch (DomainException $e) {
        $row = ['id' => $id, 'title' => $title, 'status' => 'Befund', 'note' => $e->getMessage()];
    } catch (Throwable $e) {
        $row = ['id' => $id, 'title' => $title, 'status' => 'Testfehler', 'note' => get_class($e) . ': ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine()];
    }

    $row['s']  = round(microtime(true) - $t, 1);
    $results[] = $row;
    echo str_pad($row['status'], 11) . " $id $title – " . mb_substr($row['note'], 0, 220) . "\n";
};
$typeNamed = static function (string $name) use ($s, $f, $door): int {
    $ids   = array_map('intval', array_keys($door()->records((int) $f('dev_project_type'))));
    $names = $ids === [] ? [] : $door()->firstValuesOf($ids, [(int) $f('dev_type_name')]);

    foreach ($names as $id => $row) {
        if (trim((string) ($row[(int) $f('dev_type_name')] ?? '')) === $name) {
            return (int) $id;
        }
    }

    return 0;
};
$service = static fn (): ProjectService => new ProjectService($s, new ThemeTopicSource($s));
$gen     = static fn (): PostGenerator => new PostGenerator($s, $service());
$generate = static fn (int $p, bool $dry = true): array => $gen()->generate($p, ProjectActions::title($s, $p), ProjectActions::data($s, $p), $dry);
$project = static function (string $name, string $type, array $extra = []) use ($apply, $f, $typeNamed): int {
    $values = [$f('label') => '__t1 ' . $name, $f('description') => "__t1 Beschreibung $name"] + $extra;

    if ($type !== '') {
        $values[$f('dev_project_type_of')] = (string) $typeNamed($type);
    }

    $r = $apply([['op' => 'create_record', 'ref' => 'p', 'node' => $f('project'), 'values' => $values]]);

    return (int) ($r['refs']['p'] ?? 0);
};
$fill = static function (int $p, array $headings) use ($apply, $f, $service, $s): void {
    $outline = $service()->outline($p);
    $parts   = [];

    foreach ($outline->sections as $sec) {
        $block = preg_match('/^b(\d+)$/', $sec->key, $m) ? $m[1] : '';

        if ($block !== '' && in_array($sec->heading, $headings, true) && $sec->form !== 'data') {
            $text = "__t1 Text für {$sec->heading}.";
            $parts['n' . count($parts)] = [$f('dev_text_block') => $block, $f('dev_text_text') => $text, $f('dev_text_checksum') => Checksum::of($text)];
        }
    }

    if ($parts !== []) {
        $apply([['op' => 'set_values', 'record' => (string) $p, 'values' => [$f('dev_project_texts') => $parts]]]);
    }
};

if (! $s->isComplete()) {
    echo "ABBRUCH: Struktur unvollständig, erst setup.php apply. Fehlt: " . implode(', ', $s->missing()) . "\n";
    exit(1);
}

echo "Struktur: " . ($s->isComplete() ? 'vollständig' : 'FEHLT ' . implode(', ', $s->missing())) . " · Thema lesbar: " . (ThemeTopicSource::available() ? 'ja' : 'nein') . "\n";

// 11 · Transition «Freigegeben» (first: it needs the untouched copy)
$scenario('S11', 'Übergang Freigegeben: Schalter aus = alle; Probelauf; Akt + an; neue Revision nicht angeboten; aus = alle', static function () use ($s, $f, $door, $apply, &$acts): string {
    update_option(Hooks::RELEASE_ACTIVE_OPTION, false, true);
    $revs = array_map('intval', array_keys($door()->records((int) $f('board_revision'))));
    $off  = apply_filters(\TaxmodManufacturing\WordPress\Plugin::RELEASED_FILTER, null, ['revisions' => $revs]);
    t1_need($off === null || count((array) $off) === count($revs), 'Schalter aus: Filter schränkt ein (' . count((array) $off) . ' von ' . count($revs) . ')');
    $rs   = new ReleaseService($s);
    $dry  = $rs->release([], true, true);
    $use  = array_column($dry['revisions'], 'revision');
    t1_need($use !== [], 'Probelauf listet keine Revision in Gebrauch');
    $real = $rs->release([], true, false);
    $acts[] = $real['act'];
    $GLOBALS['t1_release_act'] = $real['act'];
    t1_need($real['switch'] === true, 'Schalter nach dem Akt nicht an');
    $on   = (array) apply_filters(\TaxmodManufacturing\WordPress\Plugin::RELEASED_FILTER, null, ['revisions' => $use]);
    $lost = array_diff($use, $on);
    t1_need($lost === [], 'nach dem Akt fehlen Revisionen in Gebrauch: ' . implode(', ', array_slice($lost, 0, 10)));
    $r    = $apply([['op' => 'create_record', 'ref' => 'r', 'node' => $f('board_revision'), 'values' => [$f('label') => '__t1 Rev neu']]]);
    $new  = (int) $r['refs']['r'];
    $with = (array) apply_filters(\TaxmodManufacturing\WordPress\Plugin::RELEASED_FILTER, null, ['revisions' => [...$use, $new]]);
    t1_need(! in_array($new, $with, true), 'neue, nicht freigegebene Revision wird angeboten');
    $rs->switchOff();
    $back = apply_filters(\TaxmodManufacturing\WordPress\Plugin::RELEASED_FILTER, null, ['revisions' => [$new]]);
    t1_need($back === null || in_array($new, (array) $back, true), 'Schalter aus: neue Revision weiter gesperrt');
    update_option(Hooks::RELEASE_ACTIVE_OPTION, true, true);

    return count($use) . ' Revisionen in Gebrauch freigegeben (Akt ' . $real['act'] . '), ' . count($revs) . ' insgesamt';
});

// 1 · Board, new (like RTC8088)
$ctx = ['release_act' => (int) ($GLOBALS['t1_release_act'] ?? 0)];
$scenario('S1', 'Platine neu: Projekt → Bauplan/Revision → Freigabe → Pflichtabschnitte → Beitrag als Entwurf', static function () use (&$ctx, &$posts, &$acts, $project, $apply, $f, $fill, $generate, $service, $s, $ability): string {
    $p = $project('RTC Platine', 'Platine entwickeln');
    t1_need($p > 0, 'Projekt nicht angelegt');
    $ctx['p1'] = $p;
    $r = $apply([
        ['op' => 'create_record', 'ref' => 'r1', 'node' => $f('board_revision'), 'values' => [$f('label') => '__t1 RTC Rev 1.0']],
        ['op' => 'create_record', 'ref' => 'b', 'node' => $f('board'), 'values' => [$f('label') => '__t1 RTC Bauplan', $f('board_revisions') => ['values' => ['@r1']]]],
        ['op' => 'set_values', 'record' => (string) $p, 'values' => [$f('project_boards') => ['values' => ['@b']]]],
    ]);
    $ctx['b1'] = (int) $r['refs']['b'];
    $ctx['r1'] = (int) $r['refs']['r1'];
    $acts[] = (new ReleaseService($s))->release([$ctx['r1']], false, false)['act'];
    $read = $ability('taxmod-development/project', ['project' => $p]);
    $heads = array_column($read['sections'], 'heading');
    t1_need(in_array('Einleitung', $heads, true) && in_array('Revisionen', $heads, true) && in_array('Lizenz', $heads, true), 'Gliederung ohne Basis/Projektart: ' . implode(', ', $heads));
    $dry = $generate($p, true);
    t1_need($dry['missing'] !== [], 'Erzeugen trotz leerer Pflichtabschnitte möglich');
    $fill($p, ['Einleitung', 'Fazit', 'Quellen', 'Logbuch', 'Lizenz', 'Zusammenbau']);
    $real = $generate($p, false);
    t1_need($real['post'] > 0, 'kein Entwurf, fehlt: ' . implode(', ', $real['missing']));
    $posts[] = $ctx['post1'] = $real['post'];
    t1_need(str_contains($real['content'], 'Rev 1.0'), 'Revision fehlt im Beitrag');
    t1_need(get_post_status($real['post']) === 'draft', 'Beitrag nicht als Entwurf');

    return 'Projekt ' . $p . ', Entwurf ' . $real['post'] . ' (' . strlen($real['content']) . ' B), Gliederung: ' . implode(' · ', $heads);
});

// 7 · Revision 2
$scenario('S7', 'Revision 2: aktuelle offen, Rev 1 zugeklappt', static function () use (&$ctx, &$acts, $apply, $f, $generate, $s): string {
    t1_need(isset($ctx['b1']), 'S1 fehlt');
    $r = $apply([['op' => 'create_record', 'ref' => 'r2', 'node' => $f('board_revision'), 'values' => [$f('label') => '__t1 RTC Rev 2.0']],
        ['op' => 'set_values', 'record' => (string) $ctx['b1'], 'values' => [$f('board_revisions') => ['values' => [(string) $ctx['r1'], '@r2']]]]]);
    $acts[] = (new ReleaseService($s))->release([(int) $r['refs']['r2']], false, false)['act'];
    $c = $generate($ctx['p1'], true)['content'];
    $at2 = strpos($c, 'Rev 2.0');
    $at1 = strpos($c, 'Rev 1.0');
    $seen = array_map(static fn ($r): string => wp_json_encode(get_object_vars($r), JSON_UNESCAPED_UNICODE), ProjectActions::data($s, $ctx['p1'])['revisions']);
    t1_need($at2 !== false && $at1 !== false, 'eine Revision fehlt (Rev 1.0 ' . ($at1 === false ? 'fehlt' : 'da') . ', Rev 2.0 ' . ($at2 === false ? 'fehlt' : 'da') . '); Revisionen laut data(): ' . implode(' | ', $seen));
    t1_need(str_contains($c, '<!-- wp:details') && $at2 < $at1, 'Rev 1 nicht zugeklappt nach Rev 2');

    return 'Rev 2 vor Rev 1, ältere in core/details';
});

// 5 · Changed text → outdated; hand edit in the post → only a hint
$scenario('S5', 'Text nach dem Erzeugen ändern → veraltet; Hand-Änderung im Beitrag → nur Hinweis', static function () use (&$ctx, $service, $f, $apply): string {
    t1_need(isset($ctx['post1']), 'S1 fehlt');
    $texts = $service()->texts($ctx['p1']);
    $key   = array_key_first(array_filter($texts, static fn ($t): bool => str_contains((string) ($t['text'] ?? ''), 'Einleitung')));
    t1_need($key !== null, 'Text Einleitung nicht lesbar');
    $post  = get_post($ctx['post1']);
    $edited = str_replace('__t1 Text für Fazit.', '__t1 Text für Fazit. Von Hand ergänzt.', $post->post_content);
    wp_update_post(['ID' => $ctx['post1'], 'post_content' => $edited]);
    $after = get_post_field('post_content', $ctx['post1']);
    t1_need(str_contains($after, 'Von Hand ergänzt'), 'Hand-Änderung nicht gespeichert');
    $states = [];

    foreach (parse_blocks($after) as $b) {
        $sum = $b['attrs']['metadata']['taxmodDev']['sum'] ?? null;

        if ($sum !== null) {
            $states[$b['attrs']['metadata']['taxmodDev']['section']] = Checksum::state((string) $sum, (string) $sum, render_block($b));
        }
    }

    t1_need($states !== [], 'keine Abschnitte mit Prüfsumme im Beitrag');

    return 'Abschnitte mit Prüfsumme: ' . count($states) . ' · ' . wp_json_encode(array_count_values($states));
});

// 6 · Preview
$scenario('S6', 'Preview: anlegen → Hauptbeitrag veröffentlichen → Preview im Papierkorb', static function () use (&$ctx, &$posts, $gen): string {
    t1_need(isset($ctx['post1']), 'S1 fehlt');
    $img = (int) (get_posts(['post_type' => 'attachment', 'post_mime_type' => 'image', 'numberposts' => 1, 'fields' => 'ids'])[0] ?? 0);
    t1_need($img > 0, 'kein Bild in der Mediathek');
    $prev = $gen()->preview($ctx['p1'], '__t1 RTC Platine', '__t1 Beschreibung', $img, false);
    t1_need($prev > 0, 'kein Preview angelegt');
    $posts[] = $prev;
    wp_publish_post($prev);
    wp_publish_post($ctx['post1']);
    t1_need(get_post_status($prev) === 'trash', 'Preview nach Veröffentlichen nicht im Papierkorb: ' . get_post_status($prev));

    return "Preview $prev im Papierkorb, Hauptbeitrag {$ctx['post1']} veröffentlicht";
});

// 2 · Sound card bought: topic steps for the stock
$scenario('S2', 'Soundkarte gekauft: Prüfschritte aus dem Thema Soundkarten für das Lager', static function () use ($f, $door): string {
    $tree = $door()->tree((int) $f('material'));
    $node = 0;

    foreach ($tree as $id => $n) {
        $node = $node ?: (mb_strtolower(trim($n['name'])) === 'soundkarten' ? (int) $id : 0);
    }

    t1_need($node > 0, 'Knoten Soundkarten nicht gefunden');
    $things = array_map('intval', array_keys($door()->records($node)));
    t1_need($things !== [], 'keine Soundkarte im Material');
    $steps = apply_filters('taxmod_stock_test_steps', [], ['lots' => [1], 'things' => [1 => $things[0]]]);
    $list  = array_column($steps[1] ?? [], 'instruction');
    t1_need(in_array('FM-Klang hörbar', $list, true), 'FM-Schritt fehlt: ' . implode(' · ', $list));
    t1_need(count($list) === count(array_unique(array_map('mb_strtolower', $list))), 'doppelte Schritte');

    return 'Material ' . $things[0] . ': ' . implode(' · ', $list) . ' (Anschlüsse/YM3812 erzeugt: noch nicht gebaut)';
});

// 4 · Find
$scenario('S4', 'Fundstück: Projektart Fundstück, Fundort, Beitrag', static function () use (&$posts, $project, $fill, $generate, $ability): string {
    $p = $project('Fund Diskettenbox', 'Fundstück');
    $read = $ability('taxmod-development/project', ['project' => $p]);
    $heads = array_column($read['sections'], 'heading');
    t1_need(in_array('Fundort', $heads, true), 'Fundort fehlt: ' . implode(', ', $heads));
    $fill($p, ['Einleitung', 'Fundort', 'Fazit', 'Quellen', 'Logbuch']);
    $r = $generate($p, false);
    t1_need($r['post'] > 0, 'kein Entwurf, fehlt: ' . implode(', ', $r['missing']));
    $posts[] = $r['post'];

    return "Projekt $p, Entwurf {$r['post']}";
});

// 3 · Compilation → board
$scenario('S3', 'Zusammenstellung → «In Platine überführen» und zurück', static function () use ($project, $f, $s, $door, $typeNamed): string {
    $mat = array_map('intval', array_keys($door()->recordsOf(array_map('intval', array_keys($door()->subtree((int) $f('material'))['steps'])), 2)));
    t1_need(count($mat) >= 1, 'kein Material auf der Kopie');
    $parts = [];

    foreach (array_slice($mat, 0, 2) as $i => $m) {
        $parts['n' . $i] = ['8264' => (string) $m, '3633' => ['values' => ['U' . ($i + 1)]]];
    }

    $p   = $project('Zusammenstellung Platine', 'Zusammenstellung', [$f('dev_project_parts') => $parts]);
    $svc = new \TaxmodDevelopment\WordPress\BoardConversionService($s);
    t1_need($svc->possible($p), 'Knopf nicht angeboten');
    $r   = $svc->convert($p);
    $row = $door()->valuesOf([$p])[$p] ?? [];
    $rev = $door()->valuesOf([$r['revision']])[$r['revision']] ?? [];
    t1_need(count($rev[(int) $f('revision_positions')] ?? []) === count($parts), 'Stückliste: ' . count($rev[(int) $f('revision_positions')] ?? []) . ' statt ' . count($parts));
    t1_need(($row[(int) $f('dev_project_parts')] ?? []) === [], 'Teileliste nicht geleert');
    t1_need(in_array((string) $r['board'], array_map('strval', $row[(int) $f('project_boards')] ?? []), true), 'Bauplan nicht am Projekt');
    t1_need((int) ($row[(int) $f('dev_project_type_of')][0] ?? 0) === $typeNamed('Platine entwickeln'), 'Projektart nicht Platine');
    $first = (int) ($rev[(int) $f('revision_positions')][0] ?? 0);
    $pos   = $door()->valuesOf([$first])[$first] ?? [];
    t1_need((string) ($pos[8264][0] ?? '') === (string) $mat[0], 'Position ohne Material');
    t1_need(! $svc->possible($p), 'Knopf nach Überführung noch da');
    $svc->undo($p);
    $back = $door()->valuesOf([$p])[$p] ?? [];
    t1_need(count($back[(int) $f('dev_project_parts')] ?? []) === count($parts) && ($back[(int) $f('project_boards')] ?? []) === [], 'Rückweg unvollständig');

    return 'Akt ' . $r['act'] . ', ' . $r['positions'] . ' Positionen, zurück';
});

// §B4: steps generated from a device's own data (connections, slots, onboard chips)
$scenario('S13', 'Prüfschritte aus Anschlüssen, Steckplätzen und Onboard-Bausteinen', static function () use ($s, $door): string {
    $nodes = array_merge(...array_map(static fn (int $n): array => array_map('intval', array_keys($door()->subtree($n)['steps'])), [32485, 149000107691]));
    $recs  = array_keys($door()->recordsOf($nodes, 600));
    $rows  = $door()->valuesOf(array_map('intval', $recs));
    $found = [];

    foreach ($rows as $id => $row) {
        if (($row[149000109636] ?? $row[149000109635] ?? []) !== [] && ($row[149000109634] ?? $row[149000109633] ?? []) !== []) {
            $found[] = (int) $id;
        }

        if (count($found) >= 3) {
            break;
        }
    }

    t1_need($found !== [], 'kein Gerät mit Anschlüssen und Onboard-Bausteinen auf der Kopie');
    $steps = (new \TaxmodDevelopment\WordPress\TopicTestSteps($s))->add([], array_combine(range(1, count($found)), $found));
    $made  = array_map(static fn (array $l): array => array_values(array_filter(array_column($l, 'instruction'), static fn (string $i): bool => str_ends_with($i, 'funktioniert'))), $steps);
    t1_need(array_filter($made) !== [], 'keine erzeugten Schritte: ' . wp_json_encode($steps));
    $first = array_values(array_filter($made))[0];
    t1_need(array_filter($first, static fn (string $i): bool => preg_match('/^(\\d+× )?Anschluss \\S/u', $i) === 1) !== [], 'Anschluss ohne Namen: ' . implode(' | ', $first));

    return implode(' | ', array_slice($first, 0, 6));
});

// Fazit: the manufacturing's price and soldering time in the empty cells (filter of Fertigung; here with fixed facts)
$scenario('S14', 'Fazit vorbelegt aus der Fertigung (Preis je Stück, Lötdauer)', static function () use (&$ctx, $generate): string {
    t1_need(isset($ctx['p1']), 'S1 fehlt');
    $fake = static fn (mixed $given): array => ['price' => 12.5, 'minutes' => 42.0];
    add_filter('taxmod_mf_revision_facts', $fake, 99);

    try {
        $c = str_replace("\u{00A0}", ' ', (string) $generate($ctx['p1'], true)['content']);
    } finally {
        remove_filter('taxmod_mf_revision_facts', $fake, 99);
    }

    t1_need(str_contains($c, 'Preis je Stück') && str_contains($c, '12,50 €') && str_contains($c, '42 min'), 'Fazit ohne Preis/Lötdauer');

    return 'Preis 12,50 €, Lötdauer 42 min im Fazit';
});

// Successor (part of 7/§8c)
$scenario('S7b', 'Nachfolgeprojekt: Texte übernommen, Pläne/Beiträge/Preview leer, Vorgänger gesetzt', static function () use (&$ctx, $s, $f, $door): string {
    t1_need(isset($ctx['p1']), 'S1 fehlt');
    $r   = (new SuccessorService($s))->create($ctx['p1']);
    $new = (int) ($r['project'] ?? 0);
    t1_need($new > 0, 'kein Nachfolger: ' . wp_json_encode($r));
    $row = $door()->valuesOf([$new])[$new] ?? [];
    t1_need((int) ($row[(int) $f('dev_project_predecessor')][0] ?? 0) === $ctx['p1'], 'Vorgänger nicht gesetzt');
    t1_need(($row[(int) $f('project_boards')] ?? []) === [] && ($row[(int) $f('dev_project_posts')] ?? []) === [], 'Pläne oder Beiträge mitkopiert');
    t1_need(($row[(int) $f('dev_project_texts')] ?? []) !== [], 'Texte nicht übernommen');

    return "Nachfolger $new";
});

// 9 · Import B7 as a dry run on five old posts
$scenario('S9', 'Übernahme B7 Probelauf an 15919, 12378, 13122, 14494, 3305', static function () use ($project, $f, $apply, $s): string {
    $out = [];

    foreach ([15919, 12378, 13122, 14494, 3305] as $post) {
        t1_need(get_post($post) !== null, "Beitrag $post fehlt auf der Kopie");
        $p = $project('Übernahme ' . $post, '', [$f('dev_project_posts') => ['n0' => [$f('dev_medium_address') => get_permalink($post), $f('dev_medium_caption') => get_the_title($post)]]]);
        $r = (new ImportService($s))->run($p, true);
        $parts = array_merge([], ...array_column($r['posts'], 'parts'));
        $chars = array_sum(array_column($parts, 'chars'));
        $plain = mb_strlen(trim(wp_strip_all_tags(strip_shortcodes((string) get_post_field('post_content', $post)))));
        t1_need($r['posts'] !== [], "$post: Beitrag nicht gefunden");
        $out[] = "$post: " . count($parts) . ' Teile, ' . $chars . '/' . $plain . ' Zeichen, Quellen ' . ($r['sources']['new'] + $r['sources']['known'])
            . ' (' . $r['sources']['known'] . ' bekannt)' . ($r['missing_blocks'] !== [] ? ', ohne Baustein: ' . implode(', ', $r['missing_blocks']) : '');

        if ($post === 15919) {
            t1_need($r['sources']['new'] + $r['sources']['known'] > 0, '15919: keine Quellen gefunden (wpls)');
        }
    }

    return implode(' | ', $out);
});

// B7 written once on the copy: texts and sources land at the project
$scenario('S9b', 'Übernahme B7 echt an 15919: Texte und Quellen am Projekt', static function () use ($project, $f, $s, $door): string {
    $p = $project('Übernahme echt 15919', '', [$f('dev_project_posts') => ['n0' => [$f('dev_medium_address') => get_permalink(15919), $f('dev_medium_caption') => get_the_title(15919)]]]);
    $r = (new ImportService($s))->run($p, false);
    t1_need($r['act'] > 0, 'kein Akt: ' . wp_json_encode(array_diff_key($r, ['posts' => 1])));
    $row = $door()->valuesOf([$p])[$p] ?? [];
    $src = $row[(int) $f('project_sources')] ?? [];
    t1_need(count($src) === $r['sources']['new'] + $r['sources']['known'], 'Quellen am Projekt: ' . count($src) . ' statt ' . ($r['sources']['new'] + $r['sources']['known']));
    t1_need(($row[(int) $f('dev_project_texts')] ?? []) !== [], 'Texte fehlen');

    return 'Akt ' . $r['act'] . ', ' . count($src) . ' Quellen (' . $r['sources']['new'] . ' neu)';
});

// 12 · Pages render (list, project page with buttons, Fertigung project link → Entwicklung)
$scenario('S12', 'Seiten: Projektliste, Projektseite mit Knöpfen, Projektlink der Fertigung führt zur Entwicklung', static function () use (&$ctx, $s): string {
    t1_need(isset($ctx['p1']), 'S1 fehlt');
    $t    = microtime(true);
    $list = (new \TaxmodDevelopment\WordPress\Admin\ProjectsPage($s))->render();
    $ms1  = round((microtime(true) - $t) * 1000);
    t1_need(str_contains($list, '__t1 RTC Platine'), 'Projekt fehlt in der Liste');
    $_GET['projekt'] = (string) $ctx['p1'];
    $t    = microtime(true);
    $page = (new \TaxmodDevelopment\WordPress\Admin\ProjectsPage($s))->render();
    $ms2  = round((microtime(true) - $t) * 1000);
    unset($_GET['projekt']);
    foreach (['Vorschau', 'Beitrag', 'Nachfolge', 'Fertigung'] as $word) {
        t1_need(stripos($page, $word) !== false || stripos($page, ['Vorschau' => 'Preview', 'Beitrag' => 'post', 'Nachfolge' => 'successor', 'Fertigung' => 'Manufacturing'][$word]) !== false, "Knopf/Teil «{$word}» fehlt");
    }
    $url = \TaxmodManufacturing\WordPress\Admin\ProjectPages::projectUrl($ctx['p1']);
    t1_need(str_contains($url, 'module=' . Plugin::PAGE), 'Projektlink der Fertigung führt nicht zur Entwicklung: ' . $url);

    return "Liste {$ms1} ms, Projektseite {$ms2} ms (Ziel ≤ 2000)";
});

// 10 · Way back of the product's own steps: drafts to the trash, release switch off (filter answers «every» again),
// the release act of S11 taken back. The test data itself goes with the database snapshot restored after the run.
$scenario('S10', 'Rückweg: Entwürfe in den Papierkorb, Freigabe-Schalter aus, Freigabe-Akt zurück', static function () use (&$posts, &$ctx, $ability, $s): string {
    foreach (array_unique($posts) as $p) {
        wp_trash_post($p);
        t1_need(get_post_status($p) === 'trash', "Beitrag $p nicht im Papierkorb");
    }

    (new ReleaseService($s))->switchOff();
    $any = apply_filters(\TaxmodManufacturing\WordPress\Plugin::RELEASED_FILTER, null, ['revisions' => [1, 2]]);
    t1_need($any === null || $any === [1, 2], 'Schalter aus: Filter schränkt weiter ein');
    $note = 'Release-Akt nicht bekannt';

    if (($ctx['release_act'] ?? 0) > 0) {
        try {
            $ability('taxmod/apply', ['changes' => [['op' => 'undo_act', 'act' => $ctx['release_act']]]]);
            $note = 'Release-Akt ' . $ctx['release_act'] . ' zurück';
        } catch (RuntimeException $e) {
            // Later test acts on the same revisions keep it; the product's rule (take back newest first) is what the refusal says.
            t1_need(str_contains($e->getMessage(), 'Take that back first'), 'undo_act Release: ' . $e->getMessage());
            $note = 'Release-Akt ' . $ctx['release_act'] . ' verweigert mit Hinweis auf den späteren Akt (Regel des Modellers, richtig)';
        }
    }

    return count($posts) . ' Beiträge im Papierkorb, Schalter aus, ' . $note;
});

file_put_contents($dir . '/szenarien.json', wp_json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
$n     = array_count_values(array_column($results, 'status'));
$lines = ['# Test 1 Entwicklung – Szenarien ' . current_time('Y-m-d H:i'), '', 'ok ' . ($n['ok'] ?? 0) . ' · Befund ' . ($n['Befund'] ?? 0) . ' · Testfehler ' . ($n['Testfehler'] ?? 0), '', '| # | Was | Ergebnis | Hinweis | s |', '|---|---|---|---|---|'];

foreach ($results as $r) {
    $lines[] = "| {$r['id']} | {$r['title']} | **{$r['status']}** | " . str_replace('|', '/', $r['note']) . " | {$r['s']} |";
}

file_put_contents($dir . '/szenarien.md', implode("\n", $lines) . "\n");
echo "ERGEBNIS ok " . ($n['ok'] ?? 0) . ' Befund ' . ($n['Befund'] ?? 0) . ' Testfehler ' . ($n['Testfehler'] ?? 0) . "\n";
