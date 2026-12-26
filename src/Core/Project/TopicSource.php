<?php declare(strict_types=1);

namespace TaxmodDevelopment\Core\Project;

/**
 * Where the topic part of an outline comes from: the section records a node and its ancestors name in «Thema-Abschnitte»,
 * root first. The root (Material) holds the base every post has.
 */
interface TopicSource
{
    /**
     * @return list<list<int>> per node of the path, root first: its own section records in their order
     */
    public function sectionsAlong(int $node): array;
}
