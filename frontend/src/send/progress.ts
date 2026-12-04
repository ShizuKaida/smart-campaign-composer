// The pure parts of the sending progress card (D-84).

import type { CampaignStatus, DeliveryCounts, DeliveryStatus } from '@/api/types'

export const POLL_INTERVAL_MS = 1000

/** Display order: from waiting to the end result. */
export const DELIVERY_STATUSES: DeliveryStatus[] = [
  'scheduled',
  'queued',
  'sending',
  'retry_wait',
  'sent',
  'failed',
  'skipped',
  'cancelled',
]

/** A message that will not change any more. */
const FINISHED: DeliveryStatus[] = ['sent', 'failed', 'skipped', 'cancelled']

/** Messages that have reached an end result. */
export function finishedCount(counts: Partial<DeliveryCounts>): number {
  return FINISHED.reduce((sum, status) => sum + (counts[status] ?? 0), 0)
}

/** Whole-number percentage of finished messages; 0 without messages. */
export function percentDone(done: number, total: number): number {
  return total > 0 ? Math.min(100, Math.floor((done / total) * 100)) : 0
}

/** The campaign is still sending, so it can still be cancelled. */
export function isRunning(status: CampaignStatus): boolean {
  return status === 'scheduled' || status === 'sending'
}

/**
 * Messages that ran out of attempts can be tried again while the campaign is approved and not cancelled; the backend
 * refuses a cancelled one (D-85).
 */
export function canRetry(status: CampaignStatus, retryable: number): boolean {
  return retryable > 0 && (isRunning(status) || status === 'completed')
}

/**
 * The card keeps asking while anything can still change: a running campaign, or messages of a cancelled one that are
 * still being settled with the provider (D-84).
 */
export function shouldPoll(status: CampaignStatus, counts: Partial<DeliveryCounts> = {}): boolean {
  return (
    isRunning(status) ||
    DELIVERY_STATUSES.some((value) => !FINISHED.includes(value) && (counts[value] ?? 0) > 0)
  )
}

/** Statuses with at least one message, in display order. */
export function visibleStatuses(counts: Partial<DeliveryCounts>): DeliveryStatus[] {
  return DELIVERY_STATUSES.filter((status) => (counts[status] ?? 0) > 0)
}

/** The end results a marketer reads at a glance: sent, did not go (failed or skipped), cancelled, still on its way. */
export type Outcome = 'sent' | 'notSent' | 'cancelled' | 'pending'

export const OUTCOMES: Outcome[] = ['sent', 'notSent', 'cancelled', 'pending']

export function outcomeCounts(counts: Partial<DeliveryCounts>): Record<Outcome, number> {
  const of = (status: DeliveryStatus) => counts[status] ?? 0

  return {
    sent: of('sent'),
    notSent: of('failed') + of('skipped'),
    cancelled: of('cancelled'),
    pending: of('scheduled') + of('queued') + of('sending') + of('retry_wait'),
  }
}

/** The colour of each outcome, the same in dots, bars and rings. */
export const OUTCOME_COLORS: Record<Outcome, string> = {
  sent: 'var(--el-color-success)',
  notSent: 'var(--el-color-danger)',
  cancelled: 'var(--el-text-color-placeholder)',
  pending: 'var(--el-color-primary)',
}

/** Whole-number share of the settled messages (sent or did not go) that were sent; null before any settled. */
export function successRate(counts: Partial<DeliveryCounts>): number | null {
  const { sent, notSent } = outcomeCounts(counts)

  return sent + notSent > 0 ? Math.floor((sent / (sent + notSent)) * 100) : null
}
