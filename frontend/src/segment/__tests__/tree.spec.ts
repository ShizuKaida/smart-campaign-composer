import { describe, expect, it } from 'vitest'

import type { AttributeCondition, Catalog, SegmentRule, SequenceCondition } from '@/api/types'
import {
  appendChild,
  canAddCondition,
  canAddGroup,
  countConditions,
  emptyRule,
  newCondition,
  newGroup,
  nodeAt,
  nodePathOf,
  problemsByNode,
  removeNode,
  replaceNode,
  withAttributeField,
  withAttributeOperator,
  withCategories,
  withEvent,
} from '../tree'

const catalog = {
  limits: { max_depth: 3, max_conditions: 3, min_window_days: 1, max_window_days: 365 },
  attributes: {
    city: { type: 'enum', operators: ['in', 'not_in'], values: ['Ankara', 'İstanbul'] },
    age: {
      type: 'number',
      operators: ['eq', 'gt', 'gte', 'lt', 'lte', 'between'],
      min: 0,
      max: 120,
    },
  },
  events: {
    product_view: { aggregates: ['count'], filters: ['categories', 'product_ids'] },
    cart_add: { aggregates: ['count'], filters: ['categories', 'product_ids'] },
    purchase: { aggregates: ['count', 'total_amount'], filters: ['categories', 'product_ids'] },
  },
} as unknown as Catalog

const city: AttributeCondition = { type: 'attribute', field: 'city', op: 'in', value: ['İstanbul'] }

function rule(): SegmentRule {
  return {
    type: 'group',
    match: 'all',
    children: [city, { type: 'group', match: 'any', children: [newCondition('event')] }],
  }
}

describe('tree operations', () => {
  it('reads and replaces nodes by path without changing the original', () => {
    const original = rule()
    const changed = replaceNode(original, [1, 0], city)

    expect(nodeAt(changed, [1, 0])).toEqual(city)
    expect(nodeAt(original, [1, 0]).type).toBe('event')
  })

  it('appends and removes children', () => {
    const appended = appendChild(rule(), [1], newCondition('sequence'))
    expect(countConditions(appended)).toBe(3)

    const removed = removeNode(appended, [0])
    expect(removed.children).toHaveLength(1)
    expect(removeNode(removed, [])).toEqual(removed)
  })

  it('limits group depth and condition count from the catalog', () => {
    expect(canAddGroup([], catalog)).toBe(true)
    expect(canAddGroup([1], catalog)).toBe(true)
    expect(canAddGroup([1, 0], catalog)).toBe(false)

    expect(canAddCondition(rule(), catalog)).toBe(true)
    expect(canAddCondition(appendChild(rule(), [], city), catalog)).toBe(false)
  })

  it('creates nodes that are valid on their own', () => {
    expect(newGroup().children).toHaveLength(1)
    expect(emptyRule().children).toHaveLength(1)
  })

  it('resets operator and value when the attribute field changes', () => {
    expect(withAttributeField(city, 'age', catalog)).toEqual({
      type: 'attribute',
      field: 'age',
      op: 'eq',
      value: 0,
    })
    expect(
      withAttributeField(
        { type: 'attribute', field: 'age', op: 'gte', value: 30 },
        'city',
        catalog,
      ),
    ).toEqual({
      type: 'attribute',
      field: 'city',
      op: 'in',
      value: [],
    })
  })

  it('converts the value when switching to or from between', () => {
    const age: AttributeCondition = { type: 'attribute', field: 'age', op: 'gte', value: 30 }

    expect(withAttributeOperator(age, 'between').value).toEqual([30, 30])
    expect(withAttributeOperator({ ...age, op: 'between', value: [25, 40] }, 'lte').value).toBe(25)
    expect(withAttributeOperator(age, 'lt').value).toBe(30)
  })

  it('drops an aggregate the new event does not allow', () => {
    const spent = {
      type: 'event',
      event: 'purchase',
      within_days: 30,
      aggregate: 'total_amount',
      op: 'gt',
      value: 100,
    } as const

    expect(withEvent(spent, 'cart_add', catalog).aggregate).toBe('count')
    expect(withEvent({ ...spent, aggregate: 'count' }, 'purchase', catalog).aggregate).toBe('count')
  })

  it('removes empty category filters instead of keeping them empty', () => {
    const step: SequenceCondition['first'] = { event: 'cart_add', within_days: 30 }

    expect(withCategories(step, ['beauty'])).toEqual({
      ...step,
      filters: { categories: ['beauty'] },
    })
    expect(withCategories({ ...step, filters: { categories: ['beauty'] } }, [])).toEqual(step)
    expect(
      withCategories({ ...step, filters: { categories: ['beauty'], product_ids: [7] } }, []),
    ).toEqual({
      ...step,
      filters: { product_ids: [7] },
    })
  })
})

describe('problem paths', () => {
  it('finds the node a backend error path points at', () => {
    expect(nodePathOf('')).toEqual([])
    expect(nodePathOf('children')).toEqual([])
    expect(nodePathOf('children[1].children[0].value[0]')).toEqual([1, 0])
    expect(nodePathOf('children[0].first.event')).toEqual([0])
    expect(nodePathOf('rule.children[2].field')).toEqual([2])
  })

  it('groups problems by node', () => {
    const grouped = problemsByNode([
      { path: 'children[0].op', code: 'operator_not_allowed', params: {} },
      { path: 'children[0].value', code: 'invalid_value', params: {} },
      { path: '', code: 'too_many_conditions', params: {} },
    ])

    expect(grouped.get('0')?.map((problem) => problem.code)).toEqual([
      'operator_not_allowed',
      'invalid_value',
    ])
    expect(grouped.get('')?.map((problem) => problem.code)).toEqual(['too_many_conditions'])
  })
})
