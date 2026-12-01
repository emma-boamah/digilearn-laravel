<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tutor_subjects', function (Blueprint $table) {
            if (!Schema::hasColumn('tutor_subjects', 'education_level')) {
                $table->string('education_level')->nullable()->after('hourly_rate');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tutor_subjects', function (Blueprint $table) {
            if (Schema::hasColumn('tutor_subjects', 'education_level')) {
                $table->dropColumn('education_level');
            }
        });
    }
};
