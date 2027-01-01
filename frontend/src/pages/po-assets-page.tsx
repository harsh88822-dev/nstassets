import { Fragment, useEffect, useMemo, useRef, useState } from 'react'
import { Link, Navigate } from 'react-router-dom'
import { toast } from 'sonner'
import { DatePicker } from '@/components/date-picker'
import { PoReconciliationPanel } from '@/components/po-reconciliation'
import type { Reconciliation } from '@/components/po-reconciliation'
import { nstRowClass, OwnershipPill } from '@/components/record-list'
import { LookupCombo } from '@/components/quick-add'
import { Button, ComboBox, Field, FormAlert, FormCard, FormGrid, Input, Note } from '@/components/ui'
import { ApiError, api, apiUrl, ensureCsrf, fieldError, reportFormError } from '@/lib/api'
import { useAuth } from '@/lib/auth'
import { formatDate, formatDateTime } from '@/lib/utils'

type Option = { id: number; name: string }
type ProductOption = Option & {
  manufacturer?: Option | null
  model?: Option | null
}

function isNstUnit(row?: Pick<EntryRow, 'bound_spare' | 'usage_status'> | null): boolean {
  return Boolean(row?.bound_spare || row?.usage_status === 'spare')
}

function partCodeLabel(product: ProductOption): string {
  const code = product.model?.name?.trim() || product.name
  const extras = [product.manufacturer?.name, product.name && product.name !== code ? product.name : null].filter(Boolean)
  return extras.length ? `${code} · ${extras.join(' · ')}` : code
}

type PoOption = {
  id: number
  name: string
  po_number: string
  purchase_order_number: string | null
  unit_count: number
  saved_count: number
}

type EntryRow = {
  customer_po_item_id: number | null
  unit_index: number
  category: string | null
  subcategory: string | null
  product: string
  product_type_id: number
  ownership?: string | null
  usage_status?: string | null
  bound_spare?: boolean
  bound_away?: boolean
  bound_po_number?: string | null
  origin_po_number?: string | null
  connected_po_number?: string | null
  row_key?: string
  active_passive: string | null
  location_id: number | null
  serial_number: string | null
  mac_address: string | null
  warranty_start: string | null
  warranty_end: string | null
  asset_id: number | null
  asset_code: string | null
  saved: boolean
}

type Sheet = {
  id: number
  po_number: string
  purchase_order_number: string | null
  project: Option | null
  end_customer: Option | null
  draft_saved_at: string | null
  reconciliation?: Reconciliation
  rows: EntryRow[]
}

type DraftRow = {
  row_key: string
  customer_po_item_id: number | null
  product_type_id: number
  unit_index: number
  active_passive: string
  location_id: string
  serial_number: string
  mac_address: string
  warranty_start: string
  warranty_end: string
  saved: boolean
}

type SpareOption = {
  id: number
  asset_code: string
  serial_number: string | null
  mac_address?: string | null
  warranty_start?: string | null
  warranty_end?: string | null
  usage_status?: string | null
  ownership?: string | null
  location: string | null
  project?: string | null
  product?: string | null
  customer?: string | null
  ordered_po?: string | null
}

type NstDetail = {
  id: number | string
  asset_code: string | null
  serial_number: string | null
  mac_address: string | null
  warranty_start: string | null
  warranty_end: string | null
  location: string | null
  project: string | null
  product: string | null
  customer: string | null
  usage: string
}

type SpareGroup = {
  customer_po_item_id: number
  remaining_qty?: number
  spare_count: number
  spares: SpareOption[]
}

type UploadResult = {
  filled: number
  skipped_saved: number
  errors: { row: number; message: string }[]
}

const PAGE_SIZE = 50

function pageForErrors(errors: Record<string, string>, rows: DraftRow[]): number | null {
  const key = Object.keys(errors)[0]
  const match = key?.match(/^rows\.(.+)\.[a-z_]+$/)
  if (!match) return null
  const index = rows.findIndex((row) => rowKey(row) === match[1])
  if (index < 0) return null
  return Math.floor(index / PAGE_SIZE) + 1
}

function rowKey(row: { row_key?: string; customer_po_item_id: number | null; product_type_id?: number; unit_index: number }): string {
  if (row.row_key) return row.row_key
  if (row.customer_po_item_id) return `${row.customer_po_item_id}.${row.unit_index}`
  return `extra.${row.product_type_id ?? 0}.${row.unit_index}`
}

function groupKey(row: { customer_po_item_id?: number | null; product_type_id?: number | null }): string {
  if (row.customer_po_item_id) return `item:${row.customer_po_item_id}`
  return `extra:${row.product_type_id ?? 0}`
}

function usageLabel(status: string | null | undefined, boundAway?: boolean, boundPo?: string | null): string {
  if (boundAway) return boundPo ? `Used on ${boundPo}` : 'Used on another PO'
  if (status === 'spare') return 'Spare'
  if (status === 'installed' || status === 'pending') return 'Installed'
  return '—'
}

function poTrackLabel(row?: Pick<EntryRow, 'origin_po_number' | 'connected_po_number' | 'bound_spare' | 'bound_away'> | null): string | null {
  if (!row?.origin_po_number && !row?.connected_po_number) return null
  if (row.bound_spare || row.bound_away) {
    const ordered = row.origin_po_number ? `Ordered on ${row.origin_po_number}` : null
    const connected = row.connected_po_number ? `Connected to ${row.connected_po_number}` : null
    return [ordered, connected].filter(Boolean).join(' · ')
  }
  return row.origin_po_number ? `Ordered on ${row.origin_po_number}` : null
}

function toDraft(row: EntryRow): DraftRow {
  return {
    row_key: rowKey(row),
    customer_po_item_id: row.customer_po_item_id,
    product_type_id: row.product_type_id,
    unit_index: row.unit_index,
    active_passive: row.active_passive ?? '',
    location_id: row.location_id ? String(row.location_id) : '',
    serial_number: row.serial_number ?? '',
    mac_address: row.mac_address ?? '',
    warranty_start: row.warranty_start ?? '',
    warranty_end: row.warranty_end ?? '',
    saved: row.saved,
  }
}

function payloadRows(rows: DraftRow[]) {
  return rows.filter((row) => !row.saved).map((row) => ({
    customer_po_item_id: row.customer_po_item_id,
    product_type_id: row.product_type_id,
    unit_index: row.unit_index,
    active_passive: row.active_passive || null,
    location_id: row.location_id ? Number(row.location_id) : null,
    serial_number: row.serial_number.trim() || null,
    mac_address: row.mac_address.trim() || null,
    warranty_start: row.warranty_start || null,
    warranty_end: row.warranty_end || null,
  }))
}

export function PoAssetsPage() {
  const { can } = useAuth()
  const projects = useDropdown<Option>('/api/v1/projects?dropdown=1')
  const locations = useDropdown<Option>('/api/v1/locations?dropdown=1')
  const products = useDropdown<ProductOption>('/api/v1/product-types?dropdown=1')
  const [projectId, setProjectId] = useState('')
  const [poId, setPoId] = useState('')
  const [orders, setOrders] = useState<PoOption[]>([])
  const [ordersLoading, setOrdersLoading] = useState(false)
  const [sheet, setSheet] = useState<Sheet | null>(null)
  const [rows, setRows] = useState<DraftRow[]>([])
  const [locationId, setLocationId] = useState('')
  const [error, setError] = useState<unknown>(null)
  const [draftSavedAt, setDraftSavedAt] = useState<string | null>(null)
  const [savingDraft, setSavingDraft] = useState(false)
  const [pending, setPending] = useState(false)
  const [downloading, setDownloading] = useState(false)
  const [uploading, setUploading] = useState(false)
  const [uploadResult, setUploadResult] = useState<UploadResult | null>(null)
  const [page, setPage] = useState(1)
  const [spareGroups, setSpareGroups] = useState<SpareGroup[]>([])
  const [spareChoice, setSpareChoice] = useState<Record<number, string>>({})
  const [binding, setBinding] = useState(false)
  const [marking, setMarking] = useState<number | null>(null)
  const [nstOpen, setNstOpen] = useState(false)
  const fileRef = useRef<HTMLInputElement>(null)
  const dirty = useRef(false)
  const rowsRef = useRef(rows)
  const poRef = useRef(poId)
  rowsRef.current = rows
  poRef.current = poId

  useEffect(() => {
    if (!projectId) {
      setOrders([])
      setPoId('')
      setSheet(null)
      setRows([])
      return
    }
    let active = true
    setOrdersLoading(true)
    api<{ data: PoOption[] }>(`/api/v1/po-assets?project_id=${projectId}`)
      .then((response) => {
        if (!active) return
        setOrders(response.data)
        setPoId((current) => response.data.some((order) => String(order.id) === current) ? current : '')
      })
      .catch(() => {
        if (active) toast.error('Purchase orders for this project could not be loaded.')
      })
      .finally(() => {
        if (active) setOrdersLoading(false)
      })
    return () => {
      active = false
    }
  }, [projectId])

  useEffect(() => {
    if (!poId) {
      setSheet(null)
      setRows([])
      setSpareGroups([])
      setDraftSavedAt(null)
      setPage(1)
      dirty.current = false
      return
    }
    let active = true
    api<{ data: Sheet }>(`/api/v1/po-assets/${poId}`)
      .then((response) => {
        if (!active) return
        setSheet(response.data)
        setRows(response.data.rows.map(toDraft))
        setDraftSavedAt(response.data.draft_saved_at)
        setError(null)
        setUploadResult(null)
        setPage(1)
        dirty.current = false
      })
      .catch(() => {
        if (active) toast.error('This purchase order could not be loaded.')
      })
    api<{ data: SpareGroup[] }>(`/api/v1/po-assets/${poId}/spares`)
      .then((response) => {
        if (active) setSpareGroups(response.data)
      })
      .catch(() => {
        if (active) setSpareGroups([])
      })
    return () => {
      active = false
    }
  }, [poId])

  async function saveDraft(showToast = false, keepalive = false): Promise<boolean> {
    const currentPo = poRef.current
    if (!currentPo || !dirty.current) return true
    setSavingDraft(true)
    try {
      const body = JSON.stringify({ rows: payloadRows(rowsRef.current) })
      if (keepalive) {
        const token = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)
        const response = await fetch(apiUrl(`/api/v1/po-assets/${currentPo}/draft`), {
          method: 'PUT',
          credentials: 'include',
          keepalive: true,
          headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            ...(token ? { 'X-XSRF-TOKEN': decodeURIComponent(token[1]) } : {}),
          },
          body,
        })
        if (!response.ok) throw new Error('Draft failed')
        dirty.current = false
        return true
      }
      await ensureCsrf()
      const response = await api<{ data: { draft_saved_at: string | null } }>(`/api/v1/po-assets/${currentPo}/draft`, {
        method: 'PUT',
        body,
      })
      dirty.current = false
      setDraftSavedAt(response.data.draft_saved_at)
      if (showToast) toast.success('Draft saved.')
      return true
    } catch {
      if (!keepalive) toast.error('Draft could not be saved.')
      return false
    } finally {
      setSavingDraft(false)
    }
  }

  async function changeProject(value: string) {
    if (!(await saveDraft())) return
    setProjectId(value)
    setPoId('')
  }

  async function changePo(value: string) {
    if (value === poId) return
    if (!(await saveDraft())) return
    setPoId(value)
  }

  useEffect(() => {
    if (!poId) return
    const timer = window.setTimeout(() => {
      void saveDraft()
    }, 1500)
    return () => window.clearTimeout(timer)
  }, [poId, rows])

  useEffect(() => {
    function flush() {
      if (document.visibilityState === 'hidden') void saveDraft(false, true)
    }
    function leave() {
      void saveDraft(false, true)
    }
    document.addEventListener('visibilitychange', flush)
    window.addEventListener('pagehide', leave)
    const interval = window.setInterval(() => {
      void saveDraft()
    }, 120000)
    return () => {
      document.removeEventListener('visibilitychange', flush)
      window.removeEventListener('pagehide', leave)
      window.clearInterval(interval)
    }
  }, [poId])

  const poOptions = useMemo(() => orders.map((order) => ({
    id: order.id,
    name: order.name,
  })), [orders])

  if (!can('assets.create')) return <Navigate to="/" replace />

  function updateRow(key: string, patch: Partial<DraftRow>) {
    dirty.current = true
    setRows((current) => current.map((row) => rowKey(row) === key ? { ...row, ...patch } : row))
  }

  function applyLocation(value: string) {
    setLocationId(value)
    if (!value) return
    dirty.current = true
    setRows((current) => current.map((row) => row.saved || row.location_id ? row : { ...row, location_id: value }))
  }

  async function downloadExcel() {
    if (!poId) return
    if (!(await saveDraft())) return
    setDownloading(true)
    try {
      await ensureCsrf()
      const response = await fetch(apiUrl(`/api/v1/po-assets/${poId}/excel`), {
        credentials: 'include',
        headers: { Accept: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' },
      })
      if (!response.ok) throw new Error('Download failed')
      const blob = await response.blob()
      const url = URL.createObjectURL(blob)
      const anchor = document.createElement('a')
      const match = response.headers.get('Content-Disposition')?.match(/filename="?([^"]+)"?/)
      anchor.href = url
      anchor.download = match?.[1] || 'incoming-assets.xlsx'
      anchor.click()
      URL.revokeObjectURL(url)
      toast.success('Excel sheet downloaded.')
    } catch {
      toast.error('Excel sheet could not be downloaded.')
    } finally {
      setDownloading(false)
    }
  }

  async function uploadExcel(file: File | null) {
    if (!file || !poId) return
    if (!(await saveDraft())) return
    setUploading(true)
    setError(null)
    try {
      await ensureCsrf()
      const body = new FormData()
      body.append('file', file)
      const response = await api<{ data: UploadResult & { sheet: Sheet } }>(`/api/v1/po-assets/${poId}/excel`, { method: 'POST', body })
      setSheet(response.data.sheet)
      setRows(response.data.sheet.rows.map(toDraft))
      setDraftSavedAt(response.data.sheet.draft_saved_at)
      setPage(1)
      setUploadResult({
        filled: response.data.filled,
        skipped_saved: response.data.skipped_saved,
        errors: response.data.errors,
      })
      dirty.current = false
      if (response.data.filled > 0) {
        toast.success(`${response.data.filled} unit${response.data.filled === 1 ? '' : 's'} filled from the Excel sheet.`)
      } else {
        toast.error('No units were filled. Check the row errors.')
      }
    } catch (caught) {
      if (caught instanceof ApiError) {
        const first = Object.values(caught.errors)[0]?.[0]
        toast.error(first ?? caught.message)
      } else {
        toast.error('Excel sheet could not be uploaded.')
      }
    } finally {
      setUploading(false)
      if (fileRef.current) fileRef.current.value = ''
    }
  }

  async function saveAssets() {
    if (!poId) return
    setPending(true)
    setError(null)
    try {
      if (!(await saveDraft())) return
      await ensureCsrf()
      const response = await api<{ data: { created: number; errors: Record<string, string>; sheet: Sheet } }>(`/api/v1/po-assets/${poId}`, {
        method: 'POST',
        body: JSON.stringify({ rows: payloadRows(rows) }),
      })
      setSheet(response.data.sheet)
      setRows(response.data.sheet.rows.map(toDraft))
      setDraftSavedAt(response.data.sheet.draft_saved_at)
      dirty.current = false
      const errorPage = pageForErrors(response.data.errors ?? {}, response.data.sheet.rows.map(toDraft))
      if (errorPage) setPage(errorPage)
      if (response.data.created > 0) {
        toast.success(`${response.data.created} asset${response.data.created === 1 ? '' : 's'} saved. Unfinished rows stay in the draft.`)
      } else {
        toast.message('No complete rows were ready to save. The entered units are kept in the draft.')
      }
      if (Object.keys(response.data.errors ?? {}).length) {
        setError(new ApiError(422, 'Some rows still need details.', Object.fromEntries(
          Object.entries(response.data.errors).map(([key, message]) => [key, [message]]),
        )))
      }
    } catch (caught) {
      setError(caught)
      reportFormError(caught, 'Assets could not be saved.')
      void saveDraft()
    } finally {
      setPending(false)
    }
  }

  function applySheet(next: Sheet) {
    setSheet(next)
    setRows(next.rows.map(toDraft))
    setDraftSavedAt(next.draft_saved_at)
    dirty.current = false
  }

  async function reloadSpares() {
    if (!poId) return
    const response = await api<{ data: SpareGroup[] }>(`/api/v1/po-assets/${poId}/spares`)
    setSpareGroups(response.data)
  }

  async function markUsage(assetId: number, usageStatus: 'installed' | 'spare') {
    if (!poId) return
    setMarking(assetId)
    setError(null)
    try {
      await ensureCsrf()
      const response = await api<{ data: { sheet: Sheet } }>(`/api/v1/po-assets/${poId}/usage`, {
        method: 'PUT',
        body: JSON.stringify({ rows: [{ asset_id: assetId, usage_status: usageStatus }] }),
      })
      applySheet(response.data.sheet)
      await reloadSpares()
      toast.success(usageStatus === 'installed' ? 'Serial marked installed.' : 'Serial marked spare.')
    } catch (caught) {
      reportFormError(caught, 'The serial could not be marked.')
    } finally {
      setMarking(null)
    }
  }

  async function bindSpare(itemId: number) {
    const assetId = spareChoice[itemId]
    if (!poId || !assetId) return
    setBinding(true)
    setError(null)
    try {
      await ensureCsrf()
      const response = await api<{ data: { sheet: Sheet } }>(`/api/v1/po-assets/${poId}/spares`, {
        method: 'POST',
        body: JSON.stringify({
          customer_po_item_id: itemId,
          asset_ids: [Number(assetId)],
          location_id: locationId ? Number(locationId) : null,
        }),
      })
      applySheet(response.data.sheet)
      setSpareChoice((current) => ({ ...current, [itemId]: '' }))
      await reloadSpares()
      toast.success('Spare serial bound to this PO.')
    } catch (caught) {
      reportFormError(caught, 'The spare serial could not be bound.')
    } finally {
      setBinding(false)
    }
  }

  async function unbindSpare(assetId: number) {
    if (!poId) return
    setMarking(assetId)
    setError(null)
    try {
      await ensureCsrf()
      const response = await api<{ data: { sheet: Sheet } }>(`/api/v1/po-assets/${poId}/spares/${assetId}`, { method: 'DELETE' })
      applySheet(response.data.sheet)
      await reloadSpares()
      toast.success('Spare serial returned to NST stock.')
    } catch (caught) {
      reportFormError(caught, 'The spare serial could not be unbound.')
    } finally {
      setMarking(null)
    }
  }

  const savedCount = rows.filter((row) => row.saved).length
  const sources = useMemo(() => {
    const map = new Map<string, EntryRow>()
    sheet?.rows.forEach((row) => map.set(rowKey(row), row))
    return map
  }, [sheet])
  const unitsByItem = useMemo(() => {
    const counts = new Map<string, number>()
    rows.forEach((row) => {
      if (sources.get(rowKey(row))?.bound_spare) return
      const key = groupKey(row)
      counts.set(key, (counts.get(key) ?? 0) + 1)
    })
    return counts
  }, [rows, sources])
  const spareUsedByItem = useMemo(() => {
    const counts = new Map<string, number>()
    rows.forEach((row) => {
      if (!sources.get(rowKey(row))?.bound_spare) return
      const key = groupKey(row)
      counts.set(key, (counts.get(key) ?? 0) + 1)
    })
    return counts
  }, [rows, sources])
  const poQtyByItem = useMemo(() => {
    const counts = new Map<string, number>()
    sheet?.reconciliation?.lines.forEach((line) => {
      counts.set(groupKey(line), line.po_qty)
    })
    return counts
  }, [sheet])
  const remainingByItem = useMemo(() => {
    const counts = new Map<string, number>()
    sheet?.reconciliation?.lines.forEach((line) => {
      if (line.customer_po_item_id) counts.set(groupKey(line), line.open_missing_qty)
    })
    return counts
  }, [sheet])
  const spareFillGroups = spareGroups.filter((group) => (group.remaining_qty ?? remainingByItem.get(`item:${group.customer_po_item_id}`) ?? 0) > 0 && group.spare_count > 0)
  const lastPage = Math.max(1, Math.ceil(rows.length / PAGE_SIZE))
  const currentPage = Math.min(page, lastPage)
  const pageStart = (currentPage - 1) * PAGE_SIZE
  const pageRows = rows.slice(pageStart, pageStart + PAGE_SIZE)
  const nstItems = useMemo(() => {
    const items: NstDetail[] = []
    const seen = new Set<string>()
    sheet?.rows.forEach((row) => {
      if (!isNstUnit(row)) return
      const key = row.asset_id ? `asset-${row.asset_id}` : rowKey(row)
      if (seen.has(key)) return
      seen.add(key)
      const locationName = locations.options.find((item) => item.id === row.location_id)?.name ?? null
      items.push({
        id: key,
        asset_code: row.asset_code,
        serial_number: row.serial_number,
        mac_address: row.mac_address,
        warranty_start: row.warranty_start,
        warranty_end: row.warranty_end,
        location: locationName,
        project: sheet.project?.name ?? null,
        product: row.product,
        customer: sheet.end_customer?.name ?? null,
        usage: [usageLabel(row.usage_status, row.bound_away, row.bound_po_number), poTrackLabel(row)].filter(Boolean).join(' · '),
      })
    })
    spareGroups.forEach((group) => {
      group.spares.forEach((spare) => {
        const key = `asset-${spare.id}`
        if (seen.has(key)) return
        seen.add(key)
        items.push({
          id: key,
          asset_code: spare.asset_code,
          serial_number: spare.serial_number,
          mac_address: spare.mac_address ?? null,
          warranty_start: spare.warranty_start ?? null,
          warranty_end: spare.warranty_end ?? null,
          location: spare.location,
          project: spare.project ?? null,
          product: spare.product ?? null,
          customer: spare.customer ?? null,
          usage: 'Spare',
        })
      })
    })
    return items
  }, [locations.options, sheet, spareGroups])

  useEffect(() => {
    if (page > lastPage) setPage(lastPage)
  }, [page, lastPage])

  return (
    <div className="w-full">
      <header className="mb-3">
        <h1 className="text-2xl font-semibold tracking-tight text-ink sm:text-3xl">Incoming Assets</h1>
        <p className="mt-2 max-w-3xl text-sm leading-6 text-muted">
          Select a project and PO number. After received quantity is recorded, data entry lists only those received units. Remaining PO quantity can be filled from NST spare of the same part code. The submitted PO quantity stays unchanged. Enter every serial first. After save, inspect each serial and click Spare only for a unit that stays with NST. MAC address and warranty dates are optional. Work is saved as a draft if you stop or leave.
        </p>
      </header>

      <FormCard>
        <FormGrid>
          <Field label="Project" htmlFor="project_id" required>
            <ComboBox id="project_id" required value={projectId} options={projects.options} loading={projects.loading} placeholder="Select a project" onChange={(value) => void changeProject(value)} />
          </Field>
          <Field label="PO number" htmlFor="po_id" required>
            <ComboBox id="po_id" required value={poId} options={poOptions} loading={ordersLoading} disabled={!projectId} placeholder={projectId ? 'Select a PO number' : 'Select a project first'} onChange={(value) => void changePo(value)} />
          </Field>
          <Field label="Location" htmlFor="location_id" hint="Fills empty rows. Each row can still use a different location.">
            <LookupCombo id="location_id" catalog="locations" value={locationId} options={locations.options} loading={locations.loading} disabled={!poId} placeholder="Select a location" onChange={applyLocation} onCreated={(created) => locations.remember({ id: created.id, name: created.name })} />
          </Field>
        </FormGrid>
      </FormCard>

      {sheet?.reconciliation && (
        <div className="mt-3">
          <PoReconciliationPanel
            poId={poId}
            reconciliation={sheet.reconciliation}
            products={products.options.map((product) => ({ id: product.id, name: partCodeLabel(product) }))}
            onChange={(next) => setSheet((current) => current ? { ...current, reconciliation: next } : current)}
            onReloadSheet={() => {
              void api<{ data: Sheet }>(`/api/v1/po-assets/${poId}`).then((response) => {
                setSheet(response.data)
                setRows(response.data.rows.map(toDraft))
                setDraftSavedAt(response.data.draft_saved_at)
                dirty.current = false
              })
              void reloadSpares()
            }}
          />
        </div>
      )}

      {sheet && (
        <div className="mt-3 space-y-3">
          <div className="flex flex-col gap-1 text-sm text-muted sm:flex-row sm:items-center sm:justify-between">
            <p>
              {sheet.purchase_order_number || sheet.po_number}
              {sheet.end_customer ? ` · ${sheet.end_customer.name}` : ''}
              {` · ${savedCount} of ${rows.length} saved`}
            </p>
            <p>{savingDraft ? 'Saving draft…' : draftSavedAt ? `Draft saved ${formatDateTime(draftSavedAt)}` : 'Draft saves automatically.'}</p>
          </div>
          <div className="flex flex-col gap-2 sm:flex-row sm:flex-wrap">
            <Button type="button" variant="secondary" disabled={downloading} onClick={() => void downloadExcel()}>
              {downloading ? 'Downloading…' : 'Download Excel'}
            </Button>
            <Button type="button" variant="secondary" disabled={uploading} onClick={() => fileRef.current?.click()}>
              {uploading ? 'Uploading…' : 'Upload Excel'}
            </Button>
            <input
              ref={fileRef}
              type="file"
              accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
              className="hidden"
              onChange={(event) => void uploadExcel(event.target.files?.[0] ?? null)}
            />
          </div>
          {uploadResult && (
            <div className="space-y-2">
              <Note>
                Uploaded entries are on the pages below. Use Next to see later products. Filled {uploadResult.filled} unit{uploadResult.filled === 1 ? '' : 's'} from the Excel sheet.
                {uploadResult.skipped_saved > 0 ? ` ${uploadResult.skipped_saved} saved unit${uploadResult.skipped_saved === 1 ? '' : 's'} left unchanged.` : ''}
                {uploadResult.errors.length > 0 ? ` ${uploadResult.errors.length} row${uploadResult.errors.length === 1 ? '' : 's'} could not be filled.` : ''}
              </Note>
              {uploadResult.errors.length > 0 && (
                <div className="overflow-hidden rounded-xl border border-line bg-card">
                  <ul className="divide-y divide-line text-sm">
                    {uploadResult.errors.slice(0, 50).map((item) => (
                      <li key={`${item.row}-${item.message}`} className="px-3 py-2 text-danger">Row {item.row}: {item.message}</li>
                    ))}
                  </ul>
                </div>
              )}
            </div>
          )}
          <FormAlert error={error} />
          {sheet.reconciliation?.uses_receipts && rows.filter((row) => !sources.get(rowKey(row))?.bound_spare).length === 0 && (
            <Note>Record the received quantity for a part code to list its units for data entry. Remaining PO quantity can be filled from NST spare. Unreceived quantity stays missing until it is received, filled from spare, or closed.</Note>
          )}
          {spareFillGroups.length > 0 && (
            <div className="space-y-3 rounded-xl border border-line bg-card p-4">
              <div>
                <p className="text-sm font-medium text-ink">Fill remaining PO quantity from NST spare</p>
                <p className="mt-1 text-sm text-muted">Use spare serials only for the quantity still missing on this PO. Each spare shows the location where it is available, so you can track it or deliver it to the customer. Received units stay on the data-entry rows below.</p>
              </div>
              {spareFillGroups.map((group) => {
                const line = sheet.reconciliation?.lines.find((item) => item.customer_po_item_id === group.customer_po_item_id)
                const remaining = group.remaining_qty ?? remainingByItem.get(`item:${group.customer_po_item_id}`) ?? 0
                const selectedId = spareChoice[group.customer_po_item_id] ?? ''
                return (
                  <div key={group.customer_po_item_id} className="space-y-3 rounded-lg border border-line p-3">
                    <p className="text-sm text-ink">{line?.model || line?.item_name || 'Part code'} · {remaining} still needed · {group.spare_count} NST spare available</p>
                    <div className="overflow-x-auto rounded-lg border border-line">
                      <table className="min-w-[680px] w-full text-left text-sm">
                        <thead className="bg-paper text-xs uppercase tracking-wide text-muted">
                          <tr>
                            <th className="px-2 py-2 font-medium">Serial</th>
                            <th className="px-2 py-2 font-medium">Location</th>
                            <th className="px-2 py-2 font-medium">Project</th>
                            <th className="px-2 py-2 font-medium">Ordered on</th>
                          </tr>
                        </thead>
                        <tbody>
                          {group.spares.map((spare) => {
                            const selected = selectedId === String(spare.id)
                            return (
                              <tr
                                key={spare.id}
                                className={`cursor-pointer border-t border-line ${selected ? nstRowClass : ''}`}
                                onClick={() => setSpareChoice((current) => ({ ...current, [group.customer_po_item_id]: String(spare.id) }))}
                              >
                                <td className="px-2 py-2 text-ink">{spare.serial_number || spare.asset_code}</td>
                                <td className="px-2 py-2 text-ink">{spare.location || '—'}</td>
                                <td className="px-2 py-2 text-ink">{spare.project || '—'}</td>
                                <td className="px-2 py-2 text-ink">{spare.ordered_po || '—'}</td>
                              </tr>
                            )
                          })}
                        </tbody>
                      </table>
                    </div>
                    <div className="flex flex-col gap-2 sm:flex-row sm:items-end">
                      <div className="min-w-64 flex-1">
                        <ComboBox
                          id={`spare-${group.customer_po_item_id}`}
                          value={selectedId}
                          options={group.spares.map((spare) => ({
                            id: spare.id,
                            name: `${spare.serial_number || spare.asset_code}${spare.location ? ` · ${spare.location}` : ''}${spare.ordered_po ? ` · ${spare.ordered_po}` : ''}`,
                          }))}
                          placeholder="Select a spare serial"
                          onChange={(value) => setSpareChoice((current) => ({ ...current, [group.customer_po_item_id]: value }))}
                        />
                      </div>
                      <Button type="button" variant="secondary" disabled={binding || !selectedId} onClick={() => void bindSpare(group.customer_po_item_id)}>
                        Bind spare
                      </Button>
                    </div>
                  </div>
                )
              })}
            </div>
          )}
          {rows.length > 0 && (
            <div className="flex flex-wrap items-center justify-between gap-2">
              <p className="text-sm text-muted">
                Showing {pageStart + 1}–{Math.min(pageStart + PAGE_SIZE, rows.length)} of {rows.length}
              </p>
              <div className="flex items-center gap-2">
                <Button type="button" variant="secondary" size="sm" disabled={currentPage <= 1} onClick={() => setPage(currentPage - 1)}>Previous</Button>
                <p className="text-sm text-muted">Page {currentPage} of {lastPage}</p>
                <Button type="button" variant="secondary" size="sm" disabled={currentPage >= lastPage} onClick={() => setPage(currentPage + 1)}>Next</Button>
              </div>
            </div>
          )}
          <Note>Save every received serial first. Additional quantity stays additional until you inspect each saved serial. Click Spare only for a serial that stays with NST. The NST Property tag appears after that Spare mark. Spare serials can be bound to a later PO for the same part code. Each available spare shows its current location.</Note>
          <div className="overflow-x-auto rounded-xl border border-line bg-card">
            <table className="min-w-[980px] w-full text-left text-sm">
              <thead className="bg-paper text-xs uppercase tracking-wide text-muted">
                <tr>
                  <th className="px-2 py-2 font-medium">Unit</th>
                  <th className="px-2 py-2 font-medium">Product</th>
                  <th className="px-2 py-2 font-medium">Location</th>
                  <th className="px-2 py-2 font-medium">Serial number</th>
                  <th className="px-2 py-2 font-medium">MAC address</th>
                  <th className="px-2 py-2 font-medium">Warranty start</th>
                  <th className="px-2 py-2 font-medium">Warranty end</th>
                  <th className="px-2 py-2 font-medium">Usage</th>
                </tr>
              </thead>
              <tbody>
                {pageRows.map((row, index) => {
                  const source = sources.get(rowKey(row))
                  const key = rowKey(row)
                  const active = row.active_passive === 'active'
                  const previous = index > 0 ? pageRows[index - 1] : null
                  const showProduct = !previous || groupKey(previous) !== groupKey(row)
                  const itemKey = groupKey(row)
                  return (
                    <Fragment key={key}>
                    {showProduct && (
                      <tr className="border-t border-line bg-paper">
                        <td className="px-2 py-2 text-sm font-medium text-ink" colSpan={8}>
                          <div>{source?.product ?? 'Product'} · PO qty {poQtyByItem.get(itemKey) ?? unitsByItem.get(itemKey) ?? 0}
                          {sheet?.reconciliation?.uses_receipts
                            ? ` · ${unitsByItem.get(itemKey) ?? 0} received units for data entry`
                            : ''}
                          {(spareUsedByItem.get(itemKey) ?? 0) > 0
                            ? ` · ${spareUsedByItem.get(itemKey)} spare used`
                            : ''}
                          {(remainingByItem.get(itemKey) ?? 0) > 0
                            ? ` · ${remainingByItem.get(itemKey)} still needed`
                            : ''}
                          {(unitsByItem.get(itemKey) ?? 0) > (poQtyByItem.get(itemKey) ?? 0)
                            ? ` · ${(unitsByItem.get(itemKey) ?? 0) - (poQtyByItem.get(itemKey) ?? 0)} additional units`
                            : ''}
                          </div>
                        </td>
                      </tr>
                    )}
                    <tr className={`border-t border-line align-top ${isNstUnit(source) ? nstRowClass : ''}`}>
                      <td className="px-2 py-2 text-muted">
                        {source?.bound_spare ? 'Spare' : row.unit_index}
                        {isNstUnit(source) ? (
                          <button type="button" className="mt-1 block" onClick={() => setNstOpen(true)}>
                            <OwnershipPill ownership="nst" />
                          </button>
                        ) : null}
                        {row.saved && source?.asset_code ? (
                          <Link className="mt-1 block text-ink underline" to={`/assets/${source.asset_id}?view=1`}>{source.asset_code}</Link>
                        ) : null}
                      </td>
                      <td className="px-2 py-2">{source?.product ?? '—'}</td>
                      <td className="min-w-44 px-2 py-2">
                        <LookupCombo
                          id={`location-${key}`}
                          catalog="locations"
                          value={row.location_id}
                          options={locations.options}
                          disabled={row.saved}
                          placeholder="Location"
                          onChange={(value) => updateRow(key, { location_id: value })}
                          onCreated={(created) => locations.remember({ id: created.id, name: created.name })}
                        />
                        {fieldError(error, `rows.${key}.location_id`) && <p className="mt-1 text-xs text-danger">{fieldError(error, `rows.${key}.location_id`)}</p>}
                      </td>
                      <td className="min-w-36 px-2 py-2">
                        <Input id={`serial-${key}`} value={row.serial_number} disabled={row.saved} required={active} placeholder="Serial" onChange={(event) => updateRow(key, { serial_number: event.target.value })} />
                        {fieldError(error, `rows.${key}.serial_number`) && <p className="mt-1 text-xs text-danger">{fieldError(error, `rows.${key}.serial_number`)}</p>}
                      </td>
                      <td className="min-w-40 px-2 py-2">
                        <Input id={`mac-${key}`} value={row.mac_address} disabled={row.saved} placeholder="AA:BB:CC:DD:EE:FF" onChange={(event) => updateRow(key, { mac_address: event.target.value })} />
                        {fieldError(error, `rows.${key}.mac_address`) && <p className="mt-1 text-xs text-danger">{fieldError(error, `rows.${key}.mac_address`)}</p>}
                      </td>
                      <td className="min-w-40 px-2 py-2">
                        <DatePicker id={`warranty-start-${key}`} value={row.warranty_start} disabled={row.saved} onChange={(value) => updateRow(key, { warranty_start: value })} />
                        {fieldError(error, `rows.${key}.warranty_start`) && <p className="mt-1 text-xs text-danger">{fieldError(error, `rows.${key}.warranty_start`)}</p>}
                      </td>
                      <td className="min-w-40 px-2 py-2">
                        <DatePicker id={`warranty-end-${key}`} value={row.warranty_end} disabled={row.saved} onChange={(value) => updateRow(key, { warranty_end: value })} />
                        {fieldError(error, `rows.${key}.warranty_end`) && <p className="mt-1 text-xs text-danger">{fieldError(error, `rows.${key}.warranty_end`)}</p>}
                      </td>
                      <td className="min-w-40 px-2 py-2">
                        {row.saved && source?.asset_id && !source.bound_away ? (
                          <div className="flex flex-col gap-1">
                            <span className="text-xs text-muted">{usageLabel(source.usage_status)}</span>
                            {poTrackLabel(source) && (source.bound_spare || source.bound_away) ? (
                              <span className="text-xs text-ink">{poTrackLabel(source)}</span>
                            ) : null}
                            <div className="flex flex-wrap gap-1">
                              {source.usage_status === 'spare' ? (
                                <Button type="button" size="sm" variant="secondary" disabled={marking === source.asset_id} onClick={() => void markUsage(source.asset_id!, 'installed')}>Installed</Button>
                              ) : (
                                <Button type="button" size="sm" variant="secondary" disabled={marking === source.asset_id} onClick={() => void markUsage(source.asset_id!, 'spare')}>Spare</Button>
                              )}
                              {source.bound_spare && (
                                <Button type="button" size="sm" variant="secondary" disabled={marking === source.asset_id} onClick={() => void unbindSpare(source.asset_id!)}>Unbind</Button>
                              )}
                            </div>
                          </div>
                        ) : (
                          <div className="flex flex-col gap-1">
                            <span className="text-xs text-muted">{usageLabel(source?.usage_status, source?.bound_away, source?.bound_po_number)}</span>
                            {poTrackLabel(source) && source?.bound_away ? (
                              <span className="text-xs text-ink">{poTrackLabel(source)}</span>
                            ) : null}
                          </div>
                        )}
                      </td>
                    </tr>
                    </Fragment>
                  )
                })}
              </tbody>
            </table>
          </div>
          {rows.length > PAGE_SIZE && (
            <div className="flex items-center justify-between gap-2">
              <Button type="button" variant="secondary" size="sm" disabled={currentPage <= 1} onClick={() => setPage(currentPage - 1)}>Previous</Button>
              <p className="text-sm text-muted">Page {currentPage} of {lastPage}</p>
              <Button type="button" variant="secondary" size="sm" disabled={currentPage >= lastPage} onClick={() => setPage(currentPage + 1)}>Next</Button>
            </div>
          )}
          <div className="flex flex-wrap justify-end gap-2">
            <Button type="button" variant="secondary" disabled={pending || savingDraft || rows.every((row) => row.saved)} onClick={() => void saveDraft(true)}>
              {savingDraft ? 'Saving draft…' : 'Save draft'}
            </Button>
            <Button type="button" disabled={pending || rows.every((row) => row.saved)} onClick={() => void saveAssets()}>
              {pending ? 'Saving…' : 'Save assets'}
            </Button>
          </div>
        </div>
      )}
      {nstOpen && (
        <div className="fixed inset-0 z-50 flex items-end justify-center bg-ink/40 p-3 sm:items-center" onMouseDown={(event) => { if (event.target === event.currentTarget) setNstOpen(false) }}>
          <div role="dialog" aria-modal="true" aria-labelledby="nst-property-title" className="max-h-[90vh] w-full max-w-4xl overflow-auto rounded-2xl border border-line bg-card p-4 shadow-lg sm:p-5">
            <div className="flex items-start justify-between gap-3">
              <div>
                <h2 id="nst-property-title" className="text-lg font-semibold text-ink">NST Property</h2>
                <p className="mt-1 text-sm text-muted">All NST property items for this PO, with serial, MAC, warranty, location, and usage.</p>
              </div>
              <Button type="button" variant="secondary" onClick={() => setNstOpen(false)}>Close</Button>
            </div>
            {nstItems.length === 0 ? (
              <p className="mt-4 text-sm text-muted">No NST property items are available for this PO.</p>
            ) : (
              <div className="mt-4 overflow-x-auto">
                <table className="min-w-[760px] w-full text-left text-sm">
                  <thead className="bg-paper text-xs uppercase tracking-wide text-muted">
                    <tr>
                      <th className="px-2 py-2 font-medium">Asset ID</th>
                      <th className="px-2 py-2 font-medium">Product</th>
                      <th className="px-2 py-2 font-medium">Serial</th>
                      <th className="px-2 py-2 font-medium">MAC</th>
                      <th className="px-2 py-2 font-medium">Warranty</th>
                      <th className="px-2 py-2 font-medium">Location</th>
                      <th className="px-2 py-2 font-medium">Project</th>
                      <th className="px-2 py-2 font-medium">Customer</th>
                      <th className="px-2 py-2 font-medium">Usage</th>
                    </tr>
                  </thead>
                  <tbody>
                    {nstItems.map((item) => (
                      <tr key={String(item.id)} className="border-t border-line">
                        <td className="px-2 py-2">{item.asset_code || '—'}</td>
                        <td className="px-2 py-2">{item.product || '—'}</td>
                        <td className="px-2 py-2">{item.serial_number || '—'}</td>
                        <td className="px-2 py-2">{item.mac_address || '—'}</td>
                        <td className="px-2 py-2">{item.warranty_start || item.warranty_end ? `${formatDate(item.warranty_start)} – ${formatDate(item.warranty_end)}` : '—'}</td>
                        <td className="px-2 py-2">{item.location || '—'}</td>
                        <td className="px-2 py-2">{item.project || '—'}</td>
                        <td className="px-2 py-2">{item.customer || '—'}</td>
                        <td className="px-2 py-2">{item.usage}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </div>
        </div>
      )}
    </div>
  )
}

function useDropdown<T extends { id: number }>(path: string | null): { options: T[]; loading: boolean; remember: (option: T) => void } {
  const [options, setOptions] = useState<T[]>([])
  const [loading, setLoading] = useState(false)

  function remember(option: T) {
    setOptions((current) => current.some((item) => item.id === option.id) ? current : [...current, option])
  }

  useEffect(() => {
    if (!path) {
      setOptions([])
      return
    }
    let active = true
    setLoading(true)
    api<{ data: T[] }>(path)
      .then((response) => {
        if (active) setOptions(response.data)
      })
      .catch(() => {
        if (active) toast.error('A dropdown list could not be loaded.')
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
