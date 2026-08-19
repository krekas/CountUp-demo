<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Purchasing
    |--------------------------------------------------------------------------
    |
    | The tax rate applied to purchase order subtotals. Australian GST is 10%,
    | but it lives here so that it is never hard-coded through the codebase.
    |
    */

    'tax_rate' => (float) env('POOLSTOCK_TAX_RATE', 0.10),

    /*
    |--------------------------------------------------------------------------
    | Company Details
    |--------------------------------------------------------------------------
    |
    | Shown on purchase orders sent to suppliers.
    |
    */

    'company' => [
        'name' => env('POOLSTOCK_COMPANY_NAME', 'PoolStock Pty Ltd'),
        'abn' => env('POOLSTOCK_COMPANY_ABN', '54 123 456 789'),
        'address' => env('POOLSTOCK_COMPANY_ADDRESS', '22 Marine Parade, Manly NSW 2095'),
        'email' => env('POOLSTOCK_COMPANY_EMAIL', 'purchasing@poolstock.test'),
        'phone' => env('POOLSTOCK_COMPANY_PHONE', '02 9977 4000'),
    ],

];
