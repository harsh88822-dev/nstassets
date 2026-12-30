import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import { Navigate, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { toast } from 'sonner'
import QRCode from 'qrcode'
import { PageActionBar } from '@/components/action-bar'
import { DatePicker } from '@/components/date-picker'
import { LookupCombo, QuickAddDialog, contractName } from '@/components/quick-add'
import { Button, ButtonLink, ComboBox, DetailList, Field, FormActions, FormAlert, FormCard, FormGrid, FormPage, FormSection, Input, Note, Textarea } from '@/components/ui'
import { ApiError, api, ensureCsrf, fieldError, reportFormError, validationError } from '@/lib/api'
import { useAuth } from '@/lib/auth'
import { formatDate, formatDateTime } from '@/lib/utils'

type Option = { id: number; name: string }

type AssetDetail = {
  id: number
  asset_code: string
  qr_reference: string
  product_number: string | null
  product_name: string | null
  product_type_id: number
  active_passive: string | null
  project_id: number | null
  location_id: number | null
  customer_id: number | null
  contract_id: number | null
  assigned_to: number | null
  asset_status_id: number
  serial_number: string | null
  warranty_start: string | null
  warranty_end: string | null
  purchase_date: string | null
  installation_date: string | null
  warranty_status: string
  description: string | null
  remarks: string | null
  ip_address: string | null
  mac_address: string | null
  hostname: string | null
  category: Option | null
  subcategory: Option | null
  manufacturer: Option | null
  model: Option | null
  project: Option | null
  location: Option | null
  customer: Option | null
  contract: Option | null
  assignee: Option | null
  status: Option | null
  creator: Option | null
  updater: Option | null
  created_at: string | null
  updated_at: string | null
  rma_replaced?: boolean
  rma_count?: number
  original_serial_number?: string | null
  rma_date?: string | null
}

type ProductOption = Option & {
  product_number: string
  category_id: number
  subcategory_id: number
  manufacturer_id: number
  model_id: number
  manufacturer?: Option | null
  model?: Option | null
}

type ProjectOption = Option & { code: string | null; description: string | null }

const activePassiveOptions = [
  { id: 'active', name: 'Active' },
  { id: 'passive', name: 'Passive' },
]

function activePassiveLabel(value: string | null | undefined): string {
  if (value === 'active') return 'Active'
  if (value === 'passive') return 'Passive'
  return '—'
}

function productChoiceName(product: {
  name: string
  product_number?: string | null
  manufacturer?: Option | null
  model?: Option | null
}): string {
  const model = product.model?.name && product.model.name !== product.name ? product.model.name : null
  const parts = [product.manufacturer?.name, product.name, model, product.product_number].filter(Boolean)
  return [...new Set(parts)].join(' · ')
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

function withCurrent(options: Option[], selected: string, name?: string | null): Option[] {
  if (!selected || options.some((option) => String(option.id) === selected)) return options
  if (!name) return options
  return [{ id: Number(selected), name }, ...options]
}

export function AssetFormPage() {
  const { id } = useParams()
  const navigate = useNavigate()
  const [params] = useSearchParams()
  const { can } = useAuth()
  const editing = Boolean(id)
  const viewing = editing && params.get('view') === '1'
  const editable = editing ? can('assets.edit') : can('assets.create')
  const [record, setRecord] = useState<AssetDetail | null>(null)
  const [savedProduct, setSavedProduct] = useState<ProductOption | null>(null)
  const [categoryId, setCategoryId] = useState('')
  const [subcategoryId, setSubcategoryId] = useState('')
  const [productTypeId, setProductTypeId] = useState('')
  const [activePassive, setActivePassive] = useState('')
  const [projectId, setProjectId] = useState('')
  const [statusId, setStatusId] = useState('')
  const [locationId, setLocationId] = useState('')
  const [customerId, setCustomerId] = useState('')
  const [contractNumber, setContractNumber] = useState('')
  const [assigneeId, setAssigneeId] = useState('')
  const [serial, setSerial] = useState('')
  const [ipAddress, setIpAddress] = useState('')
  const [hostname, setHostname] = useState('')
  const [macAddress, setMacAddress] = useState('')
  const [warrantyStart, setWarrantyStart] = useState('')
  const [warrantyEnd, setWarrantyEnd] = useState('')
  const [purchaseDate, setPurchaseDate] = useState('')
  const [installationDate, setInstallationDate] = useState('')
  const [description, setDescription] = useState('')
  const [remarks, setRemarks] = useState('')
  const [error, setError] = useState<unknown>(null)
  const [pending, setPending] = useState(false)
  const [confirmingDelete, setConfirmingDelete] = useState(false)
  const [addingContract, setAddingContract] = useState(false)

  const categories = useDropdown<Option>('/api/v1/categories?dropdown=1')
  const subcategories = useDropdown<Option>(categoryId ? `/api/v1/subcategories?dropdown=1&category_id=${categoryId}` : null)
  const products = useDropdown<ProductOption>(subcategoryId ? `/api/v1/product-types?dropdown=1&subcategory_id=${subcategoryId}` : null)
  const projects = useDropdown<ProjectOption>('/api/v1/projects?dropdown=1')
  const locations = useDropdown<Option>('/api/v1/locations?dropdown=1')
  const customers = useDropdown<Option>('/api/v1/end-customers?dropdown=1')
  const statuses = useDropdown<Option>('/api/v1/asset-statuses?dropdown=1')
  const assignees = useDropdown<Option>('/api/v1/assets/assignees')

  useEffect(() => {
    if (!id) return
    api<{ data: AssetDetail }>(`/api/v1/assets/${id}`)
      .then((response) => applyRecord(response.data))
      .catch(() => toast.error('This asset could not be loaded.'))
  }, [id])

  useEffect(() => {
    if (!productTypeId || products.options.some((item) => String(item.id) === productTypeId)) return
    let active = true
    api<{ data: ProductOption }>(`/api/v1/product-types/${productTypeId}`)
      .then((response) => {
        if (active) setSavedProduct(response.data)
      })
      .catch(() => {
        if (active) setSavedProduct(null)
      })
    return () => {
      active = false
    }
  }, [productTypeId, products.options])

  useEffect(() => {
    if (editing || statusId || statuses.options.length === 0) return
    const stock = statuses.options.find((status) => status.name === 'In Stock')
    if (stock) setStatusId(String(stock.id))
  }, [editing, statusId, statuses.options])

  function applyRecord(asset: AssetDetail) {
    setRecord(asset)
    setProjectId(asset.project_id ? String(asset.project_id) : '')
    setCategoryId(asset.category?.id ? String(asset.category.id) : '')
    setSubcategoryId(asset.subcategory?.id ? String(asset.subcategory.id) : '')
    setProductTypeId(String(asset.product_type_id))
    setActivePassive(asset.active_passive ?? '')
    setSerial(asset.serial_number ?? '')
    setIpAddress(asset.ip_address ?? '')
    setHostname(asset.hostname ?? '')
    setMacAddress(asset.mac_address ?? '')
    setLocationId(asset.location_id ? String(asset.location_id) : '')
    setCustomerId(asset.customer_id ? String(asset.customer_id) : '')
    setContractNumber(asset.contract?.name ?? '')
    setAssigneeId(asset.assignee?.id ? String(asset.assignee.id) : '')
    setWarrantyStart(asset.warranty_start ?? '')
    setWarrantyEnd(asset.warranty_end ?? '')
    setPurchaseDate(asset.purchase_date ?? '')
    setInstallationDate(asset.installation_date ?? '')
    setStatusId(String(asset.asset_status_id))
    setDescription(asset.description ?? '')
    setRemarks(asset.remarks ?? '')
  }

  function chooseCategory(value: string) {
    setCategoryId(value)
    setSubcategoryId('')
    setProductTypeId('')
  }

  function chooseSubcategory(value: string) {
    setSubcategoryId(value)
    setProductTypeId('')
  }

  function chooseProduct(value: string) {
    setProductTypeId(value)
    const product = [...products.options, savedProduct].find((item) => item && String(item.id) === value)
    if (!product) return
    setCategoryId(String(product.category_id))
    setSubcategoryId(String(product.subcategory_id))
  }

  const productChoices = (savedProduct && !products.options.some((item) => item.id === savedProduct.id)
    ? [savedProduct, ...products.options]
    : products.options
  ).map((item) => ({
    ...item,
    name: productChoiceName(item),
  }))
  const selectedProduct = [...products.options, savedProduct].find((item) => item && String(item.id) === productTypeId) ?? null
  const productNumber = selectedProduct?.product_number ?? record?.product_number ?? ''
  const selectedProject = projects.options.find((item) => String(item.id) === projectId)

  async function onSubmit(event: FormEvent) {
    event.preventDefault()
    setPending(true)
    setError(null)

    const local: Record<string, string> = {}
    if (!projectId) local.project_id = 'Select a project.'
    if (!categoryId) local.category_id = 'Select a category.'
    if (!subcategoryId) local.subcategory_id = 'Select a subcategory.'
    if (!productTypeId) local.product_type_id = 'Select a product.'
    if (activePassive !== 'active' && activePassive !== 'passive') local.active_passive = 'Select Active or Passive.'
    const needsIdentity = activePassive === 'active'
    if (needsIdentity && !serial.trim()) local.serial_number = 'Enter the serial number for this unit.'
    if (!locationId) local.location_id = 'Select a location.'
    if (!statusId) local.asset_status_id = 'Select a status.'
    if (ipAddress.trim() && !/^(?:\d{1,3}\.){3}\d{1,3}$|^[0-9a-fA-F:]+$/.test(ipAddress.trim())) {
      local.ip_address = 'Enter a valid IPv4 or IPv6 address.'
    }
    if (needsIdentity && !macAddress.trim()) {
      local.mac_address = 'Enter the MAC address.'
    } else if (macAddress.trim() && !/^([0-9A-Fa-f]{2}[:-]){5}[0-9A-Fa-f]{2}$|^([0-9A-Fa-f]{4}\.){2}[0-9A-Fa-f]{4}$|^[0-9A-Fa-f]{12}$/.test(macAddress.trim())) {
      local.mac_address = 'Enter a MAC address like AA:BB:CC:DD:EE:FF.'
    }
    if (needsIdentity && !warrantyStart) local.warranty_start = 'Enter the warranty start date.'
    if (needsIdentity && !warrantyEnd) local.warranty_end = 'Enter the warranty end date.'
    if (warrantyStart && warrantyEnd && warrantyEnd < warrantyStart) {
      local.warranty_end = 'Warranty end cannot be before the start date.'
    }
    if (purchaseDate && installationDate && installationDate < purchaseDate) {
      local.installation_date = 'Installation cannot be before the purchase date.'
    }
    if (Object.keys(local).length) {
      const failed = validationError(local)
      setError(failed)
      reportFormError(failed)
      setPending(false)
      return
    }

    const payload = {
      product_type_id: Number(productTypeId),
      active_passive: activePassive,
      project_id: Number(projectId),
      asset_status_id: Number(statusId),
      location_id: Number(locationId),
      customer_id: customerId ? Number(customerId) : null,
      contract_number: contractNumber.trim() || null,
      assigned_to: assigneeId ? Number(assigneeId) : null,
      serial_number: serial.trim(),
      ip_address: ipAddress.trim() || null,
      hostname: hostname.trim() || null,
      mac_address: macAddress.trim() || null,
      warranty_start: warrantyStart || null,
      warranty_end: warrantyEnd || null,
      purchase_date: purchaseDate || null,
      installation_date: installationDate || null,
      description: description.trim() || null,
      remarks: remarks.trim() || null,
    }

    try {
      await ensureCsrf()
      if (editing) {
        const response = await api<{ data: AssetDetail }>(`/api/v1/assets/${id}`, { method: 'PUT', body: JSON.stringify(payload) })
        applyRecord(response.data)
        toast.success('Asset updated.')
        navigate(`/assets/${id}?view=1`)
      } else {
        const response = await api<{ data: AssetDetail[] }>('/api/v1/assets', { method: 'POST', body: JSON.stringify(payload) })
        toast.success('Asset added.')
        navigate(`/assets/${response.data[0].id}?view=1`)
      }
    } catch (caught) {
      setError(caught)
      reportFormError(caught, 'Asset could not be saved.')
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
      await api(`/api/v1/assets/${id}`, { method: 'DELETE' })
      toast.success('Asset removed. Its asset ID stays reserved.')
      navigate('/assets')
    } catch (caught) {
      toast.error(caught instanceof ApiError ? caught.message : 'Delete failed.')
    }
  }

  if (viewing) {
    return (
      <div className="mx-auto w-full max-w-6xl">
        <header className="mb-3">
          <h1 className="text-2xl font-semibold tracking-tight text-ink sm:text-3xl">{record?.asset_code ?? 'Asset'}</h1>
          <p className="mt-2 max-w-2xl text-sm leading-6 text-muted">Saved unit. Use Edit to change it. The asset ID stays the same.</p>
        </header>
        <PageActionBar
          backTo="/assets"
          editTo={`/assets/${id}`}
          canEdit={editable}
          canDelete={can('assets.delete')}
          confirmingDelete={confirmingDelete}
          onDelete={() => void remove()}
          onCancelDelete={() => setConfirmingDelete(false)}
        />
        {confirmingDelete && <div className="mb-4"><Note tone="danger">Removing this unit keeps its asset ID reserved. It will not be given to another unit.</Note></div>}
        {!record ? (
          <p className="text-sm text-muted">Loading this asset.</p>
        ) : (
          <div className="space-y-3">
            <FormCard>
              <FormSection title="Project and classification">
                <DetailList items={[
                  { label: 'Project', value: record.project?.name },
                  { label: 'Category', value: record.category?.name },
                  { label: 'Subcategory', value: record.subcategory?.name },
                  { label: 'Product', value: productChoiceName({ name: record.product_name ?? '', product_number: record.product_number, manufacturer: record.manufacturer, model: record.model }) },
                  { label: 'Active / Passive', value: activePassiveLabel(record.active_passive) },
                  { label: 'Serial number', value: record.serial_number },
                  { label: 'RMA', value: record.rma_replaced ? `Yes${record.rma_count ? ` · ${record.rma_count} change${record.rma_count === 1 ? '' : 's'}` : ''}` : 'No' },
                  { label: 'RMA date', value: formatDate(record.rma_date) },
                  { label: 'Original serial', value: record.original_serial_number },
                ]} />
              </FormSection>
            </FormCard>
            <FormCard>
              <FormSection title="Network information">
                <DetailList items={[
                  { label: 'IP address', value: record.ip_address },
                  { label: 'Hostname', value: record.hostname },
                  { label: 'MAC address', value: record.mac_address },
                ]} />
              </FormSection>
            </FormCard>
            <FormCard>
              <FormSection title="Location and assignment">
                <DetailList items={[
                  { label: 'Location', value: record.location?.name },
                  { label: 'End customer', value: record.customer?.name },
                  { label: 'Contract number', value: record.contract?.name },
                  { label: 'Assigned to', value: record.assignee?.name },
                ]} />
              </FormSection>
            </FormCard>
            <FormCard>
              <FormSection title="Warranty and purchase">
                <DetailList items={[
                  { label: 'Warranty start', value: formatDate(record.warranty_start) },
                  { label: 'Warranty end', value: formatDate(record.warranty_end) },
                  { label: 'Warranty', value: record.warranty_status === 'expired' ? 'Expired' : record.warranty_status === 'expiring' ? 'Expiring' : record.warranty_status === 'active' ? 'In warranty' : 'No warranty' },
                  { label: 'Purchase date', value: formatDate(record.purchase_date) },
                  { label: 'Installation date', value: formatDate(record.installation_date) },
                ]} />
              </FormSection>
            </FormCard>
            <FormCard>
              <FormSection title="Asset information">
                <DetailList items={[
                  { label: 'Asset ID', value: record.asset_code },
                  { label: 'Status', value: record.status?.name },
                  { label: 'Description', value: record.description },
                  { label: 'Remarks', value: record.remarks },
                  { label: 'Added by', value: record.creator?.name },
                  { label: 'Added at', value: formatDateTime(record.created_at) },
                  { label: 'Updated by', value: record.updater?.name },
                  { label: 'Updated at', value: formatDateTime(record.updated_at) },
                ]} />
              </FormSection>
            </FormCard>
            <FormCard>
              <FormSection title="QR code" description="The code opens this asset. The asset ID and product number stay on the label.">
                <QrLabel assetCode={record.asset_code} productNumber={record.product_number ?? ''} />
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
          <h1 className="text-2xl font-semibold tracking-tight text-ink sm:text-3xl">Edit asset</h1>
          <p className="mt-2 max-w-2xl text-sm leading-6 text-muted">Loading this asset.</p>
        </header>
        <p className="text-sm text-muted">Loading…</p>
      </div>
    )
  }

  return (
    <div className="mx-auto w-full max-w-6xl">
      <header className="mb-3">
        <h1 className="text-2xl font-semibold tracking-tight text-ink sm:text-3xl">{editing ? 'Edit asset' : 'Add asset'}</h1>
        <p className="mt-2 max-w-2xl text-sm leading-6 text-muted">
          Fill in the details below. The asset ID and product number are assigned for you.
        </p>
      </header>
      <PageActionBar
        backTo="/assets"
        viewTo={editing ? `/assets/${id}?view=1` : undefined}
        canView={editing}
        canDelete={editing && can('assets.delete')}
        confirmingDelete={confirmingDelete}
        onDelete={editing ? () => void remove() : undefined}
        onCancelDelete={() => setConfirmingDelete(false)}
      />
      <form className="space-y-3" onSubmit={(event) => void onSubmit(event)} noValidate>
          <FormAlert error={error} />
          <FormCard>
            <FormSection id="classification" title="Project and classification" description="Choose the project, then the category, subcategory, product, and Active or Passive. Active units need a serial number.">
              <FormGrid>
                <Field label="Project" htmlFor="project_id" required error={fieldError(error, 'project_id')} hint={selectedProject?.description || (selectedProject?.code ? `Code ${selectedProject.code}` : undefined)}>
                  <LookupCombo id="project_id" catalog="projects" required value={projectId} options={projects.options} loading={projects.loading} disabled={!editable} placeholder="Select a project" onChange={setProjectId} onCreated={(created) => projects.remember({ id: created.id, name: created.name, code: created.code ?? null, description: created.description ?? null })} />
                </Field>
                <Field label="Category" htmlFor="category_id" required error={fieldError(error, 'category_id')}>
                  <LookupCombo id="category_id" catalog="categories" required value={categoryId} options={withCurrent(categories.options, categoryId, record?.category?.name)} loading={categories.loading} disabled={!editable} placeholder="Select a category" onChange={chooseCategory} onCreated={(created) => categories.remember({ id: created.id, name: created.name })} />
                </Field>
                <Field label="Subcategory" htmlFor="subcategory_id" required error={fieldError(error, 'subcategory_id')}>
                  <LookupCombo id="subcategory_id" catalog="subcategories" required value={subcategoryId} options={withCurrent(subcategories.options, subcategoryId, record?.subcategory?.name)} loading={subcategories.loading} disabled={!editable || !categoryId} createDefaults={{ category_id: categoryId }} placeholder={categoryId ? 'Select a subcategory' : 'Select a category first'} onChange={chooseSubcategory} onCreated={(created) => subcategories.remember({ id: created.id, name: created.name })} />
                </Field>
                <Field label="Product" htmlFor="product_type_id" required error={fieldError(error, 'product_type_id')}>
                  <LookupCombo id="product_type_id" catalog="product-types" required value={productTypeId} options={productChoices} loading={products.loading} disabled={!editable || !subcategoryId} createDefaults={{ category_id: categoryId, subcategory_id: subcategoryId }} placeholder={subcategoryId ? 'Select a product' : 'Select a subcategory first'} onChange={chooseProduct} onCreated={(created) => {
                    const product = {
                      id: created.id,
                      name: created.name,
                      product_number: created.product_number ?? '',
                      category_id: created.category_id ?? Number(categoryId),
                      subcategory_id: created.subcategory_id ?? Number(subcategoryId),
                      manufacturer_id: created.manufacturer_id ?? 0,
                      model_id: created.model_id ?? 0,
                      manufacturer: created.manufacturer,
                      model: created.model,
                    }
                    products.remember(product)
                    setSavedProduct(product)
                  }} />
                </Field>
                <Field label="Active / Passive" htmlFor="active_passive" required error={fieldError(error, 'active_passive')}>
                  <ComboBox id="active_passive" required allowClear={false} value={activePassive} options={activePassiveOptions} disabled={!editable} placeholder="Select Active or Passive" onChange={setActivePassive} />
                </Field>
                <Field label="Serial number" htmlFor="serial_number" required={activePassive === 'active'} error={fieldError(error, 'serial_number')}>
                  <Input id="serial_number" required={activePassive === 'active'} value={serial} disabled={!editable} placeholder="Serial on this unit" onChange={(event) => setSerial(event.target.value)} />
                </Field>
              </FormGrid>
            </FormSection>
          </FormCard>

          <FormCard>
            <FormSection id="network" title="Network information" description={activePassive === 'active' ? 'Active units need a MAC address. The same IP cannot be used again for the same project, device, and location.' : 'Leave these blank for equipment that is not on the network. The same IP cannot be used again for the same project, device, and location.'}>
              <FormGrid>
                <Field label="IP address" htmlFor="ip_address" error={fieldError(error, 'ip_address')} hint="Unique for this project, product type, and location.">
                  <Input id="ip_address" value={ipAddress} disabled={!editable} placeholder="192.168.1.10 or 2001:db8::1" onChange={(event) => setIpAddress(event.target.value)} />
                </Field>
                <Field label="Hostname" htmlFor="hostname" error={fieldError(error, 'hostname')}>
                  <Input id="hostname" value={hostname} disabled={!editable} placeholder="core-switch-1" onChange={(event) => setHostname(event.target.value)} />
                </Field>
                <Field label="MAC address" htmlFor="mac_address" required={activePassive === 'active'} error={fieldError(error, 'mac_address')}>
                  <Input id="mac_address" required={activePassive === 'active'} value={macAddress} disabled={!editable} placeholder="AA:BB:CC:DD:EE:FF" onChange={(event) => setMacAddress(event.target.value)} />
                </Field>
              </FormGrid>
            </FormSection>
          </FormCard>

          <FormCard>
            <FormSection id="placement" title="Location and assignment" description="Location comes from the location list. End customer comes from the End Customers list. Add a missing contract here if it is not in the list yet.">
              <FormGrid>
                <Field label="Location" htmlFor="location_id" required error={fieldError(error, 'location_id')}>
                  <LookupCombo id="location_id" catalog="locations" required value={locationId} options={withCurrent(locations.options, locationId, record?.location?.name)} loading={locations.loading} disabled={!editable} placeholder="Select a location" onChange={setLocationId} onCreated={(created) => locations.remember({ id: created.id, name: created.name })} />
                </Field>
                <Field label="End customer" htmlFor="customer_id" error={fieldError(error, 'customer_id')}>
                  <LookupCombo id="customer_id" catalog="end-customers" value={customerId} options={withCurrent(customers.options, customerId, record?.customer?.name)} loading={customers.loading} disabled={!editable} placeholder="None" onChange={setCustomerId} onCreated={(created) => customers.remember({ id: created.id, name: created.name })} />
                </Field>
                <Field label="Contract number" htmlFor="contract_number" error={fieldError(error, 'contract_number')} hint="Optional. Add the contract here if it has not been entered yet.">
                  <div className="flex gap-2">
                    <Input id="contract_number" value={contractNumber} disabled={!editable} placeholder="e.g. CNT-2026-001" onChange={(event) => setContractNumber(event.target.value)} />
                    {editable && can('contracts.create') && (
                      <Button type="button" variant="secondary" onClick={() => setAddingContract(true)}>Add</Button>
                    )}
                  </div>
                </Field>
                <Field label="Assigned to" htmlFor="assigned_to" error={fieldError(error, 'assigned_to')}>
                  <ComboBox id="assigned_to" value={assigneeId} options={withCurrent(assignees.options, assigneeId, record?.assignee?.name)} loading={assignees.loading} disabled={!editable} placeholder="Unassigned" onChange={setAssigneeId} />
                </Field>
              </FormGrid>
            </FormSection>
          </FormCard>

          <FormCard>
            <FormSection id="warranty" title="Warranty and purchase" description={activePassive === 'active' ? 'Active units need warranty start and end. Warranty end cannot be before the start. Installation cannot be before the purchase date.' : 'Warranty end cannot be before the start. Installation cannot be before the purchase date.'}>
              <FormGrid>
                <Field label="Warranty start" htmlFor="warranty_start" required={activePassive === 'active'} error={fieldError(error, 'warranty_start')}>
                  <DatePicker id="warranty_start" required={activePassive === 'active'} value={warrantyStart} disabled={!editable} onChange={setWarrantyStart} />
                </Field>
                <Field label="Warranty end" htmlFor="warranty_end" required={activePassive === 'active'} error={fieldError(error, 'warranty_end')}>
                  <DatePicker id="warranty_end" required={activePassive === 'active'} value={warrantyEnd} disabled={!editable} onChange={setWarrantyEnd} />
                </Field>
                <Field label="Purchase date" htmlFor="purchase_date">
                  <DatePicker id="purchase_date" value={purchaseDate} disabled={!editable} onChange={setPurchaseDate} />
                </Field>
                <Field label="Installation date" htmlFor="installation_date" error={fieldError(error, 'installation_date')}>
                  <DatePicker id="installation_date" value={installationDate} disabled={!editable} onChange={setInstallationDate} />
                </Field>
              </FormGrid>
            </FormSection>
          </FormCard>

          <FormCard>
            <FormSection id="identity" title="Asset information" description="The asset ID is created when you save and cannot be changed.">
              <FormGrid>
                <Field label="Asset ID" htmlFor="asset_code">
                  <Input id="asset_code" value={record?.asset_code ?? ''} readOnly placeholder="Assigned when you save" />
                </Field>
                <Field label="Status" htmlFor="asset_status_id" required error={fieldError(error, 'asset_status_id')}>
                  <ComboBox id="asset_status_id" required value={statusId} options={withCurrent(statuses.options, statusId, record?.status?.name)} loading={statuses.loading} disabled={!editable} placeholder="Select a status" onChange={setStatusId} />
                </Field>
                <Field wide label="Description" htmlFor="description">
                  <Textarea id="description" rows={3} value={description} disabled={!editable} onChange={(event) => setDescription(event.target.value)} />
                </Field>
                <Field wide label="Remarks" htmlFor="remarks">
                  <Textarea id="remarks" rows={3} value={remarks} disabled={!editable} onChange={(event) => setRemarks(event.target.value)} />
                </Field>
              </FormGrid>
            </FormSection>
          </FormCard>

          {record && (
            <FormCard>
              <FormSection id="qr" title="QR code" description="Created after save. The code opens this asset. The asset ID and product number stay on the label.">
                <QrLabel assetCode={record.asset_code} productNumber={productNumber} />
              </FormSection>
            </FormCard>
          )}

          {confirmingDelete && <Note tone="danger">Removing this unit keeps its asset ID reserved. It will not be given to another unit.</Note>}
          <FormActions
            primary={editable ? <Button className="w-full sm:w-auto" type="submit" disabled={pending}>{pending ? 'Saving…' : 'Save asset'}</Button> : undefined}
            secondary={<Button className="w-full sm:w-auto" type="button" variant="secondary" onClick={() => navigate('/assets')}>Cancel</Button>}
          />
      </form>
      {addingContract && (
        <QuickAddDialog
          catalog="contracts"
          initialName={contractNumber}
          onClose={() => setAddingContract(false)}
          onCreated={(record) => {
            setAddingContract(false)
            setContractNumber(contractName(record))
          }}
        />
      )}
    </div>
  )
}

function QrLabel({ assetCode, productNumber }: { assetCode: string; productNumber: string }) {
  const [image, setImage] = useState('')
  const url = `${window.location.origin}/assets/code/${encodeURIComponent(assetCode)}`

  useEffect(() => {
    let active = true
    QRCode.toDataURL(url, { margin: 1, width: 240, color: { dark: '#1c1917', light: '#fffcf8' } })
      .then((value) => {
        if (active) setImage(value)
      })
      .catch(() => {
        if (active) toast.error('The QR code could not be created.')
      })
    return () => {
      active = false
    }
  }, [url])

  function download() {
    const link = document.createElement('a')
    link.href = image
    link.download = `${assetCode}.png`
    link.click()
  }

  function printLabel() {
    const popup = window.open('', 'qr-label', 'width=480,height=640')
    if (!popup) {
      toast.error('Allow pop-ups to print the label.')
      return
    }
    popup.document.write(`<!doctype html><title>${assetCode}</title><body style="font-family:sans-serif;text-align:center;padding:24px"><img src="${image}" alt="QR code" width="240" height="240"><p style="font-size:20px;font-weight:600">${assetCode}</p><p>${productNumber || ''}</p><script>window.onload=()=>window.print()</script></body>`)
    popup.document.close()
  }

  return (
    <div className="flex flex-col items-start gap-4 sm:flex-row sm:items-center">
      {image ? <img src={image} alt={`QR code for ${assetCode}`} className="h-40 w-40 rounded-lg border border-line bg-card" /> : <div className="h-40 w-40 animate-pulse rounded-lg bg-line" />}
      <div className="space-y-3">
        <p className="text-sm text-ink"><span className="font-medium">{assetCode}</span>{productNumber ? <span className="text-muted"> · {productNumber}</span> : null}</p>
        <div className="flex flex-col gap-2 sm:flex-row">
          <Button type="button" variant="secondary" disabled={!image} onClick={download}>Download QR label</Button>
          <Button type="button" variant="secondary" disabled={!image} onClick={printLabel}>Print QR label</Button>
        </div>
      </div>
    </div>
  )
}

export function AssetCodePage() {
  const { code } = useParams()
  const [assetId, setAssetId] = useState<number | null>(null)
  const [missing, setMissing] = useState(false)

  useEffect(() => {
    if (!code) return
    api<{ data: { id: number } }>(`/api/v1/assets/by-code/${encodeURIComponent(code)}`)
      .then((response) => setAssetId(response.data.id))
      .catch(() => setMissing(true))
  }, [code])

  if (assetId) return <Navigate to={`/assets/${assetId}?view=1`} replace />
  if (missing) {
    return (
      <FormPage title="Asset not found" description="This QR code does not match a saved asset.">
        <ButtonLink to="/assets" variant="secondary">Back to assets</ButtonLink>
      </FormPage>
    )
  }
  return <p className="text-sm text-muted">Opening this asset…</p>
}
