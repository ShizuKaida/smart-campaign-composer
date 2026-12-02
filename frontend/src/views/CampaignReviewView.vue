<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'

import { campaignApi } from '@/api/endpoints'
import { toApiError } from '@/api/http'
import type { Campaign, CampaignStatus, Channel } from '@/api/types'
import { isLocked } from '@/campaign/steps'
import CampaignSteps from '@/components/CampaignSteps.vue'
import ChannelCheck from '@/components/content/ChannelCheck.vue'
import ChannelContent from '@/components/content/ChannelContent.vue'
import ApprovalPanel from '@/components/send/ApprovalPanel.vue'
import DeliveryProgress from '@/components/send/DeliveryProgress.vue'
import RuleView from '@/components/segment/RuleView.vue'
import { errorMessage, formatText } from '@/locale/messages'
import { tr } from '@/locale/tr'
import { useCatalogStore } from '@/stores/catalog'

const props = defineProps<{ id: string }>()

const router = useRouter()
const catalogStore = useCatalogStore()

const campaign = ref<Campaign | null>(null)
const loading = ref(true)
const error = ref<string | null>(null)
const checks = reactive<Record<Channel, 'checking' | 'passed' | 'failed'>>({
  sms: 'checking',
  email: 'checking',
})

const numberFormat = new Intl.NumberFormat('tr-TR')

const locked = computed(() => campaign.value !== null && isLocked(campaign.value.status))
/** Approval waits for every selected channel's check to pass; the backend checks again (D-84). */
const checksPassed = computed(
  () => campaign.value?.channels.every((channel) => checks[channel] === 'passed') ?? false,
)

async function load() {
  loading.value = true
  error.value = null

  try {
    const [loaded] = await Promise.all([campaignApi.get(props.id), catalogStore.load()])
    campaign.value = loaded.data
  } catch (e) {
    const apiError = toApiError(e)
    error.value = errorMessage(apiError.code, apiError.params)
  } finally {
    loading.value = false
  }
}

function linkText(link: Campaign['link']): string {
  const type = tr.linkTypes[link.type]

  if (link.type === 'category' && link.category) {
    return `${type}: ${tr.catalog.categories[link.category] ?? link.category}`
  }

  return link.type === 'custom' && link.url ? `${type}: ${link.url}` : type
}

/** The progress card saw the campaign move on (sending, completed, cancelled). */
function statusChanged(status: CampaignStatus) {
  if (campaign.value !== null) {
    campaign.value = { ...campaign.value, status }
  }
}

const backToContent = () => router.push({ name: 'campaign-content', params: { id: props.id } })

onMounted(load)
</script>

<template>
  <section>
    <CampaignSteps active="review" :campaign-id="campaign?.id" :status="campaign?.status" />
    <h1 class="page-title">{{ tr.reviewStep.title }}</h1>

    <ElAlert v-if="error" :title="error" type="error" show-icon :closable="false">
      <ElButton @click="load">{{ tr.common.retry }}</ElButton>
    </ElAlert>

    <ElSkeleton v-else-if="loading" :rows="4" animated />

    <ElAlert
      v-else-if="campaign && campaign.status !== 'content_ready' && !locked"
      :title="tr.reviewStep.notReady"
      type="warning"
      show-icon
      :closable="false"
    >
      <ElButton @click="backToContent">{{ tr.reviewStep.backToContent }}</ElButton>
    </ElAlert>

    <template v-else-if="campaign">
      <template v-if="locked">
        <ElAlert
          :title="tr.sendStep.lockedNotice"
          type="info"
          show-icon
          :closable="false"
          class="review__notice"
        />
        <DeliveryProgress
          :campaign-id="campaign.id"
          :status="campaign.status"
          :timezone="catalogStore.catalog?.sending.timezone ?? 'Europe/Istanbul'"
          @update:status="statusChanged"
        />
      </template>

      <ElCard class="review__card">
        <template #header>{{ tr.reviewStep.summary }}</template>
        <dl class="review__list">
          <dt>{{ tr.campaignList.columns.name }}</dt>
          <dd>{{ campaign.name || tr.campaignList.untitled }}</dd>
          <dt>{{ tr.briefStep.briefLabel }}</dt>
          <dd class="review__brief">{{ campaign.brief }}</dd>
          <dt>{{ tr.campaignList.columns.channels }}</dt>
          <dd>{{ campaign.channels.map((channel) => tr.channels[channel]).join(', ') }}</dd>
          <!-- After approval the recipients are fixed (D-41); the live audience may have changed since. -->
          <template v-if="campaign.sending">
            <dt>{{ tr.reviewStep.audience }}</dt>
            <dd>
              {{ tr.reviewStep.frozenRecipients }}:
              {{ numberFormat.format(campaign.sending.recipients) }}
              <span v-for="channel in campaign.channels" :key="channel" class="review__count">
                {{ formatText(tr.reviewStep.channelMessages, { channel: tr.channels[channel] }) }}:
                {{ numberFormat.format(campaign.sending.messages[channel] ?? 0) }}
              </span>
            </dd>
          </template>
          <template v-else-if="campaign.segment">
            <dt>{{ tr.reviewStep.audience }}</dt>
            <dd>
              {{ tr.audienceStep.total }}:
              {{ numberFormat.format(campaign.segment.audience.total) }}
              <span v-for="channel in campaign.channels" :key="channel" class="review__count">
                {{ formatText(tr.audienceStep.reachable, { channel: tr.channels[channel] }) }}:
                {{ numberFormat.format(campaign.segment.audience[channel]) }}
              </span>
            </dd>
          </template>
          <dt>{{ tr.reviewStep.link }}</dt>
          <dd>{{ linkText(campaign.link) }}</dd>
        </dl>
        <template v-if="campaign.segment">
          <h3 class="review__subtitle">{{ tr.audienceStep.rule }}</h3>
          <RuleView :group="campaign.segment.rule" />
        </template>
      </ElCard>

      <h2 class="review__title">{{ tr.reviewStep.content }}</h2>
      <template v-if="locked">
        <template v-if="catalogStore.catalog">
          <ChannelContent
            v-for="channel in campaign.channels"
            :key="channel"
            :campaign="campaign"
            :channel="channel"
            :catalog="catalogStore.catalog"
            :link-version="0"
            :auto-start="false"
            readonly
          />
        </template>
      </template>
      <template v-else>
        <ChannelCheck
          v-for="channel in campaign.channels"
          :key="channel"
          :campaign="campaign"
          :channel="channel"
          @state="(state) => (checks[channel] = state)"
        />

        <ApprovalPanel
          v-if="catalogStore.catalog"
          :campaign="campaign"
          :sending="catalogStore.catalog.sending"
          :checks-passed="checksPassed"
          @approved="(approved) => (campaign = approved)"
          @back="backToContent"
        />
      </template>
    </template>
  </section>
</template>

<style scoped>
.review__notice,
.review__card {
  margin-bottom: 16px;
}

.review__list {
  display: grid;
  grid-template-columns: max-content minmax(0, 1fr);
  gap: 8px 16px;
  margin: 0;
}

.review__list dt {
  font-size: 13px;
  color: var(--el-text-color-secondary);
}

.review__list dd {
  margin: 0;
  overflow-wrap: anywhere;
}

.review__brief {
  white-space: pre-wrap;
}

.review__count {
  display: inline-block;
  margin-left: 12px;
}

.review__subtitle,
.review__title {
  margin: 20px 0 8px;
  font-size: 16px;
}

@media (max-width: 767px) {
  .review__list {
    grid-template-columns: minmax(0, 1fr);
    gap: 2px;
  }

  .review__list dd {
    margin-bottom: 8px;
  }
}
</style>
