<?php

use App\Support\Procedures;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Procedures::createTable('eps');
    }

    public function down(): void
    {
        Schema::dropIfExists('eps_studies');
    }
};
