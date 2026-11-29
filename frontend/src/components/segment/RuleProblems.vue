<script setup lang="ts">
import type { RuleProblem } from '@/api/types'
import { errorMessage } from '@/locale/messages'

defineProps<{ problems: RuleProblem[] | undefined }>()
</script>

<template>
  <ul v-if="problems?.length" class="problems">
    <li v-for="(problem, index) in problems" :key="index">
      {{ errorMessage(problem.code, problem.params) }}
    </li>
  </ul>
</template>

<style scoped>
.problems {
  padding: 0;
  margin: 4px 0 0;
  font-size: 13px;
  color: var(--el-color-danger);
  list-style: none;
}
</style>
