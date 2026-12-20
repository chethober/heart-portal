<?php

/*
|--------------------------------------------------------------------------
| Electrophysiology Study (EPS) fields
|--------------------------------------------------------------------------
|
| Drives the eps_studies migration, validation, mass assignment,
| the form and the report.
|
*/

return [
    'label' => 'Electrophysiology Study (EPS)',
    'fa' => 'مطالعه الکتروفیزیولوژی',
    'date_field' => 'study_date',
    'sections' => [
        [
            'title' => 'Indication',
            'fields' => [
                'study_date' => ['type' => 'date', 'label' => 'Study date'],
                'indication' => ['type' => 'choice', 'label' => 'Indication', 'widget' => 'dropdown', 'nest' => false, 'options' => [
                    '1' => 'SVT',
                    '2' => 'WPW',
                    '3' => 'AF',
                    '4' => 'AFL',
                    '5' => 'VT',
                    '6' => 'Syncope',
                    '7' => 'Risk stratification',
                    '99' => 'Other',
                ]],
                'indication_other' => ['type' => 'text', 'label' => 'Other indication', 'show_if' => ['indication', '99']],
            ],
        ],
        [
            'title' => 'Baseline',
            'fields' => [
                'rhythm' => ['type' => 'text', 'label' => 'Baseline rhythm'],
                'pr' => ['type' => 'number', 'label' => 'PR (ms)'],
                'qrs' => ['type' => 'number', 'label' => 'QRS (ms)'],
                'qt' => ['type' => 'number', 'label' => 'QT (ms)'],
                'ah_interval' => ['type' => 'number', 'label' => 'AH interval (ms)'],
                'hv_interval' => ['type' => 'number', 'label' => 'HV interval (ms)'],
                'cycle_length' => ['type' => 'number', 'label' => 'Cycle length (ms)'],
            ],
        ],
        [
            'title' => 'Access & Catheters',
            'fields' => [
                'access_rfv' => ['type' => 'boolean', 'label' => 'RFV', 'group' => 'Access'],
                'access_lfv' => ['type' => 'boolean', 'label' => 'LFV', 'group' => 'Access'],
                'access_ijv' => ['type' => 'boolean', 'label' => 'IJV', 'group' => 'Access'],
                'access_scv' => ['type' => 'boolean', 'label' => 'SCV', 'group' => 'Access'],
                'access_transseptal' => ['type' => 'boolean', 'label' => 'Transseptal', 'group' => 'Access'],
                'catheters' => ['type' => 'multiline', 'label' => 'Catheters'],
            ],
        ],
        [
            'title' => 'Conduction',
            'fields' => [
                'snrt' => ['type' => 'number', 'label' => 'SNRT (ms)'],
                'csnrt' => ['type' => 'number', 'label' => 'CSNRT (ms)'],
                'av_wenckebach' => ['type' => 'number', 'label' => 'AV Wenckebach (ms)'],
                'av_erp' => ['type' => 'number', 'label' => 'AV ERP (ms)'],
                'va_conduction' => ['type' => 'choice', 'label' => 'VA conduction', 'options' => [
                    '1' => 'Concentric',
                    '2' => 'Eccentric',
                    '3' => 'None',
                ]],
                'accessory_pathway' => ['type' => 'boolean', 'label' => 'Accessory pathway'],
                'ap_location' => ['type' => 'text', 'label' => 'Accessory pathway location', 'show_if' => ['accessory_pathway', '1']],
            ],
        ],
        [
            'title' => 'Stimulation',
            'fields' => [
                'protocol' => ['type' => 'multiline', 'label' => 'Stimulation protocol'],
                'induced_arrhythmia' => ['type' => 'choice', 'label' => 'Induced arrhythmia', 'options' => [
                    '0' => 'None',
                    '1' => 'AVNRT',
                    '2' => 'AVRT',
                    '3' => 'AT',
                    '4' => 'AF',
                    '5' => 'AFL',
                    '6' => 'VT',
                    '7' => 'VF',
                    '99' => 'Other',
                ]],
                'tachycardia_cl' => ['type' => 'number', 'label' => 'Tachycardia CL (ms)'],
                'mechanism' => ['type' => 'multiline', 'label' => 'Mechanism'],
            ],
        ],
        [
            'title' => 'Ablation',
            'fields' => [
                'ablation_done' => ['type' => 'boolean', 'label' => 'Ablation performed'],
                'ablation_target' => ['type' => 'text', 'label' => 'Ablation target', 'show_if' => ['ablation_done', '1']],
                'energy' => ['type' => 'choice', 'label' => 'Energy', 'options' => [
                    '1' => 'RF',
                    '2' => 'Cryo',
                ], 'show_if' => ['ablation_done', '1']],
                'lesions' => ['type' => 'number', 'label' => 'Lesions', 'show_if' => ['ablation_done', '1']],
                'fluoro_time' => ['type' => 'number', 'label' => 'Fluoroscopy time (min)'],
                'ablation_result' => ['type' => 'choice', 'label' => 'Ablation result', 'options' => [
                    '1' => 'Success',
                    '2' => 'Partial',
                    '3' => 'Failed',
                ], 'show_if' => ['ablation_done', '1']],
            ],
        ],
        [
            'title' => 'Complications & Summary',
            'fields' => [
                'complications' => ['type' => 'boolean', 'label' => 'Complications'],
                'complications_text' => ['type' => 'multiline', 'label' => 'Complication details', 'show_if' => ['complications', '1']],
                'result' => ['type' => 'multiline', 'label' => 'Result'],
                'recommendation' => ['type' => 'multiline', 'label' => 'Recommendation'],
            ],
        ],
    ],
];
