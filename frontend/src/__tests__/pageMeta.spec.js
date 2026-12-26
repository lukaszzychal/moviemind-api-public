import { afterEach, beforeEach, describe, expect, it } from 'vitest'
import { effectScope, nextTick, ref } from 'vue'
import { entityMeta, summarize, usePageMeta } from '@/seo/pageMeta'

const head = (selector, attribute) => document.head.querySelector(selector)?.getAttribute(attribute)

describe('summarize', () => {
  it('keeps short text and collapses whitespace', () => {
    expect(summarize('An ogre\n\n  and a donkey.')).toBe('An ogre and a donkey.')
  })

  it('cuts long text at a word boundary', () => {
    const result = summarize('word '.repeat(60))

    expect(result.length).toBeLessThanOrEqual(156)
    expect(result).toMatch(/word…$/)
  })
})

describe('entityMeta', () => {
  it('describes an entry that has a text', () => {
    expect(entityMeta({ name: 'Shrek', year: 2001, text: 'An ogre.', path: '/movies/shrek-2001' })).toEqual({
      title: 'Shrek (2001) | MovieMind',
      description: 'An ogre.',
      canonical: 'https://moviemind.lukaszzychal.dev/movies/shrek-2001',
    })
  })

  it('leaves out an unknown year', () => {
    expect(entityMeta({ name: 'Keanu Reeves', text: 'Actor.', path: '/people/keanu-reeves' }).title)
      .toBe('Keanu Reeves | MovieMind')
  })

  it.each([
    ['without a text', { name: 'Shrek 5', year: 2027, path: '/movies/shrek-5-2027' }],
    ['that does not exist', { path: '/movies/nope' }],
  ])('keeps an entry %s out of the index', (_case, entry) => {
    expect(entityMeta(entry).noindex).toBe(true)
  })
})

describe('usePageMeta', () => {
  let scope

  beforeEach(() => {
    document.head.innerHTML = '<title>Default</title><meta name="description" content="Default text">'
    scope = effectScope()
  })
  afterEach(() => scope.stop())

  it('follows the page and restores the defaults when it closes', async () => {
    // Given a page that is still loading
    const meta = ref(null)
    scope.run(() => usePageMeta(() => meta.value))
    expect(document.title).toBe('Default')

    // When its data arrives
    meta.value = { title: 'Shrek', description: 'An ogre.', canonical: 'https://x.test/a' }
    await nextTick()

    // Then the head describes it
    expect(document.title).toBe('Shrek')
    expect(head('meta[name="description"]', 'content')).toBe('An ogre.')
    expect(head('link[rel="canonical"]', 'href')).toBe('https://x.test/a')

    // And closing the page leaves nothing behind
    scope.stop()
    expect(document.title).toBe('Default')
    expect(head('meta[name="description"]', 'content')).toBe('Default text')
    expect(document.head.querySelector('link[rel="canonical"]')).toBeNull()
  })

  it('removes noindex once the page has something to show', async () => {
    const meta = ref({ noindex: true })
    scope.run(() => usePageMeta(() => meta.value))
    expect(head('meta[name="robots"]', 'content')).toBe('noindex')

    meta.value = { title: 'Shrek' }
    await nextTick()

    expect(document.head.querySelector('meta[name="robots"]')).toBeNull()
  })
})
