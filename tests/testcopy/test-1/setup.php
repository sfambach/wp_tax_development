<?php declare(strict_types=1);
/**
 * Test 1 Entwicklung – setup on a test copy of the site. Never on the live site.
 *
 *     wp eval-file setup.php [apply]          (without «apply» everything is a dry run)
 *
 * 1. Act B1 (D-1838) from akt-b1.json; every new node and field carries a ref named after its role.
 * 2. The refs become roles in the modeller's role table (ModelDoor::adoptRoles), together with roles-live.json.
 * 3. Data job «Gliederung» (datenjob-gliederung.md): building blocks, project types, and one «Themen» record each for the base
 *    (Material) and the topic parts.
 * Writes setup-result.json next to this file (act ids for the way back: undo_act data job first, then B1).
 */

use Taxmod\WordPress\ModelDoor;

$apply = in_array('apply', $args ?? [], true);
$dir   = __DIR__;
$out   = ['apply' => $apply, 'steps' => []];
$admin = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID']);
wp_set_current_user((int) ($admin[0] ?? 1));

$run = static function (array $changes, bool $dry) {
    $answer = wp_get_ability('taxmod/apply')->execute(['changes' => $changes, 'dry_run' => $dry]);

    return is_wp_error($answer) ? ['error' => $answer->get_error_code() . ': ' . $answer->get_error_message()] : $answer;
};
$done = static function (string $what, mixed $answer) use (&$out): void {
    $out['steps'][] = ['what' => $what, 'answer' => $answer];
    echo str_pad($what, 34) . ' ' . (isset($answer['error']) ? 'FEHLER ' . $answer['error'] : 'ok' . (isset($answer['act']) ? ' act ' . $answer['act'] : '') . (isset($answer['fits']) ? ' fits ' . var_export($answer['fits'], true) : '')) . "\n";
};

// 0 · A copy taken after D-1838 went live (26.12.2026) already holds act B1 and the data job: then only the live roles are offered.
$live = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/roles-live.json'), true);
$have = (new ModelDoor())->pathsOf([(int) ($live['nodes']['dev_topic'] ?? 0)]);

if ($have !== []) {
    $done('B1 schon da (Stand live)', ['conflicts' => ModelDoor::adoptRoles($live)]);
    file_put_contents($dir . '/setup-result.json', wp_json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    exit(0);
}

// A copy taken before D-1838 went live, on which the plugin already offered roles-live.json (any admin page does): its dev_* roles
// name ids the copy does not have yet. Only on a test copy: take those back, so act B1 below sets them from its own refs.
$stored = (array) get_option('taxmod_roles', []);
$taken  = 0;

foreach (['nodes', 'fields', 'values'] as $group) {
    foreach ((array) ($live[$group] ?? []) as $key => $id) {
        if (str_starts_with((string) $key, 'dev_') && (int) ($stored[$group][$key] ?? 0) === (int) $id) {
            unset($stored[$group][$key]);
            $taken++;
        }
    }
}

if ($taken > 0) {
    update_option('taxmod_roles', $stored, true);
    $done('Live-Rollen der Kopie zurückgenommen', ['taken' => $taken]);
}

// 1 · Act B1
$b1 = json_decode((string) file_get_contents($dir . '/akt-b1.json'), true);
$probe = $run($b1['changes'], true);
$done('B1 Probelauf', $probe);

if (! $apply || isset($probe['error']) || ($probe['fits'] ?? true) === false) {
    file_put_contents($dir . '/setup-result.json', wp_json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    exit($apply ? 1 : 0);
}

$act = $run($b1['changes'], false);
$done('B1 echt', $act);

if (isset($act['error'])) {
    exit(1);
}

// 2 · Roles
$refs  = $act['refs'] ?? [];
$nodes = ['pa' => 'dev_project_type', 'as' => 'dev_workflow_step', 'th' => 'dev_topic', 'bs' => 'dev_building_block', 'at' => 'dev_section_text'];
$vals  = ['dq0' => 'dev_source_hand', 'dq1' => 'dev_source_project', 'dq2' => 'dev_source_revision', 'dq3' => 'dev_source_device', 'dq4' => 'dev_source_manufacturing'];
$roles = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/roles-live.json'), true);

foreach ($refs as $ref => $id) {
    if (isset($nodes[$ref])) {
        $roles['nodes'][$nodes[$ref]] = (int) $id;
    } elseif (isset($vals[$ref])) {
        $roles['values'][$vals[$ref]] = (int) $id;
    } elseif (str_starts_with((string) $ref, 'dev_')) {
        $roles['fields'][$ref] = (int) $id;
    }
}

$conflicts = ModelDoor::adoptRoles($roles);
$out['roles'] = $roles;
$done('Rollen übernommen', ['conflicts' => $conflicts]);
file_put_contents($dir . '/roles-after-b1.json', wp_json_encode($roles, JSON_PRETTY_PRINT));
$s = \TaxmodDevelopment\WordPress\Plugin::structure();
$done('Struktur vollständig', $s->isComplete() ? [] : ['error' => 'fehlt: ' . implode(', ', $s->missing())]);

// 3 · Data job «Gliederung»
$f    = static fn (string $role): string => (string) $s->id($role);
$form = ['Freitext' => 'dev_form_text', 'Galerie' => 'dev_form_gallery', 'Modelldaten' => 'dev_form_data', 'Tabelle' => 'dev_form_table', 'Verwandte' => 'dev_form_related', 'Quellen' => 'dev_form_sources', 'Logbuch' => 'dev_form_log', 'Liste' => 'dev_form_list'];
$src  = ['Hand' => 'dev_source_hand', 'Projekt' => 'dev_source_project', 'Revision' => 'dev_source_revision', 'Gerät' => 'dev_source_device', 'Fertigung' => 'dev_source_manufacturing'];
$blocks = [
    ['Einleitung', 'Freitext', 'Hand'], ['Ansichten', 'Galerie', 'Hand'], ['Fakten', 'Modelldaten', 'Projekt'], ['Probleme', 'Freitext', 'Hand'],
    ['Sonstiges', 'Freitext', 'Hand'], ['Sonstiges (übernommen)', 'Freitext', 'Hand'], ['Fazit', 'Tabelle', 'Hand'], ['Verwandte Beiträge', 'Verwandte', 'Hand'],
    ['Quellen', 'Quellen', 'Hand'], ['Logbuch', 'Logbuch', 'Hand'], ['Link zum Projekt', 'Quellen', 'Projekt'], ['Revisionen', 'Modelldaten', 'Revision'],
    ['Pinbelegung', 'Modelldaten', 'Revision'], ['Bauteile', 'Modelldaten', 'Revision'], ['Zusammenbau', 'Liste', 'Hand'], ['Inbetriebnahme', 'Freitext', 'Hand'],
    ['Firmware', 'Modelldaten', 'Revision'], ['Slotblech', 'Freitext', 'Hand'], ['Lizenz', 'Liste', 'Hand'], ['Prüfung/Testbericht', 'Modelldaten', 'Gerät'],
    ['Benchmark', 'Tabelle', 'Hand'], ['Reparaturen', 'Freitext', 'Hand'], ['Benötigte Teile', 'Modelldaten', 'Projekt'], ['Schaltung/Verdrahtung', 'Freitext', 'Hand'],
    ['Programmierung', 'Freitext', 'Hand'], ['Benötigt', 'Liste', 'Hand'], ['Installation', 'Liste', 'Hand'], ['Benutzung', 'Freitext', 'Hand'],
    ['Handbuch', 'Quellen', 'Hand'], ['Treiber', 'Tabelle', 'Hand'], ['Anlaufstellen Treiber', 'Quellen', 'Hand'], ['Bios', 'Freitext', 'Hand'],
    ['Wartung', 'Freitext', 'Hand'], ['Optimierung', 'Freitext', 'Hand'], ['Konfiguration', 'Freitext', 'Hand'], ['Anwendungsbereiche', 'Liste', 'Hand'],
    ['Schaltzeichen/Zustandstabelle', 'Tabelle', 'Hand'], ['Fundort', 'Freitext', 'Hand'],
];
$ch   = [];
$key  = static fn (string $name): string => 'b' . substr(md5($name), 0, 10);
$kind = [];

foreach ($blocks as [$name, $fm, $from]) {
    $kind[$name] = $fm;
    $ch[] = ['op' => 'create_record', 'ref' => $key($name), 'node' => $f('dev_building_block'), 'values' => [
        $f('dev_block_name') => $name, $f('dev_block_form') => $f($form[$fm]), $f('dev_block_source') => $f($src[$from]),
    ]];
}

$section = static fn (string $name, int $pos, bool $required = false): array => [
    $f('dev_section_heading') => $name, $f('dev_section_level') => '2', $f('dev_section_form') => $f($form[$kind[$name]]),
    $f('dev_section_block') => '@' . $key($name), $f('dev_section_required') => $required ? '1' : '0', $f('dev_section_hidden') => '0', $f('dev_section_position') => (string) $pos,
];
$topic = static function (string $ref, int $node, array $list, array $steps = []) use (&$ch, $f, $section): void {
    $ids = [];

    foreach ($list as $i => [$name, $pos, $req]) {
        $ch[]  = ['op' => 'create_record', 'ref' => $ref . 's' . $i, 'node' => $f('dev_section'), 'values' => $section($name, $pos, $req)];
        $ids[] = '@' . $ref . 's' . $i;
    }

    $stepIds = [];

    foreach ($steps as $i => $text) {
        $ch[]      = ['op' => 'create_record', 'ref' => $ref . 'p' . $i, 'node' => $f('dev_test_step'), 'values' => [$f('dev_check_instruction') => $text]];
        $stepIds[] = '@' . $ref . 'p' . $i;
    }

    // D-1838 (Prüftor Modeller 26.12.): one record of «Themen» per group, «Gilt für» names the group node.
    $values = [$f('dev_topic_applies') => (string) $node];

    if ($ids !== []) {
        $values[$f('dev_topic_sections')] = ['values' => $ids];
    }

    if ($stepIds !== []) {
        $values[$f('dev_topic_test_steps')] = ['values' => $stepIds];
    }

    $ch[] = ['op' => 'create_record', 'ref' => $ref, 'node' => $f('dev_topic'), 'values' => $values];
};

// Base at Material.
$topic('base', (int) $f('material'), [
    ['Einleitung', 10, true], ['Ansichten', 20, false], ['Fakten', 30, false], ['Probleme', 80, false], ['Sonstiges', 85, false],
    ['Fazit', 90, true], ['Verwandte Beiträge', 95, false], ['Quellen', 97, true], ['Logbuch', 99, true],
]);

// Project types.
$types = [
    ['Platine entwickeln', 'Retro Projekt –', [['Link zum Projekt', 12, false], ['Revisionen', 40, true], ['Pinbelegung', 42, false], ['Bauteile', 44, false], ['Zusammenbau', 50, false], ['Inbetriebnahme', 60, false], ['Firmware', 62, false], ['Slotblech', 64, false], ['Lizenz', 96, true]],
        ['Idee', 'Schaltplan', 'Layout', 'Bestellung', 'Bestückung', 'Prüfung', 'Beitrag'], ['Preis je Stück', 'Lötdauer', 'Erfolg']],
    ['Hardware testen', 'Retro –', [['Prüfung/Testbericht', 40, true], ['Benchmark', 45, false], ['Reparaturen', 70, false]], ['Wareneingang', 'Prüfung', 'Reparatur', 'Beitrag'], ['Zustand', 'Preis', 'Empfehlung']],
    ['Zusammenstellung', '', [['Benötigte Teile', 35, true], ['Schaltung/Verdrahtung', 40, false], ['Programmierung', 50, false]], ['Teile', 'Aufbau', 'Programm', 'Beitrag'], []],
    ['Fundstück', '', [['Fundort', 35, false]], ['Fund', 'Beitrag'], []],
    ['Wissen', '', [['Benötigt', 35, false], ['Installation', 40, false], ['Benutzung', 50, false]], ['Beitrag'], []],
];

foreach ($types as $t => [$name, $prefix, $outline, $steps, $conclusion]) {
    $values = [$f('dev_type_name') => $name];

    if ($prefix !== '') {
        $values[$f('dev_type_title_prefix')] = $prefix;
    }

    $values[$f('dev_type_outline')] = [];

    foreach ($outline as $i => [$sec, $pos, $req]) {
        $values[$f('dev_type_outline')]['new' . $i] = $section($sec, $pos, $req);
    }

    $values[$f('dev_type_steps')] = [];

    foreach ($steps as $i => $step) {
        $values[$f('dev_type_steps')]['new' . $i] = [$f('dev_step_name') => $step, $f('dev_step_required') => $step === 'Beitrag' ? '1' : '0', $f('dev_step_position') => (string) (($i + 1) * 10)];
    }

    if ($conclusion !== []) {
        $values[$f('dev_type_conclusion')] = ['values' => $conclusion];
    }

    $ch[] = ['op' => 'create_record', 'ref' => 'pa' . $t, 'node' => $f('dev_project_type'), 'values' => $values];
}

// Topic parts at the material groups, by the node ids of the live tree (read 26.12.2026; Prüftor Modeller: no lookup by name).
$parts = [
    149000103001 => ['Hardware (Retro-PC-Hardware)', [['Handbuch', 32, false], ['Treiber', 55, false]], []],
    149000109988 => ['Soundkarten', [['Anlaufstellen Treiber', 56, false]], ['FM-Klang hörbar', 'Digital-Wiedergabe hörbar', 'Gameport funktioniert']],
    149000107691 => ['Mainboards', [['Bios', 52, false], ['Wartung', 72, false], ['Optimierung', 74, false], ['Benchmark', 45, true]], []],
    32487        => ['Grafikkarten', [['Bios', 52, false], ['Benchmark', 45, true]], []],
    32485        => ['Erweiterungskarten', [['Konfiguration', 54, false]], []],
    149000104428 => ['Module', [['Anwendungsbereiche', 36, false], ['Programmierung', 50, false]], []],
    149000104414 => ['Logik-IC', [['Schaltzeichen/Zustandstabelle', 36, false]], []],
];
$tree    = (new ModelDoor())->tree((int) $f('material'));
$missing = [];

foreach ($parts as $node => [$name, $list, $steps]) {
    if (! isset($tree[$node])) {
        $missing[] = "$name ($node)";
        continue;
    }

    $topic('t' . $node, $node, $list, $steps);
}

$out['topic_missing'] = $missing;
echo 'Thema-Teile ohne Knoten: ' . ($missing === [] ? 'keine' : implode(', ', $missing)) . "\n";
file_put_contents($dir . '/datenjob-gliederung.json', wp_json_encode(['changes' => $ch], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

$probe = $run($ch, true);
$done('Datenjob Probelauf (' . count($ch) . ' Ops)', $probe);

if (! isset($probe['error']) && ($probe['fits'] ?? true) !== false) {
    $done('Datenjob echt', $real = $run($ch, false));

    if (! isset($real['error'])) {
        \TaxmodDevelopment\WordPress\ThemeTopicSource::forget();
        $base = (new \TaxmodDevelopment\WordPress\ThemeTopicSource($s))->sectionsAlong((int) $f('material'));
        $done('Thema-Satz Basis gelesen', count($base[0] ?? []) === 9 ? ['sections' => count($base[0])] : ['error' => 'Basis hat ' . count($base[0] ?? []) . ' statt 9 Abschnitte']);
    }
}

file_put_contents($dir . '/setup-result.json', wp_json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
