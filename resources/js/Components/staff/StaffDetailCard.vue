<script setup>
import '../../../css/staff-detail.css'

defineProps({
  title: { type: String, required: true },
  icon: { type: [Object, Function], required: true },
})
</script>

<template>
  <section class="staff-panel staff-info-card">
    <header>
      <component :is="icon" :size="19" aria-hidden="true" />
      <h2>{{ title }}</h2>
    </header>
    <slot />
  </section>
</template>
