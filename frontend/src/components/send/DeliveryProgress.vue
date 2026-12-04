<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'

import OutcomeDonut from '@/components/send/OutcomeDonut.vue'
import StatusCounts from '@/components/send/StatusCounts.vue'
import RetryFailedButton from '@/components/send/RetryFailedButton.vue'
import { sendApi } from '@/api/endpoints'
import { toApiError } from '@/api/http'
import type { CampaignStatus, Channel, DeliverySummary } from '@/api/types'
import { errorMessage, formatText } from '@/locale/messages'
import { tr } from '@/locale/tr'
import {
  POLL_INTERVAL_MS,
  canRetry,
  finishedCount,
  isRunning,
  percentDone,
  shouldPoll,
} from '@/send/progress'
import { formatTurkeyTime } from '@/send/time'

const props = defineProps<{ campaignId: string; status: CampaignStatus; timezone: string }>()
const emit = defineEmits<{ 'update:status': [status: CampaignStatus] }>()

const summary = ref<DeliverySummary | null>(null)
const status = ref<CampaignStatus>(props.status)
const pollFailed = ref(false)
const cancelling = ref(false)
const cancelError = ref<string | null>(null)

let timer: ReturnType<typeof setTimeout> | undefined
let running: Promise<void> | null = null
let stopped = false
let epoch = 0

const numberFormat = new Intl.NumberFormat('tr-TR')
const active = computed(() => isRunning(status.value))
const total = computed(() => summary.value?.deliveries.total ?? 0)
const done = computed(() => finishedCount(summary.value?.deliveries.statuses ?? {}))
const percent = computed(() => percentDone(done.value, total.value))
const progressStatus = computed(() => {
  if (status.value === 'completed') {
    return 'success'
  }

  return status.value === 'cancelled' ? 'warning' : undefined
})
const channels = computed(() => {
  const byChannel = summary.value?.deliveries.channels ?? {}

  return (Object.keys(byChannel) as Channel[]).map((channel) => ({
    channel,
    counts: byChannel[channel]!,
  }))
})

function setStatus(value: CampaignStatus) {
  if (value !== status.value) {
    status.value = value
    emit('update:status', value)
  }
}

/** One request at a time: the next one is scheduled only after this one has answered (D-14). */
function poll(): Promise<void> {
  const run = epoch

  running = (async () => {
    try {
      const response = await sendApi.summary(props.campaignId)

      // A cancel that happened meanwhile makes this answer stale.
      if (run === epoch) {
        summary.value = response.data
        pollFailed.value = false
        setStatus(response.data.status)
      }
    } catch {
      if (run === epoch) {
        pollFailed.value = true
      }
    }

    running = null

    const pending =
      summary.value === null || shouldPoll(status.value, summary.value.deliveries.statuses)

    if (run === epoch && !stopped && pending) {
      timer = setTimeout(poll, POLL_INTERVAL_MS)
    }
  })()

  return running
}

async function cancel() {
  try {
    await ElMessageBox.confirm(tr.sendStep.cancelConfirm, tr.sendStep.cancelConfirmTitle, {
      confirmButtonText: tr.sendStep.cancel,
      cancelButtonText: tr.common.cancel,
      type: 'warning',
    })
  } catch {
    return
  }

  cancelling.value = true
  cancelError.value = null
  // Stop the chain; an answer in flight is dropped, then a fresh one shows the cancelled messages.
  epoch++
  clearTimeout(timer)

  try {
    const response = await sendApi.cancel(props.campaignId)
    ElMessage.success(tr.sendStep.cancelled)
    setStatus(response.data.status)
  } catch (e) {
    const apiError = toApiError(e)
    cancelError.value = errorMessage(apiError.code, apiError.params)
  } finally {
    cancelling.value = false
  }

  await restartPolling()
}

/** Drops the answer in flight, then asks again at once; the fresh answer decides whether polling goes on. */
async function restartPolling() {
  epoch++
  clearTimeout(timer)
  await running

  if (!stopped) {
    void poll()
  }
}

onMounted(() => {
  void poll()
})
onBeforeUnmount(() => {
  stopped = true
  clearTimeout(timer)
})
</script>

<template>
  <ElCard class="progress" shadow="never">
    <template #header>
      <div class="progress__header">
        <span>{{ tr.sendStep.progressTitle }}</span>
        <ElTag
          size="small"
          :type="active ? 'primary' : status === 'completed' ? 'success' : 'info'"
        >
          {{ tr.status[status] }}
        </ElTag>
      </div>
    </template>

    <ElAlert
      v-if="pollFailed"
      :title="tr.errors.network_error"
      type="warning"
      show-icon
      :closable="false"
      class="progress__alert"
    />

    <ElSkeleton v-if="summary === null" :rows="2" animated />

    <template v-else>
      <ElProgress :percentage="percent" :status="progressStatus" :stroke-width="14" />
      <p class="progress__text">
        {{
          formatText(tr.sendStep.progress, {
            done: numberFormat.format(done),
            total: numberFormat.format(total),
          })
        }}
      </p>

      <ul class="progress__channels">
        <li v-for="item in channels" :key="item.channel">
          <OutcomeDonut :counts="item.counts" :title="tr.channels[item.channel]" :size="96" />
          <strong>{{ tr.channels[item.channel] }}</strong>
          <StatusCounts :counts="item.counts" class="progress__counts" />
        </li>
      </ul>

      <dl class="progress__list">
        <template v-if="summary.send_at">
          <dt>{{ tr.sendStep.startsAtLabel }}</dt>
          <dd>{{ formatTurkeyTime(summary.send_at, timezone) }}</dd>
        </template>
        <template v-if="summary.last_sent_at">
          <dt>{{ tr.sendStep.lastSentAt }}</dt>
          <dd>{{ formatTurkeyTime(summary.last_sent_at, timezone) }}</dd>
        </template>
      </dl>
      <p class="progress__muted">
        {{ formatText(tr.sendStep.rate, { rate: summary.rate_per_second }) }}
      </p>
    </template>

    <ElAlert
      v-if="status === 'completed' || status === 'cancelled'"
      :title="tr.sendStep.finished[status]"
      :type="status === 'completed' ? 'success' : 'info'"
      show-icon
      :closable="false"
      class="progress__alert"
    />
    <ElAlert
      v-if="cancelError"
      :title="cancelError"
      type="error"
      show-icon
      :closable="false"
      class="progress__alert"
    />

    <!-- A retry can bring a completed campaign back to sending, so ask again at once (D-18). -->
    <div v-if="summary && canRetry(status, summary.retryable)" class="progress__retry">
      <RetryFailedButton
        :campaign-id="campaignId"
        :count="summary.retryable"
        @retried="restartPolling"
      />
    </div>

    <div v-if="active" class="progress__actions">
      <ElButton type="danger" plain :loading="cancelling" @click="cancel">
        {{ cancelling ? tr.sendStep.cancelling : tr.sendStep.cancel }}
      </ElButton>
    </div>
  </ElCard>
</template>

<style scoped>
.progress {
  margin-bottom: 16px;
}

.progress__header {
  display: flex;
  gap: 8px;
  align-items: center;
  justify-content: space-between;
}

.progress__alert {
  margin: 12px 0;
}

.progress__text {
  margin: 4px 0 12px;
  font-size: 14px;
}

/* One ring per channel, side by side; the status chips under each ring name the counts. */
.progress__channels {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
  gap: 16px 12px;
  padding: 0;
  margin: 4px 0 16px;
  list-style: none;
}

.progress__channels li {
  display: flex;
  flex-direction: column;
  gap: 6px;
  align-items: center;
  min-width: 0;
  text-align: center;
}

.progress__counts {
  justify-content: center;
}

/* Label above value: the card is narrow in the side column. */
.progress__list {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 0;
  margin: 0 0 8px;
}

.progress__list dt {
  font-size: 13px;
  color: var(--el-text-color-secondary);
}

.progress__list dd {
  margin: 0 0 6px;
}

.progress__muted {
  margin: 0;
  font-size: 13px;
  color: var(--el-text-color-secondary);
}

.progress__retry {
  margin-top: 16px;
}

.progress__actions {
  display: flex;
  margin-top: 16px;
}

.progress__actions .el-button {
  width: 100%;
}
</style>
