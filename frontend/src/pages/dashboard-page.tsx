import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { api } from '@/lib/api'
import { useAuth } from '@/lib/auth'

type StatusCount = { name: string; total: number }

type RecentUnit = {
  id: number
  asset_code: string
  product_name: string | null
  location: string | null
  status: string | null
  warranty_status: string
}

type DashboardResponse = {
  total: number
  statuses: StatusCount[]
  warranties: { expired: number; expiring_90: number }
  recent: RecentUnit[]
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
          <div className="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <article className="rounded-xl border border-line bg-card px-4 py-4">
              <p className="text-sm text-muted">Total units</p>
              <p className="mt-2 text-3xl font-semibold text-ink tabular-nums">{data.total.toLocaleString()}</p>
            </article>
            {data.statuses.map((status) => (
              <article key={status.name} className="rounded-xl border border-line bg-card px-4 py-4">
                <p className="text-sm text-muted">{status.name}</p>
                <p className="mt-2 text-3xl font-semibold text-ink tabular-nums">{status.total.toLocaleString()}</p>
              </article>
            ))}
            <article className="rounded-xl border border-line bg-card px-4 py-4">
              <p className="text-sm text-muted">Expired warranty</p>
              <p className={`mt-2 text-3xl font-semibold tabular-nums ${data.warranties.expired > 0 ? 'text-danger' : 'text-ink'}`}>
                {data.warranties.expired.toLocaleString()}
              </p>
            </article>
            <article className="rounded-xl border border-line bg-card px-4 py-4">
              <p className="text-sm text-muted">Expiring in 90 days</p>
              <p className="mt-2 text-3xl font-semibold text-ink tabular-nums">{data.warranties.expiring_90.toLocaleString()}</p>
            </article>
          </div>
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
