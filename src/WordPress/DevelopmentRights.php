<?php declare(strict_types=1);

namespace TaxmodDevelopment\WordPress;

use Taxmod\WordPress\Rights;

/** The right «Entwicklung» and the role that carries it: the module's own, not the modeller's (D-1632). */
final class DevelopmentRights
{
    public const DEVELOP = 'taxmod_develop';

    public static function boot(): void
    {
        add_filter(Rights::FILTER, static fn (array $rights): array => $rights + [self::DEVELOP => __('Development', 'taxmod-development')]);
        add_filter('taxmod_user_roles', [self::class, 'roles']);
    }

    /**
     * @param array<string, array{name: string, rights: list<string>}> $roles
     * @return array<string, array{name: string, rights: list<string>}>
     */
    public static function roles(array $roles): array
    {
        return $roles + [self::DEVELOP => ['name' => __('Taxmod: Development', 'taxmod-development'), 'rights' => [Rights::VIEW, Rights::WRITE_DATA, self::DEVELOP]]];
    }
}
