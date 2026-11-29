import { describe, expect, it } from 'vitest'

import { errorMessage, formatText } from '../messages'
import { tr } from '../tr'

// Every code the backend (D-62, D-70, D-74) or the HTTP layer (D-77) can return.
const KNOWN_CODES = [
  'invalid_credentials',
  'too_many_attempts',
  'unauthenticated',
  'validation_failed',
  'network_error',
  'http_error',
  'unexpected_error',
  'invalid_segment_rule',
  'segment_generation_failed',
  'llm_refused',
  'llm_unavailable',
  'invalid_json',
  'missing_rule',
  'invalid_structure',
  'unknown_field',
  'operator_not_allowed',
  'invalid_value',
  'unknown_city',
  'unknown_category',
  'unknown_product',
  'unknown_event',
  'aggregate_not_allowed',
  'window_out_of_range',
  'invalid_sequence',
  'too_deep',
  'too_many_conditions',
  'empty_group',
]

describe('messages', () => {
  it('has a Turkish message for every known error code', () => {
    const missing = KNOWN_CODES.filter((code) => typeof tr.errors[code] !== 'string')

    expect(missing).toEqual([])
  })

  it('fills placeholders from params', () => {
    expect(errorMessage('too_many_attempts', { retry_after: 42 })).toBe(
      'Çok fazla deneme yaptınız. 42 saniye sonra tekrar deneyin.',
    )
    expect(errorMessage('unknown_city', { city: 'Londra' })).toBe('Bilinmeyen şehir: Londra.')
  })

  it('translates the reason of an unavailable LLM', () => {
    expect(errorMessage('llm_unavailable', { reason: 'timeout' })).toContain('(zaman aşımı)')
  })

  it('falls back for unknown codes and keeps missing placeholders visible', () => {
    expect(errorMessage('brand_new_code')).toBe('Bir hata oluştu (brand_new_code).')
    expect(formatText('{a} ve {b}', { a: 1 })).toBe('1 ve {b}')
  })
})
