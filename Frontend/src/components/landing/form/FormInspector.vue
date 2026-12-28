<template>
  <div class="fi" dir="rtl">
    <!-- ======================= تنظیمات کلی فرم ======================= -->
    <template v-if="kind === 'settings'">
      <LField label="نام فرم"><input v-model="page.title" class="fi-in" type="text" maxlength="120"></LField>
      <LField label="موضوع"><input v-model="s.topic" class="fi-in" type="text" maxlength="80" placeholder="مثلاً: نظرسنجی، آزمون، ثبت‌نام"></LField>
      <LField label="توضیح کوتاه"><textarea v-model="s.description" class="fi-in" rows="2" maxlength="300"></textarea></LField>
      <LField label="لینک فرم">
        <div class="fi-link"><b dir="ltr">{{ shortUrl }}</b><button type="button" @click="$emit('copy-link')"><LIcon name="copy" :size="15" /> کپی</button></div>
      </LField>
      <button v-if="s.audience !== 'internal'" type="button" class="fi-wide" @click="$emit('open-qr')"><LIcon name="qr" :size="17" /> ساخت و چاپ QR کد</button>
      <LField label="مخاطب فرم" :hint="s.audience === 'internal' ? 'فقط حساب‌هایی که در «دسترسی» انتخاب کرده‌اید، بعد از ورود می‌توانند یک‌بار پر کنند؛ پاسخ به نام همان حساب ثبت می‌شود.' : 'هر کس لینک، پیامک یا QR را داشته باشد می‌تواند فرم را پر کند.'">
        <SegField v-model="s.audience" :options="[{ value: 'public', label: 'عمومی' }, { value: 'internal', label: 'داخلی (کارکنان)' }]" />
      </LField>
      <ToggleField v-model="page.is_active" label="فرم فعال است" hint="اگر خاموش باشد لینک باز نمی‌شود." />
      <ToggleField v-model="page.password_protected" label="محافظت از صفحه با رمز عبور" hint="بازدیدکننده قبل از دیدن فرم باید رمز را وارد کند؛ مناسب استوری اینستاگرام، مسابقه و تخفیف اختصاصی." />
      <template v-if="page.password_protected">
        <LField :label="page.has_password ? 'تغییر رمز عبور' : 'رمز عبور صفحه'" :hint="page.has_password ? 'رمز فعلی ذخیره شده و نمایش داده نمی‌شود. برای تغییر، رمز جدید بنویسید.' : 'یک رمز دلخواه بگذارید؛ بدون رمز، محافظت هنگام ذخیره خاموش می‌ماند.'">
          <input v-model="page.passwordDraft" class="fi-in" type="password" maxlength="120" dir="ltr" autocomplete="new-password" :placeholder="page.has_password ? 'رمز جدید (اختیاری)' : 'مثلاً story1404'">
        </LField>
        <button v-if="page.has_password" type="button" class="fi-wide" @click="clearStoredPassword">پاک کردن رمز ذخیره‌شده</button>
      </template>

      <h5>مرحله‌ها</h5>
      <ToggleField v-model="s.autoAdvance" label="رفتن خودکار به مرحلهٔ بعد" hint="بعد از ثبت پاسخ، سؤال بعدی خودش می‌آید و دکمهٔ «مرحلهٔ بعد» نمایش داده نمی‌شود. در این حالت هر صفحه فقط یک سؤال دارد؛ صفحه‌های چندسؤالی همین حالا جدا می‌شوند." />

      <h5>ظاهر</h5>
      <LField label="رنگ پس‌زمینهٔ فرم"><ColorField v-model="s.bgColor" :colors="['#f5f7fb', '#ffffff', '#fdf2f8', '#f0fdf4', '#eff6ff', '#fff7ed', '#0f172a']" /></LField>
      <LField label="رنگ کادر سؤال‌ها"><ColorField v-model="s.cardColor" :colors="['#ffffff', '#f8fafc', '#fdf2f8', '#f0fdf4', '#eff6ff', '#fff7ed', '#1e293b']" /></LField>
      <LField label="قالب سؤال‌ها"><SegField v-model="s.template" :options="TEMPLATES" /></LField>
      <LField label="فونت"><SegField v-model="s.font" :options="FORM_FONTS" /></LField>
      <LField label="رنگ اصلی (دکمه‌ها و انتخاب)"><ColorField v-model="s.accent" /></LField>
      <LField label="رنگ متن"><ColorField v-model="s.textColor" :colors="['#1e293b', '#0f172a', '#334155', '#ffffff', '#1e3a8a']" /></LField>
      <LField label="تصویر پس‌زمینه" hint="هنگام اسکرول ثابت می‌ماند.">
        <UploadField v-model="s.bgImage" kind="image" :page-id="page.id" label="آپلود تصویر پس‌زمینه" />
      </LField>
      <LField v-if="s.bgImage" label="شفافیت تصویر"><RangeField v-model.number="s.bgOpacity" :min="5" :max="100" unit="٪" /></LField>

      <h5>استایل همهٔ ورودی‌ها</h5>
      <LField label="رنگ پس‌زمینهٔ ورودی"><ColorField v-model="s.inputBg" :colors="['#ffffff', '#f8fafc', '#f1f5f9', '#fefce8', '#0f172a']" /></LField>
      <LField label="شفافیت پس‌زمینهٔ ورودی"><RangeField v-model.number="s.inputBgOpacity" :min="0" :max="100" unit="٪" /></LField>
      <LField label="رنگ حاشیه"><ColorField v-model="s.inputBorder" :colors="['#cbd5e1', '#94a3b8', '#2563eb', '#0f172a', '#e2e8f0']" /></LField>
      <LField label="گردی گوشه‌ها"><RangeField v-model.number="s.inputRadius" :min="0" :max="28" unit="px" /></LField>

      <h5>بعد از ارسال</h5>
      <LField><SegField v-model="s.afterSubmit" :options="[{ value: 'message', label: 'نمایش پیام تشکر' }, { value: 'redirect', label: 'رفتن به لینک' }]" /></LField>
      <LField v-if="s.afterSubmit !== 'redirect'" label="متن تشکر"><textarea v-model="s.thankYou" class="fi-in" rows="3" maxlength="500"></textarea></LField>
      <template v-else>
        <LField label="لینک مقصد" hint="آدرس کامل (https://…) یا یکی از لندینگ‌های مرکز."><input v-model.trim="s.redirectUrl" class="fi-in" type="url" dir="ltr" placeholder="https://"></LField>
        <LField v-if="(context.landings || []).length" label="یا انتخاب لندینگ">
          <select class="fi-in" :value="''" @change="s.redirectUrl = `/l/${$event.target.value}`; $event.target.value = ''">
            <option value="" disabled>یک لندینگ انتخاب کنید</option>
            <option v-for="l in context.landings" :key="l.slug" :value="l.slug">{{ l.title }}</option>
          </select>
        </LField>
      </template>

      <h5>آزمون</h5>
      <ToggleField v-model="s.quiz" label="حالت آزمون" hint="برای سؤال‌های چندگزینه‌ای پاسخ درست، امتیاز مثبت و کسر منفی تعیین کنید." />
      <ToggleField v-if="s.quiz" v-model="s.quizReveal" label="نمایش نتیجه به پاسخ‌دهنده" hint="بعد از ارسال، امتیاز و پاسخ‌های درست (سبز) و غلط (قرمز) دیده می‌شود." />
      <LField v-if="s.quiz" label="ارزش هر امتیاز در حقوق (تومان)" hint="برای پاسخ‌دهنده‌های دارای حساب (فرم داخلی): امتیاز × این مبلغ در «حقوق و دستمزد» همان ماه. ۰ = بی‌اثر.">
        <input v-model.number="s.scoreValue" class="fi-in" type="number" min="0" step="1000" dir="ltr" placeholder="0">
      </LField>
      <ToggleField v-model="s.autosave" label="ذخیرهٔ خودکار" />
    </template>

    <!-- ======================= صفحه و دکمه‌ها ======================= -->
    <template v-else-if="kind === 'page' && target">
      <LField label="نام صفحه"><input v-model="target.title" class="fi-in" type="text" maxlength="120"></LField>
      <h5>دکمه‌های پایین این صفحه</h5>
      <LField v-if="!s.autoAdvance" label="متن «مرحلهٔ بعد»"><input v-model="target.nav.nextText" class="fi-in" type="text" maxlength="40"></LField>
      <LField label="متن «مرحلهٔ قبل»"><input v-model="target.nav.prevText" class="fi-in" type="text" maxlength="40"></LField>
      <LField label="متن «ارسال» (صفحهٔ آخر)"><input v-model="target.nav.submitText" class="fi-in" type="text" maxlength="40"></LField>
      <LField label="رنگ دکمه" hint="خالی = رنگ اصلی فرم"><ColorField v-model="target.nav.color" allow-empty /></LField>
      <LField label="رنگ متن دکمه"><ColorField v-model="target.nav.textColor" :colors="['#ffffff', '#0f172a', '#2563eb']" /></LField>
      <LField label="اندازه"><SegField v-model="target.nav.size" :options="[{ value: 'sm', label: 'کوچک' }, { value: 'md', label: 'متوسط' }, { value: 'lg', label: 'بزرگ' }]" /></LField>
      <LField label="گردی"><RangeField v-model.number="target.nav.radius" :min="0" :max="30" unit="px" /></LField>
      <LField label="چینش"><SegField v-model="target.nav.align" :options="ALIGN" /></LField>
      <p class="fi-note">«مرحلهٔ بعد» فقط وقتی جلو می‌رود که سؤال‌های الزامی همین صفحه پاسخ داده شده باشند؛ «ارسال» صفحهٔ آخر پاسخ همهٔ صفحه‌ها را ثبت می‌کند.</p>
    </template>

    <!-- ======================= المان ======================= -->
    <template v-else-if="kind === 'element' && target">
      <template v-if="t === 'cover'">
        <ToggleField v-if="isFirstPage" v-model="p.repeat" label="تکرار در همهٔ صفحه‌ها" hint="خاموش: فقط بالای صفحهٔ اول نمایش داده می‌شود." />
        <p v-else class="fi-note">کاور برای تکرار در همهٔ صفحه‌ها باید در صفحهٔ اول باشد.</p>
      </template>

      <template v-else-if="t === 'title'">
        <LField label="عنوان"><input v-model="p.text" class="fi-in" type="text" maxlength="160"></LField>
        <LField label="توضیح"><textarea v-model="p.sub" class="fi-in" rows="3" maxlength="1000"></textarea></LField>
        <LField label="اندازهٔ عنوان"><RangeField v-model.number="p.size" :min="14" :max="40" unit="px" /></LField>
        <LField label="رنگ عنوان"><ColorField v-model="p.color" allow-empty /></LField>
        <LField label="چینش"><SegField v-model="p.align" :options="ALIGN" /></LField>
      </template>

      <template v-else-if="t === 'divider'">
        <LField label="سبک"><select v-model="p.style" class="fi-in"><option v-for="d in DIVIDER_STYLES" :key="d.value" :value="d.value">{{ d.label }}</option></select></LField>
        <LField v-if="p.style !== 'space'" label="رنگ"><ColorField v-model="p.color" :colors="['#cbd5e1', '#94a3b8', '#2563eb', '#0f172a', '#f59e0b']" /></LField>
        <LField v-if="!['space', 'dots'].includes(p.style)" label="ضخامت"><RangeField v-model.number="p.thickness" :min="1" :max="8" unit="px" /></LField>
        <LField label="فاصلهٔ بالا و پایین"><RangeField v-model.number="p.space" :min="0" :max="60" unit="px" /></LField>
      </template>

      <template v-else-if="t === 'link'">
        <LField label="متن دکمه"><input v-model="p.text" class="fi-in" type="text" maxlength="60"></LField>
        <LField label="لینک" hint="این دکمه فرم را ارسال نمی‌کند."><input v-model.trim="p.url" class="fi-in" type="url" dir="ltr" placeholder="https://"></LField>
        <LField v-if="(context.landings || []).length" label="یا انتخاب لندینگ">
          <select class="fi-in" :value="''" @change="p.url = `/l/${$event.target.value}`; $event.target.value = ''">
            <option value="" disabled>یک لندینگ انتخاب کنید</option>
            <option v-for="l in context.landings" :key="l.slug" :value="l.slug">{{ l.title }}</option>
          </select>
        </LField>
        <ToggleField v-model="p.newTab" label="باز شدن در صفحهٔ جدید" />
        <LField label="رنگ دکمه" hint="خالی = رنگ اصلی فرم"><ColorField v-model="p.color" allow-empty /></LField>
        <LField label="رنگ متن"><ColorField v-model="p.textColor" :colors="['#ffffff', '#0f172a']" /></LField>
        <LField label="گردی"><RangeField v-model.number="p.radius" :min="0" :max="30" unit="px" /></LField>
        <LField label="چینش"><SegField v-model="p.align" :options="ALIGN" /></LField>
      </template>

      <!-- سؤال‌ها -->
      <template v-else>
        <ToggleField :model-value="!p.hidden" label="نمایش در فرم منتشرشده" hint="خاموش: سؤال با همهٔ تنظیماتش اینجا می‌ماند ولی مخاطب آن را نمی‌بیند." @update:model-value="p.hidden = !$event" />
        <LField label="عنوان سؤال (لیبل)"><textarea v-model="p.label" class="fi-in" rows="2" maxlength="500"></textarea></LField>
        <LField v-if="hasPlaceholder" label="متن راهنمای داخل کادر (Placeholder)"><input v-model="p.placeholder" class="fi-in" type="text" maxlength="120"></LField>
        <LField label="توضیح زیر عنوان"><input v-model="p.help" class="fi-in" type="text" maxlength="300"></LField>
        <ToggleField v-model="p.required" label="پاسخ الزامی است" hint="ستارهٔ قرمز کنار سؤال نمایش داده می‌شود." />

        <ToggleField v-if="t === 'short'" v-model="p.isName" label="این فیلد نام پاسخ‌دهنده است" hint="در فهرست پاسخ‌ها به‌عنوان نام نمایش داده می‌شود." />
        <LField v-if="t === 'long'" label="ارتفاع (تعداد خط)"><RangeField v-model.number="p.rows" :min="2" :max="12" /></LField>

        <template v-if="t === 'choice'">
          <LField label="نوع انتخاب"><SegField v-model="p.mode" :options="[{ value: 'radio', label: 'تک‌انتخابی' }, { value: 'checkbox', label: 'چندانتخابی' }, { value: 'select', label: 'کشویی' }]" /></LField>
          <LField label="گزینه‌ها" :hint="quiz ? 'تیک سبز = پاسخ درست' : ''">
            <draggable :list="p.options" item-key="id" handle=".fi-opt__drag" class="fi-opts">
              <template #item="{ element: o, index: i }">
                <div class="fi-opt">
                  <span class="fi-opt__drag"><LIcon name="drag" :size="14" /></span>
                  <button v-if="quiz" type="button" class="fi-opt__ok" :class="{ on: (p.correct || []).includes(o.id) }" title="پاسخ درست" @click="toggleCorrect(o.id)"><LIcon name="check" :size="14" /></button>
                  <input v-model="o.label" class="fi-in" type="text" maxlength="200">
                  <button type="button" class="fi-opt__rm" :disabled="p.options.length < 2" aria-label="حذف گزینه" @click="removeOption(i)"><LIcon name="trash" :size="14" /></button>
                </div>
              </template>
            </draggable>
            <button type="button" class="fi-add" @click="addOption"><LIcon name="plus" :size="14" /> گزینهٔ جدید</button>
          </LField>
          <template v-if="quiz">
            <LField label="امتیاز پاسخ درست"><input v-model.number="p.points" class="fi-in" type="number" min="0" step="0.5" dir="ltr"></LField>
            <LField label="کسر امتیاز پاسخ غلط" hint="بی‌پاسخ = صفر (نه مثبت، نه منفی)"><input v-model.number="p.penalty" class="fi-in" type="number" min="0" step="0.5" dir="ltr"></LField>
          </template>
        </template>

        <template v-if="t === 'rating'">
          <LField label="تعداد ستاره"><RangeField v-model.number="p.max" :min="1" :max="10" /></LField>
          <LField label="رنگ ستاره"><ColorField v-model="p.color" :colors="['#f59e0b', '#eab308', '#ef4444', '#2563eb', '#16a34a']" /></LField>
        </template>

        <template v-if="t === 'file'">
          <LField label="نوع فایل‌های مجاز">
            <div class="fi-checks">
              <label v-for="a in FILE_ACCEPT" :key="a.value"><input type="checkbox" :checked="(p.accept || []).includes(a.value)" @change="toggleAccept(a.value)"> {{ a.label }}</label>
            </div>
          </LField>
          <LField label="حداکثر حجم هر فایل"><RangeField v-model.number="p.maxMb" :min="1" :max="20" unit="مگابایت" /></LField>
          <LField label="حداکثر تعداد فایل"><RangeField v-model.number="p.maxFiles" :min="1" :max="10" /></LField>
          <ToggleField v-model="p.resize" label="کوچک‌سازی خودکار عکس" hint="عکس‌ها قبل از ارسال سبک می‌شوند تا حجم کم شود." />
        </template>

        <template v-if="t === 'audio'">
          <LField label="فایل صوتی راهنما (اختیاری)"><UploadField v-model="p.guideUrl" kind="audio" :page-id="page.id" label="آپلود صوت" /></LField>
          <ToggleField v-if="p.guideUrl" v-model="p.autoplay" label="پخش خودکار" hint="بعضی مرورگرها تا لمس اول صفحه اجازهٔ پخش خودکار نمی‌دهند." />
          <ToggleField v-model="p.record" label="ضبط صدا توسط پاسخ‌دهنده" />
          <LField v-if="p.record" label="حداکثر مدت ضبط"><RangeField v-model.number="p.maxSeconds" :min="10" :max="600" :step="10" unit="ثانیه" /></LField>
        </template>

        <LField v-if="t === 'signature'" label="رنگ قلم"><ColorField v-model="p.penColor" :colors="['#0f172a', '#1d4ed8', '#000000']" /></LField>
      </template>
    </template>
  </div>
</template>

<script>
import draggable from 'vuedraggable'
import LIcon from '../LIcon.vue'
import LField from '../controls/Field.vue'
import ColorField from '../controls/ColorField.vue'
import RangeField from '../controls/RangeField.vue'
import SegField from '../controls/SegField.vue'
import ToggleField from '../controls/ToggleField.vue'
import UploadField from '../controls/UploadField.vue'
import { landingUrl, uid } from '../schema'
import { DIVIDER_STYLES, FILE_ACCEPT, FORM_FONTS, TEMPLATES } from './formSchema'

export default {
  name: 'FormInspector',
  components: { draggable, LIcon, LField, ColorField, RangeField, SegField, ToggleField, UploadField },
  props: {
    kind: { type: String, required: true }, // settings | page | element
    target: { type: Object, default: null },
    page: { type: Object, required: true },
    context: { type: Object, default: () => ({}) },
    isFirstPage: Boolean,
  },
  emits: ['copy-link', 'open-qr'],
  data: () => ({
    DIVIDER_STYLES,
    FILE_ACCEPT,
    FORM_FONTS,
    TEMPLATES: TEMPLATES.map((t) => ({ value: t.value, label: t.label })),
    ALIGN: [{ value: 'right', label: 'راست' }, { value: 'center', label: 'وسط' }, { value: 'left', label: 'چپ' }],
  }),
  computed: {
    s() { return this.page.settings },
    p() { return this.target?.props || {} },
    t() { return this.target?.type },
    quiz() { return !!this.s.quiz },
    shortUrl() { return landingUrl(this.page.slug).replace(/^https?:\/\//, '') },
    hasPlaceholder() { return ['short', 'long', 'phone', 'date', 'file', 'signature'].includes(this.t) || (this.t === 'choice' && this.p.mode === 'select') },
  },
  methods: {
    clearStoredPassword() {
      this.page.clearPassword = true
      this.page.passwordDraft = ''
      this.page.has_password = false
      this.page.password_protected = false
    },
    addOption() { this.p.options.push({ id: uid('o'), label: `گزینهٔ ${(this.p.options.length + 1).toLocaleString('fa-IR')}` }) },
    removeOption(i) {
      const [o] = this.p.options.splice(i, 1)
      this.p.correct = (this.p.correct || []).filter((c) => c !== o.id)
    },
    toggleCorrect(id) {
      const cur = Array.isArray(this.p.correct) ? this.p.correct.slice() : []
      const i = cur.indexOf(id)
      if (i >= 0) cur.splice(i, 1)
      else if (this.p.mode === 'checkbox') cur.push(id)
      else cur.splice(0, cur.length, id)
      this.p.correct = cur
    },
    toggleAccept(v) {
      const cur = Array.isArray(this.p.accept) ? this.p.accept.slice() : []
      const i = cur.indexOf(v)
      if (i >= 0) { if (cur.length > 1) cur.splice(i, 1) } else cur.push(v)
      this.p.accept = cur
    },
  },
}
</script>

<style scoped>
.fi { display: grid; gap: 12px; font-size: 13px; }
.fi h5 { margin: 8px 0 -2px; padding-top: 10px; border-top: 1px solid var(--border, #e5e9f0); font-size: 12.5px; color: var(--muted, #64748b); }
.fi-in { box-sizing: border-box; width: 100%; border: 1px solid var(--border, #e2e8f0); border-radius: 11px; padding: 9px 11px; background: var(--card, #fff); color: var(--text, #0f172a); font: inherit; font-size: 13.5px; resize: vertical; }
.fi-in:focus { outline: 2px solid #bfdbfe; border-color: #93c5fd; }
.fi-link { display: flex; align-items: center; gap: 8px; padding: 6px 6px 6px 10px; border-radius: 12px; background: var(--soft, #f1f5f9); }
.fi-link b { font-family: ui-monospace, Menlo, monospace !important; flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 13px; text-align: left; }
.fi-link button, .fi-add { display: inline-flex; align-items: center; gap: 5px; border: 0; border-radius: 9px; padding: 7px 11px; background: var(--card, #fff); color: #2563eb; font: inherit; font-size: 12px; font-weight: 700; cursor: pointer; box-shadow: 0 1px 3px rgba(15,23,42,.08); }
.fi-wide { display: flex; align-items: center; justify-content: center; gap: 6px; padding: 10px; border: 1px dashed #93c5fd; border-radius: 12px; background: #eff6ff; color: #1d4ed8; font: inherit; font-size: 12.5px; font-weight: 800; cursor: pointer; }
.fi-note { margin: 0; font-size: 11.5px; line-height: 1.9; color: var(--muted, #64748b); background: var(--soft, #f8fafc); border-radius: 10px; padding: 8px 10px; }
.fi-opts { display: grid; gap: 6px; margin-bottom: 6px; }
.fi-opt { display: flex; align-items: center; gap: 5px; }
.fi-opt__drag { color: #94a3b8; cursor: grab; display: grid; place-items: center; }
.fi-opt__ok { flex: 0 0 30px; height: 30px; border: 1.5px solid #cbd5e1; border-radius: 9px; background: #fff; color: #cbd5e1; display: grid; place-items: center; cursor: pointer; }
.fi-opt__ok.on { border-color: #16a34a; background: #16a34a; color: #fff; }
.fi-opt__rm { flex: 0 0 30px; height: 30px; border: 0; border-radius: 9px; background: transparent; color: #dc2626; cursor: pointer; }
.fi-opt__rm:disabled { opacity: .3; }
.fi-checks { display: flex; flex-wrap: wrap; gap: 6px 12px; }
.fi-checks label { display: inline-flex; align-items: center; gap: 5px; cursor: pointer; }
</style>
