<script setup lang="ts">
import type { Catalog } from '@/api/types'
import { tr } from '@/locale/tr'

defineProps<{ categories: string[] | undefined; catalog: Catalog }>()
const emit = defineEmits<{ 'update:categories': [categories: string[]] }>()
</script>

<template>
  <label class="field field--medium">
    <span class="field__label">{{ tr.editor.categories }}</span>
    <ElSelect
      :model-value="categories ?? []"
      multiple
      collapse-tags
      collapse-tags-tooltip
      :placeholder="tr.editor.anyCategory"
      :aria-label="tr.editor.categories"
      class="field__control"
      @update:model-value="(next: string[]) => emit('update:categories', next)"
    >
      <ElOption
        v-for="category in catalog.categories"
        :key="category"
        :value="category"
        :label="tr.catalog.categories[category] ?? category"
      />
    </ElSelect>
  </label>
</template>
