<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { Plus } from '@element-plus/icons-vue'

import { campaignApi } from '@/api/endpoints'
import { toApiError } from '@/api/http'
import type { CampaignStatus, CampaignSummary, Paginated } from '@/api/types'
import { STATUS_TAG_TYPES } from '@/campaign/status'
import { STEP_ROUTES, openingStep } from '@/campaign/steps'
import { errorMessage } from '@/locale/messages'
import { tr } from '@/locale/tr'

const router = useRouter()

const campaigns = ref<CampaignSummary[]>([])
const meta = ref<Paginated<CampaignSummary>['meta'] | null>(null)
const loading = ref(true)
const error = ref<string | null>(null)

const dateFormat = new Intl.DateTimeFormat('tr-TR', { dateStyle: 'medium', timeStyle: 'short' })
const EXCERPT_LENGTH = 90

function excerpt(brief: string): string {
  return brief.length > EXCERPT_LENGTH ? `${brief.slice(0, EXCERPT_LENGTH)}…` : brief
}

async function load(page = 1) {
  loading.value = true
  error.value = null

  try {
    const response = await campaignApi.list(page)
    campaigns.value = response.data
    meta.value = response.meta
  } catch (e) {
    const apiError = toApiError(e)
    error.value = errorMessage(apiError.code, apiError.params)
  } finally {
    loading.value = false
  }
}

function target(campaign: CampaignSummary) {
  return { name: STEP_ROUTES[openingStep(campaign.status)], params: { id: campaign.id } }
}

/** The link keeps the row reachable by keyboard; a click opens it the same way as a click on the row. */
function href(campaign: CampaignSummary): string {
  return router.resolve(target(campaign)).href
}

function open(campaign: CampaignSummary) {
  router.push(target(campaign))
}

onMounted(() => load())
</script>

<template>
  <section>
    <div class="list__head">
      <h1 class="page-title">{{ tr.campaignList.title }}</h1>
      <ElButton
        type="primary"
        size="large"
        :icon="Plus"
        @click="router.push({ name: 'campaign-new' })"
      >
        {{ tr.nav.newCampaign }}
      </ElButton>
    </div>

    <ElAlert v-if="error" :title="error" type="error" show-icon :closable="false">
      <ElButton @click="load(meta?.current_page ?? 1)">{{ tr.common.retry }}</ElButton>
    </ElAlert>

    <template v-else>
      <!-- Wide screens: a table. Narrow screens: the cards below (the other one is hidden with CSS). -->
      <ElTable
        v-loading="loading"
        class="list__table"
        :data="campaigns"
        :empty-text="loading ? tr.common.loading : tr.campaignList.empty"
        row-class-name="list__row"
        @row-click="open"
      >
        <ElTableColumn :label="tr.campaignList.columns.name" min-width="260">
          <template #default="{ row }">
            <!-- The whole row opens the campaign; the link keeps it reachable by keyboard. -->
            <a :href="href(row)" class="list__name list__link" @click.prevent.stop="open(row)">
              {{ row.name || tr.campaignList.untitled }}
            </a>
            <div class="list__excerpt">{{ excerpt(row.brief) }}</div>
          </template>
        </ElTableColumn>
        <ElTableColumn :label="tr.campaignList.columns.channels" min-width="120">
          <template #default="{ row }">
            <ElTag
              v-for="channel in row.channels"
              :key="channel"
              class="list__tag"
              type="info"
              size="small"
            >
              {{ tr.channels[channel as 'sms' | 'email'] }}
            </ElTag>
          </template>
        </ElTableColumn>
        <ElTableColumn :label="tr.campaignList.columns.status" width="120">
          <template #default="{ row }">
            <ElTag :type="STATUS_TAG_TYPES[row.status as CampaignStatus]" size="small">
              {{ tr.status[row.status as CampaignStatus] }}
            </ElTag>
          </template>
        </ElTableColumn>
        <ElTableColumn :label="tr.campaignList.columns.createdAt" width="170">
          <template #default="{ row }">{{ dateFormat.format(new Date(row.created_at)) }}</template>
        </ElTableColumn>
      </ElTable>

      <div v-loading="loading" class="list__cards">
        <p v-if="!loading && campaigns.length === 0" class="list__empty">
          {{ tr.campaignList.empty }}
        </p>
        <div
          v-for="campaign in campaigns"
          :key="campaign.id"
          class="list__card"
          role="link"
          tabindex="0"
          @click="open(campaign)"
          @keydown.enter="open(campaign)"
        >
          <div class="list__name">{{ campaign.name || tr.campaignList.untitled }}</div>
          <div class="list__excerpt">{{ excerpt(campaign.brief) }}</div>
          <div class="list__meta">
            <ElTag v-for="channel in campaign.channels" :key="channel" type="info" size="small">
              {{ tr.channels[channel] }}
            </ElTag>
            <ElTag :type="STATUS_TAG_TYPES[campaign.status]" size="small">
              {{ tr.status[campaign.status] }}
            </ElTag>
            <span class="list__date">{{ dateFormat.format(new Date(campaign.created_at)) }}</span>
          </div>
        </div>
      </div>

      <ElPagination
        v-if="meta && meta.last_page > 1"
        class="list__pagination"
        layout="prev, pager, next"
        :pager-count="5"
        :current-page="meta.current_page"
        :page-size="meta.per_page"
        :total="meta.total"
        @current-change="load"
      />
    </template>
  </section>
</template>

<style scoped>
.list__head {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 16px;
}

.list__head .page-title {
  margin: 0;
}

:deep(.list__row) {
  cursor: pointer;
}

:deep(.list__row:hover > td.el-table__cell) {
  background: var(--el-color-primary-light-9);
}

.list__name {
  font-weight: 600;
}

.list__link {
  display: inline-block;
  color: inherit;
  text-decoration: none;
}

.list__link:hover,
.list__link:focus-visible {
  color: var(--el-color-primary);
  text-decoration: underline;
}

.list__card:hover {
  background: var(--el-color-primary-light-9);
}

.list__excerpt {
  color: var(--el-text-color-secondary);
  font-size: 13px;
  line-height: 1.4;
}

.list__tag + .list__tag {
  margin-left: 4px;
}

.list__cards {
  display: none;
}

.list__card {
  padding: 12px;
  cursor: pointer;
  background: var(--el-bg-color);
  border: 1px solid var(--el-border-color-light);
  border-radius: var(--el-border-radius-base);
}

.list__card + .list__card {
  margin-top: 8px;
}

.list__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  align-items: center;
  margin-top: 8px;
}

.list__date,
.list__empty {
  font-size: 13px;
  color: var(--el-text-color-secondary);
}

.list__empty {
  text-align: center;
}

@media (max-width: 767px) {
  .list__table {
    display: none;
  }

  .list__cards {
    display: block;
    min-height: 60px;
  }

  .list__head .el-button {
    flex-shrink: 0;
  }
}

.list__pagination {
  justify-content: center;
  margin-top: 16px;
}
</style>
