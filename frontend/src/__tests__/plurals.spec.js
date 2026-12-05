import { describe, it, expect } from 'vitest'
import { createAppI18n } from '@/i18n'

const seasons = (locale, n) => createAppI18n(locale).global.t('detail.seasons', n)
const episodes = (locale, n) => createAppI18n(locale).global.t('detail.episodes', n)

describe('season and episode counts', () => {
  it.each([
    ['en', 1, '1 season'],
    ['en', 2, '2 seasons'],
    ['de', 1, '1 Staffel'],
    ['de', 5, '5 Staffeln'],
    ['pl', 1, '1 sezon'],
    ['pl', 3, '3 sezony'],
    ['pl', 5, '5 sezonów'],
    ['pl', 12, '12 sezonów'],
    ['pl', 22, '22 sezony'],
  ])('%s: %i -> %s', (locale, n, text) => {
    expect(seasons(locale, n)).toBe(text)
  })

  it.each([
    ['en', 1, '1 episode'],
    ['en', 89, '89 episodes'],
    ['pl', 1, '1 odcinek'],
    ['pl', 24, '24 odcinki'],
    ['pl', 89, '89 odcinków'],
    ['de', 89, '89 Episoden'],
  ])('%s: %i -> %s', (locale, n, text) => {
    expect(episodes(locale, n)).toBe(text)
  })
})
