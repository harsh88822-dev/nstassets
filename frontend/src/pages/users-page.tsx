import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import { useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { toast } from 'sonner'
import { PageActionBar } from '@/components/action-bar'
import { inactiveRowClass, RecordList, RowActions, StatusPill } from '@/components/record-list'
import { Button, CheckField, ComboBox, DetailList, Field, FieldError, FormActions, FormAlert, FormCard, FormGrid, FormPage, FormSection, Input, Note } from '@/components/ui'
import { ApiError, api, ensureCsrf, fieldError, reportFormError, validationError } from '@/lib/api'
import { useAuth } from '@/lib/auth'
import type { AuthUser } from '@/lib/auth'

type UserRow = {
  id: number
  name: string
  email: string
  is_active: boolean
  access_scope: string
  roles: { name: string }[]
}

type Page = {
  data: UserRow[]
  meta: { current_page: number; last_page: number; total: number }
}

const scopes = [
  { value: 'global', label: 'Global access' },
  { value: 'location', label: 'Location restricted' },
  { value: 'project', label: 'Project restricted' },
  { value: 'location_and_project', label: 'Location and project' },
]

export function UsersPage() {
  const { can, user } = useAuth()
  const actorId = user?.id
  const [page, setPage] = useState(1)
  const [query, setQuery] = useState('')
  const [result, setResult] = useState<Page | null>(null)
  const [reloadKey, setReloadKey] = useState(0)

  useEffect(() => {
    const params = new URLSearchParams({ page: String(page) })
    if (query.trim()) params.set('search', query.trim())
    let cancelled = false
    setResult(null)
    api<Page>(`/api/v1/users?${params.toString()}`)
      .then((response) => {
        if (!cancelled) setResult(response)
      })
      .catch(() => {
        if (!cancelled) toast.error('Users could not be loaded.')
      })
    return () => {
      cancelled = true
    }
  }, [page, query, reloadKey])

  async function remove(id: number) {
    try {
      await ensureCsrf()
      await api(`/api/v1/users/${id}`, { method: 'DELETE' })
      toast.success('User deleted.')
      setReloadKey((value) => value + 1)
    } catch (caught) {
      toast.error(caught instanceof ApiError ? (fieldError(caught, 'user') ?? caught.message) : 'Delete failed.')
    }
  }

  return (
    <RecordList
      title="Users"
      summary={result ? `${result.meta.total} people` : 'Loading…'}
      query={query}
      onQueryChange={(value) => {
        setPage(1)
        setQuery(value)
      }}
      searchPlaceholder="Search name or email"
      addTo={can('users.create') ? '/users/new' : undefined}
      addLabel="New user"
      loading={!result}
      empty="No users match this search."
      rows={result?.data ?? []}
      page={page}
      lastPage={result?.meta.last_page ?? 1}
      onPage={setPage}
      columns={[
        { key: 'name', label: 'Name', value: (row) => row.name },
        { key: 'email', label: 'Email', value: (row) => row.email },
        { key: 'roles', label: 'Role', value: (row) => row.roles.map((role) => role.name).join(', ') || '—' },
        { key: 'access', label: 'Access', value: (row) => scopes.find((item) => item.value === row.access_scope)?.label ?? row.access_scope },
        { key: 'status', label: 'Status', value: (row) => <StatusPill value={row.is_active ? 'Active' : 'Inactive'} /> },
      ]}
      rowClassName={(row) => (!row.is_active ? inactiveRowClass : undefined)}
      actions={(row) => (
        <RowActions
          viewTo={`/users/${row.id}?view=1`}
          editTo={`/users/${row.id}`}
          canEdit={can('users.edit')}
          canDelete={can('users.delete') && actorId !== row.id}
          onDelete={() => remove(row.id)}
        />
      )}
    />
  )
}

export function UserFormPage() {
  const { id } = useParams()
  const navigate = useNavigate()
  const [params] = useSearchParams()
  const { user: actor, can } = useAuth()
  const editing = Boolean(id)
  const viewing = editing && params.get('view') === '1'
  const [confirmingDelete, setConfirmingDelete] = useState(false)
  const [roles, setRoles] = useState<{ id: number; name: string; slug: string }[]>([])
  const [name, setName] = useState('')
  const [email, setEmail] = useState('')
  const [phone, setPhone] = useState('')
  const [password, setPassword] = useState('')
  const [confirmation, setConfirmation] = useState('')
  const [roleId, setRoleId] = useState('')
  const [scope, setScope] = useState('global')
  const [active, setActive] = useState(true)
  const [locations, setLocations] = useState<{ id: number; name: string }[]>([])
  const [projects, setProjects] = useState<{ id: number; name: string }[]>([])
  const [locationIds, setLocationIds] = useState<number[]>([])
  const [projectIds, setProjectIds] = useState<number[]>([])
  const [error, setError] = useState<unknown>(null)
  const [pending, setPending] = useState(false)
  const [loaded, setLoaded] = useState(!editing)
  const needsLocations = scope === 'location' || scope === 'location_and_project'
  const needsProjects = scope === 'project' || scope === 'location_and_project'

  useEffect(() => {
    api<{ data: { id: number; name: string; slug: string }[] }>('/api/v1/roles')
      .then((response) => {
        const available = actor?.is_super_admin ? response.data : response.data.filter((role) => role.slug !== 'super-admin')
        setRoles(available)
        if (!editing) setRoleId(String(available.find((role) => role.slug === 'viewer')?.id ?? available[0]?.id ?? ''))
      })
      .catch(() => toast.error('Roles could not be loaded.'))
  }, [actor?.is_super_admin, editing])

  useEffect(() => {
    if (!id) {
      setLoaded(true)
      return
    }
    setLoaded(false)
    api<{ data: AuthUser & { location_ids?: number[]; project_ids?: number[] } }>(`/api/v1/users/${id}`)
      .then((response) => {
        setName(response.data.name)
        setEmail(response.data.email)
        setPhone(response.data.phone ?? '')
        setRoleId(String(response.data.roles[0]?.id ?? ''))
        setScope(response.data.access_scope)
        setActive(response.data.is_active)
        setLocationIds(response.data.location_ids ?? [])
        setProjectIds(response.data.project_ids ?? [])
        setLoaded(true)
      })
      .catch(() => toast.error('This user could not be loaded.'))
  }, [id])

  useEffect(() => {
    if (!needsLocations) return
    api<{ data: { id: number; name: string }[] }>('/api/v1/locations?dropdown=1')
      .then((response) => setLocations(response.data))
      .catch(() => toast.error('Locations could not be loaded.'))
  }, [needsLocations])

  useEffect(() => {
    if (!needsProjects) return
    api<{ data: { id: number; name: string }[] }>('/api/v1/projects?dropdown=1')
      .then((response) => setProjects(response.data))
      .catch(() => toast.error('Projects could not be loaded.'))
  }, [needsProjects])

  function toggleId(ids: number[], id: number, setIds: (value: number[]) => void) {
    setIds(ids.includes(id) ? ids.filter((value) => value !== id) : [...ids, id])
  }

  async function onSubmit(event: FormEvent) {
    event.preventDefault()
    setPending(true)
    setError(null)

    const local: Record<string, string> = {}
    if (!name.trim()) local.name = 'Enter a name.'
    if (!email.trim()) local.email = 'Enter an email address.'
    else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.trim())) local.email = 'Enter a valid email address.'
    if (!editing && !password) local.password = 'Enter a password.'
    if (password && password.length < 8) local.password = 'Use at least 8 characters for the password.'
    if (password && password !== confirmation) local.password = 'The password confirmation does not match.'
    if (!roleId) local.role_ids = 'Select a role.'
    if (needsLocations && locationIds.length === 0) local.location_ids = 'Select at least one location.'
    if (needsProjects && projectIds.length === 0) local.project_ids = 'Select at least one project.'
    if (Object.keys(local).length) {
      const failed = validationError(local)
      setError(failed)
      reportFormError(failed)
      setPending(false)
      return
    }

    const payload: Record<string, unknown> = {
      name: name.trim(),
      email: email.trim(),
      phone: phone.trim() || null,
      access_scope: scope,
      is_active: active,
      role_ids: [Number(roleId)],
      location_ids: needsLocations ? locationIds : [],
      project_ids: needsProjects ? projectIds : [],
    }
    if (password) {
      payload.password = password
      payload.password_confirmation = confirmation
    }
    try {
      await ensureCsrf()
      if (editing) {
        await api(`/api/v1/users/${id}`, { method: 'PUT', body: JSON.stringify(payload) })
        toast.success('User updated.')
        navigate(`/users/${id}?view=1`)
      } else {
        const created = await api<{ data: { id: number } }>('/api/v1/users', { method: 'POST', body: JSON.stringify(payload) })
        toast.success('User created.')
        navigate(`/users/${created.data.id}?view=1`)
      }
    } catch (caught) {
      setError(caught)
      reportFormError(caught, 'User could not be saved.')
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
      await api(`/api/v1/users/${id}`, { method: 'DELETE' })
      toast.success('User deleted.')
      navigate('/users')
    } catch (caught) {
      toast.error(caught instanceof ApiError ? (fieldError(caught, 'user') ?? fieldError(caught, 'role_ids') ?? caught.message) : 'Delete failed.')
    }
  }

  const roleName = roles.find((role) => String(role.id) === roleId)?.name ?? '—'
  const scopeLabel = scopes.find((item) => item.value === scope)?.label ?? scope
  const locationNames = locations.filter((item) => locationIds.includes(item.id)).map((item) => item.name).join(', ')
  const projectNames = projects.filter((item) => projectIds.includes(item.id)).map((item) => item.name).join(', ')

  if (!loaded) {
    return (
      <FormPage title="User" description="Loading this account.">
        <p className="text-sm text-muted">Loading…</p>
      </FormPage>
    )
  }

  return (
    <FormPage title={viewing ? name || 'User' : editing ? 'Edit user' : 'New user'} description={viewing ? 'Saved account. Use Edit to change the role or access.' : 'Set the account first, then choose what this person can see.'}>
      <PageActionBar
        backTo="/users"
        viewTo={editing && !viewing ? `/users/${id}?view=1` : undefined}
        editTo={viewing && can('users.edit') ? `/users/${id}` : undefined}
        canView={editing && !viewing}
        canEdit={viewing && can('users.edit')}
        canDelete={editing && can('users.delete') && actor?.id !== Number(id)}
        confirmingDelete={confirmingDelete}
        onDelete={() => void remove()}
        onCancelDelete={() => setConfirmingDelete(false)}
      />
      {confirmingDelete && <div className="mb-4"><Note tone="danger">Deleting this user stops their sign-in. Their history stays in the activity log.</Note></div>}
      {viewing ? (
        <div className="space-y-3">
          <FormCard>
            <FormSection title="Account">
              <DetailList items={[
                { label: 'Name', value: name },
                { label: 'Email', value: email },
                { label: 'Phone', value: phone || '—' },
                { label: 'Status', value: active ? 'Active' : 'Inactive' },
              ]} />
            </FormSection>
          </FormCard>
          <FormCard>
            <FormSection title="Access">
              <DetailList items={[
                { label: 'Role', value: roleName },
                { label: 'Access', value: scopeLabel },
                ...(needsLocations ? [{ label: 'Locations', value: locationNames || '—' }] : []),
                ...(needsProjects ? [{ label: 'Projects', value: projectNames || '—' }] : []),
              ]} />
            </FormSection>
          </FormCard>
        </div>
      ) : (
        <form className="space-y-3" onSubmit={(event) => void onSubmit(event)} noValidate>
          <FormAlert error={error} />
          <FormCard>
            <FormSection title="Account" description="Name and email are used to sign in. Leave the password blank when you are only changing access.">
              <FormGrid>
                <Field label="Name" htmlFor="name" required error={fieldError(error, 'name')}>
                  <Input id="name" value={name} placeholder="Full name" onChange={(event) => setName(event.target.value)} required />
                </Field>
                <Field label="Email" htmlFor="email" required error={fieldError(error, 'email')}>
                  <Input id="email" type="email" value={email} placeholder="name@company.com" onChange={(event) => setEmail(event.target.value)} required />
                </Field>
                <Field label="Phone" htmlFor="phone">
                  <Input id="phone" value={phone} placeholder="Optional" onChange={(event) => setPhone(event.target.value)} />
                </Field>
                <Field>
                  <CheckField label="Active" checked={active} onChange={(event) => setActive(event.target.checked)} />
                </Field>
                <Field label={editing ? 'New password' : 'Password'} htmlFor="password" required={!editing} error={fieldError(error, 'password')}>
                  <Input id="password" type="password" value={password} placeholder={editing ? 'Leave blank to keep the current password' : 'Password'} onChange={(event) => setPassword(event.target.value)} required={!editing} autoComplete="new-password" />
                </Field>
                <Field label="Confirm password" htmlFor="confirmation" required={!editing || password.length > 0}>
                  <Input id="confirmation" type="password" value={confirmation} placeholder="Repeat the password" onChange={(event) => setConfirmation(event.target.value)} required={!editing || password.length > 0} autoComplete="new-password" />
                </Field>
              </FormGrid>
            </FormSection>
          </FormCard>
          <FormCard>
            <FormSection title="Access" description="A restricted person only sees the locations or projects you tick.">
              <FormGrid>
                <Field label="Role" htmlFor="role" required error={fieldError(error, 'role_ids')}>
                  <ComboBox
                    id="role"
                    value={roleId}
                    required
                    allowClear={false}
                    placeholder="Select a role"
                    options={roles.map((role) => ({ id: role.id, name: role.name }))}
                    onChange={setRoleId}
                  />
                </Field>
                <Field label="Access" htmlFor="scope" required>
                  <ComboBox
                    id="scope"
                    value={scope}
                    required
                    allowClear={false}
                    placeholder="Select access"
                    options={scopes.map((item) => ({ id: item.value, name: item.label }))}
                    onChange={setScope}
                  />
                </Field>
                {needsLocations && (
                  <div className="sm:col-span-2 xl:col-span-4">
                    <AssignmentList label="Locations" options={locations} selected={locationIds} onToggle={(optionId) => toggleId(locationIds, optionId, setLocationIds)} error={fieldError(error, 'location_ids')} />
                  </div>
                )}
                {needsProjects && (
                  <div className="sm:col-span-2 xl:col-span-4">
                    <AssignmentList label="Projects" options={projects} selected={projectIds} onToggle={(optionId) => toggleId(projectIds, optionId, setProjectIds)} error={fieldError(error, 'project_ids')} />
                  </div>
                )}
              </FormGrid>
            </FormSection>
          </FormCard>
          <FormActions
            primary={<Button className="w-full sm:w-auto" type="submit" disabled={pending}>{pending ? 'Saving…' : 'Save user'}</Button>}
            secondary={<Button className="w-full sm:w-auto" type="button" variant="secondary" onClick={() => navigate('/users')}>Cancel</Button>}
          />
        </form>
      )}
    </FormPage>
  )
}

function AssignmentList({
  label,
  options,
  selected,
  onToggle,
  error,
}: {
  label: string
  options: { id: number; name: string }[]
  selected: number[]
  onToggle: (id: number) => void
  error?: string
}) {
  return (
    <div className="mt-3" data-field-error={error ? 'true' : undefined}>
      <p className="mb-1.5 text-sm font-medium text-ink">{label}</p>
      <div className={`max-h-48 space-y-1 overflow-auto rounded-lg border bg-paper p-2 ${error ? 'border-danger' : 'border-line'}`}>
        {options.length === 0 && <p className="px-1 py-2 text-sm text-muted">No active records yet.</p>}
        {options.map((option) => (
          <label key={option.id} className="flex min-h-10 items-center gap-3 rounded-md px-2 text-sm text-ink hover:bg-card">
            <input type="checkbox" className="size-4 accent-ink" checked={selected.includes(option.id)} onChange={() => onToggle(option.id)} />
            {option.name}
          </label>
        ))}
      </div>
      <FieldError message={error} />
    </div>
  )
}
