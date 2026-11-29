<script setup lang="ts">
import { formatText } from '@/locale/messages'
import { tr } from '@/locale/tr'

defineProps<{ active: 'brief' | 'audience' }>()

const stepIndex = { brief: 0, audience: 1 }
</script>

<template>
  <div class="steps-compact">
    <span class="steps-compact__count">{{
      formatText(tr.wizard.progress, { current: stepIndex[active] + 1, total: 4 })
    }}</span>
    <span class="steps-compact__title">{{ tr.wizard.steps[active] }}</span>
  </div>
  <ElSteps :active="stepIndex[active]" finish-status="success" align-center class="steps">
    <ElStep :title="tr.wizard.steps.brief" />
    <ElStep :title="tr.wizard.steps.audience" />
    <ElStep :title="tr.wizard.steps.content" :description="tr.common.comingSoon" status="wait" />
    <ElStep :title="tr.wizard.steps.approval" :description="tr.common.comingSoon" status="wait" />
  </ElSteps>
</template>

<style scoped>
.steps {
  margin-bottom: 24px;
}

.steps-compact {
  display: none;
}

@media (max-width: 767px) {
  .steps {
    display: none;
  }

  .steps-compact {
    display: flex;
    gap: 8px;
    align-items: baseline;
    margin-bottom: 12px;
  }

  .steps-compact__count {
    padding: 2px 8px;
    font-size: 12px;
    color: var(--el-color-primary);
    background: var(--el-color-primary-light-9);
    border-radius: 10px;
  }

  .steps-compact__title {
    font-weight: 600;
  }
}
</style>
