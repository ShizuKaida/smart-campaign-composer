<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Check } from '@element-plus/icons-vue'

import { sendApi } from '@/api/endpoints'
import { toApiError } from '@/api/http'
import type { Campaign, Catalog, RuleProblem, SendPlan, SendSettings } from '@/api/types'
import { fieldLabel } from '@/components/content/fieldLabel'
import { errorMessage, formatText } from '@/locale/messages'
import { tr } from '@/locale/tr'
import { formatTurkeyTime } from '@/send/time'

import SendSettingsForm from './SendSettingsForm.vue'

const PLAN_DELAY_MS = 300

const props = defineProps<{
  campaign: Campaign
  sending: Catalog['sending']
  /** False while a channel check is running or has failed; the backend checks again on approval (D-84). */
  checksPassed: boolean
}>()
const emit = defineEmits<{ approved: [campaign: Campaign]; back: [] }>()

const settings = ref<SendSettings>({
  mode: 'immediate',
  quiet_start: props.sending.quiet_start,
  quiet_end: props.sending.quiet_end,
})
const plan = ref<SendPlan | null>(null)
const planning = ref(false)
const planError = ref<string | null>(null)
const approving = ref(false)
const approveError = ref<string | null>(null)
const blocked = ref<RuleProblem[]>([])
const fieldErrors = reactive<Record<string, string>>({})

let planTimer: ReturnType<typeof setTimeout> | undefined
let planRun = 0

const missingStart = computed(
  () => settings.value.mode === 'scheduled' && !settings.value.starts_at,
)
const canApprove = computed(() => props.checksPassed && !approving.value && !missingStart.value)
const planText = computed(() =>
  plan.value === null
    ? null
    : formatText(
        plan.value.shifted_by_quiet_hours ? tr.sendStep.planShifted : tr.sendStep.planSendAt,
        {
          time: formatTurkeyTime(plan.value.send_at, props.sending.timezone),
        },
      ),
)

function clearFieldErrors() {
  for (const key of Object.keys(fieldErrors)) {
    delete fieldErrors[key]
  }
}

/** Laravel's own field messages are not shown (D-56); the field is marked with the generic validation text. */
function markFields(fields: Record<string, string[]>) {
  clearFieldErrors()

  for (const field of Object.keys(fields)) {
    fieldErrors[field] = tr.errors.validation_failed!
  }
}

function schedulePlan(delay = PLAN_DELAY_MS) {
  clearTimeout(planTimer)
  ++planRun
  planError.value = null
  clearFieldErrors()

  if (missingStart.value) {
    plan.value = null
    planning.value = false
    return
  }

  planning.value = true

  if (delay === 0) {
    void fetchPlan()
  } else {
    planTimer = setTimeout(fetchPlan, delay)
  }
}

async function fetchPlan() {
  const run = ++planRun

  try {
    const response = await sendApi.plan(props.campaign.id, settings.value)

    if (run === planRun) {
      plan.value = response.data
    }
  } catch (e) {
    if (run !== planRun) {
      return
    }

    const apiError = toApiError(e)
    plan.value = null
    markFields(apiError.fieldErrors)
    planError.value = errorMessage(apiError.code, apiError.params)
  } finally {
    if (run === planRun) {
      planning.value = false
    }
  }
}

/** The path of an approval problem is `<channel>.<field>`, e.g. `sms.text`. */
function problemLabel(problem: RuleProblem): string {
  const [channel, ...rest] = problem.path.split('.')

  return `${tr.channels[channel as 'sms' | 'email'] ?? channel}: ${fieldLabel(rest.join('.'))}`
}

async function approve() {
  try {
    await ElMessageBox.confirm(tr.sendStep.approveConfirm, tr.sendStep.approveConfirmTitle, {
      confirmButtonText: tr.sendStep.approve,
      cancelButtonText: tr.common.cancel,
      type: 'warning',
    })
  } catch {
    return
  }

  approving.value = true
  approveError.value = null
  blocked.value = []
  clearFieldErrors()

  try {
    const response = await sendApi.approve(props.campaign.id, settings.value)
    ElMessage.success(tr.sendStep.approved)
    emit('approved', response.data)
  } catch (e) {
    const apiError = toApiError(e)
    approveError.value = errorMessage(apiError.code, apiError.params)

    if (apiError.code === 'approval_blocked') {
      blocked.value = (apiError.params.errors as RuleProblem[] | undefined) ?? []
    }

    markFields(apiError.fieldErrors)
  } finally {
    approving.value = false
  }
}

watch(settings, () => schedulePlan(), { deep: true })
onMounted(() => schedulePlan(0))
onBeforeUnmount(() => {
  clearTimeout(planTimer)
  ++planRun
})
</script>

<template>
  <ElCard class="approval" shadow="never">
    <template #header>{{ tr.sendStep.approvalTitle }}</template>

    <SendSettingsForm v-model="settings" :errors="fieldErrors" :disabled="approving" />

    <div class="approval__plan" aria-live="polite">
      <p v-if="planError" class="approval__plan-error">{{ planError }}</p>
      <p v-else-if="missingStart" class="approval__muted">{{ tr.sendStep.planNeedsDate }}</p>
      <p v-else-if="planning" class="approval__muted">{{ tr.sendStep.planLoading }}</p>
      <template v-else-if="planText">
        <strong>{{ tr.sendStep.planTitle }}</strong>
        <p class="approval__plan-text">{{ planText }}</p>
      </template>
    </div>

    <ElAlert
      v-if="approveError"
      :title="approveError"
      type="error"
      show-icon
      :closable="false"
      class="approval__alert"
    >
      <ul v-if="blocked.length > 0" class="approval__problems">
        <li v-for="(problem, index) in blocked" :key="index">
          <strong>{{ problemLabel(problem) }}:</strong>
          {{ errorMessage(problem.code, problem.params) }}
        </li>
      </ul>
      <ElButton v-if="blocked.length > 0" @click="emit('back')">
        {{ tr.reviewStep.backToContent }}
      </ElButton>
    </ElAlert>

    <div class="approval__actions">
      <ElButton size="large" :disabled="approving" @click="emit('back')">
        {{ tr.reviewStep.backToContent }}
      </ElButton>
      <ElButton
        type="primary"
        size="large"
        :icon="Check"
        :disabled="!canApprove"
        :loading="approving"
        @click="approve"
      >
        {{ approving ? tr.sendStep.approving : tr.sendStep.approve }}
      </ElButton>
    </div>
  </ElCard>
</template>

<style scoped>
/* The panel sits in the 360 px side column of the review step: the settings stack and the buttons fill the width. */
.approval {
  border-color: var(--el-color-primary-light-5);
}

.approval__plan {
  min-height: 44px;
  padding: 10px 12px;
  margin-top: 8px;
  background: var(--el-fill-color-light);
  border-radius: var(--el-border-radius-base);
}

.approval__plan p {
  margin: 0;
}

.approval__plan-text {
  margin-top: 2px;
}

.approval__muted {
  font-size: 13px;
  color: var(--el-text-color-secondary);
}

.approval__plan-error {
  font-size: 13px;
  color: var(--el-color-danger);
}

.approval__alert {
  margin-top: 12px;
}

.approval__problems {
  padding-left: 18px;
  margin: 4px 0 8px;
}

/* The way on first, going back under it. */
.approval__actions {
  display: flex;
  flex-direction: column-reverse;
  gap: 8px;
  margin-top: 16px;
}

.approval__actions .el-button {
  width: 100%;
  margin-left: 0;
}
</style>
