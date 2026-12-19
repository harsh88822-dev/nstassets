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
    key: 'product-types',
    title: 'Products',
    singular: 'product',
    permission: 'products',
    search: 'Search name, model, product number, brand, or category',
    columns: [
      { key: 'product_number', label: 'Product number' },
      { key: 'name', label: 'Name' },
      { key: 'model.name', label: 'Model' },
      { key: 'manufacturer.name', label: 'Brand' },
      { key: 'category.name', label: 'Category' },
      { key: 'subcategory.name', label: 'Subcategory' },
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
