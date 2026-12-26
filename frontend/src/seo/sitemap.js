import { SITE_URL } from './pageMeta.js'

/** API collections that have a public page at the same path: /movies/:slug etc. */
export const COLLECTIONS = ['movies', 'people', 'tv-series', 'tv-shows']

const PER_PAGE = 100
const MAX_PAGES = 50

const hasText = (entry) => (entry.descriptions_count ?? entry.bios_count ?? 0) > 0

async function fetchCollection (apiOrigin, collection, fetchFn) {
  const entries = []
  for (let page = 1; page <= MAX_PAGES; page++) {
    const response = await fetchFn(`${apiOrigin}/api/v1/${collection}?per_page=${PER_PAGE}&page=${page}`, {
      headers: { Accept: 'application/json' },
    })
    if (!response.ok) throw new Error(`${collection}: HTTP ${response.status}`)
    const { data, pagination } = await response.json()
    entries.push(...data)
    if (!pagination?.has_next_page) break
  }
  return entries
    .filter(hasText)
    .map(({ slug, updated_at: updatedAt }) => ({ path: `/${collection}/${encodeURIComponent(slug)}`, updatedAt }))
}

/** The home page and every entry that already has an AI text. */
export async function collectPages (apiOrigin, fetchFn = fetch) {
  const collections = await Promise.all(COLLECTIONS.map((name) => fetchCollection(apiOrigin, name, fetchFn)))
  return [{ path: '/' }, ...collections.flat()]
}

export function renderSitemap (pages) {
  const urls = pages.map(({ path, updatedAt }) => {
    const lastmod = updatedAt ? `<lastmod>${updatedAt.slice(0, 10)}</lastmod>` : ''
    return `  <url><loc>${SITE_URL}${path}</loc>${lastmod}</url>`
  })
  return `<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
${urls.join('\n')}
</urlset>
`
}
