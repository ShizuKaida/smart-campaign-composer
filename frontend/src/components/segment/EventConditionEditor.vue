<script setup lang="ts">
import { computed } from 'vue'

import type { Aggregate, Catalog, EventCondition, EventName, NumberOperator } from '@/api/types'
import { tr } from '@/locale/tr'
import { withCategories, withEvent } from '@/segment/tree'

import CategoryFilter from './CategoryFilter.vue'

const props = defineProps<{ condition: EventCondition; catalog: Catalog }>()
const emit = defineEmits<{ 'update:condition': [condition: EventCondition] }>()

const aggregates = computed(() => props.catalog.events[props.condition.event]?.aggregates ?? [])
const isAmount = computed(() => props.condition.aggregate === 'total_amount')

function update(changes: Partial<EventCondition>) {
  emit('update:condition', { ...props.condition, ...changes })
}
</script>

<template>
  <div class="field-row">
    <label class="field">
      <span class="field__label">{{ tr.editor.event }}</span>
      <ElSelect
        :model-value="condition.event"
        :aria-label="tr.editor.event"
        class="field__control"
        @update:model-value="
          (event: EventName) => emit('update:condition', withEvent(condition, event, catalog))
        "
      >
        <ElOption
          v-for="event in Object.keys(catalog.events) as EventName[]"
          :key="event"
          :value="event"
          :label="tr.catalog.events[event]"
        />
      </ElSelect>
    </label>

    <label class="field">
      <span class="field__label">{{ tr.editor.withinDays }}</span>
      <ElInputNumber
        :model-value="condition.within_days"
        :min="catalog.limits.min_window_days"
        :max="catalog.limits.max_window_days"
        :aria-label="tr.editor.withinDays"
        class="field__control"
        @update:model-value="
          (value: number | undefined) =>
            update({ within_days: value ?? catalog.limits.min_window_days })
        "
      />
    </label>

    <CategoryFilter
      :categories="condition.filters?.categories"
      :catalog="catalog"
      @update:categories="
        (categories) => emit('update:condition', withCategories(condition, categories))
      "
    />

    <label class="field">
      <span class="field__label">{{ tr.editor.aggregate }}</span>
      <ElSelect
        :model-value="condition.aggregate"
        :aria-label="tr.editor.aggregate"
        class="field__control"
        @update:model-value="(aggregate: Aggregate) => update({ aggregate })"
      >
        <ElOption
          v-for="aggregate in aggregates"
          :key="aggregate"
          :value="aggregate"
          :label="tr.catalog.aggregates[aggregate]"
        />
      </ElSelect>
    </label>

    <label class="field">
      <span class="field__label">{{ tr.editor.operator }}</span>
      <ElSelect
        :model-value="condition.op"
        :aria-label="tr.editor.operator"
        class="field__control"
        @update:model-value="(op: NumberOperator) => update({ op })"
      >
        <ElOption
          v-for="op in catalog.aggregate_operators"
          :key="op"
          :value="op"
          :label="tr.catalog.operators[op]"
        />
      </ElSelect>
    </label>

    <label class="field">
      <span class="field__label">{{ tr.editor.value }}</span>
      <ElInputNumber
        :model-value="condition.value"
        :min="0"
        :precision="isAmount ? 2 : 0"
        :aria-label="tr.editor.value"
        class="field__control"
        @update:model-value="(value: number | undefined) => update({ value: value ?? 0 })"
      />
    </label>
  </div>
</template>
