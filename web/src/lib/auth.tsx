import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react'
import { useQueryClient } from '@tanstack/react-query'

import { api, apiData, session, setUnauthorizedHandler } from './api'
import type { PasswordSignIn, User } from './types'

interface AuthState {
  status: 'loading' | 'signed-out' | 'signed-in'
  user: User | null
  /** The family everything is scoped to (X-Household-Id). */
  householdId: number | null
  signInWithToken: (token: string) => Promise<User>
  completeAppleSignIn: (identityToken: string, name: string | null) => Promise<User>
  /** Email and password. Returns the challenge when a two-factor code is needed next. */
  signInWithPassword: (email: string, password: string) => Promise<{ challenge: string } | { user: User }>
  completeTwoFactor: (challenge: string, answer: { code: string } | { recovery_code: string }) => Promise<User>
  createAccount: (details: NewAccount) => Promise<User>
  /** Take a fresh user from an account-settings response. */
  setUser: (user: User) => void
  signOut: () => Promise<void>
  switchHousehold: (id: number) => void
  refreshUser: () => Promise<User | null>
}

export interface NewAccount {
  name: string
  email: string
  password: string
  password_confirmation: string
  invite_code?: string
}

const AuthContext = createContext<AuthState | null>(null)

function pickHousehold(user: User): number | null {
  const saved = session.householdId()
  if (saved && user.memberships.some((m) => m.household.id === saved)) return saved
  return user.memberships[0]?.household.id ?? null
}

export function AuthProvider({ children }: { children: ReactNode }) {
  const queryClient = useQueryClient()
  const [status, setStatus] = useState<AuthState['status']>(session.token() ? 'loading' : 'signed-out')
  const [user, setUser] = useState<User | null>(null)
  const [householdId, setHouseholdId] = useState<number | null>(session.householdId())

  const adopt = useCallback((next: User) => {
    const id = pickHousehold(next)
    session.setHouseholdId(id)
    setHouseholdId(id)
    setUser(next)
    setStatus('signed-in')
    return next
  }, [])

  const clear = useCallback(() => {
    session.setToken(null)
    session.setHouseholdId(null)
    setUser(null)
    setHouseholdId(null)
    setStatus('signed-out')
    queryClient.clear()
  }, [queryClient])

  const refreshUser = useCallback(async () => {
    if (!session.token()) return null
    const me = await apiData<User>('/me', { noHousehold: true })
    return adopt(me)
  }, [adopt])

  useEffect(() => {
    setUnauthorizedHandler(clear)
    return () => setUnauthorizedHandler(null)
  }, [clear])

  useEffect(() => {
    if (!session.token()) return
    refreshUser().catch(() => {
      // A 401 already signed us out; anything else (offline) leaves us signed out too.
      if (session.token() === null) return
      setStatus('signed-out')
    })
  }, [refreshUser])

  const signInWithToken = useCallback(
    async (token: string) => {
      session.setToken(token.trim())
      try {
        const me = await apiData<User>('/me', { noHousehold: true })
        return adopt(me)
      } catch (e) {
        session.setToken(null)
        throw e
      }
    },
    [adopt],
  )

  const completeAppleSignIn = useCallback(
    async (identityToken: string, name: string | null) => {
      const result = await api<{ token: string; user: User }>('/auth/apple', {
        method: 'POST',
        noHousehold: true,
        body: { identity_token: identityToken, name, device_name: deviceName() },
      })
      session.setToken(result.token)
      return adopt(result.user)
    },
    [adopt],
  )

  const signInWithPassword = useCallback(
    async (email: string, password: string) => {
      const result = await api<PasswordSignIn>('/auth/login', {
        method: 'POST',
        noHousehold: true,
        body: { email: email.trim(), password, device_name: deviceName() },
      })
      if ('two_factor' in result) return { challenge: result.challenge }
      session.setToken(result.token)
      return { user: adopt(result.user) }
    },
    [adopt],
  )

  const completeTwoFactor = useCallback(
    async (challenge: string, answer: { code: string } | { recovery_code: string }) => {
      const result = await api<{ token: string; user: User; recovery_codes_left?: number }>('/auth/two-factor', {
        method: 'POST',
        noHousehold: true,
        body: { challenge, ...answer },
      })
      session.setToken(result.token)
      return adopt(result.user)
    },
    [adopt],
  )

  const createAccount = useCallback(
    async (details: NewAccount) => {
      const result = await api<{ token: string; user: User }>('/auth/register', {
        method: 'POST',
        noHousehold: true,
        body: { ...details, email: details.email.trim(), invite_code: details.invite_code?.trim() || undefined, device_name: deviceName() },
      })
      session.setToken(result.token)
      return adopt(result.user)
    },
    [adopt],
  )

  const setUserFromResponse = useCallback((next: User) => void adopt(next), [adopt])

  const signOut = useCallback(async () => {
    try {
      await api('/auth/logout', { method: 'POST', noHousehold: true })
    } catch {
      // Signing out locally is what matters.
    }
    clear()
  }, [clear])

  const switchHousehold = useCallback(
    (id: number) => {
      session.setHouseholdId(id)
      setHouseholdId(id)
      queryClient.clear()
    },
    [queryClient],
  )

  const value = useMemo<AuthState>(
    () => ({
      status,
      user,
      householdId,
      signInWithToken,
      completeAppleSignIn,
      signInWithPassword,
      completeTwoFactor,
      createAccount,
      setUser: setUserFromResponse,
      signOut,
      switchHousehold,
      refreshUser,
    }),
    [
      status,
      user,
      householdId,
      signInWithToken,
      completeAppleSignIn,
      signInWithPassword,
      completeTwoFactor,
      createAccount,
      setUserFromResponse,
      signOut,
      switchHousehold,
      refreshUser,
    ],
  )

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}

// eslint-disable-next-line react-refresh/only-export-components
export function useAuth(): AuthState {
  const ctx = useContext(AuthContext)
  if (!ctx) throw new Error('useAuth must be inside AuthProvider')
  return ctx
}

function deviceName(): string {
  const ua = navigator.userAgent
  const browser = /Edg\//.test(ua) ? 'Edge' : /Chrome\//.test(ua) ? 'Chrome' : /Firefox\//.test(ua) ? 'Firefox' : /Safari\//.test(ua) ? 'Safari' : 'Browser'
  const platform = /iPhone|iPad/.test(ua) ? 'iPhone' : /Mac/.test(ua) ? 'Mac' : /Android/.test(ua) ? 'Android' : /Windows/.test(ua) ? 'Windows' : 'web'
  return `${browser} on ${platform}`
}
