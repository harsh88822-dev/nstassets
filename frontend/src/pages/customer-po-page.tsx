import { useEffect, useMemo, useRef, useState } from 'react'
import type { FormEvent, KeyboardEvent } from 'react'
import { Navigate, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { toast } from 'sonner'
import { PageActionBar } from '@/components/action-bar'
import { RecordList, RowActions } from '@/components/record-list'
import { DatePicker } from '@/components/date-picker'
import { LookupCombo } from '@/components/quick-add'
import { Button, ButtonLink, ComboBox, DetailList, Field, FormActions, FormAlert, FormCard, FormGrid, FormSection, Input, Note, Textarea } from '@/components/ui'
import { ApiError, api, apiUrl, ensureCsrf, fieldError, reportFormError, validationError } from '@/lib/api'
import { useAuth } from '@/lib/auth'
import { focusAdjacentControl, formatDate, formatDateTime, formatMoney, parseDisplayDate } from '@/lib/utils'
import { finiteNumber, validEmail } from '@/lib/validate'

type Preferences = {
  currency: { code: string; name: string; symbol: string }
}

let currencySymbol = '₹'

function usePreferences(): void {
  const [, setLoaded] = useState(false)

  useEffect(() => {
    api<{ data: Preferences }>('/api/v1/preferences')
      .then((response) => {
        currencySymbol = response.data.currency.symbol || response.data.currency.code
        setLoaded(true)
      })
      .catch(() => toast.error('Currency settings could not be loaded.'))
  }, [])
}

type Option = { id: number; name: string }
type PartyOption = Option & {
  contact_person?: string | null
  email?: string | null
  phone?: string | null
}
type SubOption = Option & { category_id: number }
type ProductOption = Option & {
  category_id: number
  subcategory_id: number
  description?: string | null
  product_number?: string | null
  manufacturer?: Option | null
  model?: Option | null
}

type Line = {
  key: string
  id?: number
  category_id: string
  subcategory_id: string
  product_type_name: string
  product_type_id: string
  product_label: string
  active_passive: string
  description: string
  qty: string
  unit_price: string
}

type PoRow = {
  id: number
  po_number: string
  purchase_order_number: string | null
  purchase_order_date: string | null
  tender_no: string | null
  tender_description: string | null
  customer: Option | null
  end_customer: Option | null
  project: Option | null
  total_price: string
  item_count: number | null
}

type PoDetail = PoRow & {
  customer_id: number
  customer_contact_person: string | null
  customer_email: string | null
  customer_phone: string | null
  end_customer_id: number
  end_customer_contact_person: string | null
  end_customer_email: string | null
  end_customer_phone: string | null
  project_id: number
  items: {
    id: number
    category_id: number
    subcategory_id: number
    product_type_id: number
    product_type: string | null
    active_passive: string | null
    description: string | null
    qty: string
    unit_price: string
    total_price: string
    category: Option | null
    subcategory: Option | null
    product: Option | null
  }[]
  creator: Option | null
  updater: Option | null
  created_at: string | null
  updated_at: string | null
}

type Page = {
  data: PoRow[]
  meta: { current_page: number; last_page: number; total: number }
}

function useDropdown<T extends Option>(path: string | null): { options: T[]; loading: boolean; remember: (option: T) => void } {
  const [options, setOptions] = useState<T[]>([])
  const [loading, setLoading] = useState(false)

  function remember(option: T) {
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
    api<{ data: T[] }>(path)
      .then((response) => {
        if (active) setOptions(response.data)
      })
      .catch(() => {
        if (active) {
          setOptions([])
          toast.error('A dropdown list could not be loaded.')
        }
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

function withCurrent<T extends Option>(options: T[], selected: string, name?: string | null): T[] {
  if (!selected || options.some((option) => String(option.id) === selected)) return options
  if (!name) return options
  return [{ id: Number(selected), name } as T, ...options]
}

function emptyLine(): Line {
  return {
    key: `${Date.now()}-${Math.random().toString(16).slice(2)}`,
    category_id: '',
    subcategory_id: '',
    product_type_name: '',
    product_type_id: '',
    product_label: '',
    active_passive: '',
    description: '',
    qty: '1',
    unit_price: '',
  }
}

function money(value: number): string {
  return formatMoney(value, currencySymbol)
}

function productChoiceName(product: ProductOption): string {
  const parts = [product.manufacturer?.name, product.name, product.model?.name].filter(Boolean)
  return parts.length ? [...new Set(parts)].join(' · ') : product.name
}

const activePassiveOptions = [
  { id: 'active', name: 'Active' },
  { id: 'passive', name: 'Passive' },
]

function activePassiveLabel(value: string | null | undefined): string {
  if (value === 'active') return 'Active'
  if (value === 'passive') return 'Passive'
  return '—'
}

function lineTotal(line: Line): number {
  const qty = Number(line.qty)
  const unit = Number(line.unit_price)
  if (!Number.isFinite(qty) || !Number.isFinite(unit)) return 0
  return Math.round(qty * unit * 100) / 100
}

function fieldControl(id: string): HTMLElement | null {
  const host = document.querySelector(`[data-po-field="${id}"]`)
  const control = host?.querySelector<HTMLElement>('button:not([disabled]), input:not([disabled]):not([readonly]):not([tabindex="-1"]), textarea:not([disabled]):not([readonly])') ?? null
  if (!control || control.tabIndex < 0 || control.getClientRects().length === 0) return null
  return control
}

function nextFormAction(): HTMLElement | null {
  return document.getElementById('customer-po-add-line')
    ?? document.getElementById('customer-po-cancel')
    ?? document.getElementById('customer-po-save')
}

function focusField(id: string, attempt = 0, backwards = false, onSkip?: (id: string, backwards: boolean) => void) {
  window.setTimeout(() => {
    const target = fieldControl(id)
    if (target) {
      target.focus()
      if (target instanceof HTMLInputElement) target.select()
      return
    }
    if (attempt < 8) {
      focusField(id, attempt + 1, backwards, onSkip)
      return
    }
    onSkip?.(id, backwards)
  }, attempt === 0 ? 0 : 30)
}

type ImportResult = {
  data: {
    filename: string
    total_rows: number
    success_rows: number
    error_rows: number
    imported_pos: number
    errors: { row: number; field: string | null; message: string }[]
  }
}

async function downloadTemplate() {
  await ensureCsrf()
  const response = await fetch(apiUrl('/api/v1/customer-pos/import/template'), {
    credentials: 'include',
    headers: { Accept: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' },
  })
  if (!response.ok) throw new Error('Template download failed')
  const blob = await response.blob()
  const url = URL.createObjectURL(blob)
  const anchor = document.createElement('a')
  anchor.href = url
  anchor.download = 'nst-customer-po-template.xlsx'
  anchor.click()
  URL.revokeObjectURL(url)
}

export function CustomerPoPage() {
  const { can } = useAuth()
  const fileRef = useRef<HTMLInputElement>(null)
  const [query, setQuery] = useState('')
  const [page, setPage] = useState(1)
  const [result, setResult] = useState<Page | null>(null)
  const [reloadKey, setReloadKey] = useState(0)
  const [importing, setImporting] = useState(false)
  const [importResult, setImportResult] = useState<ImportResult['data'] | null>(null)
  usePreferences()

  useEffect(() => {
    if (!can('customer-pos.view')) return
    let active = true
    const params = new URLSearchParams({ page: String(page), per_page: '15' })
    if (query.trim()) params.set('search', query.trim())
    setResult(null)
    api<Page>(`/api/v1/customer-pos?${params}`)
      .then((response) => {
        if (active) setResult(response)
      })
      .catch(() => {
        if (active) toast.error('Customer POs could not be loaded.')
      })
    return () => {
      active = false
    }
  }, [page, query, reloadKey, can])

  if (!can('customer-pos.view')) return <Navigate to="/" replace />

  async function remove(id: number) {
    try {
      await ensureCsrf()
      await api(`/api/v1/customer-pos/${id}`, { method: 'DELETE' })
      toast.success('Customer PO removed. Its reference stays reserved.')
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
      const response = await api<ImportResult>('/api/v1/customer-pos/import', { method: 'POST', body })
      setImportResult(response.data)
      if (response.data.imported_pos > 0) {
        toast.success(`${response.data.imported_pos} Customer PO${response.data.imported_pos === 1 ? '' : 's'} imported.`)
        setReloadKey((value) => value + 1)
      } else {
        toast.error('No Customer POs were imported. Check the row errors.')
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
          <h1 className="text-2xl font-semibold tracking-tight text-ink">Customer PO</h1>
          <p className="mt-1 text-sm text-muted">{result ? `${result.meta.total} PO${result.meta.total === 1 ? '' : 's'}` : 'Loading…'}</p>
          <p className="mt-1 text-sm text-muted">Add a Customer PO manually, or download the Excel template, fill it, and upload the sheet.</p>
        </div>
        {can('customer-pos.create') && (
          <div className="flex w-full flex-col gap-2 sm:w-auto sm:flex-row sm:flex-wrap">
            <Button type="button" variant="secondary" className="w-full sm:w-auto" onClick={() => void onTemplate()}>
              Download Excel template
            </Button>
            <Button type="button" variant="secondary" className="w-full sm:w-auto" disabled={importing} onClick={() => fileRef.current?.click()}>
              {importing ? 'Uploading…' : 'Upload Excel'}
            </Button>
            <input
              ref={fileRef}
              type="file"
              accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
              className="hidden"
              onChange={(event) => void onImportFile(event.target.files?.[0] ?? null)}
            />
            <ButtonLink className="w-full sm:w-auto" to="/customer-pos/new">Add Customer PO</ButtonLink>
          </div>
        )}
      </div>

      {importResult && (
        <div className="mt-4 space-y-3">
          <Note>
            Imported {importResult.imported_pos} Customer PO{importResult.imported_pos === 1 ? '' : 's'} from {importResult.success_rows} of {importResult.total_rows} product line{importResult.total_rows === 1 ? '' : 's'} in {importResult.filename}.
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

      <div className="mt-2">
        <RecordList
          hideHeader
          title="Customer PO"
          summary=""
          query={query}
          onQueryChange={(value) => {
            setPage(1)
            setQuery(value)
          }}
          searchPlaceholder="Search PO number, tender no, tender description, customer, end customer, or project"
          empty={query.trim() ? 'No Customer POs match this search.' : 'No Customer POs yet. Add one manually, or upload an Excel sheet.'}
          loading={!result}
          rows={result?.data ?? []}
          page={page}
          lastPage={result?.meta.last_page ?? 1}
          onPage={setPage}
          columns={[
            { key: 'purchase_order_number', label: 'PO number', value: (row) => row.purchase_order_number || '—' },
            { key: 'purchase_order_date', label: 'Purchase order date', value: (row) => formatDate(row.purchase_order_date) },
            { key: 'tender_no', label: 'Tender No', value: (row) => row.tender_no || '—' },
            { key: 'customer', label: 'Customer', value: (row) => row.customer?.name ?? '—' },
            { key: 'end_customer', label: 'End customer', value: (row) => row.end_customer?.name ?? '—' },
            { key: 'project', label: 'Project', value: (row) => row.project?.name ?? '—' },
            { key: 'total', label: 'Total Price', value: (row) => money(Number(row.total_price)) },
          ]}
          actions={(row) => (
            <RowActions
              viewTo={`/customer-pos/${row.id}?view=1`}
              editTo={`/customer-pos/${row.id}`}
              canEdit={can('customer-pos.edit')}
              canDelete={can('customer-pos.delete')}
              onDelete={() => remove(row.id)}
            />
          )}
        />
      </div>
    </div>
  )
}

export function CustomerPoFormPage() {
  const { id } = useParams()
  const navigate = useNavigate()
  const [params] = useSearchParams()
  const { can } = useAuth()
  const editing = Boolean(id)
  const viewing = editing && params.get('view') === '1'
  const editable = editing ? can('customer-pos.edit') : can('customer-pos.create')
  const [record, setRecord] = useState<PoDetail | null>(null)
  const [customerId, setCustomerId] = useState('')
  const [customerContact, setCustomerContact] = useState('')
  const [customerEmail, setCustomerEmail] = useState('')
  const [customerPhone, setCustomerPhone] = useState('')
  const [endCustomerId, setEndCustomerId] = useState('')
  const [endCustomerContact, setEndCustomerContact] = useState('')
  const [endCustomerEmail, setEndCustomerEmail] = useState('')
  const [endCustomerPhone, setEndCustomerPhone] = useState('')
  const [projectId, setProjectId] = useState('')
  const [purchaseOrderNumber, setPurchaseOrderNumber] = useState('')
  const [purchaseOrderDate, setPurchaseOrderDate] = useState('')
  usePreferences()
  const [tenderNo, setTenderNo] = useState('')
  const [tenderDescription, setTenderDescription] = useState('')
  const [lines, setLines] = useState<Line[]>([emptyLine()])
  const [error, setError] = useState<unknown>(null)
  const [pending, setPending] = useState(false)
  const [confirmingDelete, setConfirmingDelete] = useState(false)
  const linesRef = useRef(lines)
  linesRef.current = lines

  const customers = useDropdown<PartyOption>('/api/v1/customers?dropdown=1')
  const endCustomers = useDropdown<PartyOption>('/api/v1/end-customers?dropdown=1')
  const projects = useDropdown<Option>('/api/v1/projects?dropdown=1')
  const categories = useDropdown<Option>('/api/v1/categories?dropdown=1')
  const subcategories = useDropdown<SubOption>('/api/v1/subcategories?dropdown=1')
  const products = useDropdown<ProductOption>('/api/v1/product-types?dropdown=1')

  useEffect(() => {
    if (!id) return
    api<{ data: PoDetail }>(`/api/v1/customer-pos/${id}`)
      .then((response) => applyRecord(response.data))
      .catch(() => toast.error('This Customer PO could not be loaded.'))
  }, [id])

  function applyRecord(item: PoDetail) {
    setRecord(item)
    setCustomerId(String(item.customer_id))
    setCustomerContact(item.customer_contact_person ?? '')
    setCustomerEmail(item.customer_email ?? '')
    setCustomerPhone(item.customer_phone ?? '')
    setEndCustomerId(String(item.end_customer_id))
    setEndCustomerContact(item.end_customer_contact_person ?? '')
    setEndCustomerEmail(item.end_customer_email ?? '')
    setEndCustomerPhone(item.end_customer_phone ?? '')
    setProjectId(String(item.project_id))
    setPurchaseOrderNumber(item.purchase_order_number ?? '')
    setPurchaseOrderDate(item.purchase_order_date ?? '')
    setTenderNo(item.tender_no ?? '')
    setTenderDescription(item.tender_description ?? '')
    setLines(item.items.length ? item.items.map((line) => ({
      key: `saved-${line.id}`,
      id: line.id,
      category_id: String(line.category_id),
      subcategory_id: String(line.subcategory_id),
      product_type_name: line.product_type ?? '',
      product_type_id: String(line.product_type_id),
      product_label: line.product?.name ?? '',
      active_passive: line.active_passive ?? '',
      description: line.description ?? '',
      qty: String(line.qty),
      unit_price: String(line.unit_price),
    })) : [emptyLine()])
  }

  const total = useMemo(() => {
    return lines.reduce((sum, line) => sum + lineTotal(line), 0)
  }, [lines])

  function fieldOrder(currentLines: Line[]): string[] {
    const header = [
      'purchase_order_number',
      'purchase_order_date',
      'tender_no',
      'tender_description',
      'customer_id',
      'customer_contact_person',
      'customer_email',
      'customer_phone',
      'end_customer_id',
      'end_customer_contact_person',
      'end_customer_email',
      'end_customer_phone',
      'project_id',
    ]
    const lineFields = currentLines.flatMap((_, index) => [
      `line-${index}-category`,
      `line-${index}-subcategory`,
      `line-${index}-type`,
      `line-${index}-product`,
      `line-${index}-active_passive`,
      `line-${index}-description`,
      `line-${index}-qty`,
      `line-${index}-unit_price`,
    ])
    return [...header, ...lineFields]
  }

  function advance(fromId: string, backwards = false) {
    const order = fieldOrder(linesRef.current)
    const index = order.indexOf(fromId)
    if (index < 0) return
    const next = index + (backwards ? -1 : 1)
    if (next >= 0 && next < order.length) {
      focusField(order[next], 0, backwards, advance)
      return
    }
    if (!backwards) nextFormAction()?.focus()
  }

  function onFormKeyDown(event: KeyboardEvent<HTMLFormElement>) {
    if (!editable) return
    if (event.key !== 'Tab' && event.key !== 'Enter') return
    const target = event.target as HTMLElement
    if (event.key === 'Enter' && (target.id === 'customer-po-save' || target.id === 'customer-po-add-line' || target.id === 'customer-po-cancel')) return
    const host = target.closest('[data-po-field]')
    const fieldId = host?.getAttribute('data-po-field')
    if (event.key === 'Tab') {
      const current = target.closest<HTMLElement>('button, input, select, textarea') ?? target
      event.preventDefault()
      focusAdjacentControl(current, event.shiftKey)
      return
    }
    if (!fieldId) return
    event.preventDefault()
    advance(fieldId)
  }

  function updateLine(index: number, patch: Partial<Line>) {
    setLines((current) => current.map((line, lineIndex) => (lineIndex === index ? { ...line, ...patch } : line)))
  }

  function chooseCustomer(value: string) {
    setCustomerId(value)
    if (!value) {
      setCustomerContact('')
      setCustomerEmail('')
      setCustomerPhone('')
      return
    }
    const selected = customers.options.find((option) => String(option.id) === value)
    if (!selected) return
    setCustomerContact(selected.contact_person ?? '')
    setCustomerEmail(selected.email ?? '')
    setCustomerPhone(selected.phone ?? '')
  }

  function chooseEndCustomer(value: string) {
    setEndCustomerId(value)
    if (!value) {
      setEndCustomerContact('')
      setEndCustomerEmail('')
      setEndCustomerPhone('')
      return
    }
    const selected = endCustomers.options.find((option) => String(option.id) === value)
    if (!selected) return
    setEndCustomerContact(selected.contact_person ?? '')
    setEndCustomerEmail(selected.email ?? '')
    setEndCustomerPhone(selected.phone ?? '')
  }

  if (!can('customer-pos.view')) return <Navigate to="/" replace />
  if (!editing && !can('customer-pos.create')) return <Navigate to="/customer-pos" replace />
  if (editing && !viewing && !can('customer-pos.edit')) return <Navigate to={`/customer-pos/${id}?view=1`} replace />

  async function onSubmit(event: FormEvent) {
    event.preventDefault()
    if (!editable) return
    setPending(true)
    setError(null)

    const typedDate = document.getElementById('purchase_order_date')
    const orderDate = purchaseOrderDate || (typedDate instanceof HTMLInputElement ? parseDisplayDate(typedDate.value) : null) || ''
    if (orderDate && orderDate !== purchaseOrderDate) setPurchaseOrderDate(orderDate)

    const local: Record<string, string> = {}
    if (!purchaseOrderNumber.trim()) local.purchase_order_number = 'Enter the PO number.'
    if (!orderDate) local.purchase_order_date = 'Enter the purchase order date.'
    if (tenderDescription.trim().length > 2000) local.tender_description = 'Tender description must be 2000 characters or fewer.'
    if (!customerId) local.customer_id = 'Select a customer.'
    if (customerEmail.trim() && !validEmail(customerEmail)) local.customer_email = 'Enter a valid email address.'
    if (!endCustomerId) local.end_customer_id = 'Select an end customer.'
    if (endCustomerEmail.trim() && !validEmail(endCustomerEmail)) local.end_customer_email = 'Enter a valid email address.'
    if (!projectId) local.project_id = 'Select a project.'
    lines.forEach((line, index) => {
      if (!line.category_id) local[`items.${index}.category_id`] = 'Select a category.'
      if (!line.subcategory_id) local[`items.${index}.subcategory_id`] = 'Select a subcategory.'
      if (!line.product_type_name) local[`items.${index}.product_type`] = 'Select a product type.'
      if (!line.product_type_id) local[`items.${index}.product_type_id`] = 'Select a product.'
      if (line.active_passive !== 'active' && line.active_passive !== 'passive') local[`items.${index}.active_passive`] = 'Select Active or Passive.'
      const qty = finiteNumber(line.qty)
      if (qty === null || qty <= 0) local[`items.${index}.qty`] = line.qty.trim() && qty === null ? 'Enter a valid quantity.' : 'Enter a quantity greater than zero.'
      const unitPrice = finiteNumber(line.unit_price)
      if (unitPrice === null || unitPrice < 0) local[`items.${index}.unit_price`] = line.unit_price.trim() && unitPrice === null ? 'Enter a valid unit price.' : 'Enter a unit price.'
    })
    if (Object.keys(local).length) {
      const failed = validationError(local)
      setError(failed)
      reportFormError(failed)
      setPending(false)
      return
    }

    const payload = {
      purchase_order_number: purchaseOrderNumber.trim(),
      purchase_order_date: orderDate,
      tender_no: tenderNo.trim() || null,
      tender_description: tenderDescription.trim() || null,
      customer_id: Number(customerId),
      customer_contact_person: customerContact.trim() || null,
      customer_email: customerEmail.trim() || null,
      customer_phone: customerPhone.trim() || null,
      end_customer_id: Number(endCustomerId),
      end_customer_contact_person: endCustomerContact.trim() || null,
      end_customer_email: endCustomerEmail.trim() || null,
      end_customer_phone: endCustomerPhone.trim() || null,
      project_id: Number(projectId),
      items: lines.map((line) => ({
        ...(line.id ? { id: line.id } : {}),
        category_id: Number(line.category_id),
        subcategory_id: Number(line.subcategory_id),
        product_type_id: Number(line.product_type_id),
        active_passive: line.active_passive,
        description: line.description.trim() || null,
        qty: Number(line.qty),
        unit_price: Number(line.unit_price),
      })),
    }

    try {
      await ensureCsrf()
      if (editing) {
        const response = await api<{ data: PoDetail }>(`/api/v1/customer-pos/${id}`, { method: 'PUT', body: JSON.stringify(payload) })
        applyRecord(response.data)
        toast.success('Customer PO updated.')
        navigate(`/customer-pos/${id}?view=1`)
      } else {
        const response = await api<{ data: PoDetail }>('/api/v1/customer-pos', { method: 'POST', body: JSON.stringify(payload) })
        toast.success('Customer PO added.')
        navigate(`/customer-pos/${response.data.id}?view=1`)
      }
    } catch (caught) {
      setError(caught)
      reportFormError(caught, 'Customer PO could not be saved.')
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
      await api(`/api/v1/customer-pos/${id}`, { method: 'DELETE' })
      toast.success('Customer PO removed. Its reference stays reserved.')
      navigate('/customer-pos')
    } catch (caught) {
      toast.error(caught instanceof ApiError ? caught.message : 'Delete failed.')
    }
  }

  if (viewing) {
    return (
      <div className="mx-auto w-full max-w-6xl">
        <header className="mb-3">
          <h1 className="text-2xl font-semibold tracking-tight text-ink sm:text-3xl">{record?.purchase_order_number || record?.po_number || 'Customer PO'}</h1>
          <p className="mt-2 max-w-2xl text-sm leading-6 text-muted">Saved Customer PO. Use Edit to change it.</p>
        </header>
        <PageActionBar
          backTo="/customer-pos"
          editTo={`/customer-pos/${id}`}
          canEdit={editable}
          canDelete={can('customer-pos.delete')}
          confirmingDelete={confirmingDelete}
          onDelete={() => void remove()}
          onCancelDelete={() => setConfirmingDelete(false)}
        />
        {!record ? (
          <p className="text-sm text-muted">Loading this Customer PO.</p>
        ) : (
          <div className="space-y-3">
            <FormCard>
              <FormSection title="Customer and project">
                <DetailList items={[
                  { label: 'PO number', value: record.purchase_order_number },
                  { label: 'Purchase order date', value: formatDate(record.purchase_order_date) },
                  { label: 'Tender No', value: record.tender_no },
                  { label: 'Tender description', value: record.tender_description },
                  { label: 'Reference', value: record.po_number },
                  { label: 'Customer', value: record.customer?.name },
                  { label: 'Customer contact person', value: record.customer_contact_person },
                  { label: 'Customer email', value: record.customer_email },
                  { label: 'Customer phone', value: record.customer_phone },
                  { label: 'End customer', value: record.end_customer?.name },
                  { label: 'End customer contact person', value: record.end_customer_contact_person },
                  { label: 'End customer email', value: record.end_customer_email },
                  { label: 'End customer phone', value: record.end_customer_phone },
                  { label: 'Project', value: record.project?.name },
                  { label: 'Total Price', value: money(Number(record.total_price)) },
                ]} />
              </FormSection>
            </FormCard>
            <FormCard>
              <FormSection title="Product lines">
                <div className="overflow-x-auto">
                  <table className="min-w-full text-left text-sm">
                    <thead className="text-xs tracking-wide text-muted uppercase">
                      <tr>
                        <th className="px-2 py-2 font-medium">Category</th>
                        <th className="px-2 py-2 font-medium">Sub category</th>
                        <th className="px-2 py-2 font-medium">Product type</th>
                        <th className="px-2 py-2 font-medium">Product</th>
                        <th className="px-2 py-2 font-medium">Active / Passive</th>
                        <th className="px-2 py-2 font-medium">Description</th>
                        <th className="px-2 py-2 font-medium">Qty</th>
                        <th className="px-2 py-2 font-medium">Unit price</th>
                        <th className="px-2 py-2 font-medium">Total Price</th>
                      </tr>
                    </thead>
                    <tbody>
                      {record.items.map((line) => (
                        <tr key={`${line.product_type_id}-${line.qty}-${line.unit_price}`} className="border-t border-line">
                          <td className="px-2 py-2">{line.category?.name ?? '—'}</td>
                          <td className="px-2 py-2">{line.subcategory?.name ?? '—'}</td>
                          <td className="px-2 py-2">{line.product_type ?? '—'}</td>
                          <td className="px-2 py-2">{line.product?.name ?? '—'}</td>
                          <td className="px-2 py-2">{activePassiveLabel(line.active_passive)}</td>
                          <td className="px-2 py-2">{line.description || '—'}</td>
                          <td className="px-2 py-2">{line.qty}</td>
                          <td className="px-2 py-2">{money(Number(line.unit_price))}</td>
                          <td className="px-2 py-2">{money(Number(line.total_price))}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </FormSection>
            </FormCard>
            <FormCard>
              <FormSection title="Record history">
                <DetailList items={[
                  { label: 'Added by', value: record.creator?.name },
                  { label: 'Added at', value: formatDateTime(record.created_at) },
                  { label: 'Updated by', value: record.updater?.name },
                  { label: 'Updated at', value: formatDateTime(record.updated_at) },
                ]} />
              </FormSection>
            </FormCard>
          </div>
        )}
      </div>
    )
  }

  if (editing && !record) {
    return (
      <div className="mx-auto w-full max-w-6xl">
        <header className="mb-3">
          <h1 className="text-2xl font-semibold tracking-tight text-ink sm:text-3xl">Edit Customer PO</h1>
          <p className="mt-2 text-sm text-muted">Loading this Customer PO.</p>
        </header>
      </div>
    )
  }

  return (
    <div className="mx-auto w-full max-w-6xl">
      <header className="mb-3">
        <h1 className="text-2xl font-semibold tracking-tight text-ink">{editing ? 'Edit Customer PO' : 'Add Customer PO'}</h1>
        <p className="mt-1 max-w-3xl text-sm leading-5 text-muted">
          Enter the PO number, purchase order date, and tender number, then choose the customer, end customer, and project. Contact details fill in from those records. Tab or Enter moves to the next field.
        </p>
      </header>
      <PageActionBar
        backTo="/customer-pos"
        viewTo={editing ? `/customer-pos/${id}?view=1` : undefined}
        canView={editing}
        canDelete={editing && can('customer-pos.delete')}
        confirmingDelete={confirmingDelete}
        onDelete={editing ? () => void remove() : undefined}
        onCancelDelete={() => setConfirmingDelete(false)}
      />
      <form className="space-y-3" onSubmit={(event) => void onSubmit(event)} onKeyDown={onFormKeyDown} noValidate>
        <FormAlert error={error} />
        <FormCard>
          <FormSection title="Purchase order" description="PO number and purchase order date are required. Tender No and tender description can be left blank.">
            <FormGrid>
              <div data-po-field="purchase_order_number">
                <Field label="PO number" htmlFor="purchase_order_number" required error={fieldError(error, 'purchase_order_number')}>
                  <Input id="purchase_order_number" value={purchaseOrderNumber} disabled={!editable} onChange={(event) => setPurchaseOrderNumber(event.target.value)} />
                </Field>
              </div>
              <div data-po-field="purchase_order_date">
                <Field label="Purchase order date" htmlFor="purchase_order_date" required error={fieldError(error, 'purchase_order_date')}>
                  <DatePicker id="purchase_order_date" required value={purchaseOrderDate} disabled={!editable} onChange={setPurchaseOrderDate} />
                </Field>
              </div>
              <div data-po-field="tender_no">
                <Field label="Tender No" htmlFor="tender_no" error={fieldError(error, 'tender_no')}>
                  <Input id="tender_no" value={tenderNo} disabled={!editable} onChange={(event) => setTenderNo(event.target.value)} />
                </Field>
              </div>
              <div className="sm:col-span-2 lg:col-span-4" data-po-field="tender_description">
                <Field label="Tender description" htmlFor="tender_description" error={fieldError(error, 'tender_description')}>
                  <Textarea id="tender_description" rows={3} value={tenderDescription} disabled={!editable} onChange={(event) => setTenderDescription(event.target.value)} />
                </Field>
              </div>
            </FormGrid>
          </FormSection>
        </FormCard>
        <FormCard>
          <FormSection title="Customer" description="Select the customer. Contact person, email, and phone fill in and can be adjusted for this PO.">
            <FormGrid>
              <div data-po-field="customer_id">
                <Field label="Customer name" htmlFor="customer_id" required error={fieldError(error, 'customer_id')}>
                  <LookupCombo id="customer_id" catalog="customers" required value={customerId} options={withCurrent(customers.options, customerId, record?.customer?.name)} loading={customers.loading} disabled={!editable} placeholder="Select a customer" onChange={chooseCustomer} onAdvance={() => advance('customer_id')} onCreated={(created) => {
                    customers.remember({ id: created.id, name: created.name, contact_person: created.contact_person, email: created.email, phone: created.phone })
                    setCustomerContact(created.contact_person ?? '')
                    setCustomerEmail(created.email ?? '')
                    setCustomerPhone(created.phone ?? '')
                  }} />
                </Field>
              </div>
              <div data-po-field="customer_contact_person">
                <Field label="Contact person" htmlFor="customer_contact_person" error={fieldError(error, 'customer_contact_person')}>
                  <Input id="customer_contact_person" value={customerContact} disabled={!editable} onChange={(event) => setCustomerContact(event.target.value)} />
                </Field>
              </div>
              <div data-po-field="customer_email">
                <Field label="Email" htmlFor="customer_email" error={fieldError(error, 'customer_email')}>
                  <Input id="customer_email" type="email" value={customerEmail} disabled={!editable} onChange={(event) => setCustomerEmail(event.target.value)} />
                </Field>
              </div>
              <div data-po-field="customer_phone">
                <Field label="Phone" htmlFor="customer_phone" error={fieldError(error, 'customer_phone')}>
                  <Input id="customer_phone" value={customerPhone} disabled={!editable} onChange={(event) => setCustomerPhone(event.target.value)} />
                </Field>
              </div>
            </FormGrid>
          </FormSection>
        </FormCard>
        <FormCard>
          <FormSection title="End customer" description="Select the end customer. Contact details fill in and can be adjusted for this PO.">
            <FormGrid>
              <div data-po-field="end_customer_id">
                <Field label="End customer name" htmlFor="end_customer_id" required error={fieldError(error, 'end_customer_id')}>
                  <LookupCombo id="end_customer_id" catalog="end-customers" required value={endCustomerId} options={withCurrent(endCustomers.options, endCustomerId, record?.end_customer?.name)} loading={endCustomers.loading} disabled={!editable} placeholder="Select an end customer" onChange={chooseEndCustomer} onAdvance={() => advance('end_customer_id')} onCreated={(created) => {
                    endCustomers.remember({ id: created.id, name: created.name, contact_person: created.contact_person, email: created.email, phone: created.phone })
                    setEndCustomerContact(created.contact_person ?? '')
                    setEndCustomerEmail(created.email ?? '')
                    setEndCustomerPhone(created.phone ?? '')
                  }} />
                </Field>
              </div>
              <div data-po-field="end_customer_contact_person">
                <Field label="Contact person" htmlFor="end_customer_contact_person" error={fieldError(error, 'end_customer_contact_person')}>
                  <Input id="end_customer_contact_person" value={endCustomerContact} disabled={!editable} onChange={(event) => setEndCustomerContact(event.target.value)} />
                </Field>
              </div>
              <div data-po-field="end_customer_email">
                <Field label="Email" htmlFor="end_customer_email" error={fieldError(error, 'end_customer_email')}>
                  <Input id="end_customer_email" type="email" value={endCustomerEmail} disabled={!editable} onChange={(event) => setEndCustomerEmail(event.target.value)} />
                </Field>
              </div>
              <div data-po-field="end_customer_phone">
                <Field label="Phone" htmlFor="end_customer_phone" error={fieldError(error, 'end_customer_phone')}>
                  <Input id="end_customer_phone" value={endCustomerPhone} disabled={!editable} onChange={(event) => setEndCustomerPhone(event.target.value)} />
                </Field>
              </div>
            </FormGrid>
          </FormSection>
        </FormCard>
        <FormCard>
          <FormSection title="Project">
            <FormGrid>
              <div data-po-field="project_id">
                <Field label="Project name" htmlFor="project_id" required error={fieldError(error, 'project_id')}>
                  <LookupCombo id="project_id" catalog="projects" required value={projectId} options={withCurrent(projects.options, projectId, record?.project?.name)} loading={projects.loading} disabled={!editable} placeholder="Select a project" onChange={setProjectId} onAdvance={() => advance('project_id')} onCreated={(created) => projects.remember({ id: created.id, name: created.name })} />
                </Field>
              </div>
            </FormGrid>
          </FormSection>
        </FormCard>
        <FormCard>
          <FormSection title="Product lines" description="Tab through category, subcategory, product type, product, Active or Passive, description, quantity, and unit price. Choose the product after the product type. After the last unit price, Tab continues to Add line, Cancel, and Save.">
            <div className="space-y-3">
              {lines.map((line, index) => {
                const amounts = lineTotal(line)
                const lineSubs = subcategories.options.filter((option) => String(option.category_id) === line.category_id)
                const lineTypeProducts = products.options.filter((option) => String(option.subcategory_id) === line.subcategory_id)
                const lineTypes = [...new Set(lineTypeProducts.map((option) => option.name))].map((name) => ({ id: name, name }))
                if (line.product_type_name && !lineTypes.some((option) => option.id === line.product_type_name)) {
                  lineTypes.unshift({ id: line.product_type_name, name: line.product_type_name })
                }
                const lineProducts = lineTypeProducts
                  .filter((option) => option.name === line.product_type_name)
                  .map((option) => ({ ...option, name: productChoiceName(option) }))
                if (line.product_type_id && !lineProducts.some((option) => String(option.id) === line.product_type_id) && line.product_label) {
                  lineProducts.unshift({
                    id: Number(line.product_type_id),
                    name: line.product_label,
                    category_id: Number(line.category_id),
                    subcategory_id: Number(line.subcategory_id),
                  })
                }
                return (
                  <div key={line.key} className="rounded-xl border border-line bg-paper/40 p-3">
                    <div className="mb-2 flex items-center justify-between gap-3">
                      <p className="text-sm font-medium text-ink">Line {index + 1}</p>
                      {editable && lines.length > 1 && (
                        <Button type="button" variant="ghost" size="sm" onClick={() => setLines((current) => current.filter((_, lineIndex) => lineIndex !== index))}>Remove line</Button>
                      )}
                    </div>
                    <div className="grid grid-cols-1 items-start gap-x-3 gap-y-2.5 sm:grid-cols-2 lg:grid-cols-4">
                      <div data-po-field={`line-${index}-category`}>
                        <Field label="Category" htmlFor={`line-${index}-category`} required error={fieldError(error, `items.${index}.category_id`)}>
                          <LookupCombo
                            id={`line-${index}-category`}
                            catalog="categories"
                            required
                            value={line.category_id}
                            options={categories.options}
                            loading={categories.loading}
                            disabled={!editable}
                            placeholder="Select a category"
                            onChange={(value) => updateLine(index, { category_id: value, subcategory_id: '', product_type_name: '', product_type_id: '', product_label: '' })}
                            onAdvance={() => advance(`line-${index}-category`)}
                            onCreated={(created) => categories.remember({ id: created.id, name: created.name })}
                          />
                        </Field>
                      </div>
                      <div data-po-field={`line-${index}-subcategory`}>
                        <Field label="Sub category" htmlFor={`line-${index}-subcategory`} required error={fieldError(error, `items.${index}.subcategory_id`)}>
                          <LookupCombo
                            id={`line-${index}-subcategory`}
                            catalog="subcategories"
                            required
                            value={line.subcategory_id}
                            options={lineSubs}
                            loading={subcategories.loading}
                            disabled={!editable || !line.category_id}
                            createDefaults={{ category_id: line.category_id }}
                            placeholder={line.category_id ? 'Select a subcategory' : 'Select a category first'}
                            onChange={(value) => updateLine(index, { subcategory_id: value, product_type_name: '', product_type_id: '', product_label: '' })}
                            onAdvance={() => advance(`line-${index}-subcategory`)}
                            onCreated={(created) => subcategories.remember({ id: created.id, name: created.name, category_id: created.category_id ?? Number(line.category_id) })}
                          />
                        </Field>
                      </div>
                      <div data-po-field={`line-${index}-type`}>
                        <Field label="Product type" htmlFor={`line-${index}-type`} required error={fieldError(error, `items.${index}.product_type`)}>
                          <LookupCombo
                            id={`line-${index}-type`}
                            catalog="product-types"
                            required
                            value={line.product_type_name}
                            options={lineTypes}
                            loading={products.loading}
                            disabled={!editable || !line.subcategory_id}
                            createDefaults={{ category_id: line.category_id, subcategory_id: line.subcategory_id }}
                            createLabel="Add product type"
                            emptyLabel="No product types yet."
                            placeholder={line.subcategory_id ? 'Select a product type' : 'Select a subcategory first'}
                            onChange={(value) => {
                              const selected = products.options.find((option) => String(option.id) === value)
                              const typeName = selected?.name ?? value
                              const matches = products.options.filter((option) => String(option.subcategory_id) === line.subcategory_id && option.name === typeName)
                              const only = selected ?? (matches.length === 1 ? matches[0] : null)
                              updateLine(index, {
                                product_type_name: typeName,
                                product_type_id: only ? String(only.id) : '',
                                product_label: only ? productChoiceName(only) : '',
                                description: line.description || only?.description || typeName || '',
                              })
                            }}
                            onAdvance={() => advance(`line-${index}-type`)}
                            onCreated={(created) => {
                              const product = {
                                id: created.id,
                                name: created.name,
                                category_id: created.category_id ?? Number(line.category_id),
                                subcategory_id: created.subcategory_id ?? Number(line.subcategory_id),
                                description: created.description,
                                product_number: created.product_number,
                                manufacturer: created.manufacturer,
                                model: created.model,
                              }
                              products.remember(product)
                              updateLine(index, {
                                product_type_name: created.name,
                                product_type_id: String(created.id),
                                product_label: productChoiceName(product),
                                description: line.description || created.description || created.name,
                              })
                            }}
                          />
                        </Field>
                      </div>
                      <div data-po-field={`line-${index}-product`}>
                        <Field label="Product" htmlFor={`line-${index}-product`} required error={fieldError(error, `items.${index}.product_type_id`)}>
                          <LookupCombo
                            id={`line-${index}-product`}
                            catalog="product-types"
                            required
                            value={line.product_type_id}
                            options={lineProducts}
                            loading={products.loading}
                            disabled={!editable || !line.product_type_name}
                            createDefaults={{ category_id: line.category_id, subcategory_id: line.subcategory_id, name: line.product_type_name }}
                            placeholder={line.product_type_name ? 'Select a product' : 'Select a product type first'}
                            onChange={(value) => {
                              const product = products.options.find((option) => String(option.id) === value)
                              updateLine(index, {
                                product_type_id: value,
                                product_label: product ? productChoiceName(product) : line.product_label,
                                description: line.description || product?.description || product?.name || '',
                              })
                            }}
                            onAdvance={() => advance(`line-${index}-product`)}
                            onCreated={(created) => {
                              const product = {
                                id: created.id,
                                name: created.name,
                                category_id: created.category_id ?? Number(line.category_id),
                                subcategory_id: created.subcategory_id ?? Number(line.subcategory_id),
                                description: created.description,
                                product_number: created.product_number,
                                manufacturer: created.manufacturer,
                                model: created.model,
                              }
                              products.remember(product)
                              updateLine(index, {
                                product_type_name: created.name,
                                product_type_id: String(created.id),
                                product_label: productChoiceName(product),
                                description: line.description || created.description || created.name,
                              })
                            }}
                          />
                        </Field>
                      </div>
                      <div data-po-field={`line-${index}-active_passive`}>
                        <Field label="Active / Passive" htmlFor={`line-${index}-active_passive`} required error={fieldError(error, `items.${index}.active_passive`)}>
                          <ComboBox
                            id={`line-${index}-active_passive`}
                            required
                            allowClear={false}
                            value={line.active_passive}
                            options={activePassiveOptions}
                            disabled={!editable}
                            placeholder="Select Active or Passive"
                            onChange={(value) => updateLine(index, { active_passive: value })}
                            onAdvance={() => advance(`line-${index}-active_passive`)}
                          />
                        </Field>
                      </div>
                      <div data-po-field={`line-${index}-description`}>
                        <Field label="Description" htmlFor={`line-${index}-description`} error={fieldError(error, `items.${index}.description`)}>
                          <Input id={`line-${index}-description`} value={line.description} disabled={!editable} onChange={(event) => updateLine(index, { description: event.target.value })} />
                        </Field>
                      </div>
                      <div data-po-field={`line-${index}-qty`}>
                        <Field label="Qty" htmlFor={`line-${index}-qty`} required error={fieldError(error, `items.${index}.qty`)}>
                          <Input id={`line-${index}-qty`} inputMode="decimal" value={line.qty} disabled={!editable} onChange={(event) => updateLine(index, { qty: event.target.value })} />
                        </Field>
                      </div>
                      <div data-po-field={`line-${index}-unit_price`}>
                        <Field label="Unit price" htmlFor={`line-${index}-unit_price`} required error={fieldError(error, `items.${index}.unit_price`)}>
                          <Input id={`line-${index}-unit_price`} inputMode="decimal" value={line.unit_price} disabled={!editable} onChange={(event) => updateLine(index, { unit_price: event.target.value })} />
                        </Field>
                      </div>
                      <Field label="Total Price">
                        <Input readOnly value={money(amounts)} tabIndex={-1} />
                      </Field>
                    </div>
                  </div>
                )
              })}
            </div>
            {editable && (
              <div className="mt-3">
                <Button id="customer-po-add-line" type="button" variant="secondary" onClick={() => setLines((current) => [...current, emptyLine()])}>Add line</Button>
              </div>
            )}
            <div className="mt-3 rounded-xl border border-line bg-card px-4 py-3">
              <p className="text-xs font-medium tracking-wide text-muted uppercase">Total Price</p>
              <p className="mt-1 text-lg font-semibold text-ink">{money(total)}</p>
            </div>
          </FormSection>
        </FormCard>
        <FormActions
          secondary={<Button id="customer-po-cancel" type="button" variant="secondary" onClick={() => navigate('/customer-pos')}>Cancel</Button>}
          primary={<Button id="customer-po-save" type="submit" disabled={!editable || pending}>{pending ? 'Saving…' : 'Save Customer PO'}</Button>}
        />
      </form>
    </div>
  )
}
