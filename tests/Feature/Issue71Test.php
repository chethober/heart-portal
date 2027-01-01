<?php

use App\Enums\Role;
use App\Models\AngiographyStudy;
use App\Models\Hospital;
use App\Models\InterventionStudy;
use App\Models\Patient;
use App\Models\PeripheralStudy;
use App\Models\Scopes\HospitalScope;
use App\Models\User;
use App\Reports\ProcedureReport;
use App\Support\Forms;
use App\Support\Procedures;

beforeEach(function () {
    $this->hospital = Hospital::factory()->create(['name' => 'Test Heart Center']);
    $this->nurse = User::factory()->for($this->hospital)->role(Role::Nurse)->create();
    $this->doctor = User::factory()->for($this->hospital)->role(Role::Doctor)->create(['name' => 'Dr. Tester']);
});

// ------------------------------------------------------------------ 1. Angiography failed-PCI label

test('angiography form uses abbreviated label while all reports and summaries keep full wording', function () {
    $form = $this->actingAs($this->nurse)->get(startStudyUrl($this->nurse, 'angiography'))->assertOk()->getContent();
    expect($form)
        ->toContain('medical tx. of failed pci')
        ->not->toContain('Medial treatment if failed PCI')
        ->toContain('name="medial_treatment"')
        ->toContain('name="medial_treatment_vessel"');

    $payload = [
        'nationalID' => '0011223344',
        'first_name' => 'Sara',
        'last_name' => 'Karimi',
        'DateOf_Date_of_angiography' => '1405/07/09',
        'medial_treatment' => '1',
        'medial_treatment_vessel' => 'RCA',
        'recommend_treatment' => '1',
        'medical_treatment_if_failed_look_see_for_PCI' => '1',
    ];

    // Live preview
    $preview = $this->actingAs($this->nurse)->post('/dashboard/procedures/angiography/preview', $payload)
        ->assertOk()->getContent();
    expect($preview)
        ->toContain('Medical treatment if failed PCI on RCA')
        ->not->toContain('medical tx. of failed pci')
        ->not->toContain('Other recorded findings');

    // Save, reload, saved report
    $this->actingAs($this->nurse)->post('/dashboard/procedures/angiography', $payload)
        ->assertSessionHasNoErrors()->assertRedirect();
    $study = AngiographyStudy::withoutGlobalScope(HospitalScope::class)->sole();
    expect($study->medial_treatment)->toBe('1')
        ->and($study->medial_treatment_vessel)->toBe('RCA');

    $editHtml = $this->actingAs($this->nurse)->get("/dashboard/procedures/angiography/{$study->id}/edit")
        ->assertOk()->getContent();
    expect($editHtml)->toContain('medical tx. of failed pci')->toContain('value="RCA"');

    $savedReport = $this->actingAs($this->nurse)->get("/dashboard/procedures/angiography/{$study->id}")
        ->assertOk()->getContent();
    expect($savedReport)
        ->toContain('Medical treatment if failed PCI on RCA')
        ->toContain('medical treatment')
        ->toContain('medical treatment if failed look see for PCI')
        ->not->toContain('medical tx. of failed pci')
        ->not->toContain('Other recorded findings');

    // Sign and check signed report + extracted summary
    $this->actingAs($this->doctor)->post("/dashboard/procedures/angiography/{$study->id}/finalize")->assertRedirect();
    $signedReport = $this->actingAs($this->doctor)->get("/dashboard/procedures/angiography/{$study->id}")
        ->assertOk()->getContent();
    expect($signedReport)
        ->toContain('Medical treatment if failed PCI on RCA')
        ->not->toContain('medical tx. of failed pci')
        ->not->toContain('Other recorded findings');

    $summary = ProcedureReport::for('angiography', $study->fresh()->toReportArray())->summaryText();
    expect($summary)->toContain('Medical treatment if failed PCI on RCA')
        ->not->toContain('medical tx. of failed pci');
});

test('angiography appendix uses full wording when medial_treatment is No or has leftover vessel', function () {
    $report = ProcedureReport::for('angiography', [
        'medial_treatment' => '0',
        'medial_treatment_vessel' => 'LCX',
    ]);
    $appendix = $report->appendix();
    $items = collect($appendix)->flatMap(fn ($group) => $group['items'])->all();

    expect($items)->toContain(['label' => 'Medical treatment if failed PCI', 'value' => 'No'])
        ->and($items)->toContain(['label' => 'vessel', 'value' => 'LCX']);
});

// ------------------------------------------------------------------ 2. RHC report narrative layout

test('RHC report follows narrative layout with intro before table, combined hemodynamics, PVR, and zero omission', function () {
    $data = [
        'dob' => '1355/01/01',
        'gender' => 'Female',
        'DateOf_entrance_date' => '1405/07/09',
        'entrance_time' => '08:00',
        'DateOf_exit_date' => '1405/07/09',
        'exit_time' => '09:15',
        'indication' => '2',
        'Access' => 'right femoral',
        'catheter' => 'Swan-Ganz',
        'bsa' => 1.8,
        'hb' => 12.5,
        'mpa_o2' => 68,
        'mpa_mean' => 40,
        'mpa_systolic' => 60,
        'mpa_diastolic' => 25,
        'pcwp_mean' => 16,
        'la_o2' => 0,
        'la_mean' => 0,
        'cardiac_output' => 4,
        'cardiac_index' => 2.2,
        'svr' => 18,
        'right_heart_result' => 'Pre-capillary PH',
        'right_heart_recommendation' => 'Start vasodilator therapy',
    ];

    $report = ProcedureReport::for('rhc', $data);
    $sections = $report->sections();

    expect($sections)->toHaveCount(3)
        ->and($sections[0]['title'])->toBeNull()
        ->and($sections[0]['lines'][0]['text'])->toBe('The patient is a 50-year-old female, for Evaluation for cause of pulmonary hypertension.')
        ->and($sections[0]['lines'][1]['text'])->toBe('Right heart catheterization was done via right femoral vein and with Swan-Ganz catheter and the following results were obtained.')
        ->and($sections[1]['title'])->toBe('Findings')
        ->and($sections[1]['table'] ?? null)->toBeNull()
        ->and($sections[1]['lines'][0]['label'])->toBe('O2 saturation and pressures')
        ->and($sections[1]['lines'][0]['table'])->toHaveCount(3) // header + PCWP + MPA (LA=0 omitted)
        ->and($sections[1]['lines'][1]['label'])->toBe('Hemodynamic data')
        ->and($sections[1]['lines'][1]['text'])->toBe('CO 4 L/min, CI 2.2 L/min/m², PVR 6 Wood units (calculated), SVR 18 Wood units')
        ->and($sections[1]['lines'][2]['label'])->toBe('BSA / Hemoglobin')
        ->and($sections[1]['lines'][2]['text'])->toBe('BSA 1.8, HB 12.5')
        ->and($sections[2]['title'])->toBeNull()
        ->and(array_column($sections[2]['lines'], 'label'))->toBe(['Result', 'Recommendation', 'Entrance', 'Exit'])
        ->and($report->appendix())->toBe([]);

    // Empty sites / all zero values omit the table completely and consume zeros.
    $emptyTableReport = ProcedureReport::for('rhc', ['la_o2' => 0, 'mpa_mean' => 0, 'cardiac_output' => 0]);
    expect($emptyTableReport->sections()[1]['lines'] ?? [])->toBe([])
        ->and($emptyTableReport->appendix())->toBe([]);

    // HTML preview uses .lab-table and puts intro before table.
    $preview = $this->actingAs($this->nurse)->post('/dashboard/procedures/rhc/preview', $data)->assertOk()->getContent();
    expect(strpos($preview, 'The patient is a 50-year-old female'))
        ->toBeLessThan(strpos($preview, '<table class="lab-table">'));
});

// ------------------------------------------------------------------ 3. Cardiac Structural Intervention

test('intervention procedure is renamed to Cardiac Structural Intervention while keeping key and routes', function () {
    expect(Procedures::label('intervention'))->toBe('Cardiac Structural Intervention')
        ->and(ProcedureReport::for('intervention', [])->title())->toBe('Cardiac Structural Intervention Report');

    $this->actingAs($this->nurse)->get('/dashboard')->assertOk()
        ->assertSee('value="intervention"', false)
        ->assertSee('Cardiac Structural Intervention');

    $form = $this->actingAs($this->nurse)->get(startStudyUrl($this->nurse, 'intervention'))->assertOk()->getContent();
    expect($form)
        ->toContain('Cardiac Structural Intervention')
        ->toContain('Previous free-text details')
        ->toContain('Structural intervention')
        ->toContain('Entrance / Exit')
        ->toContain('[&#039;1&#039;, &#039;5&#039;].includes(v[&#039;structural_type&#039;])');
});

test('structural intervention saves every type, preserves hidden values on switch, and reports only selected type', function () {
    $typePayloads = [
        '1' => ['av_morphology' => '2', 'av_pre_area' => 0.7, 'av_post_area' => 1.8],
        '2' => ['mv_pre_area' => 0.9, 'mv_post_area' => 2.1],
        '3' => ['mv_clips' => 2, 'mv_pre_mr' => '4', 'mv_post_mr' => '1'],
        '4' => ['tv_pre_tr' => '5', 'tv_post_tr' => '2'],
        '5' => ['av_pre_mean_gradient' => 55, 'av_post_mean_gradient' => 20],
        '6' => ['pv_pre_gradient' => 60, 'pv_post_gradient' => 18],
        '7' => ['defect_size' => 14, 'closure_residual_shunt' => '1'],
        '8' => ['defect_stretched' => 12],
        '9' => ['defect_location' => 'Perimembranous'],
        '10' => ['defect_pre_qpqs' => 2.1],
        '11' => ['defect_rims' => 'Adequate'],
        '12' => ['laa_morphology' => '1', 'laa_ostium' => 22, 'laa_seal' => '1'],
        '13' => ['coa_pre_diameter' => 6, 'coa_post_diameter' => 16],
        '14' => ['pa_treated_vessels' => 'RLL A9'],
        '15' => ['peri_approach' => '1', 'peri_volume' => 450, 'peri_catheter' => '1'],
        '99' => ['structural_type_other' => 'Custom structural case'],
    ];

    foreach ($typePayloads as $type => $fields) {
        $payload = [
            'nationalID' => '0022334455',
            'first_name' => 'Reza',
            'last_name' => 'Nouri',
            'DateOf_date_intervention' => '1405/07/09',
            'structural_type' => (string) $type,
            ...$fields,
        ];
        $this->actingAs($this->nurse)->post('/dashboard/procedures/intervention', $payload)
            ->assertSessionHasNoErrors()->assertRedirect();
    }

    // Create a TAVI study, then switch to Mitral TEER without posting av_* fields -> preserved in DB, hidden from report.
    $this->actingAs($this->nurse)->post('/dashboard/procedures/intervention', [
        'nationalID' => '0022334466',
        'first_name' => 'Mina',
        'last_name' => 'Ahmadi',
        'DateOf_date_intervention' => '1405/07/10',
        'structural_type' => '1',
        'av_pre_area' => 0.6,
        'av_post_area' => 1.9,
        'av_annulus' => 24,
        'has_complications' => '0',
    ])->assertSessionHasNoErrors()->assertRedirect();

    $study = InterventionStudy::withoutGlobalScope(HospitalScope::class)->latest('id')->firstOrFail();
    $this->actingAs($this->nurse)->put("/dashboard/procedures/intervention/{$study->id}", [
        'nationalID' => '0022334466',
        'first_name' => 'Mina',
        'last_name' => 'Ahmadi',
        'DateOf_date_intervention' => '1405/07/10',
        'structural_type' => '3',
        'mv_pre_mr' => '4',
        'mv_post_mr' => '1',
        'mv_clips' => 2,
        'has_complications' => '0',
    ])->assertSessionHasNoErrors()->assertRedirect();

    $study->refresh();
    expect($study->structural_type)->toBe('3')
        ->and($study->av_pre_area)->toBe(0.6)
        ->and($study->av_annulus)->toBe(24.0)
        ->and($study->mv_clips)->toBe(2.0);

    $report = ProcedureReport::for('intervention', $study->toReportArray());
    $text = collect($report->sections())->flatMap(fn ($s) => array_map(fn ($l) => ($l['label'] ? $l['label'].': ' : '').$l['text'], $s['lines']))->implode("\n");
    expect($text)
        ->toContain('mitral TEER')
        ->toContain('Mitral regurgitation: Severe → None')
        ->toContain('Number of clips: 2')
        ->toContain('No complication.')
        ->not->toContain('Annulus diameter')
        ->not->toContain('Aortic valve area')
        ->and($report->appendix())->toBe([]);
});

test('legacy intervention record and signed snapshot open, edit, and render cleanly', function () {
    $patient = Patient::factory()->for($this->hospital)->create();
    $legacy = InterventionStudy::create([
        'hospital_id' => $this->hospital->id,
        'patient_id' => $patient->id,
        'created_by' => $this->nurse->id,
        'DateOf_date_intervention' => '1404/05/01',
        'Access' => 'RFV',
        'Type_Procedure' => 'ASD closure',
        'Final_result' => 'Legacy success',
    ]);
    $legacy->versions()->create([
        'hospital_id' => $this->hospital->id,
        'version' => 1,
        'status' => 'final',
        'data' => [
            'nationalID' => $patient->national_id,
            'first_name' => $patient->first_name,
            'last_name' => $patient->last_name,
            'DateOf_date_intervention' => '1404/05/01',
            'Access' => 'RFV',
            'Type_Procedure' => 'ASD closure',
            'Final_result' => 'Legacy success',
        ],
    ]);

    $this->actingAs($this->nurse)->get("/dashboard/procedures/intervention/{$legacy->id}")
        ->assertOk()
        ->assertSee('Cardiac Structural Intervention Report')
        ->assertSee('ASD closure')
        ->assertSee('Legacy success');

    $this->actingAs($this->nurse)->get("/dashboard/procedures/intervention/{$legacy->id}?version=1")
        ->assertOk()
        ->assertSee('Cardiac Structural Intervention Report')
        ->assertSee('Legacy success');

    $this->actingAs($this->nurse)->get("/dashboard/procedures/intervention/{$legacy->id}/edit")
        ->assertOk()->assertSee('ASD closure');

    $this->actingAs($this->nurse)->withCookie('locale', 'fa')->get("/dashboard/procedures/intervention/{$legacy->id}")
        ->assertOk()
        ->assertSee('dir="rtl"', false)
        ->assertSee('گزارش مداخله ساختاری قلب');
});

// ------------------------------------------------------------------ 4. Single tabbed peripheral form

test('peripheral remains one procedure with eight tabs in order and no second peripheral procedure', function () {
    expect(array_keys(Procedures::MODELS))->toContain('peripheral')
        ->not->toContain('peripheral_intervention');

    $dashboard = $this->actingAs($this->nurse)->get('/dashboard')->assertOk()->getContent();
    expect(substr_count($dashboard, 'Peripheral'))->toBe(1);

    $titles = array_column(Procedures::sections('peripheral'), 'title');
    expect($titles)->toBe([
        'Procedure',
        'Angiography',
        'territory of intervention1',
        'territory of intervention2',
        'territory of intervention3',
        'Result',
        'Complications',
        'Entrance / Exit',
    ]);

    $form = $this->actingAs($this->nurse)->get(startStudyUrl($this->nurse, 'peripheral'))->assertOk()->getContent();
    $lastPos = -1;
    foreach ($titles as $title) {
        $pos = strpos($form, 'title="'.$title.'"');
        expect($pos)->toBeInt()->toBeGreaterThan($lastPos);
        $lastPos = $pos;
    }
});

test('peripheral form saves angiography and three territories, handles Auto/Manual preservation, and omits unused territories', function () {
    $payload = [
        'nationalID' => '0033445566',
        'first_name' => 'Hassan',
        'last_name' => 'Moradi',
        'DateOf_date_peripheral' => '1405/07/09',
        'urgency' => '1',
        'ind_claudication' => '1',
        'examined_territories_right_lower_limb' => '1',
        'runoff_right' => '2',
        't1_region' => '2',
        't1_vessel' => '7',
        't1_side' => '1',
        't1_description_mode' => 'auto',
        't1_guiding_catheter' => '6F Crossover',
        't1_guide_wire' => '0.035 Glidewire',
        't1_pre_stenosis' => 90,
        't1_stent1_type' => '2',
        't1_stent1_name' => 'Supera',
        't1_stent1_size' => '6x120',
        't1_stent1_pressure' => 8,
        't1_result' => '1',
        't1_post_stenosis' => 10,
        't1_other_interventions' => 'DCB',
        't2_region' => '1',
        't2_vessel' => '2',
        't2_side' => '2',
        't2_description_mode' => 'manual',
        't2_description_manual' => 'Primary stenting of left CIA',
        't2_guiding_catheter' => 'Hidden catheter',
        't2_result' => '1',
        't3_region' => '0',
        't3_guiding_catheter' => 'Unused territory catheter',
        'pre_abi_right' => 0.55,
        'post_abi_right' => 0.92,
        'has_complications' => '0',
    ];

    $this->actingAs($this->nurse)->post('/dashboard/procedures/peripheral', $payload)
        ->assertSessionHasNoErrors()->assertRedirect();
    $study = PeripheralStudy::withoutGlobalScope(HospitalScope::class)->sole();

    $report = ProcedureReport::for('peripheral', $study->toReportArray());
    $sectionTitles = array_column($report->sections(), 'title');
    $text = collect($report->sections())->flatMap(fn ($s) => array_map(fn ($l) => ($l['label'] ? $l['label'].': ' : '').$l['text'], $s['lines']))->implode("\n");

    expect($sectionTitles)->toContain('Peripheral intervention on Right Superficial femoral artery')
        ->toContain('Peripheral intervention on Left Common iliac artery')
        ->and(count(array_filter($sectionTitles, fn ($t) => str_starts_with((string) $t, 'Peripheral intervention on '))))->toBe(2)
        ->and($text)->toContain('6F Crossover guiding catheter/sheath and 0.035 Glidewire guide wire.')
        ->toContain('Primary stenting of left CIA')
        ->not->toContain('Hidden catheter')
        ->not->toContain('Unused territory catheter')
        ->toContain('other interventions: DCB')
        ->toContain('right 0.55 → 0.92')
        ->toContain('No complication.')
        ->and($report->appendix())->toBe([]);

    // Switch t1 to manual mode while still a draft without sending t1_guiding_catheter -> preserved in DB.
    $this->actingAs($this->nurse)->put("/dashboard/procedures/peripheral/{$study->id}", [
        'nationalID' => '0033445566',
        'first_name' => 'Hassan',
        'last_name' => 'Moradi',
        'DateOf_date_peripheral' => '1405/07/09',
        't1_region' => '2',
        't1_description_mode' => 'manual',
        't1_description_manual' => 'Manual override text',
    ])->assertSessionHasNoErrors()->assertRedirect();
    expect($study->fresh()->t1_guiding_catheter)->toBe('6F Crossover')
        ->and($study->fresh()->t1_description_manual)->toBe('Manual override text');

    // Sign and check summary fallback when Final_result is empty.
    $this->actingAs($this->doctor)->post("/dashboard/procedures/peripheral/{$study->id}/finalize")->assertRedirect();
    expect($report->summaryText())->toContain('Right Superficial femoral artery: Successful')
        ->toContain('Left Common iliac artery: Successful');

    // A record with all three intervention territories populated renders all three sections.
    $this->actingAs($this->nurse)->post('/dashboard/procedures/peripheral', [
        'nationalID' => '0033445588',
        'first_name' => 'Nadia',
        'last_name' => 'Farah',
        'DateOf_date_peripheral' => '1405/07/11',
        't1_region' => '2', 't1_vessel' => '7', 't1_side' => '1', 't1_result' => '1',
        't2_region' => '1', 't2_vessel' => '2', 't2_side' => '2', 't2_result' => '2',
        't3_region' => '6', 't3_vessel' => '23', 't3_side' => '1', 't3_result' => '1',
    ])->assertSessionHasNoErrors()->assertRedirect();
    $three = PeripheralStudy::withoutGlobalScope(HospitalScope::class)->latest('id')->firstOrFail();
    $three->setRelation('patient', Patient::withoutGlobalScope(HospitalScope::class)->findOrFail($three->patient_id));
    $threeTitles = array_column(ProcedureReport::for('peripheral', $three->toReportArray())->sections(), 'title');
    expect($threeTitles)->toContain('Peripheral intervention on Right Superficial femoral artery')
        ->toContain('Peripheral intervention on Left Common iliac artery')
        ->toContain('Peripheral intervention on Right Renal artery');

    // Reject unknown choice codes.
    $this->actingAs($this->nurse)->post('/dashboard/procedures/peripheral', [
        'nationalID' => '0033445577',
        'first_name' => 'Bad',
        'last_name' => 'Code',
        'DateOf_date_peripheral' => '1405/07/09',
        't1_region' => 'INVALID',
    ])->assertSessionHasErrors('t1_region');
});

test('legacy peripheral record preserves values on edit and respects permissions and hospital scoping', function () {
    $patient = Patient::factory()->for($this->hospital)->create();
    $legacy = PeripheralStudy::create([
        'hospital_id' => $this->hospital->id,
        'patient_id' => $patient->id,
        'created_by' => $this->nurse->id,
        'DateOf_date_peripheral' => '1404/02/01',
        'Access' => 'RFA',
        'vessels' => 'Bilateral iliacs',
        'Final_result' => 'Patent',
    ]);
    $legacy->versions()->create([
        'hospital_id' => $this->hospital->id,
        'version' => 1,
        'status' => 'final',
        'data' => [
            'nationalID' => $patient->national_id,
            'first_name' => $patient->first_name,
            'last_name' => $patient->last_name,
            'DateOf_date_peripheral' => '1404/02/01',
            'Access' => 'RFA',
            'vessels' => 'Bilateral iliacs',
            'Final_result' => 'Patent',
        ],
    ]);

    // Legacy layout stays table-and-text even with default Auto mode accessors.
    $legacyReport = ProcedureReport::for('peripheral', $legacy->setRelation('patient', $patient)->toReportArray());
    expect($legacyReport->sections()[0]['title'])->toBe('Technical details')
        ->and($legacyReport->sections()[0]['table'][1])->toContain('RFA')
        ->and($legacyReport->appendix())->toBe([]);

    // Edit and save legacy record preserves existing values.
    $this->actingAs($this->nurse)->put("/dashboard/procedures/peripheral/{$legacy->id}", [
        'nationalID' => $patient->national_id,
        'first_name' => $patient->first_name,
        'last_name' => $patient->last_name,
        'DateOf_date_peripheral' => '1404/02/01',
        'Access' => 'RFA',
        'vessels' => 'Bilateral iliacs',
        'Final_result' => 'Patent',
    ])->assertSessionHasNoErrors()->assertRedirect();
    expect($legacy->fresh()->vessels)->toBe('Bilateral iliacs')
        ->and($legacy->fresh()->Final_result)->toBe('Patent');

    // Old signed snapshot renders cleanly.
    $this->actingAs($this->nurse)->get("/dashboard/procedures/peripheral/{$legacy->id}?version=1")
        ->assertOk()->assertSee('Peripheral Angiography Report')->assertSee('Bilateral iliacs');

    // Cross-hospital isolation.
    $outsider = User::factory()->for(Hospital::factory())->role(Role::Doctor)->create();
    $this->actingAs($outsider)->get("/dashboard/procedures/peripheral/{$legacy->id}")->assertNotFound();
    $this->actingAs($outsider)->put("/dashboard/procedures/peripheral/{$legacy->id}", ['vessels' => 'Hacked'])->assertNotFound();

    // Existing peripheral.* permissions apply.
    expect(Forms::allows($this->nurse, 'peripheral', 'view'))->toBeTrue()
        ->and(Forms::allows($this->nurse, 'peripheral', 'create'))->toBeTrue()
        ->and(Forms::allows($this->nurse, 'peripheral', 'finalize'))->toBeFalse()
        ->and(Forms::allows($this->doctor, 'peripheral', 'finalize'))->toBeTrue();

    $this->nurse->revokePermissionTo('peripheral.create');
    $this->nurse->unsetRelation('permissions');
    $this->actingAs($this->nurse)->post('/dashboard/procedures/peripheral', [
        'nationalID' => $patient->national_id,
        'first_name' => $patient->first_name,
        'last_name' => $patient->last_name,
        'DateOf_date_peripheral' => '1405/07/09',
    ])->assertForbidden();
});
