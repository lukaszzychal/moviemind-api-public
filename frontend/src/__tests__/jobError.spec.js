import { describe, it, expect } from 'vitest'
import { jobErrorText, retryRoute } from '@/utils/jobError'
import en from '@/locales/en.json'
import pl from '@/locales/pl.json'
import de from '@/locales/de.json'

describe('jobErrorText', () => {
  it('shows the message meant for users, never the technical one', () => {
    const error = {
      type: 'AI_API_ERROR',
      message: 'AI API returned an error',
      technical_message: 'AI API returned error: API returned status 429',
      user_message: 'AI service is temporarily unavailable. Please try again later.'
    }

    expect(jobErrorText(error)).toBe('AI service is temporarily unavailable. Please try again later.')
  })

  it('falls back to the short message when there is no user message', () => {
    expect(jobErrorText({ message: 'AI API returned an error' })).toBe('AI API returned an error')
  })

  it('keeps plain text errors from older jobs', () => {
    expect(jobErrorText('AI API returned an error')).toBe('AI API returned an error')
  })

  it('returns null when there is nothing to show', () => {
    expect(jobErrorText(null)).toBeNull()
    expect(jobErrorText({ technical_message: 'status 429' })).toBeNull()
  })
})

describe('retryRoute', () => {
  it('opens the generate form filled with the failed request', () => {
    const job = { entity: 'TV_SERIES', slug: 'squid-game-2021', locale: 'pl-PL', context_tag: 'modern' }

    expect(retryRoute(job)).toEqual({
      name: 'Generate',
      query: { entity_type: 'TV_SERIES', slug: 'squid-game-2021', locale: 'pl-PL', context_tag: 'modern' }
    })
  })

  it('leaves out values the job does not have', () => {
    expect(retryRoute({ entity: 'MOVIE', slug: 'shrek-2001', locale: null })).toEqual({
      name: 'Generate',
      query: { entity_type: 'MOVIE', slug: 'shrek-2001' }
    })
  })

  it('returns null without a slug', () => {
    expect(retryRoute({ entity: 'MOVIE' })).toBeNull()
  })
})

describe('job screen translations', () => {
  it.each([['en', en], ['pl', pl], ['de', de]])('has the new texts in %s', (_locale, messages) => {
    expect(messages.job?.pending_hint).toBeTruthy()
    expect(messages.job?.retry).toBeTruthy()
  })
})
