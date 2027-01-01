<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;

/**
 * One peripheral angiography / intervention study. Fields are listed in config/procedures/peripheral.php.
 */
class PeripheralStudy extends ProcedureStudy
{
    public const PROCEDURE = 'peripheral';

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
