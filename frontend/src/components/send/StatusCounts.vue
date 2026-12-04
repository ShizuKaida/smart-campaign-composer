<script setup lang="ts">
import { computed } from 'vue'

import type { DeliveryCounts } from '@/api/types'
import { tr } from '@/locale/tr'
import { visibleStatuses } from '@/send/progress'

const props = defineProps<{ counts: Partial<DeliveryCounts> }>()

const numberFormat = new Intl.NumberFormat('tr-TR')
const statuses = computed(() => visibleStatuses(props.counts))
</script>

<template>
  <span class="counts">
    <span v-if="statuses.length === 0" class="counts__empty">0</span>
    <span
      v-for="status in statuses"
      :key="status"
      class="counts__chip"
      :class="{
        'counts__chip--failed': status === 'failed',
        'counts__chip--sent': status === 'sent',
      }"
    >
      {{ tr.sendStep.deliveryStatus[status] }}: {{ numberFormat.format(counts[status] ?? 0) }}
    </span>
  </span>
</template>

<style scoped>
.counts {
  display: inline-flex;
  flex-wrap: wrap;
  gap: 4px 8px;
  align-items: center;
}

.counts__chip {
  padding: 2px 8px;
  font-size: 13px;
  background: var(--el-fill-color-light);
  border-radius: 10px;
}

/* Failed messages stand out in red. */
.counts__chip--failed {
  font-weight: 600;
  color: var(--el-color-danger);
  background: var(--el-color-danger-light-9);
}

/* Sent messages are green. */
.counts__chip--sent {
  font-weight: 600;
  color: var(--el-color-success);
  background: var(--el-color-success-light-9);
}

.counts__empty {
  font-size: 13px;
  color: var(--el-text-color-secondary);
}
</style>
