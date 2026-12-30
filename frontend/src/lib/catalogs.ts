export type CatalogField = {
  name: string
  label: string
  kind: 'text' | 'textarea' | 'email' | 'date' | 'number' | 'select' | 'status' | 'boolean'
  required?: boolean
  readOnly?: boolean
  hideOnCreate?: boolean
  defaultOn?: boolean
  options?: { value: string; label: string }[]
  source?: string
  filterBy?: { field: string; param: string }
  locationParent?: boolean
  places?: 'state' | 'city'
  allowCustom?: boolean
  relation?: string
}

export type CatalogDefinition = {
  key: string
  title: string
  singular: string
  permission: string
  search: string
  columns: { key: string; label: string }[]
  fields: CatalogField[]
}

export const LOCATION_PARENTS: Record<string, string | null> = {
  country: null,
  state: 'country',
  city: 'state',
  office: 'city',
  building: 'office',
  floor: 'building',
  room: 'floor',
}

const statusField: CatalogField = { name: 'status', label: 'Status', kind: 'status', required: true }

const partyAddressFields: CatalogField[] = [
  { name: 'billing_address', label: 'Billing address', kind: 'textarea' },
  { name: 'billing_state', label: 'Billing state', kind: 'select', places: 'state', allowCustom: true },
  { name: 'billing_city', label: 'Billing city', kind: 'select', places: 'city', allowCustom: true, filterBy: { field: 'billing_state', param: 'state' } },
  { name: 'shipping_address', label: 'Shipping address', kind: 'textarea' },
  { name: 'shipping_state', label: 'Shipping state', kind: 'select', places: 'state', allowCustom: true },
  { name: 'shipping_city', label: 'Shipping city', kind: 'select', places: 'city', allowCustom: true, filterBy: { field: 'shipping_state', param: 'state' } },
]

export const catalogs: CatalogDefinition[] = [
  {
    key: 'projects',
    title: 'Projects',
    singular: 'project',
    permission: 'projects',
    search: 'Search name or code',
    columns: [
      { key: 'name', label: 'Name' },
      { key: 'code', label: 'Code' },
      { key: 'status', label: 'Status' },
    ],
    fields: [
      { name: 'name', label: 'Name', kind: 'text', required: true },
      { name: 'code', label: 'Code', kind: 'text', required: true },
      { name: 'description', label: 'Description', kind: 'textarea' },
      statusField,
    ],
  },
  {
    key: 'categories',
    title: 'Categories',
    singular: 'category',
    permission: 'categories',
    search: 'Search name',
    columns: [
      { key: 'name', label: 'Name' },
      { key: 'status', label: 'Status' },
    ],
    fields: [
      { name: 'name', label: 'Name', kind: 'text', required: true },
      { name: 'description', label: 'Description', kind: 'textarea' },
      statusField,
    ],
  },
  {
    key: 'subcategories',
    title: 'Subcategories',
    singular: 'subcategory',
    permission: 'subcategories',
    search: 'Search name or category',
    columns: [
      { key: 'name', label: 'Name' },
      { key: 'category.name', label: 'Category' },
      { key: 'status', label: 'Status' },
    ],
    fields: [
      { name: 'category_id', label: 'Category', kind: 'select', required: true, source: 'categories' },
      { name: 'name', label: 'Name', kind: 'text', required: true },
      { name: 'description', label: 'Description', kind: 'textarea' },
      statusField,
    ],
  },
  {
    key: 'manufacturers',
    title: 'Brands',
    singular: 'manufacturer',
    permission: 'manufacturers',
    search: 'Search name',
    columns: [
      { key: 'name', label: 'Name' },
      { key: 'status', label: 'Status' },
    ],
    fields: [
      { name: 'name', label: 'Name', kind: 'text', required: true },
      { name: 'website', label: 'Website', kind: 'text' },
      { name: 'description', label: 'Description', kind: 'textarea' },
      statusField,
    ],
  },
  {
    key: 'product-types',
    title: 'Products',
    singular: 'product',
    permission: 'products',
    search: 'Search name, model, brand, or category',
    columns: [
      { key: 'name', label: 'Name' },
      { key: 'model.name', label: 'Model' },
      { key: 'manufacturer.name', label: 'Brand' },
      { key: 'category.name', label: 'Category' },
      { key: 'subcategory.name', label: 'Subcategory' },
      { key: 'status', label: 'Status' },
    ],
    fields: [
      { name: 'name', label: 'Name', kind: 'text', required: true },
      { name: 'category_id', label: 'Category', kind: 'select', required: true, source: 'categories' },
      {
        name: 'subcategory_id',
        label: 'Subcategory',
        kind: 'select',
        required: true,
        source: 'subcategories',
        filterBy: { field: 'category_id', param: 'category_id' },
      },
      { name: 'manufacturer_id', label: 'Brand', kind: 'select', required: true, source: 'manufacturers' },
      { name: 'model', label: 'Model', kind: 'text', required: true },
      { name: 'description', label: 'Description', kind: 'textarea' },
      statusField,
    ],
  },
  {
    key: 'locations',
    title: 'Locations',
    singular: 'location',
    permission: 'locations',
    search: 'Search alias, state, city, or address',
    columns: [
      { key: 'name', label: 'Alias' },
      { key: 'state', label: 'State' },
      { key: 'city', label: 'City' },
      { key: 'address', label: 'Address' },
      { key: 'status', label: 'Status' },
    ],
    fields: [
      { name: 'state', label: 'State', kind: 'select', required: true, places: 'state', allowCustom: true },
      { name: 'city', label: 'City', kind: 'select', required: true, places: 'city', allowCustom: true, filterBy: { field: 'state', param: 'state' } },
      { name: 'address', label: 'Full address', kind: 'textarea', required: true },
      { name: 'name', label: 'Alias name', kind: 'text', required: true },
      statusField,
    ],
  },
  {
    key: 'customers',
    title: 'Customers',
    singular: 'customer',
    permission: 'customers',
    search: 'Search name, email, billing, or shipping',
    columns: [
      { key: 'name', label: 'Name' },
      { key: 'email', label: 'Email' },
      { key: 'status', label: 'Status' },
    ],
    fields: [
      { name: 'name', label: 'Name', kind: 'text', required: true },
      { name: 'contact_person', label: 'Contact person', kind: 'text' },
      { name: 'email', label: 'Email', kind: 'email' },
      { name: 'phone', label: 'Phone', kind: 'text' },
      ...partyAddressFields,
      statusField,
    ],
  },
  {
    key: 'end-customers',
    title: 'End Customers',
    singular: 'end customer',
    permission: 'end-customers',
    search: 'Search name, email, billing, or shipping',
    columns: [
      { key: 'name', label: 'Name' },
      { key: 'email', label: 'Email' },
      { key: 'status', label: 'Status' },
    ],
    fields: [
      { name: 'name', label: 'Name', kind: 'text', required: true },
      { name: 'contact_person', label: 'Contact person', kind: 'text' },
      { name: 'email', label: 'Email', kind: 'email' },
      { name: 'phone', label: 'Phone', kind: 'text' },
      ...partyAddressFields,
      statusField,
    ],
  },
  {
    key: 'distributors',
    title: 'Distributors',
    singular: 'distributor',
    permission: 'distributors',
    search: 'Search name, email, contact, phone, or billing',
    columns: [
      { key: 'name', label: 'Name' },
      { key: 'email', label: 'Email' },
      { key: 'status', label: 'Status' },
    ],
    fields: [
      { name: 'name', label: 'Name', kind: 'text', required: true },
      { name: 'contact_person', label: 'Contact person', kind: 'text', required: true },
      { name: 'email', label: 'Email', kind: 'email', required: true },
      { name: 'phone', label: 'Phone', kind: 'text', required: true },
      { name: 'billing_address', label: 'Billing address', kind: 'textarea', required: true },
      { name: 'billing_state', label: 'Billing state', kind: 'select', required: true, places: 'state', allowCustom: true },
      { name: 'billing_city', label: 'Billing city', kind: 'select', required: true, places: 'city', allowCustom: true, filterBy: { field: 'billing_state', param: 'state' } },
      statusField,
    ],
  },
  {
    key: 'contracts',
    title: 'Contracts',
    singular: 'contract',
    permission: 'contracts',
    search: 'Search contract number, customer, or project',
    columns: [
      { key: 'contract_number', label: 'Number' },
      { key: 'customer.name', label: 'Customer' },
      { key: 'project.name', label: 'Project' },
      { key: 'status', label: 'Status' },
    ],
    fields: [
      { name: 'contract_number', label: 'Contract number', kind: 'text', required: true },
      { name: 'customer_id', label: 'Customer', kind: 'select', required: true, source: 'customers' },
      { name: 'project_id', label: 'Project', kind: 'select', source: 'projects' },
      { name: 'start_date', label: 'Start date', kind: 'date' },
      { name: 'end_date', label: 'End date', kind: 'date' },
      { name: 'description', label: 'Description', kind: 'textarea' },
      statusField,
    ],
  },
  {
    key: 'asset-statuses',
    title: 'Asset statuses',
    singular: 'asset status',
    permission: 'assets',
    search: 'Search name',
    columns: [
      { key: 'name', label: 'Name' },
      { key: 'is_active', label: 'Active' },
    ],
    fields: [
      { name: 'name', label: 'Name', kind: 'text', required: true },
      { name: 'description', label: 'Description', kind: 'textarea' },
      { name: 'sort_order', label: 'Sort order', kind: 'number' },
      { name: 'is_active', label: 'Active', kind: 'boolean', required: true },
    ],
  },
  {
    key: 'currencies',
    title: 'Currency',
    singular: 'currency',
    permission: 'settings',
    search: 'Search code, name, or symbol',
    columns: [
      { key: 'code', label: 'Code' },
      { key: 'name', label: 'Name' },
      { key: 'symbol', label: 'Symbol' },
      { key: 'is_default', label: 'Default' },
      { key: 'status', label: 'Status' },
    ],
    fields: [
      { name: 'code', label: 'Code', kind: 'text', required: true },
      { name: 'name', label: 'Name', kind: 'text', required: true },
      { name: 'symbol', label: 'Symbol', kind: 'text', required: true },
      { name: 'is_default', label: 'Default', kind: 'boolean', required: true, defaultOn: false },
      statusField,
    ],
  },
]

export function catalogByKey(key: string): CatalogDefinition {
  const definition = catalogs.find((item) => item.key === key)
  if (!definition) {
    throw new Error(`Unknown catalog ${key}`)
  }
  return definition
}
