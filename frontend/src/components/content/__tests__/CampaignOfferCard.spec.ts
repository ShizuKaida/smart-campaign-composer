import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import ElementPlus, { ElInputNumber, ElSelect } from 'element-plus'

import type { Campaign, CampaignOffer } from '@/api/types'
import { makeCampaign } from '@/components/segment/__tests__/fixtures'

const mocks = vi.hoisted(() => ({
  updateOffer: vi.fn<(id: string, offer: CampaignOffer) => Promise<{ data: Campaign }>>(),
}))

vi.mock('@/api/endpoints', () => ({ campaignApi: { updateOffer: mocks.updateOffer } }))

import CampaignOfferCard from '../CampaignOfferCard.vue'

const campaign: Campaign = { ...makeCampaign(null), channels: ['email'] }

function mountCard(props: Partial<{ campaign: Campaign; readonly: boolean }> = {}) {
  return mount(CampaignOfferCard, {
    props: { campaign, ...props },
    global: { plugins: [ElementPlus] },
  })
}

function saveButton(wrapper: ReturnType<typeof mountCard>) {
  return wrapper.findAll('button').find((item) => item.text() === 'İndirimi kaydet')
}

describe('CampaignOfferCard', () => {
  beforeEach(() => {
    mocks.updateOffer.mockReset()
  })

  it('saves only the numbers of the chosen type and reports the stored campaign', async () => {
    const stored: CampaignOffer = { type: 'buy_x_pay_y', percent: null, buy: 3, pay: 2 }
    mocks.updateOffer.mockResolvedValue({ data: { ...campaign, offer: stored } })
    const wrapper = mountCard()

    wrapper.findComponent(ElSelect).vm.$emit('update:modelValue', 'buy_x_pay_y')
    await flushPromises()
    await saveButton(wrapper)!.trigger('click')
    await flushPromises()

    expect(mocks.updateOffer).toHaveBeenCalledWith('c1', stored)
    expect(wrapper.emitted('update:campaign')![0]).toEqual([{ ...campaign, offer: stored }])
  })

  it('counts a changed offer as unsaved and keeps "pay" below "buy"', async () => {
    const wrapper = mountCard()
    const lastDirty = () => wrapper.emitted('dirty')!.slice(-1)[0]

    expect(lastDirty()).toEqual([false])
    wrapper.findComponent(ElSelect).vm.$emit('update:modelValue', 'buy_x_pay_y')
    await flushPromises()
    expect(lastDirty()).toEqual([true])

    const [buy, pay] = wrapper.findAllComponents(ElInputNumber)
    pay!.vm.$emit('update:modelValue', 2)
    buy!.vm.$emit('update:modelValue', 2)
    await flushPromises()

    expect(pay!.props('modelValue')).toBe(1)
  })

  it('shows the stored percentage and offers no save on a locked campaign', () => {
    const wrapper = mountCard({
      campaign: { ...campaign, offer: { type: 'percent', percent: 20, buy: null, pay: null } },
      readonly: true,
    })

    expect(wrapper.findComponent(ElInputNumber).props('modelValue')).toBe(20)
    expect(wrapper.findComponent(ElSelect).props('disabled')).toBe(true)
    expect(saveButton(wrapper)).toBeUndefined()
  })
})
