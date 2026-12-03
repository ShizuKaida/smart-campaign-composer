<script setup lang="ts">
import { computed } from 'vue'
import { useRouter } from 'vue-router'

import type { CampaignStatus } from '@/api/types'
import { STEP_ROUTES, WIZARD_STEPS, reachableSteps, type WizardStep } from '@/campaign/steps'
import { formatText } from '@/locale/messages'
import { tr } from '@/locale/tr'

const props = defineProps<{
  active: WizardStep
  /** With the campaign's id and status, the reachable steps can be opened; the new-campaign page has neither. */
  campaignId?: string
  status?: CampaignStatus
}>()

const router = useRouter()

const activeIndex = computed(() => WIZARD_STEPS.indexOf(props.active))
const reachable = computed(() => (props.status ? reachableSteps(props.status) : []))

function canOpen(step: WizardStep): boolean {
  return (
    props.campaignId !== undefined &&
    step !== 'brief' &&
    step !== props.active &&
    reachable.value.includes(step)
  )
}

function open(step: WizardStep) {
  if (canOpen(step) && step !== 'brief') {
    router.push({ name: STEP_ROUTES[step], params: { id: props.campaignId } })
  }
}
</script>

<template>
  <div class="steps-compact">
    <span class="steps-compact__count">{{
      formatText(tr.wizard.progress, { current: activeIndex + 1, total: WIZARD_STEPS.length })
    }}</span>
    <ElDropdown v-if="campaignId" trigger="click" @command="(step: WizardStep) => open(step)">
      <button type="button" class="steps-compact__title" :aria-label="tr.wizard.goTo">
        {{ tr.wizard.steps[active] }} ▾
      </button>
      <template #dropdown>
        <ElDropdownMenu>
          <ElDropdownItem
            v-for="step in WIZARD_STEPS"
            :key="step"
            :command="step"
            :disabled="!canOpen(step)"
          >
            {{ tr.wizard.steps[step] }}
          </ElDropdownItem>
        </ElDropdownMenu>
      </template>
    </ElDropdown>
    <span v-else class="steps-compact__title">{{ tr.wizard.steps[active] }}</span>
  </div>

  <ElSteps :active="activeIndex" finish-status="success" align-center class="steps">
    <ElStep v-for="step in WIZARD_STEPS" :key="step">
      <template #title>
        <button v-if="canOpen(step)" type="button" class="step-link" @click="open(step)">
          {{ tr.wizard.steps[step] }}
        </button>
        <span v-else>{{ tr.wizard.steps[step] }}</span>
      </template>
    </ElStep>
  </ElSteps>
</template>

<style scoped>
.steps {
  margin-bottom: 12px;
}

.step-link {
  padding: 0;
  font: inherit;
  color: var(--el-color-primary);
  cursor: pointer;
  background: none;
  border: 0;
  text-decoration: underline;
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
    align-items: center;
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
    display: inline-flex;
    align-items: center;
    min-height: 40px;
    padding: 0;
    font: inherit;
    font-weight: 600;
    color: inherit;
    cursor: pointer;
    background: none;
    border: 0;
  }

  span.steps-compact__title {
    cursor: default;
  }
}
</style>
