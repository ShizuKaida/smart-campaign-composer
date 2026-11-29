<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { fetchBackendHealth, type BackendHealth } from '@/api/health'
import { tr } from '@/locale/tr'

const status = ref<BackendHealth | 'checking'>('checking')

onMounted(async () => {
  status.value = await fetchBackendHealth()
})
</script>

<template>
  <main>
    <h1>{{ tr.appTitle }}</h1>
    <p>
      {{ tr.backendStatus.label }}:
      <strong data-testid="backend-status">{{ tr.backendStatus[status] }}</strong>
    </p>
  </main>
</template>
