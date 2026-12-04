// Send times are Turkey wall-clock times: UTC+03:00 all year, no daylight saving (D-84).

const TURKEY_OFFSET = '+03:00'

/**
 * A picked date-time (`YYYY-MM-DDTHH:mm`, seconds optional, a space instead of `T` accepted) as the ISO 8601 string
 * the backend expects, whatever the browser's own timezone is.
 */
export function toTurkeyIso(local: string): string {
  const match = local.trim().match(/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2})/)

  if (match === null) {
    throw new Error(`Not a date-time: ${local}`)
  }

  return `${match[1]}T${match[2]}:00${TURKEY_OFFSET}`
}

/** The wall-clock part of a string made by toTurkeyIso(), for the date picker; empty when there is none. */
export function fromTurkeyIso(iso: string | undefined): string {
  return iso === undefined ? '' : iso.slice(0, 19)
}

/** Today's date in Turkey as `YYYY-MM-DD`. */
export function turkeyToday(now: Date): string {
  return new Date(now.getTime() + 3 * 3600 * 1000).toISOString().slice(0, 10)
}

/** Whether a day picked in the date picker (its local calendar day) lies before today in Turkey. */
export function isPastTurkeyDay(day: Date, now: Date): boolean {
  const picked = [day.getFullYear(), day.getMonth() + 1, day.getDate()]
    .map((part, index) => String(part).padStart(index === 0 ? 4 : 2, '0'))
    .join('-')

  return picked < turkeyToday(now)
}

/** A moment from the backend as text in the given timezone, e.g. `1 Ara 2026 09:00`. */
export function formatTurkeyTime(iso: string, timeZone: string): string {
  return new Intl.DateTimeFormat('tr-TR', {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone,
  }).format(new Date(iso))
}

/** "4 Ara 2026 19:35 → 19:36"; the end repeats the date only when it falls on another day. */
export function formatTurkeyRange(startIso: string, endIso: string, timeZone: string): string {
  const day = new Intl.DateTimeFormat('tr-TR', { dateStyle: 'medium', timeZone })
  const time = new Intl.DateTimeFormat('tr-TR', { timeStyle: 'short', timeZone })
  const start = new Date(startIso)
  const end = new Date(endIso)
  const endText =
    day.format(start) === day.format(end) ? time.format(end) : formatTurkeyTime(endIso, timeZone)

  return `${formatTurkeyTime(startIso, timeZone)} → ${endText}`
}
