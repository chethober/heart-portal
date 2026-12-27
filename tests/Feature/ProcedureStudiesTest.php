<?php

use App\Enums\Role;
use App\Enums\StudyStatus;
use App\Models\Admission;
use App\Models\AngiographyStudy;
use App\Models\AngioplastyStudy;
use App\Models\DischargeStudy;
use App\Models\EchoStudy;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\RhcStudy;
use App\Models\Scopes\HospitalScope;
use App\Models\User;
use App\Reports\ProcedureReport;
use App\Support\Procedures;
use Illuminate\Support\Js;

dataset('procedures', array_keys(Procedures::MODELS));

/**
 * A minimal valid form: the patient, the procedure date and one unconditional finding.
 *
 * @return array{0: array<string, string>, 1: string} The payload and how the report shows the finding.
 */
function procedurePayload(string $procedure): array
{
    $fields = collect(Procedures::formFields($procedure))
        ->reject(fn (array $field) => isset($field['show_if']) || ($field['nest'] ?? true) === false);
    // Forms without choices (RHC, peripheral, intervention) are filled with a note instead.
    $name = $fields->search(fn (array $field) => $field['type'] === 'choice' && ($procedure !== 'discharge' || ($field['widget'] ?? null) !== 'checkbox'))
        ?: $fields->search(fn (array $field) => in_array($field['type'], ['text', 'multiline'], true));
    $field = $fields[$name];
    $value = $field['type'] === 'choice' ? (string) array_key_first($field['options']) : 'Demo finding';

    // A Persian report (the discharge summary) prints a choice's Persian wording.

    return [[
        'nationalID' => '0012345678',
        'first_name' => 'Ali',
        'last_name' => 'Rezaei',
        config("procedures.{$procedure}.date_field") => '1405/07/09',
        $name => $value,
    ], $field['type'] === 'choice' ? ($field['fa_options'] ?? $field['options'])[$value] : $value];
}

beforeEach(function () {
    $this->hospital = Hospital::factory()->create();
    $this->nurse = User::factory()->for($this->hospital)->role(Role::Nurse)->create();
    $this->doctor = User::factory()->for($this->hospital)->role(Role::Doctor)->create();
});

test('each heart form records, reports and signs a study', function (string $procedure) {
    [$payload, $label] = procedurePayload($procedure);

    $this->actingAs($this->nurse)->get(startStudyUrl($this->nurse, $procedure))
        ->assertOk()
        ->assertSee('dir="'.Procedures::dir($procedure).'"', false);
    $this->actingAs($this->nurse)->post("/dashboard/procedures/{$procedure}", $payload)->assertRedirect();

    $study = Procedures::model($procedure)::withoutGlobalScope(HospitalScope::class)->sole();
    expect($study->hospital_id)->toBe($this->hospital->id)
        ->and($study->performedOn())->toBe('1405/07/09');

    $this->actingAs($this->nurse)->get("/dashboard/procedures/{$procedure}/{$study->id}")
        ->assertOk()
        ->assertSee($label)
        ->assertSee('DRAFT — NOT SIGNED');

    $this->actingAs($this->nurse)->post("/dashboard/procedures/{$procedure}/{$study->id}/finalize")->assertForbidden();
    // The discharge summary is signed in steps (intern, resident, attending physician).
    foreach (range(0, count(Procedures::model($procedure)::SIGNOFFS)) as $signature) {
        $this->actingAs($this->doctor)->post("/dashboard/procedures/{$procedure}/{$study->id}/finalize")->assertRedirect();
    }

    expect($study->fresh()->status)->toBe(StudyStatus::Final)
        ->and($study->versions()->sole()->study_type)->toBe($procedure);
})->with('procedures');

test('each heart form is hidden from other hospitals', function (string $procedure) {
    [$payload] = procedurePayload($procedure);
    $this->actingAs($this->nurse)->post("/dashboard/procedures/{$procedure}", $payload)->assertRedirect();
    $study = Procedures::model($procedure)::withoutGlobalScope(HospitalScope::class)->sole();

    $outsider = User::factory()->for(Hospital::factory())->role(Role::Doctor)->create();

    $this->actingAs($outsider)->get("/dashboard/procedures/{$procedure}/{$study->id}")->assertNotFound();
    $this->actingAs($outsider)->put("/dashboard/procedures/{$procedure}/{$study->id}", $payload)->assertNotFound();
    $this->actingAs($outsider)->post("/dashboard/procedures/{$procedure}/{$study->id}/finalize")->assertNotFound();
    expect(Procedures::model($procedure)::count())->toBe(0);
})->with('procedures');

test('the shared patient step lists echo and every heart form', function () {
    $response = $this->actingAs($this->nurse)->get('/dashboard')->assertOk()->assertSee('value="echo"', false);

    foreach (array_keys(Procedures::MODELS) as $procedure) {
        $response->assertSee('value="'.$procedure.'"', false)->assertSee(Procedures::label($procedure));
    }
});

test('staff who cannot record studies get no New Study menu', function () {
    $admin = User::factory()->for($this->hospital)->role(Role::HospitalAdmin)->create();

    $this->actingAs($admin)->get('/dashboard/patients')->assertOk()->assertDontSee(route('procedures.create', 'angiography'));
});

test('each heart form previews its report live without saving', function (string $procedure) {
    [$payload, $label] = procedurePayload($procedure);

    $this->actingAs($this->nurse)->get(startStudyUrl($this->nurse, $procedure))
        ->assertOk()
        ->assertSee(str_replace('/', '\\/', route('procedures.preview', $procedure)), false)
        ->assertSee('Live Report Preview')
        ->assertSee('class="section-nav-btn"', false);

    $this->actingAs($this->nurse)->post("/dashboard/procedures/{$procedure}/preview", $payload)
        ->assertOk()
        ->assertSee('Rezaei')
        ->assertSee($label)
        ->assertSee('DRAFT');

    expect(Procedures::model($procedure)::count())->toBe(0);
})->with('procedures');

test('the preview needs the form permission and never shows another hospital\'s admission', function () {
    [$payload] = procedurePayload('angiography');
    $foreign = Admission::factory()->for(Patient::factory()->for(Hospital::factory()))->create(['ward' => 'Elsewhere ward']);

    $this->actingAs($this->nurse)->post('/dashboard/procedures/angiography/preview', [...$payload, 'admission_id' => $foreign->id])
        ->assertOk()
        ->assertDontSee('Elsewhere ward');

    $this->nurse->revokePermissionTo(['angiography.create', 'angiography.edit']);
    $this->actingAs($this->nurse)->post('/dashboard/procedures/angiography/preview', $payload)->assertForbidden();
});

test('saving a discharge summary keeps its retired complication fields and its written history', function () {
    [$payload] = procedurePayload('discharge');
    $this->actingAs($this->nurse)->post('/dashboard/procedures/discharge', $payload)->assertRedirect();
    $study = Procedures::model('discharge')::withoutGlobalScope(HospitalScope::class)->sole();
    // As heart's import leaves them: structured complications and a history without a mode.
    $study->forceFill(['diseasestatus' => '1', 'comp_after_cva' => '1', 'non_specific_explanation' => 'Imported history'])->save();

    $this->actingAs($this->nurse)->get("/dashboard/procedures/discharge/{$study->id}/edit")
        ->assertOk()
        ->assertDontSee('name="comp_after_cva"', false)
        ->assertSee('Imported history');
    expect($study->fresh()->history_mode)->toBe('manual');

    $this->actingAs($this->nurse)->put("/dashboard/procedures/discharge/{$study->id}", [
        ...$payload, 'diseasestatus' => '1', 'diseasestatus_other' => 'Hematoma',
        'history_mode' => 'manual', 'non_specific_explanation' => 'Imported history',
    ])->assertSessionHasNoErrors()->assertRedirect();

    $study->refresh();
    expect($study->comp_after_cva)->toBe('1')
        ->and($study->diseasestatus_other)->toBe('Hematoma')
        ->and($study->non_specific_explanation)->toBe('Imported history');

    // Auto builds the history from the complaints, so the written one is dropped.
    $this->actingAs($this->nurse)->put("/dashboard/procedures/discharge/{$study->id}", [...$payload, 'history_mode' => 'auto', 'non_specific_explanation' => 'Imported history'])
        ->assertRedirect();
    expect($study->fresh()->non_specific_explanation)->toBeNull();
});

test('the history\'s complaint boxes are only shown and kept in Auto mode, which a new summary starts in', function () {
    $html = $this->actingAs($this->nurse)->get(startStudyUrl($this->nurse, 'discharge'))->assertOk()->getContent();
    expect($html)->toMatch('/<option value="auto" selected/')
        ->toContain('x-show="v[&#039;history_mode&#039;] === &#039;auto&#039;"');

    [$payload] = procedurePayload('discharge');
    $complaints = ['clinicalcomplaint_syncope' => '1', 'symptoms_others' => 'Dizziness'];
    $this->actingAs($this->nurse)->post('/dashboard/procedures/discharge', [...$payload, ...$complaints, 'history_mode' => 'manual', 'non_specific_explanation' => 'Written by hand'])
        ->assertSessionHasNoErrors()->assertRedirect();
    $study = Procedures::model('discharge')::withoutGlobalScope(HospitalScope::class)->sole();
    expect($study->clinicalcomplaint_syncope)->toBeNull()
        ->and($study->symptoms_others)->toBeNull()
        ->and($study->non_specific_explanation)->toBe('Written by hand');

    $this->actingAs($this->nurse)->put("/dashboard/procedures/discharge/{$study->id}", [...$payload, ...$complaints, 'history_mode' => 'auto'])->assertRedirect();
    expect($study->fresh()->clinicalcomplaint_syncope)->toBe('1');
});

test('the history\'s complaints are one checkbox each, and dyspnea class shows only with dyspnea on exertion in Auto mode', function () {
    $html = $this->actingAs($this->nurse)->get(startStudyUrl($this->nurse, 'discharge'))->assertOk()->getContent();
    expect($html)->toContain('<input type="checkbox" name="clinicalcomplaint_syncope" value="1"')
        ->not->toContain('<select id="f-clinicalcomplaint_syncope"')
        ->toContain('x-on:change="v[\'clinicalcomplaint_asthmainactivity\'] = $event.target.checked ? \'1\' : \'\'"')
        ->toContain('x-show="v[&#039;history_mode&#039;] === &#039;auto&#039; &amp;&amp; v[&#039;clinicalcomplaint_asthmainactivity&#039;] === &#039;1&#039;"');
});

test('the discharge diagnoses are checkboxes, ticked only for Yes, and the arrhythmia type shows with arrhythmia', function () {
    [$payload] = procedurePayload('discharge');
    $this->actingAs($this->nurse)->post('/dashboard/procedures/discharge', [...$payload, 'stableangina' => '1', 'arrhythmia' => '1', 'typeOfArrhythmia' => 'AF', 'for_CABG' => '1'])
        ->assertSessionHasNoErrors()->assertRedirect();
    $study = Procedures::model('discharge')::withoutGlobalScope(HospitalScope::class)->sole();
    expect($study->stableangina)->toBe('1')->and($study->typeOfArrhythmia)->toBe('AF')->and($study->for_CABG)->toBe('1');

    // Heart's No (2) and Unknown (9) are not ticked.
    $study->forceFill(['heart_failure' => '2', 'lung_emboli' => '9'])->save();
    $html = $this->actingAs($this->nurse)->get("/dashboard/procedures/discharge/{$study->id}/edit")->assertOk()->getContent();
    expect($html)->toContain('<input type="checkbox" name="stableangina" value="1" checked')
        ->toContain('<input type="checkbox" name="for_CABG" value="1" checked')
        ->toMatch('/<input type="checkbox" name="heart_failure" value="1"\s*>/')
        ->toMatch('/<input type="checkbox" name="lung_emboli" value="1"\s*>/')
        ->not->toContain('<select id="f-stableangina"')
        ->toContain('x-show="v[&#039;arrhythmia&#039;] === &#039;1&#039;"');

    $this->actingAs($this->nurse)->put("/dashboard/procedures/discharge/{$study->id}", [...$payload, 'stableangina' => '1'])->assertRedirect();
    expect($study->fresh()->stableangina)->toBe('1')->and($study->fresh()->arrhythmia)->toBeNull()->and($study->fresh()->typeOfArrhythmia)->toBeNull();
});

test('the discharge risk factors (but smoking), surgical history and signs are checkboxes', function () {
    [$payload] = procedurePayload('discharge');
    $this->actingAs($this->nurse)->post('/dashboard/procedures/discharge', [...$payload, 'rf_diabetes_hx' => '1', 'dm_tx_oral' => '1', 'rf_opium' => '1',
        'cad_family_hx' => '1', 'cad_family_hx_father' => '1', 'rf_smoking' => '2', 'HxPCI' => '1', 'signs_rales' => '1'])
        ->assertSessionHasNoErrors()->assertRedirect();
    $study = Procedures::model('discharge')::withoutGlobalScope(HospitalScope::class)->sole();
    expect($study->only('rf_diabetes_hx', 'dm_tx_oral', 'rf_opium', 'cad_family_hx', 'rf_smoking', 'HxPCI', 'signs_rales'))
        ->toBe(['rf_diabetes_hx' => '1', 'dm_tx_oral' => '1', 'rf_opium' => '1', 'cad_family_hx' => '1', 'rf_smoking' => '2', 'HxPCI' => '1', 'signs_rales' => '1'])
        ->and($study->cad_family_hx_father)->toBeTruthy();

    // Heart's Unknown (2) and No (3) are not ticked.
    $study->forceFill(['hxPrevMI_main' => '2', 'rf_hyperchol_hx' => '3'])->save();
    $html = $this->actingAs($this->nurse)->get("/dashboard/procedures/discharge/{$study->id}/edit")->assertOk()->getContent();
    foreach (['rf_diabetes_hx', 'dm_tx_oral', 'rf_opium', 'cad_family_hx', 'HxPCI', 'signs_rales'] as $name) {
        expect($html)->toContain('<input type="checkbox" name="'.$name.'" value="1" checked');
    }
    foreach (['hxPrevMI_main', 'rf_hyperchol_hx', 'rf_hookah', 'crt', 'signs_s3'] as $name) {
        expect($html)->toMatch('/<input type="checkbox" name="'.$name.'" value="1"\s*(x-on:change="[^"]*")?\s*>/')
            ->not->toContain('<select id="f-'.$name.'"');
    }
    expect($html)->toContain('<select id="f-rf_smoking"');

    // The risk factors stay one run of checkboxes; what a ticked one reveals follows it, captioned.
    expect(strpos($html, 'name="rf_hyperchol_hx"'))->toBeLessThan(strpos($html, 'name="dm_tx_regimen"'))
        ->and($html)->toMatch('/x-show="v\[&#039;rf_diabetes_hx&#039;\] === &#039;1&#039;" x-cloak\s*>\s*<label>Diabetes<\/label>/')
        ->toMatch('/<label>Family history of heart disease<\/label>\s*<div class="cx-group" role="group">\s*<label class="cx-chip"\s*>\s*<input type="checkbox" name="cad_family_hx_father"/')
        ->toContain('>Hypertension treatment</label>');

    // Unticking clears what it revealed.
    $this->actingAs($this->nurse)->put("/dashboard/procedures/discharge/{$study->id}", [...$payload, 'dm_tx_oral' => '1'])->assertRedirect();
    expect($study->fresh()->rf_diabetes_hx)->toBeNull()->and($study->fresh()->dm_tx_oral)->toBeNull();
});

test('discharge medications can be added from the medications list', function () {
    $this->actingAs($this->nurse)->get(startStudyUrl($this->nurse, 'discharge'))->assertOk()
        ->assertSee('x-data="drugInsert('.Js::from(route('drugs.search')), false)
        ->assertSee('placeholder="Add from the medications list…"', false)
        ->assertSee('<textarea id="f-drugDischarge" name="drugDischarge"', false);
});

test('the discharge procedures have an Extract button for the procedure types the user may view', function () {
    $response = $this->actingAs($this->nurse)->get(startStudyUrl($this->nurse, 'discharge'))->assertOk();

    $response->assertSee('x-data="procedureExtract('.Js::from(['angiography' => route('procedures.summaries', 'angiography')]).', '.Js::from('f-angiography_coronersFor').')"', false)
        ->assertSee('x-data="procedureExtract('.Js::from(['angioplasty' => route('procedures.summaries', 'angioplasty')]).', '.Js::from('f-angioplasty_coronersFor').')"', false)
        ->assertSee('x-data="procedureExtract('.Js::from(['rhc' => route('procedures.summaries', 'rhc')]).', '.Js::from('f-heart_katetrismFor').')"', false)
        // "Other" picks the procedure type to extract from.
        ->assertSee('aria-label="Procedure type"', false);

    $this->nurse->revokePermissionTo('angioplasty.view');
    $this->actingAs($this->nurse->fresh())->get(startStudyUrl($this->nurse, 'discharge'))->assertOk()
        ->assertDontSee(route('procedures.summaries', 'angioplasty'));
});

test('Extract fetches the summaries of all the patient\'s studies of the procedure type, with dates, oldest first', function () {
    $patient = Patient::factory()->for($this->hospital)->create(['national_id' => '0012345678']);
    // Recorded later but performed earlier: ordered by the procedure date.
    $first = AngiographyStudy::factory()->for($patient)->create(['result_legacy' => '4', 'DateOf_Date_of_angiography' => '1404/12/5']);
    $second = AngiographyStudy::factory()->for($patient)->create(['result_legacy' => '6', 'DateOf_Date_of_angiography' => '1405/08/01', 'resulttt' => 'Candidate for CABG', 'created_at' => now()->subWeek()]);
    AngiographyStudy::factory()->for($patient)->create(['lad_Vessel_patency' => null, 'DateOf_Date_of_angiography' => '1405/08/02']); // nothing to summarise

    $studies = $this->actingAs($this->nurse)->getJson(route('procedures.summaries', ['angiography', 'nationalID' => '0012345678']))
        ->assertOk()
        ->json('studies');

    expect(array_column($studies, 'id'))->toBe([$first->id, $second->id])
        ->and(array_column($studies, 'date'))->toBe(['1404/12/5', '1405/08/01'])
        ->and($studies[0]['status'])->toBe('draft')
        ->and($studies[0]['summary'])->toBe('آنژیوگرافی عروق کرونر انجام شد One-vessel CAD (1VD)')
        ->and($studies[1]['summary'])->toBe('آنژیوگرافی عروق کرونر انجام شد Three-vessel CAD (3VD) + Candidate for CABG');

    // No study of that type for the patient, or no such patient.
    $this->actingAs($this->nurse)->getJson(route('procedures.summaries', ['angioplasty', 'nationalID' => '0012345678']))->assertOk()->assertExactJson(['studies' => []]);
    $this->actingAs($this->nurse)->getJson(route('procedures.summaries', ['angiography', 'nationalID' => '0099999999']))->assertOk()->assertExactJson(['studies' => []]);
    $this->actingAs($this->nurse)->getJson(route('procedures.summaries', ['angiography', 'nationalID' => '']))->assertStatus(422);

    $this->nurse->revokePermissionTo('angiography.view');
    $this->actingAs($this->nurse->fresh())->getJson(route('procedures.summaries', ['angiography', 'nationalID' => '0012345678']))->assertForbidden();
});

test('the discharge echo findings extract the summaries of the patient\'s echo studies', function () {
    $this->actingAs($this->nurse)->get(startStudyUrl($this->nurse, 'discharge'))->assertOk()
        ->assertSee('x-data="procedureExtract('.Js::from(['echo' => route('studies.summaries')]).', '.Js::from('f-important_result_summary').')"', false);

    $patient = Patient::factory()->for($this->hospital)->create(['national_id' => '0022222222']);
    $later = EchoStudy::factory()->for($patient)->create(['echo_date' => '1405/08/01', 'summary' => "• Moderate LV enlargement\n• EF: 35%"]);
    $earlier = EchoStudy::factory()->for($patient)->create(['echo_date' => '1405/02/01', 'summary' => '• Normal study']);
    EchoStudy::factory()->for($patient)->create(['summary' => null]); // nothing to extract

    $studies = $this->actingAs($this->nurse)->getJson(route('studies.summaries', ['nationalID' => '0022222222']))->assertOk()->json('studies');
    expect(array_column($studies, 'id'))->toBe([$earlier->id, $later->id])
        ->and(array_column($studies, 'date'))->toBe(['1405/02/01', '1405/08/01'])
        ->and($studies[1]['summary'])->toBe('• Moderate LV enlargement • EF: 35%')
        ->and($studies[1]['url'])->toBe(route('studies.show', $later));

    $this->actingAs($this->nurse)->getJson(route('studies.summaries', ['nationalID' => '']))->assertStatus(422);
    $this->nurse->revokePermissionTo('echo.view');
    $this->actingAs($this->nurse->fresh())->getJson(route('studies.summaries', ['nationalID' => '0022222222']))->assertForbidden();
    $this->actingAs($this->nurse->fresh())->get(startStudyUrl($this->nurse, 'discharge'))->assertOk()
        ->assertDontSee(route('studies.summaries'));
});

test('echo Extract never reads another hospital\'s echo studies', function () {
    $foreign = Patient::factory()->for(Hospital::factory())->create(['national_id' => '0012345678']);
    EchoStudy::factory()->for($foreign)->create(['summary' => 'Foreign study']);

    $this->actingAs($this->nurse)->getJson(route('studies.summaries', ['nationalID' => '0012345678']))
        ->assertOk()
        ->assertExactJson(['studies' => []]);

    $patient = Patient::factory()->for($this->hospital)->create(['national_id' => '0012345678']);
    $own = EchoStudy::factory()->for($patient)->create();

    expect(array_column($this->actingAs($this->nurse)->getJson(route('studies.summaries', ['nationalID' => '0012345678']))->json('studies'), 'id'))->toBe([$own->id]);
});

test('Extract never reads another hospital\'s procedures', function () {
    $foreign = Patient::factory()->for(Hospital::factory())->create(['national_id' => '0012345678']);
    AngiographyStudy::factory()->for($foreign)->create(['result_legacy' => '6']);

    $this->actingAs($this->nurse)->getJson(route('procedures.summaries', ['angiography', 'nationalID' => '0012345678']))
        ->assertOk()
        ->assertExactJson(['studies' => []]);

    // The same patient here: only this hospital's own study is found.
    $patient = Patient::factory()->for($this->hospital)->create(['national_id' => '0012345678']);
    $own = AngiographyStudy::factory()->for($patient)->create(['result_legacy' => '4']);

    expect(array_column($this->actingAs($this->nurse)->getJson(route('procedures.summaries', ['angiography', 'nationalID' => '0012345678']))->json('studies'), 'id'))->toBe([$own->id]);
});

test('the discharge form folds each part of Others under its heading, one open at a time', function () {
    $html = $this->actingAs($this->nurse)->get(startStudyUrl($this->nurse, 'discharge'))->assertOk()->getContent();
    expect($html)->toContain('x-data="{ part: null }"')
        ->toContain('class="collapse-trigger" :aria-expanded="part === 0" x-on:click="part = part === 0 ? null : 0">Other Non-invasive Tests</button>')
        ->toContain('>HF Specific</button>')
        ->and(substr_count($html, 'class="collapse-part"'))->toBe(11);

    // A part with an error opens.
    [$payload] = procedurePayload('discharge');
    $html = $this->actingAs($this->nurse)->from(startStudyUrl($this->nurse, 'discharge'))->followingRedirects()
        ->post('/dashboard/procedures/discharge', [...$payload, 'exercise_stress_test' => 'nope'])->getContent();
    expect($html)->toContain('x-data="{ part: 0 }"');
});

test('the angiography form folds every Vessel characteristics group behind a dropdown', function () {
    $sections = collect(Procedures::sections('angiography'));
    $expected = $sections->sum(fn (array $section) => collect($section['fields'])
        ->contains(fn (array $field) => ! ($field['retired'] ?? false) && ($field['group'] ?? null) === 'Vessel characteristics') ? 1 : 0);

    $html = $this->actingAs($this->nurse)->get(startStudyUrl($this->nurse, 'angiography'))->assertOk()->getContent();

    // One closed dropdown per vessel and graft, and no always-visible heading left behind.
    expect($expected)->toBeGreaterThan(15)
        ->and(substr_count($html, 'class="disclosure-part"'))->toBe($expected)
        ->and(substr_count($html, '<span>Vessel characteristics <span class="disclosure-count"'))->toBe($expected)
        ->and($html)->not->toContain('class="subsection-title" style="flex: 1 1 100%; margin: 8px 0 0">Vessel characteristics<')
        ->and($html)->not->toContain('margin-bottom: 8px">Vessel characteristics<')
        ->and($html)->toContain('x-data="{ open: false, set: 0,');

    // Each dropdown's fields are inside it and hidden until it is opened; they still post.
    $start = strpos($html, 'class="disclosure-part"');
    $panel = substr($html, $start, strpos($html, 'class="disclosure-part"', $start + 1) - $start);
    expect($panel)->toContain('x-show="open"')->toContain('name="lm_Vessle_size"')->toContain('name="lm_TIMI_Flow"')
        ->not->toContain('name="lm_Vessel_patency"')->not->toContain('name="lm_grade"');
    expect($html)->toContain('name="svgom_Vessle_size"')->toContain('name="limalad_Run_off"');

    // The vessel patency and stenosis fields stay visible outside the dropdown.
    $patency = strpos($html, 'name="lm_Vessel_patency"');
    $dropdown = strpos($html, 'class="disclosure-part"');
    expect($patency)->toBeLessThan($dropdown);
});

test('a vessel characteristics dropdown with an error opens, others stay closed', function () {
    [$payload] = procedurePayload('angiography');
    $expected = collect(Procedures::sections('angiography'))->filter(fn (array $section) => collect($section['fields'])
        ->contains(fn (array $field) => ! ($field['retired'] ?? false) && ($field['group'] ?? null) === 'Vessel characteristics'))->count();
    $html = $this->actingAs($this->nurse)->from(startStudyUrl($this->nurse, 'angiography'))->followingRedirects()
        ->post('/dashboard/procedures/angiography', [...$payload, 'lad_TIMI_Flow' => 'nope'])->getContent();

    expect(substr_count($html, 'x-data="{ open: true, set: 0,'))->toBe(1)
        ->and(substr_count($html, 'x-data="{ open: false, set: 0,'))->toBe($expected - 1);
});

test('the vessel characteristics dropdown posts and saves its fields, and another hospital cannot reach the study', function () {
    [$payload] = procedurePayload('angiography');
    $this->actingAs($this->nurse)->post('/dashboard/procedures/angiography', [...$payload, 'lad_TIMI_Flow' => '4', 'lad_Calcification' => '3'])->assertSessionHasNoErrors()->assertRedirect();
    $study = AngiographyStudy::withoutGlobalScope(HospitalScope::class)->sole();
    expect($study->lad_TIMI_Flow)->toBe('4')->and($study->lad_Calcification)->toBe('3');

    $html = $this->actingAs($this->nurse)->get("/dashboard/procedures/angiography/{$study->id}/edit")->assertOk()->getContent();
    expect($html)->toContain('<option value="4" selected>3</option>');

    $outsider = User::factory()->for(Hospital::factory())->role(Role::Nurse)->create();
    $this->actingAs($outsider)->get("/dashboard/procedures/angiography/{$study->id}/edit")->assertNotFound();
    $this->actingAs($outsider)->put("/dashboard/procedures/angiography/{$study->id}", [...$payload, 'lad_TIMI_Flow' => '1'])->assertNotFound();
    expect($study->fresh()->lad_TIMI_Flow)->toBe('4');
});

test('the angioplasty form places the description of lesion button in the first row of each territory', function () {
    $html = $this->actingAs($this->nurse)->get(startStudyUrl($this->nurse, 'angioplasty'))->assertOk()->getContent();

    foreach ([1, 2, 3] as $n) {
        $territoryPos = strpos($html, "name=\"t{$n}_territory_of_intervention\"");
        $btnPos = strpos($html, '<span>description of lesion <span class="disclosure-count"', $territoryPos);
        $panelPos = strpos($html, 'class="collapse-panel"', $btnPos);
        $nextGroupPos = strpos($html, "name=\"t{$n}_guiding_catheters_name1\"", $panelPos);

        expect($territoryPos)->not->toBeFalse()
            ->and($btnPos)->toBeGreaterThan($territoryPos)
            ->and($panelPos)->toBeGreaterThan($btnPos)
            ->and($nextGroupPos)->toBeGreaterThan($panelPos);

        $panel = substr($html, $panelPos, $nextGroupPos - $panelPos);
        expect($panel)->toContain('x-show="open"')->toContain('x-cloak');
        foreach (['description_of_lesion', 'lesion_length', 'thrombosis', 'calcification', 'in_stent_restenosis', 'other_lesion', 'preprocedural', 'postprocedural'] as $field) {
            expect($panel)->toContain("name=\"t{$n}_{$field}\"");
        }
    }
});

test('a saved territory keeps its lesion fields on edit', function () {
    [$payload] = procedurePayload('angioplasty');
    $this->actingAs($this->nurse)->post('/dashboard/procedures/angioplasty', [...$payload, 't2_territory_of_intervention' => '2', 't2_description_of_lesion' => '1', 't1_description_of_lesion' => '2'])->assertSessionHasNoErrors()->assertRedirect();
    $study = AngioplastyStudy::withoutGlobalScope(HospitalScope::class)->sole();
    expect($study->t2_description_of_lesion)->toBe('1')->and($study->t1_description_of_lesion)->toBe('2');

    $html = $this->actingAs($this->nurse)->get("/dashboard/procedures/angioplasty/{$study->id}/edit")->assertOk()->getContent();
    expect($html)->toContain('<option value="1" selected>stenotic</option>');
});

test('the angioplasty form arranges pre dilatation, stent1, stent2, stent3 and post dilatation buttons in one row with none open by default', function () {
    $html = $this->actingAs($this->nurse)->get(startStudyUrl($this->nurse, 'angioplasty'))->assertOk()->getContent();

    foreach (['pre dilatation', 'stent1', 'stent2', 'stent3', 'post dilatation'] as $button) {
        expect(substr_count($html, "<span>{$button} <span class=\"disclosure-count\""))->toBe(3)
            ->and($html)->not->toContain('class="subsection-title" style="flex: 1 1 100%; margin: 8px 0 0">'.$button.'<');
    }
    expect($html)->toContain('active: null');

    foreach ([1, 2, 3] as $n) {
        $start = strpos($html, "<div id=\"sec-{$n}\"");
        $end = strpos($html, '<div id="sec-'.($n + 1).'"', $start) ?: strpos($html, '<div class="controls">', $start);
        $section = substr($html, $start, $end - $start);

        $barStart = strpos($section, '<div class="collapse-bar">');
        $panelsStart = strpos($section, '<div class="collapse-panel"', $barStart);
        $bar = substr($section, $barStart, $panelsStart - $barStart);
        $panels = substr($section, $panelsStart);

        $preBtnPos = strpos($bar, '<span>pre dilatation <span class="disclosure-count"');
        $s1BtnPos = strpos($bar, '<span>stent1 <span class="disclosure-count"');
        $s2BtnPos = strpos($bar, '<span>stent2 <span class="disclosure-count"');
        $s3BtnPos = strpos($bar, '<span>stent3 <span class="disclosure-count"');
        $postBtnPos = strpos($bar, '<span>post dilatation <span class="disclosure-count"');

        expect($preBtnPos)->not->toBeFalse()
            ->and($s1BtnPos)->toBeGreaterThan($preBtnPos)
            ->and($s2BtnPos)->toBeGreaterThan($s1BtnPos)
            ->and($s3BtnPos)->toBeGreaterThan($s2BtnPos)
            ->and($postBtnPos)->toBeGreaterThan($s3BtnPos)
            ->and($section)->not->toContain("name=\"t{$n}_predilatation\"")
            ->and($section)->not->toContain("name=\"t{$n}_postdilatation\"");

        $prePos = strpos($panels, "name=\"t{$n}_pre_BalloonName\"");
        $s1Pos = strpos($panels, "name=\"t{$n}_stentType1\"");
        $postPos = strpos($panels, "name=\"t{$n}_post_BalloonName\"");

        expect($prePos)->not->toBeFalse()
            ->and($s1Pos)->toBeGreaterThan($prePos)
            ->and($postPos)->toBeGreaterThan($s1Pos)
            ->and($panels)->toContain('x-cloak');

        $barEnd = strpos($panels, "name=\"t{$n}_aspiration_thrombectomy\"");
        $barPanels = substr($panels, 0, $barEnd);

        foreach (['pre' => $prePos, 'post' => $postPos] as $kind => $pos) {
            $panelStart = strrpos(substr($barPanels, 0, $pos), '<div class="collapse-panel"');
            $panelEnd = strpos($barPanels, '<div class="collapse-panel"', $pos) ?: strlen($barPanels);
            $panelHtml = html_entity_decode(substr($barPanels, $panelStart, $panelEnd - $panelStart), ENT_QUOTES);

            expect($panelHtml)->toContain('<div class="row" data-max-cols="6" data-min-width="140">')
                ->and($panelHtml)->not->toContain('is-sub')
                ->and($panelHtml)->not->toContain('x-show="v[');

            foreach (['BalloonName', 'BalloonSize', 'BalloonPressure'] as $balloon) {
                expect($panelHtml)->toContain("name=\"t{$n}_{$kind}_{$balloon}\"");
            }
        }
    }

    [$payload] = procedurePayload('angioplasty');
    $this->actingAs($this->nurse)->post('/dashboard/procedures/angioplasty', [
        ...$payload,
        't1_territory_of_intervention' => '2',
        't1_pre_BalloonName' => 'Sprinter',
        't1_pre_BalloonSize' => '2.5x15',
        't1_pre_BalloonPressure' => 12,
        't1_post_BalloonName' => 'NC Quantum',
        't1_post_BalloonSize' => '3.5x12',
        't1_post_BalloonPressure' => 18,
    ])->assertSessionHasNoErrors()->assertRedirect();

    $study = AngioplastyStudy::withoutGlobalScope(HospitalScope::class)->latest('id')->firstOrFail();
    expect($study->t1_predilatation)->toBeNull()
        ->and($study->t1_pre_BalloonName)->toBe('Sprinter')
        ->and($study->t1_pre_BalloonSize)->toBe('2.5x15')
        ->and($study->t1_pre_BalloonPressure)->toBe(12.0)
        ->and($study->t1_postdilatation)->toBeNull()
        ->and($study->t1_post_BalloonName)->toBe('NC Quantum')
        ->and($study->t1_post_BalloonSize)->toBe('3.5x12')
        ->and($study->t1_post_BalloonPressure)->toBe(18.0);

    $this->actingAs($this->nurse)->get("/dashboard/procedures/angioplasty/{$study->id}")
        ->assertOk()
        ->assertSee('Performed with balloon (Sprinter, 2.5x15, 12 ATM).')
        ->assertSee('Performed with balloon (NC Quantum, 3.5x12, 18 ATM).');
});

test('the angioplasty bifurcating lesion fields are folded behind a button', function () {
    $html = $this->actingAs($this->nurse)->get(startStudyUrl($this->nurse, 'angioplasty'))->assertOk()->getContent();

    // Territory 3 has no bifurcation fields.
    expect(substr_count($html, '<span>Bifurcating lesion <span class="disclosure-count"'))->toBe(2);

    $start = strpos($html, '<span>Bifurcating lesion <span class="disclosure-count"');
    $panel = substr($html, $start, strpos($html, 'name="t1_Result_Of_PCI_1"', $start) - $start);
    foreach (['t1_Bifurcatinglesion', 't1_Bifurcation_Stenting_Site', 't1_BifurcationStenting', 't1_nameTechnique', 't1_finalKBS'] as $field) {
        expect($panel)->toContain("name=\"{$field}\"");
    }
    expect($panel)->toContain('x-show="open"')->not->toContain('name="t1_post_BalloonName"')->not->toContain('name="t1_Result_Of_PCI_1"');
    expect(strpos($html, 'name="t1_post_BalloonName"'))->toBeLessThan($start);
});

test('the angioplasty form removes duplicate titles and aligns the description of lesion button', function () {
    $html = $this->actingAs($this->nurse)->get(startStudyUrl($this->nurse, 'angioplasty'))->assertOk()->getContent();

    // Repeated section headers are omitted where the tab label equals the section title.
    foreach (['angioplasty', 'territory of intervention1', 'territory of intervention2', 'territory of intervention3'] as $title) {
        expect($html)->not->toContain('<div class="form-section-header">'.$title.'</div>');
    }
    // Abbreviated complication tabs keep their full section headers.
    expect($html)
        ->toContain('<div class="form-section-header">Vessel Complication</div>')
        ->toContain('<div class="form-section-header">PCI induced Complication</div>');

    // Duplicate group headings are hidden.
    expect($html)
        ->not->toContain('>PCI induced Complication:</div>')
        ->not->toContain('>Result of pci</div>');

    // Repeated inner labels inside disclosures are replaced with spacers + aria-label.
    foreach (['t1_description_of_lesion', 't2_description_of_lesion', 't3_description_of_lesion'] as $field) {
        expect($html)
            ->not->toContain('<label for="f-'.$field.'">')
            ->toContain('name="'.$field.'"')
            ->toContain('aria-label="description of lesion"');
    }
    expect($html)
        ->not->toContain('<label for="f-t1_Bifurcatinglesion">')
        ->toContain('name="t1_Bifurcatinglesion"')
        ->toContain('aria-label="Bifurcating lesion"');

    // All three territories align the inline disclosure button with a label spacer.
    expect(substr_count($html, '<div class="field inline-disclosure-field">'))->toBe(3);
});

test('the angioplasty complications have their own Comp and PCI R. Comp tabs after the territory tabs', function () {
    $html = $this->actingAs($this->nurse)->get(startStudyUrl($this->nurse, 'angioplasty'))->assertOk()->getContent();

    preg_match_all('/<span class="btn-abbr">([^<]*)<\/span>/', $html, $tabs);
    expect($tabs[1])->toBe(['angioplasty', 'territory of intervention1', 'territory of intervention2', 'territory of intervention3', 'Comp', 'PCI R. Comp']);

    $section = function (int $index) use ($html): string {
        $start = strpos($html, "<div id=\"sec-{$index}\"");
        $end = strpos($html, '<div id="sec-'.($index + 1).'"', $start) ?: strpos($html, '<div class="controls">', $start);

        return substr($html, $start, $end - $start);
    };
    $vessel = ['no_reflow', 'stentThrombosis', 'vesselDissection', 'vesselPerforation', 'othervesselcomplication', 'VesselComplicationAction', 'VesselComplicationResult'];
    $pci = ['pci_Cardiogenic_shock', 'pci_Tamponade', 'pci_Emergent_CABG', 'pci_management_complication'];

    expect($section(4))->toContain('Vessel Complication');
    foreach ([1, 2, 3] as $n) {
        expect($section($n))->not->toContain('_no_reflow"')->not->toContain("t{$n}_VesselComplicationResult");
        foreach ($vessel as $field) {
            expect($section(4))->toContain("name=\"t{$n}_{$field}\"");
        }
    }
    foreach ($pci as $field) {
        expect($section(5))->toContain("name=\"{$field}\"")->and($section(3))->not->toContain("name=\"{$field}\"")->and($section(4))->not->toContain("name=\"{$field}\"");
    }
    // What stays in the territories' last tab is not a complication.
    expect($section(3))->toContain('name="pci_Description_PCI"')->and($section(5))->not->toContain('name="pci_Description_PCI"');
});

test('the angioplasty indications are checkboxes, ticked only for Yes', function () {
    $indications = ['PCI_for_elective_status', 'PCI_for_STEMI_unstable', 'PCI_for_STEMI_stable_higherthan_12hrs', 'PCI_for_STEMI_stable_after_succesful_thrombolysis',
        'Rescue_PCI_for_STEMI_after_faild_thrombolysis', 'PCI_for_highrisk_nonSTEMI', 'PCI_for_iatrogenic_with_complication', 'Repeated_PCI_for_treating_prior_PCI_complication',
        'staged_PCI', 'Neglected_MI'];
    [$payload] = procedurePayload('angioplasty');
    $this->actingAs($this->nurse)->post('/dashboard/procedures/angioplasty', [...$payload, 'PCI_for_elective_status' => '1', 'Neglected_MI' => '1', 'other_Indication' => 'Other'])
        ->assertSessionHasNoErrors()->assertRedirect();
    $study = AngioplastyStudy::withoutGlobalScope(HospitalScope::class)->sole();
    expect($study->PCI_for_elective_status)->toBe('1')->and($study->Neglected_MI)->toBe('1')->and($study->staged_PCI)->not->toBe('1');

    // Heart's No (0) is not ticked.
    $study->forceFill(['staged_PCI' => '0'])->save();
    $html = $this->actingAs($this->nurse)->get("/dashboard/procedures/angioplasty/{$study->id}/edit")->assertOk()->getContent();
    foreach ($indications as $name) {
        expect($html)->not->toContain('<select id="f-'.$name.'"')->and($html)->toContain('<input type="checkbox" name="'.$name.'" value="1"');
    }
    expect($html)->toContain('<input type="checkbox" name="PCI_for_elective_status" value="1" checked')
        ->toContain('<input type="checkbox" name="Neglected_MI" value="1" checked')
        ->toMatch('/<input type="checkbox" name="staged_PCI" value="1"\s*>/')
        ->and($html)->toContain('name="other_Indication"');

    $this->actingAs($this->nurse)->put("/dashboard/procedures/angioplasty/{$study->id}", [...$payload, 'staged_PCI' => '1'])->assertRedirect();
    expect($study->fresh()->staged_PCI)->toBe('1')->and($study->fresh()->PCI_for_elective_status)->not->toBe('1');
});

test('angioplasty values in the folded and hidden parts post and save, and another hospital cannot reach the study', function () {
    [$payload] = procedurePayload('angioplasty');
    $this->actingAs($this->nurse)->post('/dashboard/procedures/angioplasty', [...$payload,
        't1_territory_of_intervention' => '2', 't1_thrombosis' => '1', 't1_stentType2' => '2', 't1_nameOfstent2' => 'Xience',
        't1_Bifurcatinglesion' => '1', 't1_finalKBS' => '1',
    ])->assertSessionHasNoErrors()->assertRedirect();

    $study = AngioplastyStudy::withoutGlobalScope(HospitalScope::class)->sole();
    expect($study->t1_thrombosis)->toBe('1')->and($study->t1_nameOfstent2)->toBe('Xience')
        ->and($study->t1_Bifurcatinglesion)->toBe('1')->and($study->t1_finalKBS)->toBe('1');

    $outsider = User::factory()->for(Hospital::factory())->role(Role::Nurse)->create();
    $this->actingAs($outsider)->get("/dashboard/procedures/angioplasty/{$study->id}/edit")->assertNotFound();
    $this->actingAs($outsider)->put("/dashboard/procedures/angioplasty/{$study->id}", [...$payload, 't1_nameOfstent2' => 'Other'])->assertNotFound();
    expect($study->fresh()->t1_nameOfstent2)->toBe('Xience');
});

test('the final diagnosis list shows once three letters are typed', function () {
    $this->actingAs($this->nurse)->get(startStudyUrl($this->nurse, 'discharge'))->assertOk()
        ->assertSee('<div x-show="searching" x-cloak', false)
        ->assertSee('name="final_diagnosis_codes[]"', false);
});

test('the discharge form groups its sections and leaves out risk factor dates and non-statin medication', function () {
    [$payload] = procedurePayload('discharge');
    $this->actingAs($this->nurse)->post('/dashboard/procedures/discharge', $payload)->assertRedirect();
    $study = Procedures::model('discharge')::withoutGlobalScope(HospitalScope::class)->sole();
    // Imported from heart, these are kept although the form no longer asks for them.
    $study->forceFill(['DateOf_hxPrevMI_date' => '1400/01/01', 'hyperchol_tx_non_statin' => '1'])->save();

    $html = $this->actingAs($this->nurse)->get("/dashboard/procedures/discharge/{$study->id}/edit")->assertOk()->getContent();
    $abbrs = preg_match_all('/<span class="btn-abbr">([^<]*)<\/span>/', $html, $matches) ? $matches[1] : [];
    expect($abbrs)->toBe(['PI', 'RF', 'PSH', 'VS', 'PE', 'Px', 'Dx', 'ECG', 'Lab', 'Tx', 'Com', 'HC', 'Rec', 'Meds', 'DS', 'Others'])
        ->and($html)->toContain('title="Post Surgical History"')->toContain('title="Admission Vital Signs"')
        ->toContain('MI — Reperfusion Therapy')->toContain('HF Specific')->toContain('CABG — Operation Information')
        ->not->toContain('name="DateOf_hxPrevMI_date"')->not->toContain('name="hyperchol_tx_non_statin"');

    $this->actingAs($this->nurse)->put("/dashboard/procedures/discharge/{$study->id}", $payload)->assertSessionHasNoErrors()->assertRedirect();
    expect($study->fresh()->DateOf_hxPrevMI_date)->toBe('1400/01/01')
        ->and($study->fresh()->hyperchol_tx_non_statin)->toBe('1');
});

test('the discharge form is in English while its report keeps heart\'s Persian wording', function () {
    $this->actingAs($this->nurse)->get(startStudyUrl($this->nurse, 'discharge'))
        ->assertOk()
        ->assertSee('title="Risk Factors &amp; Past Medical History"', false)
        ->assertSee('<span class="btn-abbr">RF</span>', false)
        ->assertSee('section-nav-container is-one-line', false)
        ->assertSee('Syncope')
        ->assertDontSee('سنکوب');

    $report = ProcedureReport::for('discharge', ['history_mode' => 'auto', 'clinicalcomplaint_syncope' => '1', 'disch_status' => '1', 'symptoms_others' => null]);
    $text = collect($report->sections())->flatMap(fn ($section) => array_column($section['lines'], 'text'))->implode(' ');
    expect($text)->toContain('سنکوب')->toContain('بهبودی کامل')->not->toContain('Syncope');
});

test('Local / Non-local (bomi) is retired from the discharge form while legacy stored records stay intact', function () {
    $createHtml = $this->actingAs($this->nurse)->get(startStudyUrl($this->nurse, 'discharge'))->assertOk()->getContent();
    expect($createHtml)
        ->not->toContain('name="bomi"')
        ->not->toContain('id="f-bomi"');

    [$payload] = procedurePayload('discharge');
    $this->actingAs($this->nurse)->post('/dashboard/procedures/discharge', $payload)->assertSessionHasNoErrors()->assertRedirect();
    $study = Procedures::model('discharge')::withoutGlobalScope(HospitalScope::class)->sole();

    // New discharge without bomi renders cleanly without Residency status in header items.
    expect(ProcedureReport::for('discharge', $study->toReportArray())->headerItems())->toBe([]);

    // Legacy stored bomi is preserved when editing through the form and still shown in the report header.
    $study->forceFill(['bomi' => '1'])->save();
    $editHtml = $this->actingAs($this->nurse)->get("/dashboard/procedures/discharge/{$study->id}/edit")->assertOk()->getContent();
    expect($editHtml)
        ->not->toContain('name="bomi"')
        ->not->toContain('id="f-bomi"');

    $this->actingAs($this->nurse)->put("/dashboard/procedures/discharge/{$study->id}", $payload)->assertSessionHasNoErrors()->assertRedirect();
    $fresh = $study->fresh();
    expect($fresh->bomi)->toBe('1')
        ->and(ProcedureReport::for('discharge', $fresh->toReportArray())->headerItems())->toHaveKey(__('Residency status'));
});

test('the RHC form has Indication, Result and Recommendation tabs and no Registration tab', function () {
    $html = $this->actingAs($this->nurse)->get(startStudyUrl($this->nurse, 'rhc'))->assertOk()->getContent();

    preg_match_all('/<span class="btn-abbr">([^<]*)<\/span>/', $html, $matches);
    expect($matches[1])->toBe(['Indication', 'Right heart catheterization', 'Result', 'Recommendation'])
        ->and($html)->not->toContain('name="qID"')
        ->and($html)->toContain('<select id="f-indication" name="indication" x-model="v[\'indication\']"')
        ->toContain('Evaluation for cause of pulmonary hypertension')
        ->toContain('x-show="v[&#039;indication&#039;] === &#039;99&#039;"')
        ->toContain('name="indication_other"')
        ->toContain('name="right_heart_result"')
        ->toContain('name="right_heart_recommendation"');
});

test('an RHC study keeps the written-in indication only for Other, and keeps a retired registry code', function () {
    [$payload] = procedurePayload('rhc');

    $this->actingAs($this->nurse)->post('/dashboard/procedures/rhc', [...$payload, 'indication' => '99', 'indication_other' => 'Shunt work-up'])->assertSessionHasNoErrors()->assertRedirect();
    $study = RhcStudy::withoutGlobalScope(HospitalScope::class)->sole();
    $study->forceFill(['qID' => 'R-17'])->save();
    expect($study->indication)->toBe('99')->and($study->indication_other)->toBe('Shunt work-up');

    $this->actingAs($this->nurse)->put("/dashboard/procedures/rhc/{$study->id}", [...$payload, 'indication' => '1', 'indication_other' => 'Shunt work-up'])->assertSessionHasNoErrors()->assertRedirect();
    expect($study->fresh()->indication)->toBe('1')->and($study->fresh()->indication_other)->toBeNull()->and($study->fresh()->qID)->toBe('R-17');
});

test('the header search bar icon is a submit button', function () {
    $html = $this->actingAs($this->nurse)->get('/dashboard')->assertOk()->getContent();
    expect($html)->toMatch('/<form[^>]+role="search"[^>]*>.*?<button type="submit"[^>]+aria-label="Search"/s');
});

test('procedure and echo forms defer blocking scripts and wait for enhancement before revealing', function () {
    $urls = [
        startStudyUrl($this->nurse, 'angiography'),
        startStudyUrl($this->nurse, 'angioplasty'),
        startStudyUrl($this->nurse, 'discharge'),
        startStudyUrl($this->nurse, 'echo'),
    ];

    foreach ($urls as $url) {
        $html = $this->actingAs($this->nurse)->get($url)->assertOk()->getContent();
        expect($html)
            ->toContain('<link rel="preload" href="/echo-form/choice-inputs.js" as="script">')
            ->toContain('<link rel="preload" href="/echo-form/form-layout.js" as="script">')
            ->toContain('<script src="/echo-form/persianDatepicker/js/jquery-1.10.1.min.js" defer></script>')
            ->toContain('<script src="/echo-form/persianDatepicker/js/persianDatepicker.min.js" defer></script>')
            ->toContain('id="echo-app" class="is-initializing"')
            ->toContain('echo:choice-inputs-ready')
            ->toContain('echo:form-layout-ready')
            ->toContain('requestAnimationFrame(reveal)')
            ->toContain('setTimeout(reveal, 1500)');
    }
});

test('the angiography grafts section arranges all X on Y buttons in the first row with panels underneath', function () {
    $html = $this->actingAs($this->nurse)->get(startStudyUrl($this->nurse, 'angiography'))->assertOk()->getContent();

    $barPos = strpos($html, '<div class="collapse-bar">');
    expect($barPos)->not->toBeFalse();
    $panelPos = strpos($html, '<div class="collapse-panel"', $barPos);
    $bar = substr($html, $barPos, $panelPos - $barPos);

    foreach (['SVG on OM', 'SVG on D', 'SVG on PD', 'SVG on LAD', 'SVG on Ramus', 'LIMA on LAD'] as $graft) {
        expect($bar)->toContain("<span>{$graft}</span>");
    }
});

test('the angioplasty form puts technical details in one row, procedure medications as checkboxes, adjunctive fields before bifurcation, and split stent size inputs', function () {
    $html = $this->actingAs($this->nurse)->get(startStudyUrl($this->nurse, 'angioplasty'))->assertOk()->getContent();

    expect($html)->toContain('data-max-cols="6" data-min-width="140"');

    foreach (['aspirin', 'heparin', 'IV_TNG', 'clopidogrel', 'prasugrel', 'ticagrelor'] as $med) {
        expect($html)->toMatch('/<input type="checkbox" name="'.$med.'" value="1"/');
    }

    foreach ([1, 2] as $n) {
        $postPos = strpos($html, "name=\"t{$n}_post_BalloonName\"");
        $aspPos = strpos($html, "name=\"t{$n}_aspiration_thrombectomy\"");
        $balPos = strpos($html, "name=\"t{$n}_balloon_angioplasty\"");
        $bifPos = strpos($html, '<span>Bifurcating lesion <span class="disclosure-count"', $postPos);
        expect($aspPos)->toBeGreaterThan($postPos)
            ->and($balPos)->toBeGreaterThan($aspPos)
            ->and($bifPos)->toBeGreaterThan($balPos);
    }

    expect($html)->toContain('class="dimensions-field"')
        ->toContain('name="t1_stentSize"')
        ->toContain('&times;');

    [$payload] = procedurePayload('angioplasty');
    $this->actingAs($this->nurse)->post('/dashboard/procedures/angioplasty', [...$payload, 't1_stentSize' => '3.0×18'])->assertSessionHasNoErrors()->assertRedirect();
    $study = AngioplastyStudy::withoutGlobalScope(HospitalScope::class)->sole();
    expect($study->t1_stentSize)->toBe('3.0×18');
});

test('the discharge Tx section shows always-visible text fields per procedure without reveal toggles', function () {
    $html = $this->actingAs($this->nurse)->get(startStudyUrl($this->nurse, 'discharge'))->assertOk()->getContent();

    $txStart = strpos($html, '<div class="form-section-header">In-hospital Procedures &amp; Treatment</div>');
    $txEnd = strpos($html, '<div class="form-section-header">In-hospital Complications</div>', $txStart);
    $tx = substr($html, $txStart, $txEnd - $txStart);

    expect($tx)->not->toContain('cx-group-dropdown')
        ->not->toContain('x-show="v[');

    foreach (['medication_treatment', 'angiography_coroners', 'angioplasty_coroners', 'heart_katetrism', 'heart_device', 'ablationArythmie'] as $toggle) {
        expect($tx)->not->toContain("name=\"{$toggle}\"");
    }

    foreach ([
        'medication_treatmentFor',
        'angiography_coronersFor',
        'angioplasty_coronersFor',
        'heart_katetrismFor',
        'heart_deviceFor',
        'ablationArythmieFor',
        'other_treatmentPrpcedure',
    ] as $field) {
        expect($tx)->toContain("name=\"{$field}\"");
    }

    [$payload] = procedurePayload('discharge');
    $this->actingAs($this->nurse)->post('/dashboard/procedures/discharge', [
        ...$payload,
        'angiography_coronersFor' => 'Normal coronary arteries',
        'medication_treatmentFor' => 'ASA, Atorvastatin',
    ])->assertSessionHasNoErrors()->assertRedirect();

    $study = DischargeStudy::withoutGlobalScope(HospitalScope::class)->latest('id')->firstOrFail();
    expect($study->angiography_coronersFor)->toBe('Normal coronary arteries')
        ->and($study->medication_treatmentFor)->toBe('ASA, Atorvastatin');

    $this->actingAs($this->nurse)->get("/dashboard/procedures/discharge/{$study->id}")
        ->assertOk()
        ->assertSee('Normal coronary arteries')
        ->assertSee('ASA, Atorvastatin');
});

test('the discharge Meds drug directions follow the system language', function () {
    $enHtml = $this->actingAs($this->nurse)->get(startStudyUrl($this->nurse, 'discharge'))->assertOk()->getContent();
    expect($enHtml)->toContain('Once daily')->toContain('Oral');

    $faHtml = $this->actingAs($this->nurse)->withCookie('locale', 'fa')->get(startStudyUrl($this->nurse, 'discharge'))->assertOk()->getContent();
    expect($faHtml)->toContain('روزی یک بار')->toContain('خوراکی');
});

test('the angioplasty form shows other interventions next to Result Of PCI, saves it, reloads it, and reports it without duplicating it in the appendix', function () {
    $html = $this->actingAs($this->nurse)->get(startStudyUrl($this->nurse, 'angioplasty'))->assertOk()->getContent();

    foreach ([1, 2, 3] as $n) {
        $resultPos = strpos($html, "name=\"t{$n}_Result_Of_PCI_1\"");
        $otherIntPos = strpos($html, "name=\"t{$n}_other_interventions\"");
        $otherResPos = strpos($html, "name=\"t{$n}_other_Result_Of_PCI_1\"");

        expect($resultPos)->not->toBeFalse()
            ->and($otherIntPos)->toBeGreaterThan($resultPos)
            ->and($otherResPos)->toBeGreaterThan($otherIntPos);

        $fieldStart = strrpos(substr($html, 0, $otherIntPos), '<div class="field');
        $fieldEnd = strpos($html, '</div>', $otherIntPos);
        $fieldHtml = substr($html, $fieldStart, $fieldEnd - $fieldStart);
        expect($fieldHtml)->toContain("<label for=\"f-t{$n}_other_interventions\">other interventions</label>")
            ->and($fieldHtml)->not->toContain('x-show=');
    }

    [$payload] = procedurePayload('angioplasty');
    $this->actingAs($this->nurse)->post('/dashboard/procedures/angioplasty', [
        ...$payload,
        't1_territory_of_intervention' => '2',
        't1_Result_Of_PCI_1' => '1',
        't1_other_interventions' => 'IVUS pullback',
        't2_territory_of_intervention' => '3',
        't2_Result_Of_PCI_1' => '2',
        't2_other_interventions' => 'FFR check',
        't3_territory_of_intervention' => '4',
        't3_Result_Of_PCI_1' => '99',
        't3_other_Result_Of_PCI_1' => 'Balloon only',
        't3_other_interventions' => 'Rotablation done',
    ])->assertSessionHasNoErrors()->assertRedirect();

    $study = AngioplastyStudy::withoutGlobalScope(HospitalScope::class)->latest('id')->firstOrFail();
    expect($study->t1_other_interventions)->toBe('IVUS pullback')
        ->and($study->t2_other_interventions)->toBe('FFR check')
        ->and($study->t3_other_interventions)->toBe('Rotablation done');

    $this->actingAs($this->nurse)->get("/dashboard/procedures/angioplasty/{$study->id}/edit")
        ->assertOk()
        ->assertSee('value="IVUS pullback"', false)
        ->assertSee('value="FFR check"', false)
        ->assertSee('value="Rotablation done"', false);

    $reportHtml = $this->actingAs($this->nurse)->get("/dashboard/procedures/angioplasty/{$study->id}")
        ->assertOk()
        ->assertSee('successful PCI; other interventions: IVUS pullback')
        ->assertSee('Unsuccessful PCI; other interventions: FFR check')
        ->assertSee('Balloon only; other interventions: Rotablation done')
        ->getContent();

    expect(substr_count($reportHtml, 'IVUS pullback'))->toBe(1)
        ->and(substr_count($reportHtml, 'FFR check'))->toBe(1)
        ->and(substr_count($reportHtml, 'Rotablation done'))->toBe(1);
});

test('the angioplasty form offers provisional as a bifurcation technique on t1 and t2', function () {
    $html = $this->actingAs($this->nurse)->get(startStudyUrl($this->nurse, 'angioplasty'))->assertOk()->getContent();

    foreach ([1, 2] as $n) {
        $start = strpos($html, "name=\"t{$n}_nameTechnique\"");
        $select = preg_replace('/\s+>/', '>', substr($html, $start, strpos($html, '</select>', $start) - $start));
        expect($select)
            ->toContain('<option value="1">Minicrush</option>')
            ->toContain('<option value="2">DKC</option>')
            ->toContain('<option value="3">culotte</option>')
            ->toContain('<option value="4">SKS</option>')
            ->toContain('<option value="5">V-Stenting</option>')
            ->toContain('<option value="6">T-Stenting</option>')
            ->toContain('<option value="7">provisional</option>')
            ->toContain('<option value="99">others</option>');
    }

    [$payload] = procedurePayload('angioplasty');
    $this->actingAs($this->nurse)->post('/dashboard/procedures/angioplasty', [
        ...$payload,
        't1_territory_of_intervention' => '2',
        't1_BifurcationStenting' => '1',
        't1_nameTechnique' => '7',
        't2_territory_of_intervention' => '3',
        't2_BifurcationStenting' => '1',
        't2_nameTechnique' => '7',
    ])->assertSessionHasNoErrors()->assertRedirect();

    $study = AngioplastyStudy::withoutGlobalScope(HospitalScope::class)->latest('id')->firstOrFail();
    expect($study->t1_nameTechnique)->toBe('7')
        ->and($study->t2_nameTechnique)->toBe('7');

    $editHtml = $this->actingAs($this->nurse)->get("/dashboard/procedures/angioplasty/{$study->id}/edit")->assertOk()->getContent();
    expect(substr_count($editHtml, '<option value="7" selected>provisional</option>'))->toBe(2);

    $reportHtml = $this->actingAs($this->nurse)->get("/dashboard/procedures/angioplasty/{$study->id}")->assertOk()->getContent();
    expect(substr_count($reportHtml, 'provisional technique'))->toBe(2);
});
