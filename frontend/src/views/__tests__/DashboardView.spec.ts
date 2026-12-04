import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import ElementPlus from 'element-plus'
import { createMemoryHistory, createRouter } from 'vue-router'

import { ApiError } from '@/api/http'
import type {
  Catalog,
  Channel,
  Dashboard,
  DashboardCampaign,
  DeliveryCounts,
  NotSentMessage,
  Paginated,
} from '@/api/types'

const mocks = vi.hoisted(() => ({
  dashboard: vi.fn<() => Promise<{ data: Dashboard }>>(),
  catalog: vi.fn<() => Promise<{ data: Catalog }>>(),
  retryFailed: vi.fn<(id: string) => Promise<{ data: { retried: number } }>>(),
  notSent:
    vi.fn<
      (id: string, page?: number, channel?: Channel | null) => Promise<Paginated<NotSentMessage>>
    >(),
}))

vi.mock('@/api/endpoints', () => ({
  monitoringApi: { dashboard: mocks.dashboard },
  catalogApi: { get: mocks.catalog },
  sendApi: { retryFailed: mocks.retryFailed, notSent: mocks.notSent },
}))

import DashboardView from '../DashboardView.vue'

const blank = { render: () => null }

const zero: DeliveryCounts = {
  scheduled: 0,
  queued: 0,
  sending: 0,
  sent: 0,
  retry_wait: 0,
  failed: 0,
  skipped: 0,
  cancelled: 0,
}

function campaign(overrides: Partial<DashboardCampaign> = {}): DashboardCampaign {
  const statuses = { ...zero, sent: 8, failed: 2 }

  return {
    id: 'c1',
    name: 'Sepet hatırlatma',
    brief: 'Sepeti terk edenlere hatırlatma gönder.',
    channels: ['sms'],
    status: 'completed',
    approved_at: '2026-11-29T10:00:00Z',
    send_at: '2026-11-29T10:05:00Z',
    completed_at: '2026-11-29T10:10:00Z',
    cancelled_at: null,
    deliveries: { total: 10, statuses, channels: { sms: statuses } },
    not_sent_reasons: { invalid_recipient: 2 },
    retryable: 0,
    ...overrides,
  }
}

function dashboardOf(campaigns: DashboardCampaign[] = [campaign()]): { data: Dashboard } {
  return {
    data: {
      generated_at: '2026-11-29T10:11:00Z',
      rate_per_second: 10,
      throughput_window_seconds: 5,
      channels: {
        sms: { per_second: 4, statuses: { ...zero, sent: 8, failed: 2 } },
        email: { per_second: 0, statuses: zero },
      },
      system: {
        status: 'ready',
        checks: {
          database: 'ok',
          redis: 'ok',
          horizon: 'running',
          workers: { sms: 10, email: 10, default: 1 },
          scheduler: { running: true, last_run_at: '2026-11-29T10:10:30Z' },
        },
      },
      campaigns,
    },
  }
}

async function mountView() {
  setActivePinia(createPinia())
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/dashboard', name: 'dashboard', component: DashboardView },
      { path: '/campaigns/:id/review', name: 'campaign-review', component: blank },
    ],
  })
  await router.push('/dashboard')
  const wrapper = mount(DashboardView, { global: { plugins: [ElementPlus, router] } })
  await flushPromises()

  return { router, wrapper }
}

const tick = (ms = 0) => vi.advanceTimersByTimeAsync(ms)

describe('DashboardView', () => {
  beforeEach(() => {
    vi.useFakeTimers()
    mocks.dashboard.mockReset()
    mocks.catalog.mockReset()
    mocks.retryFailed.mockReset()
    mocks.notSent.mockReset()
    mocks.catalog.mockRejectedValue(new ApiError(0, 'network_error'))
  })

  afterEach(() => {
    vi.useRealTimers()
  })

  it('shows the channels, the system and the campaigns', async () => {
    mocks.dashboard.mockResolvedValue(dashboardOf())
    const { wrapper } = await mountView()

    const text = wrapper.text()
    expect(text).toContain('4 mesaj/sn')
    expect(text).toContain('Sınır: 10 mesaj/sn')
    expect(text).toContain('Gönderildi: 8')
    expect(text).toContain('Veritabanı')
    expect(text).toContain('Hazır')
    expect(text).toContain('sms: 10 işçi')
    expect(text).toContain('Sepet hatırlatma')
    expect(text).toContain('10 / 10 mesaj sonuçlandı')
    expect(text).toContain('Geçersiz alıcı: 2')
    expect(text).toContain('Tıklama, dönüşüm ve gelir takibi henüz yok')
    expect(wrapper.findAll('button').some((item) => item.text().includes('yeniden dene'))).toBe(
      false,
    )
    wrapper.unmount()
  })

  it('shows the empty state', async () => {
    mocks.dashboard.mockResolvedValue(dashboardOf([]))
    const { wrapper } = await mountView()

    expect(wrapper.text()).toContain('Henüz onaylanan kampanya yok.')
    wrapper.unmount()
  })

  it('shows an unknown reason code as it is', async () => {
    mocks.dashboard.mockResolvedValue(
      dashboardOf([campaign({ not_sent_reasons: { brand_new_reason: 1 } })]),
    )
    const { wrapper } = await mountView()

    expect(wrapper.text()).toContain('brand_new_reason: 1')
    wrapper.unmount()
  })

  it('shows the retry button only when messages can be retried', async () => {
    mocks.dashboard.mockResolvedValue(
      dashboardOf([
        campaign({ retryable: 2 }),
        campaign({ id: 'c2', retryable: 0 }),
        // The backend refuses a cancelled campaign, so it gets no button whatever the count says.
        campaign({ id: 'c3', status: 'cancelled', retryable: 3 }),
      ]),
    )
    const { wrapper } = await mountView()

    const buttons = wrapper
      .findAll('button')
      .filter((item) => item.text().startsWith('Başarısızları yeniden dene'))
    expect(buttons.map((item) => item.text())).toEqual(['Başarısızları yeniden dene (2)'])
    wrapper.unmount()
  })

  it('lists who did not get the campaign when the red not-sent box is clicked', async () => {
    mocks.dashboard.mockResolvedValue(dashboardOf())
    mocks.notSent.mockResolvedValue({
      data: [
        {
          id: 'd1',
          channel: 'sms',
          status: 'failed',
          reason: 'invalid_recipient',
          attempts: 1,
          at: '2026-11-29T10:06:00Z',
          recipient: { first_name: 'Ayşe', last_name: 'Yılmaz', address: '+905551110001' },
        },
      ],
      meta: { current_page: 1, last_page: 1, per_page: 20, total: 1 },
    })
    const { wrapper } = await mountView()

    await wrapper.find('.dash__reasons').trigger('click')
    await flushPromises()

    expect(mocks.notSent).toHaveBeenCalledWith('c1', 1, null)
    const dialog = document.body.textContent ?? ''
    expect(dialog).toContain('Sepet hatırlatma: gönderilemeyen mesajlar')
    expect(dialog).toContain('Ayşe Yılmaz')
    expect(dialog).toContain('+905551110001')
    expect(dialog).toContain('Geçersiz alıcı')
    wrapper.unmount()
  })

  it('opens the review page of a campaign', async () => {
    mocks.dashboard.mockResolvedValue(dashboardOf())
    const { router, wrapper } = await mountView()

    await wrapper
      .findAll('button')
      .find((item) => item.text() === 'Kampanyayı aç')!
      .trigger('click')
    await flushPromises()

    expect(router.currentRoute.value.name).toBe('campaign-review')
    expect(router.currentRoute.value.params.id).toBe('c1')
    wrapper.unmount()
  })

  it('polls every second, warns about a failed poll and keeps polling', async () => {
    mocks.dashboard
      .mockResolvedValueOnce(dashboardOf())
      .mockRejectedValueOnce(new ApiError(0, 'network_error'))
      .mockResolvedValue(dashboardOf())
    const { wrapper } = await mountView()
    expect(mocks.dashboard).toHaveBeenCalledTimes(1)

    await tick(1000)
    expect(mocks.dashboard).toHaveBeenCalledTimes(2)
    expect(wrapper.text()).toContain('Panel güncellenemedi')
    expect(wrapper.text()).toContain('Sepet hatırlatma')

    await tick(1000)
    expect(mocks.dashboard).toHaveBeenCalledTimes(3)
    expect(wrapper.text()).not.toContain('Panel güncellenemedi')
    wrapper.unmount()
  })

  it('does not start a request while the previous one is still open', async () => {
    let answer: (value: { data: Dashboard }) => void = () => {}
    mocks.dashboard.mockReturnValue(new Promise((resolve) => (answer = resolve)))
    const { wrapper } = await mountView()

    await tick(5000)
    expect(mocks.dashboard).toHaveBeenCalledTimes(1)

    answer(dashboardOf())
    await tick(1000)
    expect(mocks.dashboard).toHaveBeenCalledTimes(2)
    wrapper.unmount()
  })

  it('stops polling when the view is removed', async () => {
    mocks.dashboard.mockResolvedValue(dashboardOf())
    const { wrapper } = await mountView()

    wrapper.unmount()
    await tick(5000)

    expect(mocks.dashboard).toHaveBeenCalledTimes(1)
  })
})
