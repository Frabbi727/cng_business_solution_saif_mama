<?php

return [
    'auth' => [
        'login' => 'Logged in',
        'logout' => 'Logged out',
        'login_failed' => 'Wrong login try with :phone',
        'access_refused' => 'Tried to open /:path',
    ],
    'user' => [
        'created' => 'New user: :name',
        'updated' => 'User changed: :name',
        'language' => 'Changed own language',
        'switched_on' => 'User switched on: :name',
        'switched_off' => 'User switched off: :name',
        'password_reset' => 'New password given to :name',
    ],
    'settings' => [
        'updated' => 'Shop settings changed',
    ],
    'list' => [
        'created' => ':list: added :name',
        'updated' => ':list: changed :name',
        'switched_off' => ':list: switched off :name',
        'switched_on' => ':list: switched on :name',
        'deleted' => ':list: deleted :name',
    ],
    'money_account' => [
        'created' => 'New money account: :name',
        'updated' => 'Money account changed: :name',
        'switched_on' => 'Money account switched on: :name',
        'switched_off' => 'Money account switched off: :name',
    ],
    'money_entry' => [
        'created' => ':type: :amount',
        'updated' => ':type changed: :amount',
        'deleted' => ':type deleted: :amount',
    ],
    'day_close' => [
        'closed' => 'Day closed: :date',
        'reopened' => 'Day opened again: :date',
        'corrected' => 'Day close corrected after a change: :date',
    ],
    'person' => [
        'created' => 'Added: :name',
        'updated' => 'Changed: :name',
        'deleted' => 'Deleted: :name',
        'switched_on' => 'Switched on: :name',
        'switched_off' => 'Switched off: :name',
    ],
    'document' => [
        'created' => 'Added: :type :name, :amount',
        'updated' => 'Changed: :type :name, :amount',
        'deleted' => 'Deleted: :type :name, :amount',
        'printed' => 'Printed :type :name, :amount',
    ],
    'held_cart' => [
        'held' => 'Cart put on hold: :name, :amount',
        'discarded' => 'Held cart discarded: :name, :amount',
    ],
    'part' => [
        'refused_below_cost' => 'Tried to sell :name too cheaply, for :amount',
    ],
    'contract' => [
        'below_cost' => 'Sold below cost: :type :name, :amount',
        'refused_below_cost' => 'Tried to sell CNG :name too cheaply, for :amount',
    ],
    'report' => [
        'printed' => 'Printed the report :name, :days',
        'exported' => 'Exported the report :name, :days',
    ],
    'loan' => [
        'planned' => 'Installments changed: :name',
        'closed' => 'Closed: :name',
        'opened' => 'Opened again: :name',
    ],
    'backup' => [
        'created' => 'Backup made: :name',
        'uploaded' => 'Backup uploaded: :name',
        'downloaded' => 'Backup downloaded: :name',
        'restored' => ':user took the shop back to the backup of :date',
    ],
];
