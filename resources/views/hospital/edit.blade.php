<x-dashboard-layout :title="__('Hospital profile')">
    <div class="space-y-6">
        <div>
            <h2 class="text-lg font-semibold text-gray-900">{{ __('Hospital profile') }}</h2>
            <p class="mt-1 text-sm text-gray-600">{{ __('Update your hospital\'s details and report logos.') }}</p>
        </div>

        <form method="POST" action="{{ route('hospital.update') }}" enctype="multipart/form-data" class="max-w-2xl space-y-6">
            @csrf
            @method('PATCH')

            <div>
                <x-input-label for="hospital-name" :value="__('Hospital name')" />
                <x-text-input id="hospital-name" name="name" type="text" class="mt-1 block w-full" :value="old('name', $hospital->name)" maxlength="255" required />
                <x-input-error :messages="$errors->get('name')" class="mt-2" />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <x-input-label for="hospital-city" :value="__('City')" />
                    <x-text-input id="hospital-city" name="city" type="text" class="mt-1 block w-full" :value="old('city', $hospital->city)" maxlength="255" />
                    <x-input-error :messages="$errors->get('city')" class="mt-2" />
                </div>

                <div>
                    <x-input-label for="hospital-phone" :value="__('Phone')" />
                    <x-text-input id="hospital-phone" name="phone" type="text" class="mt-1 block w-full" :value="old('phone', $hospital->phone)" maxlength="32" dir="ltr" />
                    <x-input-error :messages="$errors->get('phone')" class="mt-2" />
                </div>
            </div>

            <div>
                <x-input-label for="hospital-address" :value="__('Address')" />
                <x-text-input id="hospital-address" name="address" type="text" class="mt-1 block w-full" :value="old('address', $hospital->address)" maxlength="255" />
                <x-input-error :messages="$errors->get('address')" class="mt-2" />
            </div>

            <div class="border-t border-gray-200 pt-6 space-y-3">
                <x-input-label for="hospital-logo" :value="__('Hospital logo')" />
                @if ($logoUrl = $hospital->logoUrl())
                    <div class="flex flex-wrap items-center gap-4">
                        <img src="{{ $logoUrl }}" alt="{{ $hospital->name }}" class="h-16 max-w-[160px] rounded border border-gray-200 bg-white p-1 object-contain">
                        <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                            <input type="checkbox" name="remove_logo" value="1" class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500">
                            <span>{{ __('Remove logo') }}</span>
                        </label>
                    </div>
                @endif
                <input id="hospital-logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp" class="block w-full text-sm text-gray-700 file:me-4 file:rounded-md file:border-0 file:bg-gray-100 file:px-4 file:py-2 file:text-xs file:font-semibold file:uppercase file:tracking-widest file:text-gray-700 hover:file:bg-gray-200">
                <p class="text-xs text-gray-500">{{ __('PNG, JPG or WebP, up to 2 MB. Shown on reports and in the header.') }}</p>
                <x-input-error :messages="$errors->get('logo')" class="mt-2" />
            </div>

            <div class="border-t border-gray-200 pt-6 space-y-3">
                <x-input-label for="hospital-secondary-logo" :value="__('Secondary logo')" />
                @if ($secondaryLogoUrl = $hospital->secondaryLogoUrl())
                    <div class="flex flex-wrap items-center gap-4">
                        <img src="{{ $secondaryLogoUrl }}" alt="" class="h-16 max-w-[160px] rounded border border-gray-200 bg-white p-1 object-contain">
                        <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                            <input type="checkbox" name="remove_secondary_logo" value="1" class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500">
                            <span>{{ __('Remove secondary logo') }}</span>
                        </label>
                    </div>
                @endif
                <input id="hospital-secondary-logo" name="secondary_logo" type="file" accept="image/png,image/jpeg,image/webp" class="block w-full text-sm text-gray-700 file:me-4 file:rounded-md file:border-0 file:bg-gray-100 file:px-4 file:py-2 file:text-xs file:font-semibold file:uppercase file:tracking-widest file:text-gray-700 hover:file:bg-gray-200">
                <p class="text-xs text-gray-500">{{ __('Optional logo shown on the opposite side of report headers.') }}</p>
                <x-input-error :messages="$errors->get('secondary_logo')" class="mt-2" />
            </div>

            <div class="pt-2">
                <x-primary-button>{{ __('Save') }}</x-primary-button>
            </div>
        </form>
    </div>
</x-dashboard-layout>
