<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** روز کاری اضافه (خارج از weekdayهای فعال تنظیمات) برای نوبت‌دهی. */
class ExtraAppointmentDay extends Model
{
    protected $fillable = ['month', 'day_num', 'created_by'];
}
