import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { ApiError, http, setUnauthorizedHandler, toApiError } from '../http'

const json = (status: number, body: unknown) =>
  new Response(body === undefined ? null : JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json' },
  })

const mockFetch = () =>
  vi.fn<
    (path: string, init: RequestInit & { headers: Record<string, string> }) => Promise<Response>
  >()

function setCookie(value: string | null): void {
  document.cookie =
    value === null ? 'XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT' : `XSRF-TOKEN=${value}`
}

describe('http', () => {
  let fetchMock: ReturnType<typeof mockFetch>

  beforeEach(() => {
    fetchMock = mockFetch()
    vi.stubGlobal('fetch', fetchMock)
    setCookie(null)
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    setUnauthorizedHandler(null)
  })

  it('sends JSON and returns the parsed body', async () => {
    fetchMock.mockResolvedValue(json(200, { data: { id: 1 } }))

    await expect(http.get('/api/me')).resolves.toEqual({ data: { id: 1 } })

    const [path, init] = fetchMock.mock.calls[0]!
    expect(path).toBe('/api/me')
    expect(init.headers.Accept).toBe('application/json')
    expect(init.headers['X-XSRF-TOKEN']).toBeUndefined()
  })

  it('adds the decoded CSRF cookie to state-changing requests', async () => {
    setCookie('abc%3D%3D')
    fetchMock.mockResolvedValue(json(201, { data: {} }))

    await http.post('/api/campaigns', { brief: 'x' })

    const init = fetchMock.mock.calls[0]![1]
    expect(init.headers['X-XSRF-TOKEN']).toBe('abc==')
    expect(init.headers['Content-Type']).toBe('application/json')
    expect(init.body).toBe('{"brief":"x"}')
  })

  it('fetches the CSRF cookie first when it is missing', async () => {
    fetchMock.mockImplementation(async (path: string) => {
      if (path === '/sanctum/csrf-cookie') {
        setCookie('fresh')
        return new Response(null, { status: 204 })
      }
      return json(200, { data: {} })
    })

    await http.post('/api/login', {})

    expect(fetchMock.mock.calls.map((call) => call[0])).toEqual([
      '/sanctum/csrf-cookie',
      '/api/login',
    ])
    expect(fetchMock.mock.calls[1]![1].headers['X-XSRF-TOKEN']).toBe('fresh')
  })

  it('refreshes the CSRF cookie and retries once after a 419', async () => {
    setCookie('stale')
    fetchMock
      .mockResolvedValueOnce(json(419, { message: 'CSRF token mismatch.' }))
      .mockImplementationOnce(async () => {
        setCookie('fresh')
        return new Response(null, { status: 204 })
      })
      .mockResolvedValueOnce(json(200, { ok: true }))

    await expect(http.put('/api/x', {})).resolves.toEqual({ ok: true })
    expect(fetchMock.mock.calls.map((call) => call[0])).toEqual([
      '/api/x',
      '/sanctum/csrf-cookie',
      '/api/x',
    ])
    expect(fetchMock.mock.calls[2]![1].headers['X-XSRF-TOKEN']).toBe('fresh')
  })

  it('turns backend error codes into ApiError (D-62)', async () => {
    setCookie('t')
    fetchMock.mockResolvedValue(
      json(429, { error: { code: 'too_many_attempts', params: { retry_after: 42 } } }),
    )

    const error = await http.post('/api/login', {}).catch((e) => e)

    expect(error).toBeInstanceOf(ApiError)
    expect(error).toMatchObject({
      status: 429,
      code: 'too_many_attempts',
      params: { retry_after: 42 },
    })
  })

  it('turns Laravel field validation errors into validation_failed', async () => {
    setCookie('t')
    fetchMock.mockResolvedValue(
      json(422, { message: 'invalid', errors: { brief: ['The brief field is required.'] } }),
    )

    const error = await http.post('/api/campaigns', {}).catch((e) => e)

    expect(error).toMatchObject({
      status: 422,
      code: 'validation_failed',
      fieldErrors: { brief: ['The brief field is required.'] },
    })
  })

  it('reports network failures and unknown errors with client-side codes', async () => {
    fetchMock.mockRejectedValueOnce(new TypeError('Failed to fetch'))
    await expect(http.get('/api/me')).rejects.toMatchObject({ status: 0, code: 'network_error' })

    fetchMock.mockResolvedValueOnce(new Response('<html>', { status: 500 }))
    await expect(http.get('/api/me')).rejects.toMatchObject({
      status: 500,
      code: 'http_error',
      params: { status: 500 },
    })
  })

  it('calls the unauthorized handler on a 401', async () => {
    const handler = vi.fn<() => void>()
    setUnauthorizedHandler(handler)
    fetchMock.mockResolvedValue(json(401, { error: { code: 'unauthenticated', params: {} } }))

    await expect(http.get('/api/me')).rejects.toMatchObject({ code: 'unauthenticated' })
    expect(handler).toHaveBeenCalledOnce()
  })

  it('keeps ApiErrors and reports anything else as unexpected_error', () => {
    const apiError = new ApiError(422, 'invalid_credentials')

    expect(toApiError(apiError)).toBe(apiError)
    expect(toApiError(new TypeError('x is undefined'))).toMatchObject({
      status: 0,
      code: 'unexpected_error',
    })
  })

  it('returns nothing for 204 responses', async () => {
    setCookie('t')
    fetchMock.mockResolvedValue(new Response(null, { status: 204 }))

    await expect(http.post('/api/logout')).resolves.toBeUndefined()
  })

  it('reads Server-Sent Events as they arrive, whatever the chunk boundaries (D-81)', async () => {
    setCookie('t')
    const chunks = [
      'event: attempt\ndata: {"attempt":1}\n\nevent: del',
      'ta\ndata: {"text":"{\\"te"}\n\n',
      'event: delta\r\ndata: {"text":"xt\\":"}\r\n\r\nevent: done\ndata: {"campaign":{"id":"c1"}}\n\n',
    ]
    const body = new ReadableStream({
      start(controller) {
        chunks.forEach((chunk) => controller.enqueue(new TextEncoder().encode(chunk)))
        controller.close()
      },
    })
    fetchMock.mockResolvedValue(
      new Response(body, { status: 200, headers: { 'Content-Type': 'text/event-stream' } }),
    )
    const events: unknown[] = []

    await http.stream('/api/campaigns/c1/contents/sms/generate', (event) => events.push(event))

    expect(events).toEqual([
      { event: 'attempt', data: { attempt: 1 } },
      { event: 'delta', data: { text: '{"te' } },
      { event: 'delta', data: { text: 'xt":' } },
      { event: 'done', data: { campaign: { id: 'c1' } } },
    ])
    const init = fetchMock.mock.calls[0]![1]
    expect(init.method).toBe('POST')
    expect(init.headers.Accept).toBe('text/event-stream')
    expect(init.headers['X-XSRF-TOKEN']).toBe('t')
  })

  it('throws ordinary API errors when a stream cannot start', async () => {
    setCookie('t')
    fetchMock.mockResolvedValue(json(409, { error: { code: 'audience_not_ready', params: {} } }))

    await expect(http.stream('/api/x', () => {})).rejects.toMatchObject({
      status: 409,
      code: 'audience_not_ready',
    })
  })
})
