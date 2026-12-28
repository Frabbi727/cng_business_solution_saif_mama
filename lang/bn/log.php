<?php

return [
    'auth' => [
        'login' => 'লগইন করেছে',
        'logout' => 'লগআউট করেছে',
        'login_failed' => 'ভুল লগইনের চেষ্টা, নম্বর :phone',
        'access_refused' => '/:path খুলতে চেষ্টা করেছে',
    ],
    'user' => [
        'created' => 'নতুন ইউজার: :name',
        'updated' => 'ইউজার বদল: :name',
        'language' => 'নিজের ভাষা বদলেছে',
        'switched_on' => 'ইউজার চালু: :name',
        'switched_off' => 'ইউজার বন্ধ: :name',
        'password_reset' => ':name কে নতুন পাসওয়ার্ড দেওয়া হয়েছে',
    ],
    'settings' => [
        'updated' => 'দোকানের সেটিংস বদল',
    ],
    'list' => [
        'created' => ':list: :name যোগ',
        'updated' => ':list: :name বদল',
        'switched_off' => ':list: :name বন্ধ',
        'switched_on' => ':list: :name চালু',
        'deleted' => ':list: :name মুছে ফেলা',
    ],
    'money_account' => [
        'created' => 'নতুন টাকার অ্যাকাউন্ট: :name',
        'updated' => 'টাকার অ্যাকাউন্ট বদল: :name',
        'switched_on' => 'টাকার অ্যাকাউন্ট চালু: :name',
        'switched_off' => 'টাকার অ্যাকাউন্ট বন্ধ: :name',
    ],
    'money_entry' => [
        'created' => ':type: :amount',
        'updated' => ':type বদলানো হয়েছে: :amount',
        'deleted' => ':type মুছে ফেলা হয়েছে: :amount',
    ],
    'day_close' => [
        'closed' => 'দিন বন্ধ: :date',
        'reopened' => 'দিন আবার খোলা: :date',
        'corrected' => 'বদলের কারণে দিন শেষের হিসাব ঠিক হয়েছে: :date',
    ],
    'person' => [
        'created' => 'যোগ হয়েছে: :name',
        'updated' => 'বদলানো হয়েছে: :name',
        'deleted' => 'মুছে ফেলা হয়েছে: :name',
        'switched_on' => 'চালু করা হয়েছে: :name',
        'switched_off' => 'বন্ধ করা হয়েছে: :name',
    ],
    'document' => [
        'created' => 'যোগ হয়েছে: :type :name, :amount',
        'updated' => 'বদলানো হয়েছে: :type :name, :amount',
        'deleted' => 'মুছে ফেলা হয়েছে: :type :name, :amount',
        'printed' => ':type :name প্রিন্ট করা হলো, :amount',
    ],
    'held_cart' => [
        'held' => 'কার্ট তুলে রাখা হয়েছে: :name, :amount',
        'discarded' => 'তুলে রাখা কার্ট বাদ দেওয়া হয়েছে: :name, :amount',
    ],
    'part' => [
        'refused_below_cost' => ':name কম দামে, :amount-এ বিক্রির চেষ্টা',
    ],
    'contract' => [
        'below_cost' => 'কেনা দামের নিচে বিক্রি: :type :name, :amount',
        'refused_below_cost' => 'সিএনজি :name কম দামে, :amount-এ বিক্রির চেষ্টা',
    ],
    'report' => [
        'printed' => 'রিপোর্ট প্রিন্ট করেছেন: :name, :days',
        'exported' => 'রিপোর্ট এক্সেলে নিয়েছেন: :name, :days',
    ],
    'loan' => [
        'planned' => 'কিস্তি বদলানো হয়েছে: :name',
        'closed' => 'বন্ধ করা হয়েছে: :name',
        'opened' => 'আবার চালু করা হয়েছে: :name',
    ],
    'backup' => [
        'created' => 'ব্যাকআপ নেওয়া হয়েছে: :name',
        'uploaded' => 'ব্যাকআপ আপলোড হয়েছে: :name',
        'downloaded' => 'ব্যাকআপ ডাউনলোড হয়েছে: :name',
        'restored' => ':user দোকানকে :date এর ব্যাকআপে ফিরিয়ে নিয়েছেন',
    ],
];
