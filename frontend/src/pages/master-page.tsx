import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import { useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { toast } from 'sonner'
import { PageActionBar } from '@/components/action-bar'
import { DatePicker } from '@/components/date-picker'
import { inactiveRowClass, isInactiveValue, RecordList, RowActions, StatusPill } from '@/components/record-list'
import { Button, CheckField, ComboBox, DetailList, Field, FormActions, FormAlert, FormCard, FormGrid, FormPage, FormSection, Input, Note, Textarea } from '@/components/ui'
import { ApiError, api, ensureCsrf, fieldError, reportFormError, validationError } from '@/lib/api'
import { formatDate, formatDateTime } from '@/lib/utils'
import { catalogByKey, LOCATION_PARENTS } from '@/lib/catalogs'
import type { CatalogField } from '@/lib/catalogs'
import { useAuth } from '@/lib/auth'

type CatalogRecord = {
  id: number
  is_system?: boolean
  [key: string]: unknown
}

type Page = {
  data: CatalogRecord[]
  meta: { current_page: number; last_page: number; total: number }
}

type Option = { id: number | string; name: string }


function labelOf(singular: string): string {
  return `${singular[0].toUpperCase()}${singular.slice(1)}`
}

function fieldBucket(field: CatalogField): 'classification' | 'details' | 'status' {
  if (field.kind === 'status' || field.kind === 'boolean' || field.name === 'slug' || field.name === 'sort_order') return 'status'
  if (field.source || field.locationParent || field.places || field.options || field.name === 'model') return 'classification'
  return 'details'
}

function personName(value: unknown): string {
  if (value && typeof value === 'object' && 'name' in value && (value as { name?: unknown }).name) {
    return String((value as { name: unknown }).name)
  }
  return '—'
}

function display(row: CatalogRecord, key: string): string {
  const value = key.split('.').reduce<unknown>((current, part) => {
    if (current && typeof current === 'object' && part in (current as Record<string, unknown>)) {
      return (current as Record<string, unknown>)[part]
    }
    return undefined
  }, row)

  if (typeof value === 'boolean') return value ? 'Yes' : 'No'
  if (value == null || value === '') return '—'
  const text = String(value)
  if (/(_date|_at)$/i.test(key) || /^\d{4}-\d{2}-\d{2}/.test(text)) {
    return text.includes(' ') || text.includes('T') ? formatDateTime(text) : formatDate(text)
  }
  return text
}

function blankValues(fields: CatalogField[]): Record<string, string> {
  const values: Record<string, string> = {}
  for (const field of fields) {
    if (field.kind === 'status') values[field.name] = 'active'
    else if (field.kind === 'boolean') values[field.name] = 'true'
    else values[field.name] = ''
  }
  return values
}

function valuesFromRecord(fields: CatalogField[], record: CatalogRecord): Record<string, string> {
  const values = blankValues(fields)
  for (const field of fields) {
    const raw = record[field.name]
    if (field.kind === 'boolean') values[field.name] = raw ? 'true' : 'false'
    else if (raw && typeof raw === 'object' && 'name' in raw) values[field.name] = String((raw as { name?: unknown }).name ?? '')
    else if (raw == null) values[field.name] = ''
    else values[field.name] = String(raw)
  }
  return values
}

function relationKey(field: CatalogField): string {
  return field.relation ?? field.name.replace(/_id$/, '')
}

function payloadFrom(fields: CatalogField[], values: Record<string, string>): Record<string, unknown> {
  const payload: Record<string, unknown> = {}
  for (const field of fields) {
    if (field.readOnly) continue
    const value = values[field.name] ?? ''
    if (field.kind === 'boolean') {
      payload[field.name] = value === 'true'
      continue
    }
    if (field.kind === 'number') {
      payload[field.name] = value === '' ? null : Number(value)
      continue
    }
    if (field.source || field.locationParent) {
      payload[field.name] = value === '' ? null : Number(value)
      continue
    }
    if (field.places) {
      payload[field.name] = value === '' ? null : value
      continue
    }
    if (field.kind === 'status') {
      payload[field.name] = value
      continue
    }
    payload[field.name] = field.required ? value : value === '' ? null : value
  }
  return payload
}

export function MasterListPage({ catalog }: { catalog: string }) {
  const definition = catalogByKey(catalog)
  const { can } = useAuth()
  const [page, setPage] = useState(1)
  const [query, setQuery] = useState('')
  const [result, setResult] = useState<Page | null>(null)
  const [reloadKey, setReloadKey] = useState(0)

  useEffect(() => {
    setPage(1)
    setQuery('')
    setResult(null)
  }, [catalog])

  useEffect(() => {
    const params = new URLSearchParams({ page: String(page) })
    if (query.trim()) params.set('search', query.trim())
    let cancelled = false
    setResult(null)
    api<Page>(`/api/v1/${catalog}?${params.toString()}`)
      .then((response) => {
        if (!cancelled) setResult(response)
      })
      .catch(() => {
        if (!cancelled) toast.error(`${definition.title} could not be loaded.`)
      })
    return () => {
      cancelled = true
    }
  }, [catalog, definition.title, page, query, reloadKey])

  async function remove(id: number) {
    try {
      await ensureCsrf()
      await api(`/api/v1/${catalog}/${id}`, { method: 'DELETE' })
      toast.success(`${labelOf(definition.singular)} deleted.`)
      setReloadKey((value) => value + 1)
    } catch (caught) {
      toast.error(caught instanceof ApiError ? (fieldError(caught, 'record') ?? caught.message) : 'Delete failed.')
    }
  }

  return (
    <RecordList
      title={definition.title}
      summary={result ? `${result.meta.total} ${result.meta.total === 1 ? 'record' : 'records'}` : 'Loading…'}
      query={query}
      onQueryChange={(value) => {
        setPage(1)
        setQuery(value)
      }}
      searchPlaceholder={definition.search}
      addTo={can(`${definition.permission}.create`) ? `/${catalog}/new` : undefined}
      addLabel={`New ${definition.singular}`}
      loading={!result}
      empty={`No ${definition.title.toLowerCase()} match this search.`}
      rows={result?.data ?? []}
      page={page}
      lastPage={result?.meta.last_page ?? 1}
      onPage={setPage}
      columns={definition.columns.map((column) => ({
        key: column.key,
        label: column.label,
        value: (row) => {
          const text = display(row, column.key)
          if (column.key === 'status' || column.key === 'is_active') {
            const label = text === 'active' || text === 'Yes' ? 'Active' : text === 'inactive' || text === 'No' ? 'Inactive' : text
            return <StatusPill value={label} />
          }
          return text
        },
      }))}
      rowClassName={(row) => {
        const status = row.status ?? row.is_active
        return isInactiveValue(status) ? inactiveRowClass : undefined
      }}
      actions={(row) => (
        <RowActions
          viewTo={`/${catalog}/${row.id}?view=1`}
          editTo={`/${catalog}/${row.id}`}
          canEdit={can(`${definition.permission}.edit`)}
          canDelete={can(`${definition.permission}.delete`) && !row.is_system}
          onDelete={() => remove(row.id)}
        />
      )}
    />
  )
}

export function MasterFormPage({ catalog }: { catalog: string }) {
  const definition = catalogByKey(catalog)
  const { id } = useParams()
  const navigate = useNavigate()
  const { can } = useAuth()
  const [params] = useSearchParams()
  const editing = Boolean(id)
  const viewing = editing && params.get('view') === '1'
  const editable = editing ? can(`${definition.permission}.edit`) : can(`${definition.permission}.create`)
  const [record, setRecord] = useState<CatalogRecord | null>(null)
  const [values, setValues] = useState<Record<string, string>>(() => blankValues(definition.fields))
  const [options, setOptions] = useState<Record<string, Option[]>>({})
  const [error, setError] = useState<unknown>(null)
  const [pending, setPending] = useState(false)
  const [confirmingDelete, setConfirmingDelete] = useState(false)

  const dependencyKey = definition.fields
    .flatMap((field) => {
      if (field.locationParent) return [values.type ?? '']
      if (field.filterBy) return [values[field.filterBy.field] ?? '']
      return []
    })
    .join('|')

  useEffect(() => {
    if (!id) {
      setRecord(null)
      setValues(blankValues(definition.fields))
      return
    }
    let cancelled = false
    api<{ data: CatalogRecord }>(`/api/v1/${catalog}/${id}`)
      .then((response) => {
        if (cancelled) return
        setRecord(response.data)
        setValues(valuesFromRecord(definition.fields, response.data))
      })
      .catch(() => {
        if (!cancelled) toast.error(`This ${definition.singular} could not be loaded.`)
      })
    return () => {
      cancelled = true
    }
  }, [catalog, definition.fields, definition.singular, id])

  useEffect(() => {
    const fields = definition.fields.filter((field) => field.source || field.locationParent || field.places)
    if (fields.length === 0) return
    let cancelled = false

    async function load() {
      const next: Record<string, Option[]> = {}
      await Promise.all(
        fields.map(async (field) => {
          if (field.places) {
            const params = new URLSearchParams({ kind: field.places })
            if (field.filterBy) {
              const selected = values[field.filterBy.field]
              if (!selected) {
                next[field.name] = []
                return
              }
              params.set(field.filterBy.param, selected)
            }
            const response = await api<{ data: Option[] }>(`/api/v1/locations/places?${params.toString()}`)
            next[field.name] = response.data
            return
          }
          const params = new URLSearchParams({ dropdown: '1' })
          if (field.locationParent) {
            const parentType = LOCATION_PARENTS[values.type ?? '']
            if (!parentType) {
              next[field.name] = []
              return
            }
            params.set('type', parentType)
            const response = await api<{ data: Option[] }>(`/api/v1/locations?${params.toString()}`)
            next[field.name] = response.data
            return
          }
          if (field.filterBy) {
            const selected = values[field.filterBy.field]
            if (!selected) {
              next[field.name] = []
              return
            }
            params.set(field.filterBy.param, selected)
          }
          const response = await api<{ data: Option[] }>(`/api/v1/${field.source}?${params.toString()}`)
          next[field.name] = response.data
        }),
      )
      if (!cancelled) setOptions(next)
    }

    load().catch(() => {
      if (!cancelled) toast.error('Dropdown lists could not be loaded.')
    })

    return () => {
      cancelled = true
    }
    // Reload only when a parent dropdown changes. Typing in other fields must not refetch.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [definition.fields, dependencyKey])

  function changeField(name: string, value: string) {
    setValues((current) => {
      const next = { ...current, [name]: value }
      const queue = [name]
      const cleared = new Set<string>()
      while (queue.length > 0) {
        const source = queue.shift()
        if (!source) break
        for (const field of definition.fields) {
          if (field.filterBy?.field === source && !cleared.has(field.name)) {
            next[field.name] = ''
            cleared.add(field.name)
            queue.push(field.name)
          }
          if (field.locationParent && source === 'type' && !cleared.has(field.name)) {
            next[field.name] = ''
            cleared.add(field.name)
          }
        }
      }
      return next
    })
  }

  function choices(field: CatalogField): Option[] {
    const list = options[field.name] ?? []
    const related = record?.[relationKey(field)]
    if (related && typeof related === 'object' && 'id' in related && 'name' in related) {
      const current = related as Option
      if (!list.some((item) => item.id === current.id)) return [current, ...list]
    }
    const currentValue = values[field.name]
    if (field.places && currentValue && !list.some((item) => String(item.id) === currentValue)) {
      return [{ id: currentValue, name: currentValue }, ...list]
    }
    return list
  }

  async function onSubmit(event: FormEvent) {
    event.preventDefault()
    setPending(true)
    setError(null)

    const local: Record<string, string> = {}
    for (const field of definition.fields) {
      if (!visible(field) || field.readOnly || (field.hideOnCreate && !editing)) continue
      if (!field.required) continue
      const value = values[field.name] ?? ''
      if (value.trim() === '') {
        const label = field.label.toLowerCase()
        local[field.name] = field.kind === 'select' || field.kind === 'status' || Boolean(field.source) || Boolean(field.places)
          ? `Select ${label === 'status' ? 'Active or Inactive' : `a ${label}`}.`
          : `Enter a ${label}.`
      }
    }
    if (Object.keys(local).length) {
      const failed = validationError(local)
      setError(failed)
      reportFormError(failed)
      setPending(false)
      return
    }

    try {
      await ensureCsrf()
      const body = JSON.stringify(payloadFrom(definition.fields, values))
      if (editing) {
        await api(`/api/v1/${catalog}/${id}`, { method: 'PUT', body })
        toast.success(`${labelOf(definition.singular)} updated.`)
        navigate(`/${catalog}/${id}?view=1`)
      } else {
        const created = await api<{ data: { id: number } }>(`/api/v1/${catalog}`, { method: 'POST', body })
        toast.success(`${labelOf(definition.singular)} created.`)
        navigate(`/${catalog}/${created.data.id}?view=1`)
      }
    } catch (caught) {
      setError(caught)
      reportFormError(caught, `${labelOf(definition.singular)} could not be saved.`)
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
      await api(`/api/v1/${catalog}/${id}`, { method: 'DELETE' })
      toast.success(`${labelOf(definition.singular)} deleted.`)
      navigate(`/${catalog}`)
    } catch (caught) {
      const message = caught instanceof ApiError ? (fieldError(caught, 'record') ?? caught.message) : 'Delete failed.'
      toast.error(message)
    }
  }

  function shown(field: CatalogField): string {
    if (field.source || field.locationParent) {
      const related = record?.[relationKey(field)]
      if (related && typeof related === 'object' && 'name' in related) return String((related as Option).name)
    }
    if (field.places) return values[field.name] || '—'
    if (field.options) return field.options.find((option) => option.value === values[field.name])?.label ?? '—'
    if (field.kind === 'status') return values[field.name] === 'inactive' ? 'Inactive' : 'Active'
    if (field.kind === 'boolean') return values[field.name] === 'true' ? 'Yes' : 'No'
    if (field.kind === 'date') return formatDate(values[field.name])
    return values[field.name] || '—'
  }

  function visible(field: CatalogField): boolean {
    if (field.hideOnCreate && !editing) return false
    if (field.locationParent && !LOCATION_PARENTS[values.type ?? '']) return false
    return true
  }

  const groups = [
    {
      title: 'Classification',
      description: catalog === 'locations' ? 'Select the state, then the city for this location.' : catalog === 'product-types' ? 'Choose the category, subcategory, and brand. The model is typed on this product.' : 'Related records come first. Each following list uses the choice above it.',
      fields: definition.fields.filter((field) => visible(field) && fieldBucket(field) === 'classification'),
    },
    {
      title: 'Details',
      description: catalog === 'product-types' && !editing ? 'A product number is assigned when you save. The model is stored with this product.' : catalog === 'locations' ? 'The full address and the alias used everywhere this location appears.' : 'The name and the other information stored on this record.',
      fields: definition.fields.filter((field) => visible(field) && fieldBucket(field) === 'details'),
    },
    {
      title: 'Availability',
      description: 'Inactive records stay in history and drop out of new dropdowns.',
      fields: definition.fields.filter((field) => visible(field) && fieldBucket(field) === 'status'),
    },
  ].filter((group) => group.fields.length > 0)

  const heading = viewing
    ? values.name || values.contract_number || labelOf(definition.singular)
    : editing
      ? `Edit ${definition.singular}`
      : `New ${definition.singular}`

  if (editing && !record) {
    return (
      <FormPage title={heading} description={`Loading this ${definition.singular}.`}>
        <p className="text-sm text-muted">Loading…</p>
      </FormPage>
    )
  }

  return (
    <FormPage title={heading} description={viewing ? `Saved ${definition.singular}. Use Edit to change it.` : 'Fill each section, then save. Required fields are marked.'}>
      <PageActionBar
        backTo={`/${catalog}`}
        viewTo={editing && !viewing ? `/${catalog}/${id}?view=1` : undefined}
        editTo={viewing && editable ? `/${catalog}/${id}` : undefined}
        canView={editing && !viewing}
        canEdit={viewing && editable}
        canDelete={editing && can(`${definition.permission}.delete`) && !record?.is_system}
        confirmingDelete={confirmingDelete}
        onDelete={() => void remove()}
        onCancelDelete={() => setConfirmingDelete(false)}
      />
      {confirmingDelete && <div className="mb-4"><Note tone="danger">If this {definition.singular} is still used, set its status to Inactive instead of deleting it.</Note></div>}
      {viewing ? (
        <div className="space-y-4">
          {record?.is_system && <Note>This is a built-in status. It stays active and cannot be deleted.</Note>}
          {groups.map((group) => (
            <FormCard key={group.title}>
              <FormSection title={group.title}>
                <DetailList items={group.fields.map((field) => ({ label: fieldLabel(field, values), value: shown(field) }))} />
              </FormSection>
            </FormCard>
          ))}
          <FormCard>
            <FormSection title="Record history">
              <DetailList items={[
                { label: 'Added by', value: personName(record?.creator) },
                { label: 'Added at', value: formatDateTime(record?.created_at ? String(record.created_at) : null) },
                { label: 'Updated by', value: personName(record?.updater) },
                { label: 'Updated at', value: formatDateTime(record?.updated_at ? String(record.updated_at) : null) },
              ]} />
            </FormSection>
          </FormCard>
        </div>
      ) : (
        <form className="space-y-4" onSubmit={(event) => void onSubmit(event)} noValidate>
          <FormAlert error={error} />
          {record?.is_system && <Note>This is a built-in status. It stays active and cannot be deleted.</Note>}
          {groups.map((group) => (
            <FormCard key={group.title}>
              <FormSection title={group.title} description={group.description}>
                <FormGrid>
                  {group.fields.map((field) => renderField(field))}
                </FormGrid>
              </FormSection>
            </FormCard>
          ))}
          <FormActions
            primary={editable ? <Button className="w-full sm:w-auto" type="submit" disabled={pending}>{pending ? 'Saving…' : 'Save'}</Button> : undefined}
            secondary={<Button className="w-full sm:w-auto" type="button" variant="secondary" onClick={() => navigate(`/${catalog}`)}>Cancel</Button>}
          />
        </form>
      )}
    </FormPage>
  )

  function renderField(field: CatalogField) {
    const parentType = field.locationParent ? LOCATION_PARENTS[values.type ?? ''] : null
    const label = parentType ? `Parent ${parentType}` : field.label
    const locked = !editable || field.readOnly || (field.name === 'is_active' && record?.is_system)
    const wide = field.kind === 'textarea' || field.kind === 'boolean' || field.name === 'description' || field.name === 'address'
    const parentMissing = Boolean(field.filterBy && !values[field.filterBy.field])
    const placeholder = parentMissing ? `Select ${field.filterBy?.field.replace(/_id$/, '').replaceAll('-', ' ')} first` : `Select ${label.toLowerCase()}`
    return (
      <Field key={field.name} wide={wide} label={field.kind === 'boolean' ? undefined : label} htmlFor={field.name} required={field.required} error={fieldError(error, field.name)}>
        {field.kind === 'boolean' ? (
          <CheckField label={label} checked={values[field.name] === 'true'} disabled={locked} onChange={(event) => changeField(field.name, event.target.checked ? 'true' : 'false')} />
        ) : field.kind === 'textarea' ? (
          <Textarea id={field.name} rows={3} value={values[field.name] ?? ''} disabled={locked} placeholder={field.label} onChange={(event) => changeField(field.name, event.target.value)} />
        ) : field.source || field.locationParent || field.places ? (
          <ComboBox
            id={field.name}
            required={field.required}
            value={values[field.name] ?? ''}
            options={choices(field)}
            disabled={locked || parentMissing || (field.locationParent && !parentType)}
            placeholder={placeholder}
            allowCustom={field.allowCustom}
            searchHint={field.places === 'city' ? 'Type a city if it is not in the list.' : field.places === 'state' ? 'Type a state if it is not in the list.' : undefined}
            onChange={(value) => changeField(field.name, value)}
          />
        ) : field.kind === 'select' || field.kind === 'status' ? (
          <ComboBox
            id={field.name}
            value={values[field.name] ?? ''}
            required={field.required}
            disabled={locked}
            allowClear={!field.required || field.kind === 'select'}
            placeholder={field.kind === 'status' ? 'Select status' : `Select ${label.toLowerCase()}`}
            options={
              field.kind === 'status'
                ? [
                    { id: 'active', name: 'Active' },
                    { id: 'inactive', name: 'Inactive' },
                  ]
                : (field.options ?? []).map((option) => ({ id: option.value, name: option.label }))
            }
            onChange={(next) => changeField(field.name, next)}
          />
        ) : field.kind === 'date' ? (
          <DatePicker
            id={field.name}
            value={values[field.name] ?? ''}
            required={field.required}
            disabled={locked}
            onChange={(next) => changeField(field.name, next)}
          />
        ) : (
          <Input
            id={field.name}
            type={field.kind === 'number' ? 'number' : field.kind === 'email' ? 'email' : 'text'}
            value={values[field.name] ?? ''}
            required={field.required}
            readOnly={field.readOnly}
            disabled={locked && !field.readOnly}
            placeholder={field.readOnly ? 'Assigned when you save' : field.label}
            onChange={(event) => changeField(field.name, event.target.value)}
          />
        )}
      </Field>
    )
  }
}

function fieldLabel(field: CatalogField, values: Record<string, string>): string {
  const parentType = field.locationParent ? LOCATION_PARENTS[values.type ?? ''] : null
  return parentType ? `Parent ${parentType}` : field.label
}
