// Runs one channel's content generation and keeps its state for the screen (D-81): which attempt is running, the text
// Claude has written so far, and the outcome. One instance per channel, so both channels can run at the same time.

import { reactive, readonly } from 'vue'

import { contentApi } from '@/api/endpoints'
import { ApiError, toApiError, type ServerEvent } from '@/api/http'
import type { Campaign, Channel } from '@/api/types'

import { parsePartialJson } from './partialJson'

export interface ContentGenerationState {
  running: boolean
  /** 1 for the first try, 2 while Claude repairs its answer (D-40). */
  attempt: number
  /** The current attempt's raw JSON so far. After a failure, the last answer. */
  text: string
  /** What can be read from `text` so far; undefined until something usable arrives. */
  partial: unknown
  /** The campaign with the stored content, after `done`. */
  campaign: Campaign | null
  /** `llm_unavailable`, `llm_refused`, `content_generation_failed` (with `params.errors`), ... */
  error: ApiError | null
}

export function useContentGeneration() {
  const state = reactive<ContentGenerationState>(initialState())
  let run = 0

  /**
   * Generates and stores the content. Resolves with the updated campaign, or null when it failed; the reason is in
   * `state.error`. Starting again ignores anything the previous run still sends.
   */
  async function start(campaignId: string, channel: Channel): Promise<Campaign | null> {
    const current = ++run
    Object.assign(state, initialState(), { running: true })

    try {
      await contentApi.generate(campaignId, channel, (event) => {
        if (current === run) {
          apply(event)
        }
      })

      if (current === run && state.campaign === null && state.error === null) {
        // The stream ended without a result, for example because the server stopped.
        state.error = new ApiError(0, 'unexpected_error')
      }
    } catch (error) {
      if (current === run) {
        state.error = toApiError(error)
      }
    } finally {
      if (current === run) {
        state.running = false
      }
    }

    return current === run ? state.campaign : null
  }

  function reset(): void {
    run++
    Object.assign(state, initialState())
  }

  function apply({ event, data }: ServerEvent): void {
    const payload = (typeof data === 'object' && data !== null ? data : {}) as Record<
      string,
      unknown
    >

    switch (event) {
      case 'attempt':
        state.attempt = Number(payload.attempt ?? state.attempt + 1)
        state.text = ''
        state.partial = undefined
        break
      case 'delta':
        state.text += String(payload.text ?? '')
        state.partial = parsePartialJson(state.text)
        break
      case 'done':
        state.campaign = payload.campaign as Campaign
        break
      case 'error':
        state.error = new ApiError(
          200,
          String(payload.code ?? 'unexpected_error'),
          (payload.params as Record<string, unknown> | undefined) ?? {},
        )
        break
    }
  }

  return { state: readonly(state), start, reset }
}

function initialState(): ContentGenerationState {
  return {
    running: false,
    attempt: 0,
    text: '',
    partial: undefined,
    campaign: null,
    error: null,
  }
}
