<template>
  <div class="lp-loc">
    <h3 v-if="p.title">{{ p.title }}</h3>
    <div class="lp-loc__map" :style="{ height: `${p.height || 220}px`, borderRadius: `${p.radius ?? 14}px` }">
      <div ref="map" class="lp-loc__leaflet"></div>
      <a v-if="lp.mode !== 'edit'" class="lp-loc__cover" :href="googleUrl" target="_blank" rel="noopener" aria-label="باز کردن در گوگل‌مپ" @click="lp.track?.('location_click')"></a>
    </div>
    <p v-if="p.address" class="lp-loc__addr"><LIcon name="location" :size="16" /> {{ p.address }}</p>
    <div class="lp-loc__actions">
      <a :href="lp.mode === 'edit' ? undefined : googleUrl" target="_blank" rel="noopener" class="primary" @click="lp.mode !== 'edit' && lp.track?.('location_click')"><LIcon name="map" :size="16" /> مسیریابی با گوگل‌مپ</a>
      <a :href="lp.mode === 'edit' ? undefined : geoUrl" @click="lp.mode !== 'edit' && lp.track?.('location_click')"><LIcon name="location" :size="16" /> سایر برنامه‌ها</a>
    </div>
  </div>
</template>

<script>
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import LIcon from '../LIcon.vue'

export default {
  name: 'LocationEl',
  components: { LIcon },
  inject: { lp: { default: () => ({ mode: 'public' }) } },
  props: { p: { type: Object, required: true } },
  data: () => ({ map: null, marker: null }),
  computed: {
    lat() { return Number(this.p.lat) || 35.6997 },
    lng() { return Number(this.p.lng) || 51.338 },
    googleUrl() { return `https://www.google.com/maps/dir/?api=1&destination=${this.lat},${this.lng}` },
    geoUrl() { return `geo:${this.lat},${this.lng}?q=${this.lat},${this.lng}` },
  },
  watch: {
    lat() { this.sync() },
    lng() { this.sync() },
    'p.zoom'() { this.sync() },
    'p.height'() { this.$nextTick(() => this.map?.invalidateSize()) },
  },
  mounted() {
    // نقشه فقط نمایشی است تا اسکرول صفحه در موبایل گیر نکند.
    this.map = L.map(this.$refs.map, { zoomControl: false, dragging: false, scrollWheelZoom: false, doubleClickZoom: false, touchZoom: false, boxZoom: false, keyboard: false, attributionControl: false })
      .setView([this.lat, this.lng], Number(this.p.zoom) || 15)
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19 }).addTo(this.map)
    this.marker = L.circleMarker([this.lat, this.lng], { radius: 11, color: '#fff', weight: 3, fillColor: '#e11d48', fillOpacity: 1 }).addTo(this.map)
    setTimeout(() => this.map?.invalidateSize(), 200)
  },
  beforeUnmount() { this.map?.remove() },
  methods: {
    sync() {
      if (!this.map) return
      this.map.setView([this.lat, this.lng], Number(this.p.zoom) || 15)
      this.marker?.setLatLng([this.lat, this.lng])
    },
  },
}
</script>

<style scoped>
.lp-loc h3 { margin: 0 0 10px; font-size: 18px; font-weight: 800; }
.lp-loc__map { position: relative; overflow: hidden; background: #e2e8f0; box-shadow: 0 10px 26px rgba(15,23,42,.1); isolation: isolate; }
.lp-loc__leaflet { position: absolute; inset: 0; z-index: 0; }
.lp-loc__cover { position: absolute; inset: 0; z-index: 500; }
.lp-loc__addr { display: flex; align-items: flex-start; gap: 6px; margin: 10px 0 0; font-size: 13.5px; line-height: 1.9; color: #475569; }
.lp-loc__actions { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-top: 10px; }
.lp-loc__actions a { display: flex; align-items: center; justify-content: center; gap: 6px; padding: 11px 8px; border-radius: 12px; border: 1px solid #e2e8f0; background: #fff; color: #334155; font-size: 13px; font-weight: 700; text-decoration: none; }
.lp-loc__actions a.primary { background: #0f172a; color: #fff; border-color: #0f172a; }
</style>
