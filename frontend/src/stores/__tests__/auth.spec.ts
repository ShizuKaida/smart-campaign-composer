import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'

import { useAuthStore } from '../auth'

const user = { id: 1, name: 'Demo Marketer', email: 'marketer@example.com' }

const json = (status: number, body: unknown) =>
  new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } })

describe('auth store', () => {
  let fetchMock: ReturnType<typeof vi.fn<typeof fetch>>

  beforeEach(() => {
    setActivePinia(createPinia())
    fetchMock = vi.fn<typeof fetch>()
    vi.stubGlobal('fetch', fetchMock)
    document.cookie = 'XSRF-TOKEN=t'
  })

  afterEach(() => vi.unstubAllGlobals())

  it('loads the logged-in user once', async () => {
    fetchMock.mockResolvedValue(json(200, { data: user }))
    const auth = useAuthStore()

    await Promise.all([auth.init(), auth.init()])
    await auth.init()

    expect(auth.user).toEqual(user)
    expect(auth.isLoggedIn).toBe(true)
    expect(fetchMock).toHaveBeenCalledOnce()
  })

  it('treats a 401 from /api/me as logged out', async () => {
    fetchMock.mockResolvedValue(json(401, { error: { code: 'unauthenticated', params: {} } }))
    const auth = useAuthStore()

    await auth.init()

    expect(auth.isLoggedIn).toBe(false)
    expect(auth.initialized).toBe(true)
  })

  it('logs in and out', async () => {
    fetchMock
      .mockResolvedValueOnce(json(200, { data: user }))
      .mockResolvedValueOnce(new Response(null, { status: 204 }))
    const auth = useAuthStore()

    await auth.login('marketer@example.com', 'password')
    expect(auth.user).toEqual(user)

    await auth.logout()
    expect(auth.user).toBeNull()
  })

  it('passes login errors to the caller', async () => {
    fetchMock.mockResolvedValue(json(422, { error: { code: 'invalid_credentials', params: {} } }))
    const auth = useAuthStore()

    await expect(auth.login('marketer@example.com', 'wrong')).rejects.toMatchObject({
      code: 'invalid_credentials',
    })
    expect(auth.isLoggedIn).toBe(false)
  })
})
