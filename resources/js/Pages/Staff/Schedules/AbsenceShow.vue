<script setup>
import { Head, router, usePage } from '@inertiajs/vue3'
import { CalendarDays, CalendarX, CircleCheck, FileText, Pencil, ShieldCheck, Trash2, UserRound } from '@lucide/vue'
import { computed, ref } from 'vue'
import StaffDetailBack from '../../../Components/staff/StaffDetailBack.vue'
import StaffDetailCard from '../../../Components/staff/StaffDetailCard.vue'
import StaffDetailSummary from '../../../Components/staff/StaffDetailSummary.vue'
import StaffDoctorCell from '../../../Components/staff/StaffDoctorCell.vue'
import { useStaffConfirmation } from '../../../Composables/useStaffConfirmation'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import { absenceStatusClass, formatAbsenceTime } from '../../../Utils/doctorSchedule'
import { dateLabel, scheduleCopy } from '../../../Utils/scheduleCopy'
import AbsenceForm from './AbsenceForm.vue'
import '../../../../css/staff-appointments.css'
import '../../../../css/staff-schedules.css'

defineOptions({ layout: StaffLayout })

const props = defineProps({ absence: { type: Object, required: true }, canManage: Boolean, status: String })
const copy = scheduleCopy.es
const locale = 'es-DO'
const page = usePage()
const editing = ref(false)
const cancelling = ref(false)
const confirmAction = useStaffConfirmation()
const dateFrom = computed(() => dateLabel(props.absence.startsOn, locale, { dateStyle: 'long' }))
const dateTo = computed(() => dateLabel(props.absence.endsOn, locale, { dateStyle: 'long' }))

async function cancelAbsence() {
  if (cancelling.value || !await confirmAction({
    title: copy.cancelAbsence, message: copy.confirmCancel,
    cancelLabel: copy.close, confirmLabel: copy.cancelAbsence, variant: 'danger', icon: Trash2,
  })) return

  router.delete('/staff/schedules/absences/' + props.absence.id, {
    onStart: () => { cancelling.value = true },
    onFinish: () => { cancelling.value = false },
  })
}
</script>

<template>
  <Head :title="copy.detail" />
  <section class="staff-schedules">
    <StaffDetailBack fallback="/staff/schedules?tab=absences" />
    <header class="staff-page-heading staff-page-heading--actions">
      <h1>{{ copy.detail }}</h1>
      <button v-if="canManage && !editing" type="button" class="staff-secondary-action" :disabled="cancelling" @click="editing = true">
        <Pencil :size="16" aria-hidden="true" /> {{ copy.edit }}
      </button>
    </header>

    <p v-if="status" class="staff-feedback staff-feedback--success" role="status"><CircleCheck :size="18" aria-hidden="true" /> {{ status }}</p>
    <p v-if="page.props.errors?.schedule && !editing" class="staff-feedback staff-feedback--error" role="alert">{{ page.props.errors.schedule }}</p>

    <AbsenceForm v-if="editing && canManage" :absence="absence" :copy="copy" :locale="locale" @cancel="editing = false" @saved="editing = false" />

    <div class="staff-detail-layout" :class="{ 'staff-detail-layout--with-sidebar': canManage && !editing }">
      <div class="staff-detail-main">
        <StaffDetailSummary :title="copy[absence.type]" :subtitle="absence.startsOn === absence.endsOn ? dateFrom : `${dateFrom} – ${dateTo}`">
          <template #icon><CalendarX :size="25" aria-hidden="true" /></template>
          <template #status><span class="staff-status" :class="absenceStatusClass[absence.status]">{{ copy[absence.status] }}</span></template>
        </StaffDetailSummary>

        <div class="staff-detail-grid">
          <StaffDetailCard :title="copy.doctor" :icon="UserRound">
            <StaffDoctorCell class="staff-absence-doctor" :doctor="absence.doctor" :subtitle="absence.doctor.email ?? ''">
              <p class="staff-absence-doctor__room"><span>{{ copy.room }}</span> <strong>{{ absence.room || '—' }}</strong></p>
            </StaffDoctorCell>
          </StaffDetailCard>
          <StaffDetailCard :title="copy.absenceHours" :icon="CalendarDays">
            <dl>
              <div><dt>{{ copy.dateFrom }}</dt><dd>{{ dateFrom }}</dd></div>
              <div><dt>{{ copy.dateTo }}</dt><dd>{{ dateTo }}</dd></div>
              <div><dt>{{ copy.absenceHours }}</dt><dd>{{ formatAbsenceTime(absence, locale) }}</dd></div>
            </dl>
          </StaffDetailCard>
        </div>

        <StaffDetailCard :title="copy.reason" :icon="FileText">
          <p class="staff-absence-reason">{{ absence.reason || '—' }}</p>
        </StaffDetailCard>
      </div>

      <aside v-if="canManage && !editing" class="staff-detail-sidebar">
        <StaffDetailCard title="Acciones administrativas" :icon="ShieldCheck">
          <div class="staff-detail-actions">
            <button type="button" class="staff-secondary-action staff-detail-action--danger" :disabled="cancelling" @click="cancelAbsence">
              <Trash2 :size="16" aria-hidden="true" /> {{ copy.cancelAbsence }}
            </button>
          </div>
        </StaffDetailCard>
      </aside>
    </div>
  </section>
</template>
