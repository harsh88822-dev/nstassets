import { useCallback, useEffect, useMemo, useState } from 'react'
import type { FormEvent } from 'react'
import { Navigate, useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { Eye } from 'lucide-react'
import { ActionToolbar, IconActionLink } from '@/components/action-bar'
import { DatePicker } from '@/components/date-picker'
import { RecordList } from '@/components/record-list'
import { LookupCombo } from '@/components/quick-add'
import { Button, ButtonLink, ComboBox, Field, FormActions, FormAlert, FormCard, FormGrid, FormPage, FormSection, Input, Note, Textarea } from '@/components/ui'
import { api, apiUrl, ensureCsrf, fieldError, reportFormError, validationError } from '@/lib/api'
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
  asset_id: number | null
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

function useDropdown(path: string | null): { options: Option[]; loading: boolean; remember: (option: Option) => void } {
  const [options, setOptions] = useState<Option[]>([])
  const [loading, setLoading] = useState(false)

  function remember(option: Option) {
    setOptions((current) => current.some((item) => item.id === option.id) ? current : [...current, option])
  }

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

  return { options, loading, remember }
}

async function downloadCsv(path: string, filename: string) {
  await ensureCsrf()
  const response = await fetch(apiUrl(path), { credentials: 'include', headers: { Accept: 'text/csv' } })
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
  const [query, setQuery] = useState('')
  const [page, setPage] = useState(1)
  const [result, setResult] = useState<Page | null>(null)

  useEffect(() => {
    if (!can('rma.view')) return
    let active = true
    const params = new URLSearchParams({ page: String(page), per_page: '15' })
    if (query.trim()) params.set('search', query.trim())
    api<Page>(`/api/v1/rmas?${params}`)
      .then((response) => {
        if (active) setResult(response)
      })
      .catch(() => {
        if (active) toast.error('RMA history could not be loaded.')
      })
    return () => {
      active = false
    }
  }, [page, query, can])

  if (!can('rma.view')) return <Navigate to="/" replace />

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
      <div className="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-end sm:justify-between">
        <div className="min-w-0">
          <h1 className="text-2xl font-semibold tracking-tight text-ink">RMA</h1>
          <p className="mt-1 text-sm text-muted">{result ? `${result.meta.total} replacement${result.meta.total === 1 ? '' : 's'}` : 'Loading…'}</p>
        </div>
        <div className="flex w-full flex-col gap-2 sm:w-auto sm:flex-row">
          {can('rma.export') && (
            <Button type="button" variant="secondary" className="w-full sm:w-auto" onClick={() => void onExport()}>
              Download RMA CSV
            </Button>
          )}
          {can('rma.create') && <ButtonLink className="w-full sm:w-auto" to="/rma/new">New RMA</ButtonLink>}
        </div>
      </div>

      <div className="mt-2">
        <RecordList
          hideHeader
          title="RMA"
          summary=""
          query={query}
          onQueryChange={(value) => {
            setPage(1)
            setQuery(value)
          }}
          searchPlaceholder="Search asset ID or serial number"
          empty={query.trim() ? 'No RMA records match this search.' : 'No RMA replacements yet.'}
          loading={!result}
          rows={result?.data ?? []}
          page={page}
          lastPage={result?.meta.last_page ?? 1}
          onPage={setPage}
          rowClassName={() => 'bg-[#fff7ed] dark:bg-[#3a2718]/40'}
          columns={[
            { key: 'rma_date', label: 'RMA date', value: (row) => formatDate(row.rma_date ?? row.created_at) },
            { key: 'asset', label: 'Asset ID', value: (row) => row.asset_code ?? '—' },
            { key: 'project', label: 'Project', value: (row) => row.project?.name ?? '—' },
            { key: 'product', label: 'Product', value: (row) => row.product_name ?? '—' },
            { key: 'old', label: 'Old serial', value: (row) => row.old_serial_number },
            { key: 'new', label: 'New serial', value: (row) => row.new_serial_number },
            { key: 'by', label: 'By', value: (row) => row.performed_by?.name ?? '—' },
          ]}
          actions={(row) =>
            row.asset_id ? (
              <div className="flex justify-end">
                <ActionToolbar>
                  <IconActionLink to={`/assets/${row.asset_id}?view=1`} label="View">
                    <Eye className="size-3.5" strokeWidth={1.75} aria-hidden="true" />
                  </IconActionLink>
                </ActionToolbar>
              </div>
            ) : (
              <span className="text-sm text-muted">—</span>
            )
          }
        />
      </div>
    </div>
  )
}

export function RmaFormPage() {
  const { can } = useAuth()
  const navigate = useNavigate()
  const [projectId, setProjectId] = useState('')
  const [categoryId, setCategoryId] = useState('')
  const [subcategoryId, setSubcategoryId] = useState('')
  const [productTypeId, setProductTypeId] = useState('')
  const [assetId, setAssetId] = useState('')
  const [serialSearch, setSerialSearch] = useState('')
  const [newSerial, setNewSerial] = useState('')
  const [rmaDate, setRmaDate] = useState(() => new Date().toISOString().slice(0, 10))
  const [reason, setReason] = useState('')
  const [serials, setSerials] = useState<SerialOption[]>([])
  const [serialsMeta, setSerialsMeta] = useState<{ has_more: boolean; returned: number } | null>(null)
  const [serialsLoading, setSerialsLoading] = useState(false)
  const [error, setError] = useState<unknown>(null)
  const [pending, setPending] = useState(false)

  const projects = useDropdown('/api/v1/projects?dropdown=1')
  const categories = useDropdown('/api/v1/categories?dropdown=1')
  const subcategories = useDropdown(categoryId ? `/api/v1/subcategories?dropdown=1&category_id=${categoryId}` : null)
  const products = useDropdown(subcategoryId ? `/api/v1/product-types?dropdown=1&subcategory_id=${subcategoryId}` : null)

  const onSerialSearch = useCallback((value: string) => {
    setSerialSearch(value)
  }, [])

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
      setSerialsMeta(null)
      setAssetId('')
      return
    }
    let active = true
    setSerialsLoading(true)
    const params = new URLSearchParams({
      project_id: projectId,
      category_id: categoryId,
      subcategory_id: subcategoryId,
      limit: '40',
    })
    if (productTypeId) params.set('product_type_id', productTypeId)
    if (serialSearch.trim()) params.set('search', serialSearch.trim())
    api<{ data: SerialOption[]; meta: { has_more: boolean; returned: number } }>(`/api/v1/rmas/serials?${params}`)
      .then((response) => {
        if (!active) return
        setSerials(response.data)
        setSerialsMeta(response.meta)
        if (!response.data.some((item) => String(item.id) === assetId)) setAssetId('')
      })
      .catch(() => {
        if (active) {
          setSerials([])
          setSerialsMeta(null)
          toast.error('Serial numbers could not be loaded.')
        }
      })
      .finally(() => {
        if (active) setSerialsLoading(false)
      })
    return () => {
      active = false
    }
  }, [projectId, categoryId, subcategoryId, productTypeId, serialSearch, canLoadSerials])

  if (!can('rma.create')) return <Navigate to="/rma" replace />

  async function onSubmit(event: FormEvent) {
    event.preventDefault()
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
      navigate('/rma')
    } catch (caught) {
      setError(caught)
      reportFormError(caught, 'RMA could not be saved.')
    } finally {
      setPending(false)
    }
  }

  return (
    <FormPage title="New RMA" description="Find the unit, enter the replacement serial, and save. Inventory updates immediately.">
      <div className="mb-4">
        <ButtonLink to="/rma" variant="secondary" size="sm">Back to list</ButtonLink>
      </div>
      <form className="space-y-3" onSubmit={(event) => void onSubmit(event)} noValidate>
        <FormAlert error={error} />
        <FormCard>
          <FormSection title="Find the unit" description="Choose project, category, and subcategory. Search the serial list to narrow large inventories.">
            <FormGrid>
              <Field label="Project" htmlFor="project_id" required error={fieldError(error, 'project_id')}>
                <LookupCombo id="project_id" catalog="projects" required value={projectId} options={projects.options} loading={projects.loading} placeholder="Select a project" onChange={(value) => { setProjectId(value); setAssetId('') }} onCreated={(created) => projects.remember({ id: created.id, name: created.name })} />
              </Field>
              <Field label="Category" htmlFor="category_id" required error={fieldError(error, 'category_id')}>
                <LookupCombo id="category_id" catalog="categories" required value={categoryId} options={categories.options} loading={categories.loading} placeholder="Select a category" onChange={(value) => { setCategoryId(value); setSubcategoryId(''); setProductTypeId(''); setAssetId('') }} onCreated={(created) => categories.remember({ id: created.id, name: created.name })} />
              </Field>
              <Field label="Subcategory" htmlFor="subcategory_id" required error={fieldError(error, 'subcategory_id')}>
                <LookupCombo id="subcategory_id" catalog="subcategories" required value={subcategoryId} options={subcategories.options} loading={subcategories.loading} disabled={!categoryId} createDefaults={{ category_id: categoryId }} placeholder={categoryId ? 'Select a subcategory' : 'Select a category first'} onChange={(value) => { setSubcategoryId(value); setProductTypeId(''); setAssetId('') }} onCreated={(created) => subcategories.remember({ id: created.id, name: created.name })} />
              </Field>
              <Field label="Product" htmlFor="product_type_id" hint="Optional. Narrows the serial list.">
                <LookupCombo id="product_type_id" catalog="product-types" value={productTypeId} options={products.options} loading={products.loading} disabled={!subcategoryId} createDefaults={{ category_id: categoryId, subcategory_id: subcategoryId }} placeholder={subcategoryId ? 'All products in subcategory' : 'Select a subcategory first'} onChange={(value) => { setProductTypeId(value); setAssetId('') }} onCreated={(created) => products.remember({ id: created.id, name: created.name })} />
              </Field>
              <Field label="Current serial number" htmlFor="asset_id" required error={fieldError(error, 'asset_id')} hint={serialsMeta?.has_more ? 'Showing the first matches. Keep typing in the serial search to narrow further.' : undefined}>
                <ComboBox
                  id="asset_id"
                  required
                  value={assetId}
                  options={serialOptions}
                  loading={serialsLoading}
                  disabled={!canLoadSerials}
                  localFilter={false}
                  onSearchChange={onSerialSearch}
                  searchHint={serialsMeta ? `Showing ${serialsMeta.returned} serial${serialsMeta.returned === 1 ? '' : 's'}${serialsMeta.has_more ? ' · type to find more' : ''}` : undefined}
                  placeholder={canLoadSerials ? (serialOptions.length ? 'Select a serial number' : 'No serials found') : 'Select project, category, and subcategory first'}
                  onChange={setAssetId}
                />
              </Field>
            </FormGrid>
            {selectedSerial && (
              <div className="mt-2">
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
          </FormSection>
        </FormCard>

        <FormActions
          primary={<Button className="w-full sm:w-auto" type="submit" disabled={pending}>{pending ? 'Saving…' : 'Update serial'}</Button>}
          secondary={<Button className="w-full sm:w-auto" type="button" variant="secondary" onClick={() => navigate('/rma')}>Cancel</Button>}
        />
      </form>
    </FormPage>
  )
}
