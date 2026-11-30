import { beforeEach, describe, expect, it, vi } from 'vitest'

import { ApiError, type ServerEvent } from '@/api/http'

const mocks = vi.hoisted(() => ({
  generate:
    vi.fn<(id: string, channel: string, onEvent: (event: ServerEvent) => void) => Promise<void>>(),
}))

vi.mock('@/api/endpoints', () => ({ contentApi: { generate: mocks.generate } }))

import { useContentGeneration } from '../generation'

/** A fake stream that sends the given events, then ends. */
function streamOf(...events: ServerEvent[]) {
  return async (_id: string, _channel: string, onEvent: (event: ServerEvent) => void) => {
    events.forEach(onEvent)
  }
}

describe('useContentGeneration', () => {
  beforeEach(() => {
    mocks.generate.mockReset()
  })

  it('follows the stream and resolves with the stored campaign', async () => {
    const campaign = { id: 'c1' }
    mocks.generate.mockImplementation(
      streamOf(
        { event: 'attempt', data: { attempt: 1 } },
        { event: 'delta', data: { text: '{"text":"Merh' } },
        { event: 'delta', data: { text: 'aba"}' } },
        { event: 'done', data: { campaign } },
      ),
    )
    const { state, start } = useContentGeneration()

    await expect(start('c1', 'sms')).resolves.toEqual(campaign)
    expect(state.running).toBe(false)
    expect(state.attempt).toBe(1)
    expect(state.partial).toEqual({ text: 'Merhaba' })
    expect(mocks.generate).toHaveBeenCalledWith('c1', 'sms', expect.any(Function))
  })

  it('starts the text over when Claude repairs its answer', async () => {
    let partialDuringRepair: unknown
    mocks.generate.mockImplementation(async (_id, _channel, onEvent) => {
      onEvent({ event: 'attempt', data: { attempt: 1 } })
      onEvent({ event: 'delta', data: { text: '{"text":"Uzun metin"}' } })
      onEvent({ event: 'attempt', data: { attempt: 2 } })
      partialDuringRepair = state.partial
      onEvent({ event: 'delta', data: { text: '{"text":"Kısa"}' } })
    })
    const { state, start } = useContentGeneration()

    await start('c1', 'sms')

    expect(partialDuringRepair).toBeUndefined()
    expect(state.attempt).toBe(2)
    expect(state.text).toBe('{"text":"Kısa"}')
  })

  it('keeps the last answer and the problems when generation fails', async () => {
    const errors = [{ path: 'text', code: 'text_too_long', params: { shorten_by: 7 } }]
    mocks.generate.mockImplementation(
      streamOf(
        { event: 'attempt', data: { attempt: 2 } },
        { event: 'delta', data: { text: '{"text":"Çok uzun"}' } },
        { event: 'error', data: { code: 'content_generation_failed', params: { errors } } },
      ),
    )
    const { state, start } = useContentGeneration()

    await expect(start('c1', 'sms')).resolves.toBeNull()
    expect(state.error).toMatchObject({ code: 'content_generation_failed', params: { errors } })
    expect(state.partial).toEqual({ text: 'Çok uzun' })
  })

  it('reports errors before the stream and a stream that ends without a result', async () => {
    mocks.generate
      .mockRejectedValueOnce(new ApiError(409, 'audience_not_ready'))
      .mockImplementationOnce(streamOf({ event: 'attempt', data: { attempt: 1 } }))
    const { state, start } = useContentGeneration()

    await start('c1', 'sms')
    expect(state.error).toMatchObject({ status: 409, code: 'audience_not_ready' })

    await start('c1', 'sms')
    expect(state.error).toMatchObject({ code: 'unexpected_error' })
  })

  it('ignores a previous run once a new one starts', async () => {
    let finishFirst: () => void = () => {}
    mocks.generate
      .mockImplementationOnce(async (_id, _channel, onEvent) => {
        await new Promise<void>((resolve) => (finishFirst = resolve))
        onEvent({ event: 'done', data: { campaign: { id: 'old' } } })
      })
      .mockImplementationOnce(streamOf({ event: 'done', data: { campaign: { id: 'new' } } }))
    const { state, start } = useContentGeneration()

    const first = start('c1', 'sms')
    await start('c1', 'sms')
    finishFirst()

    await expect(first).resolves.toBeNull()
    expect(state.campaign).toEqual({ id: 'new' })
  })
})
