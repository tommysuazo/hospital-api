<script setup>
import { Link } from '@inertiajs/vue3'
import { ArrowRight, Baby, FlaskConical, HeartPulse, MessageCircle, Microscope, ScanLine, Scissors, Search, Stethoscope, Wind } from '@lucide/vue'
import { computed, ref } from 'vue'
import { useLanguage } from '../../Composables/useLanguage'
import { normalize } from '../../Utils/directoryUtils'
import '../../../css/services-page.css'

const props = defineProps({
  medicalServiceCategories: { type: Array, default: () => [] },
})

const { language, t } = useLanguage()
const searchInput = ref('')
const searchQuery = ref('')
const selectedCategory = ref(null)

const categoryIcons = {
  'clinical-laboratory': FlaskConical,
  'diagnostic-imaging': ScanLine,
  'endoscopic-procedures': Microscope,
  'obstetric-procedures': Baby,
  'cardiovascular-studies': HeartPulse,
  'respiratory-tests': Wind,
  'surgical-procedures': Scissors,
}

const categories = computed(() => props.medicalServiceCategories.map((category) => ({
  id: category.id,
  slug: category.slug,
  name: category.names?.[language.value] || category.names?.es || category.slug,
  services: category.medicalServices.map((service) => {
    const translation = service.translations?.[language.value]
      || service.translations?.es
      || {}

    return {
      id: service.id,
      name: translation.name || service.slug,
      url: service.url,
    }
  }),
})))

const visibleCategories = computed(() => {
  const query = normalize(searchQuery.value)

  return categories.value
    .filter((category) => selectedCategory.value === null || category.id === selectedCategory.value)
    .map((category) => ({
      ...category,
      services: normalize(category.name).includes(query)
        ? category.services
        : category.services.filter((service) => normalize(service.name).includes(query)),
    }))
    .filter((category) => category.services.length)
})

function servicesCountLabel(count) {
  return count === 1
    ? t.value.servicesPage.availableService
    : t.value.servicesPage.availableServices
}
</script>

<template>
  <div class="services-page">
    <section class="services-directory" aria-labelledby="services-page-title">
      <header class="services-directory__header">
        <h1 id="services-page-title" class="services-directory__title">
          {{ t.servicesPage.title }}
        </h1>

        <div v-if="categories.length" class="services-search">
          <form class="services-search__form" role="search" @submit.prevent="searchQuery = searchInput">
            <div class="services-search__field">
              <Search :size="18" aria-hidden="true" />
              <input
                v-model.trim="searchInput"
                type="search"
                :aria-label="t.servicesPage.searchLabel"
                :placeholder="t.servicesPage.searchPlaceholder"
                aria-controls="services-catalog"
                @search="searchQuery = searchInput"
              />
            </div>
            <button type="submit" class="services-search__submit">
              {{ t.servicesPage.searchLabel }}<ArrowRight :size="16" aria-hidden="true" />
            </button>
          </form>

          <div class="services-search__filters" role="group" :aria-label="t.servicesPage.quickFilters">
            <span>{{ t.servicesPage.quickFilters }}</span>
            <button
              type="button"
              :aria-pressed="selectedCategory === null"
              aria-controls="services-catalog"
              @click="selectedCategory = null"
            >{{ t.servicesPage.allCategories }}</button>
            <button
              v-for="category in categories"
              :key="category.id"
              type="button"
              :aria-pressed="selectedCategory === category.id"
              aria-controls="services-catalog"
              @click="selectedCategory = category.id"
            >{{ category.name }} ({{ category.services.length }})</button>
          </div>
        </div>
      </header>

      <div class="services-directory__container">
        <div v-if="visibleCategories.length" id="services-catalog" class="services-directory__grid">
          <article
            v-for="category in visibleCategories"
            :key="category.id"
            class="service-category"
            :aria-labelledby="'service-category-title-' + category.id"
          >
            <header class="service-category__header">
              <span class="service-category__icon" aria-hidden="true">
                <component :is="categoryIcons[category.slug] || Stethoscope" :size="23" />
              </span>

              <h2 :id="'service-category-title-' + category.id" class="service-category__title">
                {{ category.name }}
              </h2>

              <span class="service-category__count">
                <strong>{{ category.services.length }}</strong>
                {{ servicesCountLabel(category.services.length) }}
              </span>
            </header>

            <nav class="service-category__list" :aria-label="category.name">
              <Link
                v-for="service in category.services"
                :key="service.id"
                class="service-category__link"
                :href="service.url"
              >
                <span class="service-category__marker" aria-hidden="true"></span>
                <span>{{ service.name }}</span>
                <ArrowRight :size="16" class="service-category__arrow" aria-hidden="true" />
              </Link>
            </nav>
          </article>
        </div>

        <div v-else id="services-catalog" class="services-directory__empty" role="status">
          <span class="services-directory__empty-icon" aria-hidden="true">
            <Stethoscope :size="26" />
          </span>
          <h2>{{ categories.length ? t.servicesPage.noResultsTitle : t.servicesPage.emptyTitle }}</h2>
          <p>{{ categories.length ? t.servicesPage.noResultsDescription : t.servicesPage.emptyDescription }}</p>
        </div>

        <section class="services-help" aria-labelledby="services-help-title">
          <span class="services-help__icon" aria-hidden="true"><MessageCircle :size="28" /></span>
          <div class="services-help__content">
            <h2 id="services-help-title">{{ t.servicesPage.help.title }}</h2>
            <p>{{ t.servicesPage.help.description }}</p>
          </div>
          <a class="services-help__link" href="https://wa.me/18095562555" target="_blank" rel="noopener noreferrer">
            {{ t.servicesPage.help.whatsapp }}
          </a>
        </section>
      </div>
    </section>
  </div>
</template>
