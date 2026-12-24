<script setup>
import { Head } from '@inertiajs/vue3'
import AccountProfile from '../../Components/AccountProfile.vue'
import StaffDetailBack from '../../Components/staff/StaffDetailBack.vue'
import StaffLayout from '../../Layouts/StaffLayout.vue'
import '../../../css/staff-appointments.css'

defineOptions({ layout: StaffLayout })

defineProps({ profile: { type: Object, required: true }, status: String })
</script>

<template>
  <Head title="Mi perfil" />
  <section class="staff-account-profile">
    <StaffDetailBack href="/staff" />
    <header class="staff-page-heading">
      <div>
        <h1>Mi perfil</h1>
        <p>Consulta tu información institucional, actualiza tu teléfono de contacto y gestiona la seguridad de tu cuenta.</p>
      </div>
    </header>
    <AccountProfile :profile="profile" :status="status" base-url="/staff/profile" staff />
  </section>
</template>
