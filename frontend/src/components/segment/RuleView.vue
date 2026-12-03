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
  background: var(--app-soft-fill);
  border: 1px solid var(--el-border-color-lighter);
  border-radius: 12px;
}

@media (max-width: 767px) {
  .rule-group--nested {
    padding: 8px;
    margin-left: 8px;
  }
}

/* A condition is a soft row with an orange marker, not a framed box (D-89). */
.rule-card {
  display: flex;
  gap: 10px;
  align-items: baseline;
  padding: 10px 14px;
  background: var(--app-soft-fill);
  border-radius: var(--app-radius-row);
}

.rule-card::before {
  flex: none;
  width: 8px;
  height: 8px;
  content: '';
  background: var(--el-color-primary);
  border-radius: 50%;
  transform: translateY(-1px);
}

/* Inside a nested group the rows sit on white, so they stay apart from the group fill. */
.rule-group--nested .rule-card {
  background: var(--el-bg-color);
}
</style>
