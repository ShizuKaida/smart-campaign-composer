// The one HTTP layer of the frontend (D-77): JSON over the browser's fetch, the Sanctum CSRF header, one retry after a
// 419, and every failure turned into an ApiError. Vite proxies /api and /sanctum, so requests are same-origin (D-61).

const CSRF_COOKIE = 'XSRF-TOKEN'
const CSRF_HEADER = 'X-XSRF-TOKEN'
const SAFE_METHODS = ['GET', 'HEAD']

export type HttpMethod = 'GET' | 'POST' | 'PUT' | 'DELETE'

/**
 * Every failed request. `code` is a backend error code (D-62) such as `invalid_credentials`, or one of the client-side
 * codes `validation_failed` (Laravel field errors in `fieldErrors`), `network_error`, `http_error` and `unexpected_error`.
 */
export class ApiError extends Error {
  constructor(
    public readonly status: number,
    public readonly code: string,
    public readonly params: Record<string, unknown> = {},
    public readonly fieldErrors: Record<string, string[]> = {},
  ) {
    super(code)
    this.name = 'ApiError'
  }
}

/**
 * Anything a caught call can throw, as an ApiError, so screens always have a code to show. Requests only throw
 * ApiError; anything else is a bug in the frontend, reported as `unexpected_error` rather than as a network failure.
 */
export function toApiError(error: unknown): ApiError {
  return error instanceof ApiError ? error : new ApiError(0, 'unexpected_error')
}

let onUnauthorized: (() => void) | null = null

/** Called on every 401, so the app can send the user to the login screen. */
export function setUnauthorizedHandler(handler: (() => void) | null): void {
  onUnauthorized = handler
}

export async function request<T>(method: HttpMethod, path: string, body?: unknown): Promise<T> {
  const response = await send(method, path, body)

  if (response.status === 419) {
    // The session's CSRF token expired: get a fresh one and try once more.
    await refreshCsrfCookie()
    return handle<T>(await send(method, path, body))
  }

  return handle<T>(response)
}

/** One Server-Sent Event; the backend always sends JSON data (D-81). */
export interface ServerEvent {
  event: string
  data: unknown
}

/**
 * POSTs and reads the answer as Server-Sent Events, calling `onEvent` for each one as it arrives (D-13, D-81). It
 * resolves when the stream ends. Errors before the stream starts are thrown as ApiError like any other request.
 */
export async function stream(
  path: string,
  onEvent: (event: ServerEvent) => void,
  body?: unknown,
): Promise<void> {
  let response = await send('POST', path, body, 'text/event-stream')

  if (response.status === 419) {
    await refreshCsrfCookie()
    response = await send('POST', path, body, 'text/event-stream')
  }

  if (!response.ok || response.body === null) {
    await handle(response)
    return
  }

  const reader = response.body.pipeThrough(new TextDecoderStream()).getReader()
  let buffer = ''

  for (;;) {
    let chunk: ReadableStreamReadResult<string>

    try {
      chunk = await reader.read()
    } catch {
      throw new ApiError(0, 'network_error')
    }

    if (chunk.done) {
      return
    }

    buffer += chunk.value
    const blocks = buffer.split(/\r?\n\r?\n/)
    buffer = blocks.pop() ?? ''

    for (const block of blocks) {
      const event = parseEvent(block)

      if (event !== null) {
        onEvent(event)
      }
    }
  }
}

export const http = {
  get: <T>(path: string) => request<T>('GET', path),
  post: <T>(path: string, body?: unknown) => request<T>('POST', path, body),
  put: <T>(path: string, body?: unknown) => request<T>('PUT', path, body),
  delete: <T>(path: string) => request<T>('DELETE', path),
  stream,
}

function parseEvent(block: string): ServerEvent | null {
  let event = 'message'
  const data: string[] = []

  for (const line of block.split(/\r?\n/)) {
    if (line.startsWith('event:')) {
      event = line.slice(6).trim()
    } else if (line.startsWith('data:')) {
      data.push(line.slice(5).replace(/^ /, ''))
    }
  }

  if (data.length === 0) {
    return null
  }

  try {
    return { event, data: JSON.parse(data.join('\n')) }
  } catch {
    return { event, data: data.join('\n') }
  }
}

async function send(
  method: HttpMethod,
  path: string,
  body?: unknown,
  accept = 'application/json',
): Promise<Response> {
  const headers: Record<string, string> = { Accept: accept }

  if (body !== undefined) {
    headers['Content-Type'] = 'application/json'
  }

  if (!SAFE_METHODS.includes(method)) {
    headers[CSRF_HEADER] = await csrfToken()
  }

  try {
    return await fetch(path, {
      method,
      headers,
      credentials: 'same-origin',
      body: body === undefined ? undefined : JSON.stringify(body),
    })
  } catch {
    throw new ApiError(0, 'network_error')
  }
}

async function handle<T>(response: Response): Promise<T> {
  if (response.ok) {
    return (response.status === 204 ? undefined : await response.json()) as T
  }

  if (response.status === 401) {
    onUnauthorized?.()
  }

  const payload = await response.json().catch(() => null)

  if (payload?.error?.code) {
    throw new ApiError(response.status, payload.error.code, payload.error.params ?? {})
  }

  if (response.status === 422 && payload?.errors) {
    throw new ApiError(422, 'validation_failed', {}, payload.errors)
  }

  throw new ApiError(response.status, 'http_error', { status: response.status })
}

async function csrfToken(): Promise<string> {
  let token = readCookie(CSRF_COOKIE)

  if (token === null) {
    await refreshCsrfCookie()
    token = readCookie(CSRF_COOKIE)
  }

  return token ?? ''
}

async function refreshCsrfCookie(): Promise<void> {
  try {
    await fetch('/sanctum/csrf-cookie', {
      credentials: 'same-origin',
      headers: { Accept: 'application/json' },
    })
  } catch {
    throw new ApiError(0, 'network_error')
  }
}

function readCookie(name: string): string | null {
  const entry = document.cookie.split('; ').find((cookie) => cookie.startsWith(`${name}=`))

  return entry === undefined ? null : decodeURIComponent(entry.slice(name.length + 1))
}
