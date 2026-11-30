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
    <PlaceholderInput
      ref="text"
      textarea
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
    <div v-if="preview?.message">
      <PhoneBubble :text="preview.message.text" />
    </div>
    <ContentCheckResult :preview="preview" :problems="allProblems" :checking="checking" />
  </div>
</template>

<style scoped>
.sms {
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.sms__counts {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 16px;
  font-size: 12px;
  color: var(--el-text-color-secondary);
}
</style>
