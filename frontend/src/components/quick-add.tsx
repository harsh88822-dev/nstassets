import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import { createPortal } from 'react-dom'
import { toast } from 'sonner'
import { Button, CheckField, ComboBox, Field, FormAlert, Input, Textarea } from '@/components/ui'
import { api, ensureCsrf, fieldError, reportFormError, validationError } from '@/lib/api'
import { useAuth } from '@/lib/auth'
import { validEmail } from '@/lib/validate'

export type QuickCatalog =
  | 'customers'
  | 'end-customers'
  | 'projects'
  | 'categories'
  | 'subcategories'
  | 'manufacturers'
  | 'product-types'
  | 'locations'
  | 'contracts'

export type CreatedRecord = {
  id: number
  name: string
  code?: string | null
  contact_person?: string | null
  email?: string | null
  phone?: string | null
  category_id?: number
  subcategory_id?: number
  manufacturer_id?: number
  model_id?: number
  product_number?: string | null
  description?: string | null
  manufacturer?: { id: number; name: string } | null
  model?: { id: number; name: string } | null
  contract_number?: string
}

type LookupProps = {
  id?: string
  catalog: QuickCatalog
  value: string
  options: { id: number | string; name: string }[]
  onChange: (value: string) => void
  placeholder?: string
  disabled?: boolean
  loading?: boolean
  required?: boolean
  allowClear?: boolean
  onAdvance?: () => void
  createDefaults?: Record<string, string>
  createLabel?: string
  emptyLabel?: string
  onCreated?: (record: CreatedRecord) => void
}

let openDialogs = 0

const catalogMeta: Record<QuickCatalog, { permission: string; singular: string; empty: string }> = {
  customers: { permission: 'customers', singular: 'customer', empty: 'No customers yet.' },
  'end-customers': { permission: 'end-customers', singular: 'end customer', empty: 'No end customers yet.' },
  projects: { permission: 'projects', singular: 'project', empty: 'No projects yet.' },
  categories: { permission: 'categories', singular: 'category', empty: 'No categories yet.' },
  subcategories: { permission: 'subcategories', singular: 'subcategory', empty: 'No subcategories yet.' },
  manufacturers: { permission: 'manufacturers', singular: 'brand', empty: 'No brands yet.' },
  'product-types': { permission: 'products', singular: 'product', empty: 'No products yet.' },
  locations: { permission: 'locations', singular: 'location', empty: 'No locations yet.' },
  contracts: { permission: 'contracts', singular: 'contract', empty: 'No contracts yet.' },
}

function suggestCode(name: string): string {
  return name.trim().toUpperCase().replace(/[^A-Z0-9]+/g, '').slice(0, 20)
}

export function LookupCombo({
  catalog,
  createDefaults,
  createLabel,
  emptyLabel,
  onCreated,
  disabled,
  ...combo
}: LookupProps) {
  const { can } = useAuth()
  const meta = catalogMeta[catalog]
  const [adding, setAdding] = useState(false)
  const [seed, setSeed] = useState('')
  const canCreate = can(`${meta.permission}.create`) && !disabled

  return (
    <>
      <ComboBox
        {...combo}
        disabled={disabled}
        emptyLabel={emptyLabel ?? meta.empty}
        createLabel={canCreate ? (createLabel ?? `Add ${meta.singular}`) : undefined}
        onCreate={canCreate ? (query) => {
          setSeed(query)
          setAdding(true)
        } : undefined}
      />
      {adding && (
        <QuickAddDialog
          catalog={catalog}
          initialName={seed}
          defaults={createDefaults}
          onClose={() => setAdding(false)}
          onCreated={(record) => {
            setAdding(false)
            combo.onChange(String(record.id))
            onCreated?.(record)
            combo.onAdvance?.()
          }}
        />
      )}
    </>
  )
}

export function QuickAddDialog({
  catalog,
  initialName,
  defaults,
  onClose,
  onCreated,
}: {
  catalog: QuickCatalog
  initialName: string
  defaults?: Record<string, string>
  onClose: () => void
  onCreated: (record: CreatedRecord) => void
}) {
  const meta = catalogMeta[catalog]
  const [values, setValues] = useState<Record<string, string>>(() => ({
    name: catalog === 'contracts' ? '' : (defaults?.name || initialName || ''),
    contract_number: catalog === 'contracts' ? initialName : '',
    code: catalog === 'contracts' ? '' : suggestCode(initialName),
    category_id: defaults?.category_id ?? '',
    subcategory_id: defaults?.subcategory_id ?? '',
    customer_id: defaults?.customer_id ?? '',
    project_id: defaults?.project_id ?? '',
    manufacturer_id: '',
    model: catalog === 'product-types'
      ? (defaults?.model || (defaults?.name ? (initialName && initialName !== defaults.name ? initialName : '') : initialName) || '')
      : '',
    contact_person: '',
    email: '',
    phone: '',
    state: '',
    city: '',
    address: '',
    billing_address: '',
    billing_state: '',
    billing_city: '',
    shipping_address: '',
    shipping_state: '',
    shipping_city: '',
  }))
  const [categories, setCategories] = useState<CreatedRecord[]>([])
  const [subcategories, setSubcategories] = useState<CreatedRecord[]>([])
  const [manufacturers, setManufacturers] = useState<CreatedRecord[]>([])
  const [customers, setCustomers] = useState<CreatedRecord[]>([])
  const [projects, setProjects] = useState<CreatedRecord[]>([])
  const [states, setStates] = useState<{ id: string; name: string }[]>([])
  const [cities, setCities] = useState<{ id: string; name: string }[]>([])
  const [billingCities, setBillingCities] = useState<{ id: string; name: string }[]>([])
  const [shippingCities, setShippingCities] = useState<{ id: string; name: string }[]>([])
  const [sameAsBilling, setSameAsBilling] = useState(false)
  const [error, setError] = useState<unknown>(null)
  const [pending, setPending] = useState(false)

  useEffect(() => {
    openDialogs += 1
    const depth = openDialogs
    function onKey(event: KeyboardEvent) {
      if (event.key === 'Escape' && depth === openDialogs) onClose()
    }
    document.addEventListener('keydown', onKey)
    return () => {
      openDialogs -= 1
      document.removeEventListener('keydown', onKey)
    }
  }, [onClose])

  useEffect(() => {
    let active = true
    async function load() {
      if (catalog === 'subcategories' || catalog === 'product-types') {
        const response = await api<{ data: CreatedRecord[] }>('/api/v1/categories?dropdown=1')
        if (active) setCategories(response.data)
      }
      if (catalog === 'product-types') {
        const response = await api<{ data: CreatedRecord[] }>('/api/v1/manufacturers?dropdown=1')
        if (active) setManufacturers(response.data)
      }
      if (catalog === 'contracts') {
        const [customerResponse, projectResponse] = await Promise.all([
          api<{ data: CreatedRecord[] }>('/api/v1/customers?dropdown=1'),
          api<{ data: CreatedRecord[] }>('/api/v1/projects?dropdown=1'),
        ])
        if (!active) return
        setCustomers(customerResponse.data)
        setProjects(projectResponse.data)
      }
      if (catalog === 'locations' || catalog === 'customers' || catalog === 'end-customers') {
        const response = await api<{ data: { id: string; name: string }[] }>('/api/v1/locations/places?kind=state')
        if (active) setStates(response.data)
      }
    }
    load().catch(() => toast.error('The add form could not load its lists.'))
    return () => {
      active = false
    }
  }, [catalog])

  useEffect(() => {
    if (catalog !== 'product-types' && catalog !== 'subcategories') return
    if (!values.category_id) {
      setSubcategories([])
      return
    }
    let active = true
    api<{ data: CreatedRecord[] }>(`/api/v1/subcategories?dropdown=1&category_id=${values.category_id}`)
      .then((response) => {
        if (active) setSubcategories(response.data)
      })
      .catch(() => {
        if (active) setSubcategories([])
      })
    return () => {
      active = false
    }
  }, [catalog, values.category_id])

  useEffect(() => {
    if (catalog !== 'locations' || !values.state) {
      setCities([])
      return
    }
    let active = true
    api<{ data: { id: string; name: string }[] }>(`/api/v1/locations/places?kind=city&state=${encodeURIComponent(values.state)}`)
      .then((response) => {
        if (active) setCities(response.data)
      })
      .catch(() => {
        if (active) setCities([])
      })
    return () => {
      active = false
    }
  }, [catalog, values.state])

  useEffect(() => {
    if ((catalog !== 'customers' && catalog !== 'end-customers') || !values.billing_state) {
      setBillingCities([])
      return
    }
    let active = true
    api<{ data: { id: string; name: string }[] }>(`/api/v1/locations/places?kind=city&state=${encodeURIComponent(values.billing_state)}`)
      .then((response) => {
        if (active) setBillingCities(response.data)
      })
      .catch(() => {
        if (active) setBillingCities([])
      })
    return () => {
      active = false
    }
  }, [catalog, values.billing_state])

  useEffect(() => {
    if ((catalog !== 'customers' && catalog !== 'end-customers') || !values.shipping_state) {
      setShippingCities([])
      return
    }
    let active = true
    api<{ data: { id: string; name: string }[] }>(`/api/v1/locations/places?kind=city&state=${encodeURIComponent(values.shipping_state)}`)
      .then((response) => {
        if (active) setShippingCities(response.data)
      })
      .catch(() => {
        if (active) setShippingCities([])
      })
    return () => {
      active = false
    }
  }, [catalog, values.shipping_state])

  function change(name: string, value: string) {
    setValues((current) => {
      const next = { ...current, [name]: value }
      if (name === 'name' && (!current.code || current.code === suggestCode(current.name))) {
        next.code = suggestCode(value)
      }
      if (name === 'category_id') next.subcategory_id = ''
      if (name === 'state') next.city = ''
      if (name === 'billing_state') next.billing_city = ''
      if (name === 'shipping_state') next.shipping_city = ''
      if (sameAsBilling) {
        next.shipping_address = next.billing_address
        next.shipping_state = next.billing_state
        next.shipping_city = next.billing_city
      }
      return next
    })
  }

  async function onSubmit(event: FormEvent) {
    event.preventDefault()
    event.stopPropagation()
    setPending(true)
    setError(null)
    const local = quickAddErrors(catalog, values)
    if (Object.keys(local).length) {
      const failed = validationError(local)
      setError(failed)
      reportFormError(failed)
      setPending(false)
      return
    }
    const payload = payloadFor(catalog, sameAsBilling ? {
      ...values,
      shipping_address: values.billing_address,
      shipping_state: values.billing_state,
      shipping_city: values.billing_city,
    } : values)
    try {
      await ensureCsrf()
      const response = await api<{ data: CreatedRecord }>(`/api/v1/${catalog}`, {
        method: 'POST',
        body: JSON.stringify(payload),
      })
      toast.success(`${meta.singular[0].toUpperCase()}${meta.singular.slice(1)} added.`)
      onCreated(response.data)
    } catch (caught) {
      setError(caught)
      reportFormError(caught, `This ${meta.singular} could not be added.`)
    } finally {
      setPending(false)
    }
  }

  return createPortal(
    <div
      className="fixed inset-0 z-50 flex items-end justify-center bg-ink/40 p-3 sm:items-center"
      onMouseDown={(event) => {
        event.stopPropagation()
        if (event.target === event.currentTarget) onClose()
      }}
    >
      <div
        role="dialog"
        aria-modal="true"
        aria-labelledby="quick-add-title"
        className="max-h-[90vh] w-full max-w-2xl overflow-auto rounded-2xl border border-line bg-card p-4 shadow-lg sm:p-5"
        onMouseDown={(event) => event.stopPropagation()}
      >
        <h2 id="quick-add-title" className="text-lg font-semibold text-ink">Add {meta.singular}</h2>
        <p className="mt-1 text-sm leading-6 text-muted">Save it here and it will be selected on this form.</p>
        <form className="mt-4 space-y-3" onSubmit={(event) => void onSubmit(event)} noValidate>
          <FormAlert error={error} />
          <div className="grid grid-cols-1 items-start gap-x-3 gap-y-2.5 sm:grid-cols-2">
          {catalog === 'contracts' ? (
            <>
              <Field label="Contract number" htmlFor="quick-contract-number" required error={fieldError(error, 'contract_number')}>
                <Input id="quick-contract-number" value={values.contract_number} onChange={(event) => change('contract_number', event.target.value)} />
              </Field>
              <Field label="Customer" htmlFor="quick-contract-customer" required error={fieldError(error, 'customer_id')}>
                <LookupCombo id="quick-contract-customer" catalog="customers" required value={values.customer_id} options={customers} placeholder="Select a customer" onChange={(value) => change('customer_id', value)} onCreated={(record) => setCustomers((current) => [...current, record])} />
              </Field>
              <Field label="Project" htmlFor="quick-contract-project" error={fieldError(error, 'project_id')}>
                <LookupCombo id="quick-contract-project" catalog="projects" value={values.project_id} options={projects} placeholder="Select a project" onChange={(value) => change('project_id', value)} onCreated={(record) => setProjects((current) => [...current, record])} />
              </Field>
            </>
          ) : catalog === 'locations' ? (
            <>
              <Field label="State" htmlFor="quick-location-state" required error={fieldError(error, 'state')}>
                <ComboBox id="quick-location-state" required value={values.state} options={states} allowCustom placeholder="Select a state" searchHint="Type a state if it is not in the list." onChange={(value) => change('state', value)} />
              </Field>
              <Field label="City" htmlFor="quick-location-city" required error={fieldError(error, 'city')}>
                <ComboBox id="quick-location-city" required value={values.city} options={cities} allowCustom disabled={!values.state} placeholder={values.state ? 'Select a city' : 'Select a state first'} searchHint="Type a city if it is not in the list." onChange={(value) => change('city', value)} />
              </Field>
              <div className="sm:col-span-2">
                <Field label="Full address" htmlFor="quick-location-address" required error={fieldError(error, 'address')}>
                  <Textarea id="quick-location-address" rows={3} value={values.address} onChange={(event) => change('address', event.target.value)} />
                </Field>
              </div>
              <Field label="Alias name" htmlFor="quick-location-name" required error={fieldError(error, 'name')}>
                <Input id="quick-location-name" value={values.name} onChange={(event) => change('name', event.target.value)} />
              </Field>
            </>
          ) : (
            <>
              {(catalog === 'subcategories' || catalog === 'product-types') && (
                <Field label="Category" htmlFor="quick-category" required error={fieldError(error, 'category_id')}>
                  <LookupCombo
                    id="quick-category"
                    catalog="categories"
                    required
                    value={values.category_id}
                    options={categories}
                    disabled={Boolean(defaults?.category_id)}
                    placeholder="Select a category"
                    onChange={(value) => change('category_id', value)}
                    onCreated={(record) => setCategories((current) => [...current, record])}
                  />
                </Field>
              )}
              {catalog === 'product-types' && (
                <Field label="Subcategory" htmlFor="quick-subcategory" required error={fieldError(error, 'subcategory_id')}>
                  <LookupCombo
                    id="quick-subcategory"
                    catalog="subcategories"
                    required
                    value={values.subcategory_id}
                    options={subcategories}
                    disabled={!values.category_id || Boolean(defaults?.subcategory_id)}
                    createDefaults={{ category_id: values.category_id }}
                    placeholder={values.category_id ? 'Select a subcategory' : 'Select a category first'}
                    onChange={(value) => change('subcategory_id', value)}
                    onCreated={(record) => setSubcategories((current) => [...current, record])}
                  />
                </Field>
              )}
              {catalog !== 'product-types' && (
                <Field label="Name" htmlFor="quick-name" required error={fieldError(error, 'name')}>
                  <Input id="quick-name" value={values.name} autoFocus onChange={(event) => change('name', event.target.value)} />
                </Field>
              )}
              {catalog === 'projects' && (
                <Field label="Code" htmlFor="quick-code" required error={fieldError(error, 'code')}>
                  <Input id="quick-code" value={values.code} onChange={(event) => change('code', event.target.value)} />
                </Field>
              )}
              {(catalog === 'customers' || catalog === 'end-customers') && (
                <>
                  <Field label="Contact person" htmlFor="quick-contact" error={fieldError(error, 'contact_person')}>
                    <Input id="quick-contact" value={values.contact_person} onChange={(event) => change('contact_person', event.target.value)} />
                  </Field>
                  <Field label="Email" htmlFor="quick-email" error={fieldError(error, 'email')}>
                    <Input id="quick-email" type="email" value={values.email} onChange={(event) => change('email', event.target.value)} />
                  </Field>
                  <Field label="Phone" htmlFor="quick-phone" error={fieldError(error, 'phone')}>
                    <Input id="quick-phone" value={values.phone} onChange={(event) => change('phone', event.target.value)} />
                  </Field>
                  <div className="sm:col-span-2">
                    <Field label="Billing address" htmlFor="quick-billing-address" error={fieldError(error, 'billing_address')}>
                      <Textarea id="quick-billing-address" rows={2} value={values.billing_address} onChange={(event) => change('billing_address', event.target.value)} />
                    </Field>
                  </div>
                  <Field label="Billing state" htmlFor="quick-billing-state" error={fieldError(error, 'billing_state')}>
                    <ComboBox id="quick-billing-state" value={values.billing_state} options={states} allowCustom placeholder="Select a state" searchHint="Type a state if it is not in the list." onChange={(value) => change('billing_state', value)} />
                  </Field>
                  <Field label="Billing city" htmlFor="quick-billing-city" error={fieldError(error, 'billing_city')}>
                    <ComboBox id="quick-billing-city" value={values.billing_city} options={billingCities} allowCustom disabled={!values.billing_state} placeholder={values.billing_state ? 'Select a city' : 'Select a billing state first'} searchHint="Type a city if it is not in the list." onChange={(value) => change('billing_city', value)} />
                  </Field>
                  <div className="sm:col-span-2">
                    <CheckField
                      label="Same as billing address"
                      checked={sameAsBilling}
                      onChange={(event) => {
                        const checked = event.target.checked
                        setSameAsBilling(checked)
                        if (checked) {
                          setValues((current) => ({
                            ...current,
                            shipping_address: current.billing_address,
                            shipping_state: current.billing_state,
                            shipping_city: current.billing_city,
                          }))
                        }
                      }}
                    />
                  </div>
                  {!sameAsBilling && (
                    <>
                      <div className="sm:col-span-2">
                        <Field label="Shipping address" htmlFor="quick-shipping-address" error={fieldError(error, 'shipping_address')}>
                          <Textarea id="quick-shipping-address" rows={2} value={values.shipping_address} onChange={(event) => change('shipping_address', event.target.value)} />
                        </Field>
                      </div>
                      <Field label="Shipping state" htmlFor="quick-shipping-state" error={fieldError(error, 'shipping_state')}>
                        <ComboBox id="quick-shipping-state" value={values.shipping_state} options={states} allowCustom placeholder="Select a state" searchHint="Type a state if it is not in the list." onChange={(value) => change('shipping_state', value)} />
                      </Field>
                      <Field label="Shipping city" htmlFor="quick-shipping-city" error={fieldError(error, 'shipping_city')}>
                        <ComboBox id="quick-shipping-city" value={values.shipping_city} options={shippingCities} allowCustom disabled={!values.shipping_state} placeholder={values.shipping_state ? 'Select a city' : 'Select a shipping state first'} searchHint="Type a city if it is not in the list." onChange={(value) => change('shipping_city', value)} />
                      </Field>
                    </>
                  )}
                </>
              )}
              {catalog === 'product-types' && (
                <>
                  <Field label="Brand" htmlFor="quick-brand" required error={fieldError(error, 'manufacturer_id')}>
                    <LookupCombo
                      id="quick-brand"
                      catalog="manufacturers"
                      required
                      value={values.manufacturer_id}
                      options={manufacturers}
                      placeholder="Select a brand"
                      onChange={(value) => change('manufacturer_id', value)}
                      onCreated={(record) => setManufacturers((current) => [...current, record])}
                    />
                  </Field>
                  <Field label="Model" htmlFor="quick-model" required error={fieldError(error, 'model')}>
                    <Input id="quick-model" value={values.model} onChange={(event) => change('model', event.target.value)} />
                  </Field>
                </>
              )}
            </>
          )}
          </div>
          <div className="flex flex-col-reverse gap-2 pt-2 sm:flex-row sm:justify-end">
            <Button type="button" variant="secondary" onClick={onClose}>Cancel</Button>
            <Button type="submit" disabled={pending}>{pending ? 'Saving…' : `Save ${meta.singular}`}</Button>
          </div>
        </form>
      </div>
    </div>,
    document.body,
  )
}

function quickAddErrors(catalog: QuickCatalog, values: Record<string, string>): Record<string, string> {
  const local: Record<string, string> = {}
  if (catalog === 'contracts') {
    if (!values.contract_number.trim()) local.contract_number = 'Enter a contract number.'
    if (!values.customer_id) local.customer_id = 'Select a customer.'
    return local
  }
  if (catalog === 'locations') {
    if (!values.state.trim()) local.state = 'Select a state.'
    if (!values.city.trim()) local.city = 'Select a city.'
    if (!values.address.trim()) local.address = 'Enter the full address.'
    if (!values.name.trim()) local.name = 'Enter an alias name.'
    return local
  }
  if ((catalog === 'subcategories' || catalog === 'product-types') && !values.category_id) {
    local.category_id = 'Select a category.'
  }
  if (catalog === 'product-types' && !values.subcategory_id) local.subcategory_id = 'Select a subcategory.'
  if (catalog !== 'product-types' && !values.name.trim()) local.name = 'Enter a name.'
  if (catalog === 'projects' && !values.code.trim()) {
    local.code = 'Enter a code.'
  }
  if ((catalog === 'customers' || catalog === 'end-customers') && values.email.trim() && !validEmail(values.email)) {
    local.email = 'Enter a valid email address.'
  }
  if (catalog === 'customers' || catalog === 'end-customers') {
    if (values.billing_city.trim() && !values.billing_state.trim()) local.billing_state = 'Select a billing state.'
    if (values.shipping_city.trim() && !values.shipping_state.trim()) local.shipping_state = 'Select a shipping state.'
  }
  if (catalog === 'product-types') {
    if (!values.manufacturer_id) local.manufacturer_id = 'Select a brand.'
    if (!values.model.trim()) local.model = 'Enter the model.'
  }
  return local
}

function payloadFor(catalog: QuickCatalog, values: Record<string, string>): Record<string, string | number | null> {
  if (catalog === 'contracts') {
    return {
      contract_number: values.contract_number.trim(),
      customer_id: Number(values.customer_id),
      project_id: values.project_id ? Number(values.project_id) : null,
      status: 'active',
    }
  }
  if (catalog === 'locations') {
    return {
      name: values.name.trim(),
      state: values.state.trim(),
      city: values.city.trim(),
      address: values.address.trim(),
      status: 'active',
    }
  }
  if (catalog === 'product-types') {
    return {
      name: values.name.trim() || null,
      category_id: Number(values.category_id),
      subcategory_id: Number(values.subcategory_id),
      manufacturer_id: Number(values.manufacturer_id),
      model: values.model.trim(),
      status: 'active',
    }
  }
  if (catalog === 'subcategories') {
    return {
      name: values.name.trim(),
      category_id: Number(values.category_id),
      status: 'active',
    }
  }
  if (catalog === 'customers' || catalog === 'end-customers') {
    return {
      name: values.name.trim(),
      contact_person: values.contact_person.trim() || null,
      email: values.email.trim() || null,
      phone: values.phone.trim() || null,
      billing_address: values.billing_address.trim() || null,
      billing_state: values.billing_state.trim() || null,
      billing_city: values.billing_city.trim() || null,
      shipping_address: values.shipping_address.trim() || null,
      shipping_state: values.shipping_state.trim() || null,
      shipping_city: values.shipping_city.trim() || null,
      status: 'active',
    }
  }
  if (catalog === 'projects') {
    return {
      name: values.name.trim(),
      code: values.code.trim(),
      status: 'active',
    }
  }
  return {
    name: values.name.trim(),
    status: 'active',
  }
}

export function contractName(record: CreatedRecord): string {
  return record.contract_number || record.name
}
