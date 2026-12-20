<?php

namespace App\Reports;

/**
 * Follow-up visit report.
 */
final class FollowupReport extends ProcedureReport
{
    public const PROCEDURE = 'followup';

    protected const SUMMARY = ['Result'];

    public function title(): string
    {
        return __('Follow Up Report');
    }

    protected function build(): array
    {
        $symptoms = $this->yesCaptions([
            'symptom_chest_pain',
            'symptom_dyspnea',
            'symptom_palpitation',
            'symptom_syncope',
            'symptom_edema',
        ]);

        $events = [];
        if ($this->yes('death')) {
            $events[] = $this->join([
                'Death',
                ($d = $this->text('death_date')) ? "on {$d}" : null,
                ($c = $this->text('death_cause')) ? "({$c})" : null,
            ], ' ');
        }
        if ($this->yes('readmission')) {
            $events[] = 'Readmission'.(($r = $this->text('readmission_reason')) ? " ({$r})" : '');
        }
        $events = [...$events, ...$this->yesCaptions(['mi', 'stroke', 'repeat_revascularization', 'major_bleeding'])];

        $vitals = $this->join([
            ($v = $this->text('bp')) ? "BP {$v} mmHg" : null,
            ($v = $this->text('hr')) ? "HR {$v} bpm" : null,
            ($v = $this->text('weight')) ? "Weight {$v} kg" : null,
        ], ', ');

        return [
            self::section(__('Visit'), [
                self::line(__('Visit date'), $this->text('visit_date')),
                self::line(__('Visit type'), $this->choiceOrOther('visit_type', 'visit_type_other')),
                self::line(__('Months since index event'), $this->text('months_since_index')),
                self::line(__('Index event'), $this->text('index_event')),
            ]),
            self::section(__('Clinical status'), [
                self::line(__('Symptoms'), $this->join($symptoms) ?: null),
                self::line(__('NYHA class'), $this->text('nyha_class')),
                self::line(__('CCS class'), $this->text('ccs_class')),
                self::line(__('Vitals'), $vitals ?: null),
                self::line(__('Events since last visit'), $this->join($events) ?: null),
            ]),
            self::section(__('Tests & Medications'), [
                self::line(__('ECG'), $this->text('ecg')),
                self::line(__('Echo EF'), ($ef = $this->text('echo_ef')) !== null ? "{$ef}%" : null),
                self::line(__('Labs'), $this->text('labs')),
                self::line(__('Medications'), $this->text('medications')),
                self::line(__('Adherence'), $this->text('adherence')),
            ]),
            self::section(null, [
                self::line(__('Result'), ($result = $this->text('result')) ? self::sentence($result) : null),
                self::line(__('Recommendation'), ($rec = $this->text('recommendation')) ? self::sentence($rec) : null),
                self::line(__('Next visit'), $this->text('next_visit')),
            ]),
        ];
    }
}
