export const LIMA_TIMEZONE = 'America/Lima'
export const LIMA_LOCALE = 'es-PE'

const PRE_FORMATTED_DATE = /^\d{2}\/\d{2}\/\d{4}$/
const PRE_FORMATTED_DATETIME = /^\d{2}\/\d{2}\/\d{4}\s\d{2}:\d{2}$/
const ISO_DATE_ONLY = /^(\d{4})-(\d{2})-(\d{2})$/

function formatParts(date, { dateOnly = false } = {}) {
  const parts = new Intl.DateTimeFormat(LIMA_LOCALE, {
    timeZone: LIMA_TIMEZONE,
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    ...(dateOnly ? {} : { hour: '2-digit', minute: '2-digit', hour12: false }),
  }).formatToParts(date)

  const get = (type) => parts.find((p) => p.type === type)?.value ?? ''
  const dateStr = `${get('day')}/${get('month')}/${get('year')}`
  if (dateOnly) return dateStr
  return `${dateStr} ${get('hour')}:${get('minute')}`
}

export function parseApiDate(value) {
  if (value == null || value === '') return null
  const raw = String(value).trim()
  if (PRE_FORMATTED_DATETIME.test(raw) || PRE_FORMATTED_DATE.test(raw)) return raw
  const d = new Date(raw.includes('T') ? raw : `${raw}T12:00:00`)
  return Number.isNaN(d.getTime()) ? null : d
}

export function formatDateTimeLima(value) {
  if (value == null || value === '') return '—'
  const raw = String(value).trim()
  if (PRE_FORMATTED_DATETIME.test(raw)) return raw
  if (PRE_FORMATTED_DATE.test(raw)) return `${raw} 00:00`

  const isoDate = ISO_DATE_ONLY.exec(raw)
  if (isoDate) return `${isoDate[3]}/${isoDate[2]}/${isoDate[1]} 00:00`

  const parsed = parseApiDate(value)
  if (parsed == null) return raw
  if (typeof parsed === 'string') return parsed.includes(':') ? parsed : `${parsed} 00:00`
  return formatParts(parsed)
}

export function formatDateLima(value) {
  if (value == null || value === '') return '—'
  const raw = String(value).trim()
  if (PRE_FORMATTED_DATE.test(raw)) return raw
  if (PRE_FORMATTED_DATETIME.test(raw)) return raw.split(' ')[0]

  const isoDate = ISO_DATE_ONLY.exec(raw)
  if (isoDate) return `${isoDate[3]}/${isoDate[2]}/${isoDate[1]}`

  const parsed = parseApiDate(value)
  if (parsed == null) return raw
  if (typeof parsed === 'string') return parsed.split(' ')[0]
  return formatParts(parsed, { dateOnly: true })
}

export function todayLimaDateString() {
  const now = new Date()
  return new Intl.DateTimeFormat('en-CA', {
    timeZone: LIMA_TIMEZONE,
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).format(now)
}

export function currentLimaMonthYear() {
  const now = new Date()
  return {
    year: Number(new Intl.DateTimeFormat('en-US', { timeZone: LIMA_TIMEZONE, year: 'numeric' }).format(now)),
    month: Number(new Intl.DateTimeFormat('en-US', { timeZone: LIMA_TIMEZONE, month: 'numeric' }).format(now)),
  }
}

export function monthBoundsLima(year, month) {
  const lastDay = new Date(year, month, 0).getDate()

  return {
    inicio: `${year}-${String(month).padStart(2, '0')}-01`,
    fin: `${year}-${String(month).padStart(2, '0')}-${String(lastDay).padStart(2, '0')}`,
  }
}

export function currentMonthBoundsLima() {
  const { year, month } = currentLimaMonthYear()
  return monthBoundsLima(year, month)
}

export function formatMonthYearLima(year, month) {
  const label = new Intl.DateTimeFormat(LIMA_LOCALE, {
    timeZone: LIMA_TIMEZONE,
    month: 'long',
    year: 'numeric',
  }).format(new Date(year, month - 1, 15))

  return label.charAt(0).toUpperCase() + label.slice(1)
}

export function formatTimeLima(value) {
  if (value == null || value === '') return '—'
  const raw = String(value).trim()
  if (PRE_FORMATTED_DATETIME.test(raw)) return raw.split(' ')[1]

  const parsed = parseApiDate(value)
  if (parsed == null || typeof parsed === 'string') return '—'

  const parts = new Intl.DateTimeFormat(LIMA_LOCALE, {
    timeZone: LIMA_TIMEZONE,
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
  }).formatToParts(parsed)

  const get = (type) => parts.find((p) => p.type === type)?.value ?? ''
  return `${get('hour')}:${get('minute')}`
}
