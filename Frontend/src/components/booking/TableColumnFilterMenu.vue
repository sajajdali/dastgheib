<template>
  <div class="filter-dropdown column-filter-menu" role="dialog" :aria-label="title" @click.stop>
    <div class="column-filter-menu__head">
      <strong>{{ title }}</strong>
      <button
        type="button"
        class="column-filter-menu__clear"
        :disabled="!modelValue.length"
        @click="clear"
      >حذف فیلتر</button>
    </div>

    <button
      type="button"
      class="column-filter-menu__all"
      :class="{ 'is-active': !modelValue.length }"
      :aria-pressed="!modelValue.length"
      @click="clear"
    >
      <span>{{ allLabel }}</span>
      <svg v-if="!modelValue.length" viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12.5 4.2 4.2L19 7"/></svg>
    </button>

    <div class="column-filter-menu__list">
      <label
        v-for="option in options"
        :key="String(option.value)"
        class="column-filter-menu__option"
        :class="{ 'is-checked': isChecked(option.value) }"
        :style="option.color ? { '--opt-color': option.color } : null"
      >
        <input
          type="checkbox"
          class="column-filter-menu__check"
          :value="option.value"
          :checked="isChecked(option.value)"
          @change="toggle(option.value, $event.target.checked)"
        />
        <span class="column-filter-menu__label">
          <slot name="option" :option="option">{{ option.label }}</slot>
        </span>
        <span class="column-filter-menu__mark" aria-hidden="true">
          <svg viewBox="0 0 24 24"><path d="m5 12.5 4.2 4.2L19 7"/></svg>
        </span>
      </label>
    </div>
  </div>
</template>

<script>
// منوی فیلتر ستون‌های جدول نوبت‌دهی: چندانتخابی، با «همه» و «حذف فیلتر».
// فقط ظاهر عوض شده؛ مقدار همان آرایهٔ انتخاب‌های قبلی است (v-model).
export default {
  name: 'TableColumnFilterMenu',
  props: {
    modelValue: { type: Array, default: () => [] },
    options: { type: Array, default: () => [] },
    title: { type: String, default: 'فیلتر' },
    allLabel: { type: String, default: 'همه' },
  },
  emits: ['update:modelValue'],
  methods: {
    isChecked(value) {
      return this.modelValue.includes(value);
    },
    toggle(value, checked) {
      const next = this.modelValue.filter(item => item !== value);
      if (checked) next.push(value);
      this.$emit('update:modelValue', next);
    },
    clear() {
      if (this.modelValue.length) this.$emit('update:modelValue', []);
    },
  },
};
</script>

<style>
.column-filter-menu.filter-dropdown {
  top: calc(100% + 8px);
  right: 0;
  min-width: 224px;
  max-height: min(420px, 70vh);
  display: flex;
  flex-direction: column;
  gap: 4px;
  padding: 12px;
  border: 1px solid #e6ebf3;
  border-radius: 16px;
  background: #fff;
  box-shadow: 0 18px 44px rgba(15, 23, 42, .16), 0 2px 6px rgba(15, 23, 42, .06);
  color: #0f172a;
  direction: rtl;
  text-align: right;
  white-space: nowrap;
  overflow: hidden auto;
  animation: columnFilterMenuIn .14s ease-out;
  cursor: default;
}

/* ستون‌های عکس سمت چپ جدول‌اند؛ منو به سمت داخل جدول باز شود. */
.column-filter-menu.filter-dropdown.photo-filter-dropdown {
  right: auto;
  left: 0;
  min-width: 190px;
}

@keyframes columnFilterMenuIn {
  from { opacity: 0; transform: translateY(-4px) scale(.98); }
  to { opacity: 1; transform: none; }
}

.column-filter-menu__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  padding: 2px 4px 10px;
}

.column-filter-menu__head strong {
  color: #1e293b;
  font-size: 13px;
  font-weight: 900;
}

.column-filter-menu__clear {
  padding: 0;
  border: 0;
  background: none;
  color: #2563eb;
  font: inherit;
  font-size: 12px;
  font-weight: 800;
  cursor: pointer;
}

.column-filter-menu__clear:disabled {
  color: #94a3b8;
  cursor: default;
}

.column-filter-menu__clear:not(:disabled):hover { text-decoration: underline; }

.column-filter-menu__all,
.column-filter-menu .column-filter-menu__option {
  display: flex;
  align-items: center;
  gap: 10px;
  width: 100%;
  min-height: 38px;
  box-sizing: border-box;
  padding: 0 12px;
  border: 0;
  border-radius: 10px;
  background: transparent;
  font: inherit;
  font-size: 13px;
  font-weight: 800;
  text-align: right;
  cursor: pointer;
  transition: background-color .15s ease, color .15s ease;
}

.column-filter-menu__all {
  justify-content: space-between;
  margin-bottom: 4px;
  color: #334155;
}

.column-filter-menu__all:hover { background: #f1f5f9; }
.column-filter-menu__all.is-active { background: #eef2f9; color: #1e293b; }

.column-filter-menu__all svg,
.column-filter-menu__mark svg {
  width: 14px;
  height: 14px;
  fill: none;
  stroke: currentColor;
  stroke-width: 2.6;
  stroke-linecap: round;
  stroke-linejoin: round;
}

.column-filter-menu__list {
  display: flex;
  flex-direction: column;
  gap: 2px;
}

.column-filter-menu .column-filter-menu__option {
  --opt-color: #475569;
  color: var(--opt-color);
}

.column-filter-menu .column-filter-menu__option:hover {
  background: color-mix(in srgb, var(--opt-color) 8%, transparent);
}

.column-filter-menu .column-filter-menu__option.is-checked {
  background: color-mix(in srgb, var(--opt-color) 13%, transparent);
}

.column-filter-menu .column-filter-menu__check {
  position: absolute;
  width: 1px;
  height: 1px;
  margin: 0;
  opacity: 0;
  pointer-events: none;
}

.column-filter-menu .column-filter-menu__option:focus-within {
  outline: 2px solid color-mix(in srgb, var(--opt-color) 45%, transparent);
  outline-offset: -2px;
}

.column-filter-menu__label {
  min-width: 0;
  flex: 1 1 auto;
  display: inline-flex;
  align-items: center;
  gap: 7px;
}

.column-filter-menu__mark {
  width: 18px;
  height: 18px;
  flex: 0 0 18px;
  display: grid;
  place-items: center;
  border-radius: 50%;
  color: #fff;
  transition: transform .15s ease, background-color .15s ease;
}

/* حالت عادی: نقطهٔ رنگی؛ حالت انتخاب: دایرهٔ تیک‌دار به همان رنگ. */
.column-filter-menu__mark::before {
  content: '';
  width: 9px;
  height: 9px;
  border-radius: 50%;
  background: var(--opt-color);
}

.column-filter-menu__mark svg { display: none; }

.column-filter-menu__option.is-checked .column-filter-menu__mark {
  background: var(--opt-color);
  box-shadow: 0 2px 6px color-mix(in srgb, var(--opt-color) 40%, transparent);
}

.column-filter-menu__option.is-checked .column-filter-menu__mark::before { display: none; }
.column-filter-menu__option.is-checked .column-filter-menu__mark svg { display: block; }

/* Dark mode */
html body.dark .column-filter-menu.filter-dropdown,
html #app.dark .column-filter-menu.filter-dropdown {
  border-color: #334155 !important;
  background: #1e293b !important;
  color: #e2e8f0 !important;
  box-shadow: 0 18px 44px rgba(0, 0, 0, .45) !important;
}

html body.dark .column-filter-menu__head strong,
html #app.dark .column-filter-menu__head strong { color: #f1f5f9; }
html body.dark .column-filter-menu__clear,
html #app.dark .column-filter-menu__clear { color: #93c5fd; }
html body.dark .column-filter-menu__clear:disabled,
html #app.dark .column-filter-menu__clear:disabled { color: #64748b; }
html body.dark .column-filter-menu__all,
html #app.dark .column-filter-menu__all { color: #cbd5e1; }
html body.dark .column-filter-menu__all:hover,
html body.dark .column-filter-menu__all.is-active,
html #app.dark .column-filter-menu__all:hover,
html #app.dark .column-filter-menu__all.is-active { background: #334155 !important; color: #f8fafc; }
html body.dark .column-filter-menu .column-filter-menu__option,
html #app.dark .column-filter-menu .column-filter-menu__option {
  color: color-mix(in srgb, var(--opt-color) 55%, #fff) !important;
}
html body.dark .column-filter-menu .column-filter-menu__option:hover,
html #app.dark .column-filter-menu .column-filter-menu__option:hover {
  background: color-mix(in srgb, var(--opt-color) 16%, transparent) !important;
}
html body.dark .column-filter-menu .column-filter-menu__option.is-checked,
html #app.dark .column-filter-menu .column-filter-menu__option.is-checked {
  background: color-mix(in srgb, var(--opt-color) 24%, transparent) !important;
}
</style>
