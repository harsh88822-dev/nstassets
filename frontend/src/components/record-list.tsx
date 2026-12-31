import type { ReactNode } from 'react'
import { RecordActionBar } from '@/components/action-bar'
import { SearchField } from '@/components/search-field'
import { Button, ButtonLink } from '@/components/ui'
import { cn } from '@/lib/utils'

export type ListColumn<T> = {
  key: string
  label: string
  value: (row: T) => ReactNode
}

export const inactiveRowClass =
  'bg-[#f1f1f3] text-muted dark:bg-[#2c2c31]/70 dark:text-[#a8a8b0]'

export const rmaRowClass =
  'bg-[#fff7ed] dark:bg-[#3a2718]/40'

export const nstRowClass =
  'bg-[#fff7ed] dark:bg-[#3a2718]/40'

export function OwnershipPill({ ownership }: { ownership?: string | null }) {
  if (ownership === 'nst') {
    return (
      <span className="inline-flex rounded-full bg-[#8a5a12]/10 px-2.5 py-1 text-xs font-medium text-[#8a5a12] dark:text-[#e6c48a]">
        NST Property
      </span>
    )
  }
  if (ownership === 'customer') {
    return <span>Customer Property</span>
  }
  return <span>—</span>
}

export function isInactiveValue(value: unknown): boolean {
  if (typeof value === 'boolean') return value === false
  if (value == null) return false
  const normalized = String(value).trim().toLowerCase()
  return normalized === 'inactive' || normalized === 'no' || normalized === 'false'
}

export function StatusPill({ value }: { value: string }) {
  const normalized = value.trim().toLowerCase()
  const tone =
    normalized === 'active' || normalized === 'yes' || normalized === 'in warranty' || normalized === 'in stock'
      ? 'good'
      : normalized === 'inactive' || normalized === 'no' || normalized === 'expired' || normalized === 'disposed' || normalized === 'damaged'
        ? 'bad'
        : normalized === 'expiring' || normalized === 'under maintenance' || normalized === 'assigned'
          ? 'warn'
          : 'neutral'

  return (
    <span
      className={cn(
        'inline-flex rounded-full px-2.5 py-1 text-xs font-medium',
        tone === 'good' && 'bg-ink/10 text-ink',
        tone === 'bad' && 'bg-danger/10 text-danger',
        tone === 'warn' && 'bg-[#8a5a12]/10 text-[#8a5a12] dark:text-[#e6c48a]',
        tone === 'neutral' && 'bg-paper text-muted',
      )}
    >
      {value}
    </span>
  )
}

export function RowActions({
  viewTo,
  editTo,
  canEdit,
  canDelete,
  onDelete,
}: {
  viewTo: string
  editTo: string
  canEdit: boolean
  canDelete: boolean
  onDelete?: () => Promise<void>
}) {
  return (
    <div className="flex justify-end">
      <RecordActionBar
        viewTo={viewTo}
        editTo={editTo}
        canEdit={canEdit}
        canDelete={canDelete}
        onDelete={onDelete}
      />
    </div>
  )
}

export function RecordList<T extends { id: number }>({
  title,
  summary,
  query,
  onQueryChange,
  searchPlaceholder,
  addTo,
  addLabel,
  columns,
  rows,
  loading,
  empty,
  page,
  lastPage,
  onPage,
  actions,
  hideHeader = false,
  rowClassName,
}: {
  title: string
  summary: string
  query: string
  onQueryChange: (value: string) => void
  searchPlaceholder: string
  addTo?: string
  addLabel?: string
  columns: ListColumn<T>[]
  rows: T[]
  loading: boolean
  empty: string
  page: number
  lastPage: number
  onPage: (page: number) => void
  actions: (row: T) => ReactNode
  hideHeader?: boolean
  rowClassName?: (row: T) => string | undefined
}) {
  const [lead, ...rest] = columns

  return (
    <div className={hideHeader ? undefined : 'mx-auto max-w-6xl'}>
      {!hideHeader && (
        <div className="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-end sm:justify-between">
          <div className="min-w-0">
            <h1 className="text-2xl font-semibold tracking-tight text-ink">{title}</h1>
            <p className="mt-1 text-sm text-muted">{summary}</p>
          </div>
          {addTo && addLabel && <ButtonLink className="w-full sm:w-auto" to={addTo}>{addLabel}</ButtonLink>}
        </div>
      )}

      <SearchField className="mt-3" value={query} onChange={onQueryChange} placeholder={searchPlaceholder} />

      <ul className="mt-3 space-y-2 md:hidden">
        {loading && <li className="rounded-xl border border-line bg-card px-4 py-8 text-center text-sm text-muted">Loading…</li>}
        {!loading && rows.length === 0 && <li className="rounded-xl border border-line bg-card px-4 py-8 text-center text-sm text-muted">{empty}</li>}
        {rows.map((row) => (
          <li key={row.id} className={cn('rounded-xl border border-line bg-card p-3', rowClassName?.(row))}>
            {lead && <p className="text-base font-semibold text-ink">{lead.value(row)}</p>}
            <dl className="mt-3 space-y-2">
              {rest.map((column) => (
                <div key={column.key} className="flex items-start justify-between gap-3 text-sm">
                  <dt className="text-muted">{column.label}</dt>
                  <dd className="text-right text-ink">{column.value(row)}</dd>
                </div>
              ))}
            </dl>
            <div className="mt-4 flex justify-end border-t border-line pt-3">{actions(row)}</div>
          </li>
        ))}
      </ul>

      <div className="mt-3 hidden overflow-x-auto rounded-xl border border-line bg-card md:block">
        <table className="w-full min-w-[52rem] text-left text-sm text-ink">
          <thead className="border-b border-line bg-paper text-muted">
            <tr>
              {columns.map((column) => (
                <th key={column.key} className="px-3 py-2 font-medium whitespace-nowrap">
                  {column.label}
                </th>
              ))}
              <th className="sticky right-0 w-px bg-paper px-3 py-3 text-right font-medium shadow-[-8px_0_8px_-8px_rgba(28,25,23,0.25)]">
                <span className="sr-only">Actions</span>
              </th>
            </tr>
          </thead>
          <tbody>
            {loading && (
              <tr>
                <td colSpan={columns.length + 1} className="px-4 py-10 text-center text-muted">
                  Loading…
                </td>
              </tr>
            )}
            {!loading && rows.length === 0 && (
              <tr>
                <td colSpan={columns.length + 1} className="px-4 py-10 text-center text-muted">
                  {empty}
                </td>
              </tr>
            )}
            {rows.map((row) => {
              const highlight = rowClassName?.(row)
              return (
                <tr key={row.id} className={cn('border-b border-line/70 last:border-0', highlight)}>
                  {columns.map((column) => (
                    <td key={column.key} className="px-3 py-2 align-middle whitespace-nowrap">
                      {column.value(row)}
                    </td>
                  ))}
                  <td className={cn('sticky right-0 px-3 py-2.5 text-right align-middle shadow-[-8px_0_8px_-8px_rgba(28,25,23,0.18)]', highlight || 'bg-card')}>{actions(row)}</td>
                </tr>
              )
            })}
          </tbody>
        </table>
      </div>

      {!loading && rows.length > 0 && (
        <div className="mt-4 flex items-center justify-end gap-2">
          <Button variant="secondary" size="sm" disabled={page <= 1} onClick={() => onPage(page - 1)}>
            Previous
          </Button>
          <span className="text-sm text-muted">
            Page {page} of {Math.max(1, lastPage)}
          </span>
          <Button variant="secondary" size="sm" disabled={page >= lastPage} onClick={() => onPage(page + 1)}>
            Next
          </Button>
        </div>
      )}
    </div>
  )
}
