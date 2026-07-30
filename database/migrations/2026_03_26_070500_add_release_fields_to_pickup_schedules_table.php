<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pickup_schedules', function (Blueprint $table) {
            if (!Schema::hasColumn('pickup_schedules', 'released_at')) {
                $table->timestamp('released_at')->nullable()->after('cancellation_reason');
            }

            if (!Schema::hasColumn('pickup_schedules', 'released_by')) {
                $table->foreignId('released_by')->nullable()->after('released_at')->constrained('users')->nullOnDelete();
            }

            if (!Schema::hasColumn('pickup_schedules', 'release_reason')) {
                $table->text('release_reason')->nullable()->after('released_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('pickup_schedules', function (Blueprint $table) {
            if (Schema::hasColumn('pickup_schedules', 'released_by')) {
                $table->dropConstrainedForeignId('released_by');
            }

            if (Schema::hasColumn('pickup_schedules', 'release_reason')) {
                $table->dropColumn('release_reason');
            }

            if (Schema::hasColumn('pickup_schedules', 'released_at')) {
                $table->dropColumn('released_at');
            }
        });
    }
};
