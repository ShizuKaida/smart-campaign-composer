import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import ElementPlus from 'element-plus'
import { createMemoryHistory, createRouter } from 'vue-router'

import { ApiError } from '@/api/http'
import type { Audience, Campaign, Catalog, SegmentRule } from '@/api/types'
import RuleEditor from '@/components/segment/RuleEditor.vue'
import { catalog, makeCampaign, simpleRule } from '@/components/segment/__tests__/fixtures'

const mocks = vi.hoisted(() => ({
  get: vi.fn<(id: string) => Promise<{ data: Campaign }>>(),
  generateSegment: vi.fn<(id: string) => Promise<{ data: Campaign }>>(),
  preview:
    vi.fn<(rule: SegmentRule) => Promise<{ data: { rule: SegmentRule; audience: Audience } }>>(),
  catalog: vi.fn<() => Promise<{ data: Catalog }>>(),
}))

vi.mock('@/api/endpoints', () => ({
  campaignApi: { get: mocks.get, generateSegment: mocks.generateSegment },
  catalogApi: { get: mocks.catalog },
  segmentApi: { preview: mocks.preview },
}))

import CampaignAudienceView from '../CampaignAudienceView.vue'

const generated = makeCampaign({
  rule: simpleRule,
  source: 'llm',
  assumptions: ['Son 30 gün baz alındı.'],
  generated_by: 'fake',
  audience: { total: 120, sms: 80, email: 70 },
})

async function mountView(path = '/campaigns/c1/audience?generate=1') {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      {
        path: '/campaigns/:id/audience',
        name: 'campaign-audience',
        component: CampaignAudienceView,
        props: true,
      },
      {
        path: '/campaigns/:id/content',
        name: 'campaign-content',
        component: { render: () => null },
      },
    ],
  })
  await router.push(path)
  const wrapper = mount(CampaignAudienceView, {
    props: { id: 'c1' },
    global: { plugins: [ElementPlus, router] },
  })
  await flushPromises()

  return { router, wrapper }
}

describe('CampaignAudienceView', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    mocks.get.mockReset().mockResolvedValue({ data: makeCampaign(null) })
    mocks.generateSegment.mockReset()
    mocks.preview.mockReset()
    mocks.catalog.mockReset().mockResolvedValue({ data: catalog })
  })

  it('opens the content step with generate=1 when a channel has no content', async () => {
    mocks.get.mockResolvedValue({ data: generated })

    const { router, wrapper } = await mountView('/campaigns/c1/audience')
    const button = wrapper.findAll('button').find((item) => item.text() === 'İçeriğe geç')
    await button!.trigger('click')
    await flushPromises()

    expect(router.currentRoute.value.name).toBe('campaign-content')
    expect(router.currentRoute.value.query.generate).toBe('1')
  })

  it('opens the content step without generate when every channel has content', async () => {
    mocks.get.mockResolvedValue({
      data: {
        ...generated,
        contents: {
          sms: {
            fields: { text: 'Merhaba' },
            source: 'llm',
            generated_by: 'fake',
            template_version: '1',
            updated_at: '2026-11-29T10:00:00Z',
          },
        },
      },
    })

    const { router, wrapper } = await mountView('/campaigns/c1/audience')
    const button = wrapper.findAll('button').find((item) => item.text() === 'İçeriğe geç')
    await button!.trigger('click')
    await flushPromises()

    expect(router.currentRoute.value.name).toBe('campaign-content')
    expect(router.currentRoute.value.query.generate).toBeUndefined()
  })

  it('generates the rule once and shows it as sentences', async () => {
    mocks.generateSegment.mockResolvedValue({ data: generated })

    const { router, wrapper } = await mountView()

    expect(mocks.generateSegment).toHaveBeenCalledOnce()
    expect(router.currentRoute.value.query.generate).toBeUndefined()
    expect(wrapper.text()).toContain('Yaş: en az 18')
    expect(wrapper.text()).toContain('Son 30 günde en az bir sepete ekleme')
    expect(wrapper.text()).toContain('Sahte LLM')
    expect(wrapper.text()).toContain('SMS izni olan')
    expect(wrapper.text()).not.toContain('Email izni olan')
  })

  it('offers a retry when the LLM is unavailable', async () => {
    mocks.generateSegment.mockRejectedValue(
      new ApiError(503, 'llm_unavailable', { reason: 'timeout' }),
    )

    const { wrapper } = await mountView()

    expect(wrapper.text()).toContain('zaman aşımı')
    const retry = wrapper.findAll('button').find((button) => button.text() === 'Tekrar dene')
    expect(retry).toBeDefined()

    mocks.generateSegment.mockResolvedValue({ data: generated })
    await retry!.trigger('click')
    await flushPromises()

    expect(mocks.generateSegment).toHaveBeenCalledTimes(2)
    expect(wrapper.text()).toContain('Yaş: en az 18')
  })

  it('checks an edited rule after a pause and blocks saving while it is invalid', async () => {
    vi.useFakeTimers()
    mocks.get.mockResolvedValue({ data: generated })
    mocks.preview.mockRejectedValue(
      new ApiError(422, 'invalid_segment_rule', {
        errors: [{ path: 'children[0].value', code: 'invalid_value', params: {} }],
      }),
    )

    const { wrapper } = await mountView('/campaigns/c1/audience')
    const button = (text: string) => wrapper.findAll('button').find((b) => b.text() === text)!

    await button('Kuralı düzenle').trigger('click')
    expect(button('Kaydet').attributes('disabled')).toBeDefined()

    wrapper.findComponent(RuleEditor).vm.$emit('update:rule', { ...simpleRule, match: 'any' })
    await vi.advanceTimersByTimeAsync(399)
    expect(mocks.preview).not.toHaveBeenCalled()

    await vi.advanceTimersByTimeAsync(1)
    await flushPromises()

    expect(mocks.preview).toHaveBeenCalledOnce()
    expect(wrapper.text()).toContain('Değer geçersiz.')
    expect(wrapper.text()).toContain('Kural geçerli olduğunda kitle burada hesaplanır.')
    expect(wrapper.text()).not.toContain('120')
    expect(button('Kaydet').attributes('disabled')).toBeDefined()

    vi.useRealTimers()
  })
})
