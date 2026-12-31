import { useEffect, useState } from 'react'
import { Navigate } from 'react-router-dom'
import { toast } from 'sonner'
import { Button, ComboBox, Input } from '@/components/ui'
import { api } from '@/lib/api'
import { useAuth } from '@/lib/auth'
import { formatDateTime } from '@/lib/utils'

type ActivityRow = {
  id: number
  action: string
  module: string
  record_id: number | null
  created_at: string | null
  user: { id: number; name: string; email: string } | null
}

type Page = {
  data: ActivityRow[]
  meta: { current_page: number; last_page: number; total: number }
}

function labelAction(action: string): string {
  return action.replaceAll('_', ' ')
}

function moduleLabel(module: string): string {
  return module === 'po-assets' ? 'Incoming Assets' : module
}

export function ActivityPage() {
  const { can } = useAuth()
  const [page, setPage] = useState(1)
  const [module, setModule] = useState('')
  const [search, setSearch] = useState('')
  const [appliedSearch, setAppliedSearch] = useState('')
  const [result, setResult] = useState<Page | null>(null)
  const [pending, setPending] = useState(false)

  useEffect(() => {
    if (!can('activity.view')) return
    let active = true
    setPending(true)
    const params = new URLSearchParams({ page: String(page) })
    if (module) params.set('module', module)
    if (appliedSearch) params.set('search', appliedSearch)
    api<Page>(`/api/v1/activity?${params}`)
      .then((response) => {
        if (active) setResult(response)
      })
      .catch(() => {
        if (active) toast.error('Activity could not be loaded.')
      })
      .finally(() => {
        if (active) setPending(false)
      })
    return () => {
      active = false
    }
  }, [page, module, appliedSearch, can])

  if (!can('activity.view')) return <Navigate to="/" replace />

  return (
    <div className="mx-auto max-w-6xl">
      <h1 className="text-2xl font-semibold tracking-tight text-ink sm:text-3xl">Activity</h1>
      <p className="mt-1 text-sm text-muted">See who added or changed projects, assets, and other records.</p>

      <div className="mt-6 flex flex-col gap-3 rounded-xl border border-line bg-card p-4 sm:flex-row sm:flex-wrap sm:items-end">
        <label className="grid min-w-[12rem] flex-1 gap-1 text-sm">
          <span className="text-muted">Search user or module</span>
          <Input
            value={search}
            placeholder="Name, email, or module"
            onChange={(event) => setSearch(event.target.value)}
            onKeyDown={(event) => {
              if (event.key === 'Enter') {
                setPage(1)
                setAppliedSearch(search.trim())
              }
            }}
          />
        </label>
        <label className="grid min-w-[12rem] gap-1 text-sm">
          <span className="text-muted">Module</span>
          <ComboBox
            value={module}
            placeholder="All modules"
            options={[
              { id: 'projects', name: 'Projects' },
              { id: 'categories', name: 'Categories' },
              { id: 'products', name: 'Products' },
              { id: 'assets', name: 'Assets' },
              { id: 'saas', name: 'SAAS' },
              { id: 'customer-pos', name: 'Customer PO' },
              { id: 'po-assets', name: 'Incoming Assets' },
              { id: 'locations', name: 'Locations' },
              { id: 'customers', name: 'Customers' },
              { id: 'end-customers', name: 'End Customers' },
              { id: 'contracts', name: 'Contracts' },
              { id: 'users', name: 'Users' },
              { id: 'auth', name: 'Auth' },
              { id: 'profile', name: 'Profile' },
              { id: 'rma', name: 'RMA' },
            ]}
            onChange={(value) => {
              setModule(value)
              setPage(1)
            }}
          />
        </label>
        <Button
          type="button"
          variant="secondary"
          onClick={() => {
            setPage(1)
            setAppliedSearch(search.trim())
          }}
        >
          Search
        </Button>
      </div>

      <section className="mt-6 overflow-hidden rounded-xl border border-line bg-card">
        {pending && <p className="px-4 py-8 text-sm text-muted">Loading…</p>}
        {!pending && result && result.data.length === 0 && <p className="px-4 py-8 text-sm text-muted">No activity yet.</p>}
        {!pending && result && result.data.length > 0 && (
          <>
            <ul className="divide-y divide-line md:hidden">
              {result.data.map((row) => (
                <li key={row.id} className="px-4 py-3">
                  <p className="font-medium text-ink">{row.user?.name ?? 'Unknown user'}</p>
                  <p className="mt-1 text-sm capitalize text-muted">
                    {labelAction(row.action)} · {moduleLabel(row.module)}
                    {row.record_id ? ` #${row.record_id}` : ''}
                  </p>
                  <p className="mt-1 text-xs text-muted">{formatDateTime(row.created_at)}</p>
                </li>
              ))}
            </ul>
            <div className="hidden overflow-x-auto md:block">
              <table className="min-w-full text-left text-sm">
                <thead className="border-b border-line bg-paper/60 text-muted">
                  <tr>
                    <th className="px-4 py-3 font-medium">When</th>
                    <th className="px-4 py-3 font-medium">User</th>
                    <th className="px-4 py-3 font-medium">Action</th>
                    <th className="px-4 py-3 font-medium">Module</th>
                    <th className="px-4 py-3 font-medium">Record</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-line">
                  {result.data.map((row) => (
                    <tr key={row.id} className="text-ink">
                      <td className="whitespace-nowrap px-4 py-3">{formatDateTime(row.created_at)}</td>
                      <td className="px-4 py-3">
                        <div>{row.user?.name ?? 'Unknown user'}</div>
                        <div className="text-xs text-muted">{row.user?.email}</div>
                      </td>
                      <td className="px-4 py-3 capitalize">{labelAction(row.action)}</td>
                      <td className="px-4 py-3">{moduleLabel(row.module)}</td>
                      <td className="px-4 py-3">{row.record_id ?? '—'}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </>
        )}
        {result && result.meta.last_page > 1 && (
          <div className="flex items-center justify-between border-t border-line px-4 py-3">
            <Button type="button" variant="secondary" size="sm" disabled={page <= 1} onClick={() => setPage((current) => Math.max(1, current - 1))}>
              Previous
            </Button>
            <p className="text-sm text-muted">
              Page {result.meta.current_page} of {result.meta.last_page}
            </p>
            <Button type="button" variant="secondary" size="sm" disabled={page >= result.meta.last_page} onClick={() => setPage((current) => current + 1)}>
              Next
            </Button>
          </div>
        )}
      </section>
    </div>
  )
}
