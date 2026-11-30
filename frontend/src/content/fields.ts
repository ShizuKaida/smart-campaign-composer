// Content field helpers for the content editor (D-80). The backend stays the authority on validity and limits; these
// only shape fields, count characters and place placeholders.

import type { EmailFields, RuleProblem, SmsFields } from '@/api/types'

/** The most paragraphs an email may have (D-80). */
export const MAX_PARAGRAPHS = 3

export function placeholder(variable: string): string {
  return `{{${variable}}}`
}

/** Characters as people read them, like the backend counts them: "İ" and "a" are one each (D-80). */
export function characterCount(text: string): number {
  return [...text].length
}

/**
 * Puts a placeholder where the cursor is, replacing any selected text, and returns where the cursor goes next.
 */
export function insertPlaceholder(
  text: string,
  selectionStart: number,
  selectionEnd: number,
  variable: string,
): { text: string; cursor: number } {
  const inserted = placeholder(variable)

  return {
    text: text.slice(0, selectionStart) + inserted + text.slice(selectionEnd),
    cursor: selectionStart + inserted.length,
  }
}

/** SMS fields from anything, such as Claude's partial answer while it streams. */
export function toSmsFields(value: unknown): SmsFields {
  const source = isRecord(value) ? value : {}

  return { text: text(source.text) }
}

/** Email fields from anything, such as Claude's partial answer while it streams. */
export function toEmailFields(value: unknown): EmailFields {
  const source = isRecord(value) ? value : {}

  return {
    subject: text(source.subject),
    preheader: text(source.preheader),
    headline: text(source.headline),
    paragraphs: Array.isArray(source.paragraphs)
      ? source.paragraphs.filter((item): item is string => typeof item === 'string')
      : [],
    button_text: text(source.button_text),
  }
}

export function sameFields(a: SmsFields | EmailFields, b: SmsFields | EmailFields): boolean {
  return JSON.stringify(a) === JSON.stringify(b)
}

/**
 * Problems by the path they point at: `text`, `subject`, `paragraphs[1]`, or `paragraphs` for the list itself.
 */
export function problemsByField(problems: RuleProblem[]): Map<string, RuleProblem[]> {
  const byField = new Map<string, RuleProblem[]>()

  for (const problem of problems) {
    byField.set(problem.path, [...(byField.get(problem.path) ?? []), problem])
  }

  return byField
}

function text(value: unknown): string {
  return typeof value === 'string' ? value : ''
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value)
}
