<?php

use App\Enums\Role;
use App\Models\Admission;
use App\Models\DischargeStudy;
use App\Models\EchoStudy;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\User;
use App\Support\NationalId;
use App\Support\Procedures;

beforeEach(function () {
    $this->hospital = Hospital::factory()->create();
    $this->nurse = User::factory()->for($this->hospital)->role(Role::Nurse)->create();
    $this->patient = Patient::factory()->for($this->hospital)->create([
        'national_id' => '0012345679', 'first_name' => 'Sara', 'last_name' => 'Ahmadi', 'dob' => '1365/03/02', 'gender' => 'Female',
    ]);
});

test('the national ID check digit is verified like heart did', function () {
    expect(NationalId::isValid('0012345679'))->toBeTrue()
        ->and(NationalId::isValid('۰۰۱۲۳۴۵۶۷۹'))->toBeTrue()
        ->and(NationalId::isValid('0012345678'))->toBeFalse()
        ->and(NationalId::isValid('1111111111'))->toBeFalse()
        ->and(NationalId::isValid('12345'))->toBeFalse();
});

test('a registered national ID returns the patient\'s details and admissions', function () {
    $admission = Admission::factory()->for($this->patient)->create(['ward' => 'CCU', 'admitted_on' => '1405/07/01']);

    $this->actingAs($this->nurse)->getJson('/dashboard/patients/lookup?nationalID=۰۰۱۲۳۴۵۶۷۹')
        ->assertOk()
        ->assertJsonPath('valid', true)
        ->assertJsonPath('patient.first_name', 'Sara')
        ->assertJsonPath('patient.last_name', 'Ahmadi')
        ->assertJsonPath('patient.dob', '1365/03/02')
        ->assertJsonPath('patient.gender', 'Female')
        ->assertJsonPath('patient.admissions.0.id', $admission->id);
});

test('an unknown national ID says whether it is a valid one', function () {
    $this->actingAs($this->nurse)->getJson('/dashboard/patients/lookup?nationalID=0012345678')
        ->assertOk()->assertJson(['valid' => false, 'patient' => null]);
});

test('another hospital\'s patients are never looked up', function () {
    $outsider = User::factory()->for(Hospital::factory())->role(Role::Nurse)->create();

    $this->actingAs($outsider)->getJson('/dashboard/patients/lookup?nationalID=0012345679')
        ->assertOk()->assertJson(['patient' => null]);
});

test('the lookup needs patient access', function () {
    $platformAdmin = User::factory()->role(Role::PlatformAdmin)->create();

    $this->actingAs($platformAdmin)->getJson('/dashboard/patients/lookup?nationalID=0012345679')->assertForbidden();
});

test('the patient lookup lives on the dashboard patient step, not the study forms', function () {
    $response = $this->actingAs($this->nurse)->get('/dashboard')->assertOk();
    foreach (['first_name', 'last_name', 'nationalID', 'dob', 'phone_number', 'gender', 'study_date', 'admission_number'] as $field) {
        $response->assertSee('name="'.$field.'"', false);
    }
    $response->assertSee('window.patientLookup =', false)->assertSee('id="patient-admissions"', false);
    foreach (['echo', ...array_keys(Procedures::MODELS)] as $form) {
        $this->get(startStudyUrl($this->nurse, $form))->assertOk()
            ->assertDontSee('window.patientLookup =', false)->assertDontSee('role="tablist"', false)
            ->assertSee('Save Locally')->assertSee('Live Preview');
    }
});

test('echo studies can be linked to one of the patient\'s admissions', function () {
    $admission = Admission::factory()->for($this->patient)->create();
    $other = Admission::factory()->for(Patient::factory()->for($this->hospital))->create();
    $payload = ['first_name' => 'Sara', 'last_name' => 'Ahmadi', 'nationalID' => '0012345679', 'echo_date' => '1405/07/09'];

    $this->actingAs($this->nurse)->postJson('/dashboard/studies', [...$payload, 'admission_id' => $other->id])
        ->assertUnprocessable()->assertJsonValidationErrors('admission_id');

    $this->actingAs($this->nurse)->postJson('/dashboard/studies', [...$payload, 'admission_id' => $admission->id])->assertCreated();

    $study = EchoStudy::sole();
    expect($study->admission_id)->toBe($admission->id)
        ->and($study->toFormArray()['admission_id'])->toBe((string) $admission->id);
});

test('the lookup payload includes admission details and bomi from the latest discharge study, gated by admission.view', function () {
    $this->patient->update(['home_phone' => '0351112233', 'emergency_phone' => '09131112233']);
    $admission = Admission::factory()->for($this->patient)->create([
        'his_id' => 'ADM-5201',
        'admitted_on' => '1405/07/01',
        'admitted_at' => '09:30',
        'physician' => 'Dr. Karimi',
    ]);
    DischargeStudy::forceCreate([
        'hospital_id' => $this->hospital->id,
        'patient_id' => $this->patient->id,
        'admission_id' => $admission->id,
        'bomi' => '1',
    ]);

    $this->actingAs($this->nurse)->getJson('/dashboard/patients/lookup?nationalID=0012345679')
        ->assertOk()
        ->assertJsonPath('patient.home_phone', '0351112233')
        ->assertJsonPath('patient.emergency_phone', '09131112233')
        ->assertJsonPath('patient.admissions.0.number', 'ADM-5201')
        ->assertJsonPath('patient.admissions.0.admitted_on', '1405/07/01')
        ->assertJsonPath('patient.admissions.0.admitted_at', '09:30')
        ->assertJsonPath('patient.admissions.0.physician', 'Dr. Karimi')
        ->assertJsonPath('patient.admissions.0.bomi', 'Local');

    $this->nurse->revokePermissionTo('admission.view');
    $this->actingAs($this->nurse)->getJson('/dashboard/patients/lookup?nationalID=0012345679')
        ->assertOk()
        ->assertJsonPath('patient.home_phone', null)
        ->assertJsonPath('patient.emergency_phone', null)
        ->assertJsonPath('patient.admissions', []);
});

test('the lookup payload returns null bomi when an admission has no discharge bomi recorded', function () {
    Admission::factory()->for($this->patient)->create([
        'his_id' => 'ADM-5202',
        'admitted_on' => '1405/07/02',
    ]);

    $this->actingAs($this->nurse)->getJson('/dashboard/patients/lookup?nationalID=0012345679')
        ->assertOk()
        ->assertJsonPath('patient.admissions.0.number', 'ADM-5202')
        ->assertJsonPath('patient.admissions.0.bomi', null);
});

test('New Study renders the hidden admission details bar and all 9 forms in a 3x3 grid', function () {
    $html = $this->actingAs($this->nurse)->get('/dashboard')->assertOk()->getContent();

    expect($html)
        ->toContain('id="admission-info-bar"')
        ->toContain('lg:grid-cols-3');

    $order = ['echo', 'angiography', 'angioplasty', 'rhc', 'peripheral', 'intervention', 'discharge', 'followup', 'eps'];
    $lastPos = -1;
    foreach ($order as $key) {
        $pos = strpos($html, 'name="study" value="'.$key.'"');
        expect($pos)->toBeInt()->toBeGreaterThan($lastPos);
        $lastPos = $pos;
    }
});
