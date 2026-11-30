<template>
  <div class="central-view central-stack" dir="rtl">
    <header class="central-page-intro">
      <div>
        <div class="central-section-title">تعطیلات و مناسبت‌ها</div>
        <div class="central-section-subtitle">
          تقویم جلالی — صفحه با <strong>ماه جاری</strong> باز می‌شود
          ({{ monthNames[month - 1] }} {{ year.toLocaleString("fa-IR") }}).
          تعطیل‌های ماه‌های دیگر با انتخاب ماه قابل مشاهده‌اند.
        </div>
      </div>
      <div class="cal-toolbar">
        <button class="central-button secondary compact" type="button" :disabled="loading" @click="shiftMonth(-1)">ماه قبل</button>
        <select v-model.number="month" class="central-select cal-select" @change="load">
          <option v-for="(name, index) in monthNames" :key="name" :value="index + 1">{{ name }}</option>
        </select>
        <input v-model.number="year" class="central-input cal-year" type="number" min="1300" max="1600" @change="load" />
        <button class="central-button secondary compact" type="button" :disabled="loading" @click="shiftMonth(1)">ماه بعد</button>
        <button class="central-button" type="button" :disabled="loading" @click="goToday">امروز</button>
        <button class="central-button secondary" type="button" :disabled="loading" @click="load">
          {{ loading ? "..." : "بروزرسانی" }}
        </button>
      </div>
    </header>

    <div class="cal-status-bar">
      <span class="cal-status-pill" :class="{ hot: holidayCount > 0 }">
        {{ holidayCount > 0 ? `${formatNumber(holidayCount)} روز تعطیل در این ماه` : "در این ماه تعطیل رسمی ثبت نشده" }}
      </span>
      <span class="cal-status-note">تیک «تعطیل رسمی» بلافاصله ذخیره می‌شود؛ عنوان مناسبت را با دکمه ذخیره ثبت کنید.</span>
    </div>

    <p v-if="error" class="central-error">{{ error }}</p>
    <p v-if="message" class="central-message">{{ message }}</p>

    <section class="cal-panel">
      <div class="cal-grid">
        <article
          v-for="day in days"
          :key="day.day"
          class="cal-day"
          :class="{ holiday: day.holiday, today: day.isToday }"
        >
          <header>
            <strong class="cal-day-num">{{ day.day.toLocaleString("fa-IR") }}</strong>
            <span class="cal-day-weekday">{{ day.weekday }}</span>
          </header>
          <div v-if="day.holiday" class="cal-holiday-flag">تعطیل رسمی</div>
          <input v-model="day.title" class="central-input" placeholder="عنوان مناسبت" />
          <label class="central-check" :class="{ 'cal-holiday-check': day.holiday }">
            <input
              v-model="day.holiday"
              type="checkbox"
              :disabled="day.saving"
              @change="saveHolidayFlag(day)"
            />
            تعطیل رسمی
          </label>
          <button
            class="central-button compact"
            :class="{ 'cal-holiday-save': day.holiday }"
            type="button"
            :disabled="day.saving"
            @click="save(day)"
          >
            {{ day.saving ? "..." : "ذخیره عنوان" }}
          </button>
        </article>
      </div>
    </section>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from "vue";
import axios from "axios";
import moment from "moment-jalaali";

const monthNames = ["فروردین", "اردیبهشت", "خرداد", "تیر", "مرداد", "شهریور", "مهر", "آبان", "آذر", "دی", "بهمن", "اسفند"];
const weekdayNames = ["شنبه", "یکشنبه", "دوشنبه", "سه‌شنبه", "چهارشنبه", "پنجشنبه", "جمعه"];

const nowJalali = moment();
const year = ref(Number(nowJalali.jYear()));
const month = ref(Number(nowJalali.jMonth()) + 1);
const loading = ref(false);
const error = ref("");
const message = ref("");
const days = ref([]);

const holidayCount = computed(() => days.value.filter((day) => day.holiday).length);
const formatNumber = (value) => Number(value || 0).toLocaleString("fa-IR");

function goToday() {
  const today = moment();
  year.value = Number(today.jYear());
  month.value = Number(today.jMonth()) + 1;
  load();
}

function shiftMonth(delta) {
  let nextMonth = month.value + delta;
  let nextYear = year.value;
  if (nextMonth < 1) {
    nextMonth = 12;
    nextYear -= 1;
  } else if (nextMonth > 12) {
    nextMonth = 1;
    nextYear += 1;
  }
  month.value = nextMonth;
  year.value = nextYear;
  load();
}

function dayNumberFromEvent(event) {
  if (event?.day != null && event.day !== "") return Number(event.day);
  const date = String(event?.jalali_date || "");
  const parts = date.split("-");
  if (parts.length === 3) return Number(parts[2]);
  return Number(date.slice(-2));
}

function isHolidayFlag(value) {
  return value === true || value === 1 || value === "1" || value === "true" || value === "TRUE";
}

const load = async () => {
  loading.value = true;
  error.value = "";
  message.value = "";
  try {
    const { data } = await axios.get("/central-api/calendar/events", {
      params: { year: year.value, month: month.value },
    });
    const map = new Map((data.events || []).map((event) => [dayNumberFromEvent(event), event]));
    const count = month.value <= 6 ? 31 : month.value <= 11 ? 30 : (year.value % 4 === 3 ? 30 : 29);
    const today = moment();
    const isCurrentMonth = today.jYear() === year.value && today.jMonth() + 1 === month.value;
    const todayDay = today.jDate();

    days.value = Array.from({ length: count }, (_, index) => {
      const event = map.get(index + 1) || {};
      const holiday = isHolidayFlag(event.holiday ?? event.is_official_holiday);
      const m = moment(`${year.value}/${month.value}/${index + 1}`, "jYYYY/jM/jD");
      const weekdayIndex = (m.day() + 1) % 7;
      return {
        day: index + 1,
        weekday: weekdayNames[weekdayIndex],
        title: event.title || "",
        holiday,
        saving: false,
        isToday: isCurrentMonth && todayDay === index + 1,
      };
    });
  } catch {
    error.value = "دریافت تقویم انجام نشد.";
  } finally {
    loading.value = false;
  }
};

async function persist(day) {
  await axios.put(
    `/central-api/calendar/events/${year.value}-${String(month.value).padStart(2, "0")}-${String(day.day).padStart(2, "0")}`,
    { title: day.title, is_official_holiday: Boolean(day.holiday) },
  );
}

const save = async (day) => {
  day.saving = true;
  error.value = "";
  message.value = "";
  try {
    await persist(day);
    message.value = day.holiday
      ? `روز ${day.day.toLocaleString("fa-IR")} به‌عنوان تعطیل ذخیره شد.`
      : `روز ${day.day.toLocaleString("fa-IR")} ذخیره شد.`;
  } catch {
    error.value = "ذخیره تعطیلی انجام نشد.";
  } finally {
    day.saving = false;
  }
};

const saveHolidayFlag = async (day) => {
  day.saving = true;
  error.value = "";
  message.value = "";
  const previous = !day.holiday;
  try {
    await persist(day);
    message.value = day.holiday
      ? `روز ${day.day.toLocaleString("fa-IR")} تعطیل رسمی شد.`
      : `تعطیل بودن روز ${day.day.toLocaleString("fa-IR")} برداشته شد.`;
  } catch {
    day.holiday = previous;
    error.value = "ذخیره وضعیت تعطیل انجام نشد.";
  } finally {
    day.saving = false;
  }
};

onMounted(load);
</script>

<style scoped>
.cal-toolbar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}
.cal-select {
  width: auto;
  min-width: 120px;
}
.cal-year {
  width: 96px;
  direction: ltr;
  text-align: center;
}
.cal-status-bar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px 14px;
}
.cal-status-pill {
  display: inline-flex;
  align-items: center;
  min-height: 32px;
  padding: 0 12px;
  border-radius: 999px;
  background: #eef4f2;
  color: var(--central-muted, #6f8480);
  font-size: 12.5px;
  font-weight: 800;
}
.cal-status-pill.hot {
  background: #fee2e2;
  color: #b91c1c;
  border: 1px solid #fca5a5;
}
.cal-status-note {
  color: var(--central-muted, #6f8480);
  font-size: 12px;
  font-weight: 700;
  line-height: 1.6;
}
.cal-panel {
  border: 1px solid var(--central-line, #dce6e3);
  border-radius: 14px;
  background: #fff;
  padding: 16px;
  box-shadow: var(--central-shadow, 0 1px 0 rgba(20, 34, 31, 0.04));
}
.cal-grid {
  display: grid;
  grid-template-columns: repeat(7, minmax(0, 1fr));
  gap: 8px;
}
.cal-day {
  position: relative;
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 12px;
  border: 1px solid #e8efed;
  border-radius: 12px;
  background: linear-gradient(180deg, #fff, #fbfcfc);
  overflow: hidden;
}
.cal-day header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 6px;
}
.cal-day-num {
  font-size: 16px;
  font-weight: 900;
  color: var(--central-ink, #14221f);
}
.cal-day-weekday {
  color: var(--central-muted, #6f8480);
  font-size: 11px;
  font-weight: 800;
}
.cal-holiday-flag {
  display: inline-flex;
  align-self: flex-start;
  align-items: center;
  min-height: 24px;
  padding: 0 10px;
  border-radius: 8px;
  background: #dc2626;
  color: #fff;
  font-size: 11px;
  font-weight: 900;
  letter-spacing: -0.01em;
}
.cal-day.holiday {
  border-color: #dc2626;
  border-width: 2px;
  background:
    linear-gradient(180deg, rgba(220, 38, 38, 0.16), rgba(254, 242, 242, 0.97) 42%, #fff5f5);
  box-shadow: inset 4px 0 0 #b91c1c;
}
.cal-day.holiday::before {
  position: absolute;
  top: 0;
  inset-inline-end: 0;
  width: 0;
  height: 0;
  border-style: solid;
  border-width: 0 28px 28px 0;
  border-color: transparent #dc2626 transparent transparent;
  content: "";
  pointer-events: none;
}
.cal-day.holiday .cal-day-num {
  display: inline-grid;
  place-items: center;
  min-width: 30px;
  height: 30px;
  padding: 0 6px;
  border-radius: 9px;
  background: #dc2626;
  color: #fff;
  font-size: 15px;
}
.cal-day.holiday .cal-day-weekday {
  color: #b91c1c;
  font-weight: 900;
}
.cal-day.holiday .central-input {
  border-color: #fca5a5;
  background: #fff;
}
.cal-holiday-check {
  color: #b91c1c;
  font-weight: 900;
}
.cal-holiday-check input {
  accent-color: #dc2626;
}
.cal-holiday-save {
  background: linear-gradient(145deg, #ef4444, #b91c1c) !important;
}
.cal-day.today:not(.holiday) {
  box-shadow: inset 0 0 0 2px rgba(13, 107, 99, 0.35);
}
.cal-day.today.holiday {
  box-shadow:
    inset 4px 0 0 #b91c1c,
    inset 0 0 0 2px rgba(185, 28, 28, 0.45);
}
.cal-day .central-input {
  min-height: 34px;
  font-size: 12.5px;
}
.cal-day .central-check {
  font-size: 12px;
}
@media (max-width: 900px) {
  .cal-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
}
@media (max-width: 560px) {
  .cal-grid { grid-template-columns: 1fr 1fr; }
  .central-page-intro { align-items: stretch; }
}
</style>
