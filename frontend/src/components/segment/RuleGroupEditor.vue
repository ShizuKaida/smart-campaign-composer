<script setup lang="ts">
import { computed } from 'vue'

import type {
  Catalog,
  Condition,
  GroupMatch,
  RuleNode,
  RuleProblem,
  SegmentRule,
} from '@/api/types'
import { formatText } from '@/locale/messages'
import { tr } from '@/locale/tr'
import {
  appendChild,
  canAddCondition,
  canAddGroup,
  newCondition,
  newGroup,
  nodeAt,
  pathKey,
  removeNode,
  replaceNode,
  type NodePath,
} from '@/segment/tree'

import AttributeConditionEditor from './AttributeConditionEditor.vue'
import EventConditionEditor from './EventConditionEditor.vue'
import RuleProblems from './RuleProblems.vue'
import SequenceConditionEditor from './SequenceConditionEditor.vue'

const props = defineProps<{
  rule: SegmentRule
  path: NodePath
  catalog: Catalog
  problems: Map<string, RuleProblem[]>
}>()
const emit = defineEmits<{ 'update:rule': [rule: SegmentRule] }>()

const group = computed(() => {
  const node = nodeAt(props.rule, props.path)
  return node.type === 'group' ? node : null
})
const isRoot = computed(() => props.path.length === 0)
const conditionAllowed = computed(() => canAddCondition(props.rule, props.catalog))
const groupAllowed = computed(() => canAddGroup(props.path, props.catalog))
const conditionTypes = Object.keys(tr.editor.conditionTypes) as Array<Condition['type']>

function childPath(index: number): NodePath {
  return [...props.path, index]
}

function replaceChild(index: number, node: RuleNode) {
  emit('update:rule', replaceNode(props.rule, childPath(index), node))
}

function problemsAt(path: NodePath): RuleProblem[] | undefined {
  return props.problems.get(pathKey(path))
}
</script>

<template>
  <div v-if="group" class="group" :class="{ 'group--nested': !isRoot }">
    <div class="group__head">
      <label class="field group__match">
        <span class="field__label">{{ tr.editor.match }}</span>
        <ElSelect
          :model-value="group.match"
          :aria-label="tr.editor.match"
          class="field__control"
          @update:model-value="
            (match: GroupMatch) =>
              emit('update:rule', replaceNode(rule, path, { ...group!, match }))
          "
        >
          <ElOption
            v-for="match in catalog.group_matches"
            :key="match"
            :value="match"
            :label="tr.catalog.matches[match]"
          />
        </ElSelect>
      </label>

      <div class="group__actions">
        <ElTooltip
          :content="formatText(tr.editor.conditionLimit, { max: catalog.limits.max_conditions })"
          :disabled="conditionAllowed"
        >
          <span>
            <ElDropdown
              :disabled="!conditionAllowed"
              @command="
                (type: Condition['type']) =>
                  emit('update:rule', appendChild(rule, path, newCondition(type)))
              "
            >
              <ElButton :disabled="!conditionAllowed">{{ tr.editor.addCondition }}</ElButton>
              <template #dropdown>
                <ElDropdownMenu>
                  <ElDropdownItem v-for="type in conditionTypes" :key="type" :command="type">
                    {{ tr.editor.conditionTypes[type] }}
                  </ElDropdownItem>
                </ElDropdownMenu>
              </template>
            </ElDropdown>
          </span>
        </ElTooltip>

        <ElTooltip
          :content="formatText(tr.editor.depthLimit, { max: catalog.limits.max_depth })"
          :disabled="groupAllowed"
        >
          <span>
            <ElButton
              :disabled="!groupAllowed"
              @click="emit('update:rule', appendChild(rule, path, newGroup()))"
            >
              {{ tr.editor.addGroup }}
            </ElButton>
          </span>
        </ElTooltip>

        <ElButton
          v-if="!isRoot"
          type="danger"
          plain
          @click="emit('update:rule', removeNode(rule, path))"
        >
          {{ tr.editor.remove }}
        </ElButton>
      </div>
    </div>

    <RuleProblems v-if="!isRoot" :problems="problemsAt(path)" />

    <div class="group__children">
      <template v-for="(child, index) in group.children" :key="index">
        <RuleGroupEditor
          v-if="child.type === 'group'"
          :rule="rule"
          :path="childPath(index)"
          :catalog="catalog"
          :problems="problems"
          @update:rule="(next: SegmentRule) => emit('update:rule', next)"
        />
        <div v-else class="node">
          <div class="node__bar">
            <ElButton
              type="danger"
              plain
              class="node__remove"
              @click="emit('update:rule', removeNode(rule, childPath(index)))"
            >
              {{ tr.editor.remove }}
            </ElButton>
          </div>
          <div class="node__body">
            <AttributeConditionEditor
              v-if="child.type === 'attribute'"
              :condition="child"
              :catalog="catalog"
              @update:condition="(next) => replaceChild(index, next)"
            />
            <EventConditionEditor
              v-else-if="child.type === 'event'"
              :condition="child"
              :catalog="catalog"
              @update:condition="(next) => replaceChild(index, next)"
            />
            <SequenceConditionEditor
              v-else
              :condition="child"
              :catalog="catalog"
              @update:condition="(next) => replaceChild(index, next)"
            />
            <RuleProblems :problems="problemsAt(childPath(index))" />
          </div>
        </div>
      </template>
    </div>
  </div>
</template>

<style scoped>
.group--nested {
  padding: 12px;
  background: var(--el-fill-color-lighter);
  border: 1px dashed var(--el-border-color);
  border-radius: var(--el-border-radius-base);
}

.group__head {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  align-items: flex-end;
  justify-content: space-between;
  margin-bottom: 12px;
}

.group__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.group__children {
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.node {
  padding: 12px;
  background: var(--el-bg-color);
  border: 1px solid var(--el-border-color-light);
  border-left: 3px solid var(--el-color-primary);
  border-radius: var(--el-border-radius-base);
}

.node__bar {
  display: flex;
  justify-content: flex-end;
  margin-bottom: 8px;
}

.node__body {
  min-width: 0;
}

@media (max-width: 767px) {
  .group--nested,
  .node {
    padding: 8px;
  }

  .group__head {
    flex-direction: column;
    align-items: stretch;
  }

  .group__actions {
    flex-wrap: nowrap;
  }

  .group__actions > * {
    flex: 1;
  }

  .group__actions :deep(.el-dropdown),
  .group__actions .el-button {
    width: 100%;
  }
}
</style>
