<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import { sendApi } from '@/api/endpoints'
import type { Channel, NotSentMessage } from '@/api/types'
import { formatText } from '@/locale/messages'
import { tr } from '@/locale/tr'
import { formatTurkeyTime } from '@/send/time'

/** Who did not get a campaign and why (D-90), opened from the sending dashboard. */
const props = defineProps<{
  campaignId: string
  campaignName: string
  channels: Channel[]
  timezone: string
}>()

const open = defineModel<boolean>({ required: true })

const messages = ref<NotSentMessage[]>([])
const total = ref(0)
const page = ref(1)
const channel = ref<Channel | null>(null)
const loading = ref(false)
const failed = ref(false)
let run = 0

const numberFormat = new Intl.NumberFormat('tr-TR')
const title = computed(() =>
  formatText(tr.dashboard.notSentDialog, { campaign: props.campaignName }),
)
// Narrow screens get the whole screen, so the list has room.
const fullscreen = ref(typeof window !== 'undefined' && window.innerWidth < 768)

async function load() {
  const current = ++run
  loading.value = true
  failed.value = false

  try {
    const response = await sendApi.notSent(props.campaignId, page.value, channel.value)

    if (current === run) {
      messages.value = response.data
      total.value = response.meta.total
    }
  } catch {
    if (current === run) {
      failed.value = true
    }
  } finally {
    if (current === run) {
      loading.value = false
    }
  }
}

function pick(next: Channel | null) {
  channel.value = next
  page.value = 1
  void load()
}

function reason(message: NotSentMessage): string {
  return tr.dashboard.reasons[message.reason] ?? message.reason
}

// Also when it is created already open, the first time a campaign is picked.
watch(
  open,
  (value) => {
    if (value) {
      channel.value = null
      page.value = 1
      void load()
    }
  },
  { immediate: true },
)
</script>

<template>
  <ElDialog v-model="open" :title="title" width="640px" :fullscreen="fullscreen" append-to-body>
    <div class="not-sent__filters" role="group" :aria-label="tr.dashboard.notSentTitle">
      <ElButton :type="channel === null ? 'primary' : 'default'" plain @click="pick(null)">
        {{ tr.dashboard.notSentAll }}
      </ElButton>
      <ElButton
        v-for="item in channels"
        :key="item"
        :type="channel === item ? 'primary' : 'default'"
        plain
        @click="pick(item)"
      >
        {{ tr.channels[item] }}
      </ElButton>
      <span class="not-sent__total">
        {{ formatText(tr.dashboard.notSentCount, { count: numberFormat.format(total) }) }}
      </span>
    </div>

    <ElAlert
      v-if="failed"
      :title="tr.dashboard.notSentLoadFailed"
      type="error"
      show-icon
      :closable="false"
    >
      <ElButton @click="load">{{ tr.common.retry }}</ElButton>
    </ElAlert>

    <div v-else v-loading="loading" class="not-sent__body">
      <p v-if="!loading && messages.length === 0" class="not-sent__muted">
        {{ tr.dashboard.notSentEmpty }}
      </p>
      <ul v-else class="not-sent__list">
        <li v-for="message in messages" :key="message.id" class="not-sent__item">
          <div class="not-sent__who">
            <strong>{{ message.recipient.first_name }} {{ message.recipient.last_name }}</strong>
            <span class="not-sent__address">{{ message.recipient.address }}</span>
          </div>
          <div class="not-sent__why">
            <ElTag size="small" type="info">{{ tr.channels[message.channel] }}</ElTag>
            <ElTag size="small" type="danger">{{ reason(message) }}</ElTag>
            <span class="not-sent__muted">
              {{
                message.status === 'failed'
                  ? formatText(tr.dashboard.notSentAttempts, { count: message.attempts })
                  : tr.dashboard.notSentSkipped
              }}
              <template v-if="message.at"> · {{ formatTurkeyTime(message.at, timezone) }}</template>
            </span>
          </div>
        </li>
      </ul>
    </div>

    <ElPagination
      v-if="total > 20"
      v-model:current-page="page"
      class="not-sent__pager"
      layout="prev, pager, next"
      :page-size="20"
      :total="total"
      :pager-count="5"
      @current-change="load"
    />
  </ElDialog>
</template>

<style scoped>
.not-sent__filters {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: center;
  margin-bottom: 12px;
}

.not-sent__filters .el-button + .el-button {
  margin-left: 0;
}

.not-sent__total {
  margin-left: auto;
  font-size: 13px;
  color: var(--el-text-color-secondary);
}

.not-sent__body {
  min-height: 80px;
}

.not-sent__list {
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 0;
  margin: 0;
  list-style: none;
}

.not-sent__item {
  display: flex;
  flex-wrap: wrap;
  gap: 6px 16px;
  align-items: center;
  justify-content: space-between;
  padding: 10px 14px;
  background: var(--app-soft-fill);
  border-radius: var(--app-radius-row);
}

.not-sent__who {
  display: flex;
  flex-direction: column;
  min-width: 0;
}

.not-sent__address {
  font-size: 13px;
  color: var(--el-text-color-secondary);
  overflow-wrap: anywhere;
}

.not-sent__why {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  align-items: center;
}

.not-sent__muted {
  font-size: 13px;
  color: var(--el-text-color-secondary);
}

.not-sent__pager {
  justify-content: center;
  margin-top: 12px;
}
</style>
