<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Support\ModulePermissionGate;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;
    use HasRoles {
        hasPermissionTo as private roleHasPermissionTo;
        getAllPermissions as private roleGetAllPermissions;
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'nickname',
        'email',
        'gender',
        'mobile',
        'access_blocked',
        'can_view_personal_report',
        'password',
        'profile_photo_path',
        'profile_thumbnail_path',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $appends = ['profile_photo_url', 'profile_thumbnail_url', 'avatar_url'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'access_blocked' => 'boolean',
            'can_view_personal_report' => 'boolean',
            'password' => 'hashed',
        ];
    }

    /**
     * مجوز نقش فقط وقتی اثر دارد که ماژول آن برای کلینیک فعال باشد؛ منو، مسیرهای API و
     * دسترسی مستقیم همه از همین‌جا می‌خوانند. خود نقش‌ها تغییر نمی‌کنند.
     */
    public function hasPermissionTo($permission, $guardName = null): bool
    {
        $name = is_object($permission) ? ($permission->name ?? null) : $permission;
        if (is_string($name) && ! app(ModulePermissionGate::class)->allows($name)) return false;

        return $this->roleHasPermissionTo($permission, $guardName);
    }

    public function getAllPermissions(): Collection
    {
        $gate = app(ModulePermissionGate::class);

        return $this->roleGetAllPermissions()->filter(fn ($permission) => $gate->allows($permission->name))->values();
    }

    public function legacyPermissions()
    {
        return $this->hasMany(UserPermission::class);
    }

    public function getProfilePhotoUrlAttribute(): ?string
    {
        return $this->profile_photo_path
            ? Storage::disk('public')->url($this->profile_photo_path)
            : null;
    }

    public function getProfileThumbnailUrlAttribute(): ?string
    {
        return $this->profile_thumbnail_path
            ? Storage::disk('public')->url($this->profile_thumbnail_path)
            : null;
    }

    public function getAvatarUrlAttribute(): ?string
    {
        // Prefer full photo so header/profile avatars are not upscaled 50px thumbnails.
        return $this->profile_photo_url ?: $this->profile_thumbnail_url;
    }
}
