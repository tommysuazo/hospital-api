<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import { ArrowLeft, CirclePause, CirclePlay, Pencil } from '@lucide/vue'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import '../../../../css/staff-appointments.css'
import '../../../../css/staff-medical-services.css'

defineOptions({ layout: StaffLayout })

const props = defineProps({
  service: { type: Object, required: true },
  backUrl: { type: String, required: true },
  canEdit: Boolean,
  status: String,
})

const url = '/staff/medical-services/' + props.service.id
const languages = { es: 'Español', en: 'Inglés' }
const form = useForm({ is_active: props.service.isActive })

function changeStatus() {
  const active = !props.service.isActive
  const action = active ? 'activar' : 'desactivar'
  if (form.processing || !window.confirm(`¿Quieres ${action} «${props.service.name}»?`)) return

  form.is_active = active
  form.patch(url + '/status', { preserveScroll: true })
}
</script>

<template>
  <Head :title="service.name" />
  <section class="staff-medical-services">
    <header class="staff-page-heading staff-page-heading--actions">
      <div>
        <Link :href="backUrl" class="staff-secondary-action staff-secondary-action--back"><ArrowLeft :size="16" aria-hidden="true" /> Volver</Link>
        <h1>{{ service.name }}</h1>
      </div>
      <div v-if="canEdit" class="staff-medical-services__actions">
        <Link :href="url + '/edit'" class="staff-secondary-action"><Pencil :size="16" aria-hidden="true" /> Editar</Link>
        <button type="button" class="staff-secondary-action" :class="{ 'staff-medical-services__deactivate': service.isActive }" :disabled="form.processing" @click="changeStatus">
          <CirclePause v-if="service.isActive" :size="16" aria-hidden="true" />
          <CirclePlay v-else :size="16" aria-hidden="true" />
          {{ service.isActive ? 'Desactivar' : 'Activar' }}
        </button>
      </div>
    </header>

    <p v-if="status" class="staff-feedback staff-feedback--success" role="status">{{ status }}</p>
    <p v-if="form.errors.is_active" class="staff-feedback staff-feedback--error" role="alert">{{ form.errors.is_active }}</p>
    <div class="staff-medical-services__content">
      <section class="staff-form-section">
        <h2>Datos del servicio</h2>
        <dl>
          <div><dt>Estado</dt><dd><span class="staff-status" :class="service.isActive ? 'staff-status--completed' : 'staff-status--cancelled'">{{ service.isActive ? 'Activo' : 'Inactivo' }}</span></dd></div>
          <div><dt>Categoría</dt><dd>{{ service.category?.name ?? 'Categoría no disponible' }}<template v-if="service.category && !service.category.isActive"> (inactiva)</template></dd></div>
          <div><dt>Orden en el catálogo</dt><dd>{{ service.sortOrder }}</dd></div>
          <div><dt>Identificador público</dt><dd>{{ service.slug }}</dd></div>
        </dl>
        <p v-if="service.isActive && !service.category?.isActive" class="staff-medical-services__notice">El servicio aparecerá en el catálogo cuando tenga una categoría activa.</p>
      </section>

      <template v-for="(translation, locale) in service.translations" :key="locale">
        <section v-if="translation" class="staff-form-section">
          <h2>{{ languages[locale] }}</h2>
          <dl>
            <div><dt>Nombre</dt><dd>{{ translation.name }}</dd></div>
            <div><dt>Descripción breve</dt><dd>{{ translation.short_description || '—' }}</dd></div>
            <div><dt>Descripción completa</dt><dd>{{ translation.description || '—' }}</dd></div>
          </dl>
        </section>
      </template>
    </div>
  </section>
</template>
