<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;

/**
 * One coronary angioplasty (PCI). Fields are listed in config/procedures/angioplasty.php.
 */
class AngioplastyStudy extends ProcedureStudy
{
    public const PROCEDURE = 'angioplasty';

    /**
     * Auto unless set, so new studies and legacy records (with null) open in Auto mode.
     *
     * @return Attribute<string, string|null>
     */
    protected function t1DescriptionMode(): Attribute
    {
        return Attribute::get(fn (?string $value) => $value ?? 'auto');
    }

    /**
     * @return Attribute<string, string|null>
     */
    protected function t2DescriptionMode(): Attribute
    {
        return Attribute::get(fn (?string $value) => $value ?? 'auto');
    }

    /**
     * @return Attribute<string, string|null>
     */
    protected function t3DescriptionMode(): Attribute
    {
        return Attribute::get(fn (?string $value) => $value ?? 'auto');
    }
}
