import { describe, expect, it } from 'vitest'

import { offerText } from '../offer'

describe('offerText', () => {
  it('names the offer the way the email card shows it', () => {
    expect(offerText({ type: 'percent', percent: 15, buy: null, pay: null })).toBe('%15 indirim')
    expect(offerText({ type: 'buy_x_pay_y', percent: null, buy: 3, pay: 2 })).toBe('3 al 2 öde')
    expect(offerText({ type: 'none', percent: null, buy: null, pay: null })).toBe('İndirim yok')
  })
})
