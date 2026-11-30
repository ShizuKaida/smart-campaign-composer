import type { CampaignStatus } from '@/api/types'

/** Tag colour by how far the campaign is: waiting, ready, in flight, done, or stopped. */
export const STATUS_TAG_TYPES: Record<
  CampaignStatus,
  'info' | 'success' | 'warning' | 'primary' | 'danger'
> = {
  draft: 'info',
  audience_ready: 'success',
  content_ready: 'success',
  scheduled: 'warning',
  sending: 'primary',
  completed: 'success',
  cancelled: 'danger',
}
