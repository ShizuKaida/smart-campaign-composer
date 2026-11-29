import { tr } from './tr'

/** Fills {name} placeholders. Unknown placeholders are left as they are, so a missing param is visible. */
export function formatText(template: string, params: Record<string, unknown> = {}): string {
  return template.replace(/\{(\w+)\}/g, (match, name: string) =>
    name in params && params[name] !== null && params[name] !== undefined
      ? String(params[name])
      : match,
  )
}

/** The Turkish message for an error code from the backend or the HTTP layer (D-56). */
export function errorMessage(code: string, params: Record<string, unknown> = {}): string {
  const template = tr.errors[code]

  if (template === undefined) {
    return formatText(tr.unknownError, { code })
  }

  if (code === 'llm_unavailable') {
    const reason = String(params.reason ?? '')
    return formatText(template, { reason: tr.llmUnavailableReasons[reason] ?? reason })
  }

  return formatText(template, params)
}
