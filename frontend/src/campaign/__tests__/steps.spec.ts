import { describe, expect, it } from 'vitest'

import { isLocked, openingStep, reachableSteps } from '../steps'

describe('wizard steps', () => {
  it('opens later steps as the campaign gets an audience and content', () => {
    expect(reachableSteps('draft')).toEqual(['audience'])
    expect(reachableSteps('audience_ready')).toEqual(['audience', 'content'])
    expect(reachableSteps('content_ready')).toEqual(['audience', 'content', 'review'])
    expect(reachableSteps('sending')).toEqual(['audience', 'content', 'review'])
  })

  it('opens a campaign from the list without starting a generation', () => {
    expect(openingStep('draft')).toBe('audience')
    expect(openingStep('audience_ready')).toBe('audience')
    expect(openingStep('content_ready')).toBe('review')
    expect(openingStep('completed')).toBe('review')
  })

  it('locks a campaign from approval on', () => {
    expect(isLocked('content_ready')).toBe(false)
    expect(
      ['scheduled', 'sending', 'completed', 'cancelled'].every((status) =>
        isLocked(status as never),
      ),
    ).toBe(true)
  })
})
