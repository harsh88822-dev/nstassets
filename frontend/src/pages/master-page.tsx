import { useEffect, useRef, useState } from 'react'
import type { FormEvent } from 'react'
import { useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { toast } from 'sonner'
import { PageActionBar } from '@/components/action-bar'
import { DatePicker } from '@/components/date-picker'
import { inactiveRowClass, isInactiveValue, RecordList, RowActions, StatusPill } from '@/components/record-list'
import { LookupCombo } from '@/components/quick-add'
import type { QuickCatalog } from '@/components/quick-add'
import { Button, CheckField, ComboBox, DetailList, Field, FormActions, FormAlert, FormCard, FormGrid, FormPage, FormSection, Input, Note, Textarea } from '@/components/ui'
import { ApiError, api, apiUrl, ensureCsrf, fieldError, reportFormError, validationError } from '@/lib/api'
import { formatDate, formatDateTime } from '@/lib/utils'
import { catalogByKey, LOCATION_PARENTS } from '@/lib/catalogs'
import type { CatalogField } from '@/lib/catalogs'
import { useAuth } from '@/lib/auth'
import { finiteNumber, validEmail } from '@/lib/validate'

type CatalogRecord = {
  id: number
  [key: string]: unknown
}

type CurrencyHistoryRow = {
  id: number
  old_values: Record<string, unknown> | null
  new_values: Record<string, unknown>
  changed_by: string | null
  changed_at: string | null
}

type Page = {
  data: CatalogRecord[]
  meta: { current_page: number; last_page: number; total: number }
}

type Option = { id: number | string; name: string }


function labelOf(singular: string): string {
  return `${singular[0].toUpperCase()}${singular.slice(1)}`
}

function fieldBucket(field: CatalogField): 'classification' | 'details' | 'status' {
  if (field.kind === 'status' || field.kind === 'boolean' || field.name === 'slug' || field.name === 'sort_order') return 'status'
  if (field.source || field.locationParent || field.places || field.options || field.name === 'model') return 'classification'
  return 'details'
}

function personName(value: unknown): string {
  if (value && typeof value === 'object' && 'name' in value && (value as { name?: unknown }).name) {
    return String((value as { name: unknown }).name)
  }
  return '—'
}

function display(row: CatalogRecord, key: string): string {
  const value = key.split('.').reduce<unknown>((current, part) => {
    if (current && typeof current === 'object' && part in (current as Record<string, unknown>)) {
      return (current as Record<string, unknown>)[part]
    }
    return undefined
  }, row)

  if (typeof value === 'boolean') return value ? 'Yes' : 'No'
  if (value == null || value === '') return '—'
  const text = String(value)
  if (/(_date|_at)$/i.test(key) || /^\d{4}-\d{2}-\d{2}/.test(text)) {
    return text.includes(' ') || text.includes('T') ? formatDateTime(text) : formatDate(text)
  }
  return text
}

function blankValues(fields: CatalogField[]): Record<string, string> {
  const values: Record<string, string> = {}
  for (const field of fields) {
    if (field.kind === 'status') values[field.name] = 'active'
    else if (field.kind === 'boolean') values[field.name] = field.defaultOn === false ? 'false' : 'true'
    else values[field.name] = ''
  }
  return values
}

function valuesFromRecord(fields: CatalogField[], record: CatalogRecord): Record<string, string> {
  const values = blankValues(fields)
  for (const field of fields) {
    const raw = record[field.name]
    if (field.kind === 'boolean') values[field.name] = raw ? 'true' : 'false'
    else if (raw && typeof raw === 'object' && 'name' in raw) values[field.name] = String((raw as { name?: unknown }).name ?? '')
    else if (raw == null) values[field.name] = ''
    else values[field.name] = String(raw)
  }
  return values
}

function relationKey(field: CatalogField): string {
  return field.relation ?? field.name.replace(/_id$/, '')
}

function partyAddressesMatch(values: Record<string, unknown>): boolean {
  const parts = ['address', 'state', 'city'] as const
  const filled = parts.some((part) => String(values[`billing_${part}`] ?? '').trim() !== '')
  return filled && parts.every((part) => String(values[`billing_${part}`] ?? '') === String(values[`shipping_${part}`] ?? ''))
}

function copyBillingToShipping(values: Record<string, string>): Record<string, string> {
  return {
    ...values,
    shipping_address: values.billing_address ?? '',
    shipping_state: values.billing_state ?? '',
    shipping_city: values.billing_city ?? '',
  }
}

function payloadFrom(fields: CatalogField[], values: Record<string, string>): Record<string, unknown> {
  const payload: Record<string, unknown> = {}
  for (const field of fields) {
    if (field.readOnly) continue
    const value = values[field.name] ?? ''
    if (field.kind === 'boolean') {
      payload[field.name] = value === 'true'
      continue
    }
    if (field.kind === 'number') {
      payload[field.name] = value === '' ? null : Number(value)
      continue
    }
    if (field.source || field.locationParent) {
      payload[field.name] = value === '' ? null : Number(value)
      continue
    }
    if (field.places) {
      payload[field.name] = value === '' ? null : value
      continue
    }
    if (field.kind === 'status') {
      payload[field.name] = value
      continue
    }
    payload[field.name] = field.required ? value : value === '' ? null : value
  }
  return payload
}

type ProductImportResult = {
  data: {
    filename: string
    total_rows: number
    success_rows: number
    error_rows: number
    errors: { row: number; field: string | null; message: string }[]
  }
}

async function downloadProductTemplate() {
  await ensureCsrf()
  const response = await fetch(apiUrl('/api/v1/product-types/import/template'), {
    credentials: 'include',
    headers: { Accept: 'text/csv' },
  })
  if (!response.ok) throw new Error('Template download failed')
  const blob = await response.blob()
  const url = URL.createObjectURL(blob)
  const anchor = document.createElement('a')
  anchor.href = url
  anchor.download = 'nst-product-import-template.csv'
  anchor.click()
  URL.revokeObjectURL(url)
}

export function MasterListPage({ catalog }: { catalog: string }) {
  const definition = catalogByKey(catalog)
  const { can } = useAuth()
  const [page, setPage] = useState(1)
  const [query, setQuery] = useState('')
  const [result, setResult] = useState<Page | null>(null)
  const [reloadKey, setReloadKey] = useState(0)
  const fileRef = useRef<HTMLInputElement>(null)
  const [importing, setImporting] = useState(false)
  const [importResult, setImportResult] = useState<ProductImportResult['data'] | null>(null)

  useEffect(() => {
    setPage(1)
    setQuery('')
    setResult(null)
  }, [catalog])

  useEffect(() => {
    const params = new URLSearchParams({ page: String(page) })
    if (query.trim()) params.set('search', query.trim())
    let cancelled = false
    setResult(null)
    api<Page>(`/api/v1/${catalog}?${params.toString()}`)
      .then((response) => {
        if (!cancelled) setResult(response)
      })
      .catch(() => {
        if (!cancelled) toast.error(`${definition.title} could not be loaded.`)
      })
    return () => {
      cancelled = true
    }
  }, [catalog, definition.title, page, query, reloadKey])

  async function remove(id: number) {
    try {
      await ensureCsrf()
      await api(`/api/v1/${catalog}/${id}`, { method: 'DELETE' })
      toast.success(`${labelOf(definition.singular)} deleted.`)
      setReloadKey((value) => value + 1)
    } catch (caught) {
      toast.error(caught instanceof ApiError ? (fieldError(caught, 'record') ?? caught.message) : 'Delete failed.')
    }
  }

  async function onProductTemplate() {
    try {
      await downloadProductTemplate()
      toast.success('Template downloaded.')
    } catch {
      toast.error('Template could not be downloaded.')
    }
  }

  async function onProductImport(file: File | null) {
    if (!file) return
    setImporting(true)
    setImportResult(null)
    try {
      await ensureCsrf()
      const body = new FormData()
      body.append('file', file)
      const response = await api<ProductImportResult>('/api/v1/product-types/import', { method: 'POST', body })
      setImportResult(response.data)
      if (response.data.success_rows > 0) {
        toast.success(`${response.data.success_rows} product${response.data.success_rows === 1 ? '' : 's'} imported.`)
        setReloadKey((value) => value + 1)
      } else {
        toast.error('No products were imported. Check the row errors.')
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
    <div>
      {catalog === 'product-types' && can('products.create') && (
        <div className="mb-3 flex flex-col gap-2 sm:flex-row sm:flex-wrap">
          <Button type="button" variant="secondary" className="w-full sm:w-auto" onClick={() => void onProductTemplate()}>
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
            onChange={(event) => void onProductImport(event.target.files?.[0] ?? null)}
          />
        </div>
      )}
      {importResult && catalog === 'product-types' && (
        <div className="mb-3 space-y-2">
          <Note>
            Imported {importResult.success_rows} of {importResult.total_rows} row{importResult.total_rows === 1 ? '' : 's'} from {importResult.filename}.
            {importResult.error_rows > 0 ? ` ${importResult.error_rows} row${importResult.error_rows === 1 ? '' : 's'} failed.` : ''}
          </Note>
          {importResult.errors.length > 0 && (
            <div className="overflow-hidden rounded-xl border border-line bg-card">
              <ul className="divide-y divide-line text-sm">
                {importResult.errors.map((item) => (
                  <li key={`${item.row}-${item.message}`} className="px-3 py-2 text-danger">Row {item.row}: {item.message}</li>
                ))}
              </ul>
            </div>
          )}
        </div>
      )}
    <RecordList
      title={definition.title}
      summary={result ? `${result.meta.total} ${result.meta.total === 1 ? 'record' : 'records'}` : 'Loading…'}
      query={query}
      onQueryChange={(value) => {
        setPage(1)
        setQuery(value)
      }}
      searchPlaceholder={definition.search}
      addTo={can(`${definition.permission}.create`) ? `/${catalog}/new` : undefined}
      addLabel={`New ${definition.singular}`}
      loading={!result}
      empty={`No ${definition.title.toLowerCase()} match this search.`}
      rows={result?.data ?? []}
      page={page}
      lastPage={result?.meta.last_page ?? 1}
      onPage={setPage}
      columns={definition.columns.map((column) => ({
        key: column.key,
        label: column.label,
        value: (row) => {
          const text = display(row, column.key)
          if (column.key === 'status' || column.key === 'is_active') {
            const label = text === 'active' || text === 'Yes' ? 'Active' : text === 'inactive' || text === 'No' ? 'Inactive' : text
            return <StatusPill value={label} />
          }
          return text
        },
      }))}
      rowClassName={(row) => {
        const status = row.status ?? row.is_active
        return isInactiveValue(status) ? inactiveRowClass : undefined
      }}
      actions={(row) => (
        <RowActions
          viewTo={`/${catalog}/${row.id}?view=1`}
          editTo={`/${catalog}/${row.id}`}
          canEdit={can(`${definition.permission}.edit`)}
          canDelete={can(`${definition.permission}.delete`)}
          onDelete={() => remove(row.id)}
        />
      )}
    />
    </div>
  )
}

export function MasterFormPage({ catalog }: { catalog: string }) {
  const definition = catalogByKey(catalog)
  const { id } = useParams()
  const navigate = useNavigate()
  const { can } = useAuth()
  const [params] = useSearchParams()
  const editing = Boolean(id)
  const viewing = editing && params.get('view') === '1'
  const editable = editing ? can(`${definition.permission}.edit`) : can(`${definition.permission}.create`)
  const [record, setRecord] = useState<CatalogRecord | null>(null)
  const [values, setValues] = useState<Record<string, string>>(() => blankValues(definition.fields))
  const [sameAsBilling, setSameAsBilling] = useState(false)
  const [options, setOptions] = useState<Record<string, Option[]>>({})
  const [error, setError] = useState<unknown>(null)
  const [pending, setPending] = useState(false)
  const [confirmingDelete, setConfirmingDelete] = useState(false)
  const [currencyHistory, setCurrencyHistory] = useState<CurrencyHistoryRow[]>([])

  const dependencyKey = definition.fields
    .flatMap((field) => {
      if (field.locationParent) return [values.type ?? '']
      if (field.filterBy) return [values[field.filterBy.field] ?? '']
      return []
    })
    .join('|')

  useEffect(() => {
    if (!id) {
      setRecord(null)
      setValues(blankValues(definition.fields))
      setSameAsBilling(false)
      return
    }
    let cancelled = false
    api<{ data: CatalogRecord }>(`/api/v1/${catalog}/${id}`)
      .then((response) => {
        if (cancelled) return
        setRecord(response.data)
        setValues(valuesFromRecord(definition.fields, response.data))
        setSameAsBilling(partyAddressesMatch(response.data))
      })
      .catch(() => {
        if (!cancelled) toast.error(`This ${definition.singular} could not be loaded.`)
      })
    return () => {
      cancelled = true
    }
  }, [catalog, definition.fields, definition.singular, id, viewing])

  useEffect(() => {
    if (catalog !== 'currencies' || !id) {
      setCurrencyHistory([])
      return
    }
    let cancelled = false
    api<{ data: CurrencyHistoryRow[] }>(`/api/v1/currencies/${id}/history`)
      .then((response) => {
        if (!cancelled) setCurrencyHistory(response.data)
      })
      .catch(() => {
        if (!cancelled) setCurrencyHistory([])
      })
    return () => {
      cancelled = true
    }
  }, [catalog, id, viewing, record?.updated_at])

  useEffect(() => {
    const fields = definition.fields.filter((field) => field.source || field.locationParent || field.places)
    if (fields.length === 0) return
    let cancelled = false

    async function load() {
      const next: Record<string, Option[]> = {}
      await Promise.all(
        fields.map(async (field) => {
          if (field.places) {
            const params = new URLSearchParams({ kind: field.places })
            if (field.filterBy) {
              const selected = values[field.filterBy.field]
              if (!selected) {
                next[field.name] = []
                return
              }
              params.set(field.filterBy.param, selected)
            }
            const response = await api<{ data: Option[] }>(`/api/v1/locations/places?${params.toString()}`)
            next[field.name] = response.data
            return
          }
          const params = new URLSearchParams({ dropdown: '1' })
          if (field.locationParent) {
            const parentType = LOCATION_PARENTS[values.type ?? '']
            if (!parentType) {
              next[field.name] = []
              return
            }
            params.set('type', parentType)
            const response = await api<{ data: Option[] }>(`/api/v1/locations?${params.toString()}`)
            next[field.name] = response.data
            return
          }
          if (field.filterBy) {
            const selected = values[field.filterBy.field]
            if (!selected) {
              next[field.name] = []
              return
            }
            params.set(field.filterBy.param, selected)
          }
          const response = await api<{ data: Option[] }>(`/api/v1/${field.source}?${params.toString()}`)
          next[field.name] = response.data
        }),
      )
      if (!cancelled) setOptions(next)
    }

    load().catch(() => {
      if (!cancelled) toast.error('Dropdown lists could not be loaded.')
    })

    return () => {
      cancelled = true
    }
    // Reload only when a parent dropdown changes. Typing in other fields must not refetch.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [definition.fields, dependencyKey])

  function changeField(name: string, value: string) {
    setValues((current) => {
      const next = { ...current, [name]: value }
      const queue = [name]
      const cleared = new Set<string>()
      while (queue.length > 0) {
        const source = queue.shift()
        if (!source) break
        for (const field of definition.fields) {
          if (field.filterBy?.field === source && !cleared.has(field.name)) {
            next[field.name] = ''
            cleared.add(field.name)
            queue.push(field.name)
          }
          if (field.locationParent && source === 'type' && !cleared.has(field.name)) {
            next[field.name] = ''
            cleared.add(field.name)
          }
        }
      }
      if ((catalog === 'customers' || catalog === 'end-customers') && sameAsBilling) {
        return copyBillingToShipping(next)
      }
      return next
    })
    const dependents = definition.fields.filter((field) => field.filterBy?.field === name && field.places)
    if (dependents.length > 0) {
      setOptions((current) => {
        const next = { ...current }
        for (const field of dependents) next[field.name] = []
        return next
      })
    }
  }

  async function reloadPlaces(field: CatalogField) {
    if (!field.places) return
    const params = new URLSearchParams({ kind: field.places })
    if (field.filterBy) {
      const selected = values[field.filterBy.field]
      if (!selected) {
        setOptions((current) => ({ ...current, [field.name]: [] }))
        return
      }
      params.set(field.filterBy.param, selected)
    }
    try {
      const response = await api<{ data: Option[] }>(`/api/v1/locations/places?${params.toString()}`)
      setOptions((current) => ({ ...current, [field.name]: response.data }))
    } catch {
      toast.error('Dropdown lists could not be loaded.')
    }
  }

  function choices(field: CatalogField): Option[] {
    const list = options[field.name] ?? []
    const related = record?.[relationKey(field)]
    if (related && typeof related === 'object' && 'id' in related && 'name' in related) {
      const current = related as Option
      if (!list.some((item) => item.id === current.id)) return [current, ...list]
    }
    const currentValue = values[field.name]
    if (field.places && currentValue && !list.some((item) => String(item.id) === currentValue)) {
      return [{ id: currentValue, name: currentValue }, ...list]
    }
    return list
  }

  async function onSubmit(event: FormEvent) {
    event.preventDefault()
    setPending(true)
    setError(null)

    const local: Record<string, string> = {}
    for (const field of definition.fields) {
      if (!visible(field) || field.readOnly || (field.hideOnCreate && !editing)) continue
      const value = values[field.name] ?? ''
      if (field.required && value.trim() === '') {
        const label = field.label.toLowerCase()
        local[field.name] = field.kind === 'select' || field.kind === 'status' || Boolean(field.source) || Boolean(field.places)
          ? `Select ${label === 'status' ? 'Active or Inactive' : `a ${label}`}.`
          : `Enter a ${label}.`
        continue
      }
      if (field.kind === 'email' && value.trim() && !validEmail(value)) {
        local[field.name] = 'Enter a valid email address.'
      }
      if (field.kind === 'number' && value.trim() && finiteNumber(value) === null) {
        local[field.name] = 'Enter a valid number.'
      }
    }
    if (catalog === 'contracts') {
      const start = values.start_date ?? ''
      const end = values.end_date ?? ''
      if (start && end && end < start) local.end_date = 'End date cannot be before the start date.'
    }
    if (catalog === 'customers' || catalog === 'end-customers') {
      if ((values.billing_city ?? '').trim() && !(values.billing_state ?? '').trim()) local.billing_state = 'Select a billing state.'
      if (!sameAsBilling && (values.shipping_city ?? '').trim() && !(values.shipping_state ?? '').trim()) local.shipping_state = 'Select a shipping state.'
    }
    if (catalog === 'locations') {
      const filled = ['state', 'city', 'address'].some((key) => (values[key] ?? '').trim() !== '')
      if (!filled) local.city = 'Enter a state, city, or address.'
    }
    if (Object.keys(local).length) {
      const failed = validationError(local)
      setError(failed)
      reportFormError(failed)
      setPending(false)
      return
    }

    try {
      await ensureCsrf()
      const saved = sameAsBilling ? copyBillingToShipping(values) : values
      const body = JSON.stringify(payloadFrom(definition.fields, saved))
      if (editing) {
        await api(`/api/v1/${catalog}/${id}`, { method: 'PUT', body })
        toast.success(`${labelOf(definition.singular)} updated.`)
        navigate(`/${catalog}/${id}?view=1`)
      } else {
        const created = await api<{ data: { id: number } }>(`/api/v1/${catalog}`, { method: 'POST', body })
        toast.success(`${labelOf(definition.singular)} created.`)
        navigate(`/${catalog}/${created.data.id}?view=1`)
      }
    } catch (caught) {
      setError(caught)
      reportFormError(caught, `${labelOf(definition.singular)} could not be saved.`)
    } finally {
      setPending(false)
    }
  }

  async function remove() {
    if (!id) return
    if (!confirmingDelete) {
      setConfirmingDelete(true)
      return
    }
    try {
      await ensureCsrf()
      await api(`/api/v1/${catalog}/${id}`, { method: 'DELETE' })
      toast.success(`${labelOf(definition.singular)} deleted.`)
      navigate(`/${catalog}`)
    } catch (caught) {
      const message = caught instanceof ApiError ? (fieldError(caught, 'record') ?? caught.message) : 'Delete failed.'
      toast.error(message)
    }
  }

  function shown(field: CatalogField): string {
    if (field.source || field.locationParent) {
      const related = record?.[relationKey(field)]
      if (related && typeof related === 'object' && 'name' in related) return String((related as Option).name)
    }
    if (field.places) return values[field.name] || '—'
    if (field.options) return field.options.find((option) => option.value === values[field.name])?.label ?? '—'
    if (field.kind === 'status') return values[field.name] === 'inactive' ? 'Inactive' : 'Active'
    if (field.kind === 'boolean') return values[field.name] === 'true' ? 'Yes' : 'No'
    if (field.kind === 'date') return formatDate(values[field.name])
    return values[field.name] || '—'
  }

  function visible(field: CatalogField): boolean {
    if (field.hideOnCreate && !editing) return false
    if (field.locationParent && !LOCATION_PARENTS[values.type ?? '']) return false
    return true
  }

  const classificationFields = definition.fields.filter((field) => visible(field) && fieldBucket(field) === 'classification')
  const detailFields = definition.fields.filter((field) => visible(field) && fieldBucket(field) === 'details')
  const statusFields = definition.fields.filter((field) => visible(field) && fieldBucket(field) === 'status')
  const partyCatalog = catalog === 'customers' || catalog === 'end-customers'
  const groups = (partyCatalog ? [
    {
      title: '',
      fields: definition.fields.filter((field) => visible(field) && !field.name.startsWith('billing_') && !field.name.startsWith('shipping_')),
    },
    {
      title: 'Billing address',
      description: 'Address used for billing. Select the state, then the city.',
      fields: definition.fields.filter((field) => visible(field) && field.name.startsWith('billing_')),
    },
    {
      title: 'Shipping address',
      description: 'Address used for delivery. Select the state, then the city.',
      fields: definition.fields.filter((field) => visible(field) && field.name.startsWith('shipping_')),
    },
  ] : [
    {
      title: classificationFields.length && detailFields.length ? 'Classification' : '',
      description: classificationFields.length && detailFields.length
        ? (catalog === 'locations' ? 'Select the state, then the city for this location.' : catalog === 'product-types' ? 'Choose the category, subcategory, and brand. The model is typed on this product.' : 'Related records come first. Each following list uses the choice above it.')
        : undefined,
      fields: classificationFields,
    },
    {
      title: classificationFields.length && detailFields.length ? 'Details' : '',
      description: classificationFields.length && detailFields.length
        ? (catalog === 'locations' ? 'State, city, and address can be left blank if another part of the location is filled.' : 'The name and the other information stored on this record.')
        : undefined,
      fields: [...detailFields, ...statusFields],
    },
  ]).filter((group) => group.fields.length > 0)

  const locationHeading = locationLabel(values.address, values.city, values.state)
  const heading = viewing
    ? (catalog === 'locations' ? (locationHeading || values.name) : '') || values.name || values.address || values.city || values.contract_number || labelOf(definition.singular)
    : editing
      ? `Edit ${definition.singular}`
      : `New ${definition.singular}`

  if (editing && !record) {
    return (
      <FormPage title={heading} description={`Loading this ${definition.singular}.`}>
        <p className="text-sm text-muted">Loading…</p>
      </FormPage>
    )
  }

  return (
    <FormPage title={heading} description={viewing ? `Saved ${definition.singular}. Use Edit to change it.` : 'Fill each section, then save. Required fields are marked.'}>
      <PageActionBar
        backTo={`/${catalog}`}
        viewTo={editing && !viewing ? `/${catalog}/${id}?view=1` : undefined}
        editTo={viewing && editable ? `/${catalog}/${id}` : undefined}
        canView={editing && !viewing}
        canEdit={viewing && editable}
        canDelete={editing && can(`${definition.permission}.delete`)}
        confirmingDelete={confirmingDelete}
        onDelete={() => void remove()}
        onCancelDelete={() => setConfirmingDelete(false)}
      />
      {confirmingDelete && <div className="mb-4"><Note tone="danger">If this {definition.singular} is still used, set its status to Inactive instead of deleting it.</Note></div>}
      {viewing ? (
        <div className="space-y-3">
          {groups.map((group) => (
            <FormCard key={group.title || 'details'}>
              <FormSection title={group.title}>
                <DetailList items={group.fields.map((field) => ({ label: fieldLabel(field, values), value: shown(field) }))} />
              </FormSection>
            </FormCard>
          ))}
          <FormCard>
            <FormSection title="Record history">
              <DetailList items={[
                { label: 'Added by', value: personName(record?.creator) },
                { label: 'Added at', value: formatDateTime(record?.created_at ? String(record.created_at) : null) },
                { label: 'Updated by', value: personName(record?.updater) },
                { label: 'Updated at', value: formatDateTime(record?.updated_at ? String(record.updated_at) : null) },
              ]} />
            </FormSection>
          </FormCard>
          {catalog === 'currencies' && <CurrencyHistory history={currencyHistory} />}
        </div>
      ) : (
        <form className="space-y-3" onSubmit={(event) => void onSubmit(event)} noValidate>
          <FormAlert error={error} />
          {groups.map((group) => (
            <FormCard key={group.title || 'details'}>
              <FormSection title={group.title} description={group.title === 'Shipping address' && sameAsBilling ? 'Shipping uses the billing address.' : group.description}>
                {group.title === 'Shipping address' && partyCatalog && (
                  <div className="mb-2">
                    <CheckField
                      label="Same as billing address"
                      checked={sameAsBilling}
                      disabled={!editable}
                      onChange={(event) => {
                        const checked = event.target.checked
                        setSameAsBilling(checked)
                        if (checked) setValues((current) => copyBillingToShipping(current))
                      }}
                    />
                  </div>
                )}
                {!(group.title === 'Shipping address' && sameAsBilling) && (
                  <FormGrid>
                    {group.fields.map((field) => renderField(field))}
                  </FormGrid>
                )}
              </FormSection>
            </FormCard>
          ))}
          {catalog === 'currencies' && editing && <CurrencyHistory history={currencyHistory} />}
          <FormActions
            primary={editable ? <Button className="w-full sm:w-auto" type="submit" disabled={pending}>{pending ? 'Saving…' : 'Save'}</Button> : undefined}
            secondary={<Button className="w-full sm:w-auto" type="button" variant="secondary" onClick={() => navigate(`/${catalog}`)}>Cancel</Button>}
          />
        </form>
      )}
    </FormPage>
  )

  function renderField(field: CatalogField) {
    const parentType = field.locationParent ? LOCATION_PARENTS[values.type ?? ''] : null
    const label = parentType ? `Parent ${parentType}` : field.label
    const locked = !editable || field.readOnly
    const partyAddress = field.name === 'billing_address' || field.name === 'shipping_address'
    const wide = !partyAddress && (field.kind === 'textarea' || field.name === 'description' || field.name === 'address')
    const parentMissing = Boolean(field.filterBy && !values[field.filterBy.field])
    const parentLabel = definition.fields.find((item) => item.name === field.filterBy?.field)?.label
    const placeholder = parentMissing ? `Select ${parentLabel ? parentLabel.toLowerCase() : field.filterBy?.field.replace(/_id$/, '').replaceAll('-', ' ')} first` : `Select ${label.toLowerCase()}`
    return (
      <Field key={field.name} wide={wide} span={partyAddress ? 2 : undefined} label={field.kind === 'boolean' ? undefined : label} htmlFor={field.name} required={field.required} error={fieldError(error, field.name)}>
        {field.kind === 'boolean' ? (
          <CheckField label={label} checked={values[field.name] === 'true'} disabled={locked} onChange={(event) => changeField(field.name, event.target.checked ? 'true' : 'false')} />
        ) : field.kind === 'textarea' ? (
          <Textarea id={field.name} rows={3} value={values[field.name] ?? ''} disabled={locked} placeholder={field.label} onChange={(event) => changeField(field.name, event.target.value)} />
        ) : field.source && isQuickCatalog(field.source) ? (
          <LookupCombo
            id={field.name}
            catalog={field.source}
            required={field.required}
            value={values[field.name] ?? ''}
            options={choices(field)}
            disabled={locked || parentMissing}
            placeholder={placeholder}
            createDefaults={field.filterBy && values[field.filterBy.field] ? { [field.filterBy.param]: values[field.filterBy.field] } : undefined}
            onChange={(value) => changeField(field.name, value)}
            onCreated={(record) => {
              setOptions((current) => ({
                ...current,
                [field.name]: [...(current[field.name] ?? []).filter((item) => item.id !== record.id), { id: record.id, name: record.name }],
              }))
            }}
          />
        ) : field.source || field.locationParent || field.places ? (
          <ComboBox
            id={field.name}
            required={field.required}
            value={values[field.name] ?? ''}
            options={choices(field)}
            disabled={locked || parentMissing || (field.locationParent && !parentType)}
            placeholder={placeholder}
            allowCustom={field.allowCustom}
            searchHint={field.places === 'city' ? 'Type a city if it is not in the list.' : field.places === 'state' ? 'Type a state if it is not in the list.' : undefined}
            onOpen={field.places ? () => void reloadPlaces(field) : undefined}
            onChange={(value) => changeField(field.name, value)}
          />
        ) : field.kind === 'select' || field.kind === 'status' ? (
          <ComboBox
            id={field.name}
            value={values[field.name] ?? ''}
            required={field.required}
            disabled={locked}
            allowClear={!field.required || field.kind === 'select'}
            placeholder={field.kind === 'status' ? 'Select status' : `Select ${label.toLowerCase()}`}
            options={
              field.kind === 'status'
                ? [
                    { id: 'active', name: 'Active' },
                    { id: 'inactive', name: 'Inactive' },
                  ]
                : (field.options ?? []).map((option) => ({ id: option.value, name: option.label }))
            }
            onChange={(next) => changeField(field.name, next)}
          />
        ) : field.kind === 'date' ? (
          <DatePicker
            id={field.name}
            value={values[field.name] ?? ''}
            required={field.required}
            disabled={locked}
            onChange={(next) => changeField(field.name, next)}
          />
        ) : (
          <Input
            id={field.name}
            type={field.kind === 'number' ? 'number' : field.kind === 'email' ? 'email' : 'text'}
            value={values[field.name] ?? ''}
            required={field.required}
            readOnly={field.readOnly}
            disabled={locked && !field.readOnly}
            placeholder={field.readOnly ? 'Assigned when you save' : field.label}
            onChange={(event) => changeField(field.name, event.target.value)}
          />
        )}
      </Field>
    )
  }
}

function CurrencyHistory({ history }: { history: CurrencyHistoryRow[] }) {
  return (
    <FormCard>
      <FormSection title="Edit history">
        {history.length === 0 ? <p className="text-sm text-muted">No currency changes yet.</p> : (
          <div className="overflow-x-auto">
            <table className="min-w-full text-left text-sm">
              <thead className="text-xs tracking-wide text-muted uppercase">
                <tr>
                  <th className="px-2 py-2 font-medium">Changed at</th>
                  <th className="px-2 py-2 font-medium">Changed by</th>
                  <th className="px-2 py-2 font-medium">Previous</th>
                  <th className="px-2 py-2 font-medium">New</th>
                </tr>
              </thead>
              <tbody>
                {history.map((row) => (
                  <tr key={row.id} className="border-t border-line">
                    <td className="px-2 py-2">{formatDateTime(row.changed_at)}</td>
                    <td className="px-2 py-2">{row.changed_by ?? 'System'}</td>
                    <td className="px-2 py-2">{currencyLabel(row.old_values)}</td>
                    <td className="px-2 py-2">{currencyLabel(row.new_values)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </FormSection>
    </FormCard>
  )
}

function currencyLabel(values: Record<string, unknown> | null): string {
  if (!values) return '—'
  const code = String(values.code ?? '')
  const name = String(values.name ?? '')
  const symbol = String(values.symbol ?? '')
  const status = String(values.status ?? '')
  const isDefault = values.is_default === true || values.is_default === 1 || values.is_default === '1' ? 'Default' : 'Not default'
  return [code, name, symbol, isDefault, status].filter(Boolean).join(' · ')
}

function isQuickCatalog(source: string): source is QuickCatalog {
  return ['customers', 'end-customers', 'projects', 'categories', 'subcategories', 'manufacturers', 'product-types', 'locations', 'contracts'].includes(source)
}

function fieldLabel(field: CatalogField, values: Record<string, string>): string {
  const parentType = field.locationParent ? LOCATION_PARENTS[values.type ?? ''] : null
  return parentType ? `Parent ${parentType}` : field.label
}

function locationLabel(address?: string, city?: string, state?: string): string {
  const parts: string[] = []
  for (const part of [address, city, state]) {
    const value = part?.trim() ?? ''
    if (!value) continue
    const tokens = parts.flatMap((existing) => existing.split(',').map((token) => token.trim().toLowerCase()))
    if (tokens.includes(value.toLowerCase())) continue
    parts.push(value)
  }
  return parts.join(', ')
}
