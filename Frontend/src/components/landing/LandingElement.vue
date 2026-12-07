<template>
  <component :is="comp" v-if="comp" :p="element.props || {}" :eid="element.id" />
</template>

<script>
import CoverEl from './elements/CoverEl.vue'
import TextEl from './elements/TextEl.vue'
import ImageEl from './elements/ImageEl.vue'
import VideoEl from './elements/VideoEl.vue'
import BeforeAfterEl from './elements/BeforeAfterEl.vue'
import AudioEl from './elements/AudioEl.vue'
import ButtonEl from './elements/ButtonEl.vue'
import DiscountEl from './elements/DiscountEl.vue'
import WheelEl from './elements/WheelEl.vue'
import AccordionEl from './elements/AccordionEl.vue'
import FeaturesEl from './elements/FeaturesEl.vue'
import SocialEl from './elements/SocialEl.vue'
import LocationEl from './elements/LocationEl.vue'
import BookingEl from './elements/BookingEl.vue'

const MAP = {
  cover: CoverEl, text: TextEl, image: ImageEl, video: VideoEl, beforeAfter: BeforeAfterEl, audio: AudioEl,
  button: ButtonEl, discount: DiscountEl, wheel: WheelEl, accordion: AccordionEl, features: FeaturesEl,
  social: SocialEl, location: LocationEl, booking: BookingEl,
}

export default {
  name: 'LandingElement',
  inheritAttrs: false,
  props: { element: { type: Object, required: true } },
  computed: { comp() { return MAP[this.element.type] || null } },
}
</script>
