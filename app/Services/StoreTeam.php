<?php

namespace App\Services;

/**
 * Role presets and the permission catalog for store team members. The keys
 * match the `store.permission:*` middleware used in routes/api.php.
 */
class StoreTeam
{
    public const CATALOG = [
        'Overview' => ['overview.view', 'insights.view'],
        'Catalog' => ['categories.manage', 'products.create', 'products.edit', 'products.delete', 'products.visibility', 'products.import', 'products.export', 'media.upload'],
        'Storefront' => ['store.settings', 'appearance.edit', 'store.publish', 'domains.view', 'domains.manage'],
        'Customers' => ['reviews.view', 'reviews.moderate', 'assistant.view', 'assistant.edit', 'support.view', 'support.respond'],
        'Policies' => ['policies.view', 'policies.edit', 'policies.publish'],
        'Team' => ['team.view', 'team.invite', 'team.manage'],
        'Billing and data' => ['billing.view', 'billing.manage', 'store.backup'],
    ];

    /** Permissions only the owner holds unless the owner grants them explicitly. */
    public const SENSITIVE = ['billing.manage', 'team.manage', 'store.backup', 'domains.manage'];

    public static function roles(): array
    {
        return [
            'manager' => [
                'label' => 'Manager',
                'description' => 'Runs the catalog, storefront and customer tools. No billing, team management or backups.',
                'permissions' => ['overview.view', 'insights.view', 'categories.manage', 'products.create', 'products.edit', 'products.delete', 'products.visibility', 'products.import', 'products.export', 'media.upload', 'store.settings', 'appearance.edit', 'store.publish', 'domains.view', 'reviews.view', 'reviews.moderate', 'assistant.view', 'assistant.edit', 'support.view', 'support.respond', 'policies.view', 'policies.edit', 'team.view'],
            ],
            'catalog_editor' => [
                'label' => 'Catalog editor',
                'description' => 'Adds and edits products, categories and photos.',
                'permissions' => ['overview.view', 'categories.manage', 'products.create', 'products.edit', 'products.visibility', 'products.export', 'media.upload'],
            ],
            'marketing' => [
                'label' => 'Marketing',
                'description' => 'Updates the storefront look, store assistant and views insights.',
                'permissions' => ['overview.view', 'insights.view', 'appearance.edit', 'media.upload', 'assistant.view', 'assistant.edit', 'reviews.view'],
            ],
            'support' => [
                'label' => 'Support',
                'description' => 'Answers customers, moderates reviews and talks to ShineKatalog support.',
                'permissions' => ['overview.view', 'reviews.view', 'reviews.moderate', 'assistant.view', 'support.view', 'support.respond'],
            ],
            'custom' => [
                'label' => 'Custom',
                'description' => 'Pick each permission yourself.',
                'permissions' => [],
            ],
        ];
    }

    public static function all(): array
    {
        return array_merge(...array_values(self::CATALOG));
    }

    public static function label(string $role): string
    {
        return self::roles()[$role]['label'] ?? ucfirst($role);
    }

    /** Keeps only known keys, in catalog order. */
    public static function normalize(array $permissions): array
    {
        return array_values(array_intersect(self::all(), $permissions));
    }
}
