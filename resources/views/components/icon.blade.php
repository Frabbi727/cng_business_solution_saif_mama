@props(['name'])
@php
    $paths = [
        'menu' => 'M4 6h16M4 12h16M4 18h16',
        'home' => 'M3 11l9-8 9 8v10h-6v-6H9v6H3z',
        'cng' => 'M3 17V9l4-4h8l4 5h2v7h-2M9 17h6M3 17h2M7 19a2 2 0 100-4 2 2 0 000 4M17 19a2 2 0 100-4 2 2 0 000 4M12 5v5h7',
        'parts' => 'M12 3l8 4.5v9L12 21l-8-4.5v-9zM4 7.5l8 4.5 8-4.5M12 12v9',
        'people' => 'M9 11a4 4 0 100-8 4 4 0 000 8M2 21a7 7 0 0114 0M17 11a3 3 0 100-6M18 14a6 6 0 014 7',
        'money' => 'M3 6h18v12H3zM12 9a3 3 0 100 6 3 3 0 000-6',
        'expenses' => 'M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6',
        'reports' => 'M4 20h16M7 16v-5M12 16V5M17 16v-8',
        'activity' => 'M12 7v5l3 2M12 3a9 9 0 100 18 9 9 0 000-18',
        'settings' => 'M4 7h10M18 7h2M4 17h2M10 17h10M16 5v4M8 15v4',
        'chevron' => 'M9 6l6 6-6 6',
        'logout' => 'M10 4H4v16h6M15 8l4 4-4 4M19 12H9',
    ];
@endphp
<svg {{ $attributes->class('size-5 shrink-0') }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $paths[$name] }}"/></svg>
