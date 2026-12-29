<?php

return [
    'SACS' => [
        'worldline' => [
            'Nursery' => [
                'mid' => env('SACS_WL_NURSERY_MID'),
                'key' => env('SACS_WL_NURSERY_KEY'),
                'iv' => env('SACS_WL_NURSERY_IV'),
                'success_url' => 'WL_online_payment_nursery_success_tpsl',
                'otherpayment_success_url' => 'WL_other_payment_nursery_success_tpsl',
                'receipts_success_url' => 'WL_receipts_nursery_success_tpsl',
            ],
            'KG' => [
                'mid' => env('SACS_WL_KG_MID'),
                'key' => env('SACS_WL_KG_KEY'),
                'iv' => env('SACS_WL_KG_IV'),
                'success_url' => 'WL_online_payment_kg_success_tpsl',
                'otherpayment_success_url' => 'WL_other_payment_kg_success_tpsl',
                'receipts_success_url' => 'WL_receipts_kg_success_tpsl',
            ],
            'School' => [
                'mid' => env('SACS_WL_SCHOOL_MID'),
                'key' => env('SACS_WL_SCHOOL_KEY'),
                'iv' => env('SACS_WL_SCHOOL_IV'),
                'success_url' => 'WL_online_payment_school_success_tpsl',
                'otherpayment_success_url' => 'WL_other_payment_school_success_tpsl',
                'receipts_success_url' => 'WL_receipts_school_success_tpsl',
            ],
        ],
    ],
    'HSCS' => [
        'defaults' => [
            'mobile' => env('HSCS_DEFAULT_MOBILE'),
            'email' => env('HSCS_DEFAULT_EMAIL'),
        ],
        'worldline' => [
            'Nursery' => [
                'mid' => env('HSCS_WL_NURSERY_MID'),
                'key' => env('HSCS_WL_NURSERY_KEY'),
                'iv' => env('HSCS_WL_NURSERY_IV'),
                'success_url' => 'WL_online_payment_nursery_success_tpsl',
                'otherpayment_success_url' => 'WL_other_payment_nursery_success_tpsl',
                'receipts_success_url' => 'WL_receipts_nursery_success_tpsl',
            ],
            'KG' => [
                'mid' => env('HSCS_WL_KG_MID'),
                'key' => env('HSCS_WL_KG_KEY'),
                'iv' => env('HSCS_WL_KG_IV'),
                'success_url' => 'WL_online_payment_kg_success_tpsl',
                'otherpayment_success_url' => 'WL_other_payment_kg_success_tpsl',
                'receipts_success_url' => 'WL_receipts_kg_success_tpsl',
            ],
            'HighSchool' => [
                'mid' => env('HSCS_WL_HIGHSCHOOL_MID'),
                'key' => env('HSCS_WL_HIGHSCHOOL_KEY'),
                'iv' => env('HSCS_WL_HIGHSCHOOL_IV'),
                'success_url' => 'WL_online_payment_school_success_tpsl',
                'otherpayment_success_url' => 'WL_other_payment_school_success_tpsl',
                'receipts_success_url' => 'WL_receipts_school_success_tpsl',
            ],
            'PrePrimary' => [
                'mid' => env('HSCS_WL_PREPRIMARY_MID'),
                'key' => env('HSCS_WL_PREPRIMARY_KEY'),
                'iv' => env('HSCS_WL_PREPRIMARY_IV'),
            ],
            'Primary' => [
                'mid' => env('HSCS_WL_PRIMARY_MID'),
                'key' => env('HSCS_WL_PRIMARY_KEY'),
                'iv' => env('HSCS_WL_PRIMARY_IV'),
            ],
        ],
        'Easebuzz' => [
            'base_url' => env('EASEBUZZ_BASE_URL', 'https://testpay.easebuzz.in'),
            'callback_base_url' => env('EASEBUZZ_CALLBACK_BASE_URL'),
            'finance_receipt_url' => env('HSCS_EB_FINANCE_RECEIPT_URL'),
            'PrePrimary' => [
                'mid' => env('HSCS_EB_PrePrimary_MID'),
                'key' => env('HSCS_EB_PrePrimary_KEY'),
                'iv' => env('HSCS_EB_PrePrimary_IV'),
                'salt' => env('HSCS_EB_PrePrimary_salt'),
                'otherpayment_success_url' => 'EB_online_other_payment_preprimary_success',
                'receipts_success_url' => 'EB_receipts_preprimary_success',
            ],
            'Primary' => [
                'mid' => env('HSCS_EB_Primary_MID'),
                'key' => env('HSCS_EB_Primary_KEY'),
                'iv' => env('HSCS_EB_Primary_IV'),
                'salt' => env('HSCS_EB_Primary_salt'),
                'otherpayment_success_url' => 'EB_online_other_payment_primary_success',
                'receipts_success_url' => 'EB_receipts_primary_success',
            ],
        ],
    ],

    // Existing Worldline initiation and callback configuration.
    'worldline' => [
        'mid' => env('WORLDLINE_MID'),
        'key' => env('WORLDLINE_KEY'),
        'iv' => env('WORLDLINE_IV'),
        'success_url' => env('WORLDLINE_SUCCESS_URL'),
        'frontend_return_url' => env('WORLDLINE_FRONTEND_RETURN_URL'),
        'callback_base_url' => env('WORLDLINE_CALLBACK_BASE_URL'),
        'schools' => [
            'SACS' => [
                'mid' => env('SACS_WORLDLINE_MID'),
                'key' => env('SACS_WORLDLINE_KEY'),
                'iv' => env('SACS_WORLDLINE_IV'),
            ],
            'HSCS' => [
                'mid' => env('HSCS_WORLDLINE_MID'),
                'key' => env('HSCS_WORLDLINE_KEY'),
                'iv' => env('HSCS_WORLDLINE_IV'),
            ],
            'JPS' => [
                'mid' => env('JPS_WORLDLINE_MID'),
                'key' => env('JPS_WORLDLINE_KEY'),
                'iv' => env('JPS_WORLDLINE_IV'),
            ],
            'STCS' => [
                'mid' => env('STCS_WORLDLINE_MID'),
                'key' => env('STCS_WORLDLINE_KEY'),
                'iv' => env('STCS_WORLDLINE_IV'),
            ],
        ],
    ],
];
