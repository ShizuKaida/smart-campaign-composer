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
