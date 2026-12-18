<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * محافظت از صفحهٔ عمومی لندینگ/فرم با رمز عبور مستقل برای هر صفحه.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('landing_pages')) {
            return;
        }
        Schema::table('landing_pages', function (Blueprint $table) {
            if (! Schema::hasColumn('landing_pages', 'password_protected')) {
                $table->boolean('password_protected')->default(false)->after('is_suggested');
            }
            if (! Schema::hasColumn('landing_pages', 'page_password')) {
                $table->string('page_password')->nullable()->after('password_protected');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('landing_pages')) {
            return;
        }
        Schema::table('landing_pages', function (Blueprint $table) {
            if (Schema::hasColumn('landing_pages', 'page_password')) {
                $table->dropColumn('page_password');
            }
            if (Schema::hasColumn('landing_pages', 'password_protected')) {
                $table->dropColumn('password_protected');
            }
        });
    }
};
