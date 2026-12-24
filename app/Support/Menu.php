<?php

namespace App\Support;

use App\Models\User;

/**
 * The left menu. Add a page here in the same change that builds it.
 */
class Menu
{
    /**
     * The menu this user may open.
     *
     * @return list<array{label: string, icon: string, route: ?string, children: list<array{label: string, route: string}>}>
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
                    fn (string $route): array => ['label' => __('menu.'.str_replace(['.', '-'], '_', $route)), 'route' => $route],
                    $item['children'] ?? [],
                ),
            ];
        }

        return $menu;
    }

    /**
     * @return list<array{key: string, owner: bool, route?: string, children?: list<string>}>
     */
    private static function items(): array
    {
        return [
            ['key' => 'home', 'owner' => false, 'route' => 'home'],
            ['key' => 'money', 'owner' => true, 'children' => ['money.owner', 'money.transfer', 'money.day-close', 'money.entries', 'money.accounts']],
            ['key' => 'activity', 'owner' => true, 'route' => 'activity'],
            ['key' => 'settings', 'owner' => true, 'children' => ['settings.shop', 'settings.lists', 'settings.users', 'settings.money']],
        ];
    }
}
