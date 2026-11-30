import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import ElementPlus, { ElMessageBox } from 'element-plus'

import { ApiError } from '@/api/http'

const mocks = vi.hoisted(() => ({
  retryFailed: vi.fn<(id: string) => Promise<{ data: { retried: number } }>>(),
}))

vi.mock('@/api/endpoints', () => ({ sendApi: { retryFailed: mocks.retryFailed } }))

import RetryFailedButton from '../RetryFailedButton.vue'

function mountButton() {
  return mount(RetryFailedButton, {
    props: { campaignId: 'c1', count: 3 },
    global: { plugins: [ElementPlus] },
  })
}

describe('RetryFailedButton', () => {
  beforeEach(() => {
    mocks.retryFailed.mockReset()
  })

  afterEach(() => {
    vi.restoreAllMocks()
  })

  it('retries after the confirmation and reports the result', async () => {
    const confirm = vi.spyOn(ElMessageBox, 'confirm').mockResolvedValue('confirm' as never)
    mocks.retryFailed.mockResolvedValue({ data: { retried: 3 } })

    const wrapper = mountButton()
    expect(wrapper.text()).toContain('Başarısızları yeniden dene (3)')
    await wrapper.find('button').trigger('click')
    await flushPromises()

    expect(confirm).toHaveBeenCalled()
    expect(String(confirm.mock.calls[0]![0])).toContain('3 mesaj')
    expect(mocks.retryFailed).toHaveBeenCalledWith('c1')
    expect(wrapper.emitted('retried')).toEqual([[3]])
  })

  it('does not call the API when the confirmation is dismissed', async () => {
    vi.spyOn(ElMessageBox, 'confirm').mockRejectedValue('cancel')

    const wrapper = mountButton()
    await wrapper.find('button').trigger('click')
    await flushPromises()

    expect(mocks.retryFailed).not.toHaveBeenCalled()
    expect(wrapper.emitted('retried')).toBeUndefined()
  })

  it('shows the error when the campaign cannot be retried', async () => {
    vi.spyOn(ElMessageBox, 'confirm').mockResolvedValue('confirm' as never)
    mocks.retryFailed.mockRejectedValue(new ApiError(409, 'campaign_not_retryable'))

    const wrapper = mountButton()
    await wrapper.find('button').trigger('click')
    await flushPromises()

    expect(wrapper.text()).toContain('Bu kampanyanın mesajları yeniden denenemez.')
    expect(wrapper.emitted('retried')).toBeUndefined()
  })
})
