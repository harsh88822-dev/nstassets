export type CatalogField = {
  name: string
  label: string
  kind: 'text' | 'textarea' | 'email' | 'date' | 'number' | 'select' | 'status' | 'boolean'
  required?: boolean
  readOnly?: boolean
  hideOnCreate?: boolean
  options?: { value: string; label: string }[]
  source?: string
  filterBy?: { field: string; param: string }
  locationParent?: boolean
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

const locationTypes = [
  { value: 'country', label: 'Country' },
  { value: 'state', label: 'State' },
  { value: 'city', label: 'City' },
  { value: 'office', label: 'Office' },
  { value: 'building', label: 'Building' },
  { value: 'floor', label: 'Floor' },
  { value: 'room', label: 'Room' },
]

const statusField: CatalogField = { name: 'status', label: 'Status', kind: 'status', required: true }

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
    title: 'Manufacturers',
    singular: 'manufacturer',
    permission: 'manufacturers',
    search: 'Search name',
    columns: [
      { key: 'name', label: 'Name' },
      { key: 'website', label: 'Website' },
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
    key: 'models',
    title: 'Models',
    singular: 'model',
    permission: 'models',
    search: 'Search name or manufacturer',
    columns: [
      { key: 'name', label: 'Name' },
      { key: 'manufacturer.name', label: 'Manufacturer' },
      { key: 'status', label: 'Status' },
    ],
    fields: [
      { name: 'manufacturer_id', label: 'Manufacturer', kind: 'select', required: true, source: 'manufacturers' },
      { name: 'name', label: 'Name', kind: 'text', required: true },
      { name: 'description', label: 'Description', kind: 'textarea' },
      statusField,
    ],
  },
  {
    key: 'product-types',
    title: 'Product types',
    singular: 'product type',
    permission: 'products',
    search: 'Search name, product number, make, or category',
    columns: [
      { key: 'product_number', label: 'Product number' },
      { key: 'name', label: 'Name' },
      { key: 'category.name', label: 'Category' },
      { key: 'status', label: 'Status' },
    ],
    fields: [
      { name: 'product_number', label: 'Product number', kind: 'text', readOnly: true, hideOnCreate: true },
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
      { name: 'manufacturer_id', label: 'Manufacturer', kind: 'select', required: true, source: 'manufacturers' },
      {
        name: 'model_id',
        label: 'Model',
        kind: 'select',
        required: true,
        source: 'models',
        relation: 'model',
        filterBy: { field: 'manufacturer_id', param: 'manufacturer_id' },
      },
      { name: 'description', label: 'Description', kind: 'textarea' },
      statusField,
    ],
  },
  {
    key: 'locations',
    title: 'Locations',
    singular: 'location',
    permission: 'locations',
    search: 'Search name, code, or parent',
    columns: [
      { key: 'name', label: 'Name' },
      { key: 'type', label: 'Type' },
      { key: 'parent.name', label: 'Parent' },
      { key: 'status', label: 'Status' },
    ],
    fields: [
      { name: 'type', label: 'Type', kind: 'select', required: true, options: locationTypes },
      { name: 'parent_id', label: 'Parent', kind: 'select', locationParent: true },
      { name: 'name', label: 'Name', kind: 'text', required: true },
      { name: 'code', label: 'Code', kind: 'text' },
      { name: 'address', label: 'Address', kind: 'textarea' },
      statusField,
    ],
  },
  {
    key: 'customers',
    title: 'Customers',
    singular: 'customer',
    permission: 'customers',
    search: 'Search name, code, or email',
    columns: [
      { key: 'name', label: 'Name' },
      { key: 'code', label: 'Code' },
      { key: 'email', label: 'Email' },
      { key: 'status', label: 'Status' },
    ],
    fields: [
      { name: 'name', label: 'Name', kind: 'text', required: true },
      { name: 'code', label: 'Code', kind: 'text', required: true },
      { name: 'contact_person', label: 'Contact person', kind: 'text' },
      { name: 'email', label: 'Email', kind: 'email' },
      { name: 'phone', label: 'Phone', kind: 'text' },
      { name: 'address', label: 'Address', kind: 'textarea' },
      { name: 'city', label: 'City', kind: 'text' },
      { name: 'country', label: 'Country', kind: 'text' },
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
      { key: 'slug', label: 'Slug' },
      { key: 'sort_order', label: 'Order' },
      { key: 'is_active', label: 'Active' },
    ],
    fields: [
      { name: 'name', label: 'Name', kind: 'text', required: true },
      { name: 'slug', label: 'Slug', kind: 'text', readOnly: true, hideOnCreate: true },
      { name: 'description', label: 'Description', kind: 'textarea' },
      { name: 'sort_order', label: 'Sort order', kind: 'number' },
      { name: 'is_active', label: 'Active', kind: 'boolean', required: true },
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
