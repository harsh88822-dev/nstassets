import { AlertTriangle } from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { GlobalSearch } from '@/components/global-search'
import { StatusPill } from '@/components/record-list'
import { api } from '@/lib/api'
import { useAuth } from '@/lib/auth'
import { cn, formatDate } from '@/lib/utils'

type StatusCount = { name: string; total: number }

type RecentUnit = {
  id: number
  asset_code: string
  product_name: string | null
  location: string | null
  status: string | null
  warranty_status: string
  warranty_end?: string | null
}

type ExpiryUnit = RecentUnit & {
  serial_number?: string | null
  project?: string | null
}

type DashboardResponse = {
  total: number
  spare?: number
  statuses: StatusCount[]
  warranties: { expired: number; expiring_90: number; attention: number }
  expiry: ExpiryUnit[]
  recent: RecentUnit[]
  reconciliation?: {
    po_qty: number
    received_qty: number
    missing_qty: number
    additional_qty: number
    customer_owned: number
    nst_owned: number
  } | null
}

function warrantyLabel(status: string): string {
  if (status === 'expired') return 'Expired'
  if (status === 'expiring') return 'Expiring'
  if (status === 'active') return 'In warranty'
  return 'No warranty'
}

export function DashboardPage() {
  const { can } = useAuth()
  const [data, setData] = useState<DashboardResponse | null>(null)
  const [error, setError] = useState('')

  useEffect(() => {
    api<DashboardResponse>('/api/v1/dashboard')
      .then(setData)
      .catch(() => setError('The dashboard could not be loaded.'))
  }, [])

  return (
    <div className="mx-auto max-w-6xl">
      <h1 className="text-2xl font-semibold tracking-tight text-ink sm:text-3xl">Dashboard</h1>
      <p className="mt-1 text-sm text-muted">Units currently in the inventory.</p>
      <GlobalSearch className="mt-5" />
      {error && <p className="mt-4 text-sm text-danger">{error}</p>}
      {!data && !error && (
        <div className="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
          {Array.from({ length: 4 }, (_, index) => (
            <div key={index} className="h-24 animate-pulse rounded-xl bg-line" />
          ))}
        </div>
      )}
      {data && (
        <>
          {(data.warranties.attention > 0 || data.warranties.expired > 0 || data.warranties.expiring_90 > 0) && (
            <Link
              to="/expiry"
              className={cn(
                'mt-5 flex flex-col gap-3 rounded-xl border px-4 py-4 transition sm:flex-row sm:items-center sm:justify-between',
                data.warranties.expired > 0
                  ? 'border-danger/35 bg-[#fdecec] hover:border-danger/55 dark:bg-[#3a1f1f]/40'
                  : 'border-[#8a5a12]/35 bg-[#fff7ed] hover:border-[#8a5a12]/55 dark:bg-[#3a2718]/40',
              )}
            >
              <div className="flex min-w-0 items-start gap-3">
                <span
                  className={cn(
                    'mt-0.5 inline-flex size-9 shrink-0 items-center justify-center rounded-lg',
                    data.warranties.expired > 0 ? 'bg-danger/15 text-danger' : 'bg-[#8a5a12]/15 text-[#8a5a12]',
                  )}
                >
                  <AlertTriangle className="size-4" aria-hidden="true" />
                </span>
                <div className="min-w-0">
                  <p className={cn('font-semibold', data.warranties.expired > 0 ? 'text-danger' : 'text-[#8a5a12]')}>
                    Warranty attention needed
                  </p>
                  <p className="mt-1 text-sm text-ink/80">
                    {data.warranties.expired > 0 && (
                      <>
                        <span className="font-medium text-danger">{data.warranties.expired.toLocaleString()} expired</span>
                        {data.warranties.expiring_90 > 0 ? ' · ' : ''}
                      </>
                    )}
                    {data.warranties.expiring_90 > 0 && (
                      <span className="font-medium text-[#8a5a12]">
                        {data.warranties.expiring_90.toLocaleString()} expiring within 90 days
                      </span>
                    )}
                    . Review and renew these units.
                  </p>
                </div>
              </div>
              <span className="shrink-0 text-sm font-medium text-ink underline-offset-4 sm:pl-4">
                View expiry list →
              </span>
            </Link>
          )}
          {data.reconciliation && (
            <section className="mt-6">
              <div className="flex items-center justify-between gap-3">
                <h2 className="text-sm font-medium text-ink">PO reconciliation</h2>
                <Link to="/reports/po-reconciliation" className="text-sm text-ink underline-offset-4 hover:underline">View report</Link>
              </div>
              <div className="mt-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                {[
                  ['PO quantity', data.reconciliation.po_qty],
                  ['Received', data.reconciliation.received_qty],
                  ['Missing', data.reconciliation.missing_qty],
                  ['Additional', data.reconciliation.additional_qty],
                  ['Customer property', data.reconciliation.customer_owned],
                  ['NST property', data.reconciliation.nst_owned],
                ].map(([label, value]) => (
                  <article key={String(label)} className="rounded-xl border border-line bg-card px-4 py-3">
                    <p className="text-sm text-muted">{label}</p>
                    <p className={`mt-1 text-2xl font-semibold tabular-nums ${label === 'NST property' && Number(value) > 0 ? 'text-[#8a5a12]' : 'text-ink'}`}>{Number(value).toLocaleString()}</p>
                  </article>
                ))}
              </div>
            </section>
          )}
          <div className="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <article className="rounded-xl border border-line bg-card px-4 py-4">
              <p className="text-sm text-muted">Total units</p>
              <p className="mt-2 text-3xl font-semibold text-ink tabular-nums">{data.total.toLocaleString()}</p>
            </article>
            <Link
              to="/assets?usage=spare"
              className="rounded-xl border border-line bg-card px-4 py-4 transition hover:border-ink/20"
            >
              <p className="text-sm text-muted">NST spare</p>
              <p className="mt-2 text-3xl font-semibold text-ink tabular-nums">{(data.spare ?? 0).toLocaleString()}</p>
              <p className="mt-2 text-xs font-medium text-ink/70">View spare locations →</p>
            </Link>
            {data.statuses.map((status) => (
              <article key={status.name} className="rounded-xl border border-line bg-card px-4 py-4">
                <p className="text-sm text-muted">{status.name}</p>
                <p className="mt-2 text-3xl font-semibold text-ink tabular-nums">{status.total.toLocaleString()}</p>
              </article>
            ))}
            <Link
              to="/expiry?focus=expired"
              className="rounded-xl border border-line bg-card px-4 py-4 transition hover:border-danger/40 hover:bg-[#fdecec]/60 dark:hover:bg-[#3a1f1f]/30"
            >
              <p className="text-sm text-muted">Expired warranty</p>
              <p className={`mt-2 text-3xl font-semibold tabular-nums ${data.warranties.expired > 0 ? 'text-danger' : 'text-ink'}`}>
                {data.warranties.expired.toLocaleString()}
              </p>
              <p className="mt-2 text-xs font-medium text-ink/70">View full list →</p>
            </Link>
            <Link
              to="/expiry?focus=expiring"
              className="rounded-xl border border-line bg-card px-4 py-4 transition hover:border-[#8a5a12]/40 hover:bg-[#fff7ed]/70 dark:hover:bg-[#3a2718]/30"
            >
              <p className="text-sm text-muted">Expiring in 90 days</p>
              <p className="mt-2 text-3xl font-semibold text-ink tabular-nums">{data.warranties.expiring_90.toLocaleString()}</p>
              <p className="mt-2 text-xs font-medium text-ink/70">View full list →</p>
            </Link>
          </div>

          <section className="mt-8 overflow-hidden rounded-xl border border-line bg-card">
            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-line px-4 py-3">
              <div>
                <h2 className="text-sm font-medium text-ink">Expired and near expiry</h2>
                <p className="text-sm text-muted">
                  {(data.warranties.attention ?? data.warranties.expired + data.warranties.expiring_90).toLocaleString()} unit
                  {(data.warranties.attention ?? data.warranties.expired + data.warranties.expiring_90) === 1 ? '' : 's'} need attention
                </p>
              </div>
              <Link className="text-sm font-medium text-ink underline-offset-4 hover:underline" to="/expiry">
                View all
              </Link>
            </div>
            {data.expiry.length === 0 ? (
              <p className="px-4 py-8 text-sm text-muted">No units are expired or due within 90 days.</p>
            ) : (
              <ul className="divide-y divide-line">
                {data.expiry.map((unit) => (
                  <li
                    key={unit.id}
                    className={`flex flex-col gap-2 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:gap-4 ${
                      unit.warranty_status === 'expired'
                        ? 'bg-[#fdecec]/70 dark:bg-[#3a1f1f]/30'
                        : 'bg-[#fff7ed]/70 dark:bg-[#3a2718]/25'
                    }`}
                  >
                    <div className="min-w-0">
                      <Link className="font-medium text-ink underline-offset-4 hover:underline" to={`/assets/${unit.id}?view=1`}>
                        {unit.asset_code}
                      </Link>
                      <p className="truncate text-sm text-muted">
                        {unit.product_name ?? 'No product'}
                        {' · '}
                        {unit.location ?? 'No location'}
                        {unit.warranty_end ? ` · ends ${formatDate(unit.warranty_end)}` : ''}
                      </p>
                    </div>
                    <StatusPill value={warrantyLabel(unit.warranty_status)} />
                  </li>
                ))}
              </ul>
            )}
          </section>

          <section className="mt-8 overflow-hidden rounded-xl border border-line bg-card">
            <div className="flex items-center justify-between gap-3 border-b border-line px-4 py-3">
              <h2 className="text-sm font-medium text-ink">Recent units</h2>
              {can('assets.view') && (
                <Link className="text-sm font-medium text-ink underline-offset-4 hover:underline" to="/assets">
                  All units
                </Link>
              )}
            </div>
            {data.recent.length === 0 ? (
              <p className="px-4 py-8 text-sm text-muted">
                No units yet.
                {can('assets.create') && (
                  <>
                    {' '}
                    <Link className="font-medium text-ink underline-offset-4 hover:underline" to="/assets/new">
                      Add a unit
                    </Link>
                    .
                  </>
                )}
              </p>
            ) : (
              <ul className="divide-y divide-line">
                {data.recent.map((unit) => (
                  <li key={unit.id} className="flex flex-col gap-1 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:gap-4">
                    <div className="min-w-0">
                      <Link className="font-medium text-ink underline-offset-4 hover:underline" to={`/assets/${unit.id}?view=1`}>
                        {unit.asset_code}
                      </Link>
                      <p className="truncate text-sm text-muted">
                        {unit.product_name ?? 'No product'}
                        {' · '}
                        {unit.location ?? 'No location'}
                      </p>
                    </div>
                    <p className="shrink-0 text-sm text-muted">
                      {unit.status ?? 'No status'}
                      {' · '}
                      <span className={unit.warranty_status === 'expired' ? 'text-danger' : undefined}>
                        {warrantyLabel(unit.warranty_status)}
                      </span>
                    </p>
                  </li>
                ))}
              </ul>
            )}
          </section>
        </>
      )}
    </div>
  )
}
