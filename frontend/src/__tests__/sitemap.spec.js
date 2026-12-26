import { describe, expect, it, vi } from 'vitest'
import { collectPages, renderSitemap } from '@/seo/sitemap'
import router from '@/router'

const answer = (data, hasNextPage = false) => ({
  ok: true,
  json: async () => ({ data, pagination: { has_next_page: hasNextPage } }),
})

describe('collectPages', () => {
  it('lists the home page and only entries that have a text', async () => {
    const fetchFn = vi.fn(async (url) => {
      if (url.includes('/movies?')) {
        return answer([
          { slug: 'shrek-2001', descriptions_count: 2, updated_at: '2026-04-04T08:16:23.000000Z' },
          { slug: 'shrek-5-2027', descriptions_count: 0, updated_at: '2026-07-22T09:30:00.000000Z' },
        ])
      }
      if (url.includes('/people?')) return answer([{ slug: 'keanu-reeves', bios_count: 3 }])
      return answer([])
    })

    const pages = await collectPages('https://api.test', fetchFn)

    expect(pages.map(({ path }) => path)).toEqual(['/', '/movies/shrek-2001', '/people/keanu-reeves'])
  })

  it('reads every page of a collection', async () => {
    const fetchFn = async (url) => {
      if (!url.includes('/movies?')) return answer([])
      return url.endsWith('page=1')
        ? answer([{ slug: 'a', descriptions_count: 1 }], true)
        : answer([{ slug: 'b', descriptions_count: 1 }])
    }

    const pages = await collectPages('https://api.test', fetchFn)

    expect(pages.map(({ path }) => path)).toEqual(['/', '/movies/a', '/movies/b'])
  })

  it('fails instead of returning a partial sitemap', async () => {
    const fetchFn = async (url) => url.includes('/people?') ? { ok: false, status: 503 } : answer([])

    await expect(collectPages('https://api.test', fetchFn)).rejects.toThrow('people: HTTP 503')
  })
})

describe('renderSitemap', () => {
  it('renders absolute URLs with the date of the last change', () => {
    const xml = renderSitemap([{ path: '/' }, { path: '/movies/shrek-2001', updatedAt: '2026-04-04T08:16:23.000000Z' }])

    expect(xml).toContain('<loc>https://moviemind.lukaszzychal.dev/</loc></url>')
    expect(xml).toContain('/movies/shrek-2001</loc><lastmod>2026-04-04</lastmod>')
  })

  it.each([
    ['/movies/x', 'MovieDetail'], ['/people/x', 'PersonDetail'],
    ['/tv-series/x', 'TvSeriesDetail'], ['/tv-shows/x', 'TvShowDetail'],
  ])('uses paths the router knows: %s', (path, name) => {
    expect(router.resolve(path).name).toBe(name)
  })
})
