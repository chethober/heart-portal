{{--
    Step 1 of a new study: the patient, the study date and the admission, entered once for any
    study form. Each button opens that study form (step 2) for the patient in a taskbar tab.
--}}
@php
    $studies = [
        ...(auth()->user()->can('echo.create') ? ['echo' => __('Echocardiography')] : []),
        ...collect(\App\Support\Forms::procedures(auth()->user(), 'create'))->mapWithKeys(fn (string $key) => [$key => __(\App\Support\Procedures::label($key))])->all(),
    ];
    $values = [...$initial, ...old()];
@endphp
<x-dashboard-layout :title="__('New Study')">
    <link rel="stylesheet" href="/echo-form/persianDatepicker/css/persianDatepicker-default.css">
    <script src="/echo-form/persianDatepicker/js/jquery-1.10.1.min.js"></script>
    <script src="/echo-form/persianDatepicker/js/persianDatepicker.min.js"></script>
    @include('studies.partials.form-styles')

    <div id="echo-app">
        @include('clinical.partials.patient-taskbar')
        <form id="patientForm" method="POST" action="{{ route('studies.start') }}" autocomplete="off">
            @csrf
            @if ($replaces)
                <input type="hidden" name="replaces" value="{{ $replaces }}">
            @endif
            <h2 class="mb-4 text-lg font-semibold">{{ __('Patient details') }}</h2>
            @if ($errors->any())
                <div class="mb-4 rounded-md bg-red-50 p-4 text-sm text-red-800" role="alert">
                    <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </div>
            @endif
            <div class="row">
                @include('clinical.partials.patient-fields', ['values' => $values])
            </div>

            <div id="admission-info-bar" class="mt-4 rounded-lg border border-gray-200 bg-gray-50 px-4 py-3 text-sm" hidden>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-flow-col lg:auto-cols-fr">
                    <div id="admission-info-bomi-wrap" hidden>
                        <div class="text-xs font-medium text-gray-500">{{ __('Local / Non-local') }}</div>
                        <div id="admission-info-bomi" class="mt-0.5 font-medium text-gray-900">—</div>
                    </div>
                    <div>
                        <div class="text-xs font-medium text-gray-500">{{ __('Attending physician') }}</div>
                        <div id="admission-info-physician" class="mt-0.5 font-medium text-gray-900">—</div>
                    </div>
                    <div>
                        <div class="text-xs font-medium text-gray-500">{{ __('Other phone numbers') }}</div>
                        <div id="admission-info-phones" class="mt-0.5 font-medium text-gray-900">—</div>
                    </div>
                    <div>
                        <div class="text-xs font-medium text-gray-500">{{ __('Admission date') }}</div>
                        <div id="admission-info-date" class="mt-0.5 font-medium text-gray-900">—</div>
                    </div>
                </div>
            </div>

            <div class="mt-6 border-t border-gray-200 pt-5">
                <h2 class="mb-3 text-lg font-semibold">{{ __('Start study') }}</h2>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($studies as $key => $label)
                        <button type="submit" name="study" value="{{ $key }}" class="ef-btn ef-btn-secondary flex min-h-[4.25rem] items-center justify-between rounded-lg px-4 py-3 text-start shadow-sm">
                            <span class="font-medium">{{ $label }}</span>
                            <span aria-hidden="true">&rarr;</span>
                        </button>
                    @endforeach
                </div>
            </div>
        </form>
    </div>

    @include('clinical.partials.patient-lookup')
    <script>
        if (window.jQuery?.fn.persianDatepicker) {
            ['dob', 'study_date'].forEach((name) => jQuery('#' + name).persianDatepicker({ formatDate: 'YYYY/0M/0D' }));
        }
    </script>
</x-dashboard-layout>
