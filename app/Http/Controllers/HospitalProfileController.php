<?php

namespace App\Http\Controllers;

use App\Models\Hospital;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Lets a hospital admin edit their own hospital's profile and report logos,
 * and serves stored logos safely across all environments.
 */
class HospitalProfileController extends Controller
{
    public function edit(Request $request): View
    {
        $hospital = $request->user()->hospital;
        abort_unless($hospital !== null, 404);

        return view('hospital.edit', ['hospital' => $hospital]);
    }

    public function update(Request $request): RedirectResponse
    {
        $hospital = $request->user()->hospital;
        abort_unless($hospital !== null, 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'remove_logo' => ['nullable', 'boolean'],
            'secondary_logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'remove_secondary_logo' => ['nullable', 'boolean'],
        ]);

        $city = isset($validated['city']) ? trim($validated['city']) : '';
        $address = isset($validated['address']) ? trim($validated['address']) : '';
        $phone = isset($validated['phone']) ? trim($validated['phone']) : '';

        $hospital->fill([
            'name' => trim($validated['name']),
            'city' => $city !== '' ? $city : null,
            'address' => $address !== '' ? $address : null,
            'phone' => $phone !== '' ? $phone : null,
        ]);

        $filesToDelete = [];

        if ($request->hasFile('logo')) {
            $oldLogo = $hospital->logo_path;
            $newLogo = $request->file('logo')->store("hospital-logos/{$hospital->id}", 'public');
            $hospital->logo_path = $newLogo ?: null;
            if (is_string($oldLogo) && $oldLogo !== '' && $oldLogo !== $hospital->logo_path) {
                $filesToDelete[] = $oldLogo;
            }
        } elseif ($request->boolean('remove_logo')) {
            if (is_string($hospital->logo_path) && $hospital->logo_path !== '') {
                $filesToDelete[] = $hospital->logo_path;
            }
            $hospital->logo_path = null;
        }

        $settings = $hospital->settings ?? [];
        $oldSecondaryLogo = $settings['secondary_logo_path'] ?? null;
        $secondaryChanged = false;

        if ($request->hasFile('secondary_logo')) {
            $newSecondaryLogo = $request->file('secondary_logo')->store("hospital-logos/{$hospital->id}", 'public');
            if ($newSecondaryLogo) {
                $settings['secondary_logo_path'] = $newSecondaryLogo;
                $secondaryChanged = true;
                if (is_string($oldSecondaryLogo) && $oldSecondaryLogo !== '' && $oldSecondaryLogo !== $newSecondaryLogo) {
                    $filesToDelete[] = $oldSecondaryLogo;
                }
            }
        } elseif ($request->boolean('remove_secondary_logo') && is_string($oldSecondaryLogo) && $oldSecondaryLogo !== '') {
            $filesToDelete[] = $oldSecondaryLogo;
            unset($settings['secondary_logo_path']);
            $secondaryChanged = true;
        }

        if ($secondaryChanged) {
            $hospital->settings = $settings === [] ? null : $settings;
        }

        $changes = Audit::diff($hospital);
        $hospital->save();

        foreach ($filesToDelete as $oldPath) {
            Storage::disk('public')->delete($oldPath);
        }

        if ($changes) {
            Audit::record('hospital.updated', $hospital, $changes);
        }

        return redirect()->route('hospital.edit')->with('status', __('Hospital profile updated.'));
    }

    public function logo(Request $request, Hospital $hospital, string $slot): StreamedResponse
    {
        abort_unless(
            $request->user()->hospital_id === $hospital->id || $request->user()->isPlatformAdmin(),
            404,
        );

        $path = $slot === 'secondary'
            ? ($hospital->settings['secondary_logo_path'] ?? null)
            : $hospital->logo_path;

        abort_unless(is_string($path) && $path !== '' && Storage::disk('public')->exists($path), 404);

        return Storage::disk('public')->response($path, null, [
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
