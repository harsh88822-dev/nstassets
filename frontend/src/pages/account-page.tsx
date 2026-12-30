import { useState } from 'react'
import type { FormEvent } from 'react'
import { toast } from 'sonner'
import { Button, Field, FormAlert, FormCard, FormPage, FormSection, Input } from '@/components/ui'
import { api, ensureCsrf, fieldError, reportFormError, validationError } from '@/lib/api'
import { useAuth } from '@/lib/auth'

export function AccountPage() {
  const { user, refresh } = useAuth()
  const [name, setName] = useState(user?.name ?? '')
  const [phone, setPhone] = useState(user?.phone ?? '')
  const [current, setCurrent] = useState('')
  const [password, setPassword] = useState('')
  const [confirmation, setConfirmation] = useState('')
  const [profileError, setProfileError] = useState<unknown>(null)
  const [passwordError, setPasswordError] = useState<unknown>(null)
  const [profilePending, setProfilePending] = useState(false)
  const [passwordPending, setPasswordPending] = useState(false)

  async function saveProfile(event: FormEvent) {
    event.preventDefault()
    setProfileError(null)
    setProfilePending(true)
    if (!name.trim()) {
      const failed = validationError({ name: 'Enter a name.' })
      setProfileError(failed)
      reportFormError(failed)
      setProfilePending(false)
      return
    }
    try {
      await ensureCsrf()
      await api('/api/v1/auth/profile', { method: 'PUT', body: JSON.stringify({ name: name.trim(), phone: phone.trim() || null }) })
      await refresh()
      toast.success('Profile updated.')
    } catch (caught) {
      setProfileError(caught)
      reportFormError(caught, 'Profile could not be updated.')
    } finally {
      setProfilePending(false)
    }
  }

  async function savePassword(event: FormEvent) {
    event.preventDefault()
    setPasswordError(null)
    setPasswordPending(true)
    const local: Record<string, string> = {}
    if (!current) local.current_password = 'Enter your current password.'
    if (!password) local.password = 'Enter a new password.'
    else if (password.length < 8) local.password = 'Use at least 8 characters for the password.'
    if (password && password !== confirmation) local.password = 'The password confirmation does not match.'
    if (Object.keys(local).length) {
      const failed = validationError(local)
      setPasswordError(failed)
      reportFormError(failed)
      setPasswordPending(false)
      return
    }
    try {
      await ensureCsrf()
      await api('/api/v1/auth/password', {
        method: 'PUT',
        body: JSON.stringify({ current_password: current, password, password_confirmation: confirmation }),
      })
      setCurrent('')
      setPassword('')
      setConfirmation('')
      toast.success('Password updated.')
    } catch (caught) {
      setPasswordError(caught)
      reportFormError(caught, 'Password could not be updated.')
    } finally {
      setPasswordPending(false)
    }
  }

  return (
    <FormPage title="Account" description={user?.email ?? ''}>
      <div className="grid gap-4 lg:grid-cols-2">
        <form onSubmit={(event) => void saveProfile(event)} noValidate>
          <FormCard>
            <FormSection title="Profile" description="This name is shown in the header and on records you update.">
              <div className="space-y-3">
                <FormAlert error={profileError} />
                <div className="grid grid-cols-1 items-start gap-x-3 gap-y-2.5 sm:grid-cols-2">
                  <Field label="Name" htmlFor="name" required error={fieldError(profileError, 'name')}>
                    <Input id="name" value={name} onChange={(event) => setName(event.target.value)} required />
                  </Field>
                  <Field label="Phone" htmlFor="phone" error={fieldError(profileError, 'phone')}>
                    <Input id="phone" value={phone} onChange={(event) => setPhone(event.target.value)} />
                  </Field>
                </div>
                <Button className="w-full sm:w-auto" type="submit" disabled={profilePending}>
                  {profilePending ? 'Saving…' : 'Save profile'}
                </Button>
              </div>
            </FormSection>
          </FormCard>
        </form>
        <form onSubmit={(event) => void savePassword(event)} noValidate>
          <FormCard>
            <FormSection title="Password" description="Use your current password to set a new one.">
              <div className="space-y-3">
                <FormAlert error={passwordError} />
                <div className="grid grid-cols-1 items-start gap-x-3 gap-y-2.5 sm:grid-cols-2">
                  <Field label="Current password" htmlFor="current" required error={fieldError(passwordError, 'current_password')}>
                    <Input id="current" type="password" autoComplete="current-password" value={current} onChange={(event) => setCurrent(event.target.value)} required />
                  </Field>
                  <Field label="New password" htmlFor="password" required error={fieldError(passwordError, 'password')}>
                    <Input id="password" type="password" autoComplete="new-password" value={password} onChange={(event) => setPassword(event.target.value)} required />
                  </Field>
                  <Field label="Confirm password" htmlFor="confirmation" required error={fieldError(passwordError, 'password_confirmation')}>
                    <Input id="confirmation" type="password" autoComplete="new-password" value={confirmation} onChange={(event) => setConfirmation(event.target.value)} required />
                  </Field>
                </div>
                <Button className="w-full sm:w-auto" type="submit" disabled={passwordPending}>
                  {passwordPending ? 'Saving…' : 'Change password'}
                </Button>
              </div>
            </FormSection>
          </FormCard>
        </form>
      </div>
    </FormPage>
  )
}
