<script setup lang="ts">
import type { GroupNode } from '@/api/types'
import { describeCondition, describeGroup } from '@/segment/describe'

defineProps<{ group: GroupNode }>()
</script>

<template>
  <div class="rule-group">
    <div class="rule-group__header">{{ describeGroup(group.match) }}</div>
    <div class="rule-group__children">
      <template v-for="(child, index) in group.children" :key="index">
        <RuleView v-if="child.type === 'group'" :group="child" class="rule-group--nested" />
        <div v-else class="rule-card">{{ describeCondition(child) }}</div>
      </template>
    </div>
  </div>
</template>

<style scoped>
.rule-group__header {
  margin-bottom: 8px;
  font-weight: 600;
  color: var(--el-text-color-regular);
}

.rule-group__children {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.rule-group--nested {
  padding: 12px;
  margin-left: 16px;
  background: var(--el-fill-color-lighter);
  border: 1px dashed var(--el-border-color);
  border-radius: var(--el-border-radius-base);
}

@media (max-width: 767px) {
  .rule-group--nested {
    padding: 8px;
    margin-left: 8px;
  }
}

.rule-card {
  padding: 10px 14px;
  background: var(--el-bg-color);
  border: 1px solid var(--el-border-color-light);
  border-left: 3px solid var(--el-color-primary);
  border-radius: var(--el-border-radius-base);
}
</style>
