<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'

import { campaignApi } from '@/api/endpoints'
import { toApiError } from '@/api/http'
import type { Channel } from '@/api/types'
import CampaignSteps from '@/components/CampaignSteps.vue'
import { errorMessage, formatText } from '@/locale/messages'
import { tr } from '@/locale/tr'

const BRIEF_MIN = 10
const BRIEF_MAX = 2000
const NAME_MAX = 120

const router = useRouter()

const name = ref('')
const brief = ref('')
const channels = ref<Channel[]>([])
const submitting = ref(false)
const submitted = ref(false)
const serverError = ref<string | null>(null)
const serverFields = ref<string[]>([])

const briefError = computed(() => {
  const length = brief.value.trim().length

  if (length < BRIEF_MIN) {
    return formatText(tr.briefStep.errors.briefTooShort, { min: BRIEF_MIN })
  }

  return length > BRIEF_MAX
    ? formatText(tr.briefStep.errors.briefTooLong, { max: BRIEF_MAX })
    : null
})
const channelsError = computed(() =>
  channels.value.length === 0 ? tr.briefStep.errors.channelsRequired : null,
)

// Errors show after the first submit attempt, or when the backend named the field.
const shownBriefError = computed(() =>
  submitted.value && briefError.value
    ? briefError.value
    : serverFields.value.includes('brief')
      ? tr.errors.validation_failed
      : null,
)
const shownChannelsError = computed(() =>
  submitted.value && channelsError.value
    ? channelsError.value
    : serverFields.value.some((field) => field.startsWith('channels'))
      ? tr.errors.validation_failed
      : null,
)
const nameInvalid = computed(() => serverFields.value.includes('name'))

async function submit() {
  submitted.value = true
  serverError.value = null
  serverFields.value = []

  if (briefError.value !== null || channelsError.value !== null) {
    return
  }

  submitting.value = true

  try {
    const response = await campaignApi.create({
      brief: brief.value.trim(),
      channels: channels.value,
      name: name.value.trim() === '' ? null : name.value.trim(),
    })
    await router.push({
      name: 'campaign-audience',
      params: { id: response.data.id },
      query: { generate: '1' },
    })
  } catch (e) {
    const apiError = toApiError(e)
    serverError.value = errorMessage(apiError.code, apiError.params)
    serverFields.value = Object.keys(apiError.fieldErrors)
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <section>
    <CampaignSteps active="brief" />
    <h1 class="page-title">{{ tr.briefStep.title }}</h1>

    <ElAlert
      v-if="serverError"
      :title="serverError"
      type="error"
      show-icon
      :closable="false"
      class="brief__alert"
    />

    <ElForm label-position="top" @submit.prevent="submit">
      <ElFormItem :label="tr.briefStep.nameLabel">
        <ElInput v-model="name" :maxlength="NAME_MAX" />
        <div v-if="nameInvalid" class="brief__error" role="alert">
          {{ tr.errors.validation_failed }}
        </div>
      </ElFormItem>

      <ElFormItem :label="tr.briefStep.briefLabel">
        <ElInput
          v-model="brief"
          type="textarea"
          :rows="6"
          :placeholder="tr.briefStep.briefPlaceholder"
        />
        <div class="brief__counter" :class="{ 'brief__counter--over': brief.length > BRIEF_MAX }">
          {{ brief.length }} / {{ BRIEF_MAX }}
        </div>
        <div v-if="shownBriefError" class="brief__error" role="alert">{{ shownBriefError }}</div>
      </ElFormItem>

      <ElFormItem :label="tr.briefStep.channelsLabel">
        <ElCheckboxGroup v-model="channels">
          <ElCheckbox value="sms">{{ tr.channels.sms }}</ElCheckbox>
          <ElCheckbox value="email">{{ tr.channels.email }}</ElCheckbox>
        </ElCheckboxGroup>
        <div class="brief__hint">{{ tr.briefStep.channelsHint }}</div>
        <div v-if="shownChannelsError" class="brief__error" role="alert">
          {{ shownChannelsError }}
        </div>
      </ElFormItem>

      <div class="brief__actions">
        <ElButton @click="router.push({ name: 'campaigns' })">{{ tr.common.cancel }}</ElButton>
        <ElButton type="primary" native-type="submit" :loading="submitting" :disabled="submitting">
          {{ tr.briefStep.submit }}
        </ElButton>
      </div>
    </ElForm>
  </section>
</template>

<style scoped>
.brief__alert {
  margin-bottom: 16px;
}

.brief__counter {
  width: 100%;
  text-align: right;
  font-size: 12px;
  color: var(--el-text-color-secondary);
}

.brief__counter--over {
  color: var(--el-color-danger);
}

.brief__error {
  width: 100%;
  font-size: 13px;
  color: var(--el-color-danger);
}

.brief__hint {
  width: 100%;
  font-size: 13px;
  color: var(--el-text-color-secondary);
}

@media (max-width: 767px) {
  .brief__actions .el-button {
    flex: 1;
  }
}

.brief__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  justify-content: flex-end;
}
</style>
