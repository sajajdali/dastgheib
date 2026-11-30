<template>
  <div class="central-view central-stack" dir="rtl">
    <header class="central-page-intro">
      <div>
        <div class="central-section-title">تعطیلات و مناسبت‌ها</div>
        <div class="central-section-subtitle">تقویم جلالی — ماه جاری به‌صورت پیش‌فرض باز می‌شود</div>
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

    <p v-if="error" class="central-error">{{ error }}</p>

    <section class="cal-panel">
      <div class="cal-grid">
        <article
          v-for="day in days"
          :key="day.day"
          class="cal-day"
          :class="{ holiday: day.holiday, today: day.isToday }"
        >
          <header>
            <strong>{{ day.day.toLocaleString("fa-IR") }}</strong>
            <span>{{ day.weekday }}</span>
          </header>
          <input v-model="day.title" class="central-input" placeholder="عنوان مناسبت" />
          <label class="central-check">
            <input v-model="day.holiday" type="checkbox" />
            تعطیل رسمی
          </label>
          <button class="central-button compact" type="button" :disabled="day.saving" @click="save(day)">
            {{ day.saving ? "..." : "ذخیره" }}
          </button>
        </article>
      </div>
    </section>
  </div>
</template>

<script setup>
import { onMounted, ref } from "vue";
import axios from "axios";
import moment from "moment-jalaali";

const monthNames = ["فروردین", "اردیبهشت", "خرداد", "تیر", "مرداد", "شهریور", "مهر", "آبان", "آذر", "دی", "بهمن", "اسفند"];
const weekdayNames = ["شنبه", "یکشنبه", "دوشنبه", "سه‌شنبه", "چهارشنبه", "پنجشنبه", "جمعه"];

const nowJalali = moment();
const year = ref(Number(nowJalali.jYear()));
const month = ref(Number(nowJalali.jMonth()) + 1);
const loading = ref(false);
const error = ref("");
const days = ref([]);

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

const load = async () => {
  loading.value = true;
  error.value = "";
  try {
    const { data } = await axios.get("/central-api/calendar/events", {
      params: { year: year.value, month: month.value },
    });
    const map = new Map((data.events || []).map((event) => {
      const day = Number(event.day || String(event.jalali_date || "").slice(-2));
      return [day, event];
    }));
    const count = month.value <= 6 ? 31 : month.value <= 11 ? 30 : (year.value % 4 === 3 ? 30 : 29);
    const today = moment();
    const isCurrentMonth = today.jYear() === year.value && today.jMonth() + 1 === month.value;
    const todayDay = today.jDate();

    days.value = Array.from({ length: count }, (_, index) => {
      const event = map.get(index + 1) || {};
      const holiday = event.holiday ?? event.is_official_holiday;
      const m = moment(`${year.value}/${month.value}/${index + 1}`, "jYYYY/jM/jD");
      // moment().day(): 0=Sun … 6=Sat → map to شنبه-first grid labels
      const weekdayIndex = (m.day() + 1) % 7;
      return {
        day: index + 1,
        weekday: weekdayNames[weekdayIndex],
        title: event.title || "",
        holiday: holiday === true || holiday === 1 || holiday === "1",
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

const save = async (day) => {
  day.saving = true;
  try {
    await axios.put(
      `/central-api/calendar/events/${year.value}-${String(month.value).padStart(2, "0")}-${String(day.day).padStart(2, "0")}`,
      { title: day.title, is_official_holiday: day.holiday },
    );
  } catch {
    error.value = "ذخیره تعطیلی انجام نشد.";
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
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 12px;
  border: 1px solid #e8efed;
  border-radius: 12px;
  background: linear-gradient(180deg, #fff, #fbfcfc);
}
.cal-day header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 6px;
}
.cal-day header strong {
  font-size: 16px;
  font-weight: 900;
}
.cal-day header span {
  color: var(--central-muted, #6f8480);
  font-size: 11px;
  font-weight: 800;
}
.cal-day.holiday {
  border-color: #fecaca;
  background: linear-gradient(180deg, #fff, #fff5f5);
}
.cal-day.holiday header span {
  color: #b91c1c;
}
.cal-day.today {
  box-shadow: inset 0 0 0 2px rgba(13, 107, 99, 0.35);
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
