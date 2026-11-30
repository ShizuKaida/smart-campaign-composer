import { formatText } from '@/locale/messages'
import { tr } from '@/locale/tr'

/** The label of a content field from a problem path such as `subject` or `paragraphs[1]`. */
export function fieldLabel(path: string): string {
  const paragraph = path.match(/^paragraphs\[(\d+)\]/)

  if (paragraph !== null) {
    return formatText(tr.contentStep.fields.paragraph!, { index: Number(paragraph[1]) + 1 })
  }

  return tr.contentStep.fields[path] ?? path
}
