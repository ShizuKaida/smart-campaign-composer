// Typed calls for every backend endpoint the frontend uses. Components call these, never fetch or http directly.

import { http, type ServerEvent } from './http'
import type {
  Audience,
  Campaign,
  CampaignLink,
  CampaignOffer,
  CampaignSummary,
  Catalog,
  Channel,
  ContentPreview,
  Dashboard,
  DeliverySummary,
  EmailFields,
  EmailMessage,
  NotSentMessage,
  Paginated,
  SegmentRule,
  SendPlan,
  SendSettings,
  SmsFields,
  SmsMessage,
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
  /** With a changed `brief`, the brief is stored together with the rule read from it (D-87). */
  generateSegment: (id: string, brief?: string) =>
    http.post<{ data: Campaign }>(
      `/api/campaigns/${id}/segment/generate`,
      brief === undefined ? undefined : { brief },
    ),
  updateSegment: (id: string, rule: SegmentRule) =>
    http.put<{ data: Campaign }>(`/api/campaigns/${id}/segment`, { rule }),
  /** Changes the page {{link}} opens (D-79); `url` only for a custom link, `category` only for a category link. */
  updateLink: (id: string, link: CampaignLink) =>
    http.put<{ data: Campaign }>(`/api/campaigns/${id}/link`, link),
  /** Changes the offer the email's product cards show (D-92). */
  updateOffer: (id: string, offer: CampaignOffer) =>
    http.put<{ data: Campaign }>(`/api/campaigns/${id}/offer`, offer),
}

/** Approval and sending (D-84). */
export const sendApi = {
  /** When the messages would go out with these settings; nothing is stored. */
  plan: (id: string, settings: SendSettings) =>
    http.post<{ data: SendPlan }>(`/api/campaigns/${id}/plan`, settings),
  /**
   * Final check, recipients and messages fixed, campaign locked. Over-limit texts come back as `approval_blocked`
   * with the problems in `params.errors`. Approving again returns the campaign unchanged.
   */
  approve: (id: string, settings: SendSettings) =>
    http.post<{ data: Campaign }>(`/api/campaigns/${id}/approve`, settings),
  /** Stops messages not yet handed to the provider. */
  cancel: (id: string) => http.post<{ data: Campaign }>(`/api/campaigns/${id}/cancel`),
  /** Gives messages that ran out of attempts a new round (D-18); `campaign_not_retryable` for a cancelled one. */
  retryFailed: (id: string) =>
    http.post<{ data: { retried: number } }>(`/api/campaigns/${id}/retry-failed`),
  summary: (id: string) =>
    http.get<{ data: DeliverySummary }>(`/api/campaigns/${id}/deliveries/summary`),
  /** Who did not get the campaign and why, latest first, 20 per page (D-90). */
  notSent: (id: string, page = 1, channel: Channel | null = null) =>
    http.get<Paginated<NotSentMessage>>(
      `/api/campaigns/${id}/deliveries/not-sent?page=${page}${channel === null ? '' : `&channel=${channel}`}`,
    ),
}

/** Monitoring (D-85). */
export const monitoringApi = {
  dashboard: () => http.get<{ data: Dashboard }>('/api/dashboard'),
}

export const contentApi = {
  /**
   * Writes a channel's content with the LLM, streamed as Server-Sent Events (D-81): `attempt`, `delta`, then `done`
   * or `error`. Use useContentGeneration() instead of calling this from a component.
   */
  generate: (id: string, channel: Channel, onEvent: (event: ServerEvent) => void) =>
    http.stream(`/api/campaigns/${id}/contents/${channel}/generate`, onEvent),
  /** Stores edited fields after the same checks generated content gets; problems come back as `invalid_content`. */
  update: (id: string, channel: Channel, fields: SmsFields | EmailFields) =>
    http.put<{ data: Campaign }>(`/api/campaigns/${id}/contents/${channel}`, { fields }),
  /** Unsaved fields rendered for a sample recipient and checked against every recipient (D-07, D-31). */
  preview: <Message extends SmsMessage | EmailMessage>(
    id: string,
    channel: Channel,
    fields: SmsFields | EmailFields,
    customerId?: number,
  ) =>
    http.post<{ data: ContentPreview<Message> }>(
      `/api/campaigns/${id}/contents/${channel}/preview`,
      {
        fields,
        ...(customerId === undefined ? {} : { customer_id: customerId }),
      },
    ),
}
