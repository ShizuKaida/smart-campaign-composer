import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import ElementPlus from 'element-plus'
import { createMemoryHistory, createRouter } from 'vue-router'

import { ApiError } from '@/api/http'
import type {
  Campaign,
  Channel,
  ContentPreview,
  EmailFields,
  EmailMessage,
  SmsFields,
  SmsMessage,
} from '@/api/types'
import { makeCampaign, simpleRule } from '@/components/segment/__tests__/fixtures'

type Preview = ContentPreview<SmsMessage | EmailMessage>

const mocks = vi.hoisted(() => ({
  get: vi.fn<(id: string) => Promise<{ data: Campaign }>>(),
  preview:
    vi.fn<
      (id: string, channel: Channel, fields: SmsFields | EmailFields) => Promise<{ data: Preview }>
    >(),
}))

vi.mock('@/api/endpoints', () => ({
  campaignApi: { get: mocks.get },
  contentApi: { preview: mocks.preview },
}))

import CampaignReviewView from '../CampaignReviewView.vue'

const ready: Campaign = {
  ...makeCampaign({
    rule: simpleRule,
    source: 'llm',
    assumptions: [],
    generated_by: 'fake',
    audience: { total: 120, sms: 80, email: 70 },
  }),
  status: 'content_ready',
  contents: {
    sms: {
      fields: { text: 'Merhaba {{first_name}}' },
      source: 'llm',
      generated_by: 'fake',
      template_version: '1',
      updated_at: '2026-11-29T10:00:00Z',
    },
  },
}

const sample = {
  customer_id: 1,
  first_name: 'Ayşe',
  last_name: 'Yılmaz',
  city: 'İstanbul',
  link: 'https://shop.test',
}

async function mountView(campaign: Campaign) {
  mocks.get.mockResolvedValue({ data: campaign })
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/campaigns/:id/review', name: 'campaign-review', component: CampaignReviewView },
      {
        path: '/campaigns/:id/content',
        name: 'campaign-content',
        component: { render: () => null },
      },
      {
        path: '/campaigns/:id/audience',
        name: 'campaign-audience',
        component: { render: () => null },
      },
    ],
  })
  await router.push('/campaigns/c1/review')
  const wrapper = mount(CampaignReviewView, {
    props: { id: 'c1' },
    global: { plugins: [ElementPlus, router] },
  })
  await flushPromises()

  return { router, wrapper }
}

describe('CampaignReviewView', () => {
  beforeEach(() => {
    mocks.get.mockReset()
    mocks.preview.mockReset()
  })

  it('shows that every limit is fine and the sample message', async () => {
    mocks.preview.mockResolvedValue({
      data: {
        recipients: 80,
        problems: [],
        limits: { text: { limit: 160, longest: 40 } },
        sample,
        message: { text: 'Merhaba Ayşe' },
      },
    })

    const { wrapper } = await mountView(ready)

    expect(mocks.preview).toHaveBeenCalledWith('c1', 'sms', { text: 'Merhaba {{first_name}}' })
    expect(wrapper.text()).toContain('Tüm alıcılar için sınırlar uygun.')
    expect(wrapper.text()).toContain('80 alıcı')
    expect(wrapper.find('.bubble').text()).toBe('Merhaba Ayşe')
    expect(wrapper.text()).toContain('Yaş: en az 18')
    const approve = wrapper.findAll('button').find((item) => item.text() === 'Onayla')
    expect(approve!.attributes('disabled')).toBeDefined()
  })

  it('lists the problems with their field labels', async () => {
    mocks.preview.mockRejectedValue(
      new ApiError(422, 'invalid_content', {
        errors: [{ path: 'text', code: 'empty_field', params: {} }],
      }),
    )

    const { wrapper } = await mountView(ready)

    expect(wrapper.text()).not.toContain('Tüm alıcılar için sınırlar uygun.')
    expect(wrapper.text()).toContain('SMS metni')
    expect(wrapper.text()).toContain('Bu alan boş olamaz.')
  })

  it('sends a campaign without ready content back to the content step', async () => {
    const { router, wrapper } = await mountView(makeCampaign(ready.segment))

    expect(mocks.preview).not.toHaveBeenCalled()
    const back = wrapper.findAll('button').find((item) => item.text() === 'İçeriğe dön')
    await back!.trigger('click')
    await flushPromises()

    expect(router.currentRoute.value.name).toBe('campaign-content')
  })
})
