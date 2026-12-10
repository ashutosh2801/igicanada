<?php

return [
    'reviewed' => (bool) env('RETAIL_TAX_REVIEWED', false),

    // Retail websites always charge GST/HST to Canadian addresses. This switch
    // now controls GST/HST on the wholesale website only.
    'gst_hst_registered' => (bool) env('RETAIL_GST_HST_REGISTERED', false),
    'registration_number' => env('RETAIL_GST_HST_NUMBER'),

    // Current GST/HST rates verified against CRA guidance in August 2026.
    'rates' => [
        'AB' => ['label' => 'GST', 'rate' => 0.05],
        'BC' => ['label' => 'GST', 'rate' => 0.05],
        'MB' => ['label' => 'GST', 'rate' => 0.05],
        'NB' => ['label' => 'HST', 'rate' => 0.15],
        'NL' => ['label' => 'HST', 'rate' => 0.15],
        'NS' => ['label' => 'HST', 'rate' => 0.14],
        'NT' => ['label' => 'GST', 'rate' => 0.05],
        'NU' => ['label' => 'GST', 'rate' => 0.05],
        'ON' => ['label' => 'HST', 'rate' => 0.13],
        'PE' => ['label' => 'HST', 'rate' => 0.15],
        'QC' => ['label' => 'GST', 'rate' => 0.05],
        'SK' => ['label' => 'GST', 'rate' => 0.05],
        'YT' => ['label' => 'GST', 'rate' => 0.05],
    ],

    // Provincial sales tax, charged on top of GST in these provinces only when
    // the business is registered with that province. Each is off by default.
    'provincial' => [
        'QC' => ['label' => 'QST', 'rate' => 0.09975, 'registered' => (bool) env('TAX_QC_QST_REGISTERED', false)],
        'BC' => ['label' => 'PST', 'rate' => 0.07, 'registered' => (bool) env('TAX_BC_PST_REGISTERED', false)],
        'MB' => ['label' => 'RST', 'rate' => 0.07, 'registered' => (bool) env('TAX_MB_RST_REGISTERED', false)],
        'SK' => ['label' => 'PST', 'rate' => 0.06, 'registered' => (bool) env('TAX_SK_PST_REGISTERED', false)],
    ],
];
