import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import ElementPlus from 'element-plus'
import { createMemoryHistory, createRouter } from 'vue-router'

import type { CampaignStatus, CampaignSummary, Paginated } from '@/api/types'

const mocks = vi.hoisted(() => ({
  list: vi.fn<(page?: number) => Promise<Paginated<CampaignSummary>>>(),
}))

vi.mock('@/api/endpoints', () => ({ campaignApi: { list: mocks.list } }))

import CampaignListView from '../CampaignListView.vue'

const blank = { render: () => null }

function listOf(status: CampaignStatus): Paginated<CampaignSummary> {
  return {
    data: [
      {
        id: 'c1',
        name: null,
        brief: 'Sepeti terk edenlere hatırlatma gönder.',
        channels: ['sms', 'email'],
        status,
        created_at: '2026-11-29T10:00:00Z',
      },
    ],
    meta: { current_page: 1, last_page: 1, per_page: 15, total: 1 },
  }
}

async function mountList(status: CampaignStatus) {
  mocks.list.mockResolvedValue(listOf(status))
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/campaigns', name: 'campaigns', component: CampaignListView },
      { path: '/campaigns/new', name: 'campaign-new', component: blank },
      { path: '/campaigns/:id/audience', name: 'campaign-audience', component: blank },
      { path: '/campaigns/:id/review', name: 'campaign-review', component: blank },
    ],
  })
  await router.push('/campaigns')
  const wrapper = mount(CampaignListView, { global: { plugins: [ElementPlus, router] } })
  await flushPromises()

  return { router, wrapper }
}

describe('CampaignListView', () => {
  beforeEach(() => {
    mocks.list.mockReset()
  })

  it('opens the campaign when its card is clicked', async () => {
    const { router, wrapper } = await mountList('draft')

    const card = wrapper.find('.list__card')
    expect(card.text()).toContain('Adsız kampanya')
    expect(card.text()).toContain('Taslak')

    await card.trigger('click')
    await flushPromises()

    expect(router.currentRoute.value.name).toBe('campaign-audience')
    expect(router.currentRoute.value.params.id).toBe('c1')
  })

  it('shows the status of an approved campaign', async () => {
    const { wrapper } = await mountList('scheduled')

    expect(wrapper.find('.list__card').text()).toContain('Zamanlandı')
  })

  it('opens a campaign with ready content at the review step', async () => {
    const { router, wrapper } = await mountList('content_ready')

    await wrapper.find('.list__card').trigger('click')
    await flushPromises()

    expect(router.currentRoute.value.name).toBe('campaign-review')
  })
})
