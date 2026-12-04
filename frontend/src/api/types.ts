// Shapes of the backend API (D-62, D-67, D-68, D-70, D-74, D-76). Keep in sync with the Laravel resources.

export type Channel = 'sms' | 'email'

/** After approval (`scheduled` and later) the rule, content and link are locked (D-84). */
export type CampaignStatus =
  'draft' | 'audience_ready' | 'content_ready' | 'scheduled' | 'sending' | 'completed' | 'cancelled'

/** Where one message is on its way to the provider (D-18, D-84). */
export type DeliveryStatus =
  'scheduled' | 'queued' | 'sending' | 'sent' | 'retry_wait' | 'failed' | 'skipped' | 'cancelled'

export type SendMode = 'immediate' | 'scheduled'

export type GroupMatch = 'all' | 'any' | 'none'

export type NumberOperator = 'eq' | 'gt' | 'gte' | 'lt' | 'lte'

export type AttributeOperator = NumberOperator | 'between' | 'in' | 'not_in'

export type EventName = 'product_view' | 'cart_add' | 'purchase'

export type Aggregate = 'count' | 'total_amount'

export interface ProductFilters {
  categories?: string[]
  product_ids?: number[]
}

export interface GroupNode {
  type: 'group'
  match: GroupMatch
  children: RuleNode[]
}

export interface AttributeCondition {
  type: 'attribute'
  field: string
  op: AttributeOperator
  value: number | number[] | string[]
}

export interface EventCondition {
  type: 'event'
  event: EventName
  within_days: number
  filters?: ProductFilters
  aggregate: Aggregate
  op: NumberOperator
  value: number
}

export interface SequenceCondition {
  type: 'sequence'
  first: { event: EventName; within_days: number; filters?: ProductFilters }
  not_followed_by: { event: EventName; same_product: boolean; within_days?: number }
}

export type Condition = AttributeCondition | EventCondition | SequenceCondition

export type RuleNode = GroupNode | Condition

/** A segment rule; its root is always a group (D-67). */
export type SegmentRule = GroupNode

export interface Audience {
  total: number
  sms: number
  email: number
}

export interface User {
  id: number
  name: string
  email: string
}

export interface CampaignSegment {
  rule: SegmentRule
  source: 'llm' | 'manual' | null
  assumptions: string[]
  generated_by: 'fake' | 'anthropic' | null
  audience: Audience
}

/** The page a campaign's {{link}} opens (D-79). Only a custom target carries a URL. */
export type LinkType = 'product' | 'cart' | 'category' | 'home' | 'custom'

export interface CampaignLink {
  type: LinkType
  category: string | null
  url: string | null
}

/** The offer the email's product cards show (D-92); only the numbers of its type are set. */
export type OfferType = 'none' | 'percent' | 'buy_x_pay_y'

export interface CampaignOffer {
  type: OfferType
  percent: number | null
  buy: number | null
  pay: number | null
}

export interface SmsFields {
  text: string
}

export interface EmailFields {
  subject: string
  preheader: string
  headline: string
  paragraphs: string[]
  button_text: string
}

/** A channel's content template with {{placeholders}}; rendered texts are never stored (D-41). */
export interface CampaignContent<Fields = SmsFields | EmailFields> {
  fields: Fields
  source: 'llm' | 'manual'
  generated_by: 'fake' | 'anthropic' | null
  template_version: string
  updated_at: string
  /** Saved before the brief last changed, so it was written for the old brief (D-87). */
  brief_changed: boolean
}

export interface Campaign {
  id: string
  name: string | null
  brief: string
  channels: Channel[]
  status: CampaignStatus
  segment: CampaignSegment | null
  link: CampaignLink
  offer: CampaignOffer
  contents: { sms?: CampaignContent<SmsFields>; email?: CampaignContent<EmailFields> }
  /** How the campaign was approved and sent; null before approval. */
  sending: CampaignSending | null
  created_at: string
  updated_at: string
}

export interface CampaignSending {
  mode: SendMode
  /** When the marketer asked it to start; quiet hours may move the actual send time (see DeliverySummary.send_at). */
  starts_at: string
  /** HH:MM, Turkey time. Equal values mean no quiet hours. */
  quiet_start: string
  quiet_end: string
  approved_at: string
  cancelled_at: string | null
  completed_at: string | null
  /** Recipients fixed at approval (D-41); the live audience may have changed since. */
  recipients: number
  /** Messages per channel, created at approval. */
  messages: Partial<Record<Channel, number>>
}

/** The marketer's send choice, used by both the plan preview and the approval (D-21, D-22). */
export interface SendSettings {
  mode: SendMode
  /** ISO 8601, only for `scheduled`. */
  starts_at?: string
  /** HH:MM; both or neither. Without them the default quiet hours apply. */
  quiet_start?: string
  quiet_end?: string
}

export interface SendPlan {
  requested_at: string
  send_at: string
  shifted_by_quiet_hours: boolean
}

export type DeliveryCounts = Record<DeliveryStatus, number>

/** A campaign's message counts by status, per channel and in total. */
export interface CampaignDeliveries {
  total: number
  statuses: DeliveryCounts
  channels: Partial<Record<Channel, DeliveryCounts>>
}

/** Message counts for the sending card, polled every second (D-14). */
export interface DeliverySummary {
  status: CampaignStatus
  deliveries: CampaignDeliveries
  /** Failed messages that ran out of attempts and can be tried again (D-18). */
  retryable: number
  send_at: string | null
  last_sent_at: string | null
  rate_per_second: number
}

/** `/health/ready` and the dashboard's system part (D-85). */
export interface SystemReport {
  status: 'ready' | 'not_ready'
  checks: {
    database: 'ok' | 'failed'
    redis: 'ok' | 'failed'
    horizon: 'running' | 'paused' | 'inactive' | 'unknown'
    /** Worker processes per queue, e.g. `{ sms: 10, email: 10, default: 1 }`. */
    workers: Record<string, number>
    scheduler: { running: boolean; last_run_at: string | null }
  }
}

export interface DashboardCampaign {
  id: string
  name: string | null
  brief: string
  channels: Channel[]
  status: CampaignStatus
  approved_at: string | null
  send_at: string | null
  completed_at: string | null
  cancelled_at: string | null
  deliveries: CampaignDeliveries
  /** Failed and skipped messages by reason, e.g. `{ invalid_recipient: 3, consent_withdrawn: 1 }`. */
  not_sent_reasons: Record<string, number>
  retryable: number
}

/** Polled every second by the dashboard (D-14, D-85). */
export interface Dashboard {
  generated_at: string
  rate_per_second: number
  throughput_window_seconds: number
  /** Per channel: messages sent per second over the window, and all messages by status. */
  channels: Record<Channel, { per_second: number; statuses: DeliveryCounts }>
  system: SystemReport
  /** The latest approved campaigns, newest first. */
  campaigns: DashboardCampaign[]
}

export interface CampaignSummary {
  id: string
  name: string | null
  brief: string
  channels: Channel[]
  status: CampaignStatus
  created_at: string
}

/** A message that did not reach its recipient (D-90); `reason` is a code the UI turns into text (D-56). */
export interface NotSentMessage {
  id: string
  channel: Channel
  status: 'failed' | 'skipped'
  reason: string
  attempts: number
  at: string | null
  recipient: { first_name: string; last_name: string; address: string }
}

export interface Paginated<T> {
  data: T[]
  meta: { current_page: number; last_page: number; per_page: number; total: number }
}

export interface AttributeDefinition {
  type: 'enum' | 'number'
  operators: AttributeOperator[]
  values?: string[]
  min?: number
  max?: number
}

export interface Catalog {
  limits: {
    max_depth: number
    max_conditions: number
    min_window_days: number
    max_window_days: number
  }
  group_matches: GroupMatch[]
  attributes: Record<string, AttributeDefinition>
  events: Record<EventName, { aggregates: Aggregate[]; filters: Array<keyof ProductFilters> }>
  aggregate_operators: NumberOperator[]
  sequence_events: { first: EventName[]; not_followed_by: EventName[] }
  categories: string[]
  /** The {{placeholders}} each channel's content may use (D-80). */
  variables: Record<Channel, string[]>
  link_types: LinkType[]
  /** Defaults for the approval form (D-22, D-84); times are HH:MM in `timezone`. */
  sending: { timezone: string; quiet_start: string; quiet_end: string; rate_per_second: number }
}

/** One problem in a rule or a content: where it is and what is wrong (D-70, D-80). */
export interface RuleProblem {
  path: string
  code: string
  params: Record<string, unknown>
}

/** The values a sample recipient's message is personalized with (D-31). */
export interface PreviewRecipient {
  customer_id: number
  first_name: string
  last_name: string
  city: string
  link: string
}

export interface SmsMessage {
  text: string
}

export interface EmailMessage {
  subject: string
  preheader: string
  /** The whole email built from the backend's template (D-32), for an iframe's srcdoc. */
  html: string
}

/**
 * Content checked against every recipient of its channel (D-07): how many it reaches, which limits it exceeds after
 * personalization, and the message for the sample recipient (the longest name unless one was picked).
 */
export interface ContentPreview<Message = SmsMessage | EmailMessage> {
  recipients: number
  problems: RuleProblem[]
  /** Each limited field (`text`, `subject`) with its limit and the longest personalized length among recipients. */
  limits: Record<string, { limit: number; longest: number }>
  sample: PreviewRecipient | null
  message: Message | null
}
