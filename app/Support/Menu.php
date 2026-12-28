<?php

namespace App\Support;

use App\Models\User;

/**
 * The left menu. Add a page here in the same change that builds it.
 */
class Menu
{
    private const OWNER_PAGES = ['cng.buy', 'parts.buy', 'parts.returns', 'parts.supplier-returns', 'parts.count', 'people.suppliers', 'money.pay', 'money.owner', 'money.transfer', 'money.day-close', 'money.entries', 'money.accounts'];

    /**
     * Pages that belong to a menu page although their route name does not start with its name.
     *
     * @var array<string, list<string>>
     */
    private const array PAGES_BELOW = [
        'cng.stock' => ['cng.purchases.*', 'cng.costs.*'],
        'cng.contracts' => ['cng.events.*'],
        'parts.stock' => ['parts.purchases.*'],
        'parts.sales' => ['parts.events.*'],
        'people.customers' => ['people.advances.*'],
        'money.pay' => ['money.supplier-payments.*'],
        'expenses.list' => ['expenses.edit', 'expenses.payments.*'],
        'expenses.staff' => ['expenses.advances.*'],
    ];

    /**
     * The menu this user may open.
     *
     * @return list<array{label: string, icon: string, route: ?string, children: list<array{label: string, route: string, pages: list<string>}>}>
     */
    public static function for(User $user): array
    {
        $menu = [];

        foreach (self::items() as $item) {
            if ($item['owner'] && ! $user->isOwner()) {
                continue;
            }

            $menu[] = [
                'label' => __('menu.'.$item['key']),
                'icon' => $item['key'],
                'route' => $item['route'] ?? null,
                'children' => array_map(
                    fn (string $route): array => ['label' => __('menu.'.str_replace(['.', '-'], '_', $route)), 'route' => $route, 'pages' => [$route, $route.'.*', ...self::PAGES_BELOW[$route] ?? []]],
                    array_values(array_filter($item['children'] ?? [], fn (string $route): bool => $user->isOwner() || ! in_array($route, self::OWNER_PAGES, true))),
                ),
            ];
        }

        return $menu;
    }

    /**
     * An item with "owner" true is for the owner only. So is every page in OWNER_PAGES, inside an item everyone sees.
     *
     * @return list<array{key: string, owner: bool, route?: string, children?: list<string>}>
     */
    private static function items(): array
    {
        return [
            ['key' => 'home', 'owner' => false, 'route' => 'home'],
            ['key' => 'cng', 'owner' => false, 'children' => ['cng.sell', 'cng.buy', 'cng.stock', 'cng.contracts']],
            ['key' => 'parts', 'owner' => false, 'children' => ['parts.sell', 'parts.buy', 'parts.stock', 'parts.sales', 'parts.returns', 'parts.supplier-returns', 'parts.count']],
            ['key' => 'people', 'owner' => false, 'children' => ['people.customers', 'people.suppliers']],
            ['key' => 'money', 'owner' => false, 'children' => ['money.receive', 'money.pay', 'money.owner', 'money.transfer', 'money.day-close', 'money.entries', 'money.accounts']],
            ['key' => 'loans', 'owner' => true, 'children' => ['loans.taken', 'loans.lent']],
            ['key' => 'expenses', 'owner' => true, 'children' => ['expenses.new', 'expenses.monthly', 'expenses.unpaid', 'expenses.list', 'expenses.staff']],
            ['key' => 'reports', 'owner' => true, 'children' => ['reports.profit', 'reports.cash', 'reports.baki', 'reports.dena', 'reports.cng-stock', 'reports.parts-stock', 'reports.expenses', 'reports.cng-profit', 'reports.kisti-collection', 'reports.kisti-contracts', 'reports.loans-owed', 'reports.loan-payments', 'reports.loan-interest', 'reports.money-lent', 'reports.money-back', 'reports.lending-interest']],
            ['key' => 'activity', 'owner' => true, 'route' => 'activity'],
            ['key' => 'settings', 'owner' => true, 'children' => ['settings.shop', 'settings.lists', 'settings.users', 'settings.money', 'settings.backup', 'reports.trial-balance', 'reports.balance-sheet', 'reports.journal']],
        ];
    }
}
