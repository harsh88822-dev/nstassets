import { useEffect, useRef, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { toast } from 'sonner'
import { inactiveRowClass, isInactiveValue, nstRowClass, OwnershipPill, RecordList, RowActions, rmaRowClass, StatusPill } from '@/components/record-list'
import { Button, ButtonLink, ComboBox, Note } from '@/components/ui'
import { ApiError, api, apiUrl, ensureCsrf } from '@/lib/api'
import { useAuth } from '@/lib/auth'
import { formatDate } from '@/lib/utils'

type Option = { id: number; name: string }

type AssetRow = {
  id: number
  asset_code: string
  product_name: string | null
  product_number: string | null
  ownership?: string | null
  usage_status?: string | null
  ordered_po?: Option | null
  connected_po?: Option | null
  serial_number: string | null
  location: Option | null
  status: Option | null
  warranty_status: string
  rma_replaced?: boolean
  original_serial_number?: string | null
  rma_date?: string | null
}

type Page = {
  data: AssetRow[]
  meta: { current_page: number; last_page: number; total: number }
}

type ImportResult = {
  data: {
    id: number
    filename: string
    status: string
    total_rows: number
    success_rows: number
    error_rows: number
    errors: { row: number; field: string | null; message: string }[]
  }
}

function warrantyLabel(status: string): string {
  if (status === 'expired') return 'Expired'
  if (status === 'expiring') return 'Expiring'
  if (status === 'active') return 'In warranty'
  return 'No warranty'
}

async function downloadTemplate() {
  await ensureCsrf()
  const response = await fetch(apiUrl('/api/v1/assets/import/template'), {
    credentials: 'include',
    headers: { Accept: 'text/csv' },
  })
  if (!response.ok) throw new Error('Template download failed')
  const blob = await response.blob()
  const url = URL.createObjectURL(blob)
  const anchor = document.createElement('a')
  anchor.href = url
  anchor.download = 'nst-asset-import-template.csv'
  anchor.click()
  URL.revokeObjectURL(url)
}

export function AssetsPage() {
  const { can } = useAuth()
  const fileRef = useRef<HTMLInputElement>(null)
  const [searchParams, setSearchParams] = useSearchParams()
  const usage = searchParams.get('usage') === 'spare' || searchParams.get('usage') === 'installed' ? searchParams.get('usage')! : ''
  const [page, setPage] = useState(1)
  const [query, setQuery] = useState('')
  const [result, setResult] = useState<Page | null>(null)
  const [reloadKey, setReloadKey] = useState(0)
  const [importing, setImporting] = useState(false)
  const [importResult, setImportResult] = useState<ImportResult['data'] | null>(null)

  useEffect(() => {
    const params = new URLSearchParams({ page: String(page) })
    if (query.trim()) params.set('search', query.trim())
    if (usage) params.set('usage_status', usage)
    let cancelled = false
    setResult(null)
    api<Page>(`/api/v1/assets?${params.toString()}`)
      .then((response) => {
        if (!cancelled) setResult(response)
      })
      .catch(() => {
        if (!cancelled) toast.error('Assets could not be loaded.')
      })
    return () => {
      cancelled = true
    }
  }, [page, query, reloadKey, usage])

  async function remove(id: number) {
    try {
      await ensureCsrf()
      await api(`/api/v1/assets/${id}`, { method: 'DELETE' })
      toast.success('Asset removed. Its asset ID stays reserved.')
      setReloadKey((value) => value + 1)
    } catch (caught) {
      toast.error(caught instanceof ApiError ? caught.message : 'Delete failed.')
    }
  }

  async function onTemplate() {
    try {
      await downloadTemplate()
      toast.success('Template downloaded.')
    } catch {
      toast.error('Template could not be downloaded.')
    }
  }

  async function onImportFile(file: File | null) {
    if (!file) return
    setImporting(true)
    setImportResult(null)
    try {
      await ensureCsrf()
      const body = new FormData()
      body.append('file', file)
      const response = await api<ImportResult>('/api/v1/assets/import', { method: 'POST', body })
      setImportResult(response.data)
      if (response.data.success_rows > 0) {
        toast.success(`${response.data.success_rows} unit${response.data.success_rows === 1 ? '' : 's'} imported.`)
        setReloadKey((value) => value + 1)
      } else {
        toast.error('No units were imported. Check the row errors.')
      }
    } catch (caught) {
      if (caught instanceof ApiError) {
        const first = Object.values(caught.errors)[0]?.[0]
        toast.error(first ?? caught.message)
      } else {
        toast.error('Import failed.')
      }
    } finally {
      setImporting(false)
      if (fileRef.current) fileRef.current.value = ''
    }
  }

  return (
    <div className="mx-auto max-w-6xl">
      <div className="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-end sm:justify-between">
        <div className="min-w-0">
          <h1 className="text-2xl font-semibold tracking-tight text-ink">Assets</h1>
          <p className="mt-1 text-sm text-muted">{result ? `${result.meta.total} ${result.meta.total === 1 ? 'unit' : 'units'}` : 'Loading…'}</p>
        </div>
        <div className="flex w-full flex-col gap-2 sm:w-auto sm:flex-row sm:flex-wrap">
          {can('assets.create') && (
            <>
              <Button type="button" variant="secondary" className="w-full sm:w-auto" onClick={() => void onTemplate()}>
                Download CSV template
              </Button>
              <Button type="button" variant="secondary" className="w-full sm:w-auto" disabled={importing} onClick={() => fileRef.current?.click()}>
                {importing ? 'Importing…' : 'Import CSV'}
              </Button>
              <input
                ref={fileRef}
                type="file"
                accept=".csv,text/csv"
                className="hidden"
                onChange={(event) => void onImportFile(event.target.files?.[0] ?? null)}
              />
              <ButtonLink className="w-full sm:w-auto" to="/assets/new">Add asset</ButtonLink>
            </>
          )}
        </div>
      </div>

      {importResult && (
        <div className="mt-4 space-y-3">
          <Note>
            Imported {importResult.success_rows} of {importResult.total_rows} row{importResult.total_rows === 1 ? '' : 's'} from {importResult.filename}.
            {importResult.error_rows > 0 ? ` ${importResult.error_rows} row${importResult.error_rows === 1 ? '' : 's'} failed.` : ''}
          </Note>
          {importResult.errors.length > 0 && (
            <div className="overflow-hidden rounded-xl border border-line bg-card">
              <ul className="divide-y divide-line">
                {importResult.errors.map((error) => (
                  <li key={`${error.row}-${error.message}`} className="px-4 py-3 text-sm text-ink">
                    <span className="font-medium">Row {error.row}</span>
                    <span className="text-muted"> — {error.message}</span>
                  </li>
                ))}
              </ul>
            </div>
          )}
        </div>
      )}

      <div className="mt-3 max-w-xs">
        <ComboBox
          id="asset-usage"
          value={usage}
          options={[
            { id: 'spare', name: 'Spare' },
            { id: 'installed', name: 'Installed' },
          ]}
          placeholder="All usage"
          onChange={(value) => {
            setPage(1)
            const next = new URLSearchParams(searchParams)
            if (value === 'spare' || value === 'installed') next.set('usage', value)
            else next.delete('usage')
            setSearchParams(next, { replace: true })
          }}
        />
      </div>

      <div className="mt-2">
        <RecordList
          hideHeader
          title="Assets"
          summary=""
          query={query}
          onQueryChange={(value) => {
            setPage(1)
            setQuery(value)
          }}
          searchPlaceholder="Search asset ID, product, serial, location, PO, hostname, or IP"
          empty={query.trim() || usage ? 'No assets match this search.' : 'No assets yet. Add a unit or import a CSV.'}
          loading={!result}
          rows={result?.data ?? []}
          page={page}
          lastPage={result?.meta.last_page ?? 1}
          onPage={setPage}
          columns={[
            { key: 'asset_code', label: 'Asset ID', value: (row) => row.asset_code },
            { key: 'product', label: 'Product', value: (row) => row.product_name ?? '—' },
            { key: 'ownership', label: 'Ownership', value: (row) => <OwnershipPill ownership={row.ownership} /> },
            { key: 'usage', label: 'Usage', value: (row) => row.usage_status === 'spare' ? 'Spare' : row.usage_status === 'installed' || row.usage_status === 'pending' ? 'Installed' : '—' },
            {
              key: 'serial',
              label: 'Serial',
              value: (row) => (
                <span className="inline-flex flex-col">
                  <span>{row.serial_number ?? '—'}</span>
                  {row.rma_replaced && (
                    <span className="text-xs text-[#8a5a12]">
                      RMA{row.rma_date ? ` · ${formatDate(row.rma_date)}` : ''}{row.original_serial_number ? ` · was ${row.original_serial_number}` : ''}
                    </span>
                  )}
                </span>
              ),
            },
            { key: 'location', label: 'Location', value: (row) => row.location?.name ?? '—' },
            {
              key: 'po',
              label: 'PO',
              value: (row) => (
                <span className="inline-flex flex-col">
                  <span>{row.ordered_po?.name ?? '—'}</span>
                  {row.connected_po?.name ? <span className="text-xs text-muted">Connected to {row.connected_po.name}</span> : null}
                </span>
              ),
            },
            { key: 'status', label: 'Status', value: (row) => <StatusPill value={row.status?.name ?? '—'} /> },
            { key: 'warranty', label: 'Warranty', value: (row) => <StatusPill value={warrantyLabel(row.warranty_status)} /> },
          ]}
          rowClassName={(row) => {
            if (row.rma_replaced) return rmaRowClass
            if (isInactiveValue(row.status?.name)) return inactiveRowClass
            if (row.ownership === 'nst') return nstRowClass
            return undefined
          }}
          actions={(row) => (
            <RowActions
              viewTo={`/assets/${row.id}?view=1`}
              editTo={`/assets/${row.id}`}
              canEdit={can('assets.edit')}
              canDelete={can('assets.delete')}
              onDelete={() => remove(row.id)}
            />
          )}
        />
      </div>
    </div>
  )
}

export { AssetCodePage, AssetFormPage } from '@/pages/asset-form'
