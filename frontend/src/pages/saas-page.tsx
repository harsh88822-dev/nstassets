import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import { Navigate, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { toast } from 'sonner'
import { PageActionBar } from '@/components/action-bar'
import { DatePicker } from '@/components/date-picker'
import { RecordList, RowActions } from '@/components/record-list'
import { LookupCombo, QuickAddDialog, contractName } from '@/components/quick-add'
import { Button, ButtonLink, DetailList, Field, FormActions, FormAlert, FormCard, FormGrid, FormSection, Input, Note } from '@/components/ui'
import { ApiError, api, ensureCsrf, fieldError, reportFormError, validationError } from '@/lib/api'
import { useAuth } from '@/lib/auth'
import { formatDate, formatDateTime } from '@/lib/utils'

type Option = { id: number; name: string }

type SaasRow = {
  id: number
  subscription_id: string
  product: Option | null
  project: Option | null
  category: Option | null
  location: Option | null
  customer: Option | null
  contract_number: string | null
  license_start_date: string | null
  license_end_date: string | null
  purchase_date: string | null
  installation_date: string | null
}

type SaasDetail = SaasRow & {
  product_type_id: number
  project_id: number
  category_id: number
  location_id: number
  customer_id: number | null
  creator: Option | null
  updater: Option | null
  created_at: string | null
  updated_at: string | null
}

type Page = {
  data: SaasRow[]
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

function withCurrent(options: Option[], selected: string, name?: string | null): Option[] {
  if (!selected || options.some((option) => String(option.id) === selected)) return options
  if (!name) return options
  return [{ id: Number(selected), name }, ...options]
}

export function SaasPage() {
  const { can } = useAuth()
  const [query, setQuery] = useState('')
  const [page, setPage] = useState(1)
  const [result, setResult] = useState<Page | null>(null)
  const [reloadKey, setReloadKey] = useState(0)

  useEffect(() => {
    if (!can('saas.view')) return
    let active = true
    const params = new URLSearchParams({ page: String(page), per_page: '15' })
    if (query.trim()) params.set('search', query.trim())
    setResult(null)
    api<Page>(`/api/v1/saas?${params}`)
      .then((response) => {
        if (active) setResult(response)
      })
      .catch(() => {
        if (active) toast.error('SAAS subscriptions could not be loaded.')
      })
    return () => {
      active = false
    }
  }, [page, query, reloadKey, can])

  if (!can('saas.view')) return <Navigate to="/" replace />

  async function remove(id: number) {
    try {
      await ensureCsrf()
      await api(`/api/v1/saas/${id}`, { method: 'DELETE' })
      toast.success('SAAS subscription removed. Its subscription ID stays reserved.')
      setReloadKey((value) => value + 1)
    } catch (caught) {
      toast.error(caught instanceof ApiError ? caught.message : 'Delete failed.')
    }
  }

  return (
    <div className="mx-auto max-w-6xl">
      <div className="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-end sm:justify-between">
        <div className="min-w-0">
          <h1 className="text-2xl font-semibold tracking-tight text-ink">SAAS</h1>
          <p className="mt-1 text-sm text-muted">{result ? `${result.meta.total} subscription${result.meta.total === 1 ? '' : 's'}` : 'Loading…'}</p>
        </div>
        {can('saas.create') && (
          <ButtonLink className="w-full sm:w-auto" to="/saas/new">Add subscription</ButtonLink>
        )}
      </div>

      <div className="mt-2">
        <RecordList
          hideHeader
          title="SAAS"
          summary=""
          query={query}
          onQueryChange={(value) => {
            setPage(1)
            setQuery(value)
          }}
          searchPlaceholder="Search subscription ID, product, project, customer, or contract"
          empty={query.trim() ? 'No SAAS subscriptions match this search.' : 'No SAAS subscriptions yet.'}
          loading={!result}
          rows={result?.data ?? []}
          page={page}
          lastPage={result?.meta.last_page ?? 1}
          onPage={setPage}
          columns={[
            { key: 'subscription_id', label: 'Subscription ID', value: (row) => row.subscription_id },
            { key: 'product', label: 'Product', value: (row) => row.product?.name ?? '—' },
            { key: 'project', label: 'Project', value: (row) => row.project?.name ?? '—' },
            { key: 'category', label: 'Category', value: (row) => row.category?.name ?? '—' },
            { key: 'location', label: 'Location', value: (row) => row.location?.name ?? '—' },
            { key: 'customer', label: 'End Customer', value: (row) => row.customer?.name ?? '—' },
            { key: 'license_end', label: 'License End Date', value: (row) => formatDate(row.license_end_date) },
          ]}
          actions={(row) => (
            <RowActions
              viewTo={`/saas/${row.id}?view=1`}
              editTo={`/saas/${row.id}`}
              canEdit={can('saas.edit')}
              canDelete={can('saas.delete')}
              onDelete={() => remove(row.id)}
            />
          )}
        />
      </div>
    </div>
  )
}

export function SaasFormPage() {
  const { id } = useParams()
  const navigate = useNavigate()
  const [params] = useSearchParams()
  const { can } = useAuth()
  const editing = Boolean(id)
  const viewing = editing && params.get('view') === '1'
  const editable = editing ? can('saas.edit') : can('saas.create')
  const [record, setRecord] = useState<SaasDetail | null>(null)
  const [productTypeId, setProductTypeId] = useState('')
  const [projectId, setProjectId] = useState('')
  const [categoryId, setCategoryId] = useState('')
  const [locationId, setLocationId] = useState('')
  const [customerId, setCustomerId] = useState('')
  const [contractNumber, setContractNumber] = useState('')
  const [licenseStart, setLicenseStart] = useState('')
  const [licenseEnd, setLicenseEnd] = useState('')
  const [purchaseDate, setPurchaseDate] = useState('')
  const [installationDate, setInstallationDate] = useState('')
  const [error, setError] = useState<unknown>(null)
  const [pending, setPending] = useState(false)
  const [confirmingDelete, setConfirmingDelete] = useState(false)
  const [addingContract, setAddingContract] = useState(false)

  const products = useDropdown(categoryId ? `/api/v1/product-types?dropdown=1&category_id=${categoryId}` : null)
  const projects = useDropdown('/api/v1/projects?dropdown=1')
  const categories = useDropdown('/api/v1/categories?dropdown=1')
  const locations = useDropdown('/api/v1/locations?dropdown=1')
  const customers = useDropdown('/api/v1/end-customers?dropdown=1')

  useEffect(() => {
    if (!id) return
    api<{ data: SaasDetail }>(`/api/v1/saas/${id}`)
      .then((response) => applyRecord(response.data))
      .catch(() => toast.error('This SAAS subscription could not be loaded.'))
  }, [id])

  function applyRecord(item: SaasDetail) {
    setRecord(item)
    setProductTypeId(item.product_type_id ? String(item.product_type_id) : '')
    setProjectId(item.project_id ? String(item.project_id) : '')
    setCategoryId(item.category_id ? String(item.category_id) : '')
    setLocationId(item.location_id ? String(item.location_id) : '')
    setCustomerId(item.customer_id ? String(item.customer_id) : '')
    setContractNumber(item.contract_number ?? '')
    setLicenseStart(item.license_start_date ?? '')
    setLicenseEnd(item.license_end_date ?? '')
    setPurchaseDate(item.purchase_date ?? '')
    setInstallationDate(item.installation_date ?? '')
  }

  if (!can('saas.view')) return <Navigate to="/" replace />
  if (!editing && !can('saas.create')) return <Navigate to="/saas" replace />
  if (editing && !viewing && !can('saas.edit')) return <Navigate to={`/saas/${id}?view=1`} replace />

  async function onSubmit(event: FormEvent) {
    event.preventDefault()
    if (!editable) return
    setPending(true)
    setError(null)

    const local: Record<string, string> = {}
    if (!productTypeId) local.product_type_id = 'Select a product.'
    if (!projectId) local.project_id = 'Select a project.'
    if (!categoryId) local.category_id = 'Select a category.'
    if (!locationId) local.location_id = 'Select a location.'
    if (licenseStart && licenseEnd && licenseEnd < licenseStart) {
      local.license_end_date = 'License end cannot be before the license start.'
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
      project_id: Number(projectId),
      category_id: Number(categoryId),
      location_id: Number(locationId),
      customer_id: customerId ? Number(customerId) : null,
      contract_number: contractNumber.trim() || null,
      license_start_date: licenseStart || null,
      license_end_date: licenseEnd || null,
      purchase_date: purchaseDate || null,
      installation_date: installationDate || null,
    }

    try {
      await ensureCsrf()
      if (editing) {
        const response = await api<{ data: SaasDetail }>(`/api/v1/saas/${id}`, { method: 'PUT', body: JSON.stringify(payload) })
        applyRecord(response.data)
        toast.success('SAAS subscription updated.')
        navigate(`/saas/${id}?view=1`)
      } else {
        const response = await api<{ data: SaasDetail }>('/api/v1/saas', { method: 'POST', body: JSON.stringify(payload) })
        toast.success('SAAS subscription added.')
        navigate(`/saas/${response.data.id}?view=1`)
      }
    } catch (caught) {
      setError(caught)
      reportFormError(caught, 'SAAS subscription could not be saved.')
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
      await api(`/api/v1/saas/${id}`, { method: 'DELETE' })
      toast.success('SAAS subscription removed. Its subscription ID stays reserved.')
      navigate('/saas')
    } catch (caught) {
      toast.error(caught instanceof ApiError ? caught.message : 'Delete failed.')
    }
  }

  if (viewing) {
    return (
      <div className="mx-auto w-full max-w-6xl">
        <header className="mb-3">
          <h1 className="text-2xl font-semibold tracking-tight text-ink sm:text-3xl">{record?.subscription_id ?? 'SAAS'}</h1>
          <p className="mt-2 max-w-2xl text-sm leading-6 text-muted">Saved subscription. Use Edit to change it. The subscription ID stays the same.</p>
        </header>
        <PageActionBar
          backTo="/saas"
          editTo={`/saas/${id}`}
          canEdit={editable}
          canDelete={can('saas.delete')}
          confirmingDelete={confirmingDelete}
          onDelete={() => void remove()}
          onCancelDelete={() => setConfirmingDelete(false)}
        />
        {confirmingDelete && <div className="mb-4"><Note tone="danger">Removing this subscription keeps its subscription ID reserved. It will not be given to another subscription.</Note></div>}
        {!record ? (
          <p className="text-sm text-muted">Loading this subscription.</p>
        ) : (
          <div className="space-y-3">
            <FormCard>
              <FormSection title="Subscription">
                <DetailList items={[
                  { label: 'Project', value: record.project?.name },
                  { label: 'Category', value: record.category?.name },
                  { label: 'Product', value: record.product?.name },
                  { label: 'Location', value: record.location?.name },
                  { label: 'End Customer', value: record.customer?.name },
                  { label: 'Contract number', value: record.contract_number },
                  { label: 'License Start Date', value: formatDate(record.license_start_date) },
                  { label: 'License End Date', value: formatDate(record.license_end_date) },
                  { label: 'Subscription ID', value: record.subscription_id },
                  { label: 'Purchase date', value: formatDate(record.purchase_date) },
                  { label: 'Installation date', value: formatDate(record.installation_date) },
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
          <h1 className="text-2xl font-semibold tracking-tight text-ink sm:text-3xl">Edit SAAS</h1>
          <p className="mt-2 max-w-2xl text-sm leading-6 text-muted">Loading this subscription.</p>
        </header>
        <p className="text-sm text-muted">Loading…</p>
      </div>
    )
  }

  return (
    <div className="mx-auto w-full max-w-6xl">
      <header className="mb-3">
        <h1 className="text-2xl font-semibold tracking-tight text-ink sm:text-3xl">{editing ? 'Edit SAAS' : 'Add SAAS'}</h1>
        <p className="mt-2 max-w-2xl text-sm leading-6 text-muted">
          Fill in the details below. The subscription ID is assigned for you.
        </p>
      </header>
      <PageActionBar
        backTo="/saas"
        viewTo={editing ? `/saas/${id}?view=1` : undefined}
        canView={editing}
        canDelete={editing && can('saas.delete')}
        confirmingDelete={confirmingDelete}
        onDelete={editing ? () => void remove() : undefined}
        onCancelDelete={() => setConfirmingDelete(false)}
      />
      <form className="space-y-3" onSubmit={(event) => void onSubmit(event)} noValidate>
        <FormAlert error={error} />
        <FormCard>
          <FormSection title="Subscription" description="Choose the project, category, product, and location. End customer, contract number, and dates are optional. License end cannot be before the license start. Installation cannot be before the purchase date.">
            <FormGrid>
              <Field label="Project" htmlFor="project_id" required error={fieldError(error, 'project_id')}>
                <LookupCombo id="project_id" catalog="projects" required value={projectId} options={withCurrent(projects.options, projectId, record?.project?.name)} loading={projects.loading} disabled={!editable} placeholder="Select a project" onChange={setProjectId} onCreated={(created) => projects.remember({ id: created.id, name: created.name })} />
              </Field>
              <Field label="Category" htmlFor="category_id" required error={fieldError(error, 'category_id')}>
                <LookupCombo
                  id="category_id"
                  catalog="categories"
                  required
                  value={categoryId}
                  options={withCurrent(categories.options, categoryId, record?.category?.name)}
                  loading={categories.loading}
                  disabled={!editable}
                  placeholder="Select a category"
                  onChange={(value) => {
                    setCategoryId(value)
                    setProductTypeId('')
                  }}
                  onCreated={(created) => categories.remember({ id: created.id, name: created.name })}
                />
              </Field>
              <Field label="Product" htmlFor="product_type_id" required error={fieldError(error, 'product_type_id')}>
                <LookupCombo
                  id="product_type_id"
                  catalog="product-types"
                  required
                  value={productTypeId}
                  options={withCurrent(products.options, productTypeId, record?.product?.name)}
                  loading={products.loading}
                  disabled={!editable || !categoryId}
                  createDefaults={{ category_id: categoryId }}
                  placeholder={categoryId ? 'Select a product' : 'Select a category first'}
                  onChange={setProductTypeId}
                  onCreated={(created) => products.remember({ id: created.id, name: created.name })}
                />
              </Field>
              <Field label="Location" htmlFor="location_id" required error={fieldError(error, 'location_id')}>
                <LookupCombo id="location_id" catalog="locations" required value={locationId} options={withCurrent(locations.options, locationId, record?.location?.name)} loading={locations.loading} disabled={!editable} placeholder="Select a location" onChange={setLocationId} onCreated={(created) => locations.remember({ id: created.id, name: created.name })} />
              </Field>
              <Field label="End Customer" htmlFor="customer_id" error={fieldError(error, 'customer_id')}>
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
              <Field label="License Start Date" htmlFor="license_start_date" error={fieldError(error, 'license_start_date')}>
                <DatePicker id="license_start_date" value={licenseStart} disabled={!editable} onChange={setLicenseStart} />
              </Field>
              <Field label="License End Date" htmlFor="license_end_date" error={fieldError(error, 'license_end_date')}>
                <DatePicker id="license_end_date" value={licenseEnd} disabled={!editable} onChange={setLicenseEnd} />
              </Field>
              <Field label="Subscription ID" htmlFor="subscription_id" hint={editing ? 'Assigned when this subscription was added.' : 'Assigned when you save.'}>
                <Input id="subscription_id" value={record?.subscription_id ?? ''} readOnly placeholder="Assigned on save" />
              </Field>
              <Field label="Purchase date" htmlFor="purchase_date" error={fieldError(error, 'purchase_date')}>
                <DatePicker id="purchase_date" value={purchaseDate} disabled={!editable} onChange={setPurchaseDate} />
              </Field>
              <Field label="Installation date" htmlFor="installation_date" error={fieldError(error, 'installation_date')}>
                <DatePicker id="installation_date" value={installationDate} disabled={!editable} onChange={setInstallationDate} />
              </Field>
            </FormGrid>
          </FormSection>
        </FormCard>

        <FormActions
          primary={<Button className="w-full sm:w-auto" type="submit" disabled={pending || !editable}>{pending ? 'Saving…' : editing ? 'Save changes' : 'Add subscription'}</Button>}
          secondary={<Button className="w-full sm:w-auto" type="button" variant="secondary" onClick={() => navigate('/saas')}>Cancel</Button>}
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
