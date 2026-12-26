import { onScopeDispose, watchEffect } from 'vue'

export const SITE_URL = 'https://moviemind.lukaszzychal.dev'

const SITE_NAME = 'MovieMind'
const MAX_DESCRIPTION = 155

/** One line of text, cut at a word boundary to the length search results show. */
export function summarize (text) {
  const line = String(text ?? '').replace(/\s+/g, ' ').trim()
  if (line.length <= MAX_DESCRIPTION) return line
  const cut = line.slice(0, MAX_DESCRIPTION)
  return `${cut.slice(0, cut.lastIndexOf(' ')).replace(/[\s,;:.–-]+$/, '')}…`
}

/**
 * Meta of a movie, series, show or person page. Pages without an AI text
 * (missing entry, error, generation in progress) must not be indexed.
 * `path` uses the slug from the API, because one entry may answer to several slugs.
 */
export function entityMeta ({ name, year, text, path }) {
  if (!name || !text) return { title: name ? `${name} | ${SITE_NAME}` : null, noindex: true }
  return {
    title: `${name}${year ? ` (${year})` : ''} | ${SITE_NAME}`,
    description: summarize(text),
    canonical: `${SITE_URL}${path}`,
  }
}

function setTag (selector, create, attribute, value) {
  const existing = document.head.querySelector(selector)
  if (!value) {
    existing?.remove()
    return
  }
  const tag = existing ?? document.head.appendChild(create())
  tag.setAttribute(attribute, value)
}

function metaTag (name) {
  return () => Object.assign(document.createElement('meta'), { name })
}

function canonicalTag () {
  return Object.assign(document.createElement('link'), { rel: 'canonical' })
}

function apply ({ title, description, canonical, noindex }) {
  document.title = title
  setTag('meta[name="description"]', metaTag('description'), 'content', description)
  setTag('link[rel="canonical"]', canonicalTag, 'href', canonical)
  setTag('meta[name="robots"]', metaTag('robots'), 'content', noindex ? 'noindex' : null)
}

/**
 * Keeps the document head in step with the page. `getMeta` returns null while
 * data is loading. The defaults from index.html come back when the page closes.
 */
export function usePageMeta (getMeta) {
  const defaults = {
    title: document.title,
    description: document.head.querySelector('meta[name="description"]')?.content,
  }

  watchEffect(() => apply({ ...defaults, ...withoutEmpty(getMeta()) }))
  onScopeDispose(() => apply(defaults))
}

function withoutEmpty (meta) {
  return Object.fromEntries(Object.entries(meta ?? {}).filter(([, value]) => value))
}
