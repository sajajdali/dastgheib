<?php

use App\Support\PermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('patients', 'height')) {
            Schema::table('patients', function (Blueprint $table) {
                $table->decimal('height', 6, 2)->nullable()->after('weight');
            });
        }

        if (! Schema::hasTable('patient_prescriptions')) {
            Schema::create('patient_prescriptions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
                $table->foreignId('appointment_id')->nullable()->constrained('appointments')->nullOnDelete();
                $table->foreignId('doctor_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->text('drug_allergy')->nullable();
                $table->decimal('weight', 6, 2)->nullable();
                $table->decimal('height', 6, 2)->nullable();
                $table->text('recommendations')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['patient_id', 'created_at']);
                $table->index('appointment_id');
            });
        }

        if (! Schema::hasTable('patient_prescription_items')) {
            Schema::create('patient_prescription_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('prescription_id')->constrained('patient_prescriptions')->cascadeOnDelete();
                $table->string('drug_name');
                $table->string('dose')->nullable();
                $table->string('quantity')->nullable();
                $table->string('usage_method')->nullable();
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();

                $table->index(['prescription_id', 'sort_order']);
            });
        }

        foreach ([
            'patients.profile.prescriptions.view',
            'patients.profile.prescriptions.edit',
        ] as $name) {
            Permission::findOrCreate($name, 'web');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // فقط مجوزهای موجود در DB را sync کن؛ کاتالوگ ممکن است ماژول‌هایی (مثل landing)
        // داشته باشد که migrationشان هنوز اجرا نشده و findOrCreate آن‌ها اینجاست اشتباه است.
        $existing = Permission::query()->pluck('name')->all();

        Role::query()->get()->each(function (Role $role) use ($existing) {
            $current = $role->permissions->pluck('name')->all();
            $next = PermissionCatalog::expandLegacy($current, PermissionCatalog::isManagerRole($role->name));
            $role->syncPermissions(array_values(array_intersect(
                PermissionCatalog::normalize($next),
                $existing
            )));
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_prescription_items');
        Schema::dropIfExists('patient_prescriptions');

        if (Schema::hasColumn('patients', 'height')) {
            Schema::table('patients', function (Blueprint $table) {
                $table->dropColumn('height');
            });
        }
    }
};
