import { describe, expect, it } from 'vitest'

import { describeCondition, describeGroup } from '../describe'

describe('describeCondition', () => {
  it('describes customer fields', () => {
    expect(
      describeCondition({
        type: 'attribute',
        field: 'city',
        op: 'in',
        value: ['İstanbul', 'Ankara'],
      }),
    ).toBe('Şehir: İstanbul, Ankara')
    expect(
      describeCondition({ type: 'attribute', field: 'city', op: 'not_in', value: ['İstanbul'] }),
    ).toBe('Şehir: İstanbul dışında')
    expect(
      describeCondition({ type: 'attribute', field: 'age', op: 'between', value: [25, 40] }),
    ).toBe('Yaş: 25–40 arası')
    expect(
      describeCondition({ type: 'attribute', field: 'days_since_signup', op: 'gte', value: 365 }),
    ).toBe('Üyelik süresi (gün): en az 365')
    expect(
      describeCondition({ type: 'attribute', field: 'gender', op: 'in', value: ['female'] }),
    ).toBe('Cinsiyet: Kadın')
    expect(
      describeCondition({ type: 'attribute', field: 'gender', op: 'not_in', value: ['male'] }),
    ).toBe('Cinsiyet: Erkek dışında')
  })

  it('describes behaviour counts and amounts', () => {
    const event = { type: 'event', within_days: 30, aggregate: 'count' } as const

    expect(describeCondition({ ...event, event: 'cart_add', op: 'gte', value: 1 })).toBe(
      'Son 30 günde en az bir sepete ekleme',
    )
    expect(describeCondition({ ...event, event: 'purchase', op: 'eq', value: 0 })).toBe(
      'Son 30 günde hiç sipariş yok',
    )
    expect(describeCondition({ ...event, event: 'purchase', op: 'gte', value: 3 })).toBe(
      'Son 30 günde sipariş sayısı en az 3',
    )
    expect(
      describeCondition({
        ...event,
        event: 'purchase',
        aggregate: 'total_amount',
        op: 'gt',
        value: 20000,
      }),
    ).toBe('Son 30 günde toplam sipariş tutarı 20.000 üzeri TL')
    expect(
      describeCondition({
        ...event,
        event: 'product_view',
        op: 'gte',
        value: 1,
        filters: { categories: ['electronics', 'beauty'] },
      }),
    ).toBe('Son 30 günde en az bir ürün görüntüleme (Elektronik, Kozmetik)')
  })

  it('describes sequences', () => {
    expect(
      describeCondition({
        type: 'sequence',
        first: { event: 'cart_add', within_days: 30 },
        not_followed_by: { event: 'purchase', same_product: true },
      }),
    ).toBe('Son 30 günde sepete ürün eklemiş, sonra aynı ürünü satın almamış')

    expect(
      describeCondition({
        type: 'sequence',
        first: { event: 'product_view', within_days: 7 },
        not_followed_by: { event: 'cart_add', same_product: false, within_days: 2 },
      }),
    ).toBe('Son 7 günde ürün görüntülemiş, sonra sepete eklememiş (2 gün içinde)')
  })

  it('names group matches', () => {
    expect(describeGroup('all')).toBe('Aşağıdakilerin tümü')
    expect(describeGroup('none')).toBe('Aşağıdakilerin hiçbiri')
  })
})
