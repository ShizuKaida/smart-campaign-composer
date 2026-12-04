// Turns segment rule nodes into plain Turkish sentences for the rule cards (D-67). Texts come from tr.ts (D-56).

import type {
  AttributeCondition,
  Condition,
  EventCondition,
  GroupMatch,
  ProductFilters,
  SequenceCondition,
} from '@/api/types'
import { formatText } from '@/locale/messages'
import { tr } from '@/locale/tr'

const numberFormat = new Intl.NumberFormat('tr-TR')

export function describeGroup(match: GroupMatch): string {
  return tr.describe.group[match]
}

export function describeCondition(condition: Condition): string {
  switch (condition.type) {
    case 'attribute':
      return describeAttribute(condition)
    case 'event':
      return describeEvent(condition)
    case 'sequence':
      return describeSequence(condition)
  }
}

function describeAttribute(condition: AttributeCondition): string {
  const field = tr.catalog.attributes[condition.field] ?? condition.field
  const template = tr.describe.attribute[condition.op]
  const value = condition.value

  if (condition.op === 'between' && Array.isArray(value)) {
    return formatText(template, { field, min: format(value[0]), max: format(value[1]) })
  }

  if (Array.isArray(value)) {
    const names = tr.catalog.attributeValues[condition.field] ?? {}
    return formatText(template, {
      field,
      values: value.map((item) => names[String(item)] ?? format(item)).join(', '),
    })
  }

  return formatText(template, { field, value: format(value) })
}

function describeEvent(condition: EventCondition): string {
  const days = condition.within_days
  const event = tr.describe.eventNouns[condition.event]
  let sentence: string

  if (condition.aggregate === 'total_amount') {
    const comparison = formatText(tr.describe.comparison[condition.op], {
      value: format(condition.value),
    })
    sentence = formatText(tr.describe.event.total, { days, comparison })
  } else if (condition.op === 'eq' && condition.value === 0) {
    sentence = formatText(tr.describe.event.none, { days, event })
  } else if (
    (condition.op === 'gte' && condition.value === 1) ||
    (condition.op === 'gt' && condition.value === 0)
  ) {
    sentence = formatText(tr.describe.event.some, { days, event })
  } else {
    const comparison = formatText(tr.describe.comparison[condition.op], {
      value: format(condition.value),
    })
    sentence = formatText(tr.describe.event.count, { days, event, comparison })
  }

  return withFilters(sentence, condition.filters)
}

function describeSequence(condition: SequenceCondition): string {
  const { first, not_followed_by: followUp } = condition
  const followUpTexts = followUp.same_product
    ? tr.describe.sequence.notFollowedBySameProduct
    : tr.describe.sequence.notFollowedBy

  let followUpText: string = followUpTexts[followUp.event]

  if (followUp.within_days !== undefined) {
    followUpText += ' ' + formatText(tr.describe.sequence.within, { days: followUp.within_days })
  }

  return formatText(tr.describe.sequence.template, {
    days: first.within_days,
    first: withFilters(tr.describe.sequence.first[first.event], first.filters),
    followUp: followUpText,
  })
}

function withFilters(text: string, filters: ProductFilters | undefined): string {
  const parts: string[] = []

  if (filters?.categories?.length) {
    const categories = filters.categories
      .map((category) => tr.catalog.categories[category] ?? category)
      .join(', ')
    parts.push(formatText(tr.describe.filters.categories, { categories }))
  }

  if (filters?.product_ids?.length) {
    parts.push(formatText(tr.describe.filters.products, { count: filters.product_ids.length }))
  }

  return parts.length === 0 ? text : `${text} ${parts.join(' ')}`
}

function format(value: number | string | undefined): string {
  return typeof value === 'number' ? numberFormat.format(value) : String(value ?? '')
}
