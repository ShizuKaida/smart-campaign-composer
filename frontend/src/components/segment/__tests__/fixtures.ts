import type { Campaign, Catalog, SegmentRule } from '@/api/types'

export const catalog: Catalog = {
  limits: { max_depth: 3, max_conditions: 10, min_window_days: 1, max_window_days: 365 },
  group_matches: ['all', 'any', 'none'],
  attributes: {
    city: { type: 'enum', operators: ['in', 'not_in'], values: ['İstanbul', 'Ankara'] },
    age: { type: 'number', operators: ['eq', 'gte', 'between'], min: 18, max: 100 },
  },
  events: {
    product_view: { aggregates: ['count'], filters: ['categories', 'product_ids'] },
    cart_add: { aggregates: ['count'], filters: ['categories', 'product_ids'] },
    purchase: { aggregates: ['count', 'total_amount'], filters: ['categories', 'product_ids'] },
  },
  aggregate_operators: ['eq', 'gt', 'gte', 'lt', 'lte'],
  sequence_events: { first: ['product_view', 'cart_add'], not_followed_by: ['purchase'] },
  categories: ['electronics', 'beauty'],
  variables: {
    sms: ['first_name', 'last_name', 'city', 'link'],
    email: ['first_name', 'last_name', 'city'],
  },
  link_types: ['product', 'cart', 'category', 'home', 'custom'],
  sending: {
    timezone: 'Europe/Istanbul',
    quiet_start: '22:00',
    quiet_end: '09:00',
    rate_per_second: 50,
  },
}

export const simpleRule: SegmentRule = {
  type: 'group',
  match: 'all',
  children: [
    { type: 'attribute', field: 'age', op: 'gte', value: 18 },
    { type: 'event', event: 'cart_add', within_days: 30, aggregate: 'count', op: 'gte', value: 1 },
  ],
}

export function makeCampaign(segment: Campaign['segment']): Campaign {
  return {
    id: 'c1',
    name: 'Test',
    brief: 'Sepeti terk edenlere hatırlatma gönder.',
    channels: ['sms'],
    status: segment === null ? 'draft' : 'audience_ready',
    segment,
    link: { type: 'product', category: null, url: null },
    offer: { type: 'none', percent: null, buy: null, pay: null },
    contents: {},
    sending: null,
    created_at: '2026-11-29T10:00:00Z',
    updated_at: '2026-11-29T10:00:00Z',
  }
}
