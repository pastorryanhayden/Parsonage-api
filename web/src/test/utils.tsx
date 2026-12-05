import type { ReactNode } from 'react'
import { render } from '@testing-library/react'
import { MemoryRouter } from 'react-router'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { vi } from 'vitest'

import { AuthProvider } from '@/lib/auth'
import type { Household, User } from '@/lib/types'

export interface Call {
  method: string
  path: string
  url: URL
  headers: Record<string, string>
  body: unknown
}

type Handler = (call: Call) => unknown | Response

/**
 * Stubs fetch with routes like 'GET /me' or 'PATCH /list-items/:id'.
 * A handler returns the JSON body, or a Response for other statuses.
 */
export function mockApi(routes: Record<string, Handler>) {
  const calls: Call[] = []
  const fetchMock = vi.fn(async (input: RequestInfo | URL, init?: RequestInit) => {
    const url = new URL(String(input), 'http://localhost')
    const method = (init?.method ?? 'GET').toUpperCase()
    const path = url.pathname.replace(/^\/api/, '')
    const call: Call = {
      method,
      path,
      url,
      headers: (init?.headers ?? {}) as Record<string, string>,
      body: init?.body instanceof FormData ? init.body : init?.body ? JSON.parse(String(init.body)) : undefined,
    }
    calls.push(call)

    for (const [route, handler] of Object.entries(routes)) {
      const [m, pattern] = route.split(' ')
      const re = new RegExp('^' + pattern.replace(/:[a-z]+/gi, '[^/]+') + '$')
      if (m === method && re.test(path)) {
        const result = handler(call)
        if (result instanceof Response) return result
        if (result === undefined) return new Response(null, { status: 204 })
        return new Response(JSON.stringify(result), { status: 200, headers: { 'Content-Type': 'application/json' } })
      }
    }
    return new Response(JSON.stringify({ message: `No mock for ${method} ${path}` }), { status: 404 })
  })
  vi.stubGlobal('fetch', fetchMock)
  return { calls, fetchMock }
}

export function json(body: unknown, status: number) {
  return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } })
}

export const ryan: User = {
  id: 1,
  name: 'Ryan',
  email: 'ryan@example.com',
  email_verified: true,
  has_password: false,
  has_apple: true,
  two_factor_enabled: false,
  memberships: [{ id: 10, role: 'owner', color: '#2F6FDE', household: { id: 5, name: 'The Haydens' } }],
}

export const haydens: Household = {
  id: 5,
  name: 'The Haydens',
  timezone: 'America/Chicago',
  members: [
    { id: 10, household_id: 5, name: 'Ryan', role: 'owner', color: '#2F6FDE', has_login: true },
    { id: 11, household_id: 5, name: 'Amanda', role: 'adult', color: '#D6336C', has_login: true },
    { id: 12, household_id: 5, name: 'Darci', role: 'kid', color: '#2B9348', has_login: false },
  ],
  stores: [
    { id: 1, name: 'Walmart', sort: 1, walk_from: 'back' },
    { id: 2, name: 'Aldi', sort: 2, walk_from: 'front' },
  ],
  sections: [
    { id: 100, name: 'Produce', sort: 1 },
    { id: 101, name: 'Dairy', sort: 2 },
  ],
}

export function signedIn() {
  localStorage.setItem('parsonage.token', '1|test-token')
  localStorage.setItem('parsonage.household', '5')
}

export function renderApp(ui: ReactNode, { route = '/' }: { route?: string } = {}) {
  const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false }, mutations: { retry: false } } })
  return render(
    <QueryClientProvider client={queryClient}>
      <MemoryRouter initialEntries={[route]}>
        <AuthProvider>{ui}</AuthProvider>
      </MemoryRouter>
    </QueryClientProvider>,
  )
}
