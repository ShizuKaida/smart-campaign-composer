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
  generateSegment: vi.fn<(id: string, brief?: string) => Promise<{ data: Campaign }>>(),
  updateSegment: vi.fn<(id: string, rule: SegmentRule) => Promise<{ data: Campaign }>>(),
  preview:
    vi.fn<(rule: SegmentRule) => Promise<{ data: { rule: SegmentRule; audience: Audience } }>>(),
  catalog: vi.fn<() => Promise<{ data: Catalog }>>(),
}))

vi.mock('@/api/endpoints', () => ({
  campaignApi: {
    get: mocks.get,
    generateSegment: mocks.generateSegment,
    updateSegment: mocks.updateSegment,
  },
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
    mocks.updateSegment.mockReset()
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
            brief_changed: false,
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

  it('shows an approved campaign read-only and never generates', async () => {
    mocks.get.mockResolvedValue({ data: { ...generated, status: 'scheduled' } })

    const { wrapper } = await mountView()
    const buttons = wrapper.findAll('button').map((item) => item.text())

    expect(mocks.generateSegment).not.toHaveBeenCalled()
    expect(wrapper.text()).toContain('Bu kampanya onaylandı')
    expect(wrapper.text()).toContain('Yaş: en az 18')
    expect(buttons).not.toContain('Kuralı düzenle')
    expect(buttons).not.toContain('Yeniden üret')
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

  it('does not let an answer for an earlier rule enable saving', async () => {
    vi.useFakeTimers()
    mocks.get.mockResolvedValue({ data: generated })
    let answer!: (value: { data: { rule: SegmentRule; audience: Audience } }) => void
    mocks.preview.mockReturnValue(
      new Promise((resolve) => {
        answer = resolve
      }),
    )

    const { wrapper } = await mountView('/campaigns/c1/audience')
    const button = (text: string) => wrapper.findAll('button').find((b) => b.text() === text)!
    await button('Kuralı düzenle').trigger('click')
    const editor = wrapper.findComponent(RuleEditor)

    editor.vm.$emit('update:rule', { ...simpleRule, match: 'any' })
    await vi.advanceTimersByTimeAsync(400)
    expect(mocks.preview).toHaveBeenCalledOnce()

    editor.vm.$emit('update:rule', { ...simpleRule, match: 'none' })
    answer({ data: { rule: simpleRule, audience: { total: 5, sms: 5, email: 5 } } })
    await flushPromises()

    expect(button('Kaydet').attributes('disabled')).toBeDefined()

    vi.useRealTimers()
  })

  it('keeps a rule changed while it was being saved open as an unsaved change', async () => {
    vi.useFakeTimers()
    mocks.get.mockResolvedValue({ data: generated })
    mocks.preview.mockImplementation((rule) =>
      Promise.resolve({ data: { rule, audience: { total: 5, sms: 5, email: 5 } } }),
    )
    let saved!: (value: { data: Campaign }) => void
    mocks.updateSegment.mockReturnValue(
      new Promise((resolve) => {
        saved = resolve
      }),
    )

    const { wrapper } = await mountView('/campaigns/c1/audience')
    const button = (text: string) => wrapper.findAll('button').find((b) => b.text() === text)!
    await button('Kuralı düzenle').trigger('click')
    const first: SegmentRule = { ...simpleRule, match: 'any' }
    const newer: SegmentRule = { ...simpleRule, match: 'none' }

    wrapper.findComponent(RuleEditor).vm.$emit('update:rule', first)
    await vi.advanceTimersByTimeAsync(400)
    await flushPromises()
    await button('Kaydet').trigger('click')
    expect(mocks.updateSegment).toHaveBeenCalledWith('c1', first)

    wrapper.findComponent(RuleEditor).vm.$emit('update:rule', newer)
    saved({ data: makeCampaign({ ...generated.segment!, rule: first }) })
    await flushPromises()

    expect(wrapper.findComponent(RuleEditor).props('rule')).toEqual(newer)

    vi.useRealTimers()
  })

  it('reads a new rule from a changed brief and stores the brief with it', async () => {
    mocks.get.mockResolvedValue({ data: generated })
    const newBrief = "Ankara'daki müşterilere yeni sezonu duyur."
    const regenerated = {
      ...makeCampaign({ ...generated.segment!, assumptions: ['Ankara olarak okundu.'] }),
      brief: newBrief,
    }
    mocks.generateSegment.mockResolvedValue({ data: regenerated })

    const { wrapper } = await mountView('/campaigns/c1/audience')
    const button = (text: string) => wrapper.findAll('button').find((b) => b.text() === text)!
    await button('Kuralı düzenle').trigger('click')
    expect(button('Kaydet').attributes('disabled')).toBeDefined()

    await wrapper.find('textarea#audience-brief').setValue('kısa')
    expect(wrapper.text()).toContain('Brief en az 10 karakter olmalı.')
    expect(button('Kaydet').attributes('disabled')).toBeDefined()

    await wrapper.find('textarea#audience-brief').setValue(`  ${newBrief}  `)
    expect(wrapper.text()).toContain("kural, varsayımlar ve link yeni brief'ten yeniden üretilir")
    await button('Kaydet').trigger('click')
    await flushPromises()

    expect(mocks.generateSegment).toHaveBeenCalledWith('c1', newBrief)
    expect(mocks.updateSegment).not.toHaveBeenCalled()
    expect(wrapper.find('textarea#audience-brief').exists()).toBe(false)
    expect(wrapper.text()).toContain(newBrief)
    expect(wrapper.text()).toContain('Ankara olarak okundu.')
  })

  it('keeps a changed brief open when Claude cannot read a rule from it', async () => {
    mocks.get.mockResolvedValue({ data: generated })
    mocks.generateSegment.mockRejectedValue(
      new ApiError(503, 'llm_unavailable', { reason: 'timeout' }),
    )

    const { wrapper } = await mountView('/campaigns/c1/audience')
    const button = (text: string) => wrapper.findAll('button').find((b) => b.text() === text)
    await button('Kuralı düzenle')!.trigger('click')
    await wrapper.find('textarea#audience-brief').setValue('Tamamen yeni bir kampanya fikri.')
    await button('Kaydet')!.trigger('click')
    await flushPromises()

    expect(wrapper.text()).toContain('zaman aşımı')
    expect((wrapper.find('textarea#audience-brief').element as HTMLTextAreaElement).value).toBe(
      'Tamamen yeni bir kampanya fikri.',
    )
    // Saving again retries with the changed brief; a plain retry would read the old one.
    expect(button('Tekrar dene')).toBeUndefined()
    expect(button('Kaydet')!.attributes('disabled')).toBeUndefined()
  })

  it('explains why a rule edited by hand has no assumptions', async () => {
    mocks.get.mockResolvedValue({
      data: makeCampaign({ ...generated.segment!, source: 'manual', assumptions: [] }),
    })

    const { wrapper } = await mountView('/campaigns/c1/audience')

    expect(wrapper.text()).toContain('Kural elle düzenlendi.')
    expect(wrapper.text()).not.toContain('Belirtilen bir varsayım yok.')
  })
})
