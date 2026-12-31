import { CalendarDays, ChevronLeft, ChevronRight, X } from 'lucide-react'
import { useEffect, useId, useMemo, useRef, useState } from 'react'
import type { KeyboardEvent } from 'react'
import { FloatingPanel, isInsideFloatingPanel } from '@/components/floating-panel'
import { cn, focusAdjacentControl, formatDateInput, parseDisplayDate, todayIsoDate } from '@/lib/utils'

const WEEKDAYS = ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su']
const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December']

function partsFromIso(iso: string): { year: number; month: number; day: number } | null {
  const match = iso.match(/^(\d{4})-(\d{2})-(\d{2})$/)
  if (!match) return null
  return { year: Number(match[1]), month: Number(match[2]), day: Number(match[3]) }
}

function isoFromParts(year: number, month: number, day: number): string {
  return `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`
}

function daysInMonth(year: number, month: number): number {
  return new Date(year, month, 0).getDate()
}

function startWeekdayMonday(year: number, month: number): number {
  const js = new Date(year, month - 1, 1).getDay()
  return js === 0 ? 6 : js - 1
}

export function DatePicker({
  id,
  value,
  onChange,
  disabled,
  required,
  placeholder = 'dd/mm/yyyy',
  className,
}: {
  id?: string
  value: string
  onChange: (value: string) => void
  disabled?: boolean
  required?: boolean
  placeholder?: string
  className?: string
}) {
  const listId = useId()
  const rootRef = useRef<HTMLDivElement>(null)
  const inputRef = useRef<HTMLInputElement>(null)
  const [open, setOpen] = useState(false)
  const [draft, setDraft] = useState(() => formatDateInput(value))
  const selected = partsFromIso(value)
  const initialMonth = selected ?? partsFromIso(todayIsoDate())!
  const [viewYear, setViewYear] = useState(initialMonth.year)
  const [viewMonth, setViewMonth] = useState(initialMonth.month)

  useEffect(() => {
    setDraft(formatDateInput(value))
  }, [value])

  useEffect(() => {
    if (!open) return
    const next = selected ?? partsFromIso(todayIsoDate())!
    setViewYear(next.year)
    setViewMonth(next.month)
  }, [open, selected?.year, selected?.month, selected?.day])

  useEffect(() => {
    function onPointer(event: MouseEvent) {
      if (rootRef.current?.contains(event.target as Node) || isInsideFloatingPanel(event.target)) return
      setOpen(false)
    }
    function onKey(event: globalThis.KeyboardEvent) {
      if (event.key === 'Escape') setOpen(false)
    }
    document.addEventListener('mousedown', onPointer)
    document.addEventListener('keydown', onKey)
    return () => {
      document.removeEventListener('mousedown', onPointer)
      document.removeEventListener('keydown', onKey)
    }
  }, [])

  const cells = useMemo(() => {
    const leading = startWeekdayMonday(viewYear, viewMonth)
    const total = daysInMonth(viewYear, viewMonth)
    const prevMonth = viewMonth === 1 ? 12 : viewMonth - 1
    const prevYear = viewMonth === 1 ? viewYear - 1 : viewYear
    const previousTotal = daysInMonth(prevYear, prevMonth)
    const nextMonth = viewMonth === 12 ? 1 : viewMonth + 1
    const nextYear = viewMonth === 12 ? viewYear + 1 : viewYear
    const items: { day: number; iso: string; inMonth: boolean }[] = []

    for (let index = leading; index > 0; index -= 1) {
      const day = previousTotal - index + 1
      items.push({ day, iso: isoFromParts(prevYear, prevMonth, day), inMonth: false })
    }

    for (let day = 1; day <= total; day += 1) {
      items.push({ day, iso: isoFromParts(viewYear, viewMonth, day), inMonth: true })
    }

    let nextDay = 1
    while (items.length < 42) {
      items.push({ day: nextDay, iso: isoFromParts(nextYear, nextMonth, nextDay), inMonth: false })
      nextDay += 1
    }

    return items
  }, [viewMonth, viewYear])

  function commitText(next: string) {
    const trimmed = next.trim()
    if (!trimmed) {
      onChange('')
      setDraft('')
      return
    }
    const parsed = parseDisplayDate(trimmed)
    if (parsed) {
      onChange(parsed)
      setDraft(formatDateInput(parsed))
      return
    }
    setDraft(formatDateInput(value))
  }

  function selectIso(iso: string) {
    onChange(iso)
    setDraft(formatDateInput(iso))
    setOpen(false)
    inputRef.current?.focus()
  }

  function shiftMonth(delta: number) {
    const date = new Date(viewYear, viewMonth - 1 + delta, 1)
    setViewYear(date.getFullYear())
    setViewMonth(date.getMonth() + 1)
  }

  function onInputKeyDown(event: KeyboardEvent<HTMLInputElement>) {
    if (event.key === 'Enter') {
      event.preventDefault()
      commitText(draft)
      setOpen(false)
    }
    if (event.key === 'Tab') {
      event.preventDefault()
      event.stopPropagation()
      const from = event.currentTarget
      const backwards = event.shiftKey
      commitText(draft)
      setOpen(false)
      window.setTimeout(() => focusAdjacentControl(from, backwards), 0)
    }
    if (event.key === 'ArrowDown' && !open) {
      event.preventDefault()
      setOpen(true)
    }
  }

  const today = todayIsoDate()
  const currentYear = new Date().getFullYear()
  const yearOptions = useMemo(() => {
    const start = Math.min(currentYear - 40, viewYear - 5, selected?.year ?? currentYear)
    const end = Math.max(currentYear + 40, viewYear + 5, selected?.year ?? currentYear)
    const years: number[] = []
    for (let year = start; year <= end; year += 1) years.push(year)
    return years
  }, [currentYear, selected?.year, viewYear])

  const selectClass =
    'h-9 rounded-md border border-line bg-paper px-2 text-sm font-medium text-ink outline-none transition focus:border-ink focus:ring-2 focus:ring-ink/15'

  return (
    <div ref={rootRef} className={cn('relative w-full', className)}>
      <div
        data-date-picker=""
        className={cn(
          'flex h-11 items-center gap-1 rounded-lg border border-line bg-card px-2 transition focus-within:border-ink focus-within:ring-2 focus-within:ring-ink/15',
          disabled && 'cursor-not-allowed bg-paper text-muted',
          open && 'border-ink ring-2 ring-ink/15',
        )}
      >
        <input
          ref={inputRef}
          id={id}
          type="text"
          size={10}
          inputMode="numeric"
          autoComplete="off"
          spellCheck={false}
          required={required}
          disabled={disabled}
          placeholder={placeholder}
          value={draft}
          aria-expanded={open}
          aria-controls={listId}
          aria-haspopup="dialog"
          className="h-full min-w-0 flex-1 bg-transparent px-1 text-sm text-ink outline-none placeholder:text-muted/80 disabled:cursor-not-allowed"
          onChange={(event) => setDraft(event.target.value)}
          onFocus={() => {
            if (!disabled) setOpen(true)
          }}
          onBlur={() => commitText(draft)}
          onKeyDown={onInputKeyDown}
        />
        {value && !disabled && (
          <button
            type="button"
            tabIndex={-1}
            aria-label="Clear date"
            className="inline-flex size-8 shrink-0 items-center justify-center rounded-md text-muted transition hover:bg-paper hover:text-ink"
            onMouseDown={(event) => event.preventDefault()}
            onClick={() => {
              onChange('')
              setDraft('')
              inputRef.current?.focus()
            }}
          >
            <X className="size-3.5" aria-hidden="true" />
          </button>
        )}
        <button
          type="button"
          tabIndex={-1}
          disabled={disabled}
          aria-label="Open calendar"
          className="inline-flex size-8 shrink-0 items-center justify-center rounded-md text-muted transition hover:bg-paper hover:text-ink disabled:pointer-events-none"
          onMouseDown={(event) => event.preventDefault()}
          onClick={() => {
            if (disabled) return
            setOpen((current) => !current)
            inputRef.current?.focus()
          }}
        >
          <CalendarDays className="size-4" strokeWidth={1.75} aria-hidden="true" />
        </button>
      </div>

      <FloatingPanel
        anchorRef={rootRef}
        open={open && !disabled}
        width={320}
        className="rounded-xl border border-line bg-card p-3 shadow-lg"
      >
        <div
          id={listId}
          role="dialog"
          aria-label="Choose date"
          data-tab-skip=""
        >
          <div className="mb-3 flex items-center gap-1.5">
            <button
              type="button"
              tabIndex={-1}
              aria-label="Previous month"
              className="inline-flex size-8 shrink-0 items-center justify-center rounded-md text-muted transition hover:bg-paper hover:text-ink"
              onMouseDown={(event) => event.preventDefault()}
              onClick={() => shiftMonth(-1)}
            >
              <ChevronLeft className="size-4" aria-hidden="true" />
            </button>
            <label className="sr-only" htmlFor={`${listId}-month`}>
              Month
            </label>
            <select
              id={`${listId}-month`}
              tabIndex={-1}
              value={viewMonth}
              className={cn(selectClass, 'min-w-0 flex-[1.4]')}
              onMouseDown={(event) => event.stopPropagation()}
              onChange={(event) => setViewMonth(Number(event.target.value))}
            >
              {MONTHS.map((month, index) => (
                <option key={month} value={index + 1}>
                  {month}
                </option>
              ))}
            </select>
            <label className="sr-only" htmlFor={`${listId}-year`}>
              Year
            </label>
            <select
              id={`${listId}-year`}
              tabIndex={-1}
              value={viewYear}
              className={cn(selectClass, 'min-w-0 flex-1')}
              onMouseDown={(event) => event.stopPropagation()}
              onChange={(event) => setViewYear(Number(event.target.value))}
            >
              {yearOptions.map((year) => (
                <option key={year} value={year}>
                  {year}
                </option>
              ))}
            </select>
            <button
              type="button"
              tabIndex={-1}
              aria-label="Next month"
              className="inline-flex size-8 shrink-0 items-center justify-center rounded-md text-muted transition hover:bg-paper hover:text-ink"
              onMouseDown={(event) => event.preventDefault()}
              onClick={() => shiftMonth(1)}
            >
              <ChevronRight className="size-4" aria-hidden="true" />
            </button>
          </div>

          <div className="mb-1 grid grid-cols-7 gap-1">
            {WEEKDAYS.map((day) => (
              <div key={day} className="py-1 text-center text-[11px] font-medium tracking-wide text-muted uppercase">
                {day}
              </div>
            ))}
          </div>

          <div className="grid grid-cols-7 gap-1">
            {cells.map((cell) => {
              const isSelected = cell.iso === value
              const isToday = cell.iso === today
              return (
                <button
                  key={cell.iso}
                  type="button"
                  tabIndex={-1}
                  onMouseDown={(event) => event.preventDefault()}
                  onClick={() => selectIso(cell.iso)}
                  className={cn(
                    'inline-flex h-9 items-center justify-center rounded-md text-sm transition',
                    cell.inMonth ? 'text-ink hover:bg-paper' : 'text-muted/45 hover:bg-paper/70',
                    isToday && !isSelected && 'ring-1 ring-ink/25',
                    isSelected && 'bg-ink text-card hover:bg-ink/90',
                  )}
                >
                  {cell.day}
                </button>
              )
            })}
          </div>

          <div className="mt-3 flex items-center justify-between gap-2 border-t border-line pt-3">
            <button
              type="button"
              tabIndex={-1}
              className="rounded-md px-2 py-1.5 text-xs font-medium text-muted transition hover:bg-paper hover:text-ink"
              onMouseDown={(event) => event.preventDefault()}
              onClick={() => {
                onChange('')
                setDraft('')
                setOpen(false)
              }}
            >
              Clear
            </button>
            <button
              type="button"
              tabIndex={-1}
              className="rounded-md px-2 py-1.5 text-xs font-medium text-ink transition hover:bg-paper"
              onMouseDown={(event) => event.preventDefault()}
              onClick={() => selectIso(today)}
            >
              Today
            </button>
          </div>
        </div>
      </FloatingPanel>
    </div>
  )
}
