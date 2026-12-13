<?php

return [
    'platform_fee_percent' => env('PLATFORM_FEE_PERCENT', 10),
    'min_withdrawal' => env('MIN_WITHDRAWAL', 500),
    'currency' => env('PAYMENT_CURRENCY', 'XAF'),
    // Pays des numéros mobiles acceptés (indicatif ajouté aux numéros locaux).
    'country' => env('PAYMENT_COUNTRY', 'CM'),
];
