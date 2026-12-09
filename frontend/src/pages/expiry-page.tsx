import { Eye } from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link, Navigate, useSearchParams } from 'react-router-dom'
import { ActionToolbar, IconActionLink } from '@/components/action-bar'
import { RecordList, StatusPill } from '@/components/record-list'
import { ButtonLink } from '@/components/ui'
import { api } from '@/lib/api'
import { useAuth } from '@/lib/auth'
import { formatDate } from '@/lib/utils'

type ExpiryRow = {
  id: number
  asset_code: string
  product_name: string | null
  serial_number: string | null
  project: string | null
  location: string | null
  status: string | null
  warranty_status: string
  warranty_end: string | null
  days_remaining: number | null
}

type ExpiryResponse = {
  data: ExpiryRow[]
  meta: { current_page: number; last_page: number; total: number }
  summary: { expired: number; expiring: number; days: number; focus: string }
}

function warrantyLabel(status: string): string {
  if (status === 'expired') return 'Expired'
  if (status === 'expiring') return 'Expiring'
  if (status === 'active') return 'In warranty'
  return 'No warranty'
}

function daysLabel(days: number | null): string {
  if (days == null) return '—'
  if (days < 0) return `${Math.abs(days)} day${Math.abs(days) === 1 ? '' : 's'} overdue`
  if (days === 0) return 'Ends today'
  return `${days} day${days === 1 ? '' : 's'} left`
}

export function ExpiryPage() {
  const { can } = useAuth()
  const [params, setParams] = useSearchParams()
  const focus = params.get('focus') === 'expired' || params.get('focus') === 'expiring' ? params.get('focus')! : 'attention'
  const [query, setQuery] = useState(params.get('q') ?? '')
  const [page, setPage] = useState(Number(params.get('page') || 1))
  const [result, setResult] = useState<ExpiryResponse | null>(null)
  const [error, setError] = useState('')

  useEffect(() => {
    let active = true
    const search = new URLSearchParams({
      focus,
      page: String(page),
      per_page: '20',
    })
    if (query.trim()) search.set('search', query.trim())

    api<ExpiryResponse>(`/api/v1/dashboard/expiry?${search}`)
      .then((response) => {
        if (active) {
          setResult(response)
          setError('')
        }
      })
      .catch(() => {
        if (active) {
          setResult(null)
          setError('Expiry list could not be loaded.')
        }
      })

    return () => {
      active = false
    }
  }, [focus, page, query])

  if (!can('dashboard.view')) return <Navigate to="/" replace />

  function setFocus(next: string) {
    const updated = new URLSearchParams(params)
    if (next === 'attention') updated.delete('focus')
    else updated.set('focus', next)
    updated.delete('page')
    setParams(updated)
    setPage(1)
  }

  return (
    <div className="mx-auto max-w-6xl">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
          <h1 className="text-2xl font-semibold tracking-tight text-ink sm:text-3xl">Warranty expiry</h1>
          <p className="mt-1 text-sm text-muted">Units that are already expired or due within 90 days.</p>
        </div>
        <ButtonLink to="/" variant="secondary" size="sm">Back to dashboard</ButtonLink>
      </div>

      {error && <p className="mt-4 text-sm text-danger">{error}</p>}

      {result && (
        <div className="mt-5 grid gap-3 sm:grid-cols-3">
          <button
            type="button"
            onClick={() => setFocus('attention')}
            className={`rounded-xl border px-4 py-3 text-left transition ${focus === 'attention' ? 'border-ink bg-ink text-card' : 'border-line bg-card text-ink hover:bg-paper'}`}
          >
            <p className={`text-sm ${focus === 'attention' ? 'text-card/80' : 'text-muted'}`}>All attention</p>
            <p className="mt-1 text-2xl font-semibold tabular-nums">{(result.summary.expired + result.summary.expiring).toLocaleString()}</p>
          </button>
          <button
            type="button"
            onClick={() => setFocus('expired')}
            className={`rounded-xl border px-4 py-3 text-left transition ${focus === 'expired' ? 'border-danger bg-danger/10 text-danger' : 'border-line bg-card text-ink hover:bg-paper'}`}
          >
            <p className={`text-sm ${focus === 'expired' ? 'text-danger/80' : 'text-muted'}`}>Expired</p>
            <p className="mt-1 text-2xl font-semibold tabular-nums">{result.summary.expired.toLocaleString()}</p>
          </button>
          <button
            type="button"
            onClick={() => setFocus('expiring')}
            className={`rounded-xl border px-4 py-3 text-left transition ${focus === 'expiring' ? 'border-[#8a5a12] bg-[#fff7ed] text-[#8a5a12] dark:bg-[#3a2718]/40' : 'border-line bg-card text-ink hover:bg-paper'}`}
          >
            <p className={`text-sm ${focus === 'expiring' ? 'text-[#8a5a12]/80' : 'text-muted'}`}>Expiring in 90 days</p>
            <p className="mt-1 text-2xl font-semibold tabular-nums">{result.summary.expiring.toLocaleString()}</p>
          </button>
        </div>
      )}

      <div className="mt-6">
        <RecordList
          hideHeader
          title="Warranty expiry"
          summary=""
          query={query}
          onQueryChange={(value) => {
            setPage(1)
            setQuery(value)
          }}
          searchPlaceholder="Search asset ID, product, serial, project, or location"
          empty={query.trim() ? 'No units match this search.' : 'No expired or near-expiry units right now.'}
          loading={!result && !error}
          rows={result?.data ?? []}
          page={page}
          lastPage={result?.meta.last_page ?? 1}
          onPage={setPage}
          rowClassName={(row) => (row.warranty_status === 'expired' ? 'bg-[#fdecec] dark:bg-[#3a1f1f]/40' : row.warranty_status === 'expiring' ? 'bg-[#fff7ed] dark:bg-[#3a2718]/40' : undefined)}
          columns={[
            { key: 'asset_code', label: 'Asset ID', value: (row) => row.asset_code },
            { key: 'product', label: 'Product', value: (row) => row.product_name ?? '—' },
            { key: 'serial', label: 'Serial', value: (row) => row.serial_number ?? '—' },
            { key: 'project', label: 'Project', value: (row) => row.project ?? '—' },
            { key: 'location', label: 'Location', value: (row) => row.location ?? '—' },
            { key: 'warranty_end', label: 'Warranty end', value: (row) => formatDate(row.warranty_end) },
            { key: 'days', label: 'Days', value: (row) => daysLabel(row.days_remaining) },
            { key: 'warranty', label: 'Warranty', value: (row) => <StatusPill value={warrantyLabel(row.warranty_status)} /> },
          ]}
          actions={(row) => (
            can('assets.view') ? (
              <div className="flex justify-end">
                <ActionToolbar>
                  <IconActionLink to={`/assets/${row.id}?view=1`} label="View">
                    <Eye className="size-3.5" strokeWidth={1.75} aria-hidden="true" />
                  </IconActionLink>
                </ActionToolbar>
              </div>
            ) : (
              <span className="text-sm text-muted">—</span>
            )
          )}
        />
      </div>

      {can('reports.view') && (
        <p className="mt-4 text-sm text-muted">
          Need the full report export?{' '}
          <Link className="font-medium text-ink underline-offset-4 hover:underline" to="/reports/warranty?warranty=attention">
            Open warranty report
          </Link>
        </p>
      )}
    </div>
  )
}
