<script setup lang="ts">
import { nextTick, ref } from 'vue'

import type { RuleProblem } from '@/api/types'
import { errorMessage } from '@/locale/messages'
import { insertPlaceholder } from '@/content/fields'

const props = defineProps<{
  modelValue: string
  label: string
  textarea?: boolean
  problems?: RuleProblem[]
  readonly?: boolean
}>()
const emit = defineEmits<{ 'update:modelValue': [value: string]; focus: [] }>()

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
  <label class="field">
    <span class="field__label">{{ label }}</span>
    <ElInput
      ref="input"
      :model-value="modelValue"
      :type="textarea ? 'textarea' : 'text'"
      :rows="4"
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
  </label>
</template>

<style scoped>
.problems {
  padding: 0;
  margin: 0;
  font-size: 13px;
  color: var(--el-color-danger);
  list-style: none;
}
</style>
