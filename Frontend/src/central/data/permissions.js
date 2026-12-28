// کلیدها با App\Support\CentralPermissions در بک‌اند یکی هستند؛ منع واقعی همان‌جا انجام می‌شود.
const TAB_PERMISSIONS = {
  newsite: ["sites"],
  podcast: ["podcast", "podcast_settings"],
};

export function adminCan(admin, ...permissions) {
  return Boolean(admin) && (admin.is_super || permissions.some((key) => admin.permissions?.includes(key)));
}

export function canOpenTab(admin, tab) {
  if (tab === "users") return Boolean(admin?.is_super);
  return adminCan(admin, ...(TAB_PERMISSIONS[tab] || [tab]));
}
