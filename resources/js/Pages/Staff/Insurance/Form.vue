<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import { Save } from '@lucide/vue'
import { ref, watch } from 'vue'
import StaffDetailBack from '../../../Components/staff/StaffDetailBack.vue'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import '../../../../css/staff-appointments.css'
import '../../../../css/staff-insurance.css'

defineOptions({ layout: StaffLayout })

const props = defineProps({
  insurance: { type: Object, default: null },
  backUrl: { type: String, required: true },
})

const base = '/staff/insurance'
const title = props.insurance ? 'Editar seguro' : 'Nuevo seguro'
const form = useForm({ name: props.insurance?.name ?? '', sort_order: props.insurance?.sortOrder ?? 0, logo: null })
const logoPreview = ref(null)

watch(() => form.logo, (file, previous, onCleanup) => {
  logoPreview.value = file ? URL.createObjectURL(file) : null
  if (logoPreview.value) {
    const url = logoPreview.value
    onCleanup(() => URL.revokeObjectURL(url))
  }
})

function selectLogo(event) {
  form.logo = event.target.files[0] ?? null
  form.clearErrors('logo', 'insurance')
}

function save() {
  if (form.processing) return

  form.transform(data => props.insurance && data.logo ? { ...data, _method: 'put' } : data)
  if (!props.insurance) {
    form.post(base, { preserveScroll: true })
  } else if (form.logo) {
    form.post(base + '/' + props.insurance.id, { preserveScroll: true })
  } else {
    form.put(base + '/' + props.insurance.id, { preserveScroll: true })
  }
}
</script>

<template>
  <Head :title="title" />
  <section>
    <header class="staff-page-heading">
      <div><StaffDetailBack :fallback="backUrl" /><h1>{{ title }}</h1></div>
    </header>

    <p v-if="form.errors.insurance" class="staff-feedback staff-feedback--error" role="alert">{{ form.errors.insurance }}</p>
    <form class="staff-insurance-form" @submit.prevent="save">
      <section class="staff-form-section">
        <h2>Datos de la aseguradora</h2>
        <div class="staff-form-grid">
          <label class="staff-field">
            <span>Nombre</span>
            <input v-model.trim="form.name" maxlength="255" required />
            <small v-if="form.errors.name">{{ form.errors.name }}</small>
          </label>
          <label class="staff-field">
            <span>Orden en la portada</span>
            <input v-model.number="form.sort_order" type="number" min="0" max="65535" step="1" required />
            <small v-if="form.errors.sort_order">{{ form.errors.sort_order }}</small>
          </label>
          <label class="staff-field staff-field--wide">
            <span>{{ insurance ? 'Reemplazar logo' : 'Logo' }}</span>
            <input type="file" accept="image/png,image/jpeg,image/webp" :required="!insurance" @change="selectLogo" />
            <small>JPG, PNG o WebP. Máximo 5 MB.</small>
            <small v-if="form.errors.logo">{{ form.errors.logo }}</small>
          </label>
          <img v-if="logoPreview || insurance" :src="logoPreview || insurance.logo" alt="Vista previa del logo" class="staff-insurance-logo" />
        </div>
      </section>
      <div class="staff-insurance-actions">
        <button type="submit" class="staff-primary-action" :disabled="form.processing"><Save :size="16" aria-hidden="true" /> {{ form.processing ? 'Guardando…' : 'Guardar' }}</button>
        <Link :href="backUrl" class="staff-secondary-action">Cancelar</Link>
      </div>
    </form>
  </section>
</template>
