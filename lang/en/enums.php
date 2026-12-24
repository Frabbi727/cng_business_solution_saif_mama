<?php

return [
    'user_role' => [
        'super_admin' => 'Owner',
        'salesman' => 'Salesman',
    ],
    'log_action' => [
        'created' => 'Added',
        'updated' => 'Changed',
        'deleted' => 'Deleted',
        'login' => 'Login',
        'logout' => 'Logout',
        'login_failed' => 'Failed login',
        'access_refused' => 'Access refused',
        'day_closed' => 'Day closed',
        'day_reopened' => 'Day reopened',
        'printed' => 'Printed',
        'exported' => 'Exported',
    ],
    'interest_mode' => [
        'per_year' => 'Per year',
        'whole_contract' => 'Once for the whole contract',
        'manual' => 'Type the taka each time',
    ],
    'brand_use' => [
        'cng' => 'CNG only',
        'parts' => 'Parts only',
        'both' => 'CNG and parts',
    ],
    'list_type' => [
        'brands' => 'Brands',
        'cng_models' => 'CNG models',
        'cng_colors' => 'CNG colours',
        'part_categories' => 'Parts categories',
        'units' => 'Units',
        'expense_categories' => 'Expense categories',
    ],
];
