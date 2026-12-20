<?php

namespace App\Reports;

/**
 * Electrophysiology Study (EPS) report.
 */
final class EpsReport extends ProcedureReport
{
    public const PROCEDURE = 'eps';

    protected const SUMMARY = ['Result'];

    public function title(): string
    {
        return __('Electrophysiology Study (EPS) Report');
    }

    protected function build(): array
    {
        $access = $this->yesCaptions([
            'access_rfv',
            'access_lfv',
            'access_ijv',
            'access_scv',
            'access_transseptal',
        ]);

        $intervals = $this->join([
            ($v = $this->text('pr')) !== null ? "PR {$v} ms" : null,
            ($v = $this->text('qrs')) !== null ? "QRS {$v} ms" : null,
            ($v = $this->text('qt')) !== null ? "QT {$v} ms" : null,
            ($v = $this->text('ah_interval')) !== null ? "AH {$v} ms" : null,
            ($v = $this->text('hv_interval')) !== null ? "HV {$v} ms" : null,
            ($v = $this->text('cycle_length')) !== null ? "CL {$v} ms" : null,
        ], ', ');

        $conduction = $this->join([
            ($v = $this->text('snrt')) !== null ? "SNRT {$v} ms" : null,
            ($v = $this->text('csnrt')) !== null ? "CSNRT {$v} ms" : null,
            ($v = $this->text('av_wenckebach')) !== null ? "AV Wenckebach {$v} ms" : null,
            ($v = $this->text('av_erp')) !== null ? "AV ERP {$v} ms" : null,
        ], ', ');

        $ablation = null;
        if ($this->yes('ablation_done')) {
            $ablation = $this->join([
                ($t = $this->text('ablation_target')) ? "Target: {$t}" : null,
                ($e = $this->text('energy')) ? "Energy: {$e}" : null,
                ($l = $this->text('lesions')) !== null ? "Lesions: {$l}" : null,
                ($r = $this->text('ablation_result')) ? "Result: {$r}" : null,
            ], ', ') ?: __('Performed');
        }

        return [
            self::section(__('Electrophysiology Study'), [
                self::line(__('Indication'), $this->choiceOrOther('indication', 'indication_other')),
                self::line(__('Baseline rhythm'), $this->text('rhythm')),
                self::line(__('Baseline intervals'), $intervals ?: null),
                self::line(__('Access'), $this->join($access) ?: null),
                self::line(__('Catheters'), $this->text('catheters')),
            ]),
            self::section(__('Conduction & Stimulation'), [
                self::line(__('Conduction'), $conduction ?: null),
                self::line(__('VA conduction'), $this->text('va_conduction')),
                self::line(__('Accessory pathway'), $this->yes('accessory_pathway') ? ($this->text('ap_location') ?? __('Present')) : null),
                self::line(__('Stimulation protocol'), $this->text('protocol')),
                self::line(__('Induced arrhythmia'), $this->join([
                    $this->text('induced_arrhythmia'),
                    ($cl = $this->text('tachycardia_cl')) !== null ? "(CL {$cl} ms)" : null,
                ], ' ') ?: null),
                self::line(__('Mechanism'), $this->text('mechanism')),
            ]),
            self::section(__('Ablation & Outcome'), [
                self::line(__('Ablation'), $ablation),
                self::line(__('Fluoroscopy time'), ($f = $this->text('fluoro_time')) !== null ? "{$f} min" : null),
                self::line(__('Complications'), $this->yes('complications') ? ($this->text('complications_text') ?? __('Yes')) : null),
                self::line(__('Result'), ($result = $this->text('result')) ? self::sentence($result) : null),
                self::line(__('Recommendation'), ($rec = $this->text('recommendation')) ? self::sentence($rec) : null),
            ]),
        ];
    }
}
