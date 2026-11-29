import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import ElementPlus from 'element-plus'
import { createMemoryHistory, createRouter } from 'vue-router'

import type { CampaignSummary, Paginated } from '@/api/types'

const mocks = vi.hoisted(() => ({
  list: vi.fn<(page?: number) => Promise<Paginated<CampaignSummary>>>(),
}))

vi.mock('@/api/endpoints', () => ({ campaignApi: { list: mocks.list } }))

import CampaignListView from '../CampaignListView.vue'

const blank = { render: () => null }

describe('CampaignListView', () => {
  beforeEach(() => {
    mocks.list.mockReset().mockResolvedValue({
      data: [
        {
          id: 'c1',
          name: null,
          brief: 'Sepeti terk edenlere hatırlatma gönder.',
          channels: ['sms', 'email'],
          status: 'draft',
          created_at: '2026-11-29T10:00:00Z',
        },
      ],
      meta: { current_page: 1, last_page: 1, per_page: 15, total: 1 },
    })
  })

  it('opens the campaign when its card is clicked', async () => {
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/campaigns', name: 'campaigns', component: CampaignListView },
        { path: '/campaigns/new', name: 'campaign-new', component: blank },
        { path: '/campaigns/:id/audience', name: 'campaign-audience', component: blank },
      ],
    })
    await router.push('/campaigns')
    const wrapper = mount(CampaignListView, { global: { plugins: [ElementPlus, router] } })
    await flushPromises()

    const card = wrapper.find('.list__card')
    expect(card.text()).toContain('Adsız kampanya')
    expect(card.text()).toContain('Taslak')

    await card.trigger('click')
    await flushPromises()

    expect(router.currentRoute.value.name).toBe('campaign-audience')
    expect(router.currentRoute.value.params.id).toBe('c1')
  })
})
