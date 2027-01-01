<?php

namespace App\Models;

/**
 * One cardiac structural intervention. Fields are listed in config/procedures/intervention.php.
 */
class InterventionStudy extends ProcedureStudy
{
    public const PROCEDURE = 'intervention';
}
