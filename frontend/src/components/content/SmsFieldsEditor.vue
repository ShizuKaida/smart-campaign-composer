<script setup lang="ts">
import { ref } from 'vue'

import type { ContentPreview, RuleProblem, SmsFields, SmsMessage } from '@/api/types'
import { characterCount } from '@/content/fields'
import { formatText } from '@/locale/messages'
import { tr } from '@/locale/tr'

import ContentCheckResult from './ContentCheckResult.vue'
import LimitCounter from './LimitCounter.vue'
import PhoneBubble from './PhoneBubble.vue'
import PlaceholderChips from './PlaceholderChips.vue'
import PlaceholderInput from './PlaceholderInput.vue'

defineProps<{
  fields: SmsFields
  variables: string[]
  /** Problems by field path, from problemsByField(). */
  problems: Map<string, RuleProblem[]>
  preview: ContentPreview<SmsMessage> | null
  /** Every problem of the last check, for the summary. */
  allProblems: RuleProblem[]
  checking: boolean
  /** An approved campaign's content is shown without editing (D-84). */
  readonly?: boolean
}>()
const emit = defineEmits<{ 'update:fields': [fields: SmsFields] }>()

const text = ref<InstanceType<typeof PlaceholderInput> | null>(null)
</script>

<template>
  <div class="sms">
    <div class="sms__form">
      <PlaceholderInput
        ref="text"
        textarea
        :autosize="{ minRows: 4, maxRows: 10 }"
        :model-value="fields.text"
        :label="tr.contentStep.fields.text!"
        :problems="problems.get('text')"
        :readonly="readonly"
        @update:model-value="(value: string) => emit('update:fields', { text: value })"
      />
      <PlaceholderChips
        v-if="!readonly"
        :variables="variables"
        @insert="(variable) => text?.insert(variable)"
      />
      <div class="sms__counts">
        <span>{{
          formatText(tr.contentStep.templateLength, { count: characterCount(fields.text) })
        }}</span>
        <LimitCounter :limit="preview?.limits.text" />
      </div>
    </div>

    <div class="sms__preview">
      <div v-if="preview?.message">
        <div class="sms__preview-title">{{ tr.contentStep.preview }}</div>
        <PhoneBubble :text="preview.message.text" />
      </div>
      <ContentCheckResult :preview="preview" :problems="allProblems" :checking="checking" />
    </div>
  </div>
</template>

<style scoped>
/* The text on the left and what the recipient will see on the right, from 1024 px on (D-88). */
.sms {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 12px 24px;
  align-items: start;
}

@media (min-width: 1024px) {
  .sms {
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
  }
}

.sms__form,
.sms__preview {
  display: flex;
  flex-direction: column;
  gap: 10px;
  min-width: 0;
}

.sms__preview-title {
  margin-bottom: 4px;
  font-size: 12px;
  color: var(--el-text-color-secondary);
}

.sms__counts {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 16px;
  font-size: 12px;
  color: var(--el-text-color-secondary);
}
</style>
