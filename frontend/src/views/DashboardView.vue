<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { ArrowRight } from '@element-plus/icons-vue'

import { monitoringApi } from '@/api/endpoints'
import type { Channel, Dashboard, DashboardCampaign, DeliveryCounts } from '@/api/types'
import { STATUS_TAG_TYPES } from '@/campaign/status'
import DonutChart, { type DonutSegment } from '@/components/DonutChart.vue'
import NotSentDialog from '@/components/send/NotSentDialog.vue'
import RetryFailedButton from '@/components/send/RetryFailedButton.vue'
import StatusCounts from '@/components/send/StatusCounts.vue'
import { formatText } from '@/locale/messages'
import { tr } from '@/locale/tr'
import {
  OUTCOMES,
  OUTCOME_COLORS,
  POLL_INTERVAL_MS,
  canRetry,
  finishedCount,
  outcomeCounts,
  percentDone,
  successRate,
  type Outcome,
} from '@/send/progress'
import { formatTurkeyRange, formatTurkeyTime } from '@/send/time'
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

function outcomeSegments(counts: DeliveryCounts): DonutSegment[] {
  const outcomes = outcomeCounts(counts)

  return OUTCOMES.map((outcome) => ({
    key: outcome,
    value: outcomes[outcome],
    color: OUTCOME_COLORS[outcome],
  }))
}

/** What the ring shows, for screen readers: every outcome with its count. */
function outcomeLabel(channel: Channel, counts: DeliveryCounts): string {
  const outcomes = outcomeCounts(counts)
  const parts = OUTCOMES.map(
    (outcome) => `${tr.dashboard.outcomes[outcome]}: ${numberFormat.format(outcomes[outcome])}`,
  )

  return `${tr.channels[channel]} · ${parts.join(', ')}`
}

function successText(counts: DeliveryCounts): string {
  const rate = successRate(counts)

  return rate === null ? '–' : `%${rate}`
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

/** "Sent" is always shown; the other results only when they happened. */
function shownOutcomes(campaign: DashboardCampaign): Outcome[] {
  const counts = outcomeCounts(campaign.deliveries.statuses)

  return OUTCOMES.filter((outcome) => outcome === 'sent' || counts[outcome] > 0)
}

function channelLabel(channel: Channel, counts: DeliveryCounts): string {
  const outcomes = outcomeCounts(counts)
  const parts = OUTCOMES.filter((outcome) => outcomes[outcome] > 0).map(
    (outcome) => `${numberFormat.format(outcomes[outcome])} ${tr.dashboard.outcomes[outcome]}`,
  )

  return formatText(tr.dashboard.channelOutcomes, {
    channel: tr.channels[channel],
    counts: parts.join(', '),
  })
}

function notSentTotal(campaign: DashboardCampaign): number {
  return reasons(campaign).reduce((sum, reason) => sum + reason.count, 0)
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
          <div class="dash__channel">
            <div class="dash__channel-info">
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
                  formatText(tr.dashboard.windowHint, {
                    seconds: dashboard.throughput_window_seconds,
                  })
                }}
              </p>
            </div>
            <DonutChart
              :segments="outcomeSegments(dashboard.channels[channel].statuses)"
              :label="outcomeLabel(channel, dashboard.channels[channel].statuses)"
              :size="104"
            >
              <strong class="dash__rate">{{
                successText(dashboard.channels[channel].statuses)
              }}</strong>
              <span class="dash__muted dash__rate-label">{{ tr.dashboard.successRate }}</span>
            </DonutChart>
          </div>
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

          <!-- The result at a glance; the dot colours are the legend for the channel rows below. -->
          <dl class="dash__stats">
            <div v-for="outcome in shownOutcomes(campaign)" :key="outcome" class="dash__stat">
              <dd class="dash__stat-value">
                {{ numberFormat.format(outcomeCounts(campaign.deliveries.statuses)[outcome]) }}
              </dd>
              <dt class="dash__stat-label">
                <span class="dash__dot" :class="`dash__dot--${outcome}`" />
                {{ tr.dashboard.outcomes[outcome] }}
              </dt>
            </div>
          </dl>

          <div class="dash__progress">
            <ElProgress
              :percentage="percentDone(doneOf(campaign), campaign.deliveries.total)"
              :status="campaign.status === 'completed' ? 'success' : undefined"
              :color="campaign.status === 'cancelled' ? 'var(--el-text-color-placeholder)' : ''"
              :stroke-width="6"
              :show-text="false"
              class="dash__bar"
            />
            <span class="dash__muted">
              {{
                formatText(tr.sendStep.progress, {
                  done: numberFormat.format(doneOf(campaign)),
                  total: numberFormat.format(campaign.deliveries.total),
                })
              }}
            </span>
          </div>

          <ul class="dash__channels">
            <li
              v-for="channel in CHANNELS.filter((c) => campaign.deliveries.channels[c])"
              :key="channel"
              :aria-label="channelLabel(channel, campaign.deliveries.channels[channel]!)"
            >
              <span class="dash__channel">{{ tr.channels[channel] }}</span>
              <span
                v-for="outcome in OUTCOMES.filter(
                  (o) => outcomeCounts(campaign.deliveries.channels[channel]!)[o] > 0,
                )"
                :key="outcome"
                class="dash__count"
                aria-hidden="true"
              >
                <span class="dash__dot" :class="`dash__dot--${outcome}`" />
                {{
                  numberFormat.format(
                    outcomeCounts(campaign.deliveries.channels[channel]!)[outcome],
                  )
                }}
              </span>
            </li>
          </ul>

          <p v-if="campaign.send_at" class="dash__muted dash__time">
            {{
              (campaign.completed_at ?? campaign.cancelled_at)
                ? formatTurkeyRange(
                    campaign.send_at,
                    (campaign.completed_at ?? campaign.cancelled_at)!,
                    timezone,
                  )
                : formatTurkeyTime(campaign.send_at, timezone)
            }}
          </p>

          <RetryFailedButton
            v-if="canRetry(campaign.status, campaign.retryable)"
            class="dash__retry"
            :campaign-id="campaign.id"
            :count="campaign.retryable"
          />

          <!-- Takes the free height (at least a gap), so the footer sits at the card bottom and cards in a row line up. -->
          <div class="dash__push" />
          <div class="dash__footer">
            <!-- Opens who did not get the campaign (D-90). -->
            <button
              v-if="reasons(campaign).length > 0"
              type="button"
              class="dash__reasons"
              @click="showNotSent(campaign)"
            >
              <span class="dash__reasons-title">
                <span class="dash__dot dash__dot--notSent" />
                {{
                  formatText(tr.dashboard.notSentLink, {
                    count: numberFormat.format(notSentTotal(campaign)),
                  })
                }}
                <ElIcon><ArrowRight /></ElIcon>
              </span>
              <span class="dash__reason">
                {{
                  reasons(campaign)
                    .map((reason) => `${reason.label}: ${numberFormat.format(reason.count)}`)
                    .join(' · ')
                }}
              </span>
            </button>

            <ElButton type="primary" link class="dash__open" @click="open(campaign)">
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

/* Speed on the left, the ring of results on the right; the chips below name the statuses. */
.dash__channel {
  display: flex;
  gap: 16px;
  align-items: center;
  margin-bottom: 8px;
}

.dash__channel-info {
  flex: 1;
  min-width: 0;
}

.dash__rate {
  font-size: 20px;
  font-variant-numeric: tabular-nums;
}

.dash__rate-label {
  font-size: 12px;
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

/* Big numbers carry the result; colour is kept to small dots, so the card stays calm. */
.dash__stats {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 24px;
  margin: 0 0 10px;
}

.dash__stat {
  display: flex;
  flex-direction: column-reverse;
}

.dash__stat-value {
  margin: 0;
  font-size: 26px;
  font-weight: 600;
  line-height: 1.2;
  color: var(--el-text-color-primary);
}

.dash__stat-label {
  display: inline-flex;
  gap: 6px;
  align-items: center;
  font-size: 13px;
  color: var(--el-text-color-secondary);
}

.dash__dot {
  flex: none;
  width: 8px;
  height: 8px;
  border-radius: 50%;
}

.dash__dot--sent {
  background: var(--el-color-success);
}

.dash__dot--notSent {
  background: var(--el-color-danger);
}

.dash__dot--cancelled {
  background: var(--el-text-color-placeholder);
}

.dash__dot--pending {
  background: var(--el-color-primary);
}

.dash__progress {
  display: flex;
  gap: 12px;
  align-items: center;
}

.dash__bar {
  flex: 1;
  min-width: 0;
}

.dash__progress .dash__muted {
  flex: none;
  font-size: 12px;
}

.dash__channels {
  display: flex;
  flex-direction: column;
  gap: 4px;
  margin-top: 12px;
}

.dash__channels li {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 14px;
  align-items: center;
  font-size: 14px;
}

.dash__channel {
  min-width: 48px;
  color: var(--el-text-color-secondary);
}

.dash__count {
  display: inline-flex;
  gap: 6px;
  align-items: center;
  font-variant-numeric: tabular-nums;
}

.dash__time {
  margin: 10px 0 0;
}

.dash__retry {
  margin-top: 12px;
}

.dash__push {
  flex: 1 0 16px;
}

/* A thin line, then the not-sent link and the open button. */
.dash__footer {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 16px;
  align-items: center;
  justify-content: space-between;
  padding-top: 12px;
  border-top: 1px solid var(--el-border-color-lighter);
}

.dash__reasons {
  display: flex;
  flex-direction: column;
  gap: 2px;
  align-items: flex-start;
  min-width: 0;
  min-height: 40px;
  padding: 4px 8px;
  margin-left: -8px;
  font: inherit;
  color: var(--el-text-color-primary);
  text-align: left;
  cursor: pointer;
  background: none;
  border: 0;
  border-radius: var(--app-radius-row);
  transition: background-color 0.15s ease;
}

.dash__reasons:hover {
  background: var(--el-fill-color-light);
}

.dash__reasons:focus-visible {
  outline: 2px solid var(--el-color-primary);
  outline-offset: 2px;
}

.dash__reasons-title {
  display: inline-flex;
  gap: 6px;
  align-items: center;
  font-size: 14px;
  font-weight: 600;
}

.dash__reason {
  font-size: 12px;
  color: var(--el-text-color-secondary);
  overflow-wrap: anywhere;
}

.dash__open {
  min-height: 40px;
  margin-left: auto;
}

.dash__empty,
.dash__note {
  margin: 12px 0;
}

.dash__note {
  margin-top: 24px;
}
</style>
