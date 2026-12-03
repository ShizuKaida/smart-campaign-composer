<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { ArrowRight } from '@element-plus/icons-vue'

import { monitoringApi } from '@/api/endpoints'
import type { Channel, Dashboard, DashboardCampaign } from '@/api/types'
import { STATUS_TAG_TYPES } from '@/campaign/status'
import NotSentDialog from '@/components/send/NotSentDialog.vue'
import RetryFailedButton from '@/components/send/RetryFailedButton.vue'
import StatusCounts from '@/components/send/StatusCounts.vue'
import { formatText } from '@/locale/messages'
import { tr } from '@/locale/tr'
import { POLL_INTERVAL_MS, canRetry, finishedCount, percentDone } from '@/send/progress'
import { formatTurkeyTime } from '@/send/time'
import { useCatalogStore } from '@/stores/catalog'

const router = useRouter()
const catalogStore = useCatalogStore()

const dashboard = ref<Dashboard | null>(null)
// The campaign whose not-sent messages are listed (D-90).
const notSentFor = ref<DashboardCampaign | null>(null)
const notSentOpen = ref(false)
const refreshFailed = ref(false)

let timer: ReturnType<typeof setTimeout> | undefined
let stopped = false

const CHANNELS: Channel[] = ['sms', 'email']
const BRIEF_LENGTH = 110

const numberFormat = new Intl.NumberFormat('tr-TR')
const speedFormat = new Intl.NumberFormat('tr-TR', { maximumFractionDigits: 1 })

const timezone = computed(() => catalogStore.catalog?.sending.timezone ?? 'Europe/Istanbul')
const updatedAt = computed(() =>
  dashboard.value === null
    ? ''
    : new Intl.DateTimeFormat('tr-TR', { timeStyle: 'medium', timeZone: timezone.value }).format(
        new Date(dashboard.value.generated_at),
      ),
)
const workers = computed(() => Object.entries(dashboard.value?.system.checks.workers ?? {}))

/** One request at a time: the next one is scheduled only after this one has answered (D-14). */
async function poll() {
  try {
    const response = await monitoringApi.dashboard()
    dashboard.value = response.data
    refreshFailed.value = false
  } catch {
    refreshFailed.value = true
  }

  if (!stopped) {
    timer = setTimeout(poll, POLL_INTERVAL_MS)
  }
}

function speedPercent(perSecond: number): number {
  const rate = dashboard.value?.rate_per_second ?? 0

  return rate > 0 ? Math.min(100, Math.round((perSecond / rate) * 100)) : 0
}

function checkType(state: string): 'success' | 'warning' | 'danger' | 'info' {
  if (state === 'ok' || state === 'running') {
    return 'success'
  }

  return state === 'failed' || state === 'inactive' ? 'danger' : 'warning'
}

function stateText(state: string): string {
  return tr.dashboard.checkStates[state] ?? state
}

function brief(campaign: DashboardCampaign): string {
  return campaign.brief.length > BRIEF_LENGTH
    ? `${campaign.brief.slice(0, BRIEF_LENGTH)}…`
    : campaign.brief
}

function doneOf(campaign: DashboardCampaign): number {
  return finishedCount(campaign.deliveries.statuses)
}

function reasons(campaign: DashboardCampaign): { code: string; label: string; count: number }[] {
  return Object.entries(campaign.not_sent_reasons)
    .filter(([, count]) => count > 0)
    .map(([code, count]) => ({ code, label: tr.dashboard.reasons[code] ?? code, count }))
}

function showNotSent(campaign: DashboardCampaign) {
  notSentFor.value = campaign
  notSentOpen.value = true
}

function open(campaign: DashboardCampaign) {
  router.push({ name: 'campaign-review', params: { id: campaign.id } })
}

onMounted(() => {
  void poll()
  // Only the timezone comes from the catalog; the panel works with the default when it cannot be loaded.
  catalogStore.load().catch(() => {})
})
onBeforeUnmount(() => {
  stopped = true
  clearTimeout(timer)
})
</script>

<template>
  <section>
    <div class="dash__head">
      <h1 class="page-title">{{ tr.dashboard.title }}</h1>
      <span v-if="dashboard" class="dash__muted">
        {{ formatText(tr.dashboard.updatedAt, { time: updatedAt }) }}
      </span>
    </div>

    <ElAlert
      v-if="refreshFailed"
      :title="tr.dashboard.refreshFailed"
      type="warning"
      show-icon
      :closable="false"
      class="dash__alert"
    />

    <ElSkeleton v-if="dashboard === null" :rows="5" animated />

    <template v-else>
      <div class="dash__top">
        <ElCard v-for="channel in CHANNELS" :key="channel" class="dash__card" shadow="never">
          <template #header>{{ tr.channels[channel] }}</template>
          <div class="dash__speed">
            {{
              formatText(tr.dashboard.perSecond, {
                value: speedFormat.format(dashboard.channels[channel].per_second),
              })
            }}
          </div>
          <ElProgress
            :percentage="speedPercent(dashboard.channels[channel].per_second)"
            :show-text="false"
            :stroke-width="10"
          />
          <p class="dash__muted dash__line">
            {{ formatText(tr.dashboard.rateLimit, { rate: dashboard.rate_per_second }) }}
          </p>
          <p class="dash__muted dash__line">
            {{
              formatText(tr.dashboard.windowHint, { seconds: dashboard.throughput_window_seconds })
            }}
          </p>
          <StatusCounts :counts="dashboard.channels[channel].statuses" />
        </ElCard>

        <ElCard class="dash__card" shadow="never">
          <template #header>
            <div class="dash__row">
              <span>{{ tr.dashboard.systemTitle }}</span>
              <ElTag
                size="small"
                :type="dashboard.system.status === 'ready' ? 'success' : 'danger'"
              >
                {{
                  dashboard.system.status === 'ready' ? tr.dashboard.ready : tr.dashboard.notReady
                }}
              </ElTag>
            </div>
          </template>
          <ul class="dash__checks">
            <li v-for="key in ['database', 'redis', 'horizon'] as const" :key="key">
              <span>{{ tr.dashboard.checks[key] }}</span>
              <ElTag size="small" :type="checkType(dashboard.system.checks[key])">
                {{ stateText(dashboard.system.checks[key]) }}
              </ElTag>
            </li>
            <li>
              <span>{{ tr.dashboard.checks.scheduler }}</span>
              <ElTag
                size="small"
                :type="dashboard.system.checks.scheduler.running ? 'success' : 'danger'"
              >
                {{
                  dashboard.system.checks.scheduler.running
                    ? stateText('running')
                    : tr.dashboard.schedulerStopped
                }}
              </ElTag>
            </li>
          </ul>
          <p v-if="dashboard.system.checks.scheduler.last_run_at" class="dash__muted dash__line">
            {{
              formatText(tr.dashboard.schedulerLastRun, {
                time: formatTurkeyTime(dashboard.system.checks.scheduler.last_run_at, timezone),
              })
            }}
          </p>
          <p v-for="[queue, count] in workers" :key="queue" class="dash__muted dash__line">
            {{ formatText(tr.dashboard.workers, { queue, count }) }}
          </p>
        </ElCard>
      </div>

      <h2 class="dash__section">{{ tr.dashboard.campaignsTitle }}</h2>
      <p v-if="dashboard.campaigns.length === 0" class="dash__muted dash__empty">
        {{ tr.dashboard.noCampaigns }}
      </p>
      <div v-else class="dash__campaigns">
        <ElCard
          v-for="campaign in dashboard.campaigns"
          :key="campaign.id"
          class="dash__card"
          shadow="never"
        >
          <div class="dash__row">
            <strong class="dash__name">{{ campaign.name || tr.dashboard.unnamed }}</strong>
            <ElTag size="small" :type="STATUS_TAG_TYPES[campaign.status]">
              {{ tr.status[campaign.status] }}
            </ElTag>
          </div>
          <p class="dash__muted dash__brief">{{ brief(campaign) }}</p>

          <ElProgress
            :percentage="percentDone(doneOf(campaign), campaign.deliveries.total)"
            :status="campaign.status === 'completed' ? 'success' : undefined"
            :stroke-width="10"
          />
          <p class="dash__muted dash__line">
            {{
              formatText(tr.sendStep.progress, {
                done: numberFormat.format(doneOf(campaign)),
                total: numberFormat.format(campaign.deliveries.total),
              })
            }}
          </p>

          <ul class="dash__channels">
            <li
              v-for="channel in CHANNELS.filter((c) => campaign.deliveries.channels[c])"
              :key="channel"
            >
              <strong>{{ tr.channels[channel] }}</strong>
              <StatusCounts :counts="campaign.deliveries.channels[channel]!" />
            </li>
          </ul>

          <dl class="dash__times">
            <template v-if="campaign.send_at">
              <dt>{{ tr.dashboard.sendAt }}</dt>
              <dd>{{ formatTurkeyTime(campaign.send_at, timezone) }}</dd>
            </template>
            <template v-if="campaign.completed_at ?? campaign.cancelled_at">
              <dt>{{ tr.dashboard.completedAt }}</dt>
              <dd>
                {{ formatTurkeyTime((campaign.completed_at ?? campaign.cancelled_at)!, timezone) }}
              </dd>
            </template>
          </dl>

          <!-- Red, and opens who did not get the campaign (D-90). -->
          <button
            v-if="reasons(campaign).length > 0"
            type="button"
            class="dash__reasons"
            @click="showNotSent(campaign)"
          >
            <span class="dash__reasons-title">{{ tr.dashboard.notSentTitle }}</span>
            <span v-for="reason in reasons(campaign)" :key="reason.code" class="dash__reason">
              {{ reason.label }}: {{ numberFormat.format(reason.count) }}
            </span>
            <span class="dash__reasons-link">
              {{ tr.dashboard.notSentShow }}
              <ElIcon><ArrowRight /></ElIcon>
            </span>
          </button>

          <RetryFailedButton
            v-if="canRetry(campaign.status, campaign.retryable)"
            class="dash__retry"
            :campaign-id="campaign.id"
            :count="campaign.retryable"
          />

          <div class="dash__open">
            <ElButton type="primary" plain @click="open(campaign)">
              {{ tr.dashboard.openCampaign }}
              <ElIcon class="el-icon--right"><ArrowRight /></ElIcon>
            </ElButton>
          </div>
        </ElCard>
      </div>

      <p class="dash__muted dash__note">{{ tr.dashboard.performanceSoon }}</p>

      <NotSentDialog
        v-if="notSentFor"
        v-model="notSentOpen"
        :campaign-id="notSentFor.id"
        :campaign-name="notSentFor.name || tr.dashboard.unnamed"
        :channels="notSentFor.channels"
        :timezone="timezone"
      />
    </template>
  </section>
</template>

<style scoped>
.dash__head {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 12px;
  align-items: baseline;
  justify-content: space-between;
  margin-bottom: 12px;
}

.dash__head .page-title {
  margin: 0;
}

.dash__alert {
  margin-bottom: 12px;
}

.dash__section {
  margin: 16px 0 10px;
  font-size: 16px;
  font-weight: 600;
}

.dash__muted {
  font-size: 13px;
  color: var(--el-text-color-secondary);
}

.dash__line {
  margin: 4px 0 0;
}

/* One column at 360 px; the two channels and the system in one row on a wide screen. */
.dash__top {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 12px;
}

@media (min-width: 768px) {
  .dash__top {
    grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
  }
}

@media (min-width: 1024px) {
  .dash__top {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
}

.dash__campaigns {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(280px, 100%), 1fr));
  gap: 12px;
}

.dash__card {
  display: flex;
  flex-direction: column;
  min-width: 0;
}

.dash__card :deep(.el-card__header) {
  padding: 10px 16px;
}

/* The body fills the card, so every card's open button sits at its bottom left. */
.dash__card :deep(.el-card__body) {
  display: flex;
  flex: 1;
  flex-direction: column;
  padding: 12px 16px;
}

.dash__speed {
  margin-bottom: 8px;
  font-size: 28px;
  font-weight: 600;
  line-height: 1.2;
}

.dash__row {
  display: flex;
  gap: 8px;
  align-items: center;
  justify-content: space-between;
}

.dash__name {
  min-width: 0;
  overflow-wrap: anywhere;
}

.dash__brief {
  margin: 4px 0 12px;
  line-height: 1.4;
  overflow-wrap: anywhere;
}

.dash__checks,
.dash__channels {
  padding: 0;
  margin: 0;
  list-style: none;
}

.dash__checks li {
  display: flex;
  gap: 8px;
  align-items: center;
  justify-content: space-between;
  padding: 4px 0;
}

.dash__channels {
  display: flex;
  flex-direction: column;
  gap: 6px;
  margin-top: 10px;
}

.dash__channels li {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 12px;
  align-items: center;
}

.dash__times {
  display: grid;
  grid-template-columns: max-content minmax(0, 1fr);
  gap: 2px 12px;
  margin: 12px 0 0;
  font-size: 13px;
}

.dash__times dt {
  color: var(--el-text-color-secondary);
}

.dash__times dd {
  margin: 0;
}

.dash__reasons {
  display: flex;
  flex-direction: column;
  gap: 2px;
  align-items: flex-start;
  width: 100%;
  padding: 10px 12px;
  margin-top: 12px;
  font: inherit;
  font-size: 13px;
  color: var(--el-color-danger);
  text-align: left;
  cursor: pointer;
  background: var(--el-color-danger-light-9);
  border: 1px solid var(--el-color-danger-light-7);
  border-radius: var(--app-radius-row);
  transition: background-color 0.15s ease;
}

.dash__reasons:hover {
  background: var(--el-color-danger-light-8);
}

.dash__reasons:focus-visible {
  outline: 2px solid var(--el-color-danger);
  outline-offset: 2px;
}

.dash__reasons-title {
  font-weight: 700;
}

.dash__reasons-link {
  display: inline-flex;
  gap: 4px;
  align-items: center;
  margin-top: 4px;
  font-weight: 600;
}

.dash__retry {
  margin-top: 12px;
}

.dash__open {
  padding-top: 12px;
  margin-top: auto;
}

.dash__empty,
.dash__note {
  margin: 12px 0;
}

.dash__note {
  margin-top: 24px;
}

@media (max-width: 767px) {
  .dash__open .el-button {
    width: 100%;
    min-height: 40px;
  }
}
</style>
