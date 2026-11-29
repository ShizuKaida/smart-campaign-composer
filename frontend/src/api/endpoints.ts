// Typed calls for every backend endpoint the frontend uses. Components call these, never fetch or http directly.

import { http } from './http'
import type {
  Audience,
  Campaign,
  CampaignSummary,
  Catalog,
  Channel,
  Paginated,
  SegmentRule,
  User,
} from './types'

export const authApi = {
  login: (email: string, password: string) =>
    http.post<{ data: User }>('/api/login', { email, password }),
  logout: () => http.post<void>('/api/logout'),
  me: () => http.get<{ data: User }>('/api/me'),
}

export const catalogApi = {
  get: () => http.get<{ data: Catalog }>('/api/catalog'),
}

export const segmentApi = {
  /** Validates a rule and counts its audience, for the live count in the editor. */
  preview: (rule: SegmentRule) =>
    http.post<{ data: { rule: SegmentRule; audience: Audience } }>('/api/segments/preview', {
      rule,
    }),
}

export interface NewCampaign {
  brief: string
  channels: Channel[]
  name?: string | null
}

export const campaignApi = {
  list: (page = 1) => http.get<Paginated<CampaignSummary>>(`/api/campaigns?page=${page}`),
  create: (input: NewCampaign) => http.post<{ data: Campaign }>('/api/campaigns', input),
  get: (id: string) => http.get<{ data: Campaign }>(`/api/campaigns/${id}`),
  generateSegment: (id: string) =>
    http.post<{ data: Campaign }>(`/api/campaigns/${id}/segment/generate`),
  updateSegment: (id: string, rule: SegmentRule) =>
    http.put<{ data: Campaign }>(`/api/campaigns/${id}/segment`, { rule }),
}
