<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One discharge summary (heart's main registry form). Fields are listed in config/procedures/discharge.php.
 */
class DischargeStudy extends ProcedureStudy
{
    public const PROCEDURE = 'discharge';

    /**
     * Signed in order intern (کارورز), resident (دستیار), then the attending physician (پزشک معالج),
     * whose signature finalizes the summary. See the 2026_10_15_120000 migration.
     */
    public const SIGNOFFS = ['intern' => 'Intern', 'resident' => 'Resident'];

    protected function casts(): array
    {
        return [...parent::casts(), 'intern_signed_at' => 'datetime', 'resident_signed_at' => 'datetime'];
    }

    /**
     * Auto unless set. Studies saved before history_mode existed (and heart's) wrote their history
     * by hand when there is one, so the form opens them in manual mode and saving keeps the text.
     *
     * @return Attribute<string, string|null>
     */
    protected function historyMode(): Attribute
    {
        return Attribute::get(fn (?string $value, array $attributes) => $value
            ?? (filled($attributes['non_specific_explanation'] ?? null) ? 'manual' : 'auto'));
    }

    /**
     * Derives the unified ischemic finding from legacy columns when ecg_ischemic_finding is empty
     * and the legacy record maps cleanly to one option.
     *
     * @return Attribute<string|null, string|null>
     */
    protected function ecgIschemicFinding(): Attribute
    {
        return Attribute::get(function (?string $value, array $attributes): ?string {
            if (filled($value)) {
                return $value;
            }

            $nssttc = (string) ($attributes['ecg_nssttc'] ?? '') === '1';
            $ami = (string) ($attributes['ecg_ami'] ?? '') === '1';
            $omi = (string) ($attributes['ecg_omi'] ?? '') === '1';
            $mi = (string) ($attributes['ecg_mi'] ?? '');

            $count = ($nssttc ? 1 : 0) + ($ami ? 1 : 0) + ($omi ? 1 : 0);
            if ($count !== 1) {
                return null;
            }

            if ($nssttc) {
                return 'nssttc';
            }
            if ($omi) {
                return 'omi';
            }

            return match ($mi) {
                '1' => 'stemi',
                '2' => 'nstemi',
                default => null,
            };
        });
    }

    /**
     * Whether this record holds legacy ischemic findings that do not map to a single
     * ecg_ischemic_finding option (e.g. multiple flags or MI type = LBBB).
     */
    public function hasUnmappedLegacyIschemic(): bool
    {
        $attributes = $this->getAttributes();
        if (filled($attributes['ecg_ischemic_finding'] ?? null)) {
            return false;
        }

        $nssttc = (string) ($attributes['ecg_nssttc'] ?? '') === '1';
        $ami = (string) ($attributes['ecg_ami'] ?? '') === '1';
        $omi = (string) ($attributes['ecg_omi'] ?? '') === '1';
        $mi = (string) ($attributes['ecg_mi'] ?? '');

        $count = ($nssttc ? 1 : 0) + ($ami ? 1 : 0) + ($omi ? 1 : 0);

        return $count > 1 || ($ami && ! in_array($mi, ['1', '2'], true));
    }

    /**
     * Maps the single ischemic finding control back onto the legacy ECG columns while keeping
     * unmapped legacy records intact when left untouched.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public static function ischemicLegacyAttributes(array $attributes, ?ProcedureStudy $existing = null): array
    {
        $normal = (string) ($attributes['ecg_normal'] ?? '');
        $finding = $attributes['ecg_ischemic_finding'] ?? null;

        if ($finding === null && $normal === '1' && $existing instanceof self && $existing->hasUnmappedLegacyIschemic()) {
            return [];
        }

        if ($normal !== '1' || $finding === null || $finding === '') {
            return [
                'ecg_ischemic' => $normal === '1' ? '0' : null,
                'ecg_nssttc' => null,
                'ecg_ami' => null,
                'ecg_mi' => null,
                'ecg_omi' => null,
            ];
        }

        return match ((string) $finding) {
            'nssttc' => ['ecg_ischemic' => '1', 'ecg_nssttc' => '1', 'ecg_ami' => null, 'ecg_mi' => null, 'ecg_omi' => null],
            'stemi' => ['ecg_ischemic' => '1', 'ecg_nssttc' => null, 'ecg_ami' => '1', 'ecg_mi' => '1', 'ecg_omi' => null],
            'nstemi' => ['ecg_ischemic' => '1', 'ecg_nssttc' => null, 'ecg_ami' => '1', 'ecg_mi' => '2', 'ecg_omi' => null],
            'omi' => ['ecg_ischemic' => '1', 'ecg_nssttc' => null, 'ecg_ami' => null, 'ecg_mi' => null, 'ecg_omi' => '1'],
            default => [],
        };
    }

    /**
     * Discharge medications (heart's drugDischarge_ep prescription widget), newest first.
     *
     * @return HasMany<Prescription, $this>
     */
    public function prescriptions(): HasMany
    {
        return $this->hasMany(Prescription::class)->latest('id');
    }
}
