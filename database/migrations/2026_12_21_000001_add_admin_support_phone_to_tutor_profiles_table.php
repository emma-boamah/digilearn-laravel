<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tutor_profiles', function (Blueprint $table) {
            if (!Schema::hasColumn('tutor_profiles', 'admin_support_phone')) {
                $table->string('admin_support_phone', 32)->nullable()->after('communication_handle');
            }
        });

        // Normalize existing profiles to built-in DigiLearn calendar + Live Classroom
        DB::table('tutor_profiles')
            ->where('scheduling_preference', '!=', 'in_app')
            ->orWhereNull('scheduling_preference')
            ->update([
                'scheduling_preference' => 'in_app',
                'scheduling_link' => null,
            ]);
    }

    public function down(): void
    {
        Schema::table('tutor_profiles', function (Blueprint $table) {
            if (Schema::hasColumn('tutor_profiles', 'admin_support_phone')) {
                $table->dropColumn('admin_support_phone');
            }
        });
    }
};
