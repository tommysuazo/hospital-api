<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import { ArrowLeft, Save } from '@lucide/vue'
import { computed } from 'vue'
import SelectDropdown from '../../../Components/SelectDropdown.vue'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import '../../../../css/staff-appointments.css'
import '../../../../css/staff-medical-services.css'

defineOptions({ layout: StaffLayout })

const props = defineProps({
  service: { type: Object, default: null },
  categories: { type: Array, required: true },
  backUrl: { type: String, required: true },
})

const base = '/staff/medical-services'
const title = props.service ? 'Editar servicio médico' : 'Nuevo servicio médico'
const languages = { es: 'Español', en: 'Inglés' }
const categoryOptions = computed(() => props.categories.map(category => ({
  value: category.id,
  label: category.isActive ? category.name : `${category.name} (inactiva)`,
})))

const form = useForm({
  category_id: props.service?.category?.id ?? '',
  sort_order: props.service?.sortOrder ?? 0,
  translations: {
    es: { name: '', short_description: '', description: '', ...props.service?.translations?.es },
    en: { name: '', short_description: '', description: '', ...props.service?.translations?.en },
  },
})

function save() {
  if (form.processing || !props.categories.length) return

  if (props.service) form.put(base + '/' + props.service.id, { preserveScroll: true })
  else form.post(base, { preserveScroll: true })
}
</script>

<template>
  <Head :title="title" />
  <section class="staff-medical-services">
    <header class="staff-page-heading">
      <div>
        <Link :href="backUrl" class="staff-secondary-action staff-secondary-action--back"><ArrowLeft :size="16" aria-hidden="true" /> Volver</Link>
        <h1>{{ title }}</h1>
      </div>
    </header>

    <p v-if="!categories.length" class="staff-feedback staff-feedback--error" role="alert">Debe existir al menos una categoría para guardar un servicio.</p>
    <form class="staff-medical-services__content" @submit.prevent="save">
      <section class="staff-form-section">
        <h2>Datos del servicio</h2>
        <div class="staff-form-grid">
          <SelectDropdown
            v-model="form.category_id"
            class="staff-field"
            trigger-id="medical-service-category"
            label="Categoría"
            :options="categoryOptions"
            :error="form.errors.category_id"
            required
          />
          <label class="staff-field">
            <span>Orden en el catálogo</span>
            <input v-model.number="form.sort_order" type="number" min="0" max="4294967295" step="1" required />
            <small v-if="form.errors.sort_order">{{ form.errors.sort_order }}</small>
          </label>
        </div>
      </section>

      <section v-for="(language, locale) in languages" :key="locale" class="staff-form-section">
        <h2>{{ language }}</h2>
        <div class="staff-form-grid">
          <label class="staff-field staff-field--wide">
            <span>Nombre <em v-if="locale === 'en'">Opcional</em></span>
            <input v-model.trim="form.translations[locale].name" maxlength="255" :required="locale === 'es'" />
            <small v-if="form.errors[`translations.${locale}.name`]">{{ form.errors[`translations.${locale}.name`] }}</small>
          </label>
          <label class="staff-field staff-field--wide">
            <span>Descripción breve</span>
            <textarea v-model.trim="form.translations[locale].short_description" rows="3" maxlength="2000" />
            <small v-if="form.errors[`translations.${locale}.short_description`]">{{ form.errors[`translations.${locale}.short_description`] }}</small>
          </label>
          <label class="staff-field staff-field--wide">
            <span>Descripción completa</span>
            <textarea v-model.trim="form.translations[locale].description" rows="5" maxlength="20000" />
            <small v-if="form.errors[`translations.${locale}.description`]">{{ form.errors[`translations.${locale}.description`] }}</small>
          </label>
        </div>
      </section>

      <div class="staff-medical-services__actions">
        <button type="submit" class="staff-primary-action" :disabled="form.processing || !categories.length">
          <Save :size="16" aria-hidden="true" /> {{ form.processing ? 'Guardando…' : 'Guardar' }}
        </button>
        <Link :href="backUrl" class="staff-secondary-action">Cancelar</Link>
      </div>
    </form>
  </section>
</template>
