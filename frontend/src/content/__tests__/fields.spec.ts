import { describe, expect, it } from 'vitest'

import {
  characterCount,
  insertPlaceholder,
  problemsByField,
  sameFields,
  toEmailFields,
  toSmsFields,
} from '../fields'

describe('content fields', () => {
  it('counts characters like the backend', () => {
    expect(characterCount('İğdır')).toBe(5)
    expect(characterCount('{{first_name}}')).toBe(14)
  })

  it('inserts a placeholder at the cursor, replacing the selection', () => {
    expect(insertPlaceholder('Merhaba !', 8, 8, 'first_name')).toEqual({
      text: 'Merhaba {{first_name}}!',
      cursor: 22,
    })
    expect(insertPlaceholder('Merhaba isim!', 8, 12, 'first_name').text).toBe(
      'Merhaba {{first_name}}!',
    )
  })

  it('shapes partial answers into complete fields', () => {
    expect(toSmsFields(undefined)).toEqual({ text: '' })
    expect(toSmsFields({ text: 'Merhaba' })).toEqual({ text: 'Merhaba' })
    expect(toEmailFields({ subject: 'Konu', paragraphs: ['Bir', 2] })).toEqual({
      subject: 'Konu',
      preheader: '',
      headline: '',
      paragraphs: ['Bir'],
      button_text: '',
    })
  })

  it('compares fields and groups problems by field', () => {
    expect(sameFields({ text: 'a' }, { text: 'a' })).toBe(true)
    expect(sameFields({ text: 'a' }, { text: 'b' })).toBe(false)

    const grouped = problemsByField([
      { path: 'paragraphs[1]', code: 'url_not_allowed', params: {} },
      { path: 'subject', code: 'text_too_long', params: {} },
      { path: 'paragraphs[1]', code: 'html_not_allowed', params: {} },
    ])

    expect(grouped.get('paragraphs[1]')?.map((problem) => problem.code)).toEqual([
      'url_not_allowed',
      'html_not_allowed',
    ])
    expect(grouped.get('subject')).toHaveLength(1)
  })
})
