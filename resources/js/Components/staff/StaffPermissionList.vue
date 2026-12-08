<script setup>
import { computed } from 'vue'
import { groupPermissions } from '../../Utils/staffPermissions'
import '../../../css/staff-access.css'

const props = defineProps({ permissions: { type: Array, required: true } })
const groups = computed(() => groupPermissions(props.permissions))
</script>

<template>
  <div v-if="groups.length" class="staff-permission-groups">
    <section v-for="[module, items] in groups" :key="module">
      <h3>{{ module }}</h3>
      <ul>
        <li v-for="permission in items" :key="permission.id">
          <span>{{ permission.label }}</span>
          <small>{{ permission.key }}</small>
        </li>
      </ul>
    </section>
  </div>
  <p v-else class="staff-access-note">Sin permisos asignados.</p>
</template>
