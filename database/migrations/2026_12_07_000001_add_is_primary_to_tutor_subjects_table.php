<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tutor_subjects', function (Blueprint $table) {
            if (!Schema::hasColumn('tutor_subjects', 'is_primary')) {
                $table->boolean('is_primary')->default(false)->after('education_level');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tutor_subjects', function (Blueprint $table) {
            if (Schema::hasColumn('tutor_subjects', 'is_primary')) {
                $table->dropColumn('is_primary');
            }
        });
    }
};
