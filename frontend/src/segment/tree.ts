// Pure, immutable operations on a segment rule tree for the rule editor (D-05, D-29, D-67). Components keep no rule
// logic of their own: they call these and send the result to the backend, which stays the authority on validity.

import type {
  AttributeCondition,
  AttributeOperator,
  Catalog,
  Condition,
  EventCondition,
  EventName,
  GroupNode,
  ProductFilters,
  RuleNode,
  RuleProblem,
  SegmentRule,
} from '@/api/types'

/** Indices of children from the root group: [] is the root, [1, 0] is the first child of the root's second child. */
export type NodePath = number[]

export function pathKey(path: NodePath): string {
  return path.join('.')
}

export function nodeAt(rule: SegmentRule, path: NodePath): RuleNode {
  return path.reduce<RuleNode>((node, index) => asGroup(node).children[index]!, rule)
}

export function replaceNode(rule: SegmentRule, path: NodePath, node: RuleNode): SegmentRule {
  if (path.length === 0) {
    return clone(asGroup(node))
  }

  const copy = clone(rule)
  const parent = asGroup(nodeAt(copy, path.slice(0, -1)))
  parent.children[path[path.length - 1]!] = clone(node)

  return copy
}

export function appendChild(rule: SegmentRule, groupPath: NodePath, node: RuleNode): SegmentRule {
  const copy = clone(rule)
  asGroup(nodeAt(copy, groupPath)).children.push(clone(node))

  return copy
}

/** Removes a node. The root itself cannot be removed. */
export function removeNode(rule: SegmentRule, path: NodePath): SegmentRule {
  if (path.length === 0) {
    return clone(rule)
  }

  const copy = clone(rule)
  asGroup(nodeAt(copy, path.slice(0, -1))).children.splice(path[path.length - 1]!, 1)

  return copy
}

/** The level of the group at this path: the root is level 1. */
export function groupLevel(groupPath: NodePath): number {
  return groupPath.length + 1
}

export function canAddGroup(groupPath: NodePath, catalog: Catalog): boolean {
  return groupLevel(groupPath) < catalog.limits.max_depth
}

export function countConditions(node: RuleNode): number {
  return node.type === 'group'
    ? node.children.reduce((sum, child) => sum + countConditions(child), 0)
    : 1
}

export function canAddCondition(rule: SegmentRule, catalog: Catalog): boolean {
  return countConditions(rule) < catalog.limits.max_conditions
}

/** A new condition with values that are valid on their own, so adding one never breaks the live count. */
export function newCondition(type: Condition['type']): Condition {
  switch (type) {
    case 'attribute':
      return { type: 'attribute', field: 'age', op: 'gte', value: 18 }
    case 'event':
      return {
        type: 'event',
        event: 'cart_add',
        within_days: 30,
        aggregate: 'count',
        op: 'gte',
        value: 1,
      }
    case 'sequence':
      return {
        type: 'sequence',
        first: { event: 'cart_add', within_days: 30 },
        not_followed_by: { event: 'purchase', same_product: true },
      }
  }
}

/** A new nested group; it starts with one condition because an empty group is invalid. */
export function newGroup(): GroupNode {
  return { type: 'group', match: 'all', children: [newCondition('event')] }
}

/** A rule to start from when the marketer builds one by hand. */
export function emptyRule(): SegmentRule {
  return { type: 'group', match: 'all', children: [newCondition('event')] }
}

/** Changing an attribute's field resets the operator and value to ones that fit the new field. */
export function withAttributeField(
  condition: AttributeCondition,
  field: string,
  catalog: Catalog,
): AttributeCondition {
  const definition = catalog.attributes[field]

  if (definition === undefined) {
    return { ...condition, field }
  }

  const op = definition.operators[0]!
  const value =
    definition.type === 'enum'
      ? []
      : op === 'between'
        ? [definition.min ?? 0, definition.max ?? 0]
        : (definition.min ?? 0)

  return { type: 'attribute', field, op, value }
}

/** Switching to or from `between` converts between a single number and a [min, max] pair. */
export function withAttributeOperator(
  condition: AttributeCondition,
  op: AttributeOperator,
): AttributeCondition {
  const value = condition.value

  if (op === 'between' && !Array.isArray(value)) {
    return { ...condition, op, value: [value, value] }
  }

  if (op !== 'between' && op !== 'in' && op !== 'not_in' && Array.isArray(value)) {
    return { ...condition, op, value: typeof value[0] === 'number' ? value[0] : 0 }
  }

  return { ...condition, op }
}

/** Changing the event keeps the aggregate only if the new event allows it (D-68). */
export function withEvent(
  condition: EventCondition,
  event: EventName,
  catalog: Catalog,
): EventCondition {
  const allowed = catalog.events[event]?.aggregates ?? ['count']

  return {
    ...condition,
    event,
    aggregate: allowed.includes(condition.aggregate) ? condition.aggregate : 'count',
  }
}

/**
 * Sets the category filter of an event condition or a sequence step. An empty `categories` list or an empty
 * `filters` object is invalid (D-68), so they are removed instead of being kept empty.
 */
export function withCategories<T extends { filters?: ProductFilters }>(
  target: T,
  categories: string[],
): T {
  const { filters, ...rest } = target
  const next: ProductFilters = { ...filters }

  if (categories.length > 0) {
    next.categories = categories
  } else {
    delete next.categories
  }

  return (Object.keys(next).length > 0 ? { ...rest, filters: next } : rest) as T
}

/**
 * Groups rule problems by the node they belong to, keyed by pathKey(). The backend reports paths such as
 * `children[1].children[0].value` (D-70), or `rule.children[0].field` for generation errors.
 */
export function problemsByNode(problems: RuleProblem[]): Map<string, RuleProblem[]> {
  const byNode = new Map<string, RuleProblem[]>()

  for (const problem of problems) {
    const key = pathKey(nodePathOf(problem.path))
    byNode.set(key, [...(byNode.get(key) ?? []), problem])
  }

  return byNode
}

export function nodePathOf(problemPath: string): NodePath {
  let rest = problemPath.replace(/^rule\.?/, '')
  const path: NodePath = []

  for (
    let match = rest.match(/^children\[(\d+)\]\.?/);
    match !== null;
    match = rest.match(/^children\[(\d+)\]\.?/)
  ) {
    path.push(Number(match[1]))
    rest = rest.slice(match[0].length)
  }

  return path
}

function asGroup(node: RuleNode): GroupNode {
  if (node.type !== 'group') {
    throw new Error('Expected a group node')
  }

  return node
}

/** Rules are plain JSON; this also strips Vue's reactive proxies, which structuredClone cannot copy. */
function clone<T>(value: T): T {
  return JSON.parse(JSON.stringify(value)) as T
}
