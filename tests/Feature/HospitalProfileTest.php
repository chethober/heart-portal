<?php

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\EchoStudy;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\Scopes\HospitalScope;
use App\Models\User;
use App\Support\Procedures;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    $this->hospital = Hospital::factory()->create([
        'name' => 'Old Hospital',
        'city' => 'Yazd',
        'address' => '1 Old Street',
        'phone' => '0351111111',
    ]);
    $this->admin = User::factory()->for($this->hospital)->role(Role::HospitalAdmin)->create();
    $this->nurse = User::factory()->for($this->hospital)->role(Role::Nurse)->create();
    $this->doctor = User::factory()->for($this->hospital)->role(Role::Doctor)->create();
});

test('hospital admin can update profile details, upload, replace and remove logos with audit logging', function () {
    $this->actingAs($this->admin)->get('/dashboard/hospital')
        ->assertOk()
        ->assertSee('Old Hospital')
        ->assertSee(route('hospital.edit'), false);

    $logo1 = UploadedFile::fake()->image('logo1.png', 20, 20);
    $secondary1 = UploadedFile::fake()->image('secondary1.png', 20, 20);

    $this->actingAs($this->admin)->patch('/dashboard/hospital', [
        'name' => '  New Heart Center  ',
        'city' => '  Tehran  ',
        'address' => '  42 Main Blvd  ',
        'phone' => '  0215555555  ',
        'logo' => $logo1,
        'secondary_logo' => $secondary1,
    ])->assertRedirect(route('hospital.edit'))->assertSessionHasNoErrors();

    $hospital = $this->hospital->fresh();
    expect($hospital->name)->toBe('New Heart Center')
        ->and($hospital->city)->toBe('Tehran')
        ->and($hospital->address)->toBe('42 Main Blvd')
        ->and($hospital->phone)->toBe('0215555555')
        ->and($hospital->logo_path)->not->toBeNull()
        ->and($hospital->settings['secondary_logo_path'] ?? null)->not->toBeNull();

    $oldLogoPath = $hospital->logo_path;
    $oldSecondaryPath = $hospital->settings['secondary_logo_path'];
    Storage::disk('public')->assertExists($oldLogoPath);
    Storage::disk('public')->assertExists($oldSecondaryPath);

    $audit = AuditLog::where('action', 'hospital.updated')->sole();
    expect($audit->changes)->toHaveKeys(['name', 'city', 'address', 'phone', 'logo_path', 'settings']);

    $this->actingAs($this->admin)->get($hospital->logoUrl())
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    $this->actingAs($this->admin)->get($hospital->secondaryLogoUrl())
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    // Replacing the primary logo deletes the old file.
    $logo2 = UploadedFile::fake()->image('logo2.jpg', 20, 20);
    $this->actingAs($this->admin)->patch('/dashboard/hospital', [
        'name' => 'New Heart Center',
        'city' => 'Tehran',
        'address' => '42 Main Blvd',
        'phone' => '0215555555',
        'logo' => $logo2,
    ])->assertRedirect(route('hospital.edit'))->assertSessionHasNoErrors();

    $hospital = $this->hospital->fresh();
    expect($hospital->logo_path)->not->toBe($oldLogoPath);
    Storage::disk('public')->assertMissing($oldLogoPath);
    Storage::disk('public')->assertExists($hospital->logo_path);

    // Removing both logos clears paths and deletes files.
    $currentLogo = $hospital->logo_path;
    $this->actingAs($this->admin)->patch('/dashboard/hospital', [
        'name' => 'New Heart Center',
        'city' => '',
        'address' => '',
        'phone' => '',
        'remove_logo' => '1',
        'remove_secondary_logo' => '1',
    ])->assertRedirect(route('hospital.edit'))->assertSessionHasNoErrors();

    $hospital = $this->hospital->fresh();
    expect($hospital->logo_path)->toBeNull()
        ->and($hospital->settings)->toBeNull()
        ->and($hospital->city)->toBeNull()
        ->and($hospital->address)->toBeNull()
        ->and($hospital->phone)->toBeNull();
    Storage::disk('public')->assertMissing($currentLogo);
    Storage::disk('public')->assertMissing($oldSecondaryPath);
});

test('updated hospital name and logo reflect in navigation, echo report, procedure report, and prescription', function () {
    $this->actingAs($this->admin)->patch('/dashboard/hospital', [
        'name' => 'Premier Cardiac Hospital',
        'logo' => UploadedFile::fake()->image('logo.png', 20, 20),
        'secondary_logo' => UploadedFile::fake()->image('sec.png', 20, 20),
    ])->assertSessionHasNoErrors();

    $hospital = $this->hospital->fresh();
    $logoUrl = $hospital->logoUrl();
    $secondaryUrl = $hospital->secondaryLogoUrl();

    // Navigation shows updated name and logo.
    $this->actingAs($this->admin)->get('/dashboard/patients')
        ->assertOk()
        ->assertSee('Premier Cardiac Hospital')
        ->assertSee($logoUrl, false);

    // Echo report shows updated name and both logos.
    $patient = Patient::factory()->for($hospital)->create();
    $echo = EchoStudy::factory()->for($hospital)->for($patient)->create(['echo_date' => '1405/07/01']);
    $this->actingAs($this->nurse)->get("/dashboard/studies/{$echo->id}")
        ->assertOk()
        ->assertSee('Premier Cardiac Hospital')
        ->assertSee($logoUrl, false)
        ->assertSee($secondaryUrl, false);

    // Procedure report shows updated name and both logos.
    $this->actingAs($this->nurse)->post('/dashboard/procedures/angiography', [
        'nationalID' => $patient->national_id,
        'first_name' => $patient->first_name,
        'last_name' => $patient->last_name,
        'DateOf_Date_of_angiography' => '1405/07/01',
    ])->assertSessionHasNoErrors();
    $angio = Procedures::model('angiography')::withoutGlobalScope(HospitalScope::class)->latest('id')->firstOrFail();
    $this->actingAs($this->nurse)->get("/dashboard/procedures/angiography/{$angio->id}")
        ->assertOk()
        ->assertSee('Premier Cardiac Hospital')
        ->assertSee($logoUrl, false)
        ->assertSee($secondaryUrl, false);

    // Prescription shows updated name and primary logo.
    $rx = Prescription::forceCreate([
        'hospital_id' => $hospital->id,
        'patient_id' => $patient->id,
        'created_by' => $this->doctor->id,
        'prescribed_on' => '1405/07/01',
        'status' => 'draft',
    ]);
    $this->actingAs($this->doctor)->get(route('prescriptions.show', $rx))
        ->assertOk()
        ->assertSee('Premier Cardiac Hospital')
        ->assertSee($logoUrl, false);
});

test('only hospital admins can edit hospital profile and see the Hospital link', function () {
    $platformAdmin = User::factory()->role(Role::PlatformAdmin)->create();

    foreach ([$this->nurse, $this->doctor, $platformAdmin] as $user) {
        $this->actingAs($user)->get('/dashboard/hospital')->assertForbidden();
        $this->actingAs($user)->patch('/dashboard/hospital', ['name' => 'Nope'])->assertForbidden();
    }

    $this->actingAs($this->admin)->get('/dashboard/patients')->assertSee(route('hospital.edit'), false);
    $this->actingAs($this->nurse)->get('/dashboard/patients')->assertDontSee(route('hospital.edit'), false);
    $this->actingAs($this->doctor)->get('/dashboard/patients')->assertDontSee(route('hospital.edit'), false);
});

test('other hospitals cannot view logos or modify another hospital profile', function () {
    $this->actingAs($this->admin)->patch('/dashboard/hospital', [
        'name' => 'Original Name',
        'logo' => UploadedFile::fake()->image('logo.png', 20, 20),
    ])->assertSessionHasNoErrors();

    $hospital = $this->hospital->fresh();
    $otherHospital = Hospital::factory()->create(['name' => 'Other Hospital']);
    $outsider = User::factory()->for($otherHospital)->role(Role::HospitalAdmin)->create();

    $this->actingAs($outsider)->get($hospital->logoUrl())->assertNotFound();

    $this->actingAs($outsider)->patch('/dashboard/hospital', [
        'name' => 'Renamed Other',
        'hospital_id' => $hospital->id,
        'id' => $hospital->id,
    ])->assertSessionHasNoErrors();

    expect($hospital->fresh()->name)->toBe('Original Name')
        ->and($otherHospital->fresh()->name)->toBe('Renamed Other');
});

test('hospital profile rejects invalid name and non-allowed logo uploads', function () {
    $this->actingAs($this->admin)->patch('/dashboard/hospital', [
        'name' => '',
    ])->assertSessionHasErrors('name');

    $this->actingAs($this->admin)->patch('/dashboard/hospital', [
        'name' => 'Valid Hospital',
        'logo' => UploadedFile::fake()->create('evil.svg', 10, 'image/svg+xml'),
    ])->assertSessionHasErrors('logo');

    $this->actingAs($this->admin)->patch('/dashboard/hospital', [
        'name' => 'Valid Hospital',
        'logo' => UploadedFile::fake()->image('huge.png', 20, 20)->size(3000),
    ])->assertSessionHasErrors('logo');

    expect($this->hospital->fresh()->name)->toBe('Old Hospital')
        ->and($this->hospital->fresh()->logo_path)->toBeNull();
});
