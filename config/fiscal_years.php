<?php

// Monetary values are decimal strings; rates are integer basis points (10000 = 100%).
return [
    2025 => [
        'version' => '2025.2-provisional',
        'source' => 'https://www.sat.gob.mx/minisitio/NormatividadRMFyRGCE/documentos2025/rmf/anexos/Anexo8_RMF2025-30122024.pdf',
        'uma_source' => 'https://www.inegi.org.mx/contenidos/saladeprensa/boletines/2025/uma/UMA2025.pdf',
        'uma_daily_2025' => '113.14',
        'uma_daily_january' => '108.57',
        'uma_monthly_2025' => '3439.46',
        'uma_monthly_january' => '3300.53',
        'uma_annual' => '41273.52',
        'five_uma_annual' => '206367.60',
        'sat_faq_five_uma_annual' => '206367.36',
        'bonus_exempt_uma_days' => 30,
        'vacation_exempt_uma_days' => 15,
        'general_deduction_basis_points' => 1500,
        'retirement_basis_points' => 1000,
        'funeral_max_uma_annual' => 1,
        'donation_prior_year_basis_points' => 700,
        'public_donation_prior_year_basis_points' => 400,
        'tuition_caps' => [
            'preschool' => '14200.00', 'primary' => '12900.00',
            'secondary' => '19900.00', 'technical' => '17100.00',
            'high_school' => '24500.00',
        ],
        'subsidy' => [
            'monthly_income_limit' => '10171.00',
            'january_basis_points' => 1439,
            'february_december_basis_points' => 1380,
        ],
        'general_allocation_order' => [
            'medical', 'funeral', 'mortgage_interest', 'medical_insurance', 'school_transport', 'donations',
        ],
        'annual_tariff' => [
            ['lower' => '0.01', 'upper' => '8952.49', 'fixed' => '0.00', 'basis_points' => 192],
            ['lower' => '8952.50', 'upper' => '75984.55', 'fixed' => '171.88', 'basis_points' => 640],
            ['lower' => '75984.56', 'upper' => '133536.07', 'fixed' => '4461.94', 'basis_points' => 1088],
            ['lower' => '133536.08', 'upper' => '155229.80', 'fixed' => '10723.55', 'basis_points' => 1600],
            ['lower' => '155229.81', 'upper' => '185852.57', 'fixed' => '14194.54', 'basis_points' => 1792],
            ['lower' => '185852.58', 'upper' => '374837.88', 'fixed' => '19682.13', 'basis_points' => 2136],
            ['lower' => '374837.89', 'upper' => '590795.99', 'fixed' => '60049.40', 'basis_points' => 2352],
            ['lower' => '590796.00', 'upper' => '1127926.84', 'fixed' => '110842.74', 'basis_points' => 3000],
            ['lower' => '1127926.85', 'upper' => '1503902.46', 'fixed' => '271981.99', 'basis_points' => 3200],
            ['lower' => '1503902.47', 'upper' => '4511707.37', 'fixed' => '392294.17', 'basis_points' => 3400],
            ['lower' => '4511707.38', 'upper' => null, 'fixed' => '1414947.85', 'basis_points' => 3500],
        ],
    ],
];
