<?php

namespace App\Reports;

/**
 * Cardiac structural intervention report. Keeps the legacy table-and-text layout when
 * structural_type is empty; otherwise writes a structured narrative with only the selected
 * procedure type's measurements.
 */
final class InterventionReport extends ProcedureReport
{
    public const PROCEDURE = 'intervention';

    protected const SUMMARY = ['Final result'];

    /**
     * Measurement fields grouped by structural type code(s).
     *
     * @var array<string, list<string>>
     */
    private const MEASUREMENT_FIELDS = [
        'av' => ['av_morphology', 'av_pre_area', 'av_post_area', 'av_pre_mean_gradient', 'av_post_mean_gradient', 'av_annulus', 'av_post_regurgitation'],
        'mv' => ['mv_pre_area', 'mv_post_area', 'mv_pre_gradient', 'mv_post_gradient', 'mv_pre_la', 'mv_post_la', 'mv_wilkins', 'mv_pre_mr', 'mv_post_mr', 'mv_clips'],
        'tv' => ['tv_pre_tr', 'tv_post_tr', 'tv_pre_rvsp', 'tv_post_rvsp'],
        'pv' => ['pv_pre_gradient', 'pv_post_gradient', 'pa_pre_mean', 'pa_post_mean', 'pa_treated_vessels'],
        'defect' => ['defect_location', 'defect_size', 'defect_stretched', 'defect_rims', 'defect_pre_qpqs', 'closure_residual_shunt'],
        'laa' => ['laa_morphology', 'laa_ostium', 'laa_depth', 'laa_thrombus', 'laa_seal'],
        'coa' => ['coa_location', 'coa_pre_diameter', 'coa_post_diameter', 'coa_pre_gradient', 'coa_post_gradient'],
        'peri' => ['peri_approach', 'peri_approach_other', 'peri_volume', 'peri_fluid', 'peri_catheter'],
    ];

    /**
     * @var array<string, list<string>>
     */
    private const GROUP_TYPES = [
        'av' => ['1', '5'],
        'mv' => ['2', '3'],
        'tv' => ['4'],
        'pv' => ['6', '14'],
        'defect' => ['7', '8', '9', '10', '11'],
        'laa' => ['12'],
        'coa' => ['13'],
        'peri' => ['15'],
    ];

    private const COMPLICATION_FIELDS = [
        'comp_vascular_access', 'comp_hematoma', 'comp_major_bleeding', 'comp_transfusion',
        'comp_tamponade', 'comp_pericardial_effusion', 'comp_dissection', 'comp_device_embolization',
        'comp_residual_shunt_pvl', 'comp_conduction_block', 'comp_pacemaker', 'comp_cva_stroke',
        'comp_tia', 'comp_coronary_obstruction', 'comp_cardiogenic_shock', 'comp_conversion_to_surgery',
        'comp_cardiac_arrest_cpr', 'comp_death',
    ];

    public function title(): string
    {
        return __('Cardiac Structural Intervention Report');
    }

    protected function buildSummary(): string
    {
        if (($final = $this->text('Final_result')) !== null) {
            return $final;
        }

        $type = $this->raw('structural_type') !== null ? $this->choiceOrOther('structural_type', 'structural_type_other') : null;
        $result = $this->resultSummary();

        return $this->join([$type, $result], ': ');
    }

    protected function build(): array
    {
        if ($this->raw('structural_type') === null) {
            return [
                self::section(__('Technical details'), [], [
                    [__('Date'), __('Time'), __('Access'), __('Type of procedure'), 'Catheter and resort'],
                    array_map(fn (string $name) => $this->text($name) ?? '', ['DateOf_date_intervention', 'time_intervention', 'Access', 'Type_Procedure', 'Catheter_resort']),
                ]),
                self::section(__('Procedure'), [
                    self::line(__('Indication for procedure'), $this->text('Indication_procedure')),
                    self::line(__('Description of procedure'), $this->text('Description_procedure')),
                    self::line(__('Final result'), $this->text('Final_result')),
                    self::line(__('Complications'), $this->text('Complications')),
                    self::line(__('Others'), $this->text('Others')),
                    self::line(__('Entrance time'), $this->dateTime('DateOf_entrance_date', 'entrance_time')),
                    self::line(__('Exit time'), $this->dateTime('DateOf_exit_date', 'exit_time')),
                ]),
            ];
        }

        $typeCode = (string) $this->raw('structural_type');

        return [
            self::section(null, [
                self::line(null, $this->introduction()),
                self::line(__('Indication for procedure'), $this->text('Indication_procedure')),
                self::line(__('Technique'), $this->technique()),
            ]),
            self::section(__('Findings'), $this->measurements($typeCode)),
            self::section(__('Intervention'), [
                self::line(__('Predilation'), $this->balloon('balloon_name', 'balloon_size', 'balloon_pressure')),
                self::line(__('Device 1'), $this->device('device1_name', 'device1_size', 'device1_details')),
                self::line(__('Device 2'), $this->device('device2_name', 'device2_size', 'device2_details')),
                self::line(__('Postdilation'), $this->balloon('post_balloon_name', 'post_balloon_size', 'post_balloon_pressure')),
                self::line(__('Medications'), $this->medications()),
                self::line(__('Description of procedure'), $this->text('Description_procedure')),
                self::line(__('Other interventions'), $this->text('other_interventions')),
                self::line(__('Access'), $this->text('Access')),
                self::line(__('Type of procedure'), $this->text('Type_Procedure')),
                self::line(__('Catheter and resort'), $this->text('Catheter_resort')),
            ]),
            self::section(null, [
                self::line(__('Result'), $this->resultSummary()),
                self::line(__('Final result'), $this->text('Final_result')),
                self::line(__('Complications'), $this->complications()),
                self::line(__('Recommendation'), $this->text('recommendation')),
                self::line(__('Others'), $this->text('Others')),
                self::line(__('Entrance'), $this->dateTime('DateOf_entrance_date', 'entrance_time')),
                self::line(__('Exit'), $this->dateTime('DateOf_exit_date', 'exit_time')),
            ]),
        ];
    }

    private function introduction(): string
    {
        $type = $this->choiceOrOther('structural_type', 'structural_type_other');
        if (! $this->is('structural_type', '99')) {
            $this->consume('structural_type_other');
        }
        $urgency = $this->text('urgency');
        $date = $this->dateTime('DateOf_date_intervention', 'time_intervention');

        $procedure = $this->join([$urgency, $type], ' ');
        $text = 'The patient is '.($this->ageAndGender() ?? 'a patient');
        if ($procedure !== '') {
            $text .= ", undergoing {$procedure}";
        }
        if ($date !== null) {
            $text .= " on {$date}";
        }

        return self::sentence($text);
    }

    private function technique(): ?string
    {
        $access = $this->yesCaptions([
            'structural_access_rt_femoral', 'structural_access_lt_femoral',
            'structural_access_rt_radial', 'structural_access_lt_radial',
            'structural_access_rt_internal_jugular', 'structural_access_lt_internal_jugular',
            'structural_access_rt_subclavian', 'structural_access_lt_subclavian',
            'structural_access_apical',
        ]);
        if ($this->yes('structural_access_other_site')) {
            $access[] = $this->text('structural_access_other') ?? $this->caption('structural_access_other_site');
        } else {
            $this->consume('structural_access_other');
        }

        $imaging = $this->yesCaptions([
            'imaging_guidance_fluoroscopy', 'imaging_guidance_tee',
            'imaging_guidance_tte', 'imaging_guidance_ice',
        ]);

        $transseptal = null;
        if ($this->yes('transseptal')) {
            $details = $this->text('transseptal_details');
            $transseptal = 'transseptal puncture'.($details !== null ? " ({$details})" : '');
        } elseif ($this->is('transseptal', '0')) {
            $this->consume('transseptal_details');
            $transseptal = 'no transseptal puncture';
        } else {
            $this->consume('transseptal_details');
        }

        $contrastAgent = $this->choiceOrOther('contrast_agent', 'contrast_agent_other');
        if (! $this->is('contrast_agent', '99')) {
            $this->consume('contrast_agent_other');
        }
        $contrastVolume = $this->text('contrast_volume');
        $contrast = $contrastAgent !== null || $contrastVolume !== null
            ? 'contrast: '.$this->join([$contrastAgent, $contrastVolume !== null ? "{$contrastVolume} cc" : null], ' ')
            : null;

        $closure = $this->choiceOrOther('closure_device', 'closure_device_other');
        if (! $this->is('closure_device', '99')) {
            $this->consume('closure_device_other');
        }

        $parts = [
            $access !== [] ? $this->join($access).' access' : null,
            ($anesthesia = $this->text('anesthesia')) !== null ? "{$anesthesia} anesthesia" : null,
            $imaging !== [] ? 'imaging guidance: '.$this->join($imaging) : null,
            ($sheath = $this->text('sheath_catheters')) !== null ? "sheath/catheters: {$sheath}" : null,
            $transseptal,
            $contrast,
            ($dose = $this->text('fluoro_dose')) !== null ? "fluoroscopy dose {$dose} mGy" : null,
            ($time = $this->text('fluoro_time')) !== null ? "fluoroscopy time {$time} min" : null,
            $closure !== null ? "closure: {$closure}" : null,
        ];

        $text = $this->join($parts);

        return $text !== '' ? ucfirst($text).'.' : null;
    }

    /**
     * @return list<array{label: string|null, text: string}|null>
     */
    private function measurements(string $typeCode): array
    {
        $activeGroup = null;
        foreach (self::GROUP_TYPES as $group => $codes) {
            if (in_array($typeCode, $codes, true)) {
                $activeGroup = $group;
            } else {
                $this->consume(...self::MEASUREMENT_FIELDS[$group]);
            }
        }

        return match ($activeGroup) {
            'av' => [
                self::line('Aortic valve morphology', $this->text('av_morphology')),
                self::line('Aortic valve area', $this->beforeAfter('av_pre_area', 'av_post_area', 'cm²')),
                self::line('Mean gradient', $this->beforeAfter('av_pre_mean_gradient', 'av_post_mean_gradient', 'mmHg')),
                self::line('Annulus diameter', $this->withUnit('av_annulus', 'mm')),
                self::line('Post-procedure aortic regurgitation', $this->text('av_post_regurgitation')),
            ],
            'mv' => [
                self::line('Mitral valve area', $this->beforeAfter('mv_pre_area', 'mv_post_area', 'cm²')),
                self::line('Mean gradient', $this->beforeAfter('mv_pre_gradient', 'mv_post_gradient', 'mmHg')),
                self::line('LA mean pressure', $this->beforeAfter('mv_pre_la', 'mv_post_la', 'mmHg')),
                self::line('Wilkins score', $this->text('mv_wilkins')),
                self::line('Mitral regurgitation', $this->beforeAfter('mv_pre_mr', 'mv_post_mr')),
                self::line('Number of clips', $this->text('mv_clips')),
            ],
            'tv' => [
                self::line('Tricuspid regurgitation', $this->beforeAfter('tv_pre_tr', 'tv_post_tr')),
                self::line('RV systolic pressure', $this->beforeAfter('tv_pre_rvsp', 'tv_post_rvsp', 'mmHg')),
            ],
            'pv' => [
                self::line('Pulmonary valve gradient', $this->beforeAfter('pv_pre_gradient', 'pv_post_gradient', 'mmHg')),
                self::line('PA mean pressure', $this->beforeAfter('pa_pre_mean', 'pa_post_mean', 'mmHg')),
                self::line('Treated pulmonary artery segments', $this->text('pa_treated_vessels')),
            ],
            'defect' => [
                self::line('Defect location', $this->text('defect_location')),
                self::line('Defect size', $this->withUnit('defect_size', 'mm')),
                self::line('Stretched diameter', $this->withUnit('defect_stretched', 'mm')),
                self::line('Rims', $this->text('defect_rims')),
                self::line('Qp/Qs before', $this->text('defect_pre_qpqs')),
                self::line('Residual shunt', $this->text('closure_residual_shunt')),
            ],
            'laa' => [
                self::line('LAA morphology', $this->text('laa_morphology')),
                self::line('Ostium', $this->withUnit('laa_ostium', 'mm')),
                self::line('Depth', $this->withUnit('laa_depth', 'mm')),
                self::line('LAA thrombus seen on imaging', $this->text('laa_thrombus')),
                self::line('Residual leak', $this->text('laa_seal')),
            ],
            'coa' => [
                self::line('Location', $this->text('coa_location')),
                self::line('Minimum diameter', $this->beforeAfter('coa_pre_diameter', 'coa_post_diameter', 'mm')),
                self::line('Gradient', $this->beforeAfter('coa_pre_gradient', 'coa_post_gradient', 'mmHg')),
            ],
            'peri' => $this->pericardiocentesisMeasurements(),
            default => [],
        };
    }

    /**
     * @return list<array{label: string|null, text: string}|null>
     */
    private function pericardiocentesisMeasurements(): array
    {
        $approach = $this->choiceOrOther('peri_approach', 'peri_approach_other');
        if (! $this->is('peri_approach', '99')) {
            $this->consume('peri_approach_other');
        }

        return [
            self::line('Approach', $approach),
            self::line('Fluid removed', $this->withUnit('peri_volume', 'mL')),
            self::line('Fluid appearance', $this->text('peri_fluid')),
            self::line('Drainage catheter left in place', $this->text('peri_catheter')),
        ];
    }

    private function balloon(string $name, string $size, string $pressure): ?string
    {
        return $this->join([
            $this->text($name),
            $this->text($size),
            $this->withUnit($pressure, 'atm'),
        ]) ?: null;
    }

    private function device(string $name, string $size, string $details): ?string
    {
        return $this->join([
            $this->text($name),
            $this->text($size),
            $this->text($details),
        ]) ?: null;
    }

    private function medications(): ?string
    {
        $parts = $this->yesCaptions(['med_aspirin', 'med_heparin', 'med_clopidogrel', 'med_anticoagulant', 'med_protamine']);
        $parts[] = ($dose = $this->text('heparin_dose')) !== null ? "Heparin {$dose} IU" : null;

        return $this->join($parts) ?: null;
    }

    private function resultSummary(): ?string
    {
        $result = $this->text('procedure_result');
        if ($this->is('procedure_result', '3')) {
            $reason = $this->text('failure_reason');

            return $result.($reason !== null ? " ({$reason})" : '');
        }
        $this->consume('failure_reason');

        return $result;
    }

    private function complications(): ?string
    {
        $parts = [];

        if ($this->yes('has_complications')) {
            $parts = $this->yesCaptions(self::COMPLICATION_FIELDS);
            if ($management = $this->text('complication_management')) {
                $parts[] = $management;
            }
            if ($parts === []) {
                $parts[] = __('Yes');
            }
        } elseif ($this->is('has_complications', '0')) {
            $this->consume(...self::COMPLICATION_FIELDS, ...['complication_management']);
            $parts[] = __('No complication.');
        } else {
            $this->consume(...self::COMPLICATION_FIELDS, ...['complication_management']);
        }

        $parts[] = $this->text('Complications');

        return $this->join($parts) ?: null;
    }

    private function beforeAfter(string $pre, string $post, string $unit = ''): ?string
    {
        $a = $this->withUnit($pre, $unit);
        $b = $this->withUnit($post, $unit);

        if ($a !== null && $b !== null) {
            return "{$a} → {$b}";
        }
        if ($a !== null) {
            return "before {$a}";
        }
        if ($b !== null) {
            return "after {$b}";
        }

        return null;
    }

    private function withUnit(string $name, string $unit): ?string
    {
        $value = $this->text($name);

        return $value === null ? null : ($unit !== '' ? "{$value} {$unit}" : $value);
    }
}
