// The campaign wizard's steps and which of them a campaign can open, from its status.

import type { CampaignStatus } from '@/api/types'

export type WizardStep = 'brief' | 'audience' | 'content' | 'review'

export const WIZARD_STEPS: WizardStep[] = ['brief', 'audience', 'content', 'review']

/** The route of each step of an existing campaign. The brief step only creates campaigns. */
export const STEP_ROUTES = {
  audience: 'campaign-audience',
  content: 'campaign-content',
  review: 'campaign-review',
} as const satisfies Record<Exclude<WizardStep, 'brief'>, string>

/** Content needs an audience (D-29); the review needs content for every selected channel (D-80). */
export function reachableSteps(status: CampaignStatus): WizardStep[] {
  switch (status) {
    case 'draft':
      return ['audience']
    case 'audience_ready':
      return ['audience', 'content']
    case 'content_ready':
      return ['audience', 'content', 'review']
  }
}

/**
 * Where the campaign list opens a campaign. A campaign without content opens at its audience, so merely opening it
 * never starts an LLM call.
 */
export function openingStep(status: CampaignStatus): keyof typeof STEP_ROUTES {
  return status === 'content_ready' ? 'review' : 'audience'
}
