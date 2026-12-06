<script setup>
import '../../../css/staff-detail.css'

defineProps({
  title: { type: String, required: true },
  label: { type: String, default: '' },
  subtitle: { type: String, default: '' },
})
</script>

<template>
  <section class="staff-panel staff-detail-summary">
    <div class="staff-detail-summary__heading">
      <span v-if="$slots.icon" class="staff-detail-summary__icon"><slot name="icon" /></span>
      <div>
        <small v-if="label">{{ label }}</small>
        <h2>{{ title }}</h2>
        <p v-if="subtitle">{{ subtitle }}</p>
      </div>
    </div>
    <slot name="status" />
  </section>
</template>
