import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'

const read = (file) => readFileSync(`${process.cwd()}/${file}`, 'utf8')

const robotsRules = JSON.parse(read('vercel.json')).headers
  .filter(({ headers }) => headers.some(({ key }) => key === 'X-Robots-Tag'))

describe('search engine indexing', () => {
  it('lets search engines index the site and gives them a description', () => {
    const html = read('index.html')

    expect(html).not.toMatch(/noindex/)
    expect(html).toMatch(/<meta name="description" content="[^"]+"/)
  })

  it('keeps only the tool pages out of the index', () => {
    expect(robotsRules.map(({ source }) => source)).toEqual([
      '/:page(search|compare|generate|feedback|jobs)/:rest*',
    ])
  })

  it('does not block crawlers in robots.txt', () => {
    expect(read('public/robots.txt')).not.toMatch(/Disallow/)
  })
})
