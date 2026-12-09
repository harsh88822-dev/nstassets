import { useEffect, useMemo, useState } from 'react'
import type { FormEvent } from 'react'
import { Navigate } from 'react-router-dom'
import { toast } from 'sonner'
import { DatePicker } from '@/components/date-picker'
import { Button, ComboBox, Field, FormAlert, FormCard, FormGrid, FormSection, Input, Note, Textarea } from '@/components/ui'
import { ApiError, api, ensureCsrf, fieldError, reportFormError, validationError } from '@/lib/api'
import { useAuth } from '@/lib/auth'
import { formatDate } from '@/lib/utils'

type Option = { id: number; name: string }

type SerialOption = {
  id: number
  asset_code: string
  serial_number: string
  product_name: string | null
  product_number: string | null
  model_name: string | null
  location_name: string | null
  rma_replaced: boolean
  rma_date: string | null
}

type RmaRow = {
  id: number
  asset_code: string | null
  project: Option | null
  product_name: string | null
  old_serial_number: string
  new_serial_number: string
  reason: string | null
  rma_date: string | null
  performed_by: Option | null
  created_at: string | null
}

type Page = {
  data: RmaRow[]
  meta: { current_page: number; last_page: number; total: number }
}

function useDropdown(path: string | null): { options: Option[]; loading: boolean } {
  const [options, setOptions] = useState<Option[]>([])
  const [loading, setLoading] = useState(false)

  useEffect(() => {
    if (!path) {
      setOptions([])
      setLoading(false)
      return
    }
    let active = true
    setLoading(true)
    api<{ data: Option[] }>(path)
      .then((response) => {
        if (active) setOptions(response.data)
      })
      .catch(() => {
        if (active) setOptions([])
      })
      .finally(() => {
        if (active) setLoading(false)
      })
    return () => {
      active = false
    }
  }, [path])

  return { options, loading }
}

async function downloadCsv(path: string, filename: string) {
  await ensureCsrf()
  const response = await fetch(path, { credentials: 'include', headers: { Accept: 'text/csv' } })
  if (!response.ok) throw new Error('Export failed')
  const blob = await response.blob()
  const url = URL.createObjectURL(blob)
  const anchor = document.createElement('a')
  anchor.href = url
  anchor.download = filename
  anchor.click()
  URL.revokeObjectURL(url)
}

export function RmaPage() {
  const { can } = useAuth()
  const [projectId, setProjectId] = useState('')
  const [categoryId, setCategoryId] = useState('')
  const [subcategoryId, setSubcategoryId] = useState('')
  const [productTypeId, setProductTypeId] = useState('')
  const [assetId, setAssetId] = useState('')
  const [newSerial, setNewSerial] = useState('')
  const [rmaDate, setRmaDate] = useState(() => new Date().toISOString().slice(0, 10))
  const [reason, setReason] = useState('')
  const [serials, setSerials] = useState<SerialOption[]>([])
  const [serialsLoading, setSerialsLoading] = useState(false)
  const [error, setError] = useState<unknown>(null)
  const [pending, setPending] = useState(false)
  const [historyPage, setHistoryPage] = useState(1)
  const [history, setHistory] = useState<Page | null>(null)
  const [reloadKey, setReloadKey] = useState(0)

  const projects = useDropdown('/api/v1/projects?dropdown=1')
  const categories = useDropdown('/api/v1/categories?dropdown=1')
  const subcategories = useDropdown(categoryId ? `/api/v1/subcategories?dropdown=1&category_id=${categoryId}` : null)
  const products = useDropdown(subcategoryId ? `/api/v1/product-types?dropdown=1&subcategory_id=${subcategoryId}` : null)

  const serialOptions = useMemo(
    () =>
      serials.map((item) => ({
        id: item.id,
        name: `${item.serial_number} · ${item.asset_code}${item.product_name ? ` · ${item.product_name}` : ''}${item.rma_replaced ? ' · RMA' : ''}`,
      })),
    [serials],
  )

  const selectedSerial = serials.find((item) => String(item.id) === assetId) ?? null
  const canLoadSerials = Boolean(projectId && categoryId && subcategoryId)

  useEffect(() => {
    if (!canLoadSerials) {
      setSerials([])
      setAssetId('')
      return
    }
    let active = true
    setSerialsLoading(true)
    const params = new URLSearchParams({
      project_id: projectId,
      category_id: categoryId,
      subcategory_id: subcategoryId,
    })
    if (productTypeId) params.set('product_type_id', productTypeId)
    api<{ data: SerialOption[] }>(`/api/v1/rmas/serials?${params}`)
      .then((response) => {
        if (!active) return
        setSerials(response.data)
        if (!response.data.some((item) => String(item.id) === assetId)) setAssetId('')
      })
      .catch(() => {
        if (active) {
          setSerials([])
          toast.error('Serial numbers could not be loaded.')
        }
      })
      .finally(() => {
        if (active) setSerialsLoading(false)
      })
    return () => {
      active = false
    }
  }, [projectId, categoryId, subcategoryId, productTypeId, canLoadSerials, reloadKey])

  useEffect(() => {
    if (!can('rma.view')) return
    let active = true
    api<Page>(`/api/v1/rmas?page=${historyPage}`)
      .then((response) => {
        if (active) setHistory(response)
      })
      .catch(() => {
        if (active) toast.error('RMA history could not be loaded.')
      })
    return () => {
      active = false
    }
  }, [historyPage, reloadKey, can])

  if (!can('rma.view')) return <Navigate to="/" replace />

  async function onSubmit(event: FormEvent) {
    event.preventDefault()
    if (!can('rma.create')) return
    setPending(true)
    setError(null)

    const local: Record<string, string> = {}
    if (!projectId) local.project_id = 'Select a project.'
    if (!categoryId) local.category_id = 'Select a category.'
    if (!subcategoryId) local.subcategory_id = 'Select a subcategory.'
    if (!assetId) local.asset_id = 'Select a serial number to replace.'
    if (!newSerial.trim()) local.new_serial_number = 'Enter the new serial number.'
    if (!rmaDate) local.rma_date = 'Enter the RMA date.'
    if (Object.keys(local).length) {
      const failed = validationError(local)
      setError(failed)
      reportFormError(failed)
      setPending(false)
      return
    }

    try {
      await ensureCsrf()
      await api('/api/v1/rmas', {
        method: 'POST',
        body: JSON.stringify({
          asset_id: Number(assetId),
          new_serial_number: newSerial.trim(),
          rma_date: rmaDate,
          reason: reason.trim() || null,
        }),
      })
      toast.success('Serial number updated for RMA.')
      setNewSerial('')
      setRmaDate(new Date().toISOString().slice(0, 10))
      setReason('')
      setAssetId('')
      setReloadKey((value) => value + 1)
    } catch (caught) {
      setError(caught)
      reportFormError(caught, 'RMA could not be saved.')
    } finally {
      setPending(false)
    }
  }

  async function onExport() {
    try {
      await downloadCsv('/api/v1/rmas/export', 'nst-rma-history.csv')
      toast.success('RMA CSV downloaded.')
    } catch {
      toast.error('RMA export failed.')
    }
  }

  return (
    <div className="mx-auto max-w-6xl">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="text-2xl font-semibold tracking-tight text-ink sm:text-3xl">RMA</h1>
          <p className="mt-1 text-sm text-muted">Replace a unit serial number. Inventory updates immediately and the change is kept in history.</p>
        </div>
        {can('rma.export') && (
          <Button type="button" variant="secondary" onClick={() => void onExport()}>
            Download RMA CSV
          </Button>
        )}
      </div>

      {can('rma.create') && (
        <form className="mt-6 space-y-4" onSubmit={(event) => void onSubmit(event)} noValidate>
          <FormAlert error={error} />
          <FormCard>
            <FormSection title="Find the unit" description="Choose project, category, and subcategory. Matching serial numbers appear below.">
              <FormGrid>
                <Field label="Project" htmlFor="project_id" required error={fieldError(error, 'project_id')}>
                  <ComboBox id="project_id" required value={projectId} options={projects.options} loading={projects.loading} placeholder="Select a project" onChange={(value) => { setProjectId(value); setAssetId('') }} />
                </Field>
                <Field label="Category" htmlFor="category_id" required error={fieldError(error, 'category_id')}>
                  <ComboBox id="category_id" required value={categoryId} options={categories.options} loading={categories.loading} placeholder="Select a category" onChange={(value) => { setCategoryId(value); setSubcategoryId(''); setProductTypeId(''); setAssetId('') }} />
                </Field>
                <Field label="Subcategory" htmlFor="subcategory_id" required error={fieldError(error, 'subcategory_id')}>
                  <ComboBox id="subcategory_id" required value={subcategoryId} options={subcategories.options} loading={subcategories.loading} disabled={!categoryId} placeholder={categoryId ? 'Select a subcategory' : 'Select a category first'} onChange={(value) => { setSubcategoryId(value); setProductTypeId(''); setAssetId('') }} />
                </Field>
                <Field label="Product type" htmlFor="product_type_id" hint="Optional. Narrows the serial list.">
                  <ComboBox id="product_type_id" value={productTypeId} options={products.options} loading={products.loading} disabled={!subcategoryId} placeholder={subcategoryId ? 'All products in subcategory' : 'Select a subcategory first'} onChange={(value) => { setProductTypeId(value); setAssetId('') }} />
                </Field>
                <Field wide label="Current serial number" htmlFor="asset_id" required error={fieldError(error, 'asset_id')}>
                  <ComboBox
                    id="asset_id"
                    required
                    value={assetId}
                    options={serialOptions}
                    loading={serialsLoading}
                    disabled={!canLoadSerials}
                    placeholder={canLoadSerials ? (serialOptions.length ? 'Select a serial number' : 'No serials found') : 'Select project, category, and subcategory first'}
                    onChange={setAssetId}
                  />
                </Field>
              </FormGrid>
              {selectedSerial && (
                <div className="mt-4">
                  <Note>
                    {selectedSerial.asset_code}
                    {selectedSerial.product_name ? ` · ${selectedSerial.product_name}` : ''}
                    {selectedSerial.model_name ? ` · ${selectedSerial.model_name}` : ''}
                    {selectedSerial.location_name ? ` · ${selectedSerial.location_name}` : ''}
                    {selectedSerial.rma_replaced ? ' · already RMA’d before' : ''}
                    {selectedSerial.rma_date ? ` · last RMA ${formatDate(selectedSerial.rma_date)}` : ''}
                  </Note>
                </div>
              )}
            </FormSection>
          </FormCard>

          <FormCard>
            <FormSection title="New serial number" description="This becomes the serial on the same asset ID in inventory.">
              <FormGrid>
                <Field label="New serial number" htmlFor="new_serial_number" required error={fieldError(error, 'new_serial_number')}>
                  <Input id="new_serial_number" required value={newSerial} placeholder="Replacement serial" onChange={(event) => setNewSerial(event.target.value)} />
                </Field>
                <Field label="RMA date" htmlFor="rma_date" required error={fieldError(error, 'rma_date')}>
                  <DatePicker id="rma_date" required value={rmaDate} onChange={setRmaDate} />
                </Field>
                <Field wide label="Reason" htmlFor="reason">
                  <Textarea id="reason" rows={3} value={reason} placeholder="Optional RMA note" onChange={(event) => setReason(event.target.value)} />
                </Field>
              </FormGrid>
              <div className="mt-4">
                <Button type="submit" disabled={pending}>{pending ? 'Saving…' : 'Update serial'}</Button>
              </div>
            </FormSection>
          </FormCard>
        </form>
      )}

      <section className="mt-8 overflow-hidden rounded-xl border border-line bg-card">
        <div className="border-b border-line px-4 py-3">
          <h2 className="text-sm font-medium text-ink">RMA history</h2>
          <p className="text-sm text-muted">{history ? `${history.meta.total} replacement${history.meta.total === 1 ? '' : 's'}` : 'Loading…'}</p>
        </div>
        {!history && <p className="px-4 py-8 text-sm text-muted">Loading…</p>}
        {history && history.data.length === 0 && <p className="px-4 py-8 text-sm text-muted">No RMA replacements yet.</p>}
        {history && history.data.length > 0 && (
          <div className="overflow-x-auto">
            <table className="min-w-full text-left text-sm">
              <thead className="border-b border-line bg-paper/60 text-muted">
                <tr>
                  <th className="px-4 py-3 font-medium">RMA date</th>
                  <th className="px-4 py-3 font-medium">Asset ID</th>
                  <th className="px-4 py-3 font-medium">Project</th>
                  <th className="px-4 py-3 font-medium">Product</th>
                  <th className="px-4 py-3 font-medium">Old serial</th>
                  <th className="px-4 py-3 font-medium">New serial</th>
                  <th className="px-4 py-3 font-medium">By</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-line">
                {history.data.map((row) => (
                  <tr key={row.id} className="bg-[#fff7ed] text-ink dark:bg-[#3a2718]/40">
                    <td className="whitespace-nowrap px-4 py-3">{formatDate(row.rma_date ?? row.created_at)}</td>
                    <td className="whitespace-nowrap px-4 py-3 font-medium">{row.asset_code ?? '—'}</td>
                    <td className="whitespace-nowrap px-4 py-3">{row.project?.name ?? '—'}</td>
                    <td className="whitespace-nowrap px-4 py-3">{row.product_name ?? '—'}</td>
                    <td className="whitespace-nowrap px-4 py-3">{row.old_serial_number}</td>
                    <td className="whitespace-nowrap px-4 py-3">{row.new_serial_number}</td>
                    <td className="whitespace-nowrap px-4 py-3">{row.performed_by?.name ?? '—'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        {history && history.meta.last_page > 1 && (
          <div className="flex items-center justify-between border-t border-line px-4 py-3">
            <Button type="button" variant="secondary" size="sm" disabled={historyPage <= 1} onClick={() => setHistoryPage((current) => Math.max(1, current - 1))}>
              Previous
            </Button>
            <p className="text-sm text-muted">
              Page {history.meta.current_page} of {history.meta.last_page}
            </p>
            <Button type="button" variant="secondary" size="sm" disabled={historyPage >= history.meta.last_page} onClick={() => setHistoryPage((current) => current + 1)}>
              Next
            </Button>
          </div>
        )}
      </section>
    </div>
  )
}
