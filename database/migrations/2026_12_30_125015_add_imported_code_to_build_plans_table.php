<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('build_plans', function (Blueprint $table) {
            // The Path of Building code the build was made from, as it was imported: what
            // an import drops can only be filled in later from it. Null on a build made
            // here and on every one saved before.
            $table->text('imported_code')->nullable();
            $table->timestamp('imported_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('build_plans', function (Blueprint $table) {
            $table->dropColumn(['imported_code', 'imported_at']);
        });
    }
};
