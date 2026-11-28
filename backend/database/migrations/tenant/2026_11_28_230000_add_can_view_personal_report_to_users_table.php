<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-user toggle for «گزارش شخصی» (salary/financial personal report).
 * Independent of Spatie roles: clinics can deny access for specific staff.
 * Default true preserves existing behavior for current users.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'can_view_personal_report')) {
                $table->boolean('can_view_personal_report')->default(true)->after('access_blocked');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'can_view_personal_report')) {
                $table->dropColumn('can_view_personal_report');
            }
        });
    }
};
