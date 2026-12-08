<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import { Save } from '@lucide/vue'
import StaffDetailBack from '../../../Components/staff/StaffDetailBack.vue'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import '../../../../css/staff-appointments.css'
import '../../../../css/staff-access.css'

defineOptions({ layout: StaffLayout })
defineProps({ modules: { type: Array, required: true }, backUrl: { type: String, required: true } })

const form = useForm({ label: '', key: '', module: '', description: '' })
</script>

<template>
  <Head title="Nuevo permiso" />
  <section>
    <StaffDetailBack :fallback="backUrl" />
    <header class="staff-page-heading">
      <h1>Nuevo permiso</h1>
    </header>
    <form class="staff-access-form" @submit.prevent="form.post('/staff/permissions', { preserveScroll: true })">
      <section class="staff-form-section">
        <h2>Datos del permiso</h2>
        <div class="staff-form-grid">
          <label class="staff-field">
            <span>Nombre</span>
            <input v-model.trim="form.label" maxlength="100" required />
            <small v-if="form.errors.label">{{ form.errors.label }}</small>
          </label>
          <label class="staff-field">
            <span>Clave</span>
            <input v-model.trim="form.key" maxlength="120" autocomplete="off" placeholder="citas.exportar" required />
            <small v-if="form.errors.key">{{ form.errors.key }}</small>
          </label>
          <label class="staff-field">
            <span>Módulo</span>
            <input v-model.trim="form.module" maxlength="100" list="staff-access-modules" required />
            <datalist id="staff-access-modules"><option v-for="module in modules" :key="module" :value="module" /></datalist>
            <small v-if="form.errors.module">{{ form.errors.module }}</small>
          </label>
          <label class="staff-field staff-field--wide">
            <span>Descripción</span>
            <textarea v-model.trim="form.description" maxlength="500" rows="3" />
            <small v-if="form.errors.description">{{ form.errors.description }}</small>
          </label>
        </div>
        <p class="staff-access-note">La clave debe coincidir con la que el sistema comprueba para permitir la acción.</p>
      </section>
      <div class="staff-access-actions">
        <button type="submit" class="staff-primary-action" :disabled="form.processing"><Save :size="16" aria-hidden="true" /> {{ form.processing ? 'Guardando…' : 'Registrar permiso' }}</button>
        <Link :href="backUrl" class="staff-secondary-action">Cancelar</Link>
      </div>
    </form>
  </section>
</template>
