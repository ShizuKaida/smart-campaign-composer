<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'

import { campaignApi } from '@/api/endpoints'
import { toApiError } from '@/api/http'
import type { Campaign } from '@/api/types'
import CampaignSteps from '@/components/CampaignSteps.vue'
import ChannelCheck from '@/components/content/ChannelCheck.vue'
import RuleView from '@/components/segment/RuleView.vue'
import { errorMessage, formatText } from '@/locale/messages'
import { tr } from '@/locale/tr'

const props = defineProps<{ id: string }>()

const router = useRouter()

const campaign = ref<Campaign | null>(null)
const loading = ref(true)
const error = ref<string | null>(null)

const numberFormat = new Intl.NumberFormat('tr-TR')

async function load() {
  loading.value = true
  error.value = null

  try {
    campaign.value = (await campaignApi.get(props.id)).data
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
      v-else-if="campaign && campaign.status !== 'content_ready'"
      :title="tr.reviewStep.notReady"
      type="warning"
      show-icon
      :closable="false"
    >
      <ElButton @click="backToContent">{{ tr.reviewStep.backToContent }}</ElButton>
    </ElAlert>

    <template v-else-if="campaign">
      <ElCard class="review__card">
        <template #header>{{ tr.reviewStep.summary }}</template>
        <dl class="review__list">
          <dt>{{ tr.campaignList.columns.name }}</dt>
          <dd>{{ campaign.name || tr.campaignList.untitled }}</dd>
          <dt>{{ tr.briefStep.briefLabel }}</dt>
          <dd class="review__brief">{{ campaign.brief }}</dd>
          <dt>{{ tr.campaignList.columns.channels }}</dt>
          <dd>{{ campaign.channels.map((channel) => tr.channels[channel]).join(', ') }}</dd>
          <template v-if="campaign.segment">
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
      <ChannelCheck
        v-for="channel in campaign.channels"
        :key="channel"
        :campaign="campaign"
        :channel="channel"
      />

      <div class="review__actions">
        <p class="review__hint">{{ tr.reviewStep.approveComingSoon }}</p>
        <div class="review__buttons">
          <ElButton @click="backToContent">{{ tr.reviewStep.backToContent }}</ElButton>
          <ElButton type="primary" disabled>{{ tr.reviewStep.approve }}</ElButton>
        </div>
      </div>
    </template>
  </section>
</template>

<style scoped>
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

.review__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 12px 16px;
  align-items: center;
  justify-content: space-between;
}

.review__hint {
  margin: 0;
  font-size: 13px;
  color: var(--el-text-color-secondary);
}

.review__buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

@media (max-width: 767px) {
  .review__list {
    grid-template-columns: minmax(0, 1fr);
    gap: 2px;
  }

  .review__list dd {
    margin-bottom: 8px;
  }

  .review__buttons,
  .review__buttons .el-button {
    width: 100%;
  }
}
</style>
