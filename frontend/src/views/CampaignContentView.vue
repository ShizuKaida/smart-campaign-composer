<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { onBeforeRouteLeave, onBeforeRouteUpdate, useRoute, useRouter } from 'vue-router'
import { ElMessageBox } from 'element-plus'
import { ArrowRight, Check, WarningFilled } from '@element-plus/icons-vue'

import { campaignApi } from '@/api/endpoints'
import { toApiError } from '@/api/http'
import type { Campaign, Channel } from '@/api/types'
import CampaignSteps from '@/components/CampaignSteps.vue'
import StepActionBar from '@/components/StepActionBar.vue'
import CampaignLinkCard from '@/components/content/CampaignLinkCard.vue'
import CampaignOfferCard from '@/components/content/CampaignOfferCard.vue'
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
// While Claude writes a channel, the link row and the way on stay in place but cannot be used until it is done.
const writing = reactive<Record<Channel, boolean>>({ sms: false, email: false })
const linkUnsaved = ref(false)
const offerUnsaved = ref(false)
// Which channel's tab is open. Every channel's editor stays mounted while its tab is hidden.
const activeChannel = ref<Channel>('sms')
// A campaign without SMS opens on its first channel.
const openTab = computed({
  get: () =>
    campaign.value?.channels.includes(activeChannel.value)
      ? activeChannel.value
      : (campaign.value?.channels[0] ?? activeChannel.value),
  set: (channel: Channel) => {
    activeChannel.value = channel
  },
})

const anyUnsaved = computed(
  () => unsaved.sms || unsaved.email || linkUnsaved.value || offerUnsaved.value,
)
const anyWriting = computed(() => writing.sms || writing.email)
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

/** A saved link or offer changes what the previews render, so they are checked again. */
function saveSetting(updated: Campaign) {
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
    writing.sms = false
    writing.email = false
    unsaved.sms = false
    unsaved.email = false
    linkUnsaved.value = false
    offerUnsaved.value = false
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

      <CampaignLinkCard
        :key="campaign.id"
        :campaign="campaign"
        :catalog="catalogStore.catalog"
        :readonly="locked"
        :disabled="anyWriting"
        @update:campaign="saveSetting"
        @dirty="(value: boolean) => (linkUnsaved = value)"
      />

      <CampaignOfferCard
        v-if="campaign.channels.includes('email')"
        :key="campaign.id"
        :campaign="campaign"
        :readonly="locked"
        :disabled="anyWriting"
        @update:campaign="saveSetting"
        @dirty="(value: boolean) => (offerUnsaved = value)"
      />

      <!-- Not lazy: hidden tabs stay mounted, so unsaved edits, a running generation and the dirty events survive switching. -->
      <ElTabs
        v-model="openTab"
        type="border-card"
        class="content__tabs"
        :aria-label="tr.contentStep.tabsLabel"
      >
        <ElTabPane
          v-for="channel in campaign.channels"
          :key="`${campaign.id}-${channel}`"
          :name="channel"
        >
          <template #label>
            <span class="content__tab">
              {{ tr.channels[channel] }}
              <ElTooltip v-if="unsaved[channel]" :content="tr.contentStep.unsavedChanges">
                <span
                  class="content__mark content__mark--unsaved"
                  role="img"
                  :aria-label="tr.contentStep.unsavedChanges"
                  >●</span
                >
              </ElTooltip>
              <ElIcon
                v-else-if="!campaign.contents[channel]"
                class="content__mark content__mark--missing"
                role="img"
                :aria-label="tr.contentStep.tabMissing"
              >
                <WarningFilled />
              </ElIcon>
              <ElIcon
                v-else
                class="content__mark content__mark--saved"
                role="img"
                :aria-label="tr.contentStep.saved"
              >
                <Check />
              </ElIcon>
            </span>
          </template>

          <ChannelContent
            embedded
            :campaign="campaign"
            :channel="channel"
            :catalog="catalogStore.catalog"
            :link-version="linkVersion"
            :auto-start="autoStart"
            :readonly="locked"
            @update:campaign="channelUpdated"
            @dirty="(value: boolean) => (unsaved[channel] = value)"
            @writing="(value: boolean) => (writing[channel] = value)"
          />
        </ElTabPane>
      </ElTabs>

      <StepActionBar>
        <span v-if="!canReview" class="content__hint">{{ tr.contentStep.toReviewHint }}</span>
        <template #actions>
          <ElButton
            type="primary"
            size="large"
            :disabled="!canReview"
            @click="router.push({ name: 'campaign-review', params: { id } })"
          >
            {{ tr.contentStep.toReview }}
            <ElIcon class="el-icon--right"><ArrowRight /></ElIcon>
          </ElButton>
        </template>
      </StepActionBar>
    </template>
  </section>
</template>

<style scoped>
.content__notice {
  margin-bottom: 12px;
}

.content__tabs {
  border-radius: var(--el-border-radius-base);
}

.content__tab {
  display: inline-flex;
  gap: 6px;
  align-items: center;
}

.content__mark--unsaved {
  font-size: 12px;
  line-height: 1;
  color: var(--el-color-warning);
}

.content__mark--missing {
  color: var(--el-color-warning);
}

.content__mark--saved {
  color: var(--el-color-success);
}

.content__hint {
  font-size: 13px;
  color: var(--el-text-color-secondary);
}
</style>
