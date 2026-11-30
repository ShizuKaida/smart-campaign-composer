<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'

import { contentApi } from '@/api/endpoints'
import { toApiError } from '@/api/http'
import type {
  Campaign,
  Channel,
  ContentPreview,
  EmailMessage,
  RuleProblem,
  SmsMessage,
} from '@/api/types'
import { errorMessage } from '@/locale/messages'
import { tr } from '@/locale/tr'

import ContentCheckResult from './ContentCheckResult.vue'
import EmailPreview from './EmailPreview.vue'
import PhoneBubble from './PhoneBubble.vue'

const props = defineProps<{ campaign: Campaign; channel: Channel }>()
const emit = defineEmits<{ state: [state: 'checking' | 'passed' | 'failed'] }>()

const preview = ref<ContentPreview<SmsMessage | EmailMessage> | null>(null)
const problems = ref<RuleProblem[]>([])
const checking = ref(true)
const error = ref<string | null>(null)

/** The final check: the saved content against every recipient (D-07, D-31). */
async function check() {
  const content = props.campaign.contents[props.channel]

  if (content === undefined) {
    checking.value = false
    return
  }

  try {
    const response = await contentApi.preview(props.campaign.id, props.channel, content.fields)
    preview.value = response.data
    problems.value = response.data.problems
  } catch (e) {
    const apiError = toApiError(e)

    if (apiError.code === 'invalid_content') {
      problems.value = (apiError.params.errors as RuleProblem[] | undefined) ?? []
    } else {
      error.value = errorMessage(apiError.code, apiError.params)
    }
  } finally {
    checking.value = false
  }
}

/** What the approval needs to know: still running, every recipient fine, or a problem / error. */
const state = computed<'checking' | 'passed' | 'failed'>(() => {
  if (checking.value) {
    return 'checking'
  }

  return error.value === null && problems.value.length === 0 && preview.value !== null
    ? 'passed'
    : 'failed'
})

watch(state, (value) => emit('state', value), { immediate: true })
onMounted(check)
</script>

<template>
  <ElCard class="check">
    <template #header>{{ tr.channels[channel] }}</template>

    <ElAlert v-if="error" :title="error" type="error" show-icon :closable="false">
      <ElButton @click="((checking = true), (error = null), check())">{{
        tr.common.retry
      }}</ElButton>
    </ElAlert>
    <template v-else>
      <ContentCheckResult
        :preview="preview"
        :problems="problems"
        :checking="checking"
        list-problems
      />
      <ElAlert
        v-if="!checking && problems.length > 0"
        :title="tr.reviewStep.checkFailed"
        type="error"
        show-icon
        :closable="false"
        class="check__alert"
      />
      <div v-if="preview?.message" class="check__message">
        <PhoneBubble v-if="channel === 'sms'" :text="(preview.message as SmsMessage).text" />
        <EmailPreview v-else :html="(preview.message as EmailMessage).html" />
      </div>
    </template>
  </ElCard>
</template>

<style scoped>
.check {
  margin-bottom: 16px;
}

.check__alert,
.check__message {
  margin-top: 12px;
}
</style>
