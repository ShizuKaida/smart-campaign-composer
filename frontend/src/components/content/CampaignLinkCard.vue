<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { InfoFilled } from '@element-plus/icons-vue'

import { campaignApi } from '@/api/endpoints'
import { toApiError } from '@/api/http'
import type { Campaign, CampaignLink, Catalog, LinkType } from '@/api/types'
import { errorMessage } from '@/locale/messages'
import { tr } from '@/locale/tr'

const props = defineProps<{
  campaign: Campaign
  catalog: Catalog
  readonly?: boolean
  /** Claude is writing a channel: the row stays in place, but cannot be changed or saved until it is done. */
  disabled?: boolean
}>()
const emit = defineEmits<{ 'update:campaign': [campaign: Campaign]; dirty: [dirty: boolean] }>()

const type = ref<LinkType>(props.campaign.link.type)
const category = ref(props.campaign.link.category ?? '')
const url = ref(props.campaign.link.url ?? '')
const saving = ref(false)
const error = ref<string | null>(null)
const saved = ref(false)

/** The link as it would be stored: only the custom type has a URL, only the category type a category. */
const current = computed<CampaignLink>(() => ({
  type: type.value,
  category: type.value === 'category' ? category.value : null,
  url: type.value === 'custom' ? url.value : null,
}))

function sameLink(a: CampaignLink, b: CampaignLink): boolean {
  return (
    a.type === b.type &&
    (a.category ?? null) === (b.category ?? null) &&
    (a.url ?? null) === (b.url ?? null)
  )
}

/**
 * Unsaved link changes count like unsaved texts: the page warns before leaving and waits before the review. A save
 * still running counts too: its answer changes what is stored, so going back to the stored value meanwhile does not
 * make the card clean, and leaving before the answer would lose the value on screen without a warning.
 */
const dirty = computed(() => saving.value || !sameLink(current.value, props.campaign.link))

async function save() {
  const sent = current.value

  saving.value = true
  error.value = null
  saved.value = false

  try {
    const response = await campaignApi.updateLink(props.campaign.id, sent)
    emit('update:campaign', response.data)
    // A change made while the request ran is not what was saved.
    saved.value = sameLink(current.value, sent)
  } catch (e) {
    const apiError = toApiError(e)
    error.value = errorMessage(apiError.code, apiError.params)
  } finally {
    saving.value = false
  }
}

watch([type, category, url], () => {
  saved.value = false
})
watch(dirty, (value) => emit('dirty', value), { immediate: true })
</script>

<template>
  <div class="link">
    <div class="link__row">
      <span class="link__title">
        {{ tr.contentStep.link.inline }}
        <ElTooltip placement="bottom">
          <template #content>
            <p v-if="campaign.channels.includes('sms')" class="link__hint">
              {{ tr.contentStep.link.smsHint }}
            </p>
            <p v-if="campaign.channels.includes('email')" class="link__hint">
              {{ tr.contentStep.link.emailHint }}
            </p>
          </template>
          <ElIcon class="link__info" tabindex="0" :aria-label="tr.contentStep.link.hints">
            <InfoFilled />
          </ElIcon>
        </ElTooltip>
      </span>

      <ElSelect
        v-model="type"
        :aria-label="tr.contentStep.link.label"
        :disabled="readonly || disabled"
        class="link__select"
      >
        <ElOption
          v-for="option in catalog.link_types"
          :key="option"
          :value="option"
          :label="tr.linkTypes[option]"
        />
      </ElSelect>

      <ElSelect
        v-if="type === 'category'"
        v-model="category"
        :aria-label="tr.contentStep.link.category"
        :placeholder="tr.contentStep.link.category"
        :disabled="readonly || disabled"
        class="link__select"
      >
        <ElOption
          v-for="option in catalog.categories"
          :key="option"
          :value="option"
          :label="tr.catalog.categories[option] ?? option"
        />
      </ElSelect>

      <ElInput
        v-if="type === 'custom'"
        v-model="url"
        :placeholder="tr.contentStep.link.urlPlaceholder"
        :aria-label="tr.contentStep.link.url"
        :readonly="readonly || disabled"
        class="link__url"
      />

      <template v-if="!readonly">
        <ElButton :loading="saving" :disabled="disabled" class="link__save" @click="save">
          {{ tr.contentStep.link.save }}
        </ElButton>
        <span v-if="saved" class="link__saved">{{ tr.contentStep.saved }}</span>
      </template>
    </div>

    <ElAlert
      v-if="error"
      :title="error"
      type="error"
      show-icon
      :closable="false"
      class="link__alert"
    />
  </div>
</template>

<style scoped>
/* One compact row above the channel tabs: label, target and the save button. */
.link {
  padding: 8px 12px;
  margin-bottom: 12px;
  background: var(--el-bg-color);
  border: 1px solid var(--el-border-color-light);
  border-radius: var(--el-border-radius-base);
}

.link__row {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 12px;
  align-items: center;
}

.link__title {
  display: inline-flex;
  gap: 6px;
  align-items: center;
  font-weight: 600;
}

.link__info {
  color: var(--el-text-color-secondary);
  cursor: help;
}

.link__select {
  width: 220px;
}

.link__url {
  flex: 1 1 260px;
  min-width: 0;
  width: auto;
}

.link__hint {
  max-width: 280px;
  margin: 0;
}

.link__hint + .link__hint {
  margin-top: 4px;
}

.link__alert {
  margin-top: 8px;
}

.link__saved {
  font-size: 13px;
  color: var(--el-color-success);
}

@media (max-width: 767px) {
  .link__row {
    align-items: stretch;
  }

  .link__title {
    flex: 1 0 100%;
  }

  .link__select,
  .link__url,
  .link__save {
    flex: 1 0 100%;
    width: 100%;
  }
}
</style>
