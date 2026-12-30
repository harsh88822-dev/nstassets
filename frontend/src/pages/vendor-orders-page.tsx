import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import { Navigate, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { toast } from 'sonner'
import { PageActionBar } from '@/components/action-bar'
import { DatePicker } from '@/components/date-picker'
import { RecordList, RowActions } from '@/components/record-list'
import { Button, ButtonLink, ComboBox, DetailList, Field, FormActions, FormAlert, FormCard, FormGrid, FormSection, Input, Note } from '@/components/ui'
import { ApiError, api, ensureCsrf, fieldError, reportFormError, validationError } from '@/lib/api'
import { useAuth } from '@/lib/auth'
import { formatDate, formatDateTime } from '@/lib/utils'

type Option = { id: number; name: string }

type Line = {
  customer_po_item_id: number
  category: string | null
  subcategory: string | null
  product: string | null
  customer_qty: number
  already_ordered_qty: number
  already_received_qty: number
  ordered_qty: string
  received_qty: string
}

type PoLines = {
  id: number
  purchase_order_number: string | null
  po_number: string
  project: Option | null
  lines: Omit<Line, 'ordered_qty' | 'received_qty'>[]
}

type OrderRow = {
  id: number
  order_number: string
  vendor_name: string
  vendor_order_number: string | null
  order_date: string | null
  customer_po: { id: number; name: string } | null
  project: Option | null
}

type OrderDetail = OrderRow & {
  customer_po_id: number
  items: {
    customer_po_item_id: number
    ordered_qty: number
    received_qty: number
    customer_qty: number | null
    category: string | null
    subcategory: string | null
    product: string | null
  }[]
  creator: Option | null
  updater: Option | null
  created_at: string | null
  updated_at: string | null
}

type Page = {
  data: OrderRow[]
  meta: { current_page: number; last_page: number; total: number }
}

function qtyText(value: number): string {
  return Number.isInteger(value) ? String(value) : String(value)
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

  return { options, loading }
}

export function VendorOrdersPage() {
  const { can } = useAuth()
  const [query, setQuery] = useState('')
  const [page, setPage] = useState(1)
  const [result, setResult] = useState<Page | null>(null)
  const [reloadKey, setReloadKey] = useState(0)

  useEffect(() => {
    if (!can('vendor-orders.view')) return
    let active = true
    const params = new URLSearchParams({ page: String(page), per_page: '15' })
    if (query.trim()) params.set('search', query.trim())
    setResult(null)
    api<Page>(`/api/v1/vendor-orders?${params}`)
      .then((response) => {
        if (active) setResult(response)
      })
      .catch(() => {
        if (active) toast.error('Vendor orders could not be loaded.')
      })
    return () => {
      active = false
    }
  }, [page, query, reloadKey, can])

  if (!can('vendor-orders.view')) return <Navigate to="/" replace />

  async function remove(id: number) {
    try {
      await ensureCsrf()
      await api(`/api/v1/vendor-orders/${id}`, { method: 'DELETE' })
      toast.success('Vendor order removed. Its reference stays reserved.')
      setReloadKey((value) => value + 1)
    } catch (caught) {
      toast.error(caught instanceof ApiError ? caught.message : 'Delete failed.')
    }
  }

  return (
    <div className="mx-auto max-w-6xl">
      <div className="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-end sm:justify-between">
        <div className="min-w-0">
          <h1 className="text-2xl font-semibold tracking-tight text-ink">Vendor Orders</h1>
          <p className="mt-1 text-sm text-muted">{result ? `${result.meta.total} vendor order${result.meta.total === 1 ? '' : 's'}` : 'Loading…'}</p>
        </div>
        {can('vendor-orders.create') && (
          <ButtonLink className="w-full sm:w-auto" to="/vendor-orders/new">Add vendor order</ButtonLink>
        )}
      </div>

      <div className="mt-2">
        <RecordList
          hideHeader
          title="Vendor Orders"
          summary=""
          query={query}
          onQueryChange={(value) => {
            setPage(1)
            setQuery(value)
          }}
          searchPlaceholder="Search vendor, order number, or customer PO"
          empty={query.trim() ? 'No vendor orders match this search.' : 'No vendor orders yet. Add one against a customer PO.'}
          loading={!result}
          rows={result?.data ?? []}
          page={page}
          lastPage={result?.meta.last_page ?? 1}
          onPage={setPage}
          columns={[
            { key: 'order_number', label: 'Reference', value: (row) => row.order_number },
            { key: 'vendor_name', label: 'Vendor', value: (row) => row.vendor_name },
            { key: 'vendor_order_number', label: 'Vendor order no.', value: (row) => row.vendor_order_number || '—' },
            { key: 'customer_po', label: 'Customer PO', value: (row) => row.customer_po?.name ?? '—' },
            { key: 'project', label: 'Project', value: (row) => row.project?.name ?? '—' },
            { key: 'order_date', label: 'Order date', value: (row) => formatDate(row.order_date) },
          ]}
          actions={(row) => (
            <RowActions
              viewTo={`/vendor-orders/${row.id}?view=1`}
              editTo={`/vendor-orders/${row.id}`}
              canEdit={can('vendor-orders.edit')}
              canDelete={can('vendor-orders.delete')}
              onDelete={() => remove(row.id)}
            />
          )}
        />
      </div>
    </div>
  )
}

export function VendorOrderFormPage() {
  const { id } = useParams()
  const navigate = useNavigate()
  const [params] = useSearchParams()
  const { can } = useAuth()
  const editing = Boolean(id)
  const viewing = editing && params.get('view') === '1'
  const editable = editing ? can('vendor-orders.edit') : can('vendor-orders.create')
  const [record, setRecord] = useState<OrderDetail | null>(null)
  const [projectId, setProjectId] = useState('')
  const [customerPoId, setCustomerPoId] = useState('')
  const [vendorName, setVendorName] = useState('')
  const [vendorOrderNumber, setVendorOrderNumber] = useState('')
  const [orderDate, setOrderDate] = useState('')
  const [lines, setLines] = useState<Line[]>([])
  const [error, setError] = useState<unknown>(null)
  const [pending, setPending] = useState(false)
  const [confirmingDelete, setConfirmingDelete] = useState(false)
  const [loadingLines, setLoadingLines] = useState(false)

  const projects = useDropdown('/api/v1/projects?dropdown=1')
  const orders = useDropdown(projectId ? `/api/v1/vendor-orders/customer-pos?project_id=${projectId}` : null)

  useEffect(() => {
    if (!id) return
    api<{ data: OrderDetail }>(`/api/v1/vendor-orders/${id}`)
      .then((response) => applyRecord(response.data))
      .catch(() => toast.error('This vendor order could not be loaded.'))
  }, [id])

  useEffect(() => {
    if (!customerPoId || viewing) return
    let active = true
    setLoadingLines(true)
    const except = id ? `?except_vendor_order_id=${id}` : ''
    api<{ data: PoLines }>(`/api/v1/vendor-orders/customer-pos/${customerPoId}${except}`)
      .then((response) => {
        if (!active) return
        setLines((current) => response.data.lines.map((line) => {
          const saved = current.find((item) => item.customer_po_item_id === line.customer_po_item_id)
          const fromRecord = record?.items.find((item) => item.customer_po_item_id === line.customer_po_item_id)
          return {
            ...line,
            ordered_qty: saved?.ordered_qty ?? (fromRecord ? qtyText(fromRecord.ordered_qty) : ''),
            received_qty: saved?.received_qty ?? (fromRecord ? qtyText(fromRecord.received_qty) : ''),
          }
        }))
      })
      .catch(() => {
        if (active) {
          setLines([])
          toast.error('Customer PO lines could not be loaded.')
        }
      })
      .finally(() => {
        if (active) setLoadingLines(false)
      })
    return () => {
      active = false
    }
  }, [customerPoId, id, viewing, record])

  function applyRecord(item: OrderDetail) {
    setRecord(item)
    setProjectId(item.project?.id ? String(item.project.id) : '')
    setCustomerPoId(String(item.customer_po_id))
    setVendorName(item.vendor_name)
    setVendorOrderNumber(item.vendor_order_number ?? '')
    setOrderDate(item.order_date ?? '')
  }

  if (!can('vendor-orders.view')) return <Navigate to="/" replace />
  if (!editing && !can('vendor-orders.create')) return <Navigate to="/vendor-orders" replace />
  if (editing && !viewing && !can('vendor-orders.edit')) return <Navigate to={`/vendor-orders/${id}?view=1`} replace />

  function updateLine(itemId: number, patch: Partial<Line>) {
    setLines((current) => current.map((line) => (line.customer_po_item_id === itemId ? { ...line, ...patch } : line)))
  }

  async function onSubmit(event: FormEvent) {
    event.preventDefault()
    if (!editable) return
    setPending(true)
    setError(null)

    const local: Record<string, string> = {}
    if (!projectId) local.project_id = 'Select a project.'
    if (!customerPoId) local.customer_po_id = 'Select a customer PO.'
    if (!vendorName.trim()) local.vendor_name = 'Enter the vendor name.'
    if (!orderDate) local.order_date = 'Enter the vendor order date.'
    const filled = lines.filter((line) => Number(line.ordered_qty) > 0 || Number(line.received_qty) > 0)
    if (filled.length === 0) local.items = 'Enter a vendor quantity or a received quantity for at least one product.'
    lines.forEach((line, index) => {
      if (line.ordered_qty.trim() && (Number.isNaN(Number(line.ordered_qty)) || Number(line.ordered_qty) < 0)) {
        local[`items.${index}.ordered_qty`] = 'Enter a vendor quantity of zero or more.'
      }
      if (line.received_qty.trim() && (Number.isNaN(Number(line.received_qty)) || Number(line.received_qty) < 0)) {
        local[`items.${index}.received_qty`] = 'Enter a received quantity of zero or more.'
      }
    })
    if (Object.keys(local).length) {
      const failed = validationError(local)
      setError(failed)
      reportFormError(failed)
      setPending(false)
      return
    }

    const payload = {
      customer_po_id: Number(customerPoId),
      vendor_name: vendorName.trim(),
      vendor_order_number: vendorOrderNumber.trim() || null,
      order_date: orderDate,
      items: lines.map((line) => ({
        customer_po_item_id: line.customer_po_item_id,
        ordered_qty: line.ordered_qty.trim() === '' ? 0 : Number(line.ordered_qty),
        received_qty: line.received_qty.trim() === '' ? 0 : Number(line.received_qty),
      })),
    }

    try {
      await ensureCsrf()
      if (editing) {
        const response = await api<{ data: OrderDetail }>(`/api/v1/vendor-orders/${id}`, { method: 'PUT', body: JSON.stringify(payload) })
        applyRecord(response.data)
        toast.success('Vendor order updated.')
        navigate(`/vendor-orders/${id}?view=1`)
      } else {
        const response = await api<{ data: OrderDetail }>('/api/v1/vendor-orders', { method: 'POST', body: JSON.stringify(payload) })
        toast.success('Vendor order added.')
        navigate(`/vendor-orders/${response.data.id}?view=1`)
      }
    } catch (caught) {
      setError(caught)
      reportFormError(caught, 'Vendor order could not be saved.')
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
      await api(`/api/v1/vendor-orders/${id}`, { method: 'DELETE' })
      toast.success('Vendor order removed. Its reference stays reserved.')
      navigate('/vendor-orders')
    } catch (caught) {
      toast.error(caught instanceof ApiError ? caught.message : 'Delete failed.')
    }
  }

  if (viewing) {
    return (
      <div className="mx-auto w-full max-w-6xl">
        <header className="mb-3">
          <h1 className="text-2xl font-semibold tracking-tight text-ink sm:text-3xl">{record?.order_number ?? 'Vendor order'}</h1>
          <p className="mt-2 max-w-2xl text-sm leading-6 text-muted">Saved vendor order. Use Edit to change quantities or receipt.</p>
        </header>
        <PageActionBar
          backTo="/vendor-orders"
          editTo={`/vendor-orders/${id}`}
          canEdit={editable}
          canDelete={can('vendor-orders.delete')}
          confirmingDelete={confirmingDelete}
          onDelete={() => void remove()}
          onCancelDelete={() => setConfirmingDelete(false)}
        />
        {confirmingDelete && <div className="mb-4"><Note tone="danger">Removing this vendor order keeps its reference reserved. Shortfall and extra quantities update after it is removed.</Note></div>}
        {!record ? (
          <p className="text-sm text-muted">Loading this vendor order.</p>
        ) : (
          <div className="space-y-3">
            <FormCard>
              <FormSection title="Vendor order">
                <DetailList items={[
                  { label: 'Project', value: record.project?.name },
                  { label: 'Customer PO', value: record.customer_po?.name },
                  { label: 'Vendor', value: record.vendor_name },
                  { label: 'Vendor order number', value: record.vendor_order_number },
                  { label: 'Order date', value: formatDate(record.order_date) },
                  { label: 'Reference', value: record.order_number },
                  { label: 'Added by', value: record.creator?.name },
                  { label: 'Added at', value: formatDateTime(record.created_at) },
                  { label: 'Updated by', value: record.updater?.name },
                  { label: 'Updated at', value: formatDateTime(record.updated_at) },
                ]} />
              </FormSection>
            </FormCard>
            <FormCard>
              <FormSection title="Products">
                <div className="overflow-x-auto">
                  <table className="min-w-full text-left text-sm">
                    <thead className="text-muted">
                      <tr>
                        <th className="px-2 py-2 font-medium">Product</th>
                        <th className="px-2 py-2 font-medium">Customer qty</th>
                        <th className="px-2 py-2 font-medium">Vendor qty</th>
                        <th className="px-2 py-2 font-medium">Received qty</th>
                      </tr>
                    </thead>
                    <tbody>
                      {record.items.map((item) => (
                        <tr key={item.customer_po_item_id} className="border-t border-line">
                          <td className="px-2 py-2">{item.product ?? '—'}</td>
                          <td className="px-2 py-2 tabular-nums">{item.customer_qty ?? '—'}</td>
                          <td className="px-2 py-2 tabular-nums">{item.ordered_qty}</td>
                          <td className="px-2 py-2 tabular-nums">{item.received_qty}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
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
          <h1 className="text-2xl font-semibold tracking-tight text-ink sm:text-3xl">Edit vendor order</h1>
          <p className="mt-2 text-sm text-muted">Loading this vendor order.</p>
        </header>
      </div>
    )
  }

  return (
    <div className="mx-auto w-full max-w-6xl">
      <header className="mb-3">
        <h1 className="text-2xl font-semibold tracking-tight text-ink">{editing ? 'Edit vendor order' : 'Add vendor order'}</h1>
        <p className="mt-2 max-w-2xl text-sm leading-6 text-muted">
          Choose the customer PO, then enter the quantity ordered from the vendor and the quantity received. The PO quantity report uses these numbers for shortfall and extra receipts.
        </p>
      </header>
      <PageActionBar
        backTo="/vendor-orders"
        viewTo={editing ? `/vendor-orders/${id}?view=1` : undefined}
        canView={editing}
        canDelete={editing && can('vendor-orders.delete')}
        confirmingDelete={confirmingDelete}
        onDelete={editing ? () => void remove() : undefined}
        onCancelDelete={() => setConfirmingDelete(false)}
      />
      <form className="space-y-3" onSubmit={(event) => void onSubmit(event)} noValidate>
        <FormAlert error={error} />
        <FormCard>
          <FormSection title="Order" description="The customer PO lines load after you select the PO. Leave a product blank if this vendor order does not include it.">
            <FormGrid>
              <Field label="Project" htmlFor="project_id" required error={fieldError(error, 'project_id')}>
                <ComboBox
                  id="project_id"
                  required
                  value={projectId}
                  options={projects.options}
                  loading={projects.loading}
                  disabled={!editable || editing}
                  placeholder="Select a project"
                  onChange={(value) => {
                    setProjectId(value)
                    setCustomerPoId('')
                    setLines([])
                  }}
                />
              </Field>
              <Field label="Customer PO" htmlFor="customer_po_id" required error={fieldError(error, 'customer_po_id')}>
                <ComboBox
                  id="customer_po_id"
                  required
                  value={customerPoId}
                  options={orders.options}
                  loading={orders.loading}
                  disabled={!editable || editing || !projectId}
                  placeholder={projectId ? 'Select a customer PO' : 'Select a project first'}
                  onChange={(value) => {
                    setCustomerPoId(value)
                    setLines([])
                  }}
                />
              </Field>
              <Field label="Vendor" htmlFor="vendor_name" required error={fieldError(error, 'vendor_name')}>
                <Input id="vendor_name" value={vendorName} disabled={!editable} onChange={(event) => setVendorName(event.target.value)} />
              </Field>
              <Field label="Vendor order number" htmlFor="vendor_order_number" error={fieldError(error, 'vendor_order_number')}>
                <Input id="vendor_order_number" value={vendorOrderNumber} disabled={!editable} onChange={(event) => setVendorOrderNumber(event.target.value)} />
              </Field>
              <Field label="Order date" htmlFor="order_date" required error={fieldError(error, 'order_date')}>
                <DatePicker id="order_date" value={orderDate} disabled={!editable} onChange={setOrderDate} />
              </Field>
              <Field label="Reference" htmlFor="order_number" hint={editing ? 'Assigned when this vendor order was added.' : 'Assigned when you save.'}>
                <Input id="order_number" value={record?.order_number ?? ''} readOnly placeholder="Assigned on save" />
              </Field>
            </FormGrid>
          </FormSection>
        </FormCard>

        <FormCard>
          <FormSection title="Products" description="Already ordered and already received are totals from other vendor orders on this customer PO.">
            {fieldError(error, 'items') && <p className="mb-2 text-sm text-danger">{fieldError(error, 'items')}</p>}
            {!customerPoId && <p className="text-sm text-muted">Select a customer PO to load its products.</p>}
            {customerPoId && loadingLines && <p className="text-sm text-muted">Loading products.</p>}
            {customerPoId && !loadingLines && lines.length === 0 && <p className="text-sm text-muted">This customer PO has no product lines.</p>}
            {lines.length > 0 && (
              <div className="overflow-x-auto">
                <table className="min-w-full text-left text-sm">
                  <thead className="text-muted">
                    <tr>
                      <th className="px-2 py-2 font-medium">Product</th>
                      <th className="px-2 py-2 font-medium">Customer qty</th>
                      <th className="px-2 py-2 font-medium">Already ordered</th>
                      <th className="px-2 py-2 font-medium">Already received</th>
                      <th className="px-2 py-2 font-medium">Vendor qty</th>
                      <th className="px-2 py-2 font-medium">Received qty</th>
                    </tr>
                  </thead>
                  <tbody>
                    {lines.map((line, index) => (
                      <tr key={line.customer_po_item_id} className="border-t border-line align-top">
                        <td className="px-2 py-2">
                          <p>{line.product ?? '—'}</p>
                          <p className="text-xs text-muted">{[line.category, line.subcategory].filter(Boolean).join(' · ')}</p>
                        </td>
                        <td className="px-2 py-2 tabular-nums">{qtyText(line.customer_qty)}</td>
                        <td className="px-2 py-2 tabular-nums">{qtyText(line.already_ordered_qty)}</td>
                        <td className="px-2 py-2 tabular-nums">{qtyText(line.already_received_qty)}</td>
                        <td className="px-2 py-2">
                          <Input
                            id={`vendor-qty-${line.customer_po_item_id}`}
                            inputMode="decimal"
                            value={line.ordered_qty}
                            disabled={!editable}
                            aria-label={`Vendor quantity for ${line.product ?? 'product'}`}
                            onChange={(event) => updateLine(line.customer_po_item_id, { ordered_qty: event.target.value })}
                          />
                          {fieldError(error, `items.${index}.ordered_qty`) && <p className="mt-1 text-xs text-danger">{fieldError(error, `items.${index}.ordered_qty`)}</p>}
                        </td>
                        <td className="px-2 py-2">
                          <Input
                            id={`received-qty-${line.customer_po_item_id}`}
                            inputMode="decimal"
                            value={line.received_qty}
                            disabled={!editable}
                            aria-label={`Received quantity for ${line.product ?? 'product'}`}
                            onChange={(event) => updateLine(line.customer_po_item_id, { received_qty: event.target.value })}
                          />
                          {fieldError(error, `items.${index}.received_qty`) && <p className="mt-1 text-xs text-danger">{fieldError(error, `items.${index}.received_qty`)}</p>}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </FormSection>
        </FormCard>

        <FormActions
          primary={<Button className="w-full sm:w-auto" type="submit" disabled={pending || !editable}>{pending ? 'Saving…' : editing ? 'Save changes' : 'Add vendor order'}</Button>}
          secondary={<Button className="w-full sm:w-auto" type="button" variant="secondary" onClick={() => navigate('/vendor-orders')}>Cancel</Button>}
        />
      </form>
    </div>
  )
}
