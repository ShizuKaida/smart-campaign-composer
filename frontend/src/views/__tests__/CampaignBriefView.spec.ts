import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import ElementPlus from 'element-plus'
import { createMemoryHistory, createRouter } from 'vue-router'

import type { NewCampaign } from '@/api/endpoints'
import type { Campaign } from '@/api/types'
import { makeCampaign } from '@/components/segment/__tests__/fixtures'

const mocks = vi.hoisted(() => ({
  create: vi.fn<(input: NewCampaign) => Promise<{ data: Campaign }>>(),
}))

vi.mock('@/api/endpoints', () => ({ campaignApi: { create: mocks.create } }))

import CampaignBriefView from '../CampaignBriefView.vue'

const blank = { render: () => null }

async function mountView() {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/campaigns', name: 'campaigns', component: blank },
      { path: '/campaigns/new', name: 'campaign-new', component: CampaignBriefView },
      { path: '/campaigns/:id/audience', name: 'campaign-audience', component: blank },
    ],
  })
  await router.push('/campaigns/new')
  const wrapper = mount(CampaignBriefView, { global: { plugins: [ElementPlus, router] } })

  return { router, wrapper }
}

describe('CampaignBriefView', () => {
  beforeEach(() => mocks.create.mockReset())

  it('blocks a short brief and a missing channel', async () => {
    const { wrapper } = await mountView()

    await wrapper.find('textarea').setValue('kısa')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(mocks.create).not.toHaveBeenCalled()
    expect(wrapper.text()).toContain('Brief en az 10 karakter olmalı.')
    expect(wrapper.text()).toContain('En az bir kanal seçin.')
  })

  it('creates the campaign and opens the audience step with generate=1', async () => {
    mocks.create.mockResolvedValue({ data: makeCampaign(null) })
    const { router, wrapper } = await mountView()

    await wrapper.find('textarea').setValue('Sepeti terk edenlere hatırlatma gönder.')
    await wrapper.findAll('input[type="checkbox"]')[0]!.setValue(true)
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(mocks.create).toHaveBeenCalledWith({
      brief: 'Sepeti terk edenlere hatırlatma gönder.',
      channels: ['sms'],
      name: null,
    })
    expect(router.currentRoute.value.name).toBe('campaign-audience')
    expect(router.currentRoute.value.params.id).toBe('c1')
    expect(router.currentRoute.value.query.generate).toBe('1')
  })
})
