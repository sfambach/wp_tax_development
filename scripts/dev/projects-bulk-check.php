<?php declare(strict_types=1);

// Stefan 01.01.2027 («bei Projekte fehlt die Mehrfachaktion»): the projects' list draws a bulk bar for its ticks, with
// «Beitrag erzeugen» and «Preview anlegen», and the handler acts for each ticked project.
$root    = __DIR__ . '/../../src/WordPress/Admin';
$list    = (string) file_get_contents($root . '/ProjectList.php');
$actions = (string) file_get_contents($root . '/ProjectActions.php');
$fail    = [];

foreach (['Bar::bulk(self::BULK_FORM, self::BULK, self::bulkActions()', 'self::BULK_GENERATE =>', 'self::BULK_PREVIEW  =>', "'notice' => self::bulkNotice()"] as $needle) {
    if (! str_contains($list, $needle)) {
        $fail[] = 'Projektliste ohne ' . $needle;
    }
}

if (str_contains($list, 'Bar::list(')) {
    $fail[] = 'Projektliste zeichnet noch die Leiste ohne Sammelaktion';
}

foreach (["'admin_post_' . ProjectList::BULK", 'ListPage::mayAct(ProjectList::bulkActions()', 'ListPage::nonce(ProjectList::BULK)'] as $needle) {
    if (! str_contains($actions, $needle)) {
        $fail[] = 'ProjectActions ohne ' . $needle;
    }
}

echo $fail === [] ? "ok\n" : implode("\n", $fail) . "\n";
exit($fail === [] ? 0 : 1);
