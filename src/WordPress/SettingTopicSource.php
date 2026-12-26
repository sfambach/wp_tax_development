<?php declare(strict_types=1);

namespace TaxmodDevelopment\WordPress;

use Taxmod\WordPress\ModelDoor;
use TaxmodDevelopment\Core\Project\TopicSource;
use TaxmodDevelopment\Core\Structure;

/**
 * The topic part from the setting «Thema-Abschnitte» along the node's path, root first, read in one batch through the
 * modeller's `settingValuesOf` with each node's own value only (Prüftor Modeller 26.12.2026, Modeller PR #997): each level
 * adds what it names, the outline drops the doubles.
 */
final class SettingTopicSource implements TopicSource
{
    /** The modeller that brings `settingValuesOf` (D-1422: asked by version, not by method_exists). */
    public const MIN_MODELLER = '1.9.6';

    public function __construct(private readonly Structure $structure, private readonly ?ModelDoor $door = null)
    {
    }

    public static function available(): bool
    {
        return version_compare(\Taxmod\WordPress\Plugin::VERSION, self::MIN_MODELLER, '>=');
    }

    public function sectionsAlong(int $node): array
    {
        $field = $this->structure->id('dev_topic_sections');

        if ($node <= 0 || $field === null || ! self::available()) {
            return [];
        }

        $door   = $this->door ?? ModelDoor::shared();
        $path   = $door->pathsOf([$node])[$node] ?? [$node];
        $root   = $this->structure->id('material');
        $start  = $root === null ? false : array_search($root, $path, true);
        $path   = $start === false ? $path : array_slice($path, (int) $start);
        // Every level of the path asked at once, each with its own value only; the outline composes them root first (base + topic).
        $values = $door->settingValuesOf($path, [$field], false);

        return array_map(static fn (int $n): array => array_values(array_map('intval', $values[$n][$field] ?? [])), $path);
    }
}
