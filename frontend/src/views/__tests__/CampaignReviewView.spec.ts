import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import ElementPlus, { ElMessageBox } from 'element-plus'
import { createMemoryHistory, createRouter } from 'vue-router'

import { ApiError } from '@/api/http'
import type {
  Campaign,
  Catalog,
  Channel,
  ContentPreview,
  EmailFields,
  DeliverySummary,
  EmailMessage,
  SendPlan,
  SendSettings,
  SmsFields,
  SmsMessage,
} from '@/api/types'
import { catalog, makeCampaign, simpleRule } from '@/components/segment/__tests__/fixtures'

type Preview = ContentPreview<SmsMessage | EmailMessage>

const mocks = vi.hoisted(() => ({
  get: vi.fn<(id: string) => Promise<{ data: Campaign }>>(),
  preview:
    vi.fn<
      (id: string, channel: Channel, fields: SmsFields | EmailFields) => Promise<{ data: Preview }>
    >(),
  catalog: vi.fn<() => Promise<{ data: Catalog }>>(),
  plan: vi.fn<(id: string, settings: SendSettings) => Promise<{ data: SendPlan }>>(),
  approve: vi.fn<(id: string, settings: SendSettings) => Promise<{ data: Campaign }>>(),
  cancel: vi.fn<(id: string) => Promise<{ data: Campaign }>>(),
  summary: vi.fn<(id: string) => Promise<{ data: DeliverySummary }>>(),
}))

vi.mock('@/api/endpoints', () => ({
  campaignApi: { get: mocks.get },
  catalogApi: { get: mocks.catalog },
  contentApi: { preview: mocks.preview },
  sendApi: {
    plan: mocks.plan,
    approve: mocks.approve,
    cancel: mocks.cancel,
    summary: mocks.summary,
  },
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
      brief_changed: false,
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

const goodPreview: { data: Preview } = {
  data: {
    recipients: 80,
    problems: [],
    limits: { text: { limit: 160, longest: 40 } },
    sample,
    message: { text: 'Merhaba Ayşe' },
  },
}

const plan: { data: SendPlan } = {
  data: {
    requested_at: '2026-11-30T09:00:00+03:00',
    send_at: '2026-11-30T06:00:00Z',
    shifted_by_quiet_hours: false,
  },
}

function summaryOf(status: Campaign['status']): { data: DeliverySummary } {
  const statuses = {
    scheduled: 0,
    queued: 0,
    sending: 0,
    sent: 80,
    retry_wait: 0,
    failed: 0,
    skipped: 0,
    cancelled: 0,
  }

  return {
    data: {
      status,
      deliveries: { total: 80, statuses, channels: { sms: statuses } },
      retryable: 0,
      send_at: '2026-11-30T06:00:00Z',
      last_sent_at: '2026-11-30T06:00:05Z',
      rate_per_second: 50,
    },
  }
}

const approveButton = (wrapper: Awaited<ReturnType<typeof mountView>>['wrapper']) =>
  wrapper.findAll('button').find((item) => item.text() === 'Onayla ve zamanla')

describe('CampaignReviewView', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    mocks.get.mockReset()
    mocks.preview.mockReset()
    mocks.catalog.mockReset().mockResolvedValue({ data: catalog })
    mocks.plan.mockReset().mockResolvedValue(plan)
    mocks.approve.mockReset()
    mocks.cancel.mockReset()
    mocks.summary.mockReset().mockResolvedValue(summaryOf('completed'))
  })

  afterEach(() => {
    vi.restoreAllMocks()
  })

  it('shows that every limit is fine, the sample message and the approval form', async () => {
    mocks.preview.mockResolvedValue(goodPreview)

    const { wrapper } = await mountView(ready)

    expect(mocks.preview).toHaveBeenCalledWith('c1', 'sms', { text: 'Merhaba {{first_name}}' })
    expect(wrapper.text()).toContain('Tüm alıcılar için sınırlar uygun.')
    expect(wrapper.text()).toContain('80 alıcı')
    expect(wrapper.find('.bubble').text()).toBe('Merhaba Ayşe')
    expect(wrapper.text()).toContain('Yaş: en az 18')
    expect(wrapper.text()).toContain('Hemen gönder')
    expect(mocks.plan).toHaveBeenCalledWith('c1', {
      mode: 'immediate',
      quiet_start: '22:00',
      quiet_end: '09:00',
    })
    expect(wrapper.text()).toContain('Mesajlar')
    expect(approveButton(wrapper)!.attributes('disabled')).toBeUndefined()
  })

  it('keeps approval disabled while a channel check has failed', async () => {
    mocks.preview.mockRejectedValue(
      new ApiError(422, 'invalid_content', {
        errors: [{ path: 'text', code: 'empty_field', params: {} }],
      }),
    )

    const { wrapper } = await mountView(ready)

    expect(wrapper.text()).not.toContain('Tüm alıcılar için sınırlar uygun.')
    expect(wrapper.text()).toContain('SMS metni')
    expect(wrapper.text()).toContain('Bu alan boş olamaz.')
    expect(approveButton(wrapper)!.attributes('disabled')).toBeDefined()
  })

  it('shows the date picker only in scheduled mode and waits for a date', async () => {
    mocks.preview.mockResolvedValue(goodPreview)

    const { wrapper } = await mountView(ready)
    expect(wrapper.find('.settings__picker').exists()).toBe(false)

    await wrapper.findAll('input[type="radio"]')[1]!.setValue(true)
    await flushPromises()

    expect(wrapper.find('.settings__picker').exists()).toBe(true)
    expect(approveButton(wrapper)!.attributes('disabled')).toBeDefined()
    expect(mocks.plan).toHaveBeenCalledTimes(1)
  })

  it('approves after the confirmation and switches to the sending view', async () => {
    mocks.preview.mockResolvedValue(goodPreview)
    const confirm = vi.spyOn(ElMessageBox, 'confirm').mockResolvedValue('confirm' as never)
    mocks.approve.mockResolvedValue({ data: { ...ready, status: 'scheduled' } })

    const { wrapper } = await mountView(ready)
    await approveButton(wrapper)!.trigger('click')
    await flushPromises()

    expect(confirm).toHaveBeenCalled()
    expect(mocks.approve).toHaveBeenCalledWith('c1', {
      mode: 'immediate',
      quiet_start: '22:00',
      quiet_end: '09:00',
    })
    expect(approveButton(wrapper)).toBeUndefined()
    expect(wrapper.text()).toContain('Bu kampanya onaylandı')
    expect(mocks.summary).toHaveBeenCalledWith('c1')
    expect(wrapper.text()).toContain('Gönderim tamamlandı.')
  })

  it('does not approve when the confirmation is dismissed', async () => {
    mocks.preview.mockResolvedValue(goodPreview)
    vi.spyOn(ElMessageBox, 'confirm').mockRejectedValue('cancel')

    const { wrapper } = await mountView(ready)
    await approveButton(wrapper)!.trigger('click')
    await flushPromises()

    expect(mocks.approve).not.toHaveBeenCalled()
  })

  it('lists the problems of a blocked approval with their channel and field', async () => {
    mocks.preview.mockResolvedValue(goodPreview)
    vi.spyOn(ElMessageBox, 'confirm').mockResolvedValue('confirm' as never)
    mocks.approve.mockRejectedValue(
      new ApiError(422, 'approval_blocked', {
        errors: [
          {
            path: 'sms.text',
            code: 'text_too_long',
            params: { recipients: 2, limit: 160, longest: 170, shorten_by: 10 },
          },
        ],
      }),
    )

    const { router, wrapper } = await mountView(ready)
    await approveButton(wrapper)!.trigger('click')
    await flushPromises()

    expect(wrapper.text()).toContain('Onaylanamadı')
    expect(wrapper.text()).toContain('SMS: SMS metni:')
    expect(wrapper.text()).toContain('170 karakter')
    expect(approveButton(wrapper)).toBeDefined()

    const back = wrapper.findAll('.el-alert button').find((item) => item.text() === 'İçeriğe dön')
    await back!.trigger('click')
    await flushPromises()

    expect(router.currentRoute.value.name).toBe('campaign-content')
  })

  it('shows the progress card and no approval form for a locked campaign', async () => {
    mocks.preview.mockResolvedValue(goodPreview)

    const { wrapper } = await mountView({
      ...ready,
      status: 'sending',
      sending: {
        mode: 'immediate',
        starts_at: '2026-11-30T06:00:00Z',
        quiet_start: '22:00',
        quiet_end: '09:00',
        approved_at: '2026-11-30T06:00:00Z',
        cancelled_at: null,
        completed_at: null,
        recipients: 75,
        messages: { sms: 80 },
      },
    })

    expect(wrapper.text()).toContain('Bu kampanya onaylandı')
    // The recipients fixed at approval, not the live audience.
    expect(wrapper.text()).toContain('Onayda sabitlenen alıcı: 75')
    expect(wrapper.text()).toContain('SMS mesajı: 80')
    expect(wrapper.text()).toContain('Gönderim durumu')
    expect(wrapper.text()).toContain('80 / 80 mesaj sonuçlandı')
    expect(approveButton(wrapper)).toBeUndefined()
    expect(wrapper.find('textarea').attributes('readonly')).toBeDefined()
    expect(wrapper.findAll('button').some((item) => item.text() === 'Kaydet')).toBe(false)
    expect(mocks.plan).not.toHaveBeenCalled()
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
