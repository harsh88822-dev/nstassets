import { useState } from 'react'
import { toast } from 'sonner'
import { Button, ComboBox, Field, FormAlert, Input, Note } from '@/components/ui'
import { api, reportFormError } from '@/lib/api'
import { useAuth } from '@/lib/auth'

type Option = { id: number; name: string }

export type Receipt = {
  id: number
  customer_po_item_id: number | null
  received_qty: number
  remarks: string | null
}

export type ReconciliationLine = {
  customer_po_item_id: number | null
  extra: boolean
  item_name: string
  category: string | null
  subcategory: string | null
  make: string | null
  model: string | null
  product_type_id: number
  po_qty: number
  received_qty: number
  bound_spare_qty?: number
  missing_qty: number
  closed_missing_qty: number
  open_missing_qty: number
  additional_qty: number
  customer_qty: number
  nst_qty: number
  remarks: string
  ownership: string
  receipts: Receipt[]
}

export type Reconciliation = {
  id: number
  status: string
  confirmed_at: string | null
  uses_receipts?: boolean
  summary: {
    po_qty: number
    received_qty: number
    bound_spare_qty?: number
    missing_qty: number
    additional_qty: number
    customer_owned: number
    nst_owned: number
  }
  lines: ReconciliationLine[]
}

function statusLabel(status: string): string {
  if (status === 'pending') return 'Pending'
  if (status === 'partially_received') return 'Partially Received'
  if (status === 'fully_received') return 'Fully Received'
  if (status === 'over_received') return 'Over Received'
  if (status === 'reconciled') return 'Reconciled'
  return status
}

function qty(value: number): string {
  return value.toLocaleString(undefined, { maximumFractionDigits: 2 })
}

function OwnershipBadge({ line }: { line: ReconciliationLine }) {
  const label = line.nst_qty > 0 && line.customer_qty > 0
    ? 'Customer and NST'
    : line.nst_qty > 0
      ? 'NST Property'
      : line.open_missing_qty > 0 && line.received_qty <= 0
        ? 'Missing / Pending'
        : line.customer_qty <= 0 && line.received_qty > 0
          ? 'Pending serials'
          : 'Customer Property'
  const tone = label === 'NST Property'
    ? 'bg-[#8a5a12]/10 text-[#8a5a12]'
    : label === 'Missing / Pending'
      ? 'bg-danger/10 text-danger'
      : 'bg-ink/10 text-ink'

  return <span className={`inline-flex rounded-full px-2.5 py-1 text-xs font-medium ${tone}`}>{label}</span>
}

export function PoReconciliationPanel({
  poId,
  reconciliation,
  products,
  onChange,
  onReloadSheet,
}: {
  poId: string
  reconciliation: Reconciliation
  products: Option[]
  onChange: (next: Reconciliation) => void
  onReloadSheet: () => void
}) {
  const { can } = useAuth()
  const [itemId, setItemId] = useState('')
  const [productId, setProductId] = useState('')
  const [receivedQty, setReceivedQty] = useState('')
  const [remarks, setRemarks] = useState('')
  const [editing, setEditing] = useState<Receipt | null>(null)
  const [deleting, setDeleting] = useState<Receipt | null>(null)
  const [closing, setClosing] = useState<ReconciliationLine | null>(null)
  const [closeRemarks, setCloseRemarks] = useState('')
  const [error, setError] = useState<unknown>(null)
  const [pending, setPending] = useState(false)

  const itemOptions = reconciliation.lines
    .filter((line) => line.customer_po_item_id)
    .map((line) => ({ id: line.customer_po_item_id as number, name: line.model || line.item_name }))
  const selectedLine = reconciliation.lines.find((line) => (
    itemId ? String(line.customer_po_item_id) === itemId : productId ? !line.customer_po_item_id && String(line.product_type_id) === productId : false
  ))
  const updatingExisting = Boolean(editing || selectedLine?.receipts.length)

  async function refresh(next: Reconciliation) {
    onChange(next)
    onReloadSheet()
  }

  async function saveReceipt() {
    setPending(true)
    setError(null)
    try {
      const body = {
        customer_po_item_id: itemId ? Number(itemId) : null,
        product_type_id: itemId ? null : (productId ? Number(productId) : null),
        received_qty: Number(receivedQty),
        remarks: remarks.trim() || null,
      }
      const path = editing
        ? `/api/v1/po-assets/${poId}/receipts/${editing.id}`
        : `/api/v1/po-assets/${poId}/receipts`
      const response = await api<{ data: Reconciliation }>(path, {
        method: editing ? 'PUT' : 'POST',
        body: JSON.stringify(editing ? { received_qty: body.received_qty, remarks: body.remarks } : body),
      })
      setItemId('')
      setProductId('')
      setReceivedQty('')
      setRemarks('')
      setEditing(null)
      await refresh(response.data)
      toast.success(updatingExisting ? 'Received quantity updated.' : 'Received quantity added.')
    } catch (caught) {
      setError(caught)
      reportFormError(caught, 'The received quantity could not be saved.')
    } finally {
      setPending(false)
    }
  }

  async function removeReceipt() {
    if (!deleting) return
    setPending(true)
    try {
      const response = await api<{ data: Reconciliation }>(`/api/v1/po-assets/${poId}/receipts/${deleting.id}`, { method: 'DELETE' })
      setDeleting(null)
      await refresh(response.data)
      toast.success('Quantity entry removed.')
    } catch (caught) {
      reportFormError(caught, 'The quantity entry could not be removed.')
    } finally {
      setPending(false)
    }
  }

  async function closeMissing() {
    if (!closing?.customer_po_item_id) return
    setPending(true)
    try {
      const response = await api<{ data: Reconciliation }>(`/api/v1/po-assets/${poId}/missing-close`, {
        method: 'POST',
        body: JSON.stringify({
          customer_po_item_id: closing.customer_po_item_id,
          closed_qty: closing.open_missing_qty,
          remarks: closeRemarks.trim() || null,
        }),
      })
      setClosing(null)
      setCloseRemarks('')
      await refresh(response.data)
      toast.success('Missing quantity closed.')
    } catch (caught) {
      reportFormError(caught, 'The missing quantity could not be closed.')
    } finally {
      setPending(false)
    }
  }

  async function confirm() {
    setPending(true)
    try {
      const response = await api<{ data: Reconciliation }>(`/api/v1/po-assets/${poId}/reconcile`, { method: 'POST' })
      await refresh(response.data)
      toast.success('PO reconciliation confirmed.')
    } catch (caught) {
      reportFormError(caught, 'This PO could not be marked reconciled.')
    } finally {
      setPending(false)
    }
  }

  const cards = [
    ['PO quantity', reconciliation.summary.po_qty],
    ['Received', reconciliation.summary.received_qty],
    ['Spare used', reconciliation.summary.bound_spare_qty ?? 0],
    ['Missing', reconciliation.summary.missing_qty],
    ['Additional', reconciliation.summary.additional_qty],
    ['Customer property', reconciliation.summary.customer_owned],
    ['NST property', reconciliation.summary.nst_owned],
  ] as const

  return (
    <div className="space-y-3">
      <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <p className="text-sm text-muted">Status: <span className="font-medium text-ink">{statusLabel(reconciliation.status)}</span></p>
        {can('po-assets.edit') && reconciliation.status !== 'reconciled' && (
          <Button type="button" variant="secondary" disabled={pending} onClick={() => void confirm()}>Confirm reconciliation</Button>
        )}
      </div>
      <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
        {cards.map(([label, value]) => (
          <article key={label} className="rounded-xl border border-line bg-card px-4 py-3">
            <p className="text-sm text-muted">{label}</p>
            <p className={`mt-1 text-2xl font-semibold tabular-nums ${label === 'Missing' && value > 0 ? 'text-danger' : (label === 'Additional' || label === 'NST property') && value > 0 ? 'text-[#8a5a12]' : 'text-ink'}`}>{qty(value)}</p>
          </article>
        ))}
      </div>

      {(can('po-assets.create') || can('po-assets.edit')) && (
        <div className="rounded-xl border border-line bg-card p-4">
          <FormAlert error={error} />
          <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
            <Field label="Part code" htmlFor="receipt_item">
              <ComboBox id="receipt_item" value={itemId} options={itemOptions} disabled={Boolean(editing)} placeholder="Select a part code" onChange={(value) => { setItemId(value); setProductId('') }} />
            </Field>
            <Field label="Additional part code" htmlFor="receipt_product" hint="Use this when the received part code is not on the PO. Remaining PO quantity can also be filled from NST spare.">
              <ComboBox id="receipt_product" value={productId} options={products} disabled={Boolean(editing) || Boolean(itemId)} placeholder="Optional extra part code" onChange={setProductId} />
            </Field>
            <Field label="Received quantity" htmlFor="receipt_qty" required>
              <Input id="receipt_qty" type="number" min="0" step="0.01" value={receivedQty} onChange={(event) => setReceivedQty(event.target.value)} />
            </Field>
            <Field label="Remarks" htmlFor="receipt_remarks">
              <Input id="receipt_remarks" value={remarks} onChange={(event) => setRemarks(event.target.value)} />
            </Field>
          </div>
          <div className="mt-3 flex flex-wrap gap-2">
            <Button type="button" disabled={pending || !receivedQty || (!editing && !itemId && !productId)} onClick={() => void saveReceipt()}>
              {updatingExisting ? 'Update quantity' : 'Add received quantity'}
            </Button>
            {editing && <Button type="button" variant="secondary" onClick={() => { setEditing(null); setReceivedQty(''); setRemarks('') }}>Cancel edit</Button>}
          </div>
        </div>
      )}

      <div className="overflow-x-auto rounded-xl border border-line bg-card">
        <table className="min-w-[920px] w-full text-left text-sm">
          <thead className="bg-paper text-xs uppercase tracking-wide text-muted">
            <tr>
              <th className="px-2 py-2 font-medium">Item</th>
              <th className="px-2 py-2 font-medium">Model</th>
              <th className="px-2 py-2 font-medium">PO qty</th>
              <th className="px-2 py-2 font-medium">Received</th>
              <th className="px-2 py-2 font-medium">Spare used</th>
              <th className="px-2 py-2 font-medium">Missing</th>
              <th className="px-2 py-2 font-medium">Additional</th>
              <th className="px-2 py-2 font-medium">Ownership</th>
              <th className="px-2 py-2 font-medium">Remarks</th>
              <th className="px-2 py-2 font-medium">Actions</th>
            </tr>
          </thead>
          <tbody>
            {reconciliation.lines.map((line) => (
              <tr key={`${line.customer_po_item_id ?? 'extra'}-${line.product_type_id}`} className="border-t border-line align-top">
                <td className="px-2 py-2">
                  <div className="font-medium text-ink">{line.item_name}</div>
                  <div className="text-xs text-muted">{line.subcategory || '—'}</div>
                </td>
                <td className="px-2 py-2">{line.model || '—'}</td>
                <td className="px-2 py-2 tabular-nums">{qty(line.po_qty)}</td>
                <td className="px-2 py-2 tabular-nums">{qty(line.received_qty)}</td>
                <td className="px-2 py-2 tabular-nums">{qty(line.bound_spare_qty ?? 0)}</td>
                <td className={`px-2 py-2 tabular-nums ${line.open_missing_qty > 0 ? 'text-danger' : ''}`}>{qty(line.open_missing_qty)}</td>
                <td className={`px-2 py-2 tabular-nums ${line.additional_qty > 0 ? 'text-[#8a5a12]' : ''}`}>{qty(line.additional_qty)}</td>
                <td className="px-2 py-2"><OwnershipBadge line={line} /></td>
                <td className="px-2 py-2">{line.remarks || '—'}</td>
                <td className="px-2 py-2">
                  <div className="flex flex-col gap-1">
                    {line.receipts[0] && (
                      <div className="flex flex-wrap gap-1">
                        {can('po-assets.edit') && (
                          <Button type="button" size="sm" variant="secondary" onClick={() => {
                            setEditing(line.receipts[0])
                            setItemId(line.customer_po_item_id ? String(line.customer_po_item_id) : '')
                            setProductId(line.customer_po_item_id ? '' : String(line.product_type_id))
                            setReceivedQty(String(line.received_qty))
                            setRemarks(line.receipts[0].remarks ?? '')
                          }}>Edit</Button>
                        )}
                        {can('po-assets.delete') && (
                          <Button type="button" size="sm" variant="secondary" onClick={() => setDeleting({ ...line.receipts[0], received_qty: line.received_qty })}>Delete</Button>
                        )}
                      </div>
                    )}
                    {can('po-assets.edit') && line.open_missing_qty > 0 && line.customer_po_item_id && (
                      <Button type="button" size="sm" variant="secondary" onClick={() => setClosing(line)}>Close missing</Button>
                    )}
                  </div>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      {deleting && (
        <Note tone="danger">
          Remove received quantity {qty(deleting.received_qty)}? This updates missing and additional quantities.
          <span className="mt-2 flex gap-2">
            <Button type="button" variant="danger" disabled={pending} onClick={() => void removeReceipt()}>Delete entry</Button>
            <Button type="button" variant="secondary" onClick={() => setDeleting(null)}>Cancel</Button>
          </span>
        </Note>
      )}
      {closing && (
        <Note>
          Close missing quantity {qty(closing.open_missing_qty)} for {closing.item_name}.
          <div className="mt-2">
            <Input value={closeRemarks} placeholder="Remarks" onChange={(event) => setCloseRemarks(event.target.value)} />
          </div>
          <span className="mt-2 flex gap-2">
            <Button type="button" disabled={pending} onClick={() => void closeMissing()}>Close missing</Button>
            <Button type="button" variant="secondary" onClick={() => setClosing(null)}>Cancel</Button>
          </span>
        </Note>
      )}
    </div>
  )
}
