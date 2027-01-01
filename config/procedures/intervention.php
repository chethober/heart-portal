<?php

/*
|--------------------------------------------------------------------------
| Cardiac Structural Intervention fields
|--------------------------------------------------------------------------
|
| Originally generated from the heart system's intervention.html form and
| extended with structured structural-intervention tabs and measurements.
| The list drives the intervention_studies migration, validation, mass
| assignment, the form and the report.
|
| Existing column names match heart's intervention table so legacy data can
| be imported and preserved as is. "show_if" shows a field only while another
| field has the given value (the server clears hidden show_if values).
| "display_if" hides a field in the UI without clearing saved values.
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

$mrOptions = [
    '1' => 'None',
    '2' => 'Mild',
    '3' => 'Moderate',
    '4' => 'Severe',
];

$trOptions = [
    '1' => 'None',
    '2' => 'Mild',
    '3' => 'Moderate',
    '4' => 'Severe',
    '5' => 'Massive',
    '6' => 'Torrential',
];

$arOptions = [
    '1' => 'None',
    '2' => 'Trace',
    '3' => 'Mild',
    '4' => 'Moderate',
    '5' => 'Severe',
];

$shuntOptions = [
    '1' => 'None',
    '2' => 'Trivial',
    '3' => 'Small',
    '4' => 'Moderate',
    '5' => 'Large',
];

$compLabels = [
    'comp_vascular_access' => 'Vascular access complication',
    'comp_hematoma' => 'Hematoma',
    'comp_major_bleeding' => 'Major bleeding',
    'comp_transfusion' => 'Transfusion',
    'comp_tamponade' => 'Tamponade',
    'comp_pericardial_effusion' => 'Pericardial effusion',
    'comp_dissection' => 'Dissection',
    'comp_device_embolization' => 'Device embolization or malposition',
    'comp_residual_shunt_pvl' => 'Residual shunt or paravalvular leak',
    'comp_conduction_block' => 'New conduction block',
    'comp_pacemaker' => 'Need for permanent pacemaker',
    'comp_cva_stroke' => 'CVA / stroke',
    'comp_tia' => 'TIA',
    'comp_coronary_obstruction' => 'Coronary obstruction',
    'comp_cardiogenic_shock' => 'Cardiogenic shock',
    'comp_conversion_to_surgery' => 'Conversion to surgery',
    'comp_cardiac_arrest_cpr' => 'Cardiac arrest requiring CPR',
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
    'label' => 'Cardiac Structural Intervention',
    'date_field' => 'DateOf_date_intervention',
    'disclosure_groups' => ['Previous free-text details'],
    'disclosure_bars' => [
        ['pre dilatation', 'device 1', 'device 2', 'post dilatation'],
    ],
    'one_row_groups' => ['pre dilatation', 'device 1', 'device 2', 'post dilatation'],
    'sections' => [
        [
            'title' => 'Procedure',
            'fields' => [
                'DateOf_date_intervention' => ['type' => 'date', 'label' => 'تاریخ گزارش مداخله ساختاری قلب', 'group' => 'Technical detail'],
                'time_intervention' => ['type' => 'time', 'label' => 'ساعت گزارش مداخله ساختاری قلب', 'group' => 'Technical detail'],
                'structural_type' => ['type' => 'choice', 'widget' => 'dropdown', 'nest' => false, 'label' => 'Type of structural intervention', 'group' => 'Technical detail', 'options' => [
                    '1' => 'TAVI',
                    '2' => 'PTMC (percutaneous mitral commissurotomy)',
                    '3' => 'mitral TEER',
                    '4' => 'tricuspid intervention',
                    '5' => 'balloon aortic valvuloplasty',
                    '6' => 'balloon pulmonary valvuloplasty',
                    '7' => 'ASD closure',
                    '8' => 'PFO closure',
                    '9' => 'VSD closure',
                    '10' => 'PDA closure',
                    '11' => 'paravalvular leak closure',
                    '12' => 'left atrial appendage closure',
                    '13' => 'aortic coarctation intervention',
                    '14' => 'PTPA',
                    '15' => 'pericardiocentesis',
                    '99' => 'other',
                ]],
                'structural_type_other' => ['type' => 'text', 'label' => 'Other structural intervention', 'group' => 'Technical detail', 'show_if' => ['structural_type', '99'], 'nest' => false],
                'urgency' => ['type' => 'choice', 'label' => 'Status', 'group' => 'Procedure', 'options' => ['1' => 'Elective', '2' => 'Urgent', '3' => 'Emergent']],
                'Indication_procedure' => ['type' => 'multiline', 'label' => 'Indication for procedure', 'group' => 'Procedure'],
                'structural_access_rt_femoral' => $multi('RT femoral', 'Access and imaging', 'Access site'),
                'structural_access_lt_femoral' => $multi('LT femoral', 'Access and imaging', 'Access site'),
                'structural_access_rt_radial' => $multi('RT radial', 'Access and imaging', 'Access site'),
                'structural_access_lt_radial' => $multi('LT radial', 'Access and imaging', 'Access site'),
                'structural_access_rt_internal_jugular' => $multi('RT internal jugular', 'Access and imaging', 'Access site'),
                'structural_access_lt_internal_jugular' => $multi('LT internal jugular', 'Access and imaging', 'Access site'),
                'structural_access_rt_subclavian' => $multi('RT subclavian', 'Access and imaging', 'Access site'),
                'structural_access_lt_subclavian' => $multi('LT subclavian', 'Access and imaging', 'Access site'),
                'structural_access_apical' => $multi('apical', 'Access and imaging', 'Access site'),
                'structural_access_other_site' => $multi('other', 'Access and imaging', 'Access site'),
                'structural_access_other' => ['type' => 'text', 'label' => 'Other access site', 'group' => 'Access and imaging', 'show_if' => ['structural_access_other_site', '1'], 'nest' => false],
                'anesthesia' => ['type' => 'choice', 'label' => 'Anesthesia', 'group' => 'Access and imaging', 'options' => ['1' => 'Local', '2' => 'Conscious sedation', '3' => 'General']],
                'imaging_guidance_fluoroscopy' => $multi('Fluoroscopy', 'Access and imaging', 'Imaging guidance'),
                'imaging_guidance_tee' => $multi('TEE', 'Access and imaging', 'Imaging guidance'),
                'imaging_guidance_tte' => $multi('TTE', 'Access and imaging', 'Imaging guidance'),
                'imaging_guidance_ice' => $multi('ICE', 'Access and imaging', 'Imaging guidance'),
                'sheath_catheters' => ['type' => 'text', 'label' => 'Sheath(s) and catheters (size in Fr)', 'group' => 'Access and imaging'],
                'transseptal' => ['type' => 'choice', 'nest' => false, 'label' => 'Transseptal puncture', 'group' => 'Access and imaging', 'options' => ['0' => 'No', '1' => 'Yes']],
                'transseptal_details' => ['type' => 'text', 'label' => 'Transseptal needle / sheath', 'group' => 'Access and imaging', 'show_if' => ['transseptal', '1'], 'nest' => false],
                'contrast_agent' => ['type' => 'choice', 'widget' => 'dropdown', 'label' => 'Contrast Agent', 'group' => 'Contrast and fluoroscopy', 'options' => ['1' => 'visipaque', '2' => 'ultravist', '3' => 'umnipague', '99' => 'other']],
                'contrast_agent_other' => ['type' => 'text', 'label' => 'Other contrast agent', 'group' => 'Contrast and fluoroscopy', 'show_if' => ['contrast_agent', '99'], 'nest' => false],
                'contrast_volume' => ['type' => 'number', 'label' => 'contrast volume(cc)', 'group' => 'Contrast and fluoroscopy'],
                'fluoro_dose' => ['type' => 'number', 'label' => 'fluro dose(mGy)', 'group' => 'Contrast and fluoroscopy'],
                'fluoro_time' => ['type' => 'number', 'label' => 'Fluoroscopy time (min)', 'group' => 'Contrast and fluoroscopy'],
                'med_aspirin' => $multi('Aspirin', 'procedure medication', 'Medications'),
                'med_heparin' => $multi('Heparin', 'procedure medication', 'Medications'),
                'med_clopidogrel' => $multi('Clopidogrel', 'procedure medication', 'Medications'),
                'med_anticoagulant' => $multi('Anticoagulation', 'procedure medication', 'Medications'),
                'med_protamine' => $multi('Protamine', 'procedure medication', 'Medications'),
                'heparin_dose' => ['type' => 'number', 'label' => 'Heparin dose (IU)', 'group' => 'procedure medication'],
                'closure_device' => ['type' => 'choice', 'widget' => 'dropdown', 'label' => 'Access closure', 'group' => 'Closure', 'options' => $closureOptions],
                'closure_device_other' => ['type' => 'text', 'label' => 'Other access closure', 'group' => 'Closure', 'show_if' => ['closure_device', '99'], 'nest' => false],
                'Access' => ['type' => 'text', 'label' => 'Access', 'group' => 'Previous free-text details'],
                'Type_Procedure' => ['type' => 'text', 'label' => 'Type of Procedure', 'group' => 'Previous free-text details'],
                'Catheter_resort' => ['type' => 'multiline', 'label' => 'Catheter and resort', 'group' => 'Previous free-text details'],
            ],
        ],
        [
            'title' => 'Structural intervention',
            'fields' => [
                // Aortic valve / TAVI (1, 5)
                'av_morphology' => ['type' => 'choice', 'label' => 'Aortic valve morphology', 'group' => 'Aortic valve / TAVI', 'display_if' => ['structural_type', ['1', '5']], 'options' => ['1' => 'Tricuspid', '2' => 'Bicuspid', '3' => 'Prosthetic (valve-in-valve)']],
                'av_pre_area' => ['type' => 'number', 'label' => 'Aortic valve area before (cm²)', 'group' => 'Aortic valve / TAVI', 'display_if' => ['structural_type', ['1', '5']]],
                'av_post_area' => ['type' => 'number', 'label' => 'Aortic valve area after (cm²)', 'group' => 'Aortic valve / TAVI', 'display_if' => ['structural_type', ['1', '5']]],
                'av_pre_mean_gradient' => ['type' => 'number', 'label' => 'Mean gradient before (mmHg)', 'group' => 'Aortic valve / TAVI', 'display_if' => ['structural_type', ['1', '5']]],
                'av_post_mean_gradient' => ['type' => 'number', 'label' => 'Mean gradient after (mmHg)', 'group' => 'Aortic valve / TAVI', 'display_if' => ['structural_type', ['1', '5']]],
                'av_annulus' => ['type' => 'number', 'label' => 'Annulus diameter (mm)', 'group' => 'Aortic valve / TAVI', 'display_if' => ['structural_type', ['1', '5']]],
                'av_post_regurgitation' => ['type' => 'choice', 'label' => 'Post-procedure aortic regurgitation', 'group' => 'Aortic valve / TAVI', 'display_if' => ['structural_type', ['1', '5']], 'options' => $arOptions],
                // Mitral valve (2, 3)
                'mv_pre_area' => ['type' => 'number', 'label' => 'Mitral valve area before (cm²)', 'group' => 'Mitral valve', 'display_if' => ['structural_type', ['2', '3']]],
                'mv_post_area' => ['type' => 'number', 'label' => 'Mitral valve area after (cm²)', 'group' => 'Mitral valve', 'display_if' => ['structural_type', ['2', '3']]],
                'mv_pre_gradient' => ['type' => 'number', 'label' => 'Mean gradient before (mmHg)', 'group' => 'Mitral valve', 'display_if' => ['structural_type', ['2', '3']]],
                'mv_post_gradient' => ['type' => 'number', 'label' => 'Mean gradient after (mmHg)', 'group' => 'Mitral valve', 'display_if' => ['structural_type', ['2', '3']]],
                'mv_pre_la' => ['type' => 'number', 'label' => 'LA mean pressure before (mmHg)', 'group' => 'Mitral valve', 'display_if' => ['structural_type', ['2', '3']]],
                'mv_post_la' => ['type' => 'number', 'label' => 'LA mean pressure after (mmHg)', 'group' => 'Mitral valve', 'display_if' => ['structural_type', ['2', '3']]],
                'mv_wilkins' => ['type' => 'number', 'label' => 'Wilkins score', 'group' => 'Mitral valve', 'display_if' => ['structural_type', ['2', '3']]],
                'mv_pre_mr' => ['type' => 'choice', 'label' => 'Mitral regurgitation before', 'group' => 'Mitral valve', 'display_if' => ['structural_type', ['2', '3']], 'options' => $mrOptions],
                'mv_post_mr' => ['type' => 'choice', 'label' => 'Mitral regurgitation after', 'group' => 'Mitral valve', 'display_if' => ['structural_type', ['2', '3']], 'options' => $mrOptions],
                'mv_clips' => ['type' => 'number', 'label' => 'Number of clips', 'group' => 'Mitral valve', 'display_if' => ['structural_type', ['2', '3']]],
                // Tricuspid valve (4)
                'tv_pre_tr' => ['type' => 'choice', 'label' => 'Tricuspid regurgitation before', 'group' => 'Tricuspid valve', 'display_if' => ['structural_type', '4'], 'options' => $trOptions],
                'tv_post_tr' => ['type' => 'choice', 'label' => 'Tricuspid regurgitation after', 'group' => 'Tricuspid valve', 'display_if' => ['structural_type', '4'], 'options' => $trOptions],
                'tv_pre_rvsp' => ['type' => 'number', 'label' => 'RV systolic pressure before (mmHg)', 'group' => 'Tricuspid valve', 'display_if' => ['structural_type', '4']],
                'tv_post_rvsp' => ['type' => 'number', 'label' => 'RV systolic pressure after (mmHg)', 'group' => 'Tricuspid valve', 'display_if' => ['structural_type', '4']],
                // Pulmonary (6, 14)
                'pv_pre_gradient' => ['type' => 'number', 'label' => 'Pulmonary valve gradient before (mmHg)', 'group' => 'Pulmonary', 'display_if' => ['structural_type', ['6', '14']]],
                'pv_post_gradient' => ['type' => 'number', 'label' => 'Pulmonary valve gradient after (mmHg)', 'group' => 'Pulmonary', 'display_if' => ['structural_type', ['6', '14']]],
                'pa_pre_mean' => ['type' => 'number', 'label' => 'PA mean pressure before (mmHg)', 'group' => 'Pulmonary', 'display_if' => ['structural_type', ['6', '14']]],
                'pa_post_mean' => ['type' => 'number', 'label' => 'PA mean pressure after (mmHg)', 'group' => 'Pulmonary', 'display_if' => ['structural_type', ['6', '14']]],
                'pa_treated_vessels' => ['type' => 'text', 'label' => 'Treated pulmonary artery segments', 'group' => 'Pulmonary', 'display_if' => ['structural_type', ['6', '14']]],
                // Defect closure (7, 8, 9, 10, 11)
                'defect_location' => ['type' => 'text', 'label' => 'Defect location', 'group' => 'Defect closure', 'display_if' => ['structural_type', ['7', '8', '9', '10', '11']]],
                'defect_size' => ['type' => 'number', 'label' => 'Defect size (mm)', 'group' => 'Defect closure', 'display_if' => ['structural_type', ['7', '8', '9', '10', '11']]],
                'defect_stretched' => ['type' => 'number', 'label' => 'Stretched diameter (mm)', 'group' => 'Defect closure', 'display_if' => ['structural_type', ['7', '8', '9', '10', '11']]],
                'defect_rims' => ['type' => 'text', 'label' => 'Rims', 'group' => 'Defect closure', 'display_if' => ['structural_type', ['7', '8', '9', '10', '11']]],
                'defect_pre_qpqs' => ['type' => 'number', 'label' => 'Qp/Qs before', 'group' => 'Defect closure', 'display_if' => ['structural_type', ['7', '8', '9', '10', '11']]],
                'closure_residual_shunt' => ['type' => 'choice', 'label' => 'Residual shunt', 'group' => 'Defect closure', 'display_if' => ['structural_type', ['7', '8', '9', '10', '11']], 'options' => $shuntOptions],
                // Left atrial appendage (12)
                'laa_morphology' => ['type' => 'choice', 'widget' => 'dropdown', 'label' => 'LAA morphology', 'group' => 'Left atrial appendage', 'display_if' => ['structural_type', '12'], 'options' => ['1' => 'Chicken wing', '2' => 'Windsock', '3' => 'Cauliflower', '4' => 'Cactus']],
                'laa_ostium' => ['type' => 'number', 'label' => 'Ostium (mm)', 'group' => 'Left atrial appendage', 'display_if' => ['structural_type', '12']],
                'laa_depth' => ['type' => 'number', 'label' => 'Depth (mm)', 'group' => 'Left atrial appendage', 'display_if' => ['structural_type', '12']],
                'laa_thrombus' => ['type' => 'choice', 'label' => 'LAA thrombus seen on imaging', 'group' => 'Left atrial appendage', 'display_if' => ['structural_type', '12'], 'options' => ['0' => 'No', '1' => 'Yes']],
                'laa_seal' => ['type' => 'choice', 'label' => 'Residual leak', 'group' => 'Left atrial appendage', 'display_if' => ['structural_type', '12'], 'options' => ['1' => 'None', '2' => '≤ 5 mm', '3' => '> 5 mm']],
                // Coarctation (13)
                'coa_location' => ['type' => 'text', 'label' => 'Location', 'group' => 'Coarctation', 'display_if' => ['structural_type', '13']],
                'coa_pre_diameter' => ['type' => 'number', 'label' => 'Minimum diameter before (mm)', 'group' => 'Coarctation', 'display_if' => ['structural_type', '13']],
                'coa_post_diameter' => ['type' => 'number', 'label' => 'Minimum diameter after (mm)', 'group' => 'Coarctation', 'display_if' => ['structural_type', '13']],
                'coa_pre_gradient' => ['type' => 'number', 'label' => 'Gradient before (mmHg)', 'group' => 'Coarctation', 'display_if' => ['structural_type', '13']],
                'coa_post_gradient' => ['type' => 'number', 'label' => 'Gradient after (mmHg)', 'group' => 'Coarctation', 'display_if' => ['structural_type', '13']],
                // Pericardiocentesis (15)
                'peri_approach' => ['type' => 'choice', 'widget' => 'dropdown', 'label' => 'Approach', 'group' => 'Pericardiocentesis', 'display_if' => ['structural_type', '15'], 'options' => ['1' => 'Subxiphoid', '2' => 'Apical', '3' => 'Parasternal', '99' => 'other']],
                'peri_approach_other' => ['type' => 'text', 'label' => 'Other approach', 'group' => 'Pericardiocentesis', 'display_if' => ['structural_type', '15'], 'show_if' => ['peri_approach', '99'], 'nest' => false],
                'peri_volume' => ['type' => 'number', 'label' => 'Fluid removed (mL)', 'group' => 'Pericardiocentesis', 'display_if' => ['structural_type', '15']],
                'peri_fluid' => ['type' => 'text', 'label' => 'Fluid appearance', 'group' => 'Pericardiocentesis', 'display_if' => ['structural_type', '15']],
                'peri_catheter' => ['type' => 'choice', 'label' => 'Drainage catheter left in place', 'group' => 'Pericardiocentesis', 'display_if' => ['structural_type', '15'], 'options' => ['0' => 'No', '1' => 'Yes']],
                // Disclosure bar: pre dilatation, device 1, device 2, post dilatation
                'balloon_name' => ['type' => 'text', 'label' => 'Balloon name', 'group' => 'pre dilatation'],
                'balloon_size' => ['type' => 'text', 'label' => 'Balloon size', 'group' => 'pre dilatation'],
                'balloon_pressure' => ['type' => 'number', 'label' => 'Balloon pressure (atm)', 'group' => 'pre dilatation'],
                'device1_name' => ['type' => 'text', 'label' => 'Device name', 'group' => 'device 1'],
                'device1_size' => ['type' => 'text', 'label' => 'Device size', 'group' => 'device 1'],
                'device1_details' => ['type' => 'text', 'label' => 'Deployment details', 'group' => 'device 1'],
                'device2_name' => ['type' => 'text', 'label' => 'Device name', 'group' => 'device 2'],
                'device2_size' => ['type' => 'text', 'label' => 'Device size', 'group' => 'device 2'],
                'device2_details' => ['type' => 'text', 'label' => 'Deployment details', 'group' => 'device 2'],
                'post_balloon_name' => ['type' => 'text', 'label' => 'Balloon name', 'group' => 'post dilatation'],
                'post_balloon_size' => ['type' => 'text', 'label' => 'Balloon size', 'group' => 'post dilatation'],
                'post_balloon_pressure' => ['type' => 'number', 'label' => 'Balloon pressure (atm)', 'group' => 'post dilatation'],
                // End of tab
                'Description_procedure' => ['type' => 'multiline', 'label' => 'Description of procedure'],
                'other_interventions' => ['type' => 'text', 'label' => 'other interventions'],
            ],
        ],
        [
            'title' => 'Result',
            'fields' => [
                'procedure_result' => ['type' => 'choice', 'label' => 'Result', 'options' => ['1' => 'Successful', '2' => 'Partially successful', '3' => 'Unsuccessful']],
                'failure_reason' => ['type' => 'text', 'label' => 'Reason for unsuccessful intervention', 'show_if' => ['procedure_result', '3']],
                'Final_result' => ['type' => 'multiline', 'label' => 'Final result'],
                'recommendation' => ['type' => 'multiline', 'label' => 'Recommendation'],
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
                'Complications' => ['type' => 'multiline', 'label' => 'Complications'],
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
