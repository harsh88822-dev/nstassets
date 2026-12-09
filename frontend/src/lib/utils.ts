import { clsx, type ClassValue } from 'clsx'
import { twMerge } from 'tailwind-merge'

export function cn(...inputs: ClassValue[]) {
  return twMerge(clsx(inputs))
}

/** Display dates as dd/mm/yyyy. Accepts Y-m-d or datetime strings from the API. */
export function formatDate(value: string | null | undefined): string {
  if (value == null || value === '') return '—'
  const match = String(value).trim().match(/^(\d{4})-(\d{2})-(\d{2})/)
  if (!match) return String(value)
  return `${match[3]}/${match[2]}/${match[1]}`
}

/** Format an ISO date for editable inputs (empty string when blank). */
export function formatDateInput(value: string | null | undefined): string {
  if (value == null || value === '') return ''
  const formatted = formatDate(value)
  return formatted === '—' ? '' : formatted
}

/** Parse dd/mm/yyyy (or d/m/yyyy) into Y-m-d. Returns null when invalid. */
export function parseDisplayDate(input: string): string | null {
  const trimmed = input.trim()
  if (!trimmed) return null

  const iso = trimmed.match(/^(\d{4})-(\d{2})-(\d{2})$/)
  if (iso) {
    return isValidIsoDate(iso[1], iso[2], iso[3]) ? trimmed : null
  }

  const display = trimmed.match(/^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$/)
  if (!display) return null

  const day = display[1].padStart(2, '0')
  const month = display[2].padStart(2, '0')
  const year = display[3]
  return isValidIsoDate(year, month, day) ? `${year}-${month}-${day}` : null
}

function isValidIsoDate(year: string, month: string, day: string): boolean {
  const y = Number(year)
  const m = Number(month)
  const d = Number(day)
  if (!y || m < 1 || m > 12 || d < 1 || d > 31) return false
  const date = new Date(Date.UTC(y, m - 1, d))
  return date.getUTCFullYear() === y && date.getUTCMonth() === m - 1 && date.getUTCDate() === d
}

export function todayIsoDate(): string {
  const now = new Date()
  const y = now.getFullYear()
  const m = String(now.getMonth() + 1).padStart(2, '0')
  const d = String(now.getDate()).padStart(2, '0')
  return `${y}-${m}-${d}`
}

/** Display datetimes as dd/mm/yyyy HH:mm. */
export function formatDateTime(value: string | null | undefined): string {
  if (value == null || value === '') return '—'
  const match = String(value).trim().match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/)
  if (!match) return String(value)
  const date = `${match[3]}/${match[2]}/${match[1]}`
  if (match[4] != null && match[5] != null) return `${date} ${match[4]}:${match[5]}`
  return date
}

export function looksLikeDateValue(value: string | number | null | undefined): boolean {
  if (value == null || value === '') return false
  return /^\d{4}-\d{2}-\d{2}/.test(String(value).trim())
}

export function looksLikeDateKey(key: string): boolean {
  return /(_date|_at|date)$/i.test(key) || key === 'when' || key === 'rma_date'
}
