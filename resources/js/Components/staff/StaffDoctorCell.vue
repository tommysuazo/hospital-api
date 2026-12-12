<script setup>
import { Link } from '@inertiajs/vue3'
import { UserRound } from '@lucide/vue'

defineProps({
  doctor: { type: Object, required: true },
  subtitle: { type: String, default: '' },
  href: { type: String, default: '' },
})
</script>

<template>
  <div class="staff-person">
    <img v-if="doctor.photo" class="staff-doctor-cell__photo" :src="doctor.photo" alt="" width="34" height="34" />
    <span v-else><UserRound :size="16" aria-hidden="true" /></span>
    <div>
      <strong>
        <Link v-if="href" :href="href" class="staff-doctor-cell__link">{{ doctor.name || 'Sin cuenta vinculada' }}</Link>
        <template v-else>{{ doctor.name || 'Sin cuenta vinculada' }}</template>
      </strong>
      <small v-if="subtitle">{{ subtitle }}</small>
      <slot />
    </div>
  </div>
</template>

<style scoped>
.staff-doctor-cell__photo { flex: none; border-radius: 50%; object-fit: cover; }
.staff-doctor-cell__link { color: #274481; text-decoration: none; }
</style>
