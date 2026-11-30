<script setup lang="ts">
import { ref } from 'vue'

import { campaignApi } from '@/api/endpoints'
import { toApiError } from '@/api/http'
import type { Campaign, Catalog, LinkType } from '@/api/types'
import { errorMessage } from '@/locale/messages'
import { tr } from '@/locale/tr'

const props = defineProps<{ campaign: Campaign; catalog: Catalog; readonly?: boolean }>()
const emit = defineEmits<{ 'update:campaign': [campaign: Campaign] }>()

const type = ref<LinkType>(props.campaign.link.type)
const category = ref(props.campaign.link.category ?? '')
const url = ref(props.campaign.link.url ?? '')
const saving = ref(false)
const error = ref<string | null>(null)
const saved = ref(false)

async function save() {
  saving.value = true
  error.value = null
  saved.value = false

  try {
    const response = await campaignApi.updateLink(props.campaign.id, {
      type: type.value,
      category: type.value === 'category' ? category.value : null,
      url: type.value === 'custom' ? url.value : null,
    })
    saved.value = true
    emit('update:campaign', response.data)
  } catch (e) {
    const apiError = toApiError(e)
    error.value = errorMessage(apiError.code, apiError.params)
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <ElCard class="link">
    <template #header>{{ tr.contentStep.link.title }}</template>

    <div class="field-row">
      <label class="field field--medium">
        <span class="field__label">{{ tr.contentStep.link.label }}</span>
        <ElSelect
          v-model="type"
          :aria-label="tr.contentStep.link.label"
          :disabled="readonly"
          class="field__control"
          @change="saved = false"
        >
          <ElOption
            v-for="option in catalog.link_types"
            :key="option"
            :value="option"
            :label="tr.linkTypes[option]"
          />
        </ElSelect>
      </label>

      <label v-if="type === 'category'" class="field field--medium">
        <span class="field__label">{{ tr.contentStep.link.category }}</span>
        <ElSelect
          v-model="category"
          :aria-label="tr.contentStep.link.category"
          :disabled="readonly"
          class="field__control"
        >
          <ElOption
            v-for="option in catalog.categories"
            :key="option"
            :value="option"
            :label="tr.catalog.categories[option] ?? option"
          />
        </ElSelect>
      </label>

      <label v-if="type === 'custom'" class="field field--wide">
        <span class="field__label">{{ tr.contentStep.link.url }}</span>
        <ElInput
          v-model="url"
          :placeholder="tr.contentStep.link.urlPlaceholder"
          :aria-label="tr.contentStep.link.url"
          :readonly="readonly"
        />
      </label>
    </div>

    <p v-if="campaign.channels.includes('sms')" class="link__hint">
      {{ tr.contentStep.link.smsHint }}
    </p>
    <p v-if="campaign.channels.includes('email')" class="link__hint">
      {{ tr.contentStep.link.emailHint }}
    </p>

    <ElAlert
      v-if="error"
      :title="error"
      type="error"
      show-icon
      :closable="false"
      class="link__alert"
    />

    <div v-if="!readonly" class="link__actions">
      <span v-if="saved" class="link__saved">{{ tr.contentStep.saved }}</span>
      <ElButton :loading="saving" @click="save">{{ tr.contentStep.link.save }}</ElButton>
    </div>
  </ElCard>
</template>

<style scoped>
.link {
  margin-bottom: 16px;
}

.link__hint {
  margin: 8px 0 0;
  font-size: 13px;
  color: var(--el-text-color-secondary);
}

.link__alert {
  margin-top: 12px;
}

.link__actions {
  display: flex;
  gap: 12px;
  align-items: center;
  justify-content: flex-end;
  margin-top: 12px;
}

.link__saved {
  font-size: 13px;
  color: var(--el-color-success);
}

@media (max-width: 767px) {
  .link__actions .el-button {
    flex: 1;
  }
}
</style>
