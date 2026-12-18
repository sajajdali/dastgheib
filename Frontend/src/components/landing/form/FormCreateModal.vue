<template>
  <Teleport to="body">
    <div class="lmod" dir="rtl" @click.self="$emit('close')">
      <section class="lmod__panel" :class="{ dark }">
        <div class="lmod__head">
          <b>{{ step === 1 ? 'فرم جدید' : 'قالب ظاهری سؤال‌ها' }}</b>
          <button type="button" class="lmod__x" aria-label="بستن" @click="$emit('close')"><LIcon name="close" :size="18" /></button>
        </div>

        <template v-if="step === 1">
          <label class="lmod__f"><span>نام فرم</span><input ref="name" v-model="title" class="lmod__in" type="text" maxlength="120" placeholder="مثلاً: نظرسنجی رضایت مراجعان"></label>
          <label class="lmod__f"><span>موضوع</span><input v-model="topic" class="lmod__in" type="text" maxlength="80" placeholder="نظرسنجی، آزمون، ثبت‌نام، فرم پذیرش…"></label>
          <label class="lmod__f"><span>توضیح کوتاه</span><textarea v-model="description" class="lmod__in" rows="2" maxlength="300"></textarea></label>
          <div class="lmod__f">
            <span>مخاطب فرم</span>
            <div class="lmod__cards">
              <button type="button" class="lmod__card" :class="{ on: audience === 'public' }" @click="audience = 'public'">
                <b><LIcon name="globe" :size="16" /> عمومی</b>
                <small>با لینک، پیامک یا QR برای مشتری و هر شخص دیگر.</small>
              </button>
              <button type="button" class="lmod__card" :class="{ on: audience === 'internal' }" @click="audience = 'internal'">
                <b><LIcon name="lock" :size="16" /> داخلی</b>
                <small>فقط حساب‌های کاربری انتخاب‌شده بعد از ورود؛ مثل آزمون کارکنان.</small>
              </button>
            </div>
          </div>
          <p v-if="error" class="lmod__err">{{ error }}</p>
          <div class="lmod__actions">
            <button type="button" class="lmod__btn" @click="$emit('close')">انصراف</button>
            <button type="button" class="lmod__btn primary" @click="nextStep">ادامه — انتخاب قالب</button>
          </div>
        </template>

        <template v-else>
          <p class="lmod__f"><small>قالب روی همهٔ سؤال‌های فرم اعمال می‌شود و بعداً از تنظیمات فرم قابل تغییر است.</small></p>
          <div class="lmod__cards">
            <button v-for="t in TEMPLATES" :key="t.value" type="button" class="lmod__card" :class="{ on: template === t.value }" @click="template = t.value">
              <div class="tpl-demo" :class="t.value"><i></i><span></span><i></i><span></span></div>
              <b>{{ t.label }}</b>
              <small>{{ t.hint }}</small>
            </button>
          </div>
          <p v-if="error" class="lmod__err">{{ error }}</p>
          <div class="lmod__actions">
            <button type="button" class="lmod__btn" @click="step = 1">بازگشت</button>
            <button type="button" class="lmod__btn primary" :disabled="busy" @click="create">{{ busy ? 'در حال ساخت…' : 'ساخت فرم و شروع طراحی' }}</button>
          </div>
        </template>
      </section>
    </div>
  </Teleport>
</template>

<script>
import axios from 'axios'
import LIcon from '../LIcon.vue'
import '../modal.css'
import { TEMPLATES, defaultFormSettings, emptyFormContent } from './formSchema'

export default {
  name: 'FormCreateModal',
  components: { LIcon },
  props: { dark: Boolean },
  emits: ['close', 'created'],
  data: () => ({ TEMPLATES, step: 1, title: '', topic: '', description: '', audience: 'public', template: 'box', busy: false, error: '' }),
  mounted() { this.$nextTick(() => this.$refs.name?.focus()) },
  methods: {
    nextStep() {
      if (!this.title.trim()) { this.error = 'نام فرم را وارد کنید.'; return }
      this.error = ''
      this.step = 2
    },
    async create() {
      this.busy = true
      this.error = ''
      try {
        const content = emptyFormContent()
        const title = content.pages[0].elements[0]
        title.props.text = this.title.trim()
        title.props.sub = this.description.trim()
        const { data } = await axios.post('/api/landing-pages', {
          kind: 'form',
          title: this.title.trim(),
          content,
          settings: defaultFormSettings({ topic: this.topic.trim(), description: this.description.trim(), audience: this.audience, template: this.template }),
        })
        this.$emit('created', data.page)
      } catch (e) {
        this.error = e.response?.data?.message || 'فرم ساخته نشد.'
      } finally {
        this.busy = false
      }
    },
  },
}
</script>
