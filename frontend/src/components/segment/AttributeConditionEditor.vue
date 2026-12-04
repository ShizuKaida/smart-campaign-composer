<script setup lang="ts">
import { computed } from 'vue'

import type { AttributeCondition, AttributeOperator, Catalog } from '@/api/types'
import { tr } from '@/locale/tr'
import { withAttributeField, withAttributeOperator } from '@/segment/tree'

const props = defineProps<{ condition: AttributeCondition; catalog: Catalog }>()
const emit = defineEmits<{ 'update:condition': [condition: AttributeCondition] }>()

const definition = computed(() => props.catalog.attributes[props.condition.field])
const isEnum = computed(() => definition.value?.type === 'enum')
const isBetween = computed(() => props.condition.op === 'between')
const enumLabel = computed(() =>
  props.condition.field === 'city' ? tr.editor.cities : tr.editor.values,
)

const numbers = computed(() => (Array.isArray(props.condition.value) ? props.condition.value : []))
const single = computed(() =>
  typeof props.condition.value === 'number' ? props.condition.value : undefined,
)

function setValue(value: AttributeCondition['value']) {
  emit('update:condition', { ...props.condition, value })
}

function setBound(index: 0 | 1, value: number | null | undefined) {
  const pair = [numbers.value[0] ?? 0, numbers.value[1] ?? 0] as number[]
  pair[index] = value ?? definition.value?.min ?? 0
  setValue(pair)
}
</script>

<template>
  <div class="field-row">
    <label class="field">
      <span class="field__label">{{ tr.editor.field }}</span>
      <ElSelect
        :model-value="condition.field"
        :aria-label="tr.editor.field"
        class="field__control"
        @update:model-value="
          (field: string) => emit('update:condition', withAttributeField(condition, field, catalog))
        "
      >
        <ElOption
          v-for="field in Object.keys(catalog.attributes)"
          :key="field"
          :value="field"
          :label="tr.catalog.attributes[field] ?? field"
        />
      </ElSelect>
    </label>

    <label class="field">
      <span class="field__label">{{ tr.editor.operator }}</span>
      <ElSelect
        :model-value="condition.op"
        :aria-label="tr.editor.operator"
        class="field__control"
        @update:model-value="
          (op: AttributeOperator) => emit('update:condition', withAttributeOperator(condition, op))
        "
      >
        <ElOption
          v-for="op in definition?.operators ?? []"
          :key="op"
          :value="op"
          :label="tr.catalog.operators[op]"
        />
      </ElSelect>
    </label>

    <label v-if="isEnum" class="field field--wide">
      <span class="field__label">{{ enumLabel }}</span>
      <ElSelect
        :model-value="Array.isArray(condition.value) ? condition.value : []"
        multiple
        filterable
        :aria-label="enumLabel"
        class="field__control"
        @update:model-value="(values: string[]) => setValue(values)"
      >
        <ElOption
          v-for="value in definition?.values ?? []"
          :key="value"
          :value="value"
          :label="tr.catalog.attributeValues[condition.field]?.[value] ?? value"
        />
      </ElSelect>
    </label>

    <template v-else-if="isBetween">
      <label class="field">
        <span class="field__label">{{ tr.editor.min }}</span>
        <ElInputNumber
          :model-value="numbers[0]"
          :min="definition?.min"
          :max="definition?.max"
          :aria-label="tr.editor.min"
          class="field__control"
          @update:model-value="(value: number | undefined) => setBound(0, value)"
        />
      </label>
      <label class="field">
        <span class="field__label">{{ tr.editor.max }}</span>
        <ElInputNumber
          :model-value="numbers[1]"
          :min="definition?.min"
          :max="definition?.max"
          :aria-label="tr.editor.max"
          class="field__control"
          @update:model-value="(value: number | undefined) => setBound(1, value)"
        />
      </label>
    </template>

    <label v-else class="field">
      <span class="field__label">{{ tr.editor.value }}</span>
      <ElInputNumber
        :model-value="single"
        :min="definition?.min"
        :max="definition?.max"
        :aria-label="tr.editor.value"
        class="field__control"
        @update:model-value="(value: number | undefined) => setValue(value ?? definition?.min ?? 0)"
      />
    </label>
  </div>
</template>
