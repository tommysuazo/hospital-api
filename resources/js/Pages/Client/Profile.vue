<script setup>
import { Head } from '@inertiajs/vue3'
import AccountProfile from '../../Components/AccountProfile.vue'
import ClientPortalLayout from '../../Layouts/ClientPortalLayout.vue'

defineOptions({ layout: ClientPortalLayout })

defineProps({ profile: { type: Object, required: true }, status: String })
</script>

<template>
  <Head title="Mi perfil" />
  <section>
    <header class="client-dashboard__heading"><h1>Mi perfil</h1></header>
    <AccountProfile :profile="profile" :status="status" base-url="/portal/profile" />
  </section>
</template>
