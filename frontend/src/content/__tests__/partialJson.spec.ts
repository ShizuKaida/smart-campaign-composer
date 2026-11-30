import { describe, expect, it } from 'vitest'

import { parsePartialJson } from '../partialJson'

const email = {
  subject: '{{first_name}}, sepetin seni bekliyor',
  preheader: 'İndirim "kısa" bir süre için.\nKaçırma.',
  headline: 'Fırsat',
  paragraphs: ['Merhaba {{first_name}},', 'Şimdi %20 indirimle tamamla.'],
  button_text: 'Sepete git',
}

describe('parsePartialJson', () => {
  it('never throws and grows towards the complete value', () => {
    const text = JSON.stringify(email)
    let previousKeys = 0

    for (let length = 0; length <= text.length; length++) {
      const value = parsePartialJson(text.slice(0, length)) as Record<string, unknown> | undefined
      const keys = value === undefined ? 0 : Object.keys(value).length

      expect(keys).toBeGreaterThanOrEqual(previousKeys)
      previousKeys = keys
    }

    expect(parsePartialJson(text)).toEqual(email)
  })

  it('shows a string value as far as it has arrived', () => {
    expect(parsePartialJson('{"subject":"Merhaba Al')).toEqual({ subject: 'Merhaba Al' })
    expect(parsePartialJson('{"paragraphs":["Bir","İk')).toEqual({ paragraphs: ['Bir', 'İk'] })
  })

  it('leaves out a key in progress and a half-written escape', () => {
    expect(parsePartialJson('{"subject":"A","prehe')).toEqual({ subject: 'A' })
    expect(parsePartialJson('{"subject":"A","preheader":')).toEqual({ subject: 'A' })
    expect(parsePartialJson('{"text":"Satır\\')).toEqual({ text: 'Satır' })
    expect(parsePartialJson('{"text":"Kod \\u00')).toEqual({ text: 'Kod ' })
  })

  it('returns undefined before anything usable arrives', () => {
    expect(parsePartialJson('')).toBeUndefined()
    expect(parsePartialJson('  ')).toBeUndefined()
    expect(parsePartialJson('Sorry, I cannot')).toBeUndefined()
  })
})
