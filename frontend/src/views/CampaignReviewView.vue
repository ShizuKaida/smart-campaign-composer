<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'

import { campaignApi } from '@/api/endpoints'
import { toApiError } from '@/api/http'
import type { Campaign, CampaignStatus, Channel } from '@/api/types'
import { offerText } from '@/campaign/offer'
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
      <!-- Above both columns, so the summary and the side panel start on the same line. -->
      <ElAlert
        v-if="locked"
        :title="tr.sendStep.lockedNotice"
        type="info"
        show-icon
        :closable="false"
        class="review__notice"
      />

      <div class="layout-split">
        <div class="review__main">
          <ElCard class="review__card" shadow="never">
            <template #header>{{ tr.reviewStep.summary }}</template>
            <dl class="review__list">
              <div class="review__item">
                <dt>{{ tr.campaignList.columns.name }}</dt>
                <dd>{{ campaign.name || tr.campaignList.untitled }}</dd>
              </div>
              <div class="review__item">
                <dt>{{ tr.campaignList.columns.channels }}</dt>
                <dd>{{ campaign.channels.map((channel) => tr.channels[channel]).join(', ') }}</dd>
              </div>
              <div class="review__item review__item--wide">
                <dt>{{ tr.briefStep.briefLabel }}</dt>
                <dd class="review__brief">{{ campaign.brief }}</dd>
              </div>
              <!-- After approval the recipients are fixed (D-41); the live audience may have changed since. -->
              <div v-if="campaign.sending" class="review__item review__item--wide">
                <dt>{{ tr.reviewStep.audience }}</dt>
                <dd>
                  {{ tr.reviewStep.frozenRecipients }}:
                  {{ numberFormat.format(campaign.sending.recipients) }}
                  <span v-for="channel in campaign.channels" :key="channel" class="review__count">
                    {{
                      formatText(tr.reviewStep.channelMessages, { channel: tr.channels[channel] })
                    }}:
                    {{ numberFormat.format(campaign.sending.messages[channel] ?? 0) }}
                  </span>
                </dd>
              </div>
              <div v-else-if="campaign.segment" class="review__item review__item--wide">
                <dt>{{ tr.reviewStep.audience }}</dt>
                <dd>
                  {{ tr.audienceStep.total }}:
                  {{ numberFormat.format(campaign.segment.audience.total) }}
                  <span v-for="channel in campaign.channels" :key="channel" class="review__count">
                    {{ formatText(tr.audienceStep.reachable, { channel: tr.channels[channel] }) }}:
                    {{ numberFormat.format(campaign.segment.audience[channel]) }}
                  </span>
                </dd>
              </div>
              <div class="review__item review__item--wide">
                <dt>{{ tr.reviewStep.link }}</dt>
                <dd>{{ linkText(campaign.link) }}</dd>
              </div>
              <div
                v-if="campaign.channels.includes('email')"
                class="review__item review__item--wide"
              >
                <dt>{{ tr.reviewStep.offer }}</dt>
                <dd>{{ offerText(campaign.offer) }}</dd>
              </div>
            </dl>
          </ElCard>

          <ElCard v-if="campaign.segment" class="review__card" shadow="never">
            <template #header>{{ tr.audienceStep.rule }}</template>
            <RuleView :group="campaign.segment.rule" />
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
          <div v-else class="review__checks">
            <ChannelCheck
              v-for="channel in campaign.channels"
              :key="channel"
              :campaign="campaign"
              :channel="channel"
              @state="(state) => (checks[channel] = state)"
            />
          </div>
        </div>

        <!-- Approval before sending, the delivery status after it; on a phone the status comes first. -->
        <aside
          class="layout-split__aside review__aside"
          :class="{ 'review__aside--delivery': locked }"
        >
          <DeliveryProgress
            v-if="locked"
            :campaign-id="campaign.id"
            :status="campaign.status"
            :timezone="catalogStore.catalog?.sending.timezone ?? 'Europe/Istanbul'"
            @update:status="statusChanged"
          />
          <ApprovalPanel
            v-else-if="catalogStore.catalog"
            :campaign="campaign"
            :sending="catalogStore.catalog.sending"
            :checks-passed="checksPassed"
            @approved="(approved) => (campaign = approved)"
            @back="backToContent"
          />
        </aside>
      </div>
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
  grid-template-columns: minmax(0, 1fr);
  gap: 10px 24px;
  margin: 0;
}

.review__item dt {
  font-size: 13px;
  color: var(--el-text-color-secondary);
}

.review__item dd {
  margin: 2px 0 0;
  overflow-wrap: anywhere;
}

.review__brief {
  white-space: pre-wrap;
}

.review__count {
  display: inline-block;
  margin-left: 12px;
}

.review__title {
  margin: 4px 0 12px;
  font-size: 16px;
}

/* Two channel checks side by side while the column is wide enough, one under the other otherwise. */
.review__checks {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(360px, 1fr));
  gap: 16px;
  align-items: start;
}

.review__checks > * {
  min-width: 0;
  margin-bottom: 0;
}

@media (min-width: 1024px) {
  .review__list {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .review__item--wide {
    grid-column: 1 / -1;
  }
}

@media (max-width: 1023px) {
  .review__aside--delivery {
    order: -1;
  }
}

@media (max-width: 767px) {
  .review__checks {
    grid-template-columns: minmax(0, 1fr);
  }

  .review__count {
    margin-left: 0;
    margin-right: 12px;
  }
}
</style>
