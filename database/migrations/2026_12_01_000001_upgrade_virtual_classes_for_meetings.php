<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('virtual_classes', function (Blueprint $table) {
            if (!Schema::hasColumn('virtual_classes', 'booking_id')) {
                $table->foreignId('booking_id')
                    ->nullable()
                    ->after('tutor_id')
                    ->constrained('bookings')
                    ->nullOnDelete();
            }

            if (!Schema::hasColumn('virtual_classes', 'type')) {
                $table->string('type')->default('grade_class')->after('room_id');
            }

            if (!Schema::hasColumn('virtual_classes', 'whiteboard_state')) {
                $table->longText('whiteboard_state')->nullable()->after('status');
            }

            if (!Schema::hasColumn('virtual_classes', 'materials')) {
                $table->json('materials')->nullable()->after('whiteboard_state');
            }

            if (!Schema::hasColumn('virtual_classes', 'is_locked')) {
                $table->boolean('is_locked')->default(false)->after('is_active');
            }

            if (!Schema::hasColumn('virtual_classes', 'started_at')) {
                $table->timestamp('started_at')->nullable()->after('start_time');
            }

            if (!Schema::hasColumn('virtual_classes', 'ended_at')) {
                $table->timestamp('ended_at')->nullable()->after('end_time');
            }

            $table->string('grade_level')->nullable()->change();
        });

        Schema::create('classroom_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('virtual_class_id')->constrained('virtual_classes')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('sender_name');
            $table->string('sender_role')->default('student');
            $table->boolean('is_system')->default(false);
            $table->text('content');
            $table->timestamps();
        });

        Schema::create('classroom_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('virtual_class_id')->constrained('virtual_classes')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role')->default('student');
            $table->timestamp('joined_at')->nullable();
            $table->timestamp('left_at')->nullable();
            $table->boolean('is_kicked')->default(false);
            $table->boolean('is_muted_by_host')->default(false);
            $table->timestamps();

            $table->unique(['virtual_class_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('classroom_participants');
        Schema::dropIfExists('classroom_messages');

        Schema::table('virtual_classes', function (Blueprint $table) {
            if (Schema::hasColumn('virtual_classes', 'booking_id')) {
                $table->dropForeign(['booking_id']);
                $table->dropColumn('booking_id');
            }

            $dropCols = array_filter([
                'type',
                'whiteboard_state',
                'materials',
                'is_locked',
                'started_at',
                'ended_at',
            ], fn ($col) => Schema::hasColumn('virtual_classes', $col));

            if (!empty($dropCols)) {
                $table->dropColumn($dropCols);
            }
        });
    }
};
