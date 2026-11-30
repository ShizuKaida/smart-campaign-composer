<script setup lang="ts">
import { computed } from 'vue'

import { formatText } from '@/locale/messages'
import { tr } from '@/locale/tr'

const props = defineProps<{ limit: { limit: number; longest: number } | undefined }>()

const over = computed(() => props.limit !== undefined && props.limit.longest > props.limit.limit)
</script>

<template>
  <span v-if="limit" class="counter" :class="{ 'counter--over': over }">
    {{ formatText(tr.contentStep.longestMessage, { longest: limit.longest, limit: limit.limit }) }}
  </span>
</template>

<style scoped>
.counter {
  font-size: 12px;
  color: var(--el-text-color-secondary);
}

.counter--over {
  color: var(--el-color-danger);
}
</style>
