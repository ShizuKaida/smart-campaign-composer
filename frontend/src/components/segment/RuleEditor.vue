<script setup lang="ts">
import type { Catalog, RuleProblem, SegmentRule } from '@/api/types'

import RuleGroupEditor from './RuleGroupEditor.vue'
import RuleProblems from './RuleProblems.vue'

defineProps<{
  rule: SegmentRule
  catalog: Catalog
  /** Problems by node, keyed by pathKey(); the root's key is ''. */
  problems: Map<string, RuleProblem[]>
}>()
const emit = defineEmits<{ 'update:rule': [rule: SegmentRule] }>()
</script>

<template>
  <div class="rule-editor">
    <RuleProblems :problems="problems.get('')" class="rule-editor__root-problems" />
    <RuleGroupEditor
      :rule="rule"
      :path="[]"
      :catalog="catalog"
      :problems="problems"
      @update:rule="(next: SegmentRule) => emit('update:rule', next)"
    />
  </div>
</template>

<style scoped>
.rule-editor__root-problems {
  margin-bottom: 8px;
}
</style>
