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
    'date_preset' => [
        'today' => 'Today',
        'seven_days' => '7 days',
        'this_month' => 'This month',
        'last_month' => 'Last month',
        'this_year' => 'This year',
        'own' => 'Own dates',
    ],
    'item_type' => [
        'brand' => 'Brand',
        'cng_color' => 'CNG colour',
        'cng_model' => 'CNG model',
        'expense_category' => 'Expense category',
        'part_category' => 'Parts category',
        'unit' => 'Unit',
        'shop_setting' => 'Settings',
        'user' => 'User',
        'money_account' => 'Money account',
    ],
    'money_account_type' => [
        'cash' => 'Cash',
        'bank' => 'Bank',
        'mobile' => 'Mobile (bKash, Nagad)',
    ],
];
