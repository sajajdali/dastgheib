<?php

use App\Support\FormPatientLinks;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** پاسخ فرم‌ها به پروندهٔ همان شخص وصل می‌شود و بخش «فرم‌ها و پاسخ‌ها» در پرونده دیده می‌شود. */
return new class extends Migration {
    private const PERMISSION = 'patients.profile.forms';

    public function up(): void
    {
        if (Schema::hasTable('form_responses') && Schema::hasTable('patients') && ! Schema::hasColumn('form_responses', 'patient_id')) {
            Schema::table('form_responses', function (Blueprint $table) {
                $table->foreignId('patient_id')->nullable()->after('user_id')->constrained('patients')->nullOnDelete();
            });
        }
        if (FormPatientLinks::supported()) {
            // پاسخ‌های قبلی: فقط وقتی شماره بی‌ابهام مال یک پرونده است.
            DB::table('form_responses')->whereNull('patient_id')->whereNull('user_id')->whereNotNull('phone')
                ->select(['id', 'phone', 'name'])->eachById(function ($row) {
                    if ($patient = FormPatientLinks::patientFor($row->phone, $row->name)) {
                        DB::table('form_responses')->where('id', $row->id)->update(['patient_id' => $patient->id]);
                    }
                });
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $view = Permission::findOrCreate(self::PERMISSION, 'web');
        // هر نقشی که سوابق خدمات پرونده را می‌بیند، فرم‌ها را هم می‌بیند؛ مدیر می‌تواند جدا خاموش کند.
        Role::query()->with('permissions')->get()
            ->filter(fn (Role $role) => $role->permissions->contains('name', 'patients.profile.services'))
            ->each(fn (Role $role) => $role->givePermissionTo($view));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (Schema::hasColumn('form_responses', 'patient_id')) {
            Schema::table('form_responses', fn (Blueprint $table) => $table->dropConstrainedForeignId('patient_id'));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::query()->where('name', self::PERMISSION)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
