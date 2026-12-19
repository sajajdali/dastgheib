<template>
  <button type="button" class="xls-btn" :disabled="busy" :title="title" :aria-label="title" :aria-busy="busy">
    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/><path d="m9.5 12 5 6M14.5 12l-5 6"/>
    </svg>
  </button>
</template>

<script>
export default {
  name: 'ExcelIconButton',
  props: {
    busy: { type: Boolean, default: false },
    title: { type: String, default: 'خروجی اکسل' },
  },
}
</script>

<style>
.xls-btn { width:34px; height:34px; min-width:34px; padding:0; display:inline-flex; align-items:center; justify-content:center; flex-shrink:0; border:1px solid #86efac; border-radius:10px; background:#f0fdf4; color:#15803d; cursor:pointer; transition:background .15s; }
.xls-btn:hover { background:#dcfce7; }
.xls-btn:focus-visible { outline:2px solid #16a34a; outline-offset:2px; }
.xls-btn:disabled { cursor:wait; opacity:.55; }
html body.dark .xls-btn, html #app.dark .xls-btn, .dam--dark .xls-btn { background:#12301f !important; border-color:#1f6b3d !important; color:#86efac !important; }
</style>
