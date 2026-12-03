<script setup lang="ts">
import { computed } from 'vue'
import { useRouter } from 'vue-router'
import { Check } from '@element-plus/icons-vue'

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

  <!-- Done steps are filled, the current one is ringed; a step the campaign can open is a button (D-89). -->
  <ol class="steps" :aria-label="tr.wizard.label">
    <li
      v-for="(step, index) in WIZARD_STEPS"
      :key="step"
      class="steps__item"
      :class="{ 'is-done': index < activeIndex, 'is-active': index === activeIndex }"
    >
      <button
        v-if="canOpen(step)"
        type="button"
        class="steps__step steps__step--link"
        @click="open(step)"
      >
        <span class="steps__dot">
          <ElIcon v-if="index < activeIndex"><Check /></ElIcon>
          <template v-else>{{ index + 1 }}</template>
        </span>
        <span class="steps__label">{{ tr.wizard.steps[step] }}</span>
      </button>
      <span v-else class="steps__step" :aria-current="index === activeIndex ? 'step' : undefined">
        <span class="steps__dot">
          <ElIcon v-if="index < activeIndex"><Check /></ElIcon>
          <template v-else>{{ index + 1 }}</template>
        </span>
        <span class="steps__label">{{ tr.wizard.steps[step] }}</span>
      </span>
    </li>
  </ol>
</template>

<style scoped>
.steps {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  margin: 0 0 12px;
  padding: 0;
  list-style: none;
}

.steps__item {
  position: relative;
  display: flex;
  justify-content: center;
}

/* The line from the previous step, orange once this step is reached. */
.steps__item + .steps__item::before {
  position: absolute;
  top: 21px;
  right: calc(50% + 24px);
  left: calc(-50% + 24px);
  height: 2px;
  content: '';
  background: var(--el-border-color);
  border-radius: 1px;
}

.steps__item.is-done::before,
.steps__item.is-active::before {
  background: var(--el-color-primary);
}

.steps__step {
  display: inline-flex;
  flex-direction: column;
  gap: 6px;
  align-items: center;
  padding: 6px 14px;
  font: inherit;
  font-size: 13px;
  color: var(--el-text-color-secondary);
  background: none;
  border: 0;
  border-radius: 12px;
}

.steps__step--link {
  cursor: pointer;
  transition: background-color 0.15s ease;
}

.steps__step--link:hover {
  background: var(--el-color-primary-light-9);
}

.steps__step--link:focus-visible {
  outline: 2px solid var(--el-color-primary);
  outline-offset: 2px;
}

.steps__dot {
  display: grid;
  place-items: center;
  width: 30px;
  height: 30px;
  font-size: 13px;
  font-weight: 700;
  color: var(--el-text-color-secondary);
  background: var(--el-bg-color);
  border: 2px solid var(--el-border-color);
  border-radius: 50%;
}

.is-done .steps__dot {
  color: #fff;
  background: var(--el-color-primary);
  border-color: var(--el-color-primary);
}

.is-active .steps__dot {
  color: var(--el-color-primary);
  border-color: var(--el-color-primary);
  box-shadow: 0 0 0 4px var(--el-color-primary-light-8);
}

.is-done .steps__label {
  color: var(--el-text-color-regular);
}

.is-active .steps__label {
  font-weight: 700;
  color: var(--el-text-color-primary);
}

@media (prefers-reduced-motion: reduce) {
  .steps__step--link {
    transition: none;
  }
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
