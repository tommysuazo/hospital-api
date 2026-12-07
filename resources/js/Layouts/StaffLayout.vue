<script setup>
import { usePage } from '@inertiajs/vue3'
import { ref, watch } from 'vue'
import StaffConfirmationDialog from '../Components/staff/StaffConfirmationDialog.vue'
import StaffSidebar from '../Components/staff/StaffSidebar.vue'
import StaffTopbar from '../Components/staff/StaffTopbar.vue'
import { provideStaffConfirmation } from '../Composables/useStaffConfirmation'
import { provideStaffNavigation } from '../Composables/useStaffNavigation'
import '../../css/staff-portal.css'

const sidebarOpen = ref(false)
const page = usePage()
const { confirmation, finishConfirmation } = provideStaffConfirmation()
provideStaffNavigation()

watch(() => page.url, () => finishConfirmation(false))
</script>

<template>
  <div class="staff-portal">
    <StaffSidebar :open="sidebarOpen" @close="sidebarOpen = false" />
    <div class="staff-portal__workspace">
      <StaffTopbar @menu="sidebarOpen = true" />
      <main class="staff-portal__main" :class="{ 'staff-portal__main--doctor-detail': page.component === 'Staff/Doctors/Show' }">
        <slot />
      </main>
    </div>
    <StaffConfirmationDialog
      v-if="confirmation"
      v-bind="confirmation"
      :open="true"
      @update:open="finishConfirmation(false)"
      @confirm="finishConfirmation(true)"
    />
  </div>
</template>
