<template>
  <div class="li" dir="rtl">
    <!-- ======================= تنظیمات کلی صفحه ======================= -->
    <template v-if="kind === 'page'">
      <LField label="نام صفحه"><input v-model="page.title" class="li-input" type="text" maxlength="120"></LField>
      <LField label="توضیح کوتاه" hint="در لیست «خدمات پیشنهادی» زیر عنوان صفحه نمایش داده می‌شود."><textarea v-model="settings.description" class="li-input" rows="2" maxlength="160"></textarea></LField>
      <LField label="نوع صفحه"><div class="li-chip"><LIcon name="desktop" :size="15" /> {{ context.kind === 'care' ? 'صفحهٔ مراقبتی' : 'صفحهٔ لندینگ' }}</div></LField>
      <LField label="لینک کوتاه صفحه" hint="لینک کوتاه است تا در پیامک خراب نشود؛ روی دامنهٔ اختصاصی کلینیک شما باز می‌شود.">
        <div class="li-link"><b dir="ltr">{{ shortUrl }}</b><button type="button" @click="$emit('copy-link')"><LIcon name="copy" :size="15" /> کپی</button></div>
      </LField>
      <LField label="رنگ پس‌زمینهٔ صفحه"><ColorField v-model="settings.bgColor" :colors="['#f5f7fb', '#ffffff', '#fdf2f8', '#f0fdf4', '#eff6ff', '#fff7ed', '#0f172a', '#1e1b4b']" /></LField>
      <LField label="تصویر پس‌زمینه" hint="پشت همهٔ بخش‌ها و هنگام اسکرول ثابت می‌ماند.">
        <UploadField v-model="settings.bgImage" kind="image" :page-id="page.id" label="آپلود تصویر پس‌زمینه" />
      </LField>
      <LField v-if="settings.bgImage" label="شفافیت تصویر پس‌زمینه"><RangeField v-model.number="settings.bgOpacity" :min="5" :max="100" unit="٪" /></LField>
      <LField label="رنگ متن پیش‌فرض"><ColorField v-model="settings.textColor" :colors="['#1e293b', '#0f172a', '#334155', '#ffffff', '#1e3a8a']" /></LField>
      <LField label="فونت صفحه"><SegField v-model="settings.font" :options="FONTS" /></LField>
      <div class="li-sep"></div>
      <ToggleField v-model="page.is_active" label="صفحه فعال است" hint="اگر خاموش باشد لینک باز نمی‌شود و لیدهایش در پیگیری نمی‌آید تا آمار اشتباه نشود." />
      <ToggleField v-if="context.kind !== 'care'" v-model="page.is_suggested" label="نمایش در خدمات پیشنهادی" hint="این صفحه زیر سایر لندینگ‌ها به مشتری پیشنهاد می‌شود." />
      <ToggleField v-model="settings.floatingCall" label="دکمهٔ تماس شناور" hint="گوشهٔ پایین راست صفحه دکمهٔ تماس با مرکز می‌آید." />
      <LField v-if="settings.floatingCall" label="شمارهٔ تماس" :hint="context.clinic_phone ? `شمارهٔ ثبت‌شده در تنظیمات مرکز: ${context.clinic_phone}` : 'شمارهٔ مرکز در تنظیمات ثبت نشده است.'">
        <input v-model.trim="settings.callPhone" class="li-input" type="tel" inputmode="tel" dir="ltr" :placeholder="context.clinic_phone || '021xxxxxxxx'">
      </LField>
      <ToggleField v-model="settings.motion" label="موشن ملایم هنگام اسکرول" hint="متن‌ها و تصاویر هنگام اسکرول با حرکت نرم ظاهر می‌شوند." />
      <ToggleField v-model="settings.autosave" label="ذخیرهٔ خودکار" hint="چند ثانیه بعد از هر تغییر، صفحه خودکار ذخیره می‌شود." />
      <div class="li-sep"></div>
      <ToggleField v-model="page.password_protected" label="محافظت از صفحه با رمز عبور" hint="بازدیدکننده قبل از دیدن محتوا باید رمز را وارد کند؛ مناسب استوری اینستاگرام، مسابقه و تخفیف اختصاصی." />
      <template v-if="page.password_protected">
        <LField :label="page.has_password ? 'تغییر رمز عبور' : 'رمز عبور صفحه'" :hint="page.has_password ? 'رمز فعلی ذخیره شده و نمایش داده نمی‌شود. برای تغییر، رمز جدید بنویسید.' : 'یک رمز دلخواه بگذارید؛ بدون رمز، محافظت هنگام ذخیره خاموش می‌ماند.'">
          <input v-model="page.passwordDraft" class="li-input" type="password" maxlength="120" dir="ltr" autocomplete="new-password" :placeholder="page.has_password ? 'رمز جدید (اختیاری)' : 'مثلاً story1404'">
        </LField>
        <button v-if="page.has_password" type="button" class="li-link-btn" @click="clearStoredPassword">پاک کردن رمز ذخیره‌شده</button>
      </template>
      <LField v-if="context.kind !== 'care'" label="پیام تشکر بعد از ارسال فرم"><textarea v-model="settings.thankYou" class="li-input" rows="3" maxlength="400"></textarea></LField>
      <div class="li-usage">
        <span>حجم رسانه‌های این صفحه</span>
        <div class="li-usage__bar"><i :style="{ width: `${usagePercent}%`, background: usagePercent > 85 ? '#dc2626' : '#2563eb' }"></i></div>
        <small>{{ mb(page.media_bytes) }} از {{ mb(page.media_limit_bytes) }} مگابایت</small>
      </div>
    </template>

    <!-- ======================= کانتینر ======================= -->
    <template v-else-if="kind === 'container'">
      <LField label="چیدمان">
        <SegField :model-value="target.layout" :options="[{ value: 'full', label: 'کامل', icon: 'full' }, { value: 'split', label: 'دو ستونه', icon: 'split' }]" @update:model-value="setLayout" />
      </LField>
      <template v-if="target.layout === 'split'">
        <LField label="عرض ستون راست" hint="سهم ستون راست از عرض کانتینر؛ بقیه برای ستون چپ است."><RangeField v-model="target.ratio" :min="25" :max="75" :step="5" unit="٪" /></LField>
        <ToggleField v-model="target.stackOnMobile" label="زیر هم در موبایل" hint="در صفحهٔ کوچک دو ستون زیر هم قرار می‌گیرند (پیشنهادی)." />
        <LField v-if="target.stackOnMobile" label="ترتیب در موبایل"><SegField v-model="target.mobileOrder" :options="[{ value: 'start', label: 'اول ستون راست' }, { value: 'end', label: 'اول ستون چپ' }]" /></LField>
      </template>
      <LField label="فاصله از کانتینر بالایی" hint="فاصلهٔ عمودی این بخش با بخش قبلی (پیکسل)."><RangeField v-model="target.gapTop" :min="0" :max="160" unit="px" /></LField>
      <LField label="فاصلهٔ داخلی"><RangeField v-model="target.padding" :min="0" :max="64" unit="px" /></LField>
      <LField label="رنگ پس‌زمینه"><ColorField v-model="target.bg" allow-empty :colors="['#ffffff', '#f8fafc', '#eff6ff', '#fdf2f8', '#f0fdf4', '#fff7ed', '#0f172a', '#2563eb']" /></LField>
      <LField v-if="target.bg" label="گردی گوشه"><RangeField v-model="target.radius" :min="0" :max="40" unit="px" /></LField>
      <ToggleField v-model="target.fullBleed" label="تمام‌عرض (لبه‌به‌لبه)" hint="برای کاور و بنرهایی که باید تا لبهٔ صفحه بروند." />
    </template>

    <!-- ======================= المان‌ها ======================= -->
    <template v-else-if="kind === 'element'">
      <div class="li-type"><LIcon :name="target.type" :size="18" /><b>{{ def?.label }}</b><small>{{ def?.hint }}</small></div>

      <!-- کاور -->
      <template v-if="target.type === 'cover'">
        <LField label="تصاویر کاور" hint="بیش از یک تصویر بگذارید تا به‌صورت خودکار اسلاید شوند.">
          <div class="li-slides">
            <div v-for="(slide, i) in p.slides" :key="slide.url + i" class="li-slide">
              <img :src="slide.url" alt="">
              <div>
                <button type="button" :disabled="i === 0" aria-label="جلوتر" @click="moveItem(p.slides, i, -1)"><LIcon name="up" :size="14" /></button>
                <button type="button" :disabled="i === p.slides.length - 1" aria-label="عقب‌تر" @click="moveItem(p.slides, i, 1)"><LIcon name="down" :size="14" /></button>
                <button type="button" class="danger" aria-label="حذف" @click="p.slides.splice(i, 1)"><LIcon name="trash" :size="14" /></button>
              </div>
            </div>
          </div>
          <UploadField model-value="" kind="image" :page-id="page.id" label="افزودن تصویر کاور" @update:model-value="(url) => url && p.slides.push({ url })" />
        </LField>

        <!-- قاب‌بندی کاور: فیت / زوم / پن — همیشه بعد از آپلود در دسترس و لمسی برای موبایل -->
        <section v-if="p.slides?.length" class="li-frame" aria-label="تنظیم قاب تصویر کاور">
          <header class="li-frame__head">
            <b>فیت تصویر کاور</b>
            <small>با پیش‌نمایش زنده، قاب را برای موبایل تنظیم کنید.</small>
          </header>
          <div class="li-frame__preview" :style="{ '--h': `${Math.min(220, Number(p.height || 420) * 0.42)}px` }">
            <img
              :src="p.slides[0].url"
              alt=""
              :style="{
                objectFit: p.fit || 'cover',
                objectPosition: `${Number(p.focusX ?? 50)}% ${Number(p.focusY ?? 50)}%`,
                transform: `scale(${Math.max(1, Math.min(2.2, Number(p.zoom || 100) / 100))})`,
              }"
            >
          </div>
          <LField label="حالت فیت">
            <SegField v-model="p.fit" :options="[{ value: 'cover', label: 'پرکردن قاب' }, { value: 'contain', label: 'نمایش کامل' }]" />
          </LField>
          <LField label="بزرگ‌نمایی (زوم)">
            <RangeField :model-value="Number(p.zoom || 100)" :min="100" :max="200" :step="5" unit="٪" @update:model-value="(v) => (p.zoom = v)" />
          </LField>
          <LField label="جابه‌جایی افقی (پن)">
            <RangeField :model-value="Number(p.focusX ?? 50)" :min="0" :max="100" unit="٪" @update:model-value="(v) => (p.focusX = v)" />
          </LField>
          <LField label="جابه‌جایی عمودی (پن)">
            <RangeField :model-value="Number(p.focusY ?? 50)" :min="0" :max="100" unit="٪" @update:model-value="(v) => (p.focusY = v)" />
          </LField>
          <div class="li-frame__pad" role="group" aria-label="نقطهٔ تمرکز سریع">
            <button
              v-for="spot in focusSpots"
              :key="`${spot.x}-${spot.y}`"
              type="button"
              :class="{ on: Number(p.focusX ?? 50) === spot.x && Number(p.focusY ?? 50) === spot.y }"
              :title="spot.label"
              @click="p.focusX = spot.x; p.focusY = spot.y"
            ></button>
          </div>
          <button type="button" class="li-frame__reset" @click="resetCoverFrame">بازنشانی قاب</button>
        </section>

        <LField v-if="p.slides.length > 1" label="فاصلهٔ جابه‌جایی اسلایدها"><RangeField v-model="p.interval" :min="2" :max="15" unit="ثانیه" /></LField>
        <LField label="ارتفاع کاور"><RangeField v-model="p.height" :min="200" :max="760" :step="10" unit="px" /></LField>
        <LField label="تیرگی روی تصویر" hint="برای خوانایی بهتر تیتر روی عکس‌های روشن."><RangeField :model-value="Math.round((p.overlay || 0) * 100)" :min="0" :max="85" unit="٪" @update:model-value="(v) => (p.overlay = v / 100)" /></LField>
        <LField label="گردی پایین کاور"><RangeField v-model="p.bottomRadius" :min="0" :max="60" unit="px" /></LField>
        <div class="li-sep"></div>
        <LField label="تیتر روی کاور"><textarea v-model="p.title" class="li-input" rows="2"></textarea></LField>
        <LField label="زیرتیتر"><textarea v-model="p.subtitle" class="li-input" rows="2"></textarea></LField>
        <LField label="رنگ متن"><ColorField v-model="p.titleColor" :colors="['#ffffff', '#0f172a', '#fde68a', '#bfdbfe', '#fbcfe8']" /></LField>
        <LField label="اندازهٔ تیتر"><RangeField v-model="p.titleSize" :min="16" :max="48" unit="px" /></LField>
        <LField label="فونت"><SegField v-model="p.font" :options="FONTS" /></LField>
        <LField label="چینش افقی"><SegField v-model="p.align" :options="alignOptions3" /></LField>
        <LField label="جای متن"><SegField v-model="p.vAlign" :options="[{ value: 'start', label: 'بالا' }, { value: 'center', label: 'وسط' }, { value: 'end', label: 'پایین' }]" /></LField>
      </template>

      <!-- متن -->
      <template v-else-if="target.type === 'text'">
        <LField label="نوع متن"><SegField v-model="p.variant" :options="[{ value: 'h1', label: 'تیتر ۱' }, { value: 'h2', label: 'تیتر ۲' }, { value: 'h3', label: 'تیتر ۳' }, { value: 'p', label: 'پاراگراف' }]" @update:model-value="onVariant" /></LField>
        <LField label="متن"><textarea v-model="p.text" class="li-input" rows="6"></textarea></LField>
        <LField label="چینش"><SegField v-model="p.align" :options="alignOptions4" /></LField>
        <LField label="اندازهٔ فونت"><RangeField v-model="p.size" :min="11" :max="44" unit="px" /></LField>
        <LField label="ضخامت"><SegField v-model="p.weight" :options="[{ value: 400, label: 'معمولی' }, { value: 600, label: 'نیمه‌پررنگ' }, { value: 800, label: 'پررنگ' }]" /></LField>
        <LField label="فونت"><SegField v-model="p.font" :options="FONTS" /></LField>
        <LField label="رنگ متن"><ColorField v-model="p.color" allow-empty /></LField>
      </template>

      <!-- عکس -->
      <template v-else-if="target.type === 'image'">
        <LField label="عکس"><UploadField v-model="p.url" kind="image" :page-id="page.id" /></LField>
        <LField label="نسبت قاب"><SegField v-model="p.ratio" :options="ratioOptions" /></LField>
        <LField v-if="p.ratio !== 'auto'" label="فیت تصویر"><SegField v-model="p.fit" :options="[{ value: 'cover', label: 'پرکردن' }, { value: 'contain', label: 'کامل' }]" /></LField>
        <LField label="گردی گوشه" hint="برای گوشهٔ تیز روی صفر بگذارید."><RangeField v-model="p.radius" :min="0" :max="48" unit="px" /></LField>
        <ToggleField v-model="p.shadow" label="سایهٔ ملایم" />
        <LField label="متن جایگزین (alt)"><input v-model="p.alt" class="li-input" type="text"></LField>
        <LField label="لینک هنگام لمس (اختیاری)"><input v-model.trim="p.link" class="li-input" type="url" dir="ltr" placeholder="https://"></LField>
      </template>

      <!-- ویدیو -->
      <template v-else-if="target.type === 'video'">
        <LField label="منبع ویدیو"><SegField v-model="p.source" :options="[{ value: 'upload', label: 'آپلود فایل' }, { value: 'link', label: 'لینک آپارات / یوتیوب' }]" /></LField>
        <LField v-if="p.source === 'upload'" label="فایل ویدیو" :hint="`حداکثر ${mb(context.max_bytes?.video)} مگابایت. برای سرعت بهتر، ویدیو را فشرده یا در آپارات بارگذاری کنید.`"><UploadField v-model="p.url" kind="video" :page-id="page.id" /></LField>
        <LField v-else label="لینک ویدیو"><input v-model.trim="p.link" class="li-input" type="url" dir="ltr" placeholder="https://www.aparat.com/v/..."><small v-if="p.link && !embedOk" class="li-warn">این لینک شناخته نشد. لینک صفحهٔ ویدیو در آپارات یا یوتیوب را وارد کنید.</small></LField>
        <LField label="نسبت قاب"><SegField v-model="p.ratio" :options="[{ value: '16/9', label: 'افقی' }, { value: '1/1', label: 'مربع' }, { value: '9/16', label: 'عمودی' }]" /></LField>
        <ToggleField :model-value="p.autoplay" label="پخش خودکار" hint="با باز شدن صفحه، ویدیو بی‌صدا پخش می‌شود (محدودیت مرورگرهای موبایل)." @update:model-value="(v) => setAutoplay(v)" />
        <ToggleField v-if="p.source === 'upload'" v-model="p.loop" label="تکرار پخش" />
        <LField label="گردی گوشه"><RangeField v-model="p.radius" :min="0" :max="40" unit="px" /></LField>
      </template>

      <!-- قبل و بعد -->
      <template v-else-if="target.type === 'beforeAfter'">
        <div class="li-two">
          <LField label="عکس قبل"><UploadField v-model="p.before" kind="image" :page-id="page.id" label="عکس قبل" :crop-ratio="p.ratio || '4/5'" /></LField>
          <LField label="عکس بعد"><UploadField v-model="p.after" kind="image" :page-id="page.id" label="عکس بعد" :crop-ratio="p.ratio || '4/5'" /></LField>
        </div>
        <LField label="جهت مقایسه" hint="چپ–راست: خط عمودی کشیده می‌شود. بالا–پایین: خط افقی."><SegField v-model="p.layout" :options="[{ value: 'horizontal', label: 'چپ – راست' }, { value: 'vertical', label: 'بالا – پایین' }]" /></LField>
        <LField label="نسبت قاب" hint="اگر نسبت را بعد از بارگذاری عوض کردید، قاب هر دو عکس را دوباره تنظیم کنید."><SegField v-model="p.ratio" :options="ratioOptions.filter((o) => o.value !== 'auto')" /></LField>
        <LField label="فیت تصاویر"><SegField v-model="p.fit" :options="[{ value: 'cover', label: 'پرکردن' }, { value: 'contain', label: 'کامل' }]" /></LField>
        <LField label="جای شروع خط"><RangeField v-model="p.start" :min="5" :max="95" unit="٪" /></LField>
        <div class="li-two">
          <LField label="برچسب قبل"><input v-model="p.beforeLabel" class="li-input" type="text"></LField>
          <LField label="برچسب بعد"><input v-model="p.afterLabel" class="li-input" type="text"></LField>
        </div>
        <ToggleField v-model="p.zoom" label="امکان بزرگ‌نمایی" hint="مشتری می‌تواند عکس‌ها را تمام‌صفحه و بزرگ ببیند." />
        <LField label="گردی گوشه"><RangeField v-model="p.radius" :min="0" :max="40" unit="px" /></LField>
      </template>

      <!-- صدا -->
      <template v-else-if="target.type === 'audio'">
        <LField label="فایل صوتی"><UploadField v-model="p.url" kind="audio" :page-id="page.id" /></LField>
        <LField label="عنوان"><input v-model="p.title" class="li-input" type="text"></LField>
        <LField label="توضیح کوتاه"><input v-model="p.subtitle" class="li-input" type="text"></LField>
        <ToggleField :model-value="p.autoplay" label="پخش خودکار" hint="مرورگر صدای خودکار را بعد از اولین لمس صفحه پخش می‌کند." @update:model-value="(v) => setAutoplay(v)" />
        <LField label="رنگ"><ColorField v-model="p.color" /></LField>
      </template>

      <!-- دکمه -->
      <template v-else-if="target.type === 'button'">
        <LField label="متن دکمه"><input v-model="p.text" class="li-input" type="text"></LField>
        <LField label="عملکرد"><SegField v-model="p.action" :options="[{ value: 'form', label: 'فرم مشتری' }, { value: 'link', label: 'لینک' }, { value: 'call', label: 'تماس' }]" /></LField>
        <LField v-if="p.action === 'link'" label="لینک مقصد"><input v-model.trim="p.link" class="li-input" type="url" dir="ltr" placeholder="https://"></LField>
        <template v-if="p.action === 'form'">
          <LField label="عنوان فرم"><input v-model="p.formTitle" class="li-input" type="text"></LField>
          <LField label="توضیح فرم"><textarea v-model="p.formNote" class="li-input" rows="2"></textarea></LField>
          <ToggleField :model-value="p.askPhoto !== false" label="درخواست عکس از مشتری" hint="مشتری می‌تواند عکس ناحیهٔ مورد نظر را بفرستد." @update:model-value="setAskPhoto" />
          <LField v-if="p.askPhoto !== false" label="حداکثر تعداد عکس" hint="مشتری حداکثر همین تعداد عکس می‌فرستد. پیش‌فرض ۳ است.">
            <RangeField :model-value="photoMaxCount" :min="1" :max="10" unit="عکس" @update:model-value="(v) => (p.photoMaxCount = v)" />
          </LField>
          <ToggleField :model-value="!!p.askMessage" label="فیلد توضیحات" @update:model-value="(v) => (p.askMessage = !!v)" />
        </template>
        <ToggleField v-model="p.floating" label="دکمهٔ شناور پایین صفحه" hint="دکمه همیشه پایین صفحه می‌ماند (فقط اولین دکمهٔ شناور نمایش داده می‌شود)." />
        <LField label="رنگ دکمه"><ColorField v-model="p.color" /></LField>
        <LField label="رنگ متن"><ColorField v-model="p.textColor" :colors="['#ffffff', '#0f172a', '#2563eb']" /></LField>
        <LField label="اندازه"><SegField v-model="p.size" :options="[{ value: 'sm', label: 'کوچک' }, { value: 'md', label: 'متوسط' }, { value: 'lg', label: 'بزرگ' }]" /></LField>
        <ToggleField v-model="p.full" label="تمام‌عرض" />
        <LField label="گردی گوشه"><RangeField v-model="p.radius" :min="0" :max="30" unit="px" /></LField>
      </template>

      <!-- تخفیف -->
      <template v-else-if="target.type === 'discount'">
        <LField label="قالب">
          <div class="li-templates">
            <button v-for="t in DISCOUNT_TEMPLATES" :key="t.key" type="button" :class="{ on: p.template === t.key }" @click="p.template = t.key">
              <i :class="`tpl-${t.key}`" :style="{ '--c': p.color }"></i><span>{{ t.label }}</span>
            </button>
          </div>
        </LField>
        <LField label="رنگ"><ColorField v-model="p.color" /></LField>
        <LField label="برچسب"><input v-model="p.badge" class="li-input" type="text"></LField>
        <LField label="عنوان"><input v-model="p.title" class="li-input" type="text"></LField>
        <LField label="توضیح"><input v-model="p.subtitle" class="li-input" type="text"></LField>
        <div class="li-two">
          <LField label="قیمت قبل (خط‌خورده)"><input v-model.number="p.oldPrice" class="li-input" type="number" inputmode="numeric" dir="ltr"></LField>
          <LField label="قیمت با تخفیف"><input v-model.number="p.newPrice" class="li-input" type="number" inputmode="numeric" dir="ltr"></LField>
        </div>
        <LField label="واحد"><SegField v-model="p.unit" :options="[{ value: 'تومان', label: 'تومان' }, { value: 'ریال', label: 'ریال' }]" /></LField>
        <div class="li-sep"></div>
        <ToggleField v-model="p.showTimer" label="تایمر شمارش معکوس" hint="با رسیدن به صفر تایمر خودکار پنهان می‌شود." />
        <template v-if="p.showTimer">
          <LField label="پایان تخفیف">
            <date-picker v-model="endsAtModel" type="datetime" format="YYYY-MM-DD HH:mm" display-format="jYYYY/jMM/jDD HH:mm" input-class="li-input" placeholder="انتخاب تاریخ و ساعت" auto-submit />
            <div class="li-quick">
              <button type="button" @click="quickEnd(1)">۲۴ ساعت</button>
              <button type="button" @click="quickEnd(3)">۳ روز</button>
              <button type="button" @click="quickEnd(7)">۷ روز</button>
              <button type="button" @click="quickEnd(30)">۱ ماه</button>
            </div>
            <small v-if="p.endsAt && endsPassed" class="li-warn">این زمان گذشته است؛ تایمر نمایش داده نمی‌شود.</small>
          </LField>
        </template>
      </template>

      <!-- گردونه -->
      <template v-else-if="target.type === 'wheel'">
        <LField label="عنوان"><input v-model="p.title" class="li-input" type="text"></LField>
        <LField label="زیرعنوان"><input v-model="p.subtitle" class="li-input" type="text"></LField>
        <LField label="متن دکمه"><input v-model="p.buttonText" class="li-input" type="text"></LField>
        <LField label="طرح گردونه" hint="ظاهر قاب، حاشیه، چراغ‌ها و نشانگر. رنگ اصلی و رنگ بخش‌ها همچنان قابل تغییر است.">
          <div class="li-wthemes">
            <button v-for="t in wheelThemes" :key="t.key" type="button" class="li-wtheme" :class="{ on: (p.theme || 'classic') === t.key }" @click="pickWheelTheme(t)">
              <span class="li-wtheme__pv"><WheelEl :p="{ ...p, theme: t.key, color: (p.theme || 'classic') === t.key ? p.color : t.color }" preview /></span>
              <b>{{ t.label }}</b>
            </button>
          </div>
          <button v-if="currentWheelTheme.palette" type="button" class="li-add" @click="applyWheelPalette"><LIcon name="sparkle" :size="15" /> رنگ‌بندی پیشنهادی این طرح برای بخش‌ها</button>
        </LField>
        <LField label="رنگ اصلی"><ColorField v-model="p.color" /></LField>
        <LField label="بخش‌های گردونه" hint="«شانس» یعنی احتمال نسبی هر بخش؛ عدد بزرگ‌تر = احتمال بیشتر. بخش «پوچ» کد تخفیف نمی‌دهد. شانس‌ها به مشتری نشان داده نمی‌شود.">
          <div class="li-segs">
            <div v-for="(seg, i) in p.segments" :key="i" class="li-seg">
              <label class="li-seg__color" :style="{ background: seg.color }"><input type="color" :value="seg.color" @input="seg.color = $event.target.value"></label>
              <input v-model="seg.label" class="li-input" type="text" placeholder="متن بخش" @change="isEmptySegment({ label: seg.label }) && (seg.empty = true)">
              <input v-model.number="seg.weight" class="li-input li-seg__w" type="number" min="0" inputmode="numeric" title="شانس">
              <button type="button" class="li-seg__empty" :class="{ on: seg.empty }" title="پوچ" @click="seg.empty = !seg.empty">پوچ</button>
              <button type="button" class="li-icon-btn danger" :disabled="p.segments.length <= 2" aria-label="حذف" @click="p.segments.splice(i, 1)"><LIcon name="trash" :size="14" /></button>
              <label v-if="!seg.empty" class="li-seg__valid" title="از روز برنده‌شدن حساب می‌شود؛ ۰ یعنی بدون انقضا">
                <span>مدت اعتبار جایزه</span>
                <input v-model.number="seg.validDays" class="li-input" type="number" min="0" max="3650" inputmode="numeric" placeholder="0">
                <span>روز</span>
                <small>{{ Number(seg.validDays) > 0 ? '' : 'بدون انقضا' }}</small>
              </label>
            </div>
          </div>
          <button v-if="p.segments.length < 12" type="button" class="li-add" @click="p.segments.push({ label: 'جایزه', weight: 10, empty: false, color: '#0ea5e9', validDays: 30 })"><LIcon name="plus" :size="15" /> افزودن بخش</button>
        </LField>
        <button type="button" class="li-link-btn" @click="$emit('open-winners')"><LIcon name="trophy" :size="16" /> لیست برنده‌ها و جست‌وجوی کد</button>
      </template>

      <!-- آکاردئون -->
      <template v-else-if="target.type === 'accordion'">
        <LField label="عنوان بخش"><input v-model="p.title" class="li-input" type="text"></LField>
        <LField label="رنگ"><ColorField v-model="p.color" /></LField>
        <ToggleField v-model="p.firstOpen" label="اولین سؤال باز باشد" />
        <LField label="سؤال‌ها و پاسخ‌ها">
          <draggable v-model="p.items" :item-key="objKey" handle=".li-qa__drag" :animation="180" class="li-qas">
            <template #item="{ element: item, index: i }">
              <div class="li-qa">
                <div class="li-qa__head">
                  <span class="li-qa__drag"><LIcon name="drag" :size="16" /></span>
                  <b>سؤال {{ (i + 1).toLocaleString('fa-IR') }}</b>
                  <button type="button" class="li-icon-btn danger" aria-label="حذف" @click="p.items.splice(i, 1)"><LIcon name="trash" :size="14" /></button>
                </div>
                <input v-model="item.q" class="li-input" type="text" placeholder="سؤال">
                <textarea v-model="item.a" class="li-input" rows="2" placeholder="پاسخ"></textarea>
              </div>
            </template>
          </draggable>
          <button type="button" class="li-add" @click="p.items.push({ q: '', a: '' })"><LIcon name="plus" :size="15" /> افزودن سؤال</button>
        </LField>
      </template>

      <!-- آیکن و متن -->
      <template v-else-if="target.type === 'features'">
        <LField label="عنوان"><input v-model="p.title" class="li-input" type="text"></LField>
        <LField label="تعداد ستون"><SegField v-model="p.columns" :options="[{ value: 1, label: '۱' }, { value: 2, label: '۲' }, { value: 3, label: '۳' }]" /></LField>
        <LField label="رنگ آیکن‌ها"><ColorField v-model="p.color" /></LField>
        <LField label="علامت‌های ساده" hint="تیک، نقطه، خط یا فلش را انتخاب کنید و متن دلخواه بنویسید.">
          <div class="li-checks">
            <div v-for="item in featureMarkItems" :key="item.key" class="li-check" :class="{ on: item.enabled }">
              <label><input v-model="item.enabled" type="checkbox"><LIcon :name="item.key" :size="17" /></label>
              <input v-model="item.text" class="li-input" type="text" :disabled="!item.enabled" placeholder="متن کنار علامت">
            </div>
          </div>
        </LField>
        <LField label="آیکن‌های امکانات" hint="آیکن‌های آمادهٔ مرکز؛ متن هر کدام را می‌توانید عوض کنید.">
          <div class="li-checks">
            <div v-for="item in featureFacilityItems" :key="item.key" class="li-check" :class="{ on: item.enabled }">
              <label><input v-model="item.enabled" type="checkbox"><LIcon :name="item.key" :size="17" /></label>
              <input v-model="item.text" class="li-input" type="text" :disabled="!item.enabled" placeholder="متن کنار آیکن">
            </div>
          </div>
        </LField>
      </template>

      <!-- شبکه‌های اجتماعی -->
      <template v-else-if="target.type === 'social'">
        <LField label="عنوان"><input v-model="p.title" class="li-input" type="text"></LField>
        <LField label="نمایش"><SegField v-model="p.style" :options="[{ value: 'grid', label: 'کارت با نام' }, { value: 'row', label: 'فقط آیکن' }]" /></LField>
        <div class="li-checks">
          <div v-for="s in SOCIALS" :key="s.key" class="li-check col" :class="{ on: p.items[s.key]?.enabled }">
            <label><input v-model="ensureSocial(s.key).enabled" type="checkbox"><LIcon :name="s.key" :size="17" :style="{ color: s.color }" /><span>{{ s.label }}</span></label>
            <input v-if="p.items[s.key]?.enabled" v-model.trim="p.items[s.key].link" class="li-input" type="text" dir="ltr" :placeholder="s.placeholder">
          </div>
        </div>
      </template>

      <!-- لوکیشن -->
      <template v-else-if="target.type === 'location'">
        <LField label="عنوان"><input v-model="p.title" class="li-input" type="text"></LField>
        <LField label="موقعیت روی نقشه" hint="روی نقشه لمس کنید تا نشانگر جابه‌جا شود.">
          <div ref="pickMap" class="li-map"></div>
          <div class="li-quick">
            <button v-if="context.clinic_latitude" type="button" @click="useClinicLocation">موقعیت ثبت‌شدهٔ مرکز</button>
            <button type="button" @click="useMyLocation">موقعیت فعلی من</button>
          </div>
        </LField>
        <LField label="آدرس متنی"><textarea v-model="p.address" class="li-input" rows="2"></textarea></LField>
        <LField label="ارتفاع نقشه"><RangeField v-model="p.height" :min="140" :max="420" :step="10" unit="px" /></LField>
        <LField label="بزرگ‌نمایی"><RangeField v-model="p.zoom" :min="10" :max="18" /></LField>
      </template>

      <!-- وقت‌دهی -->
      <template v-else-if="target.type === 'booking'">
        <div v-if="!context.booking_enabled" class="li-locked">
          <LIcon name="info" :size="18" />
          <span>ماژول «وقت‌دهی آنلاین» برای کلینیک فعال نیست؛ این المان در صفحه خاکستری و غیرفعال نمایش داده می‌شود.</span>
          <button type="button" @click="$emit('open-store', 'booking')">خرید / فعال‌سازی ماژول</button>
        </div>
        <fieldset :disabled="!context.booking_enabled" class="li-fieldset">
          <LField label="عنوان"><input v-model="p.title" class="li-input" type="text"></LField>
          <LField label="توضیح"><textarea v-model="p.note" class="li-input" rows="2"></textarea></LField>
          <LField label="متن دکمه"><input v-model="p.buttonText" class="li-input" type="text"></LField>
          <LField label="رنگ"><ColorField v-model="p.color" /></LField>
        </fieldset>
      </template>
    </template>
  </div>
</template>

<script>
import draggable from 'vuedraggable'
import DatePicker from 'vue3-persian-datetime-picker'
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import Swal from 'sweetalert2'
import LIcon from './LIcon.vue'
import WheelEl from './elements/WheelEl.vue'
import { WHEEL_THEMES, wheelTheme } from './elements/wheelThemes.js'
import LField from './controls/Field.vue'
import ColorField from './controls/ColorField.vue'
import RangeField from './controls/RangeField.vue'
import SegField from './controls/SegField.vue'
import ToggleField from './controls/ToggleField.vue'
import UploadField from './controls/UploadField.vue'
import { DISCOUNT_TEMPLATES, FEATURE_ICONS, FONTS, SOCIALS, elementDef, isEmptySegment, landingUrl, leadPhotoMaxCount, syncFeatureItems, videoEmbed } from './schema'

export default {
  name: 'LandingInspector',
  components: { draggable, DatePicker, LIcon, WheelEl, LField, ColorField, RangeField, SegField, ToggleField, UploadField },
  props: {
    kind: { type: String, required: true }, // page | container | element
    target: { type: Object, default: null },
    page: { type: Object, required: true },
    context: { type: Object, default: () => ({}) },
    allElements: { type: Array, default: () => [] },
  },
  emits: ['copy-link', 'open-winners', 'open-store', 'set-layout'],
  data: () => ({
    DISCOUNT_TEMPLATES,
    FONTS,
    SOCIALS,
    pickMap: null,
    pickMarker: null,
    focusSpots: [
      { x: 0, y: 0, label: 'بالا راست' }, { x: 50, y: 0, label: 'بالا' }, { x: 100, y: 0, label: 'بالا چپ' },
      { x: 0, y: 50, label: 'راست' }, { x: 50, y: 50, label: 'وسط' }, { x: 100, y: 50, label: 'چپ' },
      { x: 0, y: 100, label: 'پایین راست' }, { x: 50, y: 100, label: 'پایین' }, { x: 100, y: 100, label: 'پایین چپ' },
    ],
  }),
  computed: {
    wheelThemes() { return WHEEL_THEMES },
    currentWheelTheme() { return wheelTheme(this.p?.theme) },
    settings() { return this.page.settings },
    p() { return this.target?.props || {} },
    def() { return this.target ? elementDef(this.target.type) : null },
    shortUrl() { return landingUrl(this.page.slug).replace(/^https?:\/\//, '') },
    usagePercent() { return Math.min(100, Math.round(((this.page.media_bytes || 0) * 100) / (this.page.media_limit_bytes || 1))) },
    embedOk() { return !!videoEmbed(this.p.link) },
    endsPassed() { return Date.parse(this.p.endsAt) <= Date.now() },
    endsAtModel: {
      get() { return this.p.endsAt ? this.p.endsAt.replace('T', ' ').slice(0, 16) : '' },
      set(v) { this.p.endsAt = v ? String(v).trim().replace(' ', 'T') : '' },
    },
    alignOptions3() { return [{ value: 'right', label: 'راست' }, { value: 'center', label: 'وسط' }, { value: 'left', label: 'چپ' }] },
    alignOptions4() { return [{ value: 'right', label: 'راست‌چین' }, { value: 'center', label: 'وسط' }, { value: 'left', label: 'چپ‌چین' }, { value: 'justify', label: 'تراز' }] },
    ratioOptions() { return [{ value: 'auto', label: 'اصلی' }, { value: '1/1', label: '۱:۱' }, { value: '4/5', label: '۴:۵' }, { value: '4/3', label: '۴:۳' }, { value: '16/9', label: '۱۶:۹' }] },
    featureCatalogByKey() {
      return Object.fromEntries(FEATURE_ICONS.map((f) => [f.key, f]))
    },
    featureMarkItems() {
      return (this.p.items || []).filter((item) => this.featureCatalogByKey[item.key]?.group === 'mark')
    },
    featureFacilityItems() {
      return (this.p.items || []).filter((item) => this.featureCatalogByKey[item.key]?.group !== 'mark')
    },
    photoMaxCount() { return leadPhotoMaxCount(this.p) || 3 },
  },
  watch: {
    target: {
      immediate: true,
      handler(val) {
        if (val?.type === 'features' && val.props) {
          val.props.items = syncFeatureItems(val.props.items)
        }
        this.$nextTick(this.initPickMap)
      },
    },
  },
  mounted() { this.initPickMap() },
  beforeUnmount() { this.pickMap?.remove() },
  methods: {
    clearStoredPassword() {
      this.page.clearPassword = true
      this.page.passwordDraft = ''
      this.page.has_password = false
      this.page.password_protected = false
    },
    pickWheelTheme(t) {
      this.p.theme = t.key
      this.p.color = t.color
    },
    applyWheelPalette() {
      const palette = this.currentWheelTheme.palette
      if (!palette) return
      this.p.segments.forEach((seg, i) => { seg.color = palette[i % palette.length] })
    },
    isEmptySegment,
    setAskPhoto(v) {
      this.p.askPhoto = !!v
      if (v && !(Number(this.p.photoMaxCount) > 0)) this.p.photoMaxCount = 3
    },
    objKey(item) {
      if (!this._keys) this._keys = new WeakMap()
      if (!this._keys.has(item)) this._keys.set(item, `k${(this._seq = (this._seq || 0) + 1)}`)
      return this._keys.get(item)
    },
    mb(bytes) { return (Number(bytes || 0) / 1024 / 1024).toLocaleString('fa-IR', { maximumFractionDigits: 1 }) },
    moveItem(list, i, dir) {
      const j = i + dir
      if (j < 0 || j >= list.length) return
      const [item] = list.splice(i, 1)
      list.splice(j, 0, item)
    },
    resetCoverFrame() {
      this.p.fit = 'cover'
      this.p.focusX = 50
      this.p.focusY = 50
      this.p.zoom = 100
    },
    setLayout(layout) { this.$emit('set-layout', layout) },
    onVariant(v) {
      const sizes = { h1: 28, h2: 22, h3: 18, p: 15 }
      this.p.size = sizes[v] || 15
      this.p.weight = v === 'p' ? 400 : 800
    },
    quickEnd(days) {
      const d = new Date(Date.now() + days * 86400000)
      const pad = (n) => String(n).padStart(2, '0')
      this.p.endsAt = `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`
    },
    ensureSocial(key) {
      if (!this.p.items[key]) this.p.items[key] = { enabled: false, link: '' }
      return this.p.items[key]
    },
    async setAutoplay(value) {
      if (value) {
        const other = this.allElements.find((e) => e.id !== this.target.id && ['video', 'audio'].includes(e.type) && e.props?.autoplay)
        if (other) {
          const res = await Swal.fire({
            icon: 'warning',
            title: 'تداخل پخش خودکار',
            text: `«${other.type === 'video' ? 'ویدیو' : 'صدا'}» دیگری هم پخش خودکار دارد و هم‌زمان پخش شدن آن‌ها آزاردهنده است. پخش خودکار آن خاموش شود؟`,
            showCancelButton: true,
            confirmButtonText: 'بله، آن را خاموش کن',
            cancelButtonText: 'انصراف',
            confirmButtonColor: '#2563eb',
            reverseButtons: true,
          })
          if (!res.isConfirmed) return
          other.props.autoplay = false
        }
      }
      this.p.autoplay = value
    },
    initPickMap() {
      this.pickMap?.remove()
      this.pickMap = null
      if (this.kind !== 'element' || this.target?.type !== 'location' || !this.$refs.pickMap) return
      const lat = Number(this.p.lat) || 35.6997
      const lng = Number(this.p.lng) || 51.338
      this.pickMap = L.map(this.$refs.pickMap, { attributionControl: false }).setView([lat, lng], Number(this.p.zoom) || 15)
      L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19 }).addTo(this.pickMap)
      this.pickMarker = L.circleMarker([lat, lng], { radius: 10, color: '#fff', weight: 3, fillColor: '#e11d48', fillOpacity: 1 }).addTo(this.pickMap)
      this.pickMap.on('click', (e) => this.setLocation(e.latlng.lat, e.latlng.lng, false))
      setTimeout(() => this.pickMap?.invalidateSize(), 150)
    },
    setLocation(lat, lng, pan = true) {
      this.p.lat = Number(lat.toFixed(6))
      this.p.lng = Number(lng.toFixed(6))
      this.pickMarker?.setLatLng([this.p.lat, this.p.lng])
      if (pan) this.pickMap?.setView([this.p.lat, this.p.lng], this.pickMap.getZoom())
    },
    useClinicLocation() {
      this.setLocation(Number(this.context.clinic_latitude), Number(this.context.clinic_longitude))
      if (!this.p.address && this.context.clinic_address) this.p.address = this.context.clinic_address
    },
    useMyLocation() {
      navigator.geolocation?.getCurrentPosition(
        (pos) => this.setLocation(pos.coords.latitude, pos.coords.longitude),
        () => Swal.fire({ icon: 'info', text: 'دسترسی به موقعیت مکانی داده نشد.', confirmButtonText: 'باشه' }),
        { enableHighAccuracy: true, timeout: 8000 },
      )
    },
  },
}
</script>

<style scoped>
.li { display: grid; gap: 16px; padding-bottom: 12px; }
.li-input { box-sizing: border-box; width: 100%; border: 1px solid var(--le-border, #e2e8f0); border-radius: 11px; padding: 9px 11px; background: var(--le-input, #fff); color: var(--le-text, #0f172a); font: inherit; font-size: 13.5px; resize: vertical; }
.li-input:focus { outline: 2px solid #bfdbfe; border-color: #93c5fd; }
.li-input:disabled { opacity: .5; }
:deep(.li-input) { box-sizing: border-box; width: 100%; border: 1px solid var(--le-border, #e2e8f0); border-radius: 11px; padding: 9px 11px; background: var(--le-input, #fff); color: var(--le-text, #0f172a); font: inherit; font-size: 13.5px; }
.li-sep { height: 1px; background: var(--le-border, #e2e8f0); }
.li-two { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; align-items: start; }
.li-type { display: grid; grid-template-columns: auto 1fr; gap: 2px 8px; align-items: center; padding: 10px 12px; border-radius: 14px; background: #eff6ff; color: #1d4ed8; }
.li-type b { font-size: 14px; }
.li-type small { grid-column: 1 / -1; font-size: 11.5px; color: #475569; line-height: 1.8; }
.li-chip { display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; border-radius: 99px; background: var(--le-soft, #f1f5f9); font-size: 12.5px; color: var(--le-muted, #475569); }
.li-link { display: flex; align-items: center; gap: 8px; padding: 6px 6px 6px 10px; border-radius: 12px; background: var(--le-soft, #f1f5f9); }
.li-link b { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace !important; flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 13px; text-align: left; }
.li-link button, .li-quick button, .li-link-btn, .li-locked button { display: inline-flex; align-items: center; gap: 5px; border: 0; border-radius: 9px; padding: 7px 11px; background: var(--le-card, #fff); color: #2563eb; font: inherit; font-size: 12px; font-weight: 700; cursor: pointer; box-shadow: 0 1px 3px rgba(15,23,42,.08); }
.li-quick { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
.li-quick button { background: var(--le-soft, #f1f5f9); box-shadow: none; }
.li-link-btn { justify-content: center; padding: 11px; background: #eff6ff; }
.li-warn { display: block; margin-top: 6px; color: #b45309; font-size: 11.5px; line-height: 1.8; }
.li-usage { display: grid; gap: 6px; padding: 12px; border-radius: 12px; background: var(--le-soft, #f1f5f9); font-size: 12px; color: var(--le-muted, #475569); }
.li-usage__bar { height: 6px; border-radius: 99px; background: var(--le-border, #e2e8f0); overflow: hidden; }
.li-usage__bar i { display: block; height: 100%; border-radius: 99px; }
.li-slides { display: grid; grid-template-columns: repeat(auto-fill, minmax(96px, 1fr)); gap: 8px; margin-bottom: 8px; }
.li-slide { position: relative; border-radius: 10px; overflow: hidden; aspect-ratio: 4/3; background: #e2e8f0; }
.li-slide img { width: 100%; height: 100%; object-fit: cover; }
.li-frame { display: grid; gap: 12px; padding: 12px; border: 1px solid #bfdbfe; border-radius: 16px; background: linear-gradient(180deg, #f8fbff, #eff6ff); box-shadow: 0 10px 24px rgba(37, 99, 235, .08); }
.li-frame__head { display: grid; gap: 2px; }
.li-frame__head b { font-size: 14px; color: #1d4ed8; }
.li-frame__head small { font-size: 11.5px; color: #475569; line-height: 1.7; }
.li-frame__preview { position: relative; height: var(--h, 160px); overflow: hidden; border-radius: 14px; background: #0f172a; }
.li-frame__preview img { width: 100%; height: 100%; display: block; transform-origin: center center; }
.li-frame__pad { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; padding: 4px; }
.li-frame__pad button { min-height: 44px; border: 1.5px solid #cbd5e1; border-radius: 12px; background: #fff; cursor: pointer; }
.li-frame__pad button.on { border-color: #2563eb; background: #dbeafe; box-shadow: inset 0 0 0 2px rgba(37, 99, 235, .2); }
.li-frame__reset { min-height: 42px; border: 0; border-radius: 12px; background: #fff; color: #1d4ed8; font: inherit; font-size: 12.5px; font-weight: 800; cursor: pointer; box-shadow: 0 1px 3px rgba(15, 23, 42, .08); }
@media (max-width: 720px) {
  .li-frame { position: sticky; top: 0; z-index: 3; margin: 0 -2px; }
  .li-frame__pad button { min-height: 48px; }
}
.li-slide div { position: absolute; inset: auto 4px 4px 4px; display: flex; gap: 3px; justify-content: center; }
.li-slide button, .li-icon-btn { width: 26px; height: 26px; border: 0; border-radius: 8px; background: rgba(255,255,255,.94); color: #334155; display: grid; place-items: center; cursor: pointer; padding: 0; }
.li-slide button:disabled, .li-icon-btn:disabled { opacity: .35; }
.danger { color: #dc2626 !important; }
.li-templates { display: grid; grid-template-columns: repeat(auto-fill, minmax(84px, 1fr)); gap: 8px; }
.li-templates button { display: grid; gap: 6px; justify-items: center; padding: 8px 4px; border: 1.5px solid var(--le-border, #e2e8f0); border-radius: 12px; background: var(--le-card, #fff); font: inherit; font-size: 11.5px; color: var(--le-muted, #475569); cursor: pointer; }
.li-templates button.on { border-color: #2563eb; color: #2563eb; }
.li-templates i { width: 52px; height: 36px; border-radius: 8px; display: block; }
.tpl-card { background: var(--c); }
.tpl-horizontal { background: var(--c); height: 22px !important; margin: 7px 0; }
.tpl-ribbon { border: 2px solid var(--c); background: linear-gradient(135deg, transparent 70%, var(--c) 70%); }
.tpl-ticket { border: 1.5px dashed var(--c); }
.tpl-gradient { background: linear-gradient(135deg, var(--c), #7c3aed); }
.li-segs { display: grid; gap: 6px; }
.li-seg { display: grid; grid-template-columns: 26px 1fr 54px auto 26px; gap: 5px; align-items: center; }
.li-seg .li-input { padding: 7px 8px; font-size: 12.5px; }
.li-seg__w { text-align: center; }
.li-seg__color { position: relative; width: 26px; height: 26px; border-radius: 50%; cursor: pointer; }
.li-seg__color input { position: absolute; inset: 0; opacity: 0; cursor: pointer; }
.li-seg__empty { border: 1px solid var(--le-border, #e2e8f0); border-radius: 8px; padding: 5px 7px; background: transparent; font: inherit; font-size: 11px; color: #94a3b8; cursor: pointer; }
.li-seg__valid { grid-column: 2 / -1; display: flex; align-items: center; gap: 6px; font-size: 11.5px; color: #64748b; margin: -2px 0 4px; }
.li-seg__valid .li-input { width: 64px; padding: 5px 6px; text-align: center; }
.li-seg__valid small { color: #94a3b8; }
.li-wthemes { display: grid; grid-template-columns: repeat(auto-fill, minmax(92px, 1fr)); gap: 8px; }
.li-wtheme { display: grid; gap: 6px; justify-items: center; padding: 10px 6px 8px; border: 1.5px solid var(--le-border, #e2e8f0); border-radius: 14px; background: transparent; font: inherit; font-size: 11.5px; color: inherit; cursor: pointer; }
.li-wtheme.on { border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37,99,235,.15); }
.li-wtheme__pv { display: block; width: 76px; pointer-events: none; }
.li-seg__empty.on { background: #0f172a; color: #fff; border-color: #0f172a; }
.li-add { display: flex; align-items: center; justify-content: center; gap: 5px; width: 100%; margin-top: 8px; border: 1.5px dashed #cbd5e1; border-radius: 11px; padding: 9px; background: transparent; color: var(--le-muted, #475569); font: inherit; font-size: 12.5px; font-weight: 700; cursor: pointer; }
.li-qas { display: grid; gap: 8px; }
.li-qa { display: grid; gap: 6px; padding: 10px; border-radius: 12px; background: var(--le-soft, #f1f5f9); }
.li-qa__head { display: flex; align-items: center; gap: 6px; font-size: 12px; }
.li-qa__head b { flex: 1; }
.li-qa__drag { cursor: grab; color: #94a3b8; display: grid; touch-action: none; }
.li-checks { display: grid; gap: 6px; }
.li-check { display: grid; grid-template-columns: auto 1fr; gap: 8px; align-items: center; padding: 6px; border-radius: 12px; border: 1px solid var(--le-border, #e2e8f0); background: var(--le-card, #fff); }
.li-check.col { grid-template-columns: 1fr; }
.li-check.on { border-color: #bfdbfe; background: #f8fbff; }
.li-check label { display: flex; align-items: center; gap: 7px; cursor: pointer; font-size: 13px; color: var(--le-text, #0f172a); }
.li-check input[type=checkbox] { width: 18px; height: 18px; accent-color: #2563eb; }
.li-check .li-input { padding: 7px 9px; font-size: 12.5px; }
.li-map { height: 220px; border-radius: 12px; overflow: hidden; border: 1px solid var(--le-border, #e2e8f0); isolation: isolate; }
.li-locked { display: grid; grid-template-columns: auto 1fr; gap: 8px; padding: 12px; border-radius: 12px; background: #fffbeb; color: #92400e; font-size: 12.5px; line-height: 1.9; }
.li-locked button { grid-column: 1 / -1; justify-content: center; }
.li-fieldset { border: 0; padding: 0; margin: 0; display: grid; gap: 16px; }
.li-fieldset:disabled { opacity: .45; filter: grayscale(1); }
</style>
