<script setup>
import { computed } from 'vue'
import { Head, Link, usePage } from '@inertiajs/vue3'
import {
  AlertTriangle,
  ArrowUpRight,
  CalendarCheck,
  CalendarClock,
  CalendarDays,
  ChevronRight,
  CircleCheck,
  CircleUserRound,
  Clock3,
  FlaskConical,
  Stethoscope,
  Users,
} from '@lucide/vue'
import StaffStatCard from '../../Components/staff/StaffStatCard.vue'
import StaffLayout from '../../Layouts/StaffLayout.vue'

defineOptions({ layout: StaffLayout })
const props = defineProps({
  generatedAt: { type: String, required: true },
  todayLabel: { type: String, required: true },
  stats: { type: Object, required: true },
  weeklyAppointments: { type: Array, default: () => [] },
  statusDistribution: { type: Array, default: () => [] },
  upcomingAppointments: { type: Array, default: () => [] },
  recentResults: { type: Array, default: () => [] },
  canViewMedicalResults: { type: Boolean, default: false },
  status: { type: String, default: '' },
})

const page = usePage()
const firstName = computed(() => page.props.auth?.first_name || 'Administrador')
const totalStatuses = computed(() => props.statusDistribution.reduce((total, item) => total + item.count, 0))
const today = computed(() => props.generatedAt.slice(0, 10))
const statusChart = computed(() => {
  if (!totalStatuses.value) return { background: '#eef2f6' }
  let accumulated = 0
  const segments = props.statusDistribution.map((item) => {
    const start = accumulated
    accumulated += (item.count / totalStatuses.value) * 100
    return `${item.color} ${start}% ${accumulated}%`
  })
  return { background: `conic-gradient(${segments.join(', ')})` }
})

const cards = computed(() => [
  { label: 'Citas de hoy', value: props.stats.appointmentsToday, icon: CalendarDays, tone: 'primary', detail: 'Hoy', href: `/staff/appointments?date_from=${today.value}&date_to=${today.value}` },
  { label: 'Próximas citas', value: props.stats.upcomingAppointments, icon: CalendarClock, tone: 'sky', detail: 'Confirmadas', href: `/staff/appointments?date_from=${today.value}&status=confirmed` },
  { label: 'Clientes activos', value: props.stats.activeClients, icon: Users, tone: 'green', href: page.props.auth?.can_view_patients ? '/staff/clients?status=active' : '' },
  { label: 'Médicos activos', value: props.stats.activeDoctors, icon: Stethoscope, tone: 'violet', href: page.props.auth?.can_view_doctors ? '/staff/doctors?status=active' : '' },
  { label: 'Resultados borrador', value: props.stats.draftResults, icon: FlaskConical, tone: 'amber', detail: 'Pendientes', href: '/staff/medical-results?status=draft' },
  { label: 'Ausencias vigentes', value: props.stats.currentAlerts, icon: AlertTriangle, tone: 'rose', detail: 'Alertas', href: page.props.auth?.can_view_absences ? '/staff/schedules/absences?status=ongoing' : '' },
].filter((card) => card.value !== null))

const statusLabels = { confirmed: 'Confirmada', completed: 'Completada', cancelled: 'Cancelada', no_show: 'No asistió' }
const resultLabels = { draft: 'Borrador', published: 'Publicado', withdrawn: 'Retirado' }
</script>

<template>
  <Head title="Dashboard administrativo" />
  <section class="staff-dashboard">
    <header class="staff-page-heading">
      <h1>Hola, {{ firstName }}</h1>
      <div class="staff-page-heading__date"><CalendarCheck :size="20" /><span><small>Hoy</small>{{ todayLabel }}</span></div>
    </header>

    <div v-if="status" class="staff-feedback staff-feedback--success" role="status"><CircleCheck :size="19" /><span>{{ status }}</span></div>

    <div class="staff-stat-grid">
      <StaffStatCard v-for="card in cards" :key="card.label" v-bind="card" />
    </div>

    <div class="staff-dashboard__grid staff-dashboard__grid--charts">
      <article class="staff-panel staff-panel--chart">
        <header class="staff-panel__header"><div><h2>Citas de la semana</h2><p>Actividad programada durante los próximos siete días.</p></div><span>Semana actual</span></header>
        <div class="staff-bar-chart" aria-label="Citas de la semana">
          <div v-for="day in weeklyAppointments" :key="day.date" class="staff-bar-chart__column">
            <strong>{{ day.count }}</strong><Link :href="`/staff/appointments?date_from=${day.date}&date_to=${day.date}`" :aria-label="`Ver citas del ${day.label}`"><span :style="{ height: `${Math.max(day.percentage, day.count ? 8 : 2)}%` }"></span></Link><small>{{ day.label }}</small>
          </div>
        </div>
      </article>

      <article class="staff-panel">
        <header class="staff-panel__header"><div><h2>Estado de citas</h2><p>Distribución histórica registrada.</p></div></header>
        <div class="staff-donut">
          <div class="staff-donut__chart" :style="statusChart"><span><strong>{{ totalStatuses }}</strong><small>Total</small></span></div>
          <ul><li v-for="item in statusDistribution" :key="item.status"><Link :href="`/staff/appointments?status=${item.status}`"><span><i :style="{ background: item.color }"></i>{{ item.label }}</span><strong>{{ item.count }}</strong></Link></li></ul>
        </div>
      </article>
    </div>

    <div class="staff-dashboard__grid" :class="{ 'staff-dashboard__grid--content': canViewMedicalResults }">
      <article class="staff-panel staff-panel--table">
        <header class="staff-panel__header"><div><h2>Próximas citas</h2><p>Consultas ordenadas por fecha y turno.</p></div><Link href="/staff/appointments">Ver todas <ArrowUpRight :size="15" /></Link></header>
        <div v-if="upcomingAppointments.length" class="staff-table-wrap">
          <table class="staff-table"><thead><tr><th>Paciente</th><th>Doctor</th><th>Fecha</th><th>Turno</th><th>Estado</th></tr></thead><tbody>
            <tr v-for="appointment in upcomingAppointments" :key="appointment.uuid">
              <td><Link :href="`/staff/appointments/${appointment.uuid}`"><strong>{{ appointment.client }}</strong><small>{{ appointment.medicalArea }}</small></Link></td>
              <td>{{ appointment.doctor || 'Por asignar' }}<small v-if="appointment.consultingRoom">Consultorio {{ appointment.consultingRoom }}</small></td>
              <td>{{ appointment.dateLabel }}</td><td>#{{ appointment.turnNumber }}</td>
              <td><span class="staff-status" :class="`staff-status--${appointment.status}`">{{ statusLabels[appointment.status] }}</span></td>
            </tr>
          </tbody></table>
        </div>
        <div v-else class="staff-empty"><CalendarDays :size="26" /><strong>No hay citas próximas</strong><p>Las citas programadas aparecerán aquí.</p></div>
      </article>

      <article v-if="canViewMedicalResults" class="staff-panel">
        <header class="staff-panel__header"><div><h2>Resultados recientes</h2><p>Últimos registros clínicos creados.</p></div><Link href="/staff/medical-results">Ver módulo <ChevronRight :size="15" /></Link></header>
        <ul v-if="recentResults.length" class="staff-result-list">
          <li v-for="result in recentResults" :key="result.uuid"><span class="staff-result-list__icon"><FlaskConical :size="18" /></span><div><strong>{{ result.title }}</strong><small>{{ result.client }} · {{ result.createdAtLabel }}</small></div><span class="staff-status" :class="`staff-status--${result.status}`">{{ resultLabels[result.status] }}</span></li>
        </ul>
        <div v-else class="staff-empty staff-empty--compact"><FlaskConical :size="25" /><strong>No hay resultados registrados</strong><p>Los resultados recientes aparecerán aquí.</p></div>
      </article>
    </div>

    <div class="staff-quick-access">
      <Link v-if="page.props.auth?.can_view_patients" href="/staff/clients"><CircleUserRound :size="20" /><span><strong>Clientes</strong><small>Consultar expedientes</small></span><ChevronRight :size="17" /></Link>
      <Link v-if="page.props.auth?.can_view_schedules" href="/staff/schedules"><Clock3 :size="20" /><span><strong>Calendario</strong><small>Revisar disponibilidad</small></span><ChevronRight :size="17" /></Link>
      <Link v-if="canViewMedicalResults" href="/staff/medical-results"><FlaskConical :size="20" /><span><strong>Resultados</strong><small>Gestionar publicaciones</small></span><ChevronRight :size="17" /></Link>
    </div>
  </section>
</template>
