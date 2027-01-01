<?php

use App\Enums\Role;
use App\Models\Hospital;
use App\Models\Scopes\HospitalScope;
use App\Models\User;
use App\Reports\ProcedureReport;
use App\Support\Procedures;
use Illuminate\Support\Facades\Storage;

dataset('narrative procedures', array_keys(Procedures::MODELS));

/**
 * Every field of the procedure filled in; choices take their $pass-th option, so a few passes
 * cover every option of every choice.
 *
 * @return array<string, mixed>
 */
function filledReport(string $procedure, int $pass): array
{
    $data = ['first_name' => 'Ali', 'last_name' => 'Rezaei', 'nationalID' => '0012345678', 'dob' => '1350/01/01', 'gender' => 'Male'];

    foreach (Procedures::fields($procedure) as $name => $field) {
        $data[$name] = match ($field['type']) {
            'choice' => (string) array_keys($field['options'])[$pass % count($field['options'])],
            'number' => 12.5 + $pass,
            'boolean' => $pass % 2 === 0,
            'date' => '1405/07/09',
            'time' => '08:30',
            default => "Note {$pass} for {$name}",
        };
    }

    return $data;
}

test('a narrative is built from every field and every option', function (string $procedure) {
    $passes = max([1, ...array_values(array_map(fn (array $field) => count($field['options'] ?? []), Procedures::fields($procedure)))]);

    for ($pass = 0; $pass < $passes; $pass++) {
        $data = filledReport($procedure, $pass);
        // A signed version's snapshot is JSON: the same data must read the same way.
        $snapshot = json_decode(json_encode($data), true);

        $live = ProcedureReport::for($procedure, $data);
        $signed = ProcedureReport::for($procedure, $snapshot);

        expect($live->sections())->not->toBeEmpty()
            ->and($live->title())->not->toBe('')
            ->and($live->signatureBoxes())->not->toBeEmpty()
            ->and($signed->sections())->toEqual($live->sections())
            ->and($signed->appendix())->toEqual($live->appendix());
    }
})->with('narrative procedures');

test('an empty study still builds a report', function (string $procedure) {
    $report = ProcedureReport::for($procedure, []);

    expect($report->sections())->toBeArray()
        ->and($report->appendix())->toBe([]);
})->with('narrative procedures');

test('every procedure has a narrative report', function () {
    expect(array_filter(array_keys(Procedures::MODELS), ProcedureReport::supports(...)))
        ->toBe(array_keys(Procedures::MODELS));
});

test('the RHC report tabulates pressures by site and gives the haemodynamics', function () {
    $report = ProcedureReport::for('rhc', [
        'Access' => 'femoral', 'catheter' => 'Swan-Ganz', 'mpa_o2' => 70, 'mpa_mean' => 35, 'mpa_systolic' => 50, 'mpa_diastolic' => 20,
        'pcwp_mean' => 15, 'ra_o2' => 0, 'cardiac_output' => 4, 'right_heart_result' => 'Pulmonary hypertension',
    ]);
    $sections = collect($report->sections());
    $text = $sections->flatMap(fn ($section) => array_map(fn ($line) => ($line['label'] ? $line['label'].': ' : '').$line['text'], $section['lines']))->implode("\n");
    $tableLine = collect($sections[1]['lines'])->firstWhere('label', 'O2 saturation and pressures');

    expect($sections[0]['title'])->toBeNull()
        ->and($sections[1]['title'])->toBe('Findings')
        ->and($tableLine['table'])->toBe([
            ['Site', 'O2 saturation %', 'Mean pressure (mmHg)', 'Systolic pressure (mmHg)', 'Diastolic pressure (mmHg)'],
            ['PCWP', '', '15', '', ''],
            ['MPA', '70', '35', '50', '20'],
        ])
        ->and($text)->toContain('Right heart catheterization was done via femoral vein and with Swan-Ganz catheter')
        ->and($text)->toContain('Hemodynamic data: CO 4 L/min, PVR 5 Wood units (calculated)')
        ->and($text)->toContain('Result: Pulmonary hypertension.')
        ->and($report->appendix())->toBe([]);

    // A recorded PVR is printed as recorded.
    expect(collect(ProcedureReport::for('rhc', ['pvr' => 3.2, 'mpa_mean' => 35, 'pcwp_mean' => 15, 'cardiac_output' => 4])->sections())
        ->flatMap(fn ($section) => array_column($section['lines'], 'text'))->implode("\n"))->toContain('PVR 3.2 Wood units');
});

test('the RHC report states the indication, or the written-in one for other', function () {
    $lines = fn (array $data) => collect(ProcedureReport::for('rhc', $data)->sections())
        ->flatMap(fn ($section) => array_map(fn ($line) => ($line['label'] ? $line['label'].': ' : '').$line['text'], $section['lines']))->implode("\n");

    expect($lines(['indication' => '3']))->toContain('The patient is a patient, for Evaluation before valve surgery.')
        ->and($lines(['indication' => '99', 'indication_other' => 'Congenital shunt work-up']))->toContain('The patient is a patient, for Congenital shunt work-up.')
        ->and($lines(['Access' => 'femoral']))->not->toContain(', for ');
});

test('peripheral and intervention reports list technical details in a table', function (string $procedure, string $field) {
    $report = ProcedureReport::for($procedure, ['Access' => 'Radial', 'Indication_procedure' => 'Claudication', $field => 'Note']);

    expect($report->sections()[0]['table'][1])->toContain('Radial')
        ->and(collect($report->sections())->flatMap(fn ($section) => array_column($section['lines'], 'text'))->all())->toContain('Claudication')
        ->and($report->appendix())->toBe([]);
})->with([['peripheral', 'Recommendation'], ['intervention', 'Complications']]);

test('fields the narrative leaves out are listed, not dropped', function () {
    $report = ProcedureReport::for('angiography', ['lad_Vessel_patency' => '3', 'lad_proximal_part_segment' => '2', 'lad_prox_Stenotic' => '3']);

    expect(collect($report->sections())->flatMap(fn ($section) => array_column($section['lines'], 'text'))->implode(' '))
        ->toContain('Severe stenosis(70-89%) at proximal part segment');
});

test('the discharge summary prints right to left in Persian for a Persian reader', function () {
    $hospital = Hospital::factory()->create();
    $nurse = User::factory()->for($hospital)->role(Role::Nurse)->create();
    $date = config('procedures.discharge.date_field');

    $this->actingAs($nurse)->post('/dashboard/procedures/discharge', ['nationalID' => '0012345678', 'first_name' => 'Ali', 'last_name' => 'Rezaei', $date => '1405/07/09', 'history_mode' => 'auto', 'clinicalcomplaint_syncope' => '1'])->assertRedirect();
    $study = Procedures::model('discharge')::withoutGlobalScope(HospitalScope::class)->sole();

    $this->actingAs($nurse)->withCookie('locale', 'fa')->get("/dashboard/procedures/discharge/{$study->id}")
        ->assertOk()
        ->assertSee('<div class="report-container" dir="rtl" lang="fa"', false)
        ->assertSee('پیش نویس — امضا نشده')
        ->assertSee('برگ خلاصه پرونده')
        ->assertSee('شکایت اصلی بیمار و تشخیص اولیه')
        ->assertSee('مهر و امضای کارورز');

    // In English the template and headings are English; heart's Persian sentences are kept.
    $this->actingAs($nurse)->withCookie('locale', 'en')->get("/dashboard/procedures/discharge/{$study->id}")
        ->assertOk()
        ->assertSee('<div class="report-container" dir="ltr" lang="en"', false)
        ->assertSee('DRAFT — NOT SIGNED')
        ->assertSee('Chief complaint and initial diagnosis')
        ->assertSee('Stamp and signature of the intern')
        ->assertSee('به دلیل سنکوب')
        ->assertDontSee('شکایت اصلی بیمار و تشخیص اولیه');
});

test('a signed procedure report shows the signature it was signed with, only to its hospital', function () {
    Storage::fake('local');
    $hospital = Hospital::factory()->create();
    $doctor = User::factory()->for($hospital)->role(Role::Doctor)->create(['name' => 'Dr. Signer']);
    $colleague = User::factory()->for($hospital)->role(Role::Doctor)->create();
    $stranger = User::factory()->for(Hospital::factory())->role(Role::Doctor)->create();

    $this->actingAs($doctor)->post('/dashboard/profile/signature', drawnSignature());
    $this->actingAs($doctor)->post('/dashboard/procedures/angiography', [
        'nationalID' => '0012345678', 'first_name' => 'Ali', 'last_name' => 'Rezaei',
        'DateOf_Date_of_angiography' => '1405/07/09', 'lad_Vessel_patency' => '1',
    ])->assertRedirect();
    $study = Procedures::model('angiography')::withoutGlobalScope(HospitalScope::class)->sole();
    $this->actingAs($doctor)->post("/dashboard/procedures/angiography/{$study->id}/finalize")->assertRedirect();
    $version = $study->versions()->withoutGlobalScope(HospitalScope::class)->sole();

    $url = route('users.signature', [$doctor, 'procedure_version' => $version->id]);
    $this->actingAs($doctor)->get("/dashboard/procedures/angiography/{$study->id}")
        ->assertOk()
        ->assertDontSee('DRAFT — NOT SIGNED')
        ->assertSee('Dr. Signer')
        ->assertSee($url, false);

    $this->actingAs($colleague)->get($url)->assertOk();
    $this->actingAs($stranger)->get($url)->assertNotFound();
    // The version must have been signed by the user in the URL.
    $this->actingAs($doctor)->get(route('users.signature', [$colleague, 'procedure_version' => $version->id]))->assertNotFound();
});

test('the summary the discharge summary extracts is each procedure\'s result', function () {
    // Angiography: the result and the recommendation, in the discharge summary's wording.
    expect(ProcedureReport::for('angiography', ['lad_Vessel_patency' => '3', 'lad_proximal_part_segment' => '2', 'lad_prox_Stenotic' => '3', 'result_legacy' => '6', 'recommend_cabg' => '1'])->summaryText())
        ->toBe('آنژیوگرافی عروق کرونر انجام شد Three-vessel CAD (3VD) • Recommendation: CABG')
        ->and(ProcedureReport::for('angiography', ['recommend_cabg' => '1'])->summaryText())->toBe('آنژیوگرافی عروق کرونر انجام شد • Recommendation: CABG')
        ->and(ProcedureReport::for('angiography', ['lad_Vessel_patency' => '3'])->summaryText())->toBe('');

    // Angioplasty: the result of PCI only.
    expect(ProcedureReport::for('angioplasty', ['t1_territory_of_intervention' => '2', 't1_Result_Of_PCI_1' => '1', 'recommendation' => 'Follow up'])->summaryText())
        ->toBe('successful PCI on LAD');

    // Right heart catheterization: the result only.
    expect(ProcedureReport::for('rhc', ['right_heart_result' => 'Severe pulmonary hypertension', 'right_heart_recommendation' => 'Refer', 'cardiac_output' => 4])->summaryText())
        ->toBe('Severe pulmonary hypertension.');

    // Peripheral angiography and cardiac intervention: the final result only.
    foreach (['peripheral', 'intervention'] as $procedure) {
        expect(ProcedureReport::for($procedure, ['Description_procedure' => 'Stenting', 'Final_result' => 'Successful'])->summaryText())->toBe('Successful');
    }
});

test('discharge report uses natural Persian gender-age phrasing without است که and translates JVP', function () {
    $date = config('procedures.discharge.date_field');

    $female = ProcedureReport::for('discharge', [
        'gender' => 'Female',
        'dob' => '1350/01/01',
        $date => '1405/01/01',
        'history_mode' => 'auto',
        'clinicalcomplaint_syncope' => '1',
        'signs_jvp' => '1',
    ]);
    $femaleText = collect($female->sections())->flatMap(fn ($section) => array_column($section['lines'], 'text'))->implode(' ');
    expect($femaleText)
        ->toContain('بیمار زن 55 ساله که به دلیل سنکوب')
        ->toContain('ژوگولار برجسته')
        ->not->toContain('است که')
        ->not->toContain('55 ساله زن')
        ->not->toContain('JVP بالا');

    $male = ProcedureReport::for('discharge', [
        'gender' => 'Male',
        'dob' => '1350/01/01',
        $date => '1405/01/01',
        'history_mode' => 'auto',
        'clinicalcomplaint_syncope' => '1',
    ]);
    $maleText = collect($male->sections())->flatMap(fn ($section) => array_column($section['lines'], 'text'))->implode(' ');
    expect($maleText)->toContain('بیمار مرد 55 ساله که به دلیل سنکوب');

    $missingWho = ProcedureReport::for('discharge', [
        'history_mode' => 'auto',
        'clinicalcomplaint_syncope' => '1',
    ]);
    $missingWhoText = collect($missingWho->sections())->flatMap(fn ($section) => array_column($section['lines'], 'text'))->implode(' ');
    expect($missingWhoText)->toContain('بیمار به دلیل سنکوب')->not->toContain('است که');
});

test('discharge report renders lab data as a clean table with optional note and omits it when empty', function () {
    $hospital = Hospital::factory()->create();
    $nurse = User::factory()->for($hospital)->role(Role::Nurse)->create();
    $date = config('procedures.discharge.date_field');

    $this->actingAs($nurse)->post('/dashboard/procedures/discharge', [
        'nationalID' => '0012345678',
        'first_name' => 'Ali',
        'last_name' => 'Rezaei',
        $date => '1405/07/09',
        'lab_HB' => 13.5,
        'lab_CREATININE' => 1.1,
        'lab_BG2' => '1',
        'lab_HCVAb' => '0',
        'lab_other' => 'Repeat troponin in 6h',
    ])->assertRedirect();
    $study = Procedures::model('discharge')::withoutGlobalScope(HospitalScope::class)->sole();

    $enHtml = $this->actingAs($nurse)->withCookie('locale', 'en')->get("/dashboard/procedures/discharge/{$study->id}")->assertOk()->getContent();
    expect($enHtml)
        ->toContain('<table class="lab-table">')
        ->toContain('<th>Test</th>')
        ->toContain('<th>Result</th>')
        ->toContain('<th>Unit</th>')
        ->toContain('<td dir="auto">HB</td>')
        ->toContain('<td dir="auto">13.5</td>')
        ->toContain('<td dir="auto">g/dl</td>')
        ->toContain('<td dir="auto">Blood Group</td>')
        ->toContain('<td dir="auto">A+</td>')
        ->toContain('<td dir="auto">HCV Ab</td>')
        ->toContain('<td dir="auto">negative</td>')
        ->toContain('Repeat troponin in 6h');

    $faHtml = $this->actingAs($nurse)->withCookie('locale', 'fa')->get("/dashboard/procedures/discharge/{$study->id}")->assertOk()->getContent();
    expect($faHtml)
        ->toContain('<table class="lab-table">')
        ->toContain('<th>آزمایش</th>')
        ->toContain('<th>نتیجه</th>')
        ->toContain('<th>واحد</th>');

    $emptyReport = ProcedureReport::for('discharge', ['history_mode' => 'auto', 'clinicalcomplaint_syncope' => '1']);
    $labLine = collect($emptyReport->sections())->flatMap(fn ($section) => $section['lines'])->firstWhere('label', __('Lab data'));
    expect($labLine)->toBeNull();
});

test('the angioplasty report prints other interventions on the territory Result line without duplicating it in the appendix', function () {
    $resultLine = function (array $data): ?string {
        $report = ProcedureReport::for('angioplasty', $data);
        $line = collect($report->sections())
            ->flatMap(fn ($section) => $section['lines'])
            ->first(fn ($line) => $line['label'] === 'Result');

        expect($report->appendix())->toBe([]);

        return $line['text'] ?? null;
    };

    expect($resultLine([
        't1_territory_of_intervention' => '2',
        't1_Result_Of_PCI_1' => '1',
        't1_other_interventions' => 'IVUS performed',
    ]))->toBe('successful PCI; other interventions: IVUS performed')
        ->and($resultLine([
            't1_territory_of_intervention' => '2',
            't1_Result_Of_PCI_1' => '2',
            't1_inabilityOfGWCrossing' => '1',
            't1_other_interventions' => 'FFR deferred',
        ]))->toBe('Unsuccessful PCI (inability Of GW Crossing); other interventions: FFR deferred')
        ->and($resultLine([
            't1_territory_of_intervention' => '2',
            't1_Result_Of_PCI_1' => '99',
            't1_other_Result_Of_PCI_1' => 'Partial opening',
            't1_other_interventions' => 'OCT guided',
        ]))->toBe('Partial opening; other interventions: OCT guided')
        ->and($resultLine([
            't1_territory_of_intervention' => '2',
            't1_other_interventions' => 'Rotablation only',
        ]))->toBe('other interventions: Rotablation only');
});

test('the angioplasty report prints provisional technique for t1 and t2 bifurcation stenting', function (string $t) {
    $report = ProcedureReport::for('angioplasty', [
        "{$t}_territory_of_intervention" => '2',
        "{$t}_BifurcationStenting" => '1',
        "{$t}_nameTechnique" => '7',
    ]);

    $text = collect($report->sections())
        ->flatMap(fn ($section) => array_column($section['lines'], 'text'))
        ->implode(' ');

    expect($text)->toContain('provisional technique')
        ->and($report->appendix())->toBe([]);
})->with(['t1', 't2']);

test('the angioplasty report renders pre and post dilatation from balloon fields alone and preserves legacy yes/no flags', function () {
    $lineFor = function (array $data, string $label): ?string {
        $report = ProcedureReport::for('angioplasty', $data);
        $line = collect($report->sections())
            ->flatMap(fn ($section) => $section['lines'])
            ->first(fn ($line) => $line['label'] === $label);

        expect($report->appendix())->toBe([]);

        return $line['text'] ?? null;
    };

    // New studies fill balloon fields directly without the retired yes/no flag.
    expect($lineFor([
        't1_territory_of_intervention' => '2',
        't1_pre_BalloonName' => 'Sprinter',
        't1_pre_BalloonSize' => '2.5x15',
        't1_pre_BalloonPressure' => 12,
        't1_post_BalloonSize' => '3.5x12',
    ], 'Predilation'))->toBe('Performed with balloon (Sprinter, 2.5x15, 12 ATM).')
        ->and($lineFor([
            't1_territory_of_intervention' => '2',
            't1_post_BalloonSize' => '3.5x12',
        ], 'Postdilation'))->toBe('Performed with balloon (3.5x12).')
        // Legacy records without balloon fields still honour their stored flag.
        ->and($lineFor([
            't1_territory_of_intervention' => '2',
            't1_predilatation' => '0',
        ], 'Predilation'))->toBe('Not done.')
        ->and($lineFor([
            't1_territory_of_intervention' => '2',
            't1_postdilatation' => '1',
        ], 'Postdilation'))->toBe('Performed with balloon.')
        // Balloon details take precedence over a legacy "No" flag without leaking to the appendix.
        ->and($lineFor([
            't1_territory_of_intervention' => '2',
            't1_predilatation' => '0',
            't1_pre_BalloonName' => 'Euphora',
        ], 'Predilation'))->toBe('Performed with balloon (Euphora).')
        ->and($lineFor([
            't1_territory_of_intervention' => '2',
        ], 'Predilation'))->toBeNull();
});

test('the angioplasty report prints Manual description of procedure instead of Equipment and keeps Auto output', function () {
    $manual = ProcedureReport::for('angioplasty', [
        't1_territory_of_intervention' => '2',
        't1_description_mode' => 'manual',
        't1_description_manual' => 'Direct wiring and stenting via radial sheath.',
        't1_guiding_catheters_name1' => '1',
        't1_guide_wires_name1' => '1',
    ]);
    $manualLines = collect($manual->sections())->flatMap(fn ($section) => $section['lines']);
    expect($manualLines->firstWhere('label', 'Description of procedure')['text'] ?? null)->toBe('Direct wiring and stenting via radial sheath.')
        ->and($manualLines->firstWhere('label', 'Equipment'))->toBeNull()
        ->and($manual->appendix())->toBe([]);

    $auto = ProcedureReport::for('angioplasty', [
        't1_territory_of_intervention' => '2',
        't1_description_mode' => 'auto',
        't1_description_manual' => 'Hidden manual note',
        't1_guiding_catheters_name1' => '99',
        't1_other_guiding_catheters_name1' => 'AL2',
        't1_guide_wires_name1' => '99',
        't1_other_guide_wires_name1' => 'Runthrough',
    ]);
    $autoLines = collect($auto->sections())->flatMap(fn ($section) => $section['lines']);
    expect($autoLines->firstWhere('label', 'Equipment')['text'] ?? null)->toBe('AL2 guiding catheter and Runthrough guide wire.')
        ->and($autoLines->firstWhere('label', 'Description of procedure'))->toBeNull()
        ->and($auto->appendix())->toBe([]);
});

test('the angioplasty report still prints retired trailing fields and signature physician name', function () {
    $report = ProcedureReport::for('angioplasty', [
        'pci_Description_PCI' => 'Legacy narrative',
        'pci_CREATININE' => 1.2,
        'pci_HB' => 13.4,
        'Physician_name' => 'Dr. Legacy',
        'Nurse_name' => 'Nurse Legacy',
        'recommendation' => 'Continue DAPT',
        'other_explanations' => 'Tolerated well',
        'DateOf_entrance_date' => '1405/07/09',
        'entrance_time' => '09:00',
        'DateOf_exit_date' => '1405/07/09',
        'exit_time' => '10:15',
    ]);
    $lines = collect($report->sections())->flatMap(fn ($section) => $section['lines']);
    expect($lines->firstWhere('label', 'Description of PCI')['text'] ?? null)->toBe('Legacy narrative')
        ->and($lines->firstWhere('label', 'Second day labs')['text'] ?? null)->toBe('Cr = 1.2 mg/dl, Hb = 13.4 g/dl')
        ->and($lines->firstWhere('label', 'Nurse')['text'] ?? null)->toBe('Nurse Legacy')
        ->and($lines->firstWhere('label', 'Recommendation')['text'] ?? null)->toBe('Continue DAPT')
        ->and($lines->firstWhere('label', 'Other explanations')['text'] ?? null)->toBe('Tolerated well')
        ->and($lines->firstWhere('label', 'Entrance')['text'] ?? null)->toBe('1405/07/09 09:00')
        ->and($lines->firstWhere('label', 'Exit')['text'] ?? null)->toBe('1405/07/09 10:15')
        ->and($report->signatureBoxes()[1]['name'])->toBe('Dr. Legacy')
        ->and($report->appendix())->toBe([]);
});

test('the discharge report prints IVCD and both new and legacy ischemic findings', function () {
    $modern = ProcedureReport::for('discharge', [
        'ecg_normal' => '1',
        'ecg_sinus' => '0',
        'ecg_other_rhythm' => 'Atrial fibrillation',
        'ecg_ecg_hr' => 110,
        'ecg_lbbb' => '0',
        'ecg_rbbb' => '1',
        'ecg_ivcd' => '1',
        'ecg_ischemic_finding' => 'stemi',
        'ecg_ecg_mi_location_inf' => '1',
        'ecg_ecg_mi_location_rv' => '1',
        'ecg_other' => 'PVC noted',
    ]);
    $ecgText = collect($modern->sections())->flatMap(fn ($section) => $section['lines'])->firstWhere('label', 'Electrocardiogram results')['text'] ?? '';
    expect($ecgText)->toContain('Atrial fibrillation')
        ->toContain('Rate = 110')
        ->toContain('RBBB')
        ->toContain('IVCD')
        ->toContain('Acute Myocardial Infarction STEMI (Inferior, RV infarction)')
        ->toContain('PVC noted');

    $legacy = ProcedureReport::for('discharge', [
        'ecg_normal' => '1',
        'ecg_sinus' => '1',
        'ecg_ami' => '1',
        'ecg_mi' => '1',
        'ecg_ecg_mi_location_antroseptal' => '1',
        'ecg_nssttc' => '1',
    ]);
    $legacyText = collect($legacy->sections())->flatMap(fn ($section) => $section['lines'])->firstWhere('label', 'Electrocardiogram results')['text'] ?? '';
    expect($legacyText)->toContain('Sinus Rhythm')
        ->toContain('Non-specific ST-T changes')
        ->toContain('Acute Myocardial Infarction STEMI (Anteroseptal)');
});

test('the angioplasty report renders aspiration thrombectomy and POBA from subfields alone and preserves legacy yes/no flags', function () {
    $lineFor = function (array $data, string $label): ?string {
        $report = ProcedureReport::for('angioplasty', $data);
        expect($report->appendix())->toBe([]);

        return collect($report->sections())->flatMap(fn ($section) => $section['lines'])->firstWhere('label', $label)['text'] ?? null;
    };

    expect($lineFor([
        't1_territory_of_intervention' => '2',
        't1_name_of_device' => 'Export',
    ], 'Aspiration thrombectomy'))->toBe('Export.')
        ->and($lineFor([
            't1_territory_of_intervention' => '2',
            't1_aspiration_thrombectomy' => '1',
        ], 'Aspiration thrombectomy'))->toBe('Done.')
        ->and($lineFor([
            't1_territory_of_intervention' => '2',
            't1_aspiration_thrombectomy' => '0',
            't1_name_of_device' => 'Pronto',
        ], 'Aspiration thrombectomy'))->toBe('Pronto.')
        ->and($lineFor([
            't1_territory_of_intervention' => '2',
            't1_angioplasty_BalloonName' => 'Sprinter',
            't1_angioplasty_BalloonSize' => '2.5x15',
            't1_angioplasty_BalloonPressure' => 14,
        ], 'Balloon only angioplasty (POBA)'))->toBe('Done with balloon (Sprinter, 2.5x15, 14 ATM).')
        ->and($lineFor([
            't1_territory_of_intervention' => '2',
            't1_balloon_angioplasty' => '1',
        ], 'Balloon only angioplasty (POBA)'))->toBe('Done with balloon.')
        ->and($lineFor([
            't1_territory_of_intervention' => '2',
            't1_balloon_angioplasty' => '0',
            't1_angioplasty_BalloonName' => 'Euphora',
        ], 'Balloon only angioplasty (POBA)'))->toBe('Done with balloon (Euphora).')
        ->and($lineFor([
            't1_territory_of_intervention' => '2',
        ], 'Aspiration thrombectomy'))->toBeNull()
        ->and($lineFor([
            't1_territory_of_intervention' => '2',
        ], 'Balloon only angioplasty (POBA)'))->toBeNull();
});
