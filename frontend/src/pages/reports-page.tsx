import { useEffect, useMemo, useState } from 'react'
import { Link, Navigate, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { toast } from 'sonner'
import { Button, ButtonLink, ComboBox, Field, Input } from '@/components/ui'
import { api, apiUrl, ensureCsrf } from '@/lib/api'
import { useAuth } from '@/lib/auth'
import { formatDate, formatDateTime, looksLikeDateKey, looksLikeDateValue } from '@/lib/utils'

type ReportCard = {
  key: string
  title: string
  description: string
  kind: string
}

type Option = { id: number; name: string }

type ReportColumn = { key: string; label: string }

type ReportPayload = {
  meta: {
    key: string
    title: string
    description: string
    kind: string
    view?: 'summary' | 'units' | null
    generated_at: string
  }
  columns: ReportColumn[]
  rows: Record<string, string | number | null>[]
  summary?: Record<string, number>
}

type Filters = {
  project_id: string
  location_id: string
  customer_id: string
  manufacturer_id: string
  category_id: string
  subcategory_id: string
  model_id: string
  product_type_id: string
  asset_status_id: string
  view: string
  warranty: string
  days: string
  exception: string
  customer_po_id: string
  party_id: string
  ownership: string
  reconciliation_status: string
}

const emptyFilters: Filters = {
  project_id: '',
  location_id: '',
  customer_id: '',
  manufacturer_id: '',
  category_id: '',
  subcategory_id: '',
  model_id: '',
  product_type_id: '',
  asset_status_id: '',
  view: '',
  warranty: '',
  days: '90',
  exception: '',
  customer_po_id: '',
  party_id: '',
  ownership: '',
  reconciliation_status: '',
}

const viewToggleReports = new Set([
  'product-stock',
  'by-project',
  'by-product',
  'by-model',
  'by-brand',
  'by-category',
  'by-location',
  'by-status',
  'by-customer',
  'assignments',
])

const defaultUnitsReports = new Set(['product-stock'])

function usePurchaseOrders(enabled: boolean, projectId: string): Option[] {
  const [options, setOptions] = useState<Option[]>([])
  useEffect(() => {
    if (!enabled) {
      setOptions([])
      return
    }
    const params = new URLSearchParams({ per_page: '100' })
    if (projectId) params.set('project_id', projectId)
    let active = true
    api<{ data: { id: number; purchase_order_number: string | null; po_number: string }[] }>(`/api/v1/customer-pos?${params.toString()}`)
      .then((response) => {
        if (active) {
          setOptions(response.data.map((row) => ({
            id: row.id,
            name: row.purchase_order_number || row.po_number,
          })))
        }
      })
      .catch(() => {
        if (active) setOptions([])
      })
    return () => {
      active = false
    }
  }, [enabled, projectId])
  return options
}

function useDropdown(path: string | null): Option[] {
  const [options, setOptions] = useState<Option[]>([])
  useEffect(() => {
    if (!path) {
      setOptions([])
      return
    }
    let active = true
    api<{ data: Option[] }>(path)
      .then((response) => {
        if (active) setOptions(response.data)
      })
      .catch(() => {
        if (active) setOptions([])
      })
    return () => {
      active = false
    }
  }, [path])
  return options
}

function buildQuery(filters: Filters, page?: number): string {
  const params = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => {
    if (!value) return
    params.set(key, value)
  })
  if (page) params.set('page', String(page))
  const query = params.toString()
  return query ? `?${query}` : ''
}

function warrantyLabel(value: string | number | null): string {
  if (value === 'expired') return 'Expired'
  if (value === 'expiring') return 'Expiring'
  if (value === 'active') return 'In warranty'
  if (value === 'none') return 'No warranty'
  return value == null ? '—' : String(value)
}

function cellValue(column: ReportColumn, value: string | number | null): string {
  if (column.key === 'warranty_status') return warrantyLabel(value)
  if (value == null || value === '') return '—'
  if (looksLikeDateKey(column.key) || looksLikeDateValue(value)) {
    const text = String(value)
    return text.includes(' ') || text.includes('T') ? formatDateTime(text) : formatDate(text)
  }
  return String(value)
}

async function downloadCsv(path: string, filename: string) {
  await ensureCsrf()
  const response = await fetch(apiUrl(path), {
    credentials: 'include',
    headers: { Accept: 'text/csv' },
  })
  if (!response.ok) {
    throw new Error('Export failed')
  }
  const blob = await response.blob()
  const url = URL.createObjectURL(blob)
  const anchor = document.createElement('a')
  anchor.href = url
  anchor.download = filename
  anchor.click()
  URL.revokeObjectURL(url)
}

function defaultViewFor(type: string): string {
  if (defaultUnitsReports.has(type)) return 'units'
  if (viewToggleReports.has(type)) return 'summary'
  return ''
}

function filtersFromParams(params: URLSearchParams, type = ''): Filters {
  return {
    ...emptyFilters,
    project_id: params.get('project_id') ?? '',
    location_id: params.get('location_id') ?? '',
    customer_id: params.get('customer_id') ?? '',
    manufacturer_id: params.get('manufacturer_id') ?? '',
    category_id: params.get('category_id') ?? '',
    subcategory_id: params.get('subcategory_id') ?? '',
    model_id: params.get('model_id') ?? '',
    product_type_id: params.get('product_type_id') ?? '',
    asset_status_id: params.get('asset_status_id') ?? '',
    view: params.get('view') ?? defaultViewFor(type),
    warranty: params.get('warranty') ?? '',
    days: params.get('days') ?? '90',
    exception: params.get('exception') ?? '',
    customer_po_id: params.get('customer_po_id') ?? '',
    party_id: params.get('party_id') ?? '',
    ownership: params.get('ownership') ?? '',
    reconciliation_status: params.get('reconciliation_status') ?? '',
  }
}

export function ReportsPage() {
  const { can } = useAuth()
  const [reports, setReports] = useState<ReportCard[] | null>(null)
  const [error, setError] = useState('')

  useEffect(() => {
    api<{ data: ReportCard[] }>('/api/v1/reports')
      .then((response) => setReports(response.data))
      .catch(() => setError('Reports could not be loaded.'))
  }, [])

  if (!can('reports.view')) return <Navigate to="/" replace />

  return (
    <div className="mx-auto max-w-6xl">
      <h1 className="text-2xl font-semibold tracking-tight text-ink sm:text-3xl">Reports</h1>
      <p className="mt-1 text-sm text-muted">
        Stock by category, model, and product, plus full serial-level lists and warranty views.
      </p>
      {error && <p className="mt-4 text-sm text-danger">{error}</p>}
      {!reports && !error && (
        <div className="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
          {Array.from({ length: 6 }, (_, index) => (
            <div key={index} className="h-28 animate-pulse rounded-xl bg-line" />
          ))}
        </div>
      )}
      {reports && (
        <div className="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
          {reports.map((report) => (
            <Link
              key={report.key}
              to={`/reports/${report.key}`}
              className="rounded-xl border border-line bg-card px-4 py-4 transition hover:border-ink/30 hover:bg-paper"
            >
              <h2 className="text-base font-semibold text-ink">{report.title}</h2>
              <p className="mt-2 text-sm text-muted">{report.description}</p>
            </Link>
          ))}
        </div>
      )}
    </div>
  )
}

export function ReportDetailPage() {
  const { type = '' } = useParams()
  const navigate = useNavigate()
  const [params, setParams] = useSearchParams()
  const { can } = useAuth()
  const [filters, setFilters] = useState<Filters>(() => filtersFromParams(params, type))
  const [applied, setApplied] = useState(() => filtersFromParams(params, type))
  const [page, setPage] = useState(Number(params.get('page') || 1))
  const [report, setReport] = useState<ReportPayload | null>(null)
  const [error, setError] = useState('')
  const [pending, setPending] = useState(false)
  const [exporting, setExporting] = useState(false)

  const projects = useDropdown('/api/v1/projects?dropdown=1')
  const locations = useDropdown('/api/v1/locations?dropdown=1')
  const customers = useDropdown('/api/v1/end-customers?dropdown=1')
  const parties = useDropdown(type === 'po-reconciliation' ? '/api/v1/customers?dropdown=1' : null)
  const purchaseOrders = usePurchaseOrders(type === 'po-reconciliation', filters.project_id)
  const manufacturers = useDropdown('/api/v1/manufacturers?dropdown=1')
  const categories = useDropdown('/api/v1/categories?dropdown=1')
  const subcategories = useDropdown(filters.category_id ? `/api/v1/subcategories?dropdown=1&category_id=${filters.category_id}` : '/api/v1/subcategories?dropdown=1')
  const models = useDropdown(filters.manufacturer_id ? `/api/v1/models?dropdown=1&manufacturer_id=${filters.manufacturer_id}` : '/api/v1/models?dropdown=1')
  const products = useDropdown('/api/v1/product-types?dropdown=1')
  const statuses = useDropdown('/api/v1/asset-statuses?dropdown=1')

  const supportsViewToggle = viewToggleReports.has(type)
  const activeView = applied.view || defaultViewFor(type)
  const showingUnits = !supportsViewToggle || activeView === 'units' || type === 'inventory' || type === 'register' || type === 'warranty' || type === 'exceptions'
  const query = useMemo(() => {
    const next = { ...applied }
    if (!supportsViewToggle) next.view = ''
    else if (!next.view) next.view = defaultViewFor(type)
    if (supportsViewToggle && next.view === 'summary') {
      return buildQuery(next)
    }
    return buildQuery(next, page)
  }, [applied, page, supportsViewToggle, type])

  useEffect(() => {
    if (!type || !can('reports.view')) return
    let active = true
    setPending(true)
    setError('')
    api<{ data: ReportPayload }>(`/api/v1/reports/${type}${query}`)
      .then((response) => {
        if (active) setReport(response.data)
      })
      .catch(() => {
        if (active) {
          setReport(null)
          setError('This report could not be loaded.')
        }
      })
      .finally(() => {
        if (active) setPending(false)
      })
    return () => {
      active = false
    }
  }, [type, query, can])

  if (!can('reports.view')) return <Navigate to="/" replace />

  function syncParams(nextFilters: Filters, nextPage = 1) {
    const next = new URLSearchParams()
    Object.entries(nextFilters).forEach(([key, value]) => {
      if (!value) return
      next.set(key, value)
    })
    if (nextPage > 1) next.set('page', String(nextPage))
    setParams(next)
  }

  function applyFilters() {
    setPage(1)
    setApplied(filters)
    syncParams(filters, 1)
  }

  function clearFilters() {
    const reset = { ...emptyFilters, view: defaultViewFor(type) }
    setFilters(reset)
    setApplied(reset)
    setPage(1)
    setParams(reset.view ? new URLSearchParams({ view: reset.view }) : {})
  }

  function setView(view: 'summary' | 'units') {
    const next = { ...filters, view }
    setFilters(next)
    setApplied(next)
    setPage(1)
    syncParams(next, 1)
  }

  function openSerials(row: Record<string, string | number | null>) {
    if (type === 'product-stock') {
      const next: Filters = {
        ...emptyFilters,
        view: '',
        category_id: row.category_id ? String(row.category_id) : '',
        subcategory_id: row.subcategory_id ? String(row.subcategory_id) : '',
        manufacturer_id: row.manufacturer_id ? String(row.manufacturer_id) : '',
        model_id: row.model_id ? String(row.model_id) : '',
        product_type_id: row.product_type_id ? String(row.product_type_id) : '',
      }
      navigate(`/reports/inventory${buildQuery(next)}`)
      return
    }

    const filterKey = typeof row.filter_key === 'string' ? row.filter_key : ''
    const filterId = row.filter_id == null ? '' : String(row.filter_id)
    if (!filterKey || !filterId || !(filterKey in emptyFilters)) return

    const next: Filters = {
      ...applied,
      view: 'units',
      [filterKey]: filterId,
    } as Filters
    setFilters(next)
    setApplied(next)
    setPage(1)
    syncParams(next, 1)
  }

  async function exportReport() {
    if (!type) return
    setExporting(true)
    try {
      const exportFilters = { ...applied }
      if (!supportsViewToggle) exportFilters.view = ''
      await downloadCsv(`/api/v1/reports/${type}/export${buildQuery(exportFilters)}`, `nst-${type}.csv`)
      toast.success('CSV downloaded.')
    } catch {
      toast.error('Export failed.')
    } finally {
      setExporting(false)
    }
  }

  const summaryEntries = report?.summary
    ? Object.entries(report.summary).filter(([key]) => !['page', 'last_page', 'per_page'].includes(key))
    : []
  const isSummaryTable = report && !showingUnits && (supportsViewToggle || type === 'product-stock')

  return (
    <div className="mx-auto max-w-6xl">
      <div className="mb-3">
        <ButtonLink to="/reports" variant="secondary" size="sm">All reports</ButtonLink>
      </div>
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="text-2xl font-semibold tracking-tight text-ink sm:text-3xl">{report?.meta.title ?? 'Report'}</h1>
          <p className="mt-1 text-sm text-muted">{report?.meta.description ?? 'Loading report…'}</p>
        </div>
        <div className="flex flex-wrap gap-2">
          {supportsViewToggle && (
            <>
              <Button type="button" variant={activeView !== 'units' ? 'primary' : 'secondary'} onClick={() => setView('summary')}>
                Counts
              </Button>
              <Button type="button" variant={activeView === 'units' ? 'primary' : 'secondary'} onClick={() => setView('units')}>
                All serials
              </Button>
            </>
          )}
          {can('reports.export') && (
            <Button type="button" variant="secondary" disabled={exporting || pending || !report} onClick={exportReport}>
              {exporting ? 'Exporting…' : 'Export CSV'}
            </Button>
          )}
        </div>
      </div>

      <section className="mt-6 rounded-xl border border-line bg-card p-4">
        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
          <Field label="Project" htmlFor="project_id">
            <ComboBox id="project_id" value={filters.project_id} options={projects} placeholder="All projects" onChange={(value) => setFilters((current) => ({ ...current, project_id: value, customer_po_id: '' }))} />
          </Field>
          {type === 'po-reconciliation' && (
            <>
              <Field label="PO number" htmlFor="customer_po_id">
                <ComboBox id="customer_po_id" value={filters.customer_po_id} options={purchaseOrders} placeholder="All PO numbers" onChange={(value) => setFilters((current) => ({ ...current, customer_po_id: value }))} />
              </Field>
              <Field label="Customer" htmlFor="party_id">
                <ComboBox id="party_id" value={filters.party_id} options={parties} placeholder="All customers" onChange={(value) => setFilters((current) => ({ ...current, party_id: value }))} />
              </Field>
              <Field label="Asset ownership" htmlFor="ownership">
                <ComboBox
                  id="ownership"
                  value={filters.ownership}
                  placeholder="All ownership"
                  options={[
                    { id: 'customer', name: 'Customer Property' },
                    { id: 'nst', name: 'NST Property' },
                    { id: 'missing', name: 'Missing / Pending' },
                  ]}
                  onChange={(value) => setFilters((current) => ({ ...current, ownership: value }))}
                />
              </Field>
              <Field label="Reconciliation status" htmlFor="reconciliation_status">
                <ComboBox
                  id="reconciliation_status"
                  value={filters.reconciliation_status}
                  placeholder="All statuses"
                  options={[
                    { id: 'pending', name: 'Pending' },
                    { id: 'partially_received', name: 'Partially Received' },
                    { id: 'fully_received', name: 'Fully Received' },
                    { id: 'over_received', name: 'Over Received' },
                    { id: 'reconciled', name: 'Reconciled' },
                  ]}
                  onChange={(value) => setFilters((current) => ({ ...current, reconciliation_status: value }))}
                />
              </Field>
            </>
          )}
          {type !== 'po-reconciliation' && (
          <>
          <Field label="Location" htmlFor="location_id">
            <ComboBox id="location_id" value={filters.location_id} options={locations} placeholder="All locations" onChange={(value) => setFilters((current) => ({ ...current, location_id: value }))} />
          </Field>
          <Field label="End customer" htmlFor="customer_id">
            <ComboBox id="customer_id" value={filters.customer_id} options={customers} placeholder="All end customers" onChange={(value) => setFilters((current) => ({ ...current, customer_id: value }))} />
          </Field>
          <Field label="Brand" htmlFor="manufacturer_id">
            <ComboBox
              id="manufacturer_id"
              value={filters.manufacturer_id}
              options={manufacturers}
              placeholder="All brands"
              onChange={(value) => setFilters((current) => ({ ...current, manufacturer_id: value, model_id: '' }))}
            />
          </Field>
          <Field label="Category" htmlFor="category_id">
            <ComboBox
              id="category_id"
              value={filters.category_id}
              options={categories}
              placeholder="All categories"
              onChange={(value) => setFilters((current) => ({ ...current, category_id: value, subcategory_id: '' }))}
            />
          </Field>
          <Field label="Subcategory" htmlFor="subcategory_id">
            <ComboBox id="subcategory_id" value={filters.subcategory_id} options={subcategories} placeholder="All subcategories" onChange={(value) => setFilters((current) => ({ ...current, subcategory_id: value }))} />
          </Field>
          <Field label="Model" htmlFor="model_id">
            <ComboBox id="model_id" value={filters.model_id} options={models} placeholder="All models" onChange={(value) => setFilters((current) => ({ ...current, model_id: value }))} />
          </Field>
          <Field label="Product" htmlFor="product_type_id">
            <ComboBox id="product_type_id" value={filters.product_type_id} options={products} placeholder="All products" onChange={(value) => setFilters((current) => ({ ...current, product_type_id: value }))} />
          </Field>
          <Field label="Status" htmlFor="asset_status_id">
            <ComboBox id="asset_status_id" value={filters.asset_status_id} options={statuses} placeholder="All statuses" onChange={(value) => setFilters((current) => ({ ...current, asset_status_id: value }))} />
          </Field>
          </>
          )}
          {type === 'warranty' && (
            <>
              <Field label="Warranty" htmlFor="warranty">
                <ComboBox
                  id="warranty"
                  value={filters.warranty}
                  placeholder="All"
                  options={[
                    { id: 'attention', name: 'Expired or expiring' },
                    { id: 'expired', name: 'Expired' },
                    { id: 'expiring', name: 'Expiring' },
                    { id: 'active', name: 'In warranty' },
                    { id: 'none', name: 'No warranty' },
                  ]}
                  onChange={(value) => setFilters((current) => ({ ...current, warranty: value }))}
                />
              </Field>
              <Field label="Expiring within (days)" htmlFor="days">
                <Input id="days" type="number" min={1} max={365} value={filters.days} onChange={(event) => setFilters((current) => ({ ...current, days: event.target.value }))} />
              </Field>
            </>
          )}
          {type === 'exceptions' && (
            <Field label="Exception type" htmlFor="exception">
              <ComboBox
                id="exception"
                value={filters.exception}
                placeholder="All exceptions"
                options={[
                  { id: 'missing_warranty', name: 'Missing warranty' },
                  { id: 'missing_purchase', name: 'Missing purchase date' },
                  { id: 'missing_customer', name: 'Missing end customer' },
                  { id: 'serial_override', name: 'Serial override' },
                ]}
                onChange={(value) => setFilters((current) => ({ ...current, exception: value }))}
              />
            </Field>
          )}
        </div>
        <div className="mt-4 flex flex-wrap gap-2">
          <Button type="button" onClick={applyFilters}>Apply filters</Button>
          <Button type="button" variant="secondary" onClick={clearFilters}>Clear</Button>
        </div>
      </section>

      {error && <p className="mt-4 text-sm text-danger">{error}</p>}

      {summaryEntries.length > 0 && (
        <div className="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
          {summaryEntries.map(([key, value]) => (
            <article key={key} className="rounded-xl border border-line bg-card px-4 py-4">
              <p className="text-sm capitalize text-muted">{key.replaceAll('_', ' ')}</p>
              <p className={`mt-2 text-3xl font-semibold tabular-nums ${key.includes('expired') && value > 0 ? 'text-danger' : 'text-ink'}`}>
                {value.toLocaleString()}
              </p>
            </article>
          ))}
        </div>
      )}

      <section className="mt-6 overflow-hidden rounded-xl border border-line bg-card">
        {pending && <p className="px-4 py-8 text-sm text-muted">Loading…</p>}
        {!pending && report && report.rows.length === 0 && <p className="px-4 py-8 text-sm text-muted">No rows for these filters.</p>}
        {!pending && report && report.rows.length > 0 && (
          <div className="overflow-x-auto">
            <table className="min-w-full text-left text-sm">
              <thead className="border-b border-line bg-paper/60 text-muted">
                <tr>
                  {report.columns.map((column) => (
                    <th key={column.key} className="whitespace-nowrap px-4 py-3 font-medium">
                      {column.label}
                    </th>
                  ))}
                  {isSummaryTable && <th className="whitespace-nowrap px-4 py-3 font-medium">Serials</th>}
                </tr>
              </thead>
              <tbody className="divide-y divide-line">
                {report.rows.map((row, index) => (
                  <tr key={index} className="text-ink">
                    {report.columns.map((column) => {
                      const longText = ['description', 'remarks', 'device_configuration', 'issues', 'serial_override_reason'].includes(column.key)
                      return (
                        <td key={column.key} className={longText ? 'max-w-xs px-4 py-3 align-top' : 'whitespace-nowrap px-4 py-3'}>
                          {column.key === 'asset_code' && typeof row.asset_code === 'string' ? (
                            <Link className="font-medium underline-offset-4 hover:underline" to={`/assets?search=${encodeURIComponent(row.asset_code)}`}>
                              {row.asset_code}
                            </Link>
                          ) : (
                            <span className={column.key === 'warranty_status' && row[column.key] === 'expired' ? 'text-danger' : undefined}>
                              {cellValue(column, row[column.key] ?? null)}
                            </span>
                          )}
                        </td>
                      )
                    })}
                    {isSummaryTable && (
                      <td className="whitespace-nowrap px-4 py-3">
                        <button type="button" className="text-sm font-medium text-ink underline-offset-4 hover:underline" onClick={() => openSerials(row)}>
                          View {typeof row.units === 'number' ? row.units.toLocaleString() : ''} serials
                        </button>
                      </td>
                    )}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        {showingUnits && report?.summary && (report.summary.last_page ?? 1) > 1 && (
          <div className="flex items-center justify-between border-t border-line px-4 py-3">
            <Button type="button" variant="secondary" size="sm" disabled={page <= 1} onClick={() => setPage((current) => Math.max(1, current - 1))}>
              Previous
            </Button>
            <p className="text-sm text-muted">
              Page {report.summary.page} of {report.summary.last_page}
            </p>
            <Button
              type="button"
              variant="secondary"
              size="sm"
              disabled={page >= (report.summary.last_page ?? 1)}
              onClick={() => setPage((current) => current + 1)}
            >
              Next
            </Button>
          </div>
        )}
      </section>
    </div>
  )
}
