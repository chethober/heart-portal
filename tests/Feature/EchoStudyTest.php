<?php

use App\Enums\Role;
use App\Models\EchoStudy;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\Scopes\HospitalScope;
use App\Models\User;

beforeEach(function () {
    $this->hospital = Hospital::factory()->create();
    $this->tech = User::factory()->for($this->hospital)->role(Role::Nurse)->create();
});

function echoPayload(array $overrides = []): array
{
    return [
        'first_name' => 'Ali',
        'last_name' => 'Rezaei',
        'nationalID' => '۰۰۱۲۳۴۵۶۷۸',
        'dob' => '1360/02/15',
        'gender' => 'Male',
        'echo_date' => '1405/07/09',
        'Height' => 180,
        'Weight' => 80,
        'lv_EF' => 35,
        'lv_LVEDV' => 150,
        'lv_size' => 'Auto',
        'lv_rwma_checked' => '1',
        'other_des_lv' => 'apical thinning <script>alert(1)</script>',
        ...$overrides,
    ];
}

test('technician saves a study and the patient is created with encrypted identifiers', function () {
    $this->actingAs($this->tech)->postJson('/dashboard/studies', echoPayload())
        ->assertCreated()
        ->assertJson(['success' => true]);

    $patient = Patient::withoutGlobalScope(HospitalScope::class)->sole();
    expect($patient->hospital_id)->toBe($this->hospital->id)
        ->and($patient->national_id)->toBe('0012345678');

    $raw = DB::table('patients')->first();
    expect($raw->national_id)->not->toContain('0012345678');

    $study = EchoStudy::withoutGlobalScope(HospitalScope::class)->sole();
    expect($study->created_by)->toBe($this->tech->id)
        ->and($study->lv_EF)->toBe(35.0)
        ->and($study->lv_rwma_checked)->toBeTrue();
});

test('a second study reuses the patient and keeps demographics current', function () {
    $this->actingAs($this->tech)->postJson('/dashboard/studies', echoPayload())->assertCreated();
    $this->actingAs($this->tech)->postJson('/dashboard/studies', echoPayload(['nationalID' => '0012345678', 'phone_number' => '09120000000', 'dob' => null]))->assertCreated();

    $patient = Patient::withoutGlobalScope(HospitalScope::class)->sole();
    expect($patient->studies()->count())->toBe(2)
        ->and($patient->phone_number)->toBe('09120000000')
        ->and($patient->dob)->toBe('1360/02/15');
});

test('unknown fields and malformed values are rejected', function () {
    $this->actingAs($this->tech)
        ->postJson('/dashboard/studies', echoPayload(['id) VALUES (1); DROP TABLE patients; --' => 'x', 'lv_EF' => 'lots']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['lv_EF']);

    $this->actingAs($this->tech)->postJson('/dashboard/studies', echoPayload(['hospital_id' => 999]))
        ->assertJsonValidationErrors(['hospital_id']);

    // The reporting doctor is whoever signs, so it cannot be typed in.
    $this->actingAs($this->tech)->postJson('/dashboard/studies', echoPayload(['doctor' => 'Dr. Karimi']))
        ->assertJsonValidationErrors(['doctor']);

    expect(EchoStudy::withoutGlobalScope(HospitalScope::class)->count())->toBe(0);
});

test('required patient fields are enforced', function () {
    $this->actingAs($this->tech)->postJson('/dashboard/studies', echoPayload(['first_name' => '', 'nationalID' => '']))
        ->assertJsonValidationErrors(['first_name', 'nationalID']);
});

test('history and report render with derived values and sanitized free text', function () {
    $this->actingAs($this->tech)->postJson('/dashboard/studies', echoPayload())->assertCreated();
    $study = EchoStudy::withoutGlobalScope(HospitalScope::class)->sole();

    $this->actingAs($this->tech)->get('/dashboard/patients?nationalID=0012345678')
        ->assertOk()
        ->assertSee('Rezaei')
        ->assertSee(route('studies.show', $study), false);

    $this->actingAs($this->tech)->get("/dashboard/studies/{$study->id}")
        ->assertOk()
        ->assertSee($this->hospital->name)
        ->assertSeeText('There is mild LV enlargement')
        ->assertSee('apical thinning', false)
        ->assertDontSee('<script>alert(1)</script>', false)
        // The report opens inside the dashboard, with its navigation and no old navbar.
        ->assertSee('class="echo-report"', false)
        ->assertSee('id="nav-national-id"', false)
        ->assertDontSee('app-navbar', false);
});

test('live preview renders unsaved form data on a bare page', function () {
    $this->actingAs($this->tech)
        ->post('/dashboard/studies/preview', [...echoPayload(), 'lv_size' => 'Manual', 'lv_size_manual' => 'Borderline LV size'])
        ->assertOk()
        ->assertSee('Borderline LV size')
        ->assertDontSee('id="nav-national-id"', false)
        ->assertDontSee('DRAFT — NOT SIGNED');
});

test('hospitals cannot see each others patients or studies', function () {
    $this->actingAs($this->tech)->postJson('/dashboard/studies', echoPayload())->assertCreated();
    $study = EchoStudy::withoutGlobalScope(HospitalScope::class)->sole();

    $intruder = User::factory()->role(Role::Doctor)->create();

    $this->actingAs($intruder)->get("/dashboard/studies/{$study->id}")->assertNotFound();
    $this->actingAs($intruder)->delete("/dashboard/studies/{$study->id}")->assertNotFound();
    $this->actingAs($intruder)->get('/dashboard/patients?nationalID=0012345678')->assertOk()->assertDontSee('Rezaei');

    // Same national ID in another hospital creates a separate patient record.
    $this->actingAs($intruder)->postJson('/dashboard/studies', echoPayload(['first_name' => 'Other']))->assertCreated();
    expect(Patient::withoutGlobalScope(HospitalScope::class)->count())->toBe(2);
    $this->actingAs($this->tech)->get('/dashboard/patients?nationalID=0012345678')->assertDontSee('Other');
});

test('hospital admins can view but not create studies', function () {
    $admin = User::factory()->for($this->hospital)->role(Role::HospitalAdmin)->create();

    $this->actingAs($admin)->get('/dashboard/studies/create')->assertForbidden();
    $this->actingAs($admin)->postJson('/dashboard/studies', echoPayload())->assertForbidden();
    $this->actingAs($admin)->get('/dashboard/patients')->assertOk()->assertDontSee(route('studies.create'), false);
});

test('form page loads', function () {
    // The form lives inside the dashboard: its navigation is shown and the old navbar is gone.
    $this->actingAs($this->tech)->get(startStudyUrl($this->tech))
        ->assertOk()
        ->assertSee('echoForm', false)
        // The section titles sit on one line, scrolling sideways when the screen is too narrow.
        ->assertSee('section-nav-container is-one-line', false)
        ->assertSee(route('patients.index'), false)
        ->assertDontSee('app-navbar', false)
        ->assertDontSee('id="doctor"', false);
});

test('abnormal septal motion due to LBBB is saved and reported in the LV wall motion', function () {
    $this->actingAs($this->tech)->postJson('/dashboard/studies', echoPayload(['lv_rwma_checked' => null, 'lv_septal_motion_lbbb' => '1']))->assertCreated();
    $study = EchoStudy::withoutGlobalScope(HospitalScope::class)->sole();
    expect($study->lv_septal_motion_lbbb)->toBeTrue();

    $this->actingAs($this->tech)->get("/dashboard/studies/{$study->id}")->assertOk()
        ->assertSeeText('LV Wall Motion')
        ->assertSeeText('There is abnormal septal motion due to LBBB.')
        ->assertDontSeeText('There is no RWMA.');

    // With RWMA ticked and no abnormal segment, both are reported.
    $study->update(['lv_rwma_checked' => true]);
    $this->actingAs($this->tech)->get("/dashboard/studies/{$study->id}")->assertOk()
        ->assertSeeText('There is no RWMA. There is abnormal septal motion due to LBBB.');
});

test('the echo form lays out indication, body size, valves and pericardium as asked', function () {
    $html = $this->actingAs($this->tech)->get(startStudyUrl($this->tech))->assertOk()->getContent();
    $at = fn (string $needle) => strpos($html, $needle);

    // Echo indication is the first field of the clinical details, in two rows of four small
    // fields (Echo indication, BP, HR, Rhythm / Height, Weight, O2 sat, Echo type), then the history.
    $order = ['Echo_indication', 'BP', 'HR', 'Rhythm', 'Height', 'Weight', 'O2_sat', 'Echo_type', 'History_diseases'];
    $positions = array_map(fn (string $id) => $at('id="'.$id.'"'), $order);
    expect($positions)->toBe(collect($positions)->sort()->values()->all())
        ->and(substr_count(substr($html, $positions[0], $positions[8] - $positions[0]), '<div class="row"'))->toBe(0);

    // The LBBB box is beside RWMA and global hypokinesia.
    expect($at('id="lv_septal_motion_lbbb"'))->toBeGreaterThan($at('id="lv_global_hypokinesia"'))
        ->and($at('id="lv_septal_motion_lbbb"'))->toBeLessThan($at('id="rwma-segments"'));

    // Each valve: its type and the abnormality description on one row, the measurements on the next.
    foreach (['mv' => 'mv_PE_Velocity', 'av' => 'av_peakvelocity', 'pv' => 'pv_PV_velocity', 'tv' => 'tv_PE_Velocity'] as $valve => $first) {
        expect($html)->toMatch('/name="'.$valve.'_abnormality_description" type="text" \/>\s*<\/div>\s*<\/div>\s*<div class="row">\s*<div class="field">\s*<label for="'.$first.'">/')
            ->and($html)->not->toContain('id="'.$valve.'_abnormality_container" data-follows');
    }
    // The pulmonary valve's velocity comes before its stenosis and regurgitation.
    expect($at('id="pv_PV_velocity"'))->toBeLessThan($at('id="pv_stenosis1"'))
        ->and($at('id="pv_stenosis1"'))->toBeLessThan($at('id="pv_regurgitant"'))
        ->and($at('id="pv_regurgitant"'))->toBeLessThan($at('id="pv_PV_ACCT"'))
        ->and($at('id="pv_PV_ACCT"'))->toBeLessThan($at('id="pv_other_des"'));

    // The pericardium's choices are dropdowns.
    foreach (['pre_Morphology', 'pre_Pericardial_effusion', 'pre_Hemodynamic'] as $name) {
        expect($html)->toContain('<select id="'.$name.'" name="'.$name.'" data-widget="dropdown">');
    }
});

test('echo report renders age, sex, indication and history as an opening sentence with bolder bordered summary box only', function () {
    $response = $this->actingAs($this->tech)->postJson('/dashboard/studies', [
        'first_name' => 'Ali',
        'last_name' => 'Rezaei',
        'nationalID' => '0012345679',
        'dob' => '1351/01/01',
        'gender' => 'Male',
        'echo_date' => '1405/07/01',
        'Echo_indication' => 'Other',
        'other_Echo_indication' => 'dyspnea',
        'History_diseases' => 'HTN, DM',
        'lv_size' => 'Normal LV size',
        'summary' => 'Normal left ventricular systolic function.',
        'recommendation' => 'Routine follow-up.',
    ])->assertCreated();

    $id = $response->json('id');
    $html = $this->actingAs($this->tech)->get("/dashboard/studies/{$id}")->assertOk()->getContent();

    $lvPos = strpos($html, 'Left Ventricle (LV):');
    $summaryBoxPos = strpos($html, '<div class="summary-box">');
    $summaryEndPos = strpos($html, '</div>', $summaryBoxPos ?: 0);
    $recPos = strpos($html, 'Recommendation:');

    expect($html)
        ->toContain('A 54-year-old man referred to echocardiography due to dyspnea. The patient has a history of HTN, DM.')
        ->toContain('border: 2px solid #0066cc;')
        ->toContain('border-left: 6px solid #0066cc;')
        ->toContain('-webkit-print-color-adjust: exact;')
        ->not->toContain('<div class="report-summary">')
        ->and($lvPos)->toBeInt()->toBeLessThan($summaryBoxPos)
        ->and($summaryBoxPos)->toBeInt()->toBeLessThan($summaryEndPos)
        ->and($summaryEndPos)->toBeLessThan($recPos)
        ->and(substr($html, $summaryBoxPos, $summaryEndPos - $summaryBoxPos))
        ->toContain('Summary:')
        ->toContain('Normal left ventricular systolic function.')
        ->not->toContain('Left Ventricle (LV):')
        ->not->toContain('Recommendation:');
});

test('echo report omits summary box when summary text is empty', function () {
    $id = $this->actingAs($this->tech)->postJson('/dashboard/studies', [
        'first_name' => 'Ali',
        'last_name' => 'Rezaei',
        'nationalID' => '0012345679',
        'dob' => '1351/01/01',
        'gender' => 'Male',
        'echo_date' => '1405/07/01',
        'lv_size' => 'Normal LV size',
    ])->assertCreated()->json('id');

    $html = $this->actingAs($this->tech)->get("/dashboard/studies/{$id}")->assertOk()->getContent();

    expect($html)
        ->toContain('Report Summary')
        ->not->toContain('<div class="summary-box">')
        ->not->toContain('<div class="report-summary">');
});

test('echo form auto summary summarizes RWMA by territory name only and notes when absent', function () {
    $html = $this->actingAs($this->tech)->get(startStudyUrl($this->tech))->assertOk()->getContent();

    expect($html)
        ->toContain('There is RWMA in ${formatTerritories(rwmaTerritories)}')
        ->toContain('There is no RWMA')
        ->toContain('Global hypokinesia, with RWMA in ${formatTerritories(rwmaTerritories)}')
        ->toContain("return bullets.join(' ');")
        ->not->toContain("return bullets.join('\\n');")
        ->not->toContain('territoryMap[t].push');
});

test('echo form auto summary prefixes each valve\'s findings with its abbreviation', function () {
    $html = $this->actingAs($this->tech)->get(startStudyUrl($this->tech))->assertOk()->getContent();

    expect($html)
        ->toContain("{ code: 'MV', title: 'Mitral valve'")
        ->toContain("{ code: 'AV', title: 'Aortic valve'")
        ->toContain("{ code: 'TV', title: 'Tricuspid valve'")
        ->toContain("{ code: 'PV', title: 'Pulmonary valve'")
        ->toContain('valveAbs.push(`${v.code}: ${findings}`)')
        ->toContain('new RegExp(`^${v.code}')
        ->toContain('valveAbs.join(\'; \')')
        ->not->toContain('valveAbs.push(vDetails.join(\', \'))');
});

test('echo report summary keeps prefixed valve findings on one flowing line', function () {
    $summary = '• Moderate LV enlargement • MV: Mild MS, Moderate MR • AV: Mild AR • TV: Moderate TR • PV: Mild PR';

    $id = $this->actingAs($this->tech)->postJson('/dashboard/studies', [
        ...echoPayload(),
        'summary' => $summary,
    ])->assertCreated()->json('id');

    $html = $this->actingAs($this->tech)->get("/dashboard/studies/{$id}")->assertOk()->getContent();
    $summaryBoxPos = strpos($html, '<div class="summary-box">');
    $summaryEndPos = strpos($html, '</div>', $summaryBoxPos ?: 0);
    $summaryHtml = substr($html, $summaryBoxPos, $summaryEndPos - $summaryBoxPos);

    expect($summaryHtml)
        ->toContain($summary)
        ->toContain('MV: Mild MS, Moderate MR')
        ->toContain('AV: Mild AR')
        ->toContain('TV: Moderate TR')
        ->toContain('PV: Mild PR');

    $this->actingAs($this->tech)
        ->post('/dashboard/studies/preview', [...echoPayload(), 'summary' => $summary])
        ->assertOk()
        ->assertSee($summary, false);
});

test('echo report summary writes bullets on one flowing line for screen, preview and print', function () {
    $multiline = "• Moderate LV enlargement\n• EF: 35%\n• There is no RWMA";
    $inline = '• Moderate LV enlargement • EF: 35% • There is no RWMA';

    $id = $this->actingAs($this->tech)->postJson('/dashboard/studies', [
        ...echoPayload(),
        'summary' => $multiline,
    ])->assertCreated()->json('id');

    $html = $this->actingAs($this->tech)->get("/dashboard/studies/{$id}")->assertOk()->getContent();
    $summaryBoxPos = strpos($html, '<div class="summary-box">');
    $summaryEndPos = strpos($html, '</div>', $summaryBoxPos ?: 0);
    $summaryHtml = substr($html, $summaryBoxPos, $summaryEndPos - $summaryBoxPos);

    expect($html)
        ->toContain('white-space: normal;')
        ->not->toContain('white-space: pre-line;')
        ->and($summaryHtml)
        ->toContain($inline)
        ->not->toContain("• Moderate LV enlargement\n")
        ->not->toContain("• EF: 35%\n");

    $this->actingAs($this->tech)
        ->post('/dashboard/studies/preview', [...echoPayload(), 'summary' => $multiline])
        ->assertOk()
        ->assertSee($inline, false)
        ->assertDontSee("• Moderate LV enlargement\n", false);
});

test('echo report opening sentence degrades gracefully when age, sex, indication or history are missing', function () {
    $withMissingAgeAndSex = $this->actingAs($this->tech)->postJson('/dashboard/studies', [
        'first_name' => 'Sara',
        'last_name' => 'Ahmadi',
        'nationalID' => '0012345679',
        'echo_date' => '1405/07/01',
        'Echo_indication' => 'Other',
        'other_Echo_indication' => 'palpitations',
    ])->assertCreated()->json('id');

    $html1 = $this->actingAs($this->tech)->get("/dashboard/studies/{$withMissingAgeAndSex}")->assertOk()->getContent();
    expect($html1)
        ->toContain('A patient referred to echocardiography due to palpitations.')
        ->not->toContain('The patient has a history of')
        ->not->toContain('year-old');

    $withoutIndication = $this->actingAs($this->tech)->postJson('/dashboard/studies', [
        'first_name' => 'Sara',
        'last_name' => 'Ahmadi',
        'nationalID' => '0012345679',
        'dob' => '1365/03/02',
        'gender' => 'Female',
        'echo_date' => '1405/07/01',
        'History_diseases' => 'Asthma',
    ])->assertCreated()->json('id');

    $html2 = $this->actingAs($this->tech)->get("/dashboard/studies/{$withoutIndication}")->assertOk()->getContent();
    expect($html2)
        ->toContain('The patient has a history of Asthma.')
        ->not->toContain('referred to echocardiography due to');
});
