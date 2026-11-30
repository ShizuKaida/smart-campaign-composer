<script setup lang="ts">
import { tr } from '@/locale/tr'

defineProps<{ variables: string[] }>()
const emit = defineEmits<{ insert: [variable: string] }>()
</script>

<template>
  <div class="chips">
    <span class="chips__label">{{ tr.contentStep.insertPlaceholder }}</span>
    <!-- mousedown.prevent keeps the focus (and the cursor) in the field being edited. -->
    <button
      v-for="variable in variables"
      :key="variable"
      type="button"
      class="chips__chip"
      @mousedown.prevent
      @click="emit('insert', variable)"
    >
      {{ tr.placeholders[variable] ?? variable }}
    </button>
  </div>
</template>

<style scoped>
.chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  align-items: center;
}

.chips__label {
  font-size: 12px;
  color: var(--el-text-color-secondary);
}

.chips__chip {
  min-height: 32px;
  padding: 0 12px;
  font: inherit;
  font-size: 13px;
  color: var(--el-color-primary);
  cursor: pointer;
  background: var(--el-color-primary-light-9);
  border: 1px solid var(--el-color-primary-light-5);
  border-radius: 16px;
}

@media (max-width: 767px) {
  .chips__chip {
    min-height: 40px;
  }
}
</style>
