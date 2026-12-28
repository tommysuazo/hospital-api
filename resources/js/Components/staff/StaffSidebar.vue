<script setup>
import { computed } from 'vue'
import { Link, usePage } from '@inertiajs/vue3'
import {
  Activity,
  CalendarDays,
  CalendarX,
  FlaskConical,
  KeyRound,
  LayoutDashboard,
  ScrollText,
  Settings,
  Shapes,
  ShieldCheck,
  Stethoscope,
  UserCog,
  Users,
  X,
} from '@lucide/vue'
import navLogo from '../../Assets/images/nav-logo.png'

defineProps({ open: { type: Boolean, default: false } })
const emit = defineEmits(['close'])
const page = usePage()

const groups = computed(() => [
  {
    label: 'Operación',
    items: [
      { label: 'Dashboard', href: '/staff', icon: LayoutDashboard },
      { label: 'Citas', href: '/staff/appointments', icon: CalendarDays },
      ...(page.props.auth?.can_view_patients ? [
        { label: 'Clientes', href: '/staff/clients', icon: Users },
      ] : []),
      ...(page.props.auth?.can_view_doctors ? [
        { label: 'Médicos', href: '/staff/doctors', icon: Stethoscope },
      ] : []),
      ...(page.props.auth?.can_view_medical_results ? [
        { label: 'Resultados médicos', href: '/staff/medical-results', icon: FlaskConical },
      ] : []),
      ...(page.props.auth?.can_view_schedules ? [
        { label: 'Calendario', href: '/staff/schedules', icon: CalendarDays },
      ] : []),
      ...(page.props.auth?.can_view_absences ? [
        { label: 'Ausencias', href: '/staff/schedules/absences', icon: CalendarX },
      ] : []),
    ],
  },
  {
    label: 'Recursos',
    items: [
      ...(page.props.auth?.can_view_medical_areas ? [
        { label: 'Áreas médicas', href: '/staff/medical-areas', icon: Shapes },
      ] : []),
      ...(page.props.auth?.can_view_medical_services ? [
        { label: 'Servicios médicos', href: '/staff/medical-services', icon: Activity },
      ] : []),
      ...(page.props.auth?.can_view_insurances ? [
        { label: 'Seguros', href: '/staff/insurance', icon: ShieldCheck },
      ] : []),
    ],
  },
  {
    label: 'Sistema',
    items: [
      ...(page.props.auth?.can_view_users ? [
        { label: 'Personal', href: '/staff/users', icon: UserCog },
      ] : []),
      ...(page.props.auth?.can_view_roles || page.props.auth?.can_view_permissions ? [
        { label: 'Roles y permisos', href: page.props.auth.can_view_roles ? '/staff/roles' : '/staff/permissions', icon: KeyRound },
      ] : []),
      ...(page.props.auth?.can_view_audit ? [
        { label: 'Auditoría', href: '/staff/audit', icon: ScrollText },
      ] : []),
      { label: 'Configuración', href: '/staff/settings', icon: Settings },
    ],
  },
])

function isActive(href) {
  if (href === '/staff/schedules') {
    return page.url.split('?')[0] === href
  }

  if (href === '/staff/roles' || href === '/staff/permissions') {
    return /^\/staff\/(roles|permissions)(?:[/?]|$)/.test(page.url)
  }

  return href === '/staff'
    ? page.url === '/staff' || page.url.startsWith('/staff?')
    : page.url === href || page.url.startsWith(`${href}/`) || page.url.startsWith(`${href}?`)
}
</script>

<template>
  <button v-if="open" type="button" class="staff-sidebar__overlay" aria-label="Cerrar menú" @click="emit('close')"></button>
  <aside class="staff-sidebar" :class="{ 'staff-sidebar--open': open }">
    <div class="staff-sidebar__brand">
      <Link href="/staff" class="staff-sidebar__logo" aria-label="Panel administrativo" @click="emit('close')">
        <img :src="navLogo" alt="Centro Médico Oriental" />
      </Link>
      <span>Portal administrativo</span>
      <button type="button" class="staff-sidebar__close" aria-label="Cerrar menú" @click="emit('close')"><X :size="20" /></button>
    </div>

    <nav class="staff-sidebar__nav" aria-label="Navegación administrativa">
      <section v-for="group in groups" :key="group.label" class="staff-sidebar__group">
        <p>{{ group.label }}</p>
        <ul>
          <li v-for="item in group.items" :key="item.href">
            <Link
              :href="item.href"
              class="staff-sidebar__item"
              :class="{ 'staff-sidebar__item--active': isActive(item.href) }"
              :aria-current="isActive(item.href) ? 'page' : undefined"
              @click="emit('close')"
            >
              <component :is="item.icon" :size="18" />
              <span>{{ item.label }}</span>
            </Link>
          </li>
        </ul>
      </section>
    </nav>

    <div class="staff-sidebar__footer"><span>CMO Admin</span><small>Versión inicial</small></div>
  </aside>
</template>
