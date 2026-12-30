import { Search, X } from 'lucide-react'
import { useEffect, useId, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { api } from '@/lib/api'
import { cn } from '@/lib/utils'

type SearchItem = {
  id: number
  title: string
  subtitle: string
  href: string
  badge: string
}

type SearchGroup = {
  key: string
  label: string
  items: SearchItem[]
}

type SearchResult = {
  query: string
  total: number
  groups: SearchGroup[]
}

export function GlobalSearch({ className }: { className?: string }) {
  const inputId = useId()
  const rootRef = useRef<HTMLDivElement>(null)
  const [query, setQuery] = useState('')
  const [open, setOpen] = useState(false)
  const [loading, setLoading] = useState(false)
  const [result, setResult] = useState<SearchResult | null>(null)
  const [error, setError] = useState('')

  useEffect(() => {
    function onPointer(event: MouseEvent) {
      if (!rootRef.current?.contains(event.target as Node)) setOpen(false)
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
    const term = query.trim()
    if (term.length < 2) {
      setResult(null)
      setError('')
      setLoading(false)
      return
    }

    let active = true
    setLoading(true)
    setError('')
    const timer = window.setTimeout(() => {
      api<{ data: SearchResult }>(`/api/v1/dashboard/search?q=${encodeURIComponent(term)}`)
        .then((response) => {
          if (!active) return
          setResult(response.data)
          setOpen(true)
        })
        .catch(() => {
          if (!active) return
          setResult(null)
          setError('Search could not be completed.')
          setOpen(true)
        })
        .finally(() => {
          if (active) setLoading(false)
        })
    }, 280)

    return () => {
      active = false
      window.clearTimeout(timer)
    }
  }, [query])

  const showPanel = open && query.trim().length >= 2

  return (
    <div ref={rootRef} className={cn('relative', className)}>
      <label htmlFor={inputId} className="sr-only">
        Global search
      </label>
      <div
        className={cn(
          'flex h-12 items-center gap-2 rounded-xl border border-line bg-card px-3 shadow-sm transition focus-within:border-ink focus-within:ring-2 focus-within:ring-ink/15',
          showPanel && 'border-ink ring-2 ring-ink/15',
        )}
      >
        <Search className="size-4 shrink-0 text-muted" aria-hidden="true" />
        <input
          id={inputId}
          type="search"
          value={query}
          placeholder="Search assets, products, projects, serials, customers, end customers, customer POs…"
          className="h-full min-w-0 flex-1 bg-transparent text-sm text-ink outline-none placeholder:text-muted/80"
          autoComplete="off"
          onChange={(event) => {
            setQuery(event.target.value)
            setOpen(true)
          }}
          onFocus={() => {
            if (query.trim().length >= 2) setOpen(true)
          }}
        />
        {query && (
          <button
            type="button"
            aria-label="Clear search"
            className="inline-flex size-8 items-center justify-center rounded-md text-muted transition hover:bg-paper hover:text-ink"
            onClick={() => {
              setQuery('')
              setResult(null)
              setError('')
              setOpen(false)
            }}
          >
            <X className="size-3.5" aria-hidden="true" />
          </button>
        )}
      </div>

      {showPanel && (
        <div className="absolute z-40 mt-2 max-h-[min(28rem,70vh)] w-full overflow-auto rounded-xl border border-line bg-card shadow-lg">
          {loading && <p className="px-4 py-6 text-sm text-muted">Searching…</p>}
          {!loading && error && <p className="px-4 py-6 text-sm text-danger">{error}</p>}
          {!loading && !error && result && result.total === 0 && (
            <p className="px-4 py-6 text-sm text-muted">No matches for “{result.query}”.</p>
          )}
          {!loading && !error && result && result.groups.map((group) => (
            <section key={group.key} className="border-b border-line last:border-0">
              <div className="sticky top-0 bg-paper/95 px-4 py-2 backdrop-blur">
                <p className="text-xs font-semibold tracking-wide text-muted uppercase">{group.label}</p>
              </div>
              <ul>
                {group.items.map((item) => (
                  <li key={`${group.key}-${item.id}`}>
                    <Link
                      to={item.href}
                      className="flex items-start justify-between gap-3 px-4 py-3 transition hover:bg-paper"
                      onClick={() => setOpen(false)}
                    >
                      <div className="min-w-0">
                        <p className="truncate font-medium text-ink">{item.title}</p>
                        {item.subtitle && <p className="truncate text-sm text-muted">{item.subtitle}</p>}
                      </div>
                      <span className="shrink-0 rounded-full bg-ink/8 px-2 py-0.5 text-[11px] font-medium text-ink">
                        {item.badge}
                      </span>
                    </Link>
                  </li>
                ))}
              </ul>
            </section>
          ))}
          {!loading && !error && result && result.total > 0 && (
            <p className="border-t border-line px-4 py-2.5 text-xs text-muted">
              Showing {result.total} result{result.total === 1 ? '' : 's'} across {result.groups.length} section
              {result.groups.length === 1 ? '' : 's'}
            </p>
          )}
        </div>
      )}
    </div>
  )
}
