import { collectPages, renderSitemap } from '../src/seo/sitemap.js'

const API_ORIGIN = 'https://moviemind-api.lukaszzychal.dev'

/** Vercel Function behind /sitemap.xml (see the rewrite in vercel.json). */
export default async function handler (request, response) {
  try {
    const xml = renderSitemap(await collectPages(API_ORIGIN))
    response.setHeader('Content-Type', 'application/xml; charset=utf-8')
    // The CDN answers for a day, so crawlers do not hit the API on every visit.
    response.setHeader('Cache-Control', 'public, s-maxage=86400, stale-while-revalidate=604800')
    response.status(200).send(xml)
  } catch (error) {
    // A 5xx makes crawlers keep the last good sitemap; an empty one would not.
    console.error('sitemap failed', error)
    response.setHeader('Cache-Control', 'no-store')
    response.status(503).send('Sitemap is temporarily unavailable')
  }
}
