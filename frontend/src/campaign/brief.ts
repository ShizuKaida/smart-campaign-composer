// The brief's length limits; the backend checks the same ones when a campaign is created or its brief changes (D-87).

import { formatText } from '@/locale/messages'
import { tr } from '@/locale/tr'

export const BRIEF_MIN = 10
export const BRIEF_MAX = 2000

/** What is wrong with the brief's length, as UI text; null when it fits. */
export function briefError(brief: string): string | null {
  const length = brief.trim().length

  if (length < BRIEF_MIN) {
    return formatText(tr.briefStep.errors.briefTooShort, { min: BRIEF_MIN })
  }

  return length > BRIEF_MAX
    ? formatText(tr.briefStep.errors.briefTooLong, { max: BRIEF_MAX })
    : null
}
