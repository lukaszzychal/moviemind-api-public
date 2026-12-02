/**
 * Text shown to users for a failed job. The technical message stays in the API response
 * for debugging and is never displayed.
 */
export function jobErrorText (error) {
  if (!error) return null
  if (typeof error === 'string') return error
  return error.user_message || error.message || null
}

/** Generate form prefilled with the request that failed, so the user can try again. */
export function retryRoute (job) {
  if (!job?.slug) return null
  const query = { entity_type: job.entity, slug: job.slug }
  if (job.locale) query.locale = job.locale
  if (job.context_tag) query.context_tag = job.context_tag
  return { name: 'Generate', query }
}
