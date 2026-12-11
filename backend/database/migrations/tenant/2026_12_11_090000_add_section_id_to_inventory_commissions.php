<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * پورسانت اختصاصی شخص روی بخش/زیربخش: همان جدول inventory_commissions
 * با inventory_section_id (inventory_id برای خدمت؛ یکی از دو کلید پر است).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('inventory_commissions')) {
            return;
        }

        Schema::table('inventory_commissions', function (Blueprint $table) {
            if (! Schema::hasColumn('inventory_commissions', 'inventory_section_id')) {
                $table->unsignedBigInteger('inventory_section_id')->nullable()->after('inventory_id');
                $table->index('inventory_section_id');
            }
        });

        // inventory_id دیگر فقط برای پورسانت خدمت اجباری است؛ برای بخش می‌تواند null باشد.
        if (Schema::hasColumn('inventory_commissions', 'inventory_id')) {
            try {
                Schema::table('inventory_commissions', function (Blueprint $table) {
                    $table->dropForeign(['inventory_id']);
                });
            } catch (\Throwable) {
                // بعضی tenantها FK با نام دیگری دارند؛ ادامه می‌دهیم.
            }

            Schema::table('inventory_commissions', function (Blueprint $table) {
                $table->unsignedBigInteger('inventory_id')->nullable()->change();
            });

            Schema::table('inventory_commissions', function (Blueprint $table) {
                $table->foreign('inventory_id')
                    ->references('id')
                    ->on('inventories')
                    ->cascadeOnDelete();
            });
        }

        if (Schema::hasTable('inventory_sections') && Schema::hasColumn('inventory_commissions', 'inventory_section_id')) {
            try {
                Schema::table('inventory_commissions', function (Blueprint $table) {
                    $table->foreign('inventory_section_id')
                        ->references('id')
                        ->on('inventory_sections')
                        ->cascadeOnDelete();
                });
            } catch (\Throwable) {
                // FK ممکن است از قبل باشد.
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('inventory_commissions')) {
            return;
        }

        // ردیف‌های بخش را قبل از برگرداندن NOT NULL پاک نمی‌کنیم تا داده از بین نرود؛
        // فقط ستون را حذف می‌کنیم اگر خالی باشد.
        $sectionRows = 0;
        if (Schema::hasColumn('inventory_commissions', 'inventory_section_id')) {
            $sectionRows = (int) DB::table('inventory_commissions')->whereNotNull('inventory_section_id')->count();
        }

        Schema::table('inventory_commissions', function (Blueprint $table) {
            try {
                $table->dropForeign(['inventory_section_id']);
            } catch (\Throwable) {
            }
            try {
                $table->dropForeign(['inventory_id']);
            } catch (\Throwable) {
            }
        });

        if ($sectionRows === 0 && Schema::hasColumn('inventory_commissions', 'inventory_section_id')) {
            Schema::table('inventory_commissions', function (Blueprint $table) {
                $table->dropColumn('inventory_section_id');
            });
        }

        Schema::table('inventory_commissions', function (Blueprint $table) {
            $table->unsignedBigInteger('inventory_id')->nullable(false)->change();
            $table->foreign('inventory_id')
                ->references('id')
                ->on('inventories')
                ->cascadeOnDelete();
        });
    }
};
