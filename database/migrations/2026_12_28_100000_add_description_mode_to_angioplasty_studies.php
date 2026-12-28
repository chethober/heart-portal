<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLUMNS = [
        't1_description_mode',
        't1_description_manual',
        't2_description_mode',
        't2_description_manual',
        't3_description_mode',
        't3_description_manual',
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $column) {
            // Fresh databases already include these fields through Procedures::createTable().
            if (! Schema::hasColumn('angioplasty_studies', $column)) {
                Schema::table('angioplasty_studies', function (Blueprint $table) use ($column) {
                    $table->text($column)->nullable();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $column) {
            if (Schema::hasColumn('angioplasty_studies', $column)) {
                Schema::table('angioplasty_studies', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
