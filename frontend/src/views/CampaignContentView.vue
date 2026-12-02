<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { onBeforeRouteLeave, onBeforeRouteUpdate, useRoute, useRouter } from 'vue-router'
import { ElMessageBox } from 'element-plus'

import { campaignApi } from '@/api/endpoints'
import { toApiError } from '@/api/http'
import type { Campaign, Channel } from '@/api/types'
import CampaignSteps from '@/components/CampaignSteps.vue'
import CampaignLinkCard from '@/components/content/CampaignLinkCard.vue'
import ChannelContent from '@/components/content/ChannelContent.vue'
import { isLocked } from '@/campaign/steps'
import { errorMessage } from '@/locale/messages'
import { tr } from '@/locale/tr'
import { useCatalogStore } from '@/stores/catalog'

const props = defineProps<{ id: string }>()

const route = useRoute()
const router = useRouter()
const catalogStore = useCatalogStore()

const campaign = ref<Campaign | null>(null)
const loading = ref(true)
const loadError = ref<string | null>(null)
const autoStart = ref(false)
const linkVersion = ref(0)
const unsaved = reactive<Record<Channel, boolean>>({ sms: false, email: false })
const linkUnsaved = ref(false)

const anyUnsaved = computed(() => unsaved.sms || unsaved.email || linkUnsaved.value)
const locked = computed(() => campaign.value !== null && isLocked(campaign.value.status))
const canReview = computed(
  () => (campaign.value?.status === 'content_ready' || locked.value) && !anyUnsaved.value,
)

async function load() {
  loading.value = true
  loadError.value = null

  try {
    const [loaded] = await Promise.all([campaignApi.get(props.id), catalogStore.load()])
    campaign.value = loaded.data
  } catch (e) {
    const apiError = toApiError(e)
    loadError.value = errorMessage(apiError.code, apiError.params)
    return
  } finally {
    loading.value = false
  }

  if (route.query.generate === '1') {
    // An approved campaign never generates (D-84).
    autoStart.value = !locked.value
    // Drop the flag, so a page refresh does not generate again.
    await router.replace({ name: 'campaign-content', params: { id: props.id }, query: {} })
  }
}

let refreshRun = 0

/**
 * Both channels can finish at almost the same time, and each returns the campaign as it was right after its own
 * content was stored. Reading the campaign again makes sure the slower answer does not hide the other channel's content.
 */
async function channelUpdated(updated: Campaign) {
  campaign.value = updated
  const run = ++refreshRun

  try {
    const fresh = (await campaignApi.get(props.id)).data

    if (run === refreshRun) {
      campaign.value = fresh
    }
  } catch {
    // The campaign the channel returned stays; the next save or reload reads it again.
  }
}

function saveLink(updated: Campaign) {
  campaign.value = updated
  linkVersion.value++
}

async function confirmLeave(): Promise<boolean> {
  if (!anyUnsaved.value) {
    return true
  }

  try {
    await ElMessageBox.confirm(tr.contentStep.leaveConfirm, tr.contentStep.unsavedChanges, {
      confirmButtonText: tr.common.confirm,
      cancelButtonText: tr.common.cancel,
      type: 'warning',
    })
    return true
  } catch {
    return false
  }
}

onBeforeRouteLeave(confirmLeave)
// Moving to another campaign in the same page loses unsaved changes too; a query change (?generate=1) does not.
onBeforeRouteUpdate((to, from) => (to.params.id === from.params.id ? true : confirmLeave()))

onMounted(load)
// Another campaign in the same page: its editors start again (keyed by campaign) and nothing unsaved carries over.
watch(
  () => props.id,
  () => {
    unsaved.sms = false
    unsaved.email = false
    linkUnsaved.value = false
    void load()
  },
)
</script>

<template>
  <section>
    <CampaignSteps active="content" :campaign-id="campaign?.id" :status="campaign?.status" />
    <h1 class="page-title">{{ tr.contentStep.title }}</h1>

    <ElAlert v-if="loadError" :title="loadError" type="error" show-icon :closable="false">
      <ElButton @click="load">{{ tr.common.retry }}</ElButton>
    </ElAlert>

    <ElSkeleton v-else-if="loading" :rows="4" animated />

    <ElAlert
      v-else-if="campaign && campaign.segment === null"
      :title="tr.contentStep.needAudience"
      type="warning"
      show-icon
      :closable="false"
    >
      <ElButton @click="router.push({ name: 'campaign-audience', params: { id } })">
        {{ tr.wizard.steps.audience }}
      </ElButton>
    </ElAlert>

    <template v-else-if="campaign && catalogStore.catalog">
      <ElAlert
        v-if="locked"
        :title="tr.sendStep.lockedNotice"
        type="info"
        show-icon
        :closable="false"
        class="content__notice"
      />

      <ChannelContent
        v-for="channel in campaign.channels"
        :key="`${campaign.id}-${channel}`"
        :campaign="campaign"
        :channel="channel"
        :catalog="catalogStore.catalog"
        :link-version="linkVersion"
        :auto-start="autoStart"
        :readonly="locked"
        @update:campaign="channelUpdated"
        @dirty="(value: boolean) => (unsaved[channel] = value)"
      />

      <CampaignLinkCard
        :key="campaign.id"
        :campaign="campaign"
        :catalog="catalogStore.catalog"
        :readonly="locked"
        @update:campaign="saveLink"
        @dirty="(value: boolean) => (linkUnsaved = value)"
      />

      <div class="content__bar">
        <span v-if="!canReview" class="content__hint">{{ tr.contentStep.toReviewHint }}</span>
        <ElButton
          type="primary"
          :disabled="!canReview"
          @click="router.push({ name: 'campaign-review', params: { id } })"
        >
          {{ tr.contentStep.toReview }}
        </ElButton>
      </div>
    </template>
  </section>
</template>

<style scoped>
.content__notice {
  margin-bottom: 16px;
}

/* The way on stays at the bottom of the screen while the content is long. */
.content__bar {
  position: sticky;
  bottom: 0;
  z-index: 10;
  display: flex;
  flex-wrap: wrap;
  gap: 8px 16px;
  align-items: center;
  justify-content: flex-end;
  padding: 12px 16px calc(12px + env(safe-area-inset-bottom));
  background: var(--el-bg-color);
  border: 1px solid var(--el-border-color);
  border-radius: var(--el-border-radius-base);
  box-shadow: 0 -4px 12px rgb(0 0 0 / 8%);
}

.content__hint {
  flex: 1;
  min-width: 200px;
  font-size: 13px;
  color: var(--el-text-color-secondary);
}

@media (max-width: 767px) {
  .content__bar .el-button {
    width: 100%;
  }
}
</style>
