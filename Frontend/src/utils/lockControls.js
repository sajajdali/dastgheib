// کنترل‌های نوبتِ روزِ گذشته (نقش فقط مشاهده) و خدمتِ ثبت نهایی‌شده غیرفعال می‌شوند؛ دکمه‌های نمایشی
// (پروفایل، خدمات، توضیحات، تاریخچه، جزئیات) با data-keep-enabled فعال می‌مانند. سرور هم همین را کنترل می‌کند.
// هر قفل جدا ثبت می‌شود تا قفلِ بیرونی (روز گذشته) قفلِ درونی (ثبت نهایی) را باز نکند.
let controlLockSequence = 0;
export const applyControlLock = (el, locked) => {
  // سریع‌ترین مسیر: بخشی که قفل نیست و قبلاً هم قفل نبوده هیچ کنترلی را در اختیار ندارد،
  // پس جست‌وجوی کنترل‌ها لازم نیست (برای مدیر و نقش‌های با دسترسی کامل در هر رندر جدول).
  if (!locked && !el.__controlLockActive) return;
  el.__controlLockActive = Boolean(locked);
  el.__controlLockId ||= String(++controlLockSequence);
  const id = el.__controlLockId;
  el.classList.toggle('readonly-locked', Boolean(locked));
  el.querySelectorAll('input, select, textarea, button').forEach(control => {
    if (control.closest('[data-keep-enabled]') || control.hasAttribute('data-keep-enabled')) return;
    const owners = new Set((control.dataset.lockOwners || '').split(',').filter(Boolean));
    const wasLocked = owners.size > 0;
    if (locked) owners.add(id); else owners.delete(id);
    if (owners.size) {
      // کنترلی که خودش غیرفعال است (مثلاً دکمهٔ بدون داده) دست نمی‌خورد.
      if (!wasLocked && control.disabled) return;
      control.dataset.lockOwners = [...owners].join(',');
      control.disabled = true;
    } else if (wasLocked) {
      delete control.dataset.lockOwners;
      control.disabled = false;
    }
  });
};
export const lockControls = {
  mounted: (el, binding) => applyControlLock(el, binding.value),
  updated: (el, binding) => applyControlLock(el, binding.value),
};
