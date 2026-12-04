<script setup lang="ts">
import { computed } from 'vue'

import type { DeliveryCounts } from '@/api/types'
import DonutChart from '@/components/DonutChart.vue'
import { tr } from '@/locale/tr'
import { OUTCOME_COLORS, OUTCOMES, outcomeCounts, successRate } from '@/send/progress'

/** A ring of a channel's or a campaign's results, with the share that was sent in its middle. */
const props = withDefaults(
  defineProps<{
    counts: Partial<DeliveryCounts>
    /** Names what the ring is about for screen readers, e.g. the channel. */
    title: string
    size?: number
    thickness?: number
  }>(),
  { size: 104, thickness: 12 },
)

const numberFormat = new Intl.NumberFormat('tr-TR')

const outcomes = computed(() => outcomeCounts(props.counts))
const segments = computed(() =>
  OUTCOMES.map((outcome) => ({
    key: outcome,
    value: outcomes.value[outcome],
    color: OUTCOME_COLORS[outcome],
  })),
)
const label = computed(
  () =>
    `${props.title} · ${OUTCOMES.map(
      (outcome) =>
        `${tr.dashboard.outcomes[outcome]}: ${numberFormat.format(outcomes.value[outcome])}`,
    ).join(', ')}`,
)
const rate = computed(() => {
  const value = successRate(props.counts)

  return value === null ? '–' : `%${value}`
})
</script>

<template>
  <DonutChart :segments="segments" :label="label" :size="size" :thickness="thickness">
    <strong class="outcome__rate" :style="{ fontSize: `${Math.round(size / 5.2)}px` }">{{
      rate
    }}</strong>
    <span class="outcome__label">{{ tr.dashboard.successRate }}</span>
  </DonutChart>
</template>

<style scoped>
.outcome__rate {
  font-variant-numeric: tabular-nums;
}

.outcome__label {
  font-size: 12px;
  color: var(--el-text-color-secondary);
}
</style>
