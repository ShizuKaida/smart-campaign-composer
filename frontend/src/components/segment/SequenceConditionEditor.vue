<script setup lang="ts">
import type { Catalog, EventName, SequenceCondition } from '@/api/types'
import { tr } from '@/locale/tr'
import { withCategories } from '@/segment/tree'

import CategoryFilter from './CategoryFilter.vue'

const props = defineProps<{ condition: SequenceCondition; catalog: Catalog }>()
const emit = defineEmits<{ 'update:condition': [condition: SequenceCondition] }>()

function updateFirst(changes: Partial<SequenceCondition['first']>) {
  emit('update:condition', { ...props.condition, first: { ...props.condition.first, ...changes } })
}

function updateFollowUp(changes: Partial<SequenceCondition['not_followed_by']>) {
  emit('update:condition', {
    ...props.condition,
    not_followed_by: { ...props.condition.not_followed_by, ...changes },
  })
}

/** A cleared number removes the optional `within_days` of the follow-up. */
function setFollowUpDays(days: number | null | undefined) {
  if (days === null || days === undefined) {
    const followUp = { ...props.condition.not_followed_by }
    delete followUp.within_days
    emit('update:condition', { ...props.condition, not_followed_by: followUp })
  } else {
    updateFollowUp({ within_days: days })
  }
}
</script>

<template>
  <div class="field-row">
    <label class="field">
      <span class="field__label">{{ tr.editor.first }}</span>
      <ElSelect
        :model-value="condition.first.event"
        :aria-label="tr.editor.first"
        class="field__control"
        @update:model-value="(event: EventName) => updateFirst({ event })"
      >
        <ElOption
          v-for="event in catalog.sequence_events.first"
          :key="event"
          :value="event"
          :label="tr.catalog.events[event]"
        />
      </ElSelect>
    </label>

    <label class="field">
      <span class="field__label">{{ tr.editor.withinDays }}</span>
      <ElInputNumber
        :model-value="condition.first.within_days"
        :min="catalog.limits.min_window_days"
        :max="catalog.limits.max_window_days"
        :aria-label="tr.editor.withinDays"
        class="field__control"
        @update:model-value="
          (value: number | undefined) =>
            updateFirst({ within_days: value ?? catalog.limits.min_window_days })
        "
      />
    </label>

    <CategoryFilter
      :categories="condition.first.filters?.categories"
      :catalog="catalog"
      @update:categories="
        (categories) =>
          emit('update:condition', {
            ...condition,
            first: withCategories(condition.first, categories),
          })
      "
    />

    <label class="field">
      <span class="field__label">{{ tr.editor.notFollowedBy }}</span>
      <ElSelect
        :model-value="condition.not_followed_by.event"
        :aria-label="tr.editor.notFollowedBy"
        class="field__control"
        @update:model-value="(event: EventName) => updateFollowUp({ event })"
      >
        <ElOption
          v-for="event in catalog.sequence_events.not_followed_by"
          :key="event"
          :value="event"
          :label="tr.catalog.events[event]"
        />
      </ElSelect>
    </label>

    <label class="field">
      <span class="field__label">{{ tr.editor.followUpDays }}</span>
      <ElInputNumber
        :model-value="condition.not_followed_by.within_days"
        :min="catalog.limits.min_window_days"
        :max="catalog.limits.max_window_days"
        :value-on-clear="null"
        :aria-label="tr.editor.followUpDays"
        class="field__control"
        @update:model-value="setFollowUpDays"
      />
    </label>

    <ElCheckbox
      :model-value="condition.not_followed_by.same_product"
      @update:model-value="(value: unknown) => updateFollowUp({ same_product: value === true })"
    >
      {{ tr.editor.sameProduct }}
    </ElCheckbox>
  </div>
</template>
