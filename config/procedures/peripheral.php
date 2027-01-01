<?php

/*
|--------------------------------------------------------------------------
| Peripheral Angiography and Intervention fields
|--------------------------------------------------------------------------
|
| Originally generated from the heart system's peripheral.html form and
| reorganized into a single eight-tab form covering both diagnostic
| peripheral angiography and up to three peripheral intervention territories.
| The list drives the peripheral_studies migration, validation, mass
| assignment, the form and the report.
|
| Existing column names match heart's peripheral table so legacy data can
| be imported and preserved as is. "show_if" shows a field only while another
| field has the given value (the server clears hidden show_if values).
| "display_if" hides a field in the UI without clearing saved values.
| "reveal_after" hides territory fields in the UI until a region other than
| none ("0") is chosen, without clearing saved values.
|
*/

$multi = fn (string $label, string $group, string $caption): array => [
    'type' => 'boolean',
    'label' => $label,
    'group' => $group,
    'caption' => $caption,
    'group_widget' => 'dropdown',
    'group_width' => 'field',
];

$closureOptions = [
    '1' => 'Manual compression',
    '2' => 'Perclose',
    '3' => 'ProGlide',
    '4' => 'Angio-Seal',
    '5' => 'Figure-of-eight suture',
    '6' => 'Surgical',
    '99' => 'other',
];

$runoffOptions = [
    '1' => '3 vessels',
    '2' => '2 vessels',
    '3' => '1 vessel',
    '4' => 'No runoff',
    '5' => 'Not examined',
];

$regionOptions = [
    '0' => 'none',
    '1' => 'Aortoiliac',
    '2' => 'Femoropopliteal',
    '3' => 'Below the knee / foot',
    '4' => 'Carotid / cerebrovascular',
    '5' => 'Upper extremity / subclavian',
    '6' => 'Renal',
    '7' => 'Mesenteric',
    '8' => 'Venous',
    '9' => 'Dialysis access',
    '99' => 'Other',
];

$vesselOptions = [
    '1' => 'Abdominal aorta',
    '2' => 'Common iliac artery',
    '3' => 'External iliac artery',
    '4' => 'Internal iliac artery',
    '5' => 'Common femoral artery',
    '6' => 'Profunda femoris artery',
    '7' => 'Superficial femoral artery',
    '8' => 'Popliteal artery',
    '9' => 'Anterior tibial artery',
    '10' => 'Posterior tibial artery',
    '11' => 'Peroneal artery',
    '12' => 'Tibioperoneal trunk',
    '13' => 'Dorsalis pedis artery',
    '14' => 'Common carotid artery',
    '15' => 'Internal carotid artery',
    '16' => 'External carotid artery',
    '17' => 'Vertebral artery',
    '18' => 'Subclavian artery',
    '19' => 'Axillary artery',
    '20' => 'Brachial artery',
    '21' => 'Radial artery',
    '22' => 'Ulnar artery',
    '23' => 'Renal artery',
    '24' => 'Celiac artery',
    '25' => 'Superior mesenteric artery',
    '26' => 'Iliac vein',
    '27' => 'Femoral vein',
    '28' => 'Inferior vena cava',
    '29' => 'Arteriovenous fistula',
    '30' => 'Arteriovenous graft',
    '31' => 'Bypass graft',
    '99' => 'other',
];

$balloonTypeOptions = [
    '1' => 'Plain',
    '2' => 'Drug-coated',
    '3' => 'Scoring',
    '4' => 'Cutting',
    '5' => 'High pressure',
    '99' => 'other',
];

$stentTypeOptions = [
    '1' => 'Balloon-expandable',
    '2' => 'Self-expanding',
    '3' => 'Covered stent graft',
    '4' => 'Drug-eluting',
    '99' => 'other',
];

$stentLocationOptions = [
    '1' => 'Ostial',
    '2' => 'Proximal',
    '3' => 'Mid',
    '4' => 'Distal',
    '5' => 'Across occlusion',
    '99' => 'other',
];

$territorySections = [];
foreach ([1, 2, 3] as $n) {
    $t = "t{$n}";
    $reveal = ['reveal_after' => "{$t}_region"];

    $fields = [
        "{$t}_region" => ['type' => 'choice', 'widget' => 'dropdown', 'nest' => false, 'label' => 'Territory', 'options' => $regionOptions],
        "{$t}_region_other" => ['type' => 'text', 'label' => 'Other territory', 'show_if' => ["{$t}_region", '99'], 'nest' => false],
        "{$t}_vessel" => [...$reveal, 'type' => 'choice', 'widget' => 'dropdown', 'label' => 'Vessel', 'options' => $vesselOptions],
        "{$t}_vessel_other" => [...$reveal, 'type' => 'text', 'label' => 'Other vessel', 'show_if' => ["{$t}_vessel", '99'], 'nest' => false],
        "{$t}_side" => [...$reveal, 'type' => 'choice', 'label' => 'Side', 'options' => ['1' => 'Right', '2' => 'Left', '3' => 'Midline / not applicable']],
        // description of lesion
        "{$t}_segment" => [...$reveal, 'type' => 'choice', 'widget' => 'dropdown', 'label' => 'Segment', 'group' => 'description of lesion', 'options' => ['1' => 'Ostial', '2' => 'Proximal', '3' => 'Mid', '4' => 'Distal', '5' => 'Diffuse']],
        "{$t}_lesion_type" => [...$reveal, 'type' => 'choice', 'widget' => 'dropdown', 'label' => 'description of lesion', 'group' => 'description of lesion', 'options' => ['1' => 'Stenotic', '2' => 'Total occlusion', '3' => 'In-stent restenosis', '4' => 'Dissection', '5' => 'Aneurysm', '6' => 'Thrombus', '99' => 'other']],
        "{$t}_lesion_type_other" => [...$reveal, 'type' => 'text', 'label' => 'Other lesion type', 'group' => 'description of lesion', 'show_if' => ["{$t}_lesion_type", '99'], 'nest' => false],
        "{$t}_pre_stenosis" => [...$reveal, 'type' => 'number', 'label' => 'Pre-procedure stenosis (%)', 'group' => 'description of lesion'],
        "{$t}_lesion_length" => [...$reveal, 'type' => 'number', 'label' => 'Lesion length (mm)', 'group' => 'description of lesion'],
        "{$t}_reference_diameter" => [...$reveal, 'type' => 'number', 'label' => 'Reference vessel diameter (mm)', 'group' => 'description of lesion'],
        "{$t}_pre_gradient" => [...$reveal, 'type' => 'number', 'label' => 'Pre-procedure gradient (mmHg)', 'group' => 'description of lesion'],
        "{$t}_calcification" => [...$reveal, 'type' => 'choice', 'label' => 'calcification', 'group' => 'description of lesion', 'options' => ['1' => 'none', '2' => 'mild', '3' => 'moderate', '4' => 'severe']],
        // description of procedure
        "{$t}_description_mode" => [...$reveal, 'type' => 'choice', 'label' => 'description of procedure', 'group' => 'description of procedure', 'options' => ['auto' => 'Auto', 'manual' => 'Manual'], 'nest' => false],
        "{$t}_description_manual" => [...$reveal, 'type' => 'multiline', 'label' => 'Description of procedure', 'placeholder' => 'Description of procedure', 'group' => 'description of procedure', 'display_if' => ["{$t}_description_mode", 'manual']],
        "{$t}_guiding_catheter" => [...$reveal, 'type' => 'text', 'label' => 'guiding catheter(s) name / sheath', 'group' => 'description of procedure', 'display_if' => ["{$t}_description_mode", 'auto']],
        "{$t}_guide_wire" => [...$reveal, 'type' => 'text', 'label' => 'guide wire(s) name', 'group' => 'description of procedure', 'display_if' => ["{$t}_description_mode", 'auto']],
        // pre dilatation
        "{$t}_pre_balloon_type" => [...$reveal, 'type' => 'choice', 'widget' => 'dropdown', 'label' => 'Balloon type', 'group' => 'pre dilatation', 'options' => $balloonTypeOptions],
        "{$t}_pre_balloon_type_other" => [...$reveal, 'type' => 'text', 'label' => 'Other balloon type', 'group' => 'pre dilatation', 'show_if' => ["{$t}_pre_balloon_type", '99'], 'nest' => false],
        "{$t}_pre_BalloonName" => [...$reveal, 'type' => 'text', 'label' => 'Balloon Name', 'group' => 'pre dilatation'],
        "{$t}_pre_BalloonSize" => [...$reveal, 'type' => 'text', 'label' => 'Balloon Size', 'group' => 'pre dilatation'],
        "{$t}_pre_BalloonPressure" => [...$reveal, 'type' => 'number', 'label' => 'Balloon Pressure (atm)', 'group' => 'pre dilatation'],
    ];

    foreach ([1, 2, 3] as $k) {
        $group = "stent{$k}";
        $fields["{$t}_stent{$k}_type"] = [...$reveal, 'type' => 'choice', 'widget' => 'dropdown', 'label' => 'stent type', 'group' => $group, 'options' => $stentTypeOptions];
        $fields["{$t}_stent{$k}_type_other"] = [...$reveal, 'type' => 'text', 'label' => 'Other stent type', 'group' => $group, 'show_if' => ["{$t}_stent{$k}_type", '99'], 'nest' => false];
        $fields["{$t}_stent{$k}_name"] = [...$reveal, 'type' => 'text', 'label' => 'Name Of Stent', 'group' => $group];
        $fields["{$t}_stent{$k}_size"] = [...$reveal, 'type' => 'text', 'widget' => 'dimensions', 'label' => 'Stent Size', 'group' => $group];
        $fields["{$t}_stent{$k}_pressure"] = [...$reveal, 'type' => 'number', 'label' => 'Stent Pressure (atm)', 'group' => $group];
        $fields["{$t}_stent{$k}_location"] = [...$reveal, 'type' => 'choice', 'widget' => 'dropdown', 'label' => 'stent location', 'group' => $group, 'options' => $stentLocationOptions];
        $fields["{$t}_stent{$k}_location_other"] = [...$reveal, 'type' => 'text', 'label' => 'Other stent location', 'group' => $group, 'show_if' => ["{$t}_stent{$k}_location", '99'], 'nest' => false];
    }

    $fields = [
        ...$fields,
        // post dilatation
        "{$t}_post_balloon_type" => [...$reveal, 'type' => 'choice', 'widget' => 'dropdown', 'label' => 'Balloon type', 'group' => 'post dilatation', 'options' => $balloonTypeOptions],
        "{$t}_post_balloon_type_other" => [...$reveal, 'type' => 'text', 'label' => 'Other balloon type', 'group' => 'post dilatation', 'show_if' => ["{$t}_post_balloon_type", '99'], 'nest' => false],
        "{$t}_post_BalloonName" => [...$reveal, 'type' => 'text', 'label' => 'Balloon Name', 'group' => 'post dilatation'],
        "{$t}_post_BalloonSize" => [...$reveal, 'type' => 'text', 'label' => 'Balloon Size', 'group' => 'post dilatation'],
        "{$t}_post_BalloonPressure" => [...$reveal, 'type' => 'number', 'label' => 'Balloon Pressure (atm)', 'group' => 'post dilatation'],
        // aspiration thrombectomy
        "{$t}_thrombectomy" => [...$reveal, 'type' => 'choice', 'widget' => 'dropdown', 'label' => 'Technique', 'group' => 'aspiration thrombectomy', 'options' => ['1' => 'Aspiration thrombectomy', '2' => 'Mechanical thrombectomy', '3' => 'Catheter-directed thrombolysis', '99' => 'other']],
        "{$t}_thrombectomy_other" => [...$reveal, 'type' => 'text', 'label' => 'Other technique', 'group' => 'aspiration thrombectomy', 'show_if' => ["{$t}_thrombectomy", '99'], 'nest' => false],
        "{$t}_thrombectomy_device" => [...$reveal, 'type' => 'text', 'label' => 'name of device', 'group' => 'aspiration thrombectomy'],
        // Adjunctive devices
        "{$t}_adjunct_embolic_protection" => [...$reveal, ...$multi('Embolic protection device', 'Adjunctive devices', 'Adjunctive devices')],
        "{$t}_adjunct_atherectomy" => [...$reveal, ...$multi('Atherectomy', 'Adjunctive devices', 'Adjunctive devices')],
        "{$t}_adjunct_ivl" => [...$reveal, ...$multi('Intravascular lithotripsy', 'Adjunctive devices', 'Adjunctive devices')],
        "{$t}_adjunct_ivus" => [...$reveal, ...$multi('IVUS', 'Adjunctive devices', 'Adjunctive devices')],
        "{$t}_adjunct_crossing_device" => [...$reveal, ...$multi('Crossing device', 'Adjunctive devices', 'Adjunctive devices')],
        "{$t}_adjunct_embolization_coil" => [...$reveal, ...$multi('Embolization coil / plug', 'Adjunctive devices', 'Adjunctive devices')],
        "{$t}_adjunct_details" => [...$reveal, 'type' => 'text', 'label' => 'Adjunctive device details', 'group' => 'Adjunctive devices'],
        // Result
        "{$t}_result" => [...$reveal, 'type' => 'choice', 'label' => 'Result', 'group' => 'Result', 'options' => ['1' => 'Successful', '2' => 'Partially successful', '3' => 'Unsuccessful']],
        "{$t}_other_interventions" => [...$reveal, 'type' => 'text', 'label' => 'other interventions', 'group' => 'Result'],
        "{$t}_post_stenosis" => [...$reveal, 'type' => 'number', 'label' => 'Residual stenosis (%)', 'group' => 'Result'],
        "{$t}_post_gradient" => [...$reveal, 'type' => 'number', 'label' => 'Post-procedure gradient (mmHg)', 'group' => 'Result'],
        "{$t}_dissection" => [...$reveal, 'type' => 'choice', 'label' => 'Final dissection', 'group' => 'Result', 'options' => ['1' => 'None', '2' => 'Non-flow-limiting', '3' => 'Flow-limiting']],
        "{$t}_distal_flow" => [...$reveal, 'type' => 'choice', 'label' => 'Distal flow', 'group' => 'Result', 'options' => ['1' => 'Normal', '2' => 'Reduced', '3' => 'Absent']],
        "{$t}_failure_reason" => [...$reveal, 'type' => 'text', 'label' => 'Reason for unsuccessful intervention', 'group' => 'Result', 'show_if' => ["{$t}_result", '3'], 'nest' => false],
    ];

    $territorySections[] = [
        'title' => "territory of intervention{$n}",
        'fields' => $fields,
    ];
}

$compLabels = [
    'comp_flow_limiting_dissection' => 'Flow-limiting dissection',
    'comp_vessel_perforation' => 'Vessel perforation',
    'comp_vessel_rupture' => 'Vessel rupture',
    'comp_distal_embolization' => 'Distal embolization',
    'comp_acute_occlusion' => 'Acute occlusion',
    'comp_stent_thrombosis_migration' => 'Stent thrombosis or migration',
    'comp_access_site_hematoma' => 'Access site hematoma',
    'comp_pseudoaneurysm' => 'Pseudoaneurysm',
    'comp_retroperitoneal_bleeding' => 'Retroperitoneal bleeding',
    'comp_major_bleeding' => 'Major bleeding',
    'comp_transfusion' => 'Transfusion',
    'comp_cva_stroke' => 'CVA / stroke',
    'comp_tia' => 'TIA',
    'comp_contrast_kidney_injury' => 'Contrast-associated kidney injury',
    'comp_emergency_surgery' => 'Emergency surgery',
    'comp_death' => 'Death',
];

$compFields = [];
foreach ($compLabels as $key => $label) {
    $compFields[$key] = [
        ...$multi($label, 'Complications', 'Complications'),
        'show_if' => ['has_complications', '1'],
    ];
}

return [
    'label' => 'Peripheral Angiography',
    'date_field' => 'DateOf_date_peripheral',
    'disclosure_bars' => [
        ['pre dilatation', 'stent1', 'stent2', 'stent3', 'post dilatation'],
        ['aspiration thrombectomy', 'Adjunctive devices'],
    ],
    'one_row_groups' => ['description of procedure', 'pre dilatation', 'stent1', 'stent2', 'stent3', 'post dilatation', 'aspiration thrombectomy'],
    'hidden_group_headings' => ['description of procedure', 'Result'],
    'sections' => [
        [
            'title' => 'Procedure',
            'abbr' => 'Pro',
            'fields' => [
                'DateOf_date_peripheral' => ['type' => 'date', 'label' => 'تاریخ آنژیوگرافی محیطی', 'group' => 'Technical detail'],
                'time_peripheral' => ['type' => 'time', 'label' => 'ساعت آنژیوگرافی محیطی', 'group' => 'Technical detail'],
                'urgency' => ['type' => 'choice', 'label' => 'Status', 'group' => 'Technical detail', 'options' => ['1' => 'Elective', '2' => 'Urgent', '3' => 'Emergent']],
                'ind_claudication' => $multi('Claudication', 'Indication', 'Indication'),
                'ind_rest_pain' => $multi('Rest pain', 'Indication', 'Indication'),
                'ind_tissue_loss' => $multi('Tissue loss / ulcer', 'Indication', 'Indication'),
                'ind_acute_limb_ischemia' => $multi('Acute limb ischemia', 'Indication', 'Indication'),
                'ind_uncontrolled_hypertension' => $multi('Uncontrolled hypertension', 'Indication', 'Indication'),
                'ind_renal_artery_stenosis' => $multi('Renal artery stenosis', 'Indication', 'Indication'),
                'ind_tia_stroke' => $multi('TIA / stroke', 'Indication', 'Indication'),
                'ind_carotid_stenosis' => $multi('Carotid stenosis', 'Indication', 'Indication'),
                'ind_dialysis_access_dysfunction' => $multi('Dialysis access dysfunction', 'Indication', 'Indication'),
                'ind_aneurysm' => $multi('Aneurysm', 'Indication', 'Indication'),
                'Indication_procedure' => ['type' => 'multiline', 'label' => 'Indication for procedure', 'group' => 'Indication'],
                'arterial_access' => ['type' => 'choice', 'widget' => 'dropdown', 'label' => 'Arterial access', 'group' => 'Access', 'options' => [
                    '1' => 'RT common femoral (antegrade)',
                    '2' => 'RT common femoral (retrograde)',
                    '3' => 'LT common femoral (antegrade)',
                    '4' => 'LT common femoral (retrograde)',
                    '5' => 'RT radial',
                    '6' => 'LT radial',
                    '7' => 'RT brachial',
                    '8' => 'LT brachial',
                    '9' => 'RT pedal / distal',
                    '10' => 'LT pedal / distal',
                    '99' => 'other',
                ]],
                'arterial_access_other' => ['type' => 'text', 'label' => 'Other arterial access', 'group' => 'Access', 'show_if' => ['arterial_access', '99'], 'nest' => false],
                'venous_access' => ['type' => 'text', 'label' => 'Venous or other access', 'group' => 'Access'],
                'Access' => ['type' => 'text', 'label' => 'Access', 'group' => 'Access'],
                'Catheter' => ['type' => 'multiline', 'label' => 'Catheter', 'group' => 'Access'],
                'sheath_size' => ['type' => 'text', 'label' => 'Sheath size (Fr)', 'group' => 'Access'],
                'contrast' => ['type' => 'text', 'label' => 'contrast', 'group' => 'Contrast and fluoroscopy'],
                'Volume' => ['type' => 'text', 'label' => 'Volume', 'group' => 'Contrast and fluoroscopy'],
                'fluoro_dose' => ['type' => 'number', 'label' => 'fluro dose(mGy)', 'group' => 'Contrast and fluoroscopy'],
                'fluoro_time' => ['type' => 'number', 'label' => 'Fluoroscopy time (min)', 'group' => 'Contrast and fluoroscopy'],
                'med_aspirin' => $multi('Aspirin', 'procedure medication', 'Medications'),
                'med_heparin' => $multi('Heparin', 'procedure medication', 'Medications'),
                'med_clopidogrel' => $multi('Clopidogrel', 'procedure medication', 'Medications'),
                'med_thrombolytic' => $multi('Thrombolytic', 'procedure medication', 'Medications'),
                'med_iv_tng' => $multi('IV TNG', 'procedure medication', 'Medications'),
                'heparin_dose' => ['type' => 'number', 'label' => 'Heparin dose (IU)', 'group' => 'procedure medication'],
                'closure_device' => ['type' => 'choice', 'widget' => 'dropdown', 'label' => 'Access closure', 'group' => 'Closure', 'options' => $closureOptions],
                'closure_device_other' => ['type' => 'text', 'label' => 'Other access closure', 'group' => 'Closure', 'show_if' => ['closure_device', '99'], 'nest' => false],
            ],
        ],
        [
            'title' => 'Angiography',
            'abbr' => 'Ang',
            'fields' => [
                'examined_territories_aortoiliac' => $multi('Aortoiliac', 'Examined territories', 'Examined territories'),
                'examined_territories_right_lower_limb' => $multi('Right lower limb', 'Examined territories', 'Examined territories'),
                'examined_territories_left_lower_limb' => $multi('Left lower limb', 'Examined territories', 'Examined territories'),
                'examined_territories_carotid' => $multi('Carotid / cerebrovascular', 'Examined territories', 'Examined territories'),
                'examined_territories_right_upper_limb' => $multi('Right upper limb', 'Examined territories', 'Examined territories'),
                'examined_territories_left_upper_limb' => $multi('Left upper limb', 'Examined territories', 'Examined territories'),
                'examined_territories_renal' => $multi('Renal', 'Examined territories', 'Examined territories'),
                'examined_territories_mesenteric' => $multi('Mesenteric', 'Examined territories', 'Examined territories'),
                'examined_territories_venous' => $multi('Venous', 'Examined territories', 'Examined territories'),
                'examined_territories_dialysis_access' => $multi('Dialysis access', 'Examined territories', 'Examined territories'),
                'vessels' => ['type' => 'multiline', 'label' => 'vessels'],
                'runoff_right' => ['type' => 'choice', 'widget' => 'dropdown', 'label' => 'Right distal runoff', 'group' => 'Distal runoff', 'options' => $runoffOptions],
                'runoff_left' => ['type' => 'choice', 'widget' => 'dropdown', 'label' => 'Left distal runoff', 'group' => 'Distal runoff', 'options' => $runoffOptions],
                'Description_procedure' => ['type' => 'multiline', 'label' => 'Description of procedure'],
            ],
        ],
        ...$territorySections,
        [
            'title' => 'Result',
            'abbr' => 'Res',
            'fields' => [
                'pre_abi_right' => ['type' => 'number', 'label' => 'Right ABI before', 'group' => 'Hemodynamics'],
                'pre_abi_left' => ['type' => 'number', 'label' => 'Left ABI before', 'group' => 'Hemodynamics'],
                'post_abi_right' => ['type' => 'number', 'label' => 'Right ABI after', 'group' => 'Hemodynamics'],
                'post_abi_left' => ['type' => 'number', 'label' => 'Left ABI after', 'group' => 'Hemodynamics'],
                'Final_result' => ['type' => 'multiline', 'label' => 'Final result'],
                'Recommendation' => ['type' => 'multiline', 'label' => 'Recommendation'],
                'Others' => ['type' => 'multiline', 'label' => 'Others'],
            ],
        ],
        [
            'title' => 'Complications',
            'abbr' => 'Comp',
            'fields' => [
                'has_complications' => ['type' => 'choice', 'nest' => false, 'label' => 'Procedure related complication', 'group' => 'Complications', 'options' => ['0' => 'No', '1' => 'Yes']],
                ...$compFields,
                'complication_management' => ['type' => 'multiline', 'label' => 'Management of complication', 'group' => 'Complications', 'show_if' => ['has_complications', '1']],
                'Complication' => ['type' => 'multiline', 'label' => 'Complication'],
            ],
        ],
        [
            'title' => 'Entrance / Exit',
            'abbr' => 'Ent/Exit',
            'fields' => [
                'DateOf_entrance_date' => ['type' => 'date', 'label' => 'Entrance Date'],
                'entrance_time' => ['type' => 'time', 'label' => 'Entrance Time'],
                'DateOf_exit_date' => ['type' => 'date', 'label' => 'Exit Date'],
                'exit_time' => ['type' => 'time', 'label' => 'Exit Time'],
            ],
        ],
    ],
];
