<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'
import { ArrowRight, ChatDotRound, Message } from '@element-plus/icons-vue'

import { campaignApi } from '@/api/endpoints'
import { toApiError } from '@/api/http'
import type { Channel } from '@/api/types'
import { BRIEF_MAX, briefError as briefLengthError } from '@/campaign/brief'
import CampaignSteps from '@/components/CampaignSteps.vue'
import StepActionBar from '@/components/StepActionBar.vue'
import { errorMessage } from '@/locale/messages'
import { tr } from '@/locale/tr'

const NAME_MAX = 120

const CHANNEL_OPTIONS = [
  { value: 'sms', icon: ChatDotRound },
  { value: 'email', icon: Message },
] as const

const router = useRouter()

const name = ref('')
const brief = ref('')
const channels = ref<Channel[]>([])
const submitting = ref(false)
const submitted = ref(false)
const serverError = ref<string | null>(null)
const serverFields = ref<string[]>([])

const briefError = computed(() => briefLengthError(brief.value))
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
      <div class="layout-split">
        <ElCard shadow="never">
          <ElFormItem :label="tr.briefStep.nameLabel">
            <ElInput v-model="name" :maxlength="NAME_MAX" />
            <div v-if="nameInvalid" class="brief__error" role="alert">
              {{ tr.errors.validation_failed }}
            </div>
          </ElFormItem>

          <ElFormItem :label="tr.briefStep.briefLabel" class="brief__item-last">
            <ElInput
              v-model="brief"
              type="textarea"
              :autosize="{ minRows: 8, maxRows: 16 }"
              :placeholder="tr.briefStep.briefPlaceholder"
            />
            <div
              class="brief__counter"
              :class="{ 'brief__counter--over': brief.length > BRIEF_MAX }"
            >
              {{ brief.length }} / {{ BRIEF_MAX }}
            </div>
            <div v-if="shownBriefError" class="brief__error" role="alert">
              {{ shownBriefError }}
            </div>
          </ElFormItem>
        </ElCard>

        <aside class="layout-split__aside brief__aside">
          <ElCard shadow="never">
            <ElFormItem :label="tr.briefStep.channelsLabel" class="brief__item-last">
              <ElCheckboxGroup v-model="channels" class="brief__channels">
                <ElCheckbox
                  v-for="option in CHANNEL_OPTIONS"
                  :key="option.value"
                  :value="option.value"
                  border
                  class="brief__channel"
                >
                  <span class="brief__channel-body">
                    <ElIcon :size="28" class="brief__channel-icon"
                      ><component :is="option.icon"
                    /></ElIcon>
                    <span class="brief__channel-text">
                      <strong>{{ tr.channels[option.value] }}</strong>
                      <span class="brief__channel-desc">
                        {{ tr.briefStep.channelDescriptions[option.value] }}
                      </span>
                    </span>
                  </span>
                </ElCheckbox>
              </ElCheckboxGroup>
              <div class="brief__hint">{{ tr.briefStep.channelsHint }}</div>
              <div v-if="shownChannelsError" class="brief__error" role="alert">
                {{ shownChannelsError }}
              </div>
            </ElFormItem>
          </ElCard>

          <ElCard shadow="never" class="brief__tips">
            <template #header>{{ tr.briefStep.tipsTitle }}</template>
            <ul>
              <li v-for="tip in tr.briefStep.tips" :key="tip">{{ tip }}</li>
            </ul>
          </ElCard>
        </aside>
      </div>

      <StepActionBar>
        <template #actions>
          <ElButton size="large" @click="router.push({ name: 'campaigns' })">
            {{ tr.common.cancel }}
          </ElButton>
          <ElButton
            type="primary"
            size="large"
            native-type="submit"
            :loading="submitting"
            :disabled="submitting"
          >
            {{ tr.briefStep.submit }}
            <ElIcon class="el-icon--right"><ArrowRight /></ElIcon>
          </ElButton>
        </template>
      </StepActionBar>
    </ElForm>
  </section>
</template>

<style scoped>
.brief__alert {
  margin-bottom: 16px;
}

.brief__item-last {
  margin-bottom: 0;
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
  margin-top: 8px;
  font-size: 13px;
  color: var(--el-text-color-secondary);
}

.brief__aside {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

/* Two big selectable tiles; the checkbox inside keeps keyboard and screen reader behavior. */
.brief__channels {
  display: flex;
  flex-direction: column;
  gap: 10px;
  width: 100%;
}

.brief__channels :deep(.el-checkbox.brief__channel) {
  display: flex;
  align-items: center;
  width: 100%;
  height: auto;
  min-height: 72px;
  margin: 0;
  padding: 12px 14px;
  white-space: normal;
}

.brief__channels :deep(.el-checkbox.brief__channel.is-checked) {
  background: var(--el-color-primary-light-9);
  border-color: var(--el-color-primary);
  box-shadow: 0 0 0 1px var(--el-color-primary);
}

/* A bigger box with a clear tick: both channels can be chosen together. */
.brief__channels :deep(.el-checkbox.brief__channel .el-checkbox__inner) {
  width: 20px;
  height: 20px;
  border-width: 2px;
}

/* Only the tick's size: Element Plus centres it itself (top and left 50% with a translate). */
.brief__channels :deep(.el-checkbox.brief__channel .el-checkbox__inner::after) {
  width: 4px;
  height: 9px;
  border-width: 2px;
}

.brief__channels :deep(.el-checkbox.brief__channel .el-checkbox__label) {
  flex: 1;
  min-width: 0;
  padding-left: 12px;
  line-height: 1.4;
}

.brief__channel-body {
  display: flex;
  gap: 12px;
  align-items: center;
}

.brief__channel-icon {
  flex-shrink: 0;
  color: var(--el-text-color-secondary);
}

.is-checked .brief__channel-icon {
  color: var(--el-color-primary);
}

.brief__channel-text {
  display: flex;
  flex-direction: column;
  min-width: 0;
}

.brief__channel-desc {
  font-size: 13px;
  font-weight: 400;
  color: var(--el-text-color-secondary);
}

.brief__tips ul {
  padding-left: 18px;
  margin: 0;
  font-size: 14px;
  line-height: 1.6;
  color: var(--el-text-color-regular);
}

.brief__tips :deep(.el-card__body) {
  padding-top: 12px;
  padding-bottom: 12px;
}
</style>
