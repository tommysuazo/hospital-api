<script setup>
import { Link } from '@inertiajs/vue3'
import { ArrowRight, Clock, DoorClosed, Phone, User } from '@lucide/vue'
import { computed } from 'vue'
import { availabilityLabel, isAvailableOnDate } from '../../Utils/directoryUtils'

const props = defineProps({
  doctor: { type: Object, required: true },
  today: { type: Date, required: true },
  english: { type: Boolean, default: false },
})

const displayName = computed(() => {
  const { gender, name } = props.doctor

  if (gender === 'male') return `Dr. ${name}`
  if (gender === 'female') return `Dra. ${name}`
  return name
})

const consultationDays = computed(() => {
  const labels = props.english
    ? ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']
    : ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb']

  return [1, 2, 3, 4, 5, 6, 0]
    .filter((day) => props.doctor.workDays.includes(day))
    .map((day) => labels[day])
    .join(' - ')
})

const appointmentMessage = computed(() => props.english
  ? `Hello, I would like to request an appointment with ${props.doctor.name}. Please confirm the available times.`
  : `Hola, quisiera solicitar una cita con ${props.doctor.name}. ¿Podrían confirmarme los horarios disponibles?`)

const whatsappUrl = computed(() => `https://wa.me/18095562555?text=${encodeURIComponent(appointmentMessage.value)}`)
const availability = computed(() => availabilityLabel(props.doctor, props.today, props.english))
const availableToday = computed(() => isAvailableOnDate(props.doctor, props.today))
</script>

<template>
  <article class="specialist-card">
    <div class="specialist-card__image">
      <img class="specialist-card__photo" :src="doctor.photo" :alt="doctor.name" />
      <span v-if="doctor.medicalAreas.length" class="specialist-card__areas">{{ doctor.medicalAreas.join(' · ') }}</span>
    </div>
    <div class="specialist-card__content">
      <h2>{{ displayName }}</h2>
      <p v-if="doctor.title" class="specialist-card__title">{{ doctor.title }}</p>

      <div v-if="doctor.room || doctor.ext" class="specialist-card__details">
        <span v-if="doctor.room">
          <DoorClosed :size="14" aria-hidden="true" />{{ english ? 'Room' : 'Consultorio' }} {{ doctor.room }}
        </span>
        <span v-if="doctor.ext" class="specialist-card__extension">
          <Phone :size="14" aria-hidden="true" />Ext. {{ doctor.ext }}
        </span>
      </div>

      <div class="specialist-card__schedule">
        <span v-if="consultationDays" class="specialist-card__days">
          <Clock :size="14" aria-hidden="true" />{{ consultationDays }}
        </span>
        <span class="specialist-card__availability" :class="{ 'specialist-card__availability--today': availableToday }">
          {{ availability }}
        </span>
      </div>
      <div class="specialist-card__actions">
        <Link class="specialist-card__profile" :href="doctor.url">
          {{ english ? 'Profile' : 'Perfil' }}<User :size="13" />
        </Link>
        <a
          class="specialist-card__book"
          :href="whatsappUrl"
          target="_blank"
          rel="noopener noreferrer"
          :aria-label="`${english ? 'Request an appointment with' : 'Solicitar cita con'} ${doctor.name} ${english ? 'via WhatsApp' : 'por WhatsApp'}`"
        >
          {{ english ? 'Book' : 'Agendar' }}<ArrowRight :size="14" />
        </a>
      </div>
    </div>
  </article>
</template>
