<?php

namespace App\Models;

use App\Enums\HospitalStatus;
use Database\Factories\HospitalFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property HospitalStatus $status
 * @property array<string, mixed>|null $settings
 * @property Carbon|null $approved_at
 */
#[Fillable(['name', 'slug', 'city', 'address', 'phone', 'logo_path', 'status', 'plan', 'settings', 'approved_at'])]
class Hospital extends Model
{
    /** @use HasFactory<HospitalFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => HospitalStatus::class,
            'settings' => 'array',
            'approved_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function isActive(): bool
    {
        return $this->status === HospitalStatus::Active;
    }

    public function logoUrl(): ?string
    {
        if (! is_string($this->logo_path) || $this->logo_path === '') {
            return null;
        }

        return route('hospitals.logo', [
            'hospital' => $this,
            'slot' => 'primary',
            'v' => substr(md5($this->logo_path), 0, 8),
        ]);
    }

    public function secondaryLogoUrl(): ?string
    {
        $path = $this->settings['secondary_logo_path'] ?? null;
        if (! is_string($path) || $path === '') {
            return null;
        }

        return route('hospitals.logo', [
            'hospital' => $this,
            'slot' => 'secondary',
            'v' => substr(md5($path), 0, 8),
        ]);
    }
}
