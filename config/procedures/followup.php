<?php

/*
|--------------------------------------------------------------------------
| Follow Up fields
|--------------------------------------------------------------------------
|
| Drives the followup_studies migration, validation, mass assignment,
| the form and the report.
|
*/

return [
    'label' => 'Follow Up',
    'fa' => 'پیگیری',
    'date_field' => 'visit_date',
    'sections' => [
        [
            'title' => 'Visit',
            'fields' => [
                'visit_date' => ['type' => 'date', 'label' => 'Visit date'],
                'visit_type' => ['type' => 'choice', 'label' => 'Visit type', 'options' => [
                    '1' => 'Clinic',
                    '2' => 'Phone',
                    '99' => 'Other',
                ]],
                'visit_type_other' => ['type' => 'text', 'label' => 'Other visit type', 'show_if' => ['visit_type', '99']],
                'months_since_index' => ['type' => 'number', 'label' => 'Months since index event'],
                'index_event' => ['type' => 'choice', 'label' => 'Index event', 'options' => [
                    '1' => 'Admission',
                    '2' => 'PCI',
                    '3' => 'CABG',
                    '4' => 'Valve surgery',
                    '5' => 'Device',
                    '6' => 'Ablation',
                    '99' => 'Other',
                ]],
            ],
        ],
        [
            'title' => 'Status',
            'fields' => [
                'symptom_chest_pain' => ['type' => 'boolean', 'label' => 'Chest pain', 'group' => 'Symptoms'],
                'symptom_dyspnea' => ['type' => 'boolean', 'label' => 'Dyspnea', 'group' => 'Symptoms'],
                'symptom_palpitation' => ['type' => 'boolean', 'label' => 'Palpitation', 'group' => 'Symptoms'],
                'symptom_syncope' => ['type' => 'boolean', 'label' => 'Syncope', 'group' => 'Symptoms'],
                'symptom_edema' => ['type' => 'boolean', 'label' => 'Edema', 'group' => 'Symptoms'],
                'nyha_class' => ['type' => 'choice', 'label' => 'NYHA class', 'options' => [
                    '1' => 'I',
                    '2' => 'II',
                    '3' => 'III',
                    '4' => 'IV',
                ]],
                'ccs_class' => ['type' => 'choice', 'label' => 'CCS class', 'options' => [
                    '1' => 'I',
                    '2' => 'II',
                    '3' => 'III',
                    '4' => 'IV',
                ]],
                'bp' => ['type' => 'text', 'label' => 'BP (mmHg)'],
                'hr' => ['type' => 'number', 'label' => 'HR (bpm)'],
                'weight' => ['type' => 'number', 'label' => 'Weight (kg)'],
            ],
        ],
        [
            'title' => 'Events since last visit',
            'fields' => [
                'death' => ['type' => 'boolean', 'label' => 'Death'],
                'death_date' => ['type' => 'date', 'label' => 'Death date', 'show_if' => ['death', '1']],
                'death_cause' => ['type' => 'text', 'label' => 'Cause of death', 'show_if' => ['death', '1']],
                'readmission' => ['type' => 'boolean', 'label' => 'Readmission'],
                'readmission_reason' => ['type' => 'text', 'label' => 'Readmission reason', 'show_if' => ['readmission', '1']],
                'mi' => ['type' => 'boolean', 'label' => 'MI'],
                'stroke' => ['type' => 'boolean', 'label' => 'Stroke'],
                'repeat_revascularization' => ['type' => 'boolean', 'label' => 'Repeat revascularization'],
                'major_bleeding' => ['type' => 'boolean', 'label' => 'Major bleeding'],
            ],
        ],
        [
            'title' => 'Tests',
            'fields' => [
                'ecg' => ['type' => 'text', 'label' => 'ECG'],
                'echo_ef' => ['type' => 'number', 'label' => 'Echo EF (%)'],
                'labs' => ['type' => 'multiline', 'label' => 'Labs'],
            ],
        ],
        [
            'title' => 'Medications',
            'fields' => [
                'medications' => ['type' => 'multiline', 'insert' => 'drugs', 'label' => 'Medications'],
                'adherence' => ['type' => 'choice', 'label' => 'Adherence', 'options' => [
                    '1' => 'Good',
                    '2' => 'Partial',
                    '3' => 'Poor',
                ]],
            ],
        ],
        [
            'title' => 'Result & Recommendation',
            'fields' => [
                'result' => ['type' => 'multiline', 'label' => 'Result'],
                'recommendation' => ['type' => 'multiline', 'label' => 'Recommendation'],
                'next_visit' => ['type' => 'date', 'label' => 'Next visit'],
            ],
        ],
    ],
];
