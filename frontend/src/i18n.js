import { createI18n } from 'vue-i18n'
import en from './locales/en.json'
import pl from './locales/pl.json'
import de from './locales/de.json'

/**
 * Polish has three plural forms: 1 sezon, 2-4 sezony (but 12-14 sezonów), 5+ sezonów.
 * Messages list them in that order: "one | few | many".
 */
export function polishPlural (choice) {
  const n = Math.abs(choice)
  if (n === 1) return 0
  const lastDigit = n % 10
  const lastTwo = n % 100
  if (lastDigit >= 2 && lastDigit <= 4 && (lastTwo < 12 || lastTwo > 14)) return 1
  return 2
}

export function createAppI18n (locale) {
  return createI18n({
    legacy: false,
    locale,
    fallbackLocale: 'en',
    messages: { en, pl, de },
    pluralRules: { pl: polishPlural },
  })
}
