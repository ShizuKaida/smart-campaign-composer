import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import ElementPlus, { ElDropdown, ElSelect } from 'element-plus'

import type { GroupNode, RuleProblem, SegmentRule } from '@/api/types'
import { problemsByNode } from '@/segment/tree'

import RuleEditor from '../RuleEditor.vue'
import { catalog, simpleRule } from './fixtures'

function mountEditor(rule: SegmentRule, problems = new Map<string, RuleProblem[]>()) {
  return mount(RuleEditor, {
    props: { rule, catalog, problems },
    global: { plugins: [ElementPlus] },
  })
}

describe('RuleEditor', () => {
  it('resets the operator when another field is chosen', () => {
    const wrapper = mountEditor(simpleRule)
    // Selects in order: group match, then the first condition's field.
    const fieldSelect = wrapper.findAllComponents(ElSelect)[1]!

    fieldSelect.vm.$emit('update:modelValue', 'city')

    const emitted = wrapper.emitted('update:rule')![0]![0] as GroupNode
    expect(emitted.children[0]).toEqual({ type: 'attribute', field: 'city', op: 'in', value: [] })
  })

  it('adds a condition from the dropdown', () => {
    const wrapper = mountEditor(simpleRule)

    wrapper.findComponent(ElDropdown).vm.$emit('command', 'attribute')

    const emitted = wrapper.emitted('update:rule')![0]![0] as GroupNode
    expect(emitted.children).toHaveLength(simpleRule.children.length + 1)
  })

  it('disables adding a group at the deepest level', () => {
    const rule: SegmentRule = {
      type: 'group',
      match: 'all',
      children: [
        {
          type: 'group',
          match: 'any',
          children: [{ type: 'group', match: 'all', children: [simpleRule.children[1]!] }],
        },
      ],
    }
    const wrapper = mountEditor(rule)
    const buttons = wrapper.findAll('button').filter((button) => button.text() === 'Grup ekle')

    expect(buttons).toHaveLength(3)
    expect(buttons[0]!.attributes('disabled')).toBeUndefined()
    expect(buttons[2]!.attributes('disabled')).toBeDefined()
  })

  it('shows a problem next to its condition', () => {
    const problems = problemsByNode([
      { path: 'children[0].value', code: 'invalid_value', params: {} },
    ])
    const wrapper = mountEditor(simpleRule, problems)
    const nodes = wrapper.findAll('.node')

    expect(nodes[0]!.text()).toContain('Değer geçersiz.')
    expect(nodes[1]!.text()).not.toContain('Değer geçersiz.')
  })
})
