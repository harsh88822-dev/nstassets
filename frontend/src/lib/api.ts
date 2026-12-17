import { toast } from 'sonner'

export class ApiError extends Error {
  status: number
  errors: Record<string, string[]>

  constructor(status: number, message: string, errors: Record<string, string[]> = {}) {
    super(message)
    this.status = status
    this.errors = errors
  }
}

export function fieldError(error: unknown, field: string): string | undefined {
  if (error instanceof ApiError) {
    return error.errors[field]?.[0]
  }
  return undefined
}

export function firstFieldError(error: unknown): string | undefined {
  if (!(error instanceof ApiError)) return undefined
  for (const messages of Object.values(error.errors)) {
    if (messages[0]) return messages[0]
  }
  return undefined
}

export function fieldErrorCount(error: unknown): number {
  if (!(error instanceof ApiError)) return 0
  return Object.keys(error.errors).length
}

export function formAlertMessage(error: unknown): string | undefined {
  if (!(error instanceof ApiError)) return undefined
  const first = firstFieldError(error)
  const count = fieldErrorCount(error)
  if (count > 1) return `Please fix ${count} highlighted fields. ${first ?? ''}`.trim()
  if (first) return first
  return error.message || undefined
}

export function validationError(errors: Record<string, string>, message = 'Please fix the highlighted fields.'): ApiError {
  return new ApiError(
    422,
    message,
    Object.fromEntries(Object.entries(errors).map(([field, text]) => [field, [text]])),
  )
}

export function reportFormError(error: unknown, fallback = 'Something went wrong. Try again.'): void {
  if (error instanceof ApiError) {
    toast.error(firstFieldError(error) ?? error.message ?? fallback)
    focusFirstFieldError()
    return
  }
  toast.error(fallback)
}

export function focusFirstFieldError(): void {
  requestAnimationFrame(() => {
    const target = document.querySelector<HTMLElement>('[data-field-error="true"]')
    target?.scrollIntoView({ behavior: 'smooth', block: 'center' })
    const focusable = target?.querySelector<HTMLElement>('input:not([type="hidden"]):not([aria-hidden]), button, select, textarea')
    focusable?.focus()
  })
}

function xsrfToken(): string {
  const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)
  return match ? decodeURIComponent(match[1]) : ''
}

export function apiUrl(path: string): string {
  const base = import.meta.env.BASE_URL.replace(/\/$/, '')
  if (!base) return path
  const normalized = path.startsWith('/') ? path : `/${path}`
  if (normalized === base || normalized.startsWith(`${base}/`)) return normalized
  return `${base}${normalized}`
}

export async function ensureCsrf(): Promise<void> {
  await fetch(apiUrl('/sanctum/csrf-cookie'), { credentials: 'include' })
}

export async function api<T>(path: string, options: RequestInit = {}): Promise<T> {
  const headers = new Headers(options.headers)
  headers.set('Accept', 'application/json')
  if (options.body && !(options.body instanceof FormData) && !headers.has('Content-Type')) {
    headers.set('Content-Type', 'application/json')
  }
  const token = xsrfToken()
  if (token) {
    headers.set('X-XSRF-TOKEN', token)
  }

  const response = await fetch(apiUrl(path), { ...options, headers, credentials: 'include' })
  if (response.status === 204) {
    return undefined as T
  }

  const body = (await response.json().catch(() => ({}))) as {
    message?: string
    errors?: Record<string, string[]>
  }

  if (!response.ok) {
    throw new ApiError(response.status, body.message ?? 'Request failed.', body.errors ?? {})
  }

  return body as T
}
