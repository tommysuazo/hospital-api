<script setup>
import { Head } from '@inertiajs/vue3'
import AboutSection from '../../Components/AboutSection.vue'
import ContactSection from '../../Components/ContactSection.vue'
import HeroSection from '../../Components/HeroSection.vue'
import InsuranceSection from '../../Components/InsuranceSection.vue'
import ServicesSection from '../../Components/ServicesSection.vue'
import MedicalAreasSection from '../../Components/MedicalAreasSection.vue'
import TestimonialsSection from '../../Components/TestimonialsSection.vue'
import PublicLayout from '../../Layouts/PublicLayout.vue'

defineOptions({ layout: PublicLayout })

defineProps({
  medicalAreas: { type: Array, default: () => [] },
  medicalServices: { type: Array, default: () => [] },
  insurances: { type: Array, default: () => [] },
})
</script>

<template>
  <Head title="Inicio" />
  <main>
    <HeroSection />
    <ServicesSection :medical-services="medicalServices" />
    <MedicalAreasSection :medical-areas="medicalAreas" />
    <InsuranceSection :insurances="insurances" />
    <AboutSection />
    <TestimonialsSection />
    <ContactSection />
  </main>
</template>
