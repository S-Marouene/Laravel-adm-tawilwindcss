<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Training payment — bank transfer details
    |--------------------------------------------------------------------------
    |
    | Fallback values used when the matching setting has not been saved yet.
    | The administration can edit these values from the settings page
    | (group "training_payment"), which takes precedence over this file.
    |
    */

    'bank' => [
        'name'           => env('TRAINING_BANK_NAME', 'Banque de Tunisie'),
        'account_holder' => env('TRAINING_BANK_ACCOUNT_HOLDER', 'Office National de la Protection Civile'),
        'rib'            => env('TRAINING_BANK_RIB', ''),
        'agency'         => env('TRAINING_BANK_AGENCY', ''),
    ],

    /*
    | Online payment is not available yet. Keep this disabled until the
    | payment gateway is wired; the citizen sees a disabled method card.
    */
    'online_payment_enabled' => (bool) env('TRAINING_PAYMENT_ONLINE_ENABLED', false),

];
