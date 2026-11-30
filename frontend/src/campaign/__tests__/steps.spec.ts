import { describe, expect, it } from 'vitest'

import { openingStep, reachableSteps } from '../steps'

describe('wizard steps', () => {
  it('opens later steps as the campaign gets an audience and content', () => {
    expect(reachableSteps('draft')).toEqual(['audience'])
    expect(reachableSteps('audience_ready')).toEqual(['audience', 'content'])
    expect(reachableSteps('content_ready')).toEqual(['audience', 'content', 'review'])
  })

  it('opens a campaign from the list without starting a generation', () => {
    expect(openingStep('draft')).toBe('audience')
    expect(openingStep('audience_ready')).toBe('audience')
    expect(openingStep('content_ready')).toBe('review')
  })
})
