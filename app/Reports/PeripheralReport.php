<?php

namespace App\Reports;

use App\Support\Procedures;

/**
 * Peripheral angiography and intervention report. Keeps the legacy table-and-text layout when
 * none of the structured fields is filled (ignoring default Auto description_mode); otherwise
 * writes a narrative covering angiography findings and up to three intervention territories.
 */
final class PeripheralReport extends ProcedureReport
{
    public const PROCEDURE = 'peripheral';

    protected const SUMMARY = ['Final result'];

    private const TERRITORIES = ['t1', 't2', 't3'];

    private const LEGACY_FIELDS = [
        'DateOf_date_peripheral', 'time_peripheral', 'contrast', 'Volume', 'Access', 'Catheter',
        'vessels', 'Indication_procedure', 'Description_procedure', 'Final_result',
        'Recommendation', 'Complication', 'Others', 'DateOf_entrance_date', 'entrance_time',
        'DateOf_exit_date', 'exit_time',
    ];

    private const INDICATION_FIELDS = [
        'ind_claudication', 'ind_rest_pain', 'ind_tissue_loss', 'ind_acute_limb_ischemia',
        'ind_uncontrolled_hypertension', 'ind_renal_artery_stenosis', 'ind_tia_stroke',
        'ind_carotid_stenosis', 'ind_dialysis_access_dysfunction', 'ind_aneurysm',
    ];

    private const EXAMINED_FIELDS = [
        'examined_territories_aortoiliac', 'examined_territories_right_lower_limb',
        'examined_territories_left_lower_limb', 'examined_territories_carotid',
        'examined_territories_right_upper_limb', 'examined_territories_left_upper_limb',
        'examined_territories_renal', 'examined_territories_mesenteric',
        'examined_territories_venous', 'examined_territories_dialysis_access',
    ];

    private const COMPLICATION_FIELDS = [
        'comp_flow_limiting_dissection', 'comp_vessel_perforation', 'comp_vessel_rupture',
        'comp_distal_embolization', 'comp_acute_occlusion', 'comp_stent_thrombosis_migration',
        'comp_access_site_hematoma', 'comp_pseudoaneurysm', 'comp_retroperitoneal_bleeding',
        'comp_major_bleeding', 'comp_transfusion', 'comp_cva_stroke', 'comp_tia',
        'comp_contrast_kidney_injury', 'comp_emergency_surgery', 'comp_death',
    ];

    public function title(): string
    {
        return __('Peripheral Angiography Report');
    }

    protected function buildSummary(): string
    {
        if (($final = $this->text('Final_result')) !== null) {
            return $final;
        }

        $lines = [];
        foreach (self::TERRITORIES as $t) {
            if (! $this->hasActiveRegion($t)) {
                continue;
            }
            $label = $this->territoryLabel($t);
            $result = $this->territoryResult($t);
            if ($label !== null && $result !== null) {
                $lines[] = "{$label}: {$result}";
            } elseif ($label !== null) {
                $lines[] = $label;
            }
        }

        return implode("\n", $lines);
    }

    protected function build(): array
    {
        if (! $this->hasStructuredData()) {
            $this->consume('t1_description_mode', 't2_description_mode', 't3_description_mode');

            return [
                self::section(__('Technical details'), [], [
                    [__('Date'), __('Time'), __('Contrast'), __('Volume'), __('Access'), __('Catheter'), __('Vessels')],
                    array_map(fn (string $name) => $this->text($name) ?? '', ['DateOf_date_peripheral', 'time_peripheral', 'contrast', 'Volume', 'Access', 'Catheter', 'vessels']),
                ]),
                self::section(__('Procedure'), [
                    self::line(__('Indication for procedure'), $this->text('Indication_procedure')),
                    self::line(__('Description of procedure'), $this->text('Description_procedure')),
                    self::line(__('Final result'), $this->text('Final_result')),
                    self::line(__('Recommendation'), $this->text('Recommendation')),
                    self::line(__('Complication'), $this->text('Complication')),
                    self::line(__('Others'), $this->text('Others')),
                    self::line(__('Entrance time'), $this->dateTime('DateOf_entrance_date', 'entrance_time')),
                    self::line(__('Exit time'), $this->dateTime('DateOf_exit_date', 'exit_time')),
                ]),
            ];
        }

        $sections = [
            self::section(null, [
                self::line(null, $this->introduction()),
                self::line(__('Indication for procedure'), $this->indications()),
                self::line(__('Technique'), $this->technique()),
                self::line(__('Medications'), $this->medications()),
            ]),
            self::section(__('Findings'), [
                self::line(__('Examined territories'), $this->join($this->yesCaptions(self::EXAMINED_FIELDS)) ?: null),
                self::line(__('Vessels'), $this->text('vessels')),
                self::line(__('Distal runoff'), $this->distalRunoff()),
                self::line(__('Description of procedure'), $this->text('Description_procedure')),
            ]),
        ];

        foreach (self::TERRITORIES as $t) {
            $this->consume("{$t}_description_mode");
            if (! $this->hasActiveRegion($t)) {
                $this->consumeTerritory($t);

                continue;
            }
            $sections[] = self::section(
                __('Peripheral intervention on :territory', ['territory' => $this->territoryLabel($t) ?? $t]),
                $this->intervention($t),
            );
        }

        $sections[] = self::section(null, [
            self::line(__('ABI'), $this->abi()),
            self::line(__('Final result'), $this->text('Final_result')),
            self::line(__('Complications'), $this->complications()),
            self::line(__('Recommendation'), $this->text('Recommendation')),
            self::line(__('Others'), $this->text('Others')),
            self::line(__('Entrance'), $this->dateTime('DateOf_entrance_date', 'entrance_time')),
            self::line(__('Exit'), $this->dateTime('DateOf_exit_date', 'exit_time')),
        ]);

        return $sections;
    }

    private function hasStructuredData(): bool
    {
        $legacy = array_flip(self::LEGACY_FIELDS);
        $modes = array_flip(array_map(fn (string $t) => "{$t}_description_mode", self::TERRITORIES));

        foreach (array_keys(Procedures::fields(self::PROCEDURE)) as $name) {
            if (isset($legacy[$name])) {
                continue;
            }
            $value = $this->raw($name);
            if ($value === null || $value === false) {
                continue;
            }
            if (isset($modes[$name]) && (string) $value === 'auto') {
                continue;
            }

            return true;
        }

        return false;
    }

    private function introduction(): string
    {
        $urgency = $this->text('urgency');
        $date = $this->dateTime('DateOf_date_peripheral', 'time_peripheral');

        $text = 'The patient is '.($this->ageAndGender() ?? 'a patient');
        if ($urgency !== null) {
            $text .= ", {$urgency} peripheral procedure";
        }
        if ($date !== null) {
            $text .= " on {$date}";
        }

        return self::sentence($text);
    }

    private function indications(): ?string
    {
        $parts = $this->yesCaptions(self::INDICATION_FIELDS);
        $parts[] = $this->text('Indication_procedure');

        return $this->join($parts) ?: null;
    }

    private function technique(): ?string
    {
        $arterial = $this->choiceOrOther('arterial_access', 'arterial_access_other');
        if (! $this->is('arterial_access', '99')) {
            $this->consume('arterial_access_other');
        }
        $closure = $this->choiceOrOther('closure_device', 'closure_device_other');
        if (! $this->is('closure_device', '99')) {
            $this->consume('closure_device_other');
        }
        $contrast = $this->text('contrast');
        $volume = $this->text('Volume');

        $parts = [
            $arterial !== null ? "{$arterial} arterial access" : null,
            ($venous = $this->text('venous_access')) !== null ? "venous/other access: {$venous}" : null,
            ($legacyAccess = $this->text('Access')) !== null ? "access: {$legacyAccess}" : null,
            ($sheath = $this->text('sheath_size')) !== null ? "sheath {$sheath} Fr" : null,
            ($catheter = $this->text('Catheter')) !== null ? "catheter: {$catheter}" : null,
            $contrast !== null || $volume !== null ? 'contrast: '.$this->join([$contrast, $volume], ' ') : null,
            ($dose = $this->text('fluoro_dose')) !== null ? "fluoroscopy dose {$dose} mGy" : null,
            ($time = $this->text('fluoro_time')) !== null ? "fluoroscopy time {$time} min" : null,
            $closure !== null ? "closure: {$closure}" : null,
        ];

        $text = $this->join($parts);

        return $text !== '' ? ucfirst($text).'.' : null;
    }

    private function medications(): ?string
    {
        $parts = $this->yesCaptions(['med_aspirin', 'med_heparin', 'med_clopidogrel', 'med_thrombolytic', 'med_iv_tng']);
        $parts[] = ($dose = $this->text('heparin_dose')) !== null ? "Heparin {$dose} IU" : null;

        return $this->join($parts) ?: null;
    }

    private function distalRunoff(): ?string
    {
        return $this->join([
            ($right = $this->text('runoff_right')) !== null ? "right {$right}" : null,
            ($left = $this->text('runoff_left')) !== null ? "left {$left}" : null,
        ]) ?: null;
    }

    private function hasActiveRegion(string $t): bool
    {
        $region = $this->raw("{$t}_region");

        return $region !== null && (string) $region !== '0';
    }

    private function territoryLabel(string $t): ?string
    {
        $region = $this->choiceOrOther("{$t}_region", "{$t}_region_other");
        if (! $this->is("{$t}_region", '99')) {
            $this->consume("{$t}_region_other");
        }
        $vessel = $this->choiceOrOther("{$t}_vessel", "{$t}_vessel_other");
        if (! $this->is("{$t}_vessel", '99')) {
            $this->consume("{$t}_vessel_other");
        }
        $side = $this->is("{$t}_side", '3') ? null : $this->text("{$t}_side");
        $this->consume("{$t}_side");

        if ($vessel !== null) {
            return $this->join([$side, $vessel], ' ');
        }

        return $this->join([$side, $region], ' ') ?: null;
    }

    private function consumeTerritory(string $t): void
    {
        $prefix = "{$t}_";
        $names = array_values(array_filter(
            array_keys(Procedures::fields(self::PROCEDURE)),
            fn (string $name) => str_starts_with($name, $prefix),
        ));
        $this->consume(...$names);
    }

    /**
     * @return list<array{label: string|null, text: string}|null>
     */
    private function intervention(string $t): array
    {
        if ($this->is("{$t}_description_mode", 'manual')) {
            $this->consume("{$t}_guiding_catheter", "{$t}_guide_wire");
            $procedureLine = self::line(__('Description of procedure'), $this->text("{$t}_description_manual"));
        } else {
            $this->consume("{$t}_description_manual");
            $tools = $this->join([
                ($catheter = $this->text("{$t}_guiding_catheter")) !== null ? "{$catheter} guiding catheter/sheath" : null,
                ($wire = $this->text("{$t}_guide_wire")) !== null ? "{$wire} guide wire" : null,
            ], ' and ');
            $procedureLine = self::line(__('Equipment'), $tools !== '' ? ucfirst($tools).'.' : null);
        }

        $lesionType = $this->choiceOrOther("{$t}_lesion_type", "{$t}_lesion_type_other");
        if (! $this->is("{$t}_lesion_type", '99')) {
            $this->consume("{$t}_lesion_type_other");
        }
        $lesion = $this->join([
            $this->text("{$t}_segment"),
            $lesionType,
            ($stenosis = $this->text("{$t}_pre_stenosis")) !== null ? "{$stenosis}% stenosis" : null,
            ($length = $this->text("{$t}_lesion_length")) !== null ? "length {$length} mm" : null,
            ($ref = $this->text("{$t}_reference_diameter")) !== null ? "reference {$ref} mm" : null,
            ($grad = $this->text("{$t}_pre_gradient")) !== null ? "gradient {$grad} mmHg" : null,
            ($calc = $this->text("{$t}_calcification")) !== null ? "{$calc} calcification" : null,
        ]);

        $thrombectomy = $this->choiceOrOther("{$t}_thrombectomy", "{$t}_thrombectomy_other");
        if (! $this->is("{$t}_thrombectomy", '99')) {
            $this->consume("{$t}_thrombectomy_other");
        }
        $thrombectomyText = $this->join([$thrombectomy, $this->text("{$t}_thrombectomy_device")]);

        $adjunct = $this->yesCaptions([
            "{$t}_adjunct_embolic_protection", "{$t}_adjunct_atherectomy", "{$t}_adjunct_ivl",
            "{$t}_adjunct_ivus", "{$t}_adjunct_crossing_device", "{$t}_adjunct_embolization_coil",
        ]);
        $adjunct[] = $this->text("{$t}_adjunct_details");

        return [
            $procedureLine,
            self::line(__('Lesion'), $lesion ?: null),
            self::line(__('Predilation'), $this->balloon($t, 'pre')),
            self::line(__('Stent 1'), $this->stent($t, 1)),
            self::line(__('Stent 2'), $this->stent($t, 2)),
            self::line(__('Stent 3'), $this->stent($t, 3)),
            self::line(__('Postdilation'), $this->balloon($t, 'post')),
            self::line(__('Thrombectomy'), $thrombectomyText ?: null),
            self::line(__('Adjunctive devices'), $this->join($adjunct) ?: null),
            self::line(__('Result'), $this->territoryResult($t)),
        ];
    }

    private function balloon(string $t, string $kind): ?string
    {
        $type = $this->choiceOrOther("{$t}_{$kind}_balloon_type", "{$t}_{$kind}_balloon_type_other");
        if (! $this->is("{$t}_{$kind}_balloon_type", '99')) {
            $this->consume("{$t}_{$kind}_balloon_type_other");
        }

        return $this->join([
            $type,
            $this->text("{$t}_{$kind}_BalloonName"),
            $this->text("{$t}_{$kind}_BalloonSize"),
            ($atm = $this->text("{$t}_{$kind}_BalloonPressure")) !== null ? "{$atm} atm" : null,
        ]) ?: null;
    }

    private function stent(string $t, int $k): ?string
    {
        $type = $this->choiceOrOther("{$t}_stent{$k}_type", "{$t}_stent{$k}_type_other");
        if (! $this->is("{$t}_stent{$k}_type", '99')) {
            $this->consume("{$t}_stent{$k}_type_other");
        }
        $location = $this->choiceOrOther("{$t}_stent{$k}_location", "{$t}_stent{$k}_location_other");
        if (! $this->is("{$t}_stent{$k}_location", '99')) {
            $this->consume("{$t}_stent{$k}_location_other");
        }

        return $this->join([
            $type,
            $this->text("{$t}_stent{$k}_name"),
            $this->text("{$t}_stent{$k}_size"),
            ($atm = $this->text("{$t}_stent{$k}_pressure")) !== null ? "{$atm} atm" : null,
            $location !== null ? "at {$location}" : null,
        ]) ?: null;
    }

    private function territoryResult(string $t): ?string
    {
        $result = $this->text("{$t}_result");
        if ($this->is("{$t}_result", '3')) {
            $reason = $this->text("{$t}_failure_reason");
            $result .= $reason !== null ? " ({$reason})" : '';
        } else {
            $this->consume("{$t}_failure_reason");
        }

        $details = $this->join([
            $result,
            ($residual = $this->text("{$t}_post_stenosis")) !== null ? "residual stenosis {$residual}%" : null,
            ($grad = $this->text("{$t}_post_gradient")) !== null ? "gradient {$grad} mmHg" : null,
            ($dissection = $this->text("{$t}_dissection")) !== null ? "dissection: {$dissection}" : null,
            ($flow = $this->text("{$t}_distal_flow")) !== null ? "distal flow: {$flow}" : null,
        ]);

        $otherInterventions = $this->text("{$t}_other_interventions");

        return $this->join([
            $details,
            $otherInterventions !== null ? "other interventions: {$otherInterventions}" : null,
        ], '; ') ?: null;
    }

    private function abi(): ?string
    {
        $pair = function (string $label, string $pre, string $post): ?string {
            $a = $this->text($pre);
            $b = $this->text($post);
            if ($a !== null && $b !== null) {
                return "{$label} {$a} → {$b}";
            }
            if ($a !== null) {
                return "{$label} before {$a}";
            }
            if ($b !== null) {
                return "{$label} after {$b}";
            }

            return null;
        };

        return $this->join([
            $pair('right', 'pre_abi_right', 'post_abi_right'),
            $pair('left', 'pre_abi_left', 'post_abi_left'),
        ]) ?: null;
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

        $parts[] = $this->text('Complication');

        return $this->join($parts) ?: null;
    }
}
