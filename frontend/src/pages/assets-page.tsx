import { useEffect, useState } from 'react'
import { toast } from 'sonner'
import { RecordList, RowActions, StatusPill } from '@/components/record-list'
import { ApiError, api, ensureCsrf } from '@/lib/api'
import { useAuth } from '@/lib/auth'

type Option = { id: number; name: string }

type AssetRow = {
  id: number
  asset_code: string
  product_name: string | null
  product_number: string | null
  serial_number: string | null
  location: Option | null
  status: Option | null
  warranty_status: string
}

type Page = {
  data: AssetRow[]
  meta: { current_page: number; last_page: number; total: number }
}

function warrantyLabel(status: string): string {
  if (status === 'expired') return 'Expired'
  if (status === 'expiring') return 'Expiring'
  if (status === 'active') return 'In warranty'
  return 'No warranty'
}

export function AssetsPage() {
  const { can } = useAuth()
  const [page, setPage] = useState(1)
  const [query, setQuery] = useState('')
  const [result, setResult] = useState<Page | null>(null)
  const [reloadKey, setReloadKey] = useState(0)

  useEffect(() => {
    const params = new URLSearchParams({ page: String(page) })
    if (query.trim()) params.set('search', query.trim())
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
  }, [page, query, reloadKey])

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

  return (
    <RecordList
      title="Assets"
      summary={result ? `${result.meta.total} ${result.meta.total === 1 ? 'unit' : 'units'}` : 'Loading…'}
      query={query}
      onQueryChange={(value) => {
        setPage(1)
        setQuery(value)
      }}
      searchPlaceholder="Search asset ID, product, serial, hostname, or IP"
      empty={query.trim() ? 'No assets match this search.' : 'No assets yet. Add a unit from a product type.'}
      addTo={can('assets.create') ? '/assets/new' : undefined}
      addLabel="Add asset"
      loading={!result}
      rows={result?.data ?? []}
      page={page}
      lastPage={result?.meta.last_page ?? 1}
      onPage={setPage}
      columns={[
        { key: 'asset_code', label: 'Asset ID', value: (row) => row.asset_code },
        { key: 'product', label: 'Product', value: (row) => row.product_name ?? '—' },
        { key: 'serial', label: 'Serial', value: (row) => row.serial_number ?? '—' },
        { key: 'location', label: 'Location', value: (row) => row.location?.name ?? '—' },
        { key: 'status', label: 'Status', value: (row) => <StatusPill value={row.status?.name ?? '—'} /> },
        { key: 'warranty', label: 'Warranty', value: (row) => <StatusPill value={warrantyLabel(row.warranty_status)} /> },
      ]}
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
  )
}

export { AssetCodePage, AssetFormPage } from '@/pages/asset-form'
