import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'

import DonutChart from '../DonutChart.vue'

describe('DonutChart', () => {
  it('draws one arc per slice with a value, one after the other around the ring', () => {
    const wrapper = mount(DonutChart, {
      props: {
        label: 'Sonuçlar',
        size: 100,
        thickness: 10,
        segments: [
          { key: 'sent', value: 3, color: 'green' },
          { key: 'cancelled', value: 0, color: 'grey' },
          { key: 'failed', value: 1, color: 'red' },
        ],
      },
      slots: { default: '<strong>%75</strong>' },
    })

    // The track plus two arcs; the empty slice draws nothing.
    const arcs = wrapper.findAll('circle').slice(1)
    const circumference = 2 * Math.PI * 45
    expect(arcs).toHaveLength(2)
    const [dash, gap] = arcs[0]!.attributes('stroke-dasharray')!.split(' ').map(Number)
    expect(dash).toBeCloseTo(circumference * 0.75)
    expect(gap).toBeCloseTo(circumference * 0.25)
    expect(Number(arcs[1]!.attributes('stroke-dashoffset'))).toBeCloseTo(-circumference * 0.75)
    expect(wrapper.attributes('aria-label')).toBe('Sonuçlar')
    expect(wrapper.text()).toBe('%75')
  })

  it('shows only the track when there is nothing to draw', () => {
    const wrapper = mount(DonutChart, {
      props: { label: 'Boş', segments: [{ key: 'sent', value: 0, color: 'green' }] },
    })

    expect(wrapper.findAll('circle')).toHaveLength(1)
  })
})
