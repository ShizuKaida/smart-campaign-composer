import { afterEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'

import HomeView from '../HomeView.vue'
import { tr } from '@/locale/tr'

describe('HomeView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('shows that the backend is up when the health check succeeds', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response(null, { status: 200 })))

    const wrapper = mount(HomeView)
    await flushPromises()

    expect(fetch).toHaveBeenCalledWith('/health', expect.anything())
    expect(wrapper.get('[data-testid="backend-status"]').text()).toBe(tr.backendStatus.up)
  })

  it('shows that the backend is down when the health check fails', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response(null, { status: 500 })))

    const wrapper = mount(HomeView)
    await flushPromises()

    expect(wrapper.get('[data-testid="backend-status"]').text()).toBe(tr.backendStatus.down)
  })

  it('shows that the backend is down when it cannot be reached', async () => {
    vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new TypeError('Failed to fetch')))

    const wrapper = mount(HomeView)
    await flushPromises()

    expect(wrapper.get('[data-testid="backend-status"]').text()).toBe(tr.backendStatus.down)
  })
})
