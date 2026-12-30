import { useState } from 'react'
import type { FormEvent, ReactNode } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { toast } from 'sonner'
import { Button, Field, FieldError, FormAlert, Input } from '@/components/ui'
import { ApiError, api, ensureCsrf, fieldError, reportFormError, validationError } from '@/lib/api'
import { useAuth } from '@/lib/auth'
import { validEmail } from '@/lib/validate'

function AuthCard({ title, children }: { title: string; children: ReactNode }) {
  return (
    <div className="flex min-h-screen items-center justify-center px-4 py-10">
      <div className="w-full max-w-md rounded-2xl border border-line bg-card p-6 shadow-sm sm:p-8">
        <img src={`${import.meta.env.BASE_URL}nst-logo.jpg`} alt="NST" className="mb-6 h-14 w-auto rounded-md bg-white" />
        <h1 className="text-2xl font-semibold tracking-tight text-ink">{title}</h1>
        <p className="mt-1 mb-6 text-sm text-muted">Central inventory for nst pvt. ltd.</p>
        {children}
      </div>
    </div>
  )
}

export function LoginPage() {
  const { login } = useAuth()
  const navigate = useNavigate()
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [error, setError] = useState<unknown>(null)
  const [pending, setPending] = useState(false)

  async function onSubmit(event: FormEvent) {
    event.preventDefault()
    setPending(true)
    setError(null)
    const local: Record<string, string> = {}
    if (!email.trim()) local.email = 'Enter your email address.'
    else if (!validEmail(email)) local.email = 'Enter a valid email address.'
    if (!password) local.password = 'Enter your password.'
    if (Object.keys(local).length) {
      const failed = validationError(local)
      setError(failed)
      reportFormError(failed)
      setPending(false)
      return
    }
    try {
      await login(email, password)
      navigate('/')
    } catch (caught) {
      setError(caught)
      reportFormError(caught, 'Sign in failed.')
    } finally {
      setPending(false)
    }
  }

  return (
    <AuthCard title="Sign in">
      <form className="space-y-3" onSubmit={(event) => void onSubmit(event)} noValidate>
        <FormAlert error={error} />
        <Field label="Email" htmlFor="email" required error={fieldError(error, 'email')}>
          <Input id="email" type="email" autoComplete="username" value={email} onChange={(event) => setEmail(event.target.value)} required />
        </Field>
        <Field label="Password" htmlFor="password" required error={fieldError(error, 'password')}>
          <Input id="password" type="password" autoComplete="current-password" value={password} onChange={(event) => setPassword(event.target.value)} required />
        </Field>
        {error instanceof ApiError && !fieldError(error, 'email') && !fieldError(error, 'password') && <FieldError message={error.message} />}
        <Button className="w-full" type="submit" disabled={pending}>
          {pending ? 'Signing in…' : 'Sign in'}
        </Button>
        <Link className="block text-center text-sm text-muted underline-offset-4 hover:text-ink hover:underline" to="/forgot-password">
          Forgot password
        </Link>
      </form>
    </AuthCard>
  )
}

export function ForgotPasswordPage() {
  const [email, setEmail] = useState('')
  const [pending, setPending] = useState(false)
  const [sent, setSent] = useState(false)
  const [error, setError] = useState<unknown>(null)

  async function onSubmit(event: FormEvent) {
    event.preventDefault()
    setPending(true)
    setError(null)
    const local: Record<string, string> = {}
    if (!email.trim()) local.email = 'Enter your email address.'
    else if (!validEmail(email)) local.email = 'Enter a valid email address.'
    if (Object.keys(local).length) {
      const failed = validationError(local)
      setError(failed)
      reportFormError(failed)
      setPending(false)
      return
    }
    try {
      await ensureCsrf()
      await api('/api/v1/auth/forgot-password', { method: 'POST', body: JSON.stringify({ email: email.trim() }) })
      setSent(true)
    } catch (caught) {
      setError(caught)
      reportFormError(caught, 'Could not send the reset email.')
    } finally {
      setPending(false)
    }
  }

  return (
    <AuthCard title="Reset password">
      {sent ? (
        <p className="text-sm leading-6 text-muted">If an account exists for that email, a reset link has been sent. Mail is written to the Laravel log in this environment.</p>
      ) : (
        <form className="space-y-3" onSubmit={(event) => void onSubmit(event)} noValidate>
          <FormAlert error={error} />
          <Field label="Email" htmlFor="email" required error={fieldError(error, 'email')}>
            <Input id="email" type="email" value={email} onChange={(event) => setEmail(event.target.value)} required />
          </Field>
          <Button className="w-full" type="submit" disabled={pending}>
            {pending ? 'Sending…' : 'Send reset link'}
          </Button>
        </form>
      )}
      <Link className="mt-4 block text-center text-sm text-muted underline-offset-4 hover:text-ink hover:underline" to="/login">
        Back to sign in
      </Link>
    </AuthCard>
  )
}

export function ResetPasswordPage() {
  const [params] = useSearchParams()
  const navigate = useNavigate()
  const [password, setPassword] = useState('')
  const [confirmation, setConfirmation] = useState('')
  const [error, setError] = useState<unknown>(null)
  const [pending, setPending] = useState(false)

  async function onSubmit(event: FormEvent) {
    event.preventDefault()
    setPending(true)
    setError(null)
    const local: Record<string, string> = {}
    if (!password) local.password = 'Enter a new password.'
    else if (password.length < 8) local.password = 'Use at least 8 characters for the password.'
    if (password && password !== confirmation) local.password_confirmation = 'The password confirmation does not match.'
    if (Object.keys(local).length) {
      const failed = validationError(local)
      setError(failed)
      reportFormError(failed)
      setPending(false)
      return
    }
    try {
      await ensureCsrf()
      await api('/api/v1/auth/reset-password', {
        method: 'POST',
        body: JSON.stringify({
          token: params.get('token'),
          email: params.get('email'),
          password,
          password_confirmation: confirmation,
        }),
      })
      toast.success('Password updated. Sign in with the new password.')
      navigate('/login')
    } catch (caught) {
      setError(caught)
      reportFormError(caught, 'Password could not be reset.')
    } finally {
      setPending(false)
    }
  }

  return (
    <AuthCard title="Choose a new password">
      <form className="space-y-3" onSubmit={(event) => void onSubmit(event)} noValidate>
        <FormAlert error={error} />
        <Field label="New password" htmlFor="password" required error={fieldError(error, 'password') ?? fieldError(error, 'email')}>
          <Input id="password" type="password" value={password} onChange={(event) => setPassword(event.target.value)} required />
        </Field>
        <Field label="Confirm password" htmlFor="confirmation" required error={fieldError(error, 'password_confirmation')}>
          <Input id="confirmation" type="password" value={confirmation} onChange={(event) => setConfirmation(event.target.value)} required />
        </Field>
        <Button className="w-full" type="submit" disabled={pending}>
          {pending ? 'Saving…' : 'Update password'}
        </Button>
      </form>
    </AuthCard>
  )
}
