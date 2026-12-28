<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLUMNS = [
        'ecg_ivcd',
        'ecg_ischemic_finding',
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $column) {
            // Fresh databases already include these fields through Procedures::createTable().
            if (! Schema::hasColumn('discharge_studies', $column)) {
                Schema::table('discharge_studies', function (Blueprint $table) use ($column) {
                    $table->text($column)->nullable();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $column) {
            if (Schema::hasColumn('discharge_studies', $column)) {
                Schema::table('discharge_studies', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
