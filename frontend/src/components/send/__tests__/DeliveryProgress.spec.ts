import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import ElementPlus, { ElMessageBox } from 'element-plus'

import { ApiError } from '@/api/http'
import type { Campaign, CampaignStatus, DeliveryCounts, DeliverySummary } from '@/api/types'
import { makeCampaign } from '@/components/segment/__tests__/fixtures'

const mocks = vi.hoisted(() => ({
  summary: vi.fn<(id: string) => Promise<{ data: DeliverySummary }>>(),
  cancel: vi.fn<(id: string) => Promise<{ data: Campaign }>>(),
  retryFailed: vi.fn<(id: string) => Promise<{ data: { retried: number } }>>(),
}))

vi.mock('@/api/endpoints', () => ({
  sendApi: { summary: mocks.summary, cancel: mocks.cancel, retryFailed: mocks.retryFailed },
}))

import DeliveryProgress from '../DeliveryProgress.vue'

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

function summaryOf(
  status: CampaignStatus,
  counts: Partial<DeliveryCounts>,
): { data: DeliverySummary } {
  const statuses = { ...zero, ...counts }

  return {
    data: {
      status,
      deliveries: {
        total: Object.values(statuses).reduce((sum, count) => sum + count, 0),
        statuses,
        channels: { sms: statuses },
      },
      retryable: 0,
      send_at: '2026-12-05T06:00:00Z',
      last_sent_at: null,
      rate_per_second: 50,
    },
  }
}

function mountCard(status: CampaignStatus = 'sending') {
  return mount(DeliveryProgress, {
    props: { campaignId: 'c1', status, timezone: 'Europe/Istanbul' },
    global: { plugins: [ElementPlus] },
  })
}

const tick = (ms = 0) => vi.advanceTimersByTimeAsync(ms)

describe('DeliveryProgress', () => {
  beforeEach(() => {
    vi.useFakeTimers()
    mocks.summary.mockReset()
    mocks.cancel.mockReset()
    mocks.retryFailed.mockReset()
  })

  afterEach(() => {
    vi.restoreAllMocks()
    vi.useRealTimers()
  })

  it('polls every second and stops once the campaign is completed', async () => {
    mocks.summary
      .mockResolvedValueOnce(summaryOf('sending', { sent: 2, queued: 8 }))
      .mockResolvedValueOnce(summaryOf('sending', { sent: 6, queued: 4 }))
      .mockResolvedValue(summaryOf('completed', { sent: 10 }))

    const wrapper = mountCard()
    await tick()
    expect(wrapper.text()).toContain('2 / 10 mesaj sonuçlandı')
    expect(mocks.summary).toHaveBeenCalledTimes(1)

    await tick(1000)
    expect(wrapper.text()).toContain('6 / 10 mesaj sonuçlandı')

    await tick(1000)
    expect(wrapper.text()).toContain('Gönderim tamamlandı.')
    expect(wrapper.emitted('update:status')).toEqual([['completed']])
    expect(mocks.summary).toHaveBeenCalledTimes(3)

    await tick(5000)
    expect(mocks.summary).toHaveBeenCalledTimes(3)
    wrapper.unmount()
  })

  it('does not start a request while the previous one is still open', async () => {
    let answer: (value: { data: DeliverySummary }) => void = () => {}
    mocks.summary.mockReturnValue(new Promise((resolve) => (answer = resolve)))

    const wrapper = mountCard()
    await tick(5000)
    expect(mocks.summary).toHaveBeenCalledTimes(1)

    answer(summaryOf('sending', { queued: 3 }))
    await tick(1000)
    expect(mocks.summary).toHaveBeenCalledTimes(2)
    wrapper.unmount()
  })

  it('warns about a failed poll and keeps polling', async () => {
    mocks.summary
      .mockRejectedValueOnce(new ApiError(0, 'network_error'))
      .mockResolvedValue(summaryOf('sending', { queued: 3 }))

    const wrapper = mountCard()
    await tick()
    expect(wrapper.text()).toContain('Sunucuya ulaşılamadı')

    await tick(1000)
    expect(wrapper.text()).not.toContain('Sunucuya ulaşılamadı')
    expect(wrapper.text()).toContain('0 / 3 mesaj sonuçlandı')
    wrapper.unmount()
  })

  it('stops polling when the card is removed', async () => {
    mocks.summary.mockResolvedValue(summaryOf('sending', { queued: 3 }))

    const wrapper = mountCard()
    await tick()
    wrapper.unmount()
    await tick(5000)

    expect(mocks.summary).toHaveBeenCalledTimes(1)
  })

  it('cancels after the confirmation and shows the cancelled campaign', async () => {
    const confirm = vi.spyOn(ElMessageBox, 'confirm').mockResolvedValue('confirm' as never)
    mocks.summary
      .mockResolvedValueOnce(summaryOf('sending', { queued: 4 }))
      .mockResolvedValue(summaryOf('cancelled', { cancelled: 4 }))
    mocks.cancel.mockResolvedValue({ data: { ...makeCampaign(null), status: 'cancelled' } })

    const wrapper = mountCard()
    await tick()
    const button = wrapper.findAll('button').find((item) => item.text() === 'Gönderimi iptal et')
    await button!.trigger('click')
    await tick()

    expect(confirm).toHaveBeenCalled()
    expect(mocks.cancel).toHaveBeenCalledWith('c1')
    expect(wrapper.emitted('update:status')).toEqual([['cancelled']])
    expect(wrapper.text()).toContain('4 / 4 mesaj sonuçlandı')
    expect(wrapper.findAll('button').some((item) => item.text() === 'Gönderimi iptal et')).toBe(
      false,
    )
    wrapper.unmount()
  })

  it('does not call the API when the confirmation is dismissed', async () => {
    vi.spyOn(ElMessageBox, 'confirm').mockRejectedValue('cancel')
    mocks.summary.mockResolvedValue(summaryOf('sending', { queued: 4 }))

    const wrapper = mountCard()
    await tick()
    const button = wrapper.findAll('button').find((item) => item.text() === 'Gönderimi iptal et')
    await button!.trigger('click')
    await tick()

    expect(mocks.cancel).not.toHaveBeenCalled()
    wrapper.unmount()
  })

  it('shows the error when the campaign can no longer be cancelled', async () => {
    vi.spyOn(ElMessageBox, 'confirm').mockResolvedValue('confirm' as never)
    mocks.summary.mockResolvedValue(summaryOf('sending', { queued: 4 }))
    mocks.cancel.mockRejectedValue(new ApiError(409, 'campaign_not_cancellable'))

    const wrapper = mountCard()
    await tick()
    const button = wrapper.findAll('button').find((item) => item.text() === 'Gönderimi iptal et')
    await button!.trigger('click')
    await tick()

    expect(wrapper.text()).toContain('Bu kampanyanın gönderimi iptal edilemez.')
    wrapper.unmount()
  })

  it('offers a retry only when messages can be retried', async () => {
    mocks.summary.mockResolvedValue(summaryOf('completed', { sent: 8, failed: 2 }))
    const plain = mountCard('completed')
    await tick()
    expect(plain.text()).not.toContain('Başarısızları yeniden dene')
    plain.unmount()

    const withRetry = summaryOf('completed', { sent: 8, failed: 2 })
    withRetry.data.retryable = 2
    mocks.summary.mockResolvedValue(withRetry)
    const second = mountCard('completed')
    await tick()
    expect(second.text()).toContain('Başarısızları yeniden dene (2)')
    second.unmount()
  })

  it('polls again after a retry brings the campaign back to sending', async () => {
    vi.spyOn(ElMessageBox, 'confirm').mockResolvedValue('confirm' as never)
    const failed = summaryOf('completed', { sent: 8, failed: 2 })
    failed.data.retryable = 2
    mocks.summary
      .mockResolvedValueOnce(failed)
      .mockResolvedValue(summaryOf('sending', { sent: 8, queued: 2 }))
    mocks.retryFailed.mockResolvedValue({ data: { retried: 2 } })

    const wrapper = mountCard('completed')
    await tick()
    await tick(3000)
    expect(mocks.summary).toHaveBeenCalledTimes(1)

    const button = wrapper
      .findAll('button')
      .find((item) => item.text().includes('Başarısızları yeniden dene'))
    await button!.trigger('click')
    await tick()

    expect(mocks.retryFailed).toHaveBeenCalledWith('c1')
    expect(wrapper.emitted('update:status')).toEqual([['sending']])
    const calls = mocks.summary.mock.calls.length
    expect(calls).toBe(2)

    await tick(1000)
    expect(mocks.summary.mock.calls.length).toBe(calls + 1)
    wrapper.unmount()
  })
})
