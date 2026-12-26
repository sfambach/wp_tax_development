<?php declare(strict_types=1);

namespace TaxmodDevelopment\WordPress\Admin;

use TaxmodDevelopment\Core\Structure;

/** «Entwicklung › Projekte». Until the model act B1 is in, it lists the roles the model does not name yet. */
final class ProjectsPage
{
    public function __construct(private readonly Structure $structure)
    {
    }

    public function render(): string
    {
        $missing = $this->structure->missing();

        if ($missing !== []) {
            return '<div class="notice notice-warning inline"><p>' . esc_html__('The model does not name these parts yet:', 'taxmod-development') . ' '
                . esc_html(implode(', ', $missing)) . '</p></div>';
        }

        return '<p>' . esc_html__('No projects yet.', 'taxmod-development') . '</p>';
    }
}
