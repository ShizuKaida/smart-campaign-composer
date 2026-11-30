<script setup lang="ts">
import type { ContentPreview, RuleProblem } from '@/api/types'
import { errorMessage, formatText } from '@/locale/messages'
import { tr } from '@/locale/tr'

import { fieldLabel } from './fieldLabel'

defineProps<{
  preview: ContentPreview | null
  problems: RuleProblem[]
  checking: boolean
  /** List every problem here; the content editor shows them next to their fields instead. */
  listProblems?: boolean
}>()
</script>

<template>
  <div class="check">
    <p v-if="checking" class="check__muted">{{ tr.contentStep.checking }}</p>
    <template v-else-if="preview">
      <p class="check__muted">
        {{ formatText(tr.contentStep.recipients, { count: preview.recipients }) }}
      </p>
      <p v-if="preview.sample" class="check__muted">
        <strong>{{ tr.contentStep.sample }}:</strong>
        {{ preview.sample.first_name }} {{ preview.sample.last_name }}
        <span class="check__hint">{{ tr.contentStep.sampleHint }}</span>
      </p>
    </template>
    <p v-if="!checking && preview && problems.length === 0" class="check__ok">
      {{ tr.contentStep.checkPassed }}
    </p>
    <ul v-if="!checking && listProblems && problems.length > 0" class="check__problems">
      <li v-for="(problem, index) in problems" :key="index">
        <strong>{{ fieldLabel(problem.path) }}:</strong>
        {{ errorMessage(problem.code, problem.params) }}
      </li>
    </ul>
  </div>
</template>

<style scoped>
.check p {
  margin: 0 0 4px;
}

.check__muted {
  font-size: 13px;
  color: var(--el-text-color-secondary);
}

.check__hint {
  display: block;
  font-size: 12px;
}

.check__ok {
  font-size: 13px;
  color: var(--el-color-success);
}

.check__problems {
  padding: 0;
  margin: 0;
  font-size: 13px;
  color: var(--el-color-danger);
  list-style: none;
}
</style>
