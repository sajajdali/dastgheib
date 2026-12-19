<template>
  <Teleport to="body">
    <div class="fup-overlay" dir="rtl" @click.self="$emit('close')">
      <section class="fup" role="dialog" aria-modal="true" :aria-label="`عکس‌های ${name}`">
        <header>
          <strong>عکس‌های {{ name }}</strong>
          <span>{{ (index + 1).toLocaleString('fa-IR') }} از {{ photos.length.toLocaleString('fa-IR') }}</span>
          <button type="button" aria-label="بستن" @click="$emit('close')">×</button>
        </header>
        <div class="fup-stage">
          <button v-if="photos.length > 1" type="button" aria-label="عکس قبلی" @click="step(-1)">›</button>
          <img :src="photos[index]" :alt="`عکس ${index + 1}`" />
          <button v-if="photos.length > 1" type="button" aria-label="عکس بعدی" @click="step(1)">‹</button>
        </div>
        <div v-if="photos.length > 1" class="fup-thumbs">
          <button v-for="(photo, i) in photos" :key="photo" type="button" :class="{ on: i === index }" :aria-label="`نمایش عکس ${i + 1}`" @click="index = i"><img :src="photo" alt="" /></button>
        </div>
      </section>
    </div>
  </Teleport>
</template>

<script>
export default {
  name: 'FollowupPhotos',
  props: { photos: { type: Array, required: true }, name: { type: String, default: 'مشتری' } },
  emits: ['close'],
  data: () => ({ index: 0 }),
  mounted() { window.addEventListener('keydown', this.onKey); },
  beforeUnmount() { window.removeEventListener('keydown', this.onKey); },
  methods: {
    step(by) { this.index = (this.index + by + this.photos.length) % this.photos.length; },
    onKey(event) {
      if (event.key === 'Escape') this.$emit('close');
      else if (event.key === 'ArrowLeft') this.step(1);
      else if (event.key === 'ArrowRight') this.step(-1);
    },
  },
};
</script>

<style scoped>
.fup-overlay{position:fixed;inset:0;z-index:2147483600;display:grid;place-items:center;padding:16px;background:rgba(15,23,42,.72)}
.fup{display:flex;flex-direction:column;gap:12px;width:min(860px,100%);max-height:92dvh;padding:14px;border-radius:16px;background:#fff;color:#0f172a;font-family:Vazir,sans-serif}
.fup header{display:flex;align-items:center;gap:10px;font-size:14px}
.fup header span{color:#64748b;font-size:12px}
.fup header button{margin-right:auto;width:36px;height:36px;border:0;border-radius:10px;background:#f1f5f9;color:#334155;font-size:22px;line-height:1;cursor:pointer}
.fup-stage{position:relative;display:flex;align-items:center;justify-content:center;min-height:0;flex:1;border-radius:12px;background:#f1f5f9;overflow:hidden}
.fup-stage img{max-width:100%;max-height:66dvh;object-fit:contain}
.fup-stage button{position:absolute;top:50%;translate:0 -50%;width:40px;height:40px;border:0;border-radius:50%;background:rgba(255,255,255,.92);color:#0f172a;font-size:24px;line-height:1;cursor:pointer}
.fup-stage button:first-child{right:10px}.fup-stage button:last-child{left:10px}
.fup-thumbs{display:flex;gap:8px;overflow-x:auto}
.fup-thumbs button{flex:0 0 60px;height:60px;padding:0;border:2px solid transparent;border-radius:10px;overflow:hidden;background:#f1f5f9;cursor:pointer}
.fup-thumbs button.on{border-color:#7c3aed}.fup-thumbs img{width:100%;height:100%;object-fit:cover}
</style>
