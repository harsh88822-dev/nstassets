import { createContext, useContext, useEffect, useMemo, useState } from 'react'
import type { ReactNode } from 'react'
import { api, ensureCsrf } from '@/lib/api'

export type AuthUser = {
  id: number
  name: string
  email: string
  phone: string | null
  access_scope: string
  is_active: boolean
  must_change_password: boolean
  roles: { id: number; name: string; slug: string }[]
  permissions: string[]
  is_super_admin: boolean
}

type AuthContextValue = {
  user: AuthUser | null
  ready: boolean
  login: (email: string, password: string) => Promise<void>
  logout: () => Promise<void>
  refresh: () => Promise<void>
  can: (permission: string) => boolean
}

const AuthContext = createContext<AuthContextValue | null>(null)

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<AuthUser | null>(null)
  const [ready, setReady] = useState(false)

  async function refresh() {
    const response = await api<{ data: AuthUser }>('/api/v1/auth/me')
    setUser(response.data)
  }

  useEffect(() => {
    api<{ data: AuthUser }>('/api/v1/auth/me')
      .then((response) => setUser(response.data))
      .catch(() => setUser(null))
      .finally(() => setReady(true))
  }, [])

  const value = useMemo<AuthContextValue>(
    () => ({
      user,
      ready,
      async login(email, password) {
        await ensureCsrf()
        const response = await api<{ data: AuthUser }>('/api/v1/auth/login', {
          method: 'POST',
          body: JSON.stringify({ email, password }),
        })
        setUser(response.data)
      },
      async logout() {
        await ensureCsrf()
        await api('/api/v1/auth/logout', { method: 'POST' })
        setUser(null)
      },
      refresh,
      can(permission) {
        if (!user) return false
        if (user.is_super_admin) return true
        return user.permissions.includes(permission)
      },
    }),
    [user, ready],
  )

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}

export function useAuth(): AuthContextValue {
  const context = useContext(AuthContext)
  if (!context) {
    throw new Error('useAuth must be used within AuthProvider')
  }
  return context
}
