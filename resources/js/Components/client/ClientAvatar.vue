<script setup>
import { computed, ref } from 'vue'

const props = defineProps({
  name: { type: String, required: true },
  src: { type: String, default: null },
})

const failedSrc = ref(null)
const initials = computed(() => props.name.trim().split(/\s+/).slice(0, 2).map((part) => part[0]).join('').toUpperCase())
</script>

<template>
  <span class="client-avatar" aria-hidden="true">
    <img v-if="src && src !== failedSrc" :src="src" alt="" @error="failedSrc = src" />
    <span v-else>{{ initials }}</span>
  </span>
</template>

<style scoped>
.client-avatar {
  display: grid;
  place-items: center;
  flex: none;
  overflow: hidden;
  border-radius: 50%;
  color: var(--color-white);
  background: linear-gradient(135deg, var(--color-primary), #3b609f);
  font-weight: 750;
}

.client-avatar img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
</style>
