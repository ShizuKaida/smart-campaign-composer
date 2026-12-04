<script setup lang="ts">
import { nextTick, ref, useId } from 'vue'

import type { RuleProblem } from '@/api/types'
import { errorMessage } from '@/locale/messages'
import { insertPlaceholder } from '@/content/fields'

const props = defineProps<{
  modelValue: string
  label: string
  textarea?: boolean
  /** A textarea that grows with its text between these row counts, instead of a fixed height. */
  autosize?: { minRows: number; maxRows: number }
  problems?: RuleProblem[]
  readonly?: boolean
  /** Claude has not written this field yet: the empty frame shows a soft shimmer. */
  shimmer?: boolean
}>()
const emit = defineEmits<{ 'update:modelValue': [value: string]; focus: [] }>()

const inputId = useId()
const input = ref<{ ref?: HTMLInputElement | HTMLTextAreaElement } | null>(null)

/** Puts a placeholder at the cursor (or replaces the selection) and keeps the focus in the field. */
function insert(variable: string) {
  const value = props.modelValue
  const element = input.value?.ref
  const start = element?.selectionStart ?? value.length
  const end = element?.selectionEnd ?? value.length
  const result = insertPlaceholder(value, start, end, variable)

  emit('update:modelValue', result.text)
  void nextTick(() => {
    element?.focus()
    element?.setSelectionRange(result.cursor, result.cursor)
  })
}

defineExpose({ insert })
</script>

<template>
  <div class="field" :class="{ 'field--shimmer': shimmer }">
    <div class="field__head">
      <label class="field__label" :for="inputId">{{ label }}</label>
      <!-- Next to the label, not inside it: a button inside a label would take the label's clicks. -->
      <slot name="actions" />
    </div>
    <ElInput
      :id="inputId"
      ref="input"
      :model-value="modelValue"
      :type="textarea ? 'textarea' : 'text'"
      :rows="4"
      :autosize="textarea ? autosize : undefined"
      :aria-label="label"
      :readonly="readonly"
      @update:model-value="(value: string) => emit('update:modelValue', value)"
      @focus="emit('focus')"
    />
    <ul v-if="problems?.length" class="problems">
      <li v-for="(problem, index) in problems" :key="index">
        {{ errorMessage(problem.code, problem.params) }}
      </li>
    </ul>
  </div>
</template>

<style scoped>
.field--shimmer :deep(.el-input__wrapper),
.field--shimmer :deep(.el-textarea__inner) {
  background-image: linear-gradient(
    90deg,
    transparent 0%,
    var(--el-fill-color-light) 50%,
    transparent 100%
  );
  background-size: 200% 100%;
  animation: field-shimmer 1.4s ease-in-out infinite;
}

@keyframes field-shimmer {
  from {
    background-position: 200% 0;
  }

  to {
    background-position: -200% 0;
  }
}

@media (prefers-reduced-motion: reduce) {
  .field--shimmer :deep(.el-input__wrapper),
  .field--shimmer :deep(.el-textarea__inner) {
    background-image: none;
    animation: none;
  }
}

.field__head {
  display: flex;
  gap: 8px;
  align-items: center;
  justify-content: space-between;
  min-height: 20px;
}

.problems {
  padding: 0;
  margin: 0;
  font-size: 13px;
  color: var(--el-color-danger);
  list-style: none;
}
</style>
