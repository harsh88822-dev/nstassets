import { cva, type VariantProps } from 'class-variance-authority'
import { useEffect, useId, useMemo, useRef, useState } from 'react'
import type { ButtonHTMLAttributes, InputHTMLAttributes, LabelHTMLAttributes, ReactNode, SelectHTMLAttributes, TextareaHTMLAttributes } from 'react'
import { Link } from 'react-router-dom'
import { FloatingPanel, isInsideFloatingPanel } from '@/components/floating-panel'
import { formAlertMessage } from '@/lib/api'
import { cn, focusAdjacentControl } from '@/lib/utils'

const controlClass =
  'w-full rounded-lg border border-line bg-card px-3 text-sm text-ink outline-none transition placeholder:text-muted/80 focus:border-ink focus:ring-2 focus:ring-ink/15 disabled:cursor-not-allowed disabled:bg-paper disabled:text-muted dark:focus:ring-ink/25'

const buttonStyles = cva(
  'inline-flex items-center justify-center gap-2 rounded-lg text-sm font-medium transition disabled:pointer-events-none disabled:opacity-50',
  {
    variants: {
      variant: {
        primary: 'bg-ink text-card hover:bg-ink/85',
        secondary: 'border border-line bg-card text-ink hover:bg-paper',
        danger: 'bg-[#8f2d2d] text-white hover:bg-[#7a2424]',
        ghost: 'text-muted hover:bg-paper hover:text-ink',
      },
      size: {
        md: 'h-11 px-4',
        sm: 'h-9 px-3 text-xs',
        icon: 'h-11 w-11 p-0',
        iconSm: 'h-9 w-9 p-0',
      },
    },
    defaultVariants: { variant: 'primary', size: 'md' },
  },
)

type ButtonProps = ButtonHTMLAttributes<HTMLButtonElement> & VariantProps<typeof buttonStyles>

export function Button({ className, variant, size, ...props }: ButtonProps) {
  return <button className={cn(buttonStyles({ variant, size }), className)} {...props} />
}

export function ButtonLink({
  to,
  className,
  variant,
  size,
  children,
  title,
  'aria-label': ariaLabel,
}: {
  to: string
  className?: string
  children: ReactNode
  title?: string
  'aria-label'?: string
} & VariantProps<typeof buttonStyles>) {
  return (
    <Link to={to} title={title} aria-label={ariaLabel} className={cn(buttonStyles({ variant, size }), className)}>
      {children}
    </Link>
  )
}

export function Input({ className, ...props }: InputHTMLAttributes<HTMLInputElement>) {
  return <input className={cn(controlClass, 'h-11 read-only:bg-paper read-only:text-muted', className)} {...props} />
}

export function Textarea({ className, ...props }: TextareaHTMLAttributes<HTMLTextAreaElement>) {
  return <textarea className={cn(controlClass, 'min-h-24 py-2.5', className)} {...props} />
}

export function Select({ className, children, ...props }: SelectHTMLAttributes<HTMLSelectElement>) {
  return (
    <select
      className={cn(
        controlClass,
        'h-11 appearance-none bg-[length:1rem] bg-[position:right_0.75rem_center] bg-no-repeat pr-10',
        className,
      )}
      style={{
        backgroundImage:
          "url(\"data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' fill='none' stroke='%236f675f' stroke-width='1.8' viewBox='0 0 16 16'%3E%3Cpath d='M4 6l4 4 4-4'/%3E%3C/svg%3E\")",
      }}
      {...props}
    >
      {children}
    </select>
  )
}

export function Label({ className, required, children, ...props }: LabelHTMLAttributes<HTMLLabelElement> & { required?: boolean }) {
  return (
    <label className={cn('mb-1 block text-sm font-medium text-ink', className)} {...props}>
      {children}
      {required && <span className="ml-0.5 text-danger">*</span>}
    </label>
  )
}

export function FieldError({ message }: { message?: string }) {
  if (!message) return null
  return <p className="mt-1 text-sm text-danger">{message}</p>
}

export function Field({
  label,
  htmlFor,
  required,
  error,
  hint,
  wide,
  span,
  children,
}: {
  label?: string
  htmlFor?: string
  required?: boolean
  error?: string
  hint?: string
  wide?: boolean
  span?: 2 | 3
  children: ReactNode
}) {
  return (
    <div
      data-field-error={error ? 'true' : undefined}
      className={cn(
        wide && 'sm:col-span-2 xl:col-span-4',
        span === 2 && 'sm:col-span-2',
        span === 3 && 'xl:col-span-3',
        error && '[&_input]:border-danger [&_input]:focus:border-danger [&_input]:focus:ring-danger/20 [&_button]:border-danger [&_select]:border-danger [&_textarea]:border-danger [&_[data-date-picker]]:border-danger [&_[data-date-picker]]:focus-within:border-danger [&_[data-date-picker]]:focus-within:ring-danger/20',
      )}
    >
      {label && (
        <Label htmlFor={htmlFor} required={required}>
          {label}
        </Label>
      )}
      {children}
      {hint && !error && <p className="mt-1 text-xs leading-5 text-muted">{hint}</p>}
      <FieldError message={error} />
    </div>
  )
}

export function FormAlert({ error }: { error: unknown }) {
  const text = typeof error === 'string' ? error : formAlertMessage(error)
  if (!text) return null
  return (
    <Note tone="danger" role="alert">
      {text}
    </Note>
  )
}

export function FormPage({ title, description, children }: { title: string; description?: string; children: ReactNode }) {
  return (
    <div className="mx-auto w-full max-w-6xl">
      <header className="mb-3">
        <h1 className="text-2xl font-semibold tracking-tight text-ink">{title}</h1>
        {description && <p className="mt-1 max-w-2xl text-sm leading-5 text-muted">{description}</p>}
      </header>
      {children}
    </div>
  )
}

export function FormCard({ children }: { children: ReactNode }) {
  return <div className="space-y-3 rounded-xl border border-line bg-card p-3 shadow-sm sm:p-4">{children}</div>
}

export function FormSection({ id, title, description, children }: { id?: string; title: string; description?: string; children: ReactNode }) {
  return (
    <section id={id}>
      {title && <h2 className={description ? 'mb-0.5 text-sm font-semibold tracking-wide text-ink uppercase' : 'mb-2 text-sm font-semibold tracking-wide text-ink uppercase'}>{title}</h2>}
      {description && <p className="mb-2 text-sm leading-5 text-muted">{description}</p>}
      {children}
    </section>
  )
}

export type ComboOption = { id: number | string; name: string }

export function ComboBox({
  id,
  value,
  options,
  onChange,
  placeholder = 'Select',
  disabled,
  loading,
  required,
  allowClear = true,
  allowCustom = false,
  localFilter = true,
  onSearchChange,
  searchHint,
  onAdvance,
  emptyLabel,
  createLabel,
  onCreate,
  onOpen,
}: {
  id?: string
  value: string
  options: ComboOption[]
  onChange: (value: string) => void
  placeholder?: string
  disabled?: boolean
  loading?: boolean
  required?: boolean
  allowClear?: boolean
  allowCustom?: boolean
  localFilter?: boolean
  onSearchChange?: (query: string) => void
  searchHint?: string
  onAdvance?: () => void
  emptyLabel?: string
  createLabel?: string
  onCreate?: (query: string) => void
  onOpen?: () => void
}) {
  const listId = useId()
  const rootRef = useRef<HTMLDivElement>(null)
  const searchRef = useRef<HTMLInputElement>(null)
  const [open, setOpen] = useState(false)
  const [query, setQuery] = useState('')
  const selected = options.find((option) => String(option.id) === value)
  const customValue = query.trim()
  const canUseCustom = allowCustom && customValue !== '' && !options.some((option) => option.name.toLowerCase() === customValue.toLowerCase())
  const filtered = useMemo(() => {
    if (!localFilter) return options
    const term = query.trim().toLowerCase()
    if (!term) return options
    return options.filter((option) => {
      const name = option.name.toLowerCase()
      const key = String(option.id).toLowerCase()
      return name.includes(term) || key.includes(term)
    })
  }, [options, query, localFilter])

  useEffect(() => {
    if (!onSearchChange) return
    const timer = window.setTimeout(() => onSearchChange(query), 250)
    return () => window.clearTimeout(timer)
  }, [query, onSearchChange])

  useEffect(() => {
    function onPointer(event: MouseEvent) {
      if (rootRef.current?.contains(event.target as Node) || isInsideFloatingPanel(event.target)) return
      setOpen(false)
    }
    function onKey(event: KeyboardEvent) {
      if (event.key === 'Escape') setOpen(false)
    }
    document.addEventListener('mousedown', onPointer)
    document.addEventListener('keydown', onKey)
    return () => {
      document.removeEventListener('mousedown', onPointer)
      document.removeEventListener('keydown', onKey)
    }
  }, [])

  useEffect(() => {
    if (open) searchRef.current?.focus()
  }, [open])

  return (
    <div ref={rootRef} className="relative w-full">
      <input className="sr-only" tabIndex={-1} value={value} required={required} readOnly aria-hidden="true" />
      <button
        id={id}
        type="button"
        disabled={disabled || loading}
        aria-expanded={open}
        aria-controls={listId}
        className="flex h-11 w-full items-center justify-between rounded-lg border border-line bg-card px-3 text-left text-sm text-ink outline-none focus:border-ink focus:ring-2 focus:ring-ink/15 disabled:cursor-not-allowed disabled:bg-paper disabled:text-muted"
        onClick={() => {
          setQuery('')
          setOpen((current) => {
            const next = !current
            if (next) onOpen?.()
            return next
          })
        }}
        onKeyDown={(event) => {
          if (event.key !== 'Tab') return
          event.preventDefault()
          event.stopPropagation()
          setOpen(false)
          if (!event.shiftKey && onAdvance) onAdvance()
          else focusAdjacentControl(event.currentTarget, event.shiftKey)
        }}
      >
        <span className={selected || (allowCustom && value) ? 'truncate' : 'truncate text-muted'}>{loading ? 'Loading…' : selected?.name ?? (allowCustom && value ? value : placeholder)}</span>
        <span className="ml-2 shrink-0 text-muted" aria-hidden="true">▾</span>
      </button>
      <FloatingPanel anchorRef={rootRef} open={open} minWidth={192} className="rounded-lg border border-line bg-card p-2 shadow-lg">
        <div data-tab-skip="">
          <input
            ref={searchRef}
            value={query}
            placeholder="Type to search…"
            type="search"
            enterKeyHint="search"
            className="mb-2 h-10 w-full rounded-md border border-line bg-paper px-3 text-sm text-ink outline-none focus:border-ink"
            onChange={(event) => setQuery(event.target.value)}
            onKeyDown={(event) => {
              if (event.key === 'Tab') {
                event.preventDefault()
                event.stopPropagation()
                if (filtered.length === 1 && query.trim()) onChange(String(filtered[0].id))
                else if (canUseCustom) onChange(customValue)
                setOpen(false)
                const anchor = (id ? document.getElementById(id) : null) ?? rootRef.current?.querySelector('button') ?? null
                window.setTimeout(() => {
                  if (!event.shiftKey && onAdvance) onAdvance()
                  else if (anchor) focusAdjacentControl(anchor, event.shiftKey)
                }, 0)
                return
              }
              if (event.key === 'Enter') {
                event.preventDefault()
                if (filtered.length === 1) {
                  onChange(String(filtered[0].id))
                  setOpen(false)
                  onAdvance?.()
                  return
                }
                if (canUseCustom) {
                  onChange(customValue)
                  setOpen(false)
                  onAdvance?.()
                }
              }
            }}
          />
          {searchHint && <p className="mb-2 px-1 text-xs text-muted">{searchHint}</p>}
          <ul id={listId} role="listbox" className="max-h-48 overflow-auto overscroll-contain sm:max-h-56">
            {allowClear && (
              <li>
                <button type="button" tabIndex={-1} className="w-full rounded-md px-2 py-2.5 text-left text-sm text-muted hover:bg-paper" onClick={() => { onChange(''); setOpen(false); onAdvance?.() }}>
                  {placeholder}
                </button>
              </li>
            )}
            {canUseCustom && (
              <li>
                <button
                  type="button"
                  tabIndex={-1}
                  className="w-full rounded-md px-2 py-2.5 text-left text-sm text-ink hover:bg-paper"
                  onClick={() => {
                    onChange(customValue)
                    setOpen(false)
                    onAdvance?.()
                  }}
                >
                  Use “{customValue}”
                </button>
              </li>
            )}
            {filtered.length === 0 && !canUseCustom && <li className="px-2 py-2.5 text-sm text-muted">{options.length === 0 && !query.trim() ? (emptyLabel ?? 'No matches.') : 'No matches.'}</li>}
            {filtered.map((option) => (
              <li key={String(option.id)}>
                <button
                  type="button"
                  tabIndex={-1}
                  role="option"
                  aria-selected={String(option.id) === value}
                  className={cn(
                    'w-full rounded-md px-2 py-2.5 text-left text-sm text-ink hover:bg-paper',
                    String(option.id) === value && 'bg-paper font-medium',
                  )}
                  onClick={() => {
                    onChange(String(option.id))
                    setOpen(false)
                    onAdvance?.()
                  }}
                >
                  {option.name}
                </button>
              </li>
            ))}
          </ul>
          {onCreate && createLabel && (
            <button
              type="button"
              tabIndex={-1}
              className="mt-2 w-full rounded-md border border-line px-2 py-2.5 text-left text-sm font-medium text-ink hover:bg-paper"
              onClick={() => {
                setOpen(false)
                onCreate(query.trim())
              }}
            >
              {query.trim() ? `Add “${query.trim()}”` : createLabel}
            </button>
          )}
        </div>
      </FloatingPanel>
    </div>
  )
}

export function FormGrid({ children }: { children: ReactNode }) {
  return <div className="grid grid-cols-1 items-start gap-x-3 gap-y-2.5 sm:grid-cols-2 xl:grid-cols-4">{children}</div>
}

export function Note({ children, tone = 'neutral', role }: { children: ReactNode; tone?: 'neutral' | 'danger'; role?: string }) {
  return (
    <p
      role={role}
      className={cn(
        'rounded-lg px-3 py-2.5 text-sm leading-6',
        tone === 'danger' ? 'border border-danger/30 bg-danger/10 text-danger' : 'border border-line bg-paper text-muted',
      )}
    >
      {children}
    </p>
  )
}

export function DetailList({ items }: { items: { label: string; value: ReactNode }[] }) {
  return (
    <dl className="grid grid-cols-1 gap-x-4 gap-y-2.5 sm:grid-cols-2">
      {items.map((item) => (
        <div key={item.label} className={typeof item.value === 'string' && item.value.length > 80 ? 'sm:col-span-2' : undefined}>
          <dt className="text-xs font-medium tracking-wide text-muted uppercase">{item.label}</dt>
          <dd className="mt-1 text-sm break-words text-ink">{item.value === '' || item.value == null ? '—' : item.value}</dd>
        </div>
      ))}
    </dl>
  )
}

export function FormActions({
  primary,
  secondary,
  danger,
  className,
}: {
  primary?: ReactNode
  secondary?: ReactNode
  danger?: ReactNode
  className?: string
}) {
  return (
    <div className={cn('flex flex-col-reverse gap-2 pt-1 sm:flex-row sm:items-center sm:justify-end sm:gap-2', className)}>
      {danger}
      {secondary}
      {primary}
    </div>
  )
}

export function CheckField({ label, ...props }: { label: string } & InputHTMLAttributes<HTMLInputElement>) {
  return (
    <label className="flex min-h-11 items-center gap-3 rounded-lg border border-line bg-paper px-3 text-sm text-ink">
      <input type="checkbox" className="size-4 accent-ink" {...props} />
      {label}
    </label>
  )
}
