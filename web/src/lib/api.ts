// A small fetch wrapper for the Parsonage API: adds the Sanctum token and the
// family (X-Household-Id), and turns Laravel's errors into ApiError.

const TOKEN_KEY = 'parsonage.token'
const HOUSEHOLD_KEY = 'parsonage.household'

export const API_BASE = (import.meta.env.VITE_API_URL ?? '').replace(/\/$/, '') + '/api'

function read(key: string): string | null {
  try {
    return localStorage.getItem(key)
  } catch {
    return null
  }
}

function write(key: string, value: string | null) {
  try {
    if (value === null) localStorage.removeItem(key)
    else localStorage.setItem(key, value)
  } catch {
    // Private mode: stay signed in for this tab only.
  }
}

export const session = {
  token: () => read(TOKEN_KEY),
  setToken: (token: string | null) => write(TOKEN_KEY, token),
  householdId: () => {
    const v = read(HOUSEHOLD_KEY)
    return v ? Number(v) : null
  },
  setHouseholdId: (id: number | null) => write(HOUSEHOLD_KEY, id === null ? null : String(id)),
}

export class ApiError extends Error {
  status: number
  errors: Record<string, string[]>

  constructor(status: number, message: string, errors: Record<string, string[]> = {}) {
    super(message)
    this.name = 'ApiError'
    this.status = status
    this.errors = errors
  }

  /** The first message for a field, for showing under an input. */
  field(name: string): string | undefined {
    return this.errors[name]?.[0]
  }
}

type Query = Record<string, string | number | boolean | null | undefined>

export interface RequestOptions {
  method?: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE'
  body?: unknown
  query?: Query
  /** Leave out the X-Household-Id header (signing in, starting or joining a family). */
  noHousehold?: boolean
}

let onUnauthorized: (() => void) | null = null

/** Called when the API says the token is no good, so the app can sign out. */
export function setUnauthorizedHandler(handler: (() => void) | null) {
  onUnauthorized = handler
}

export function buildUrl(path: string, query?: Query): string {
  const params = new URLSearchParams()
  for (const [k, v] of Object.entries(query ?? {})) {
    if (v === null || v === undefined || v === '') continue
    params.set(k, typeof v === 'boolean' ? (v ? '1' : '0') : String(v))
  }
  const qs = params.toString()
  return `${API_BASE}${path.startsWith('/') ? path : `/${path}`}${qs ? `?${qs}` : ''}`
}

export async function api<T = unknown>(path: string, options: RequestOptions = {}): Promise<T> {
  const headers: Record<string, string> = { Accept: 'application/json' }
  const token = session.token()
  if (token) headers.Authorization = `Bearer ${token}`
  const householdId = session.householdId()
  if (householdId && !options.noHousehold) headers['X-Household-Id'] = String(householdId)
  // FormData (photo uploads) sets its own multipart Content-Type with the boundary.
  const isForm = typeof FormData !== 'undefined' && options.body instanceof FormData
  if (options.body !== undefined && !isForm) headers['Content-Type'] = 'application/json'

  let response: Response
  try {
    response = await fetch(buildUrl(path, options.query), {
      method: options.method ?? 'GET',
      headers,
      body: options.body === undefined ? undefined : isForm ? (options.body as FormData) : JSON.stringify(options.body),
    })
  } catch {
    throw new ApiError(0, 'Can’t reach Parsonage right now. Check your connection.')
  }

  if (response.status === 204) return undefined as T

  const text = await response.text()
  let data: unknown = null
  if (text) {
    try {
      data = JSON.parse(text)
    } catch {
      data = null
    }
  }

  if (!response.ok) {
    const body = (data ?? {}) as { message?: string; errors?: Record<string, string[]> }
    if (response.status === 401 && token) onUnauthorized?.()
    throw new ApiError(response.status, body.message || `Something went wrong (${response.status}).`, body.errors ?? {})
  }

  return data as T
}

/**
 * A Laravel resource response. The API turns resource wrapping off
 * (JsonResource::withoutWrapping, which the iPhone app relies on), so records
 * and collections arrive bare, not inside { data }.
 */
export async function apiData<T>(path: string, options: RequestOptions = {}): Promise<T> {
  return api<T>(path, options)
}

export function errorMessage(error: unknown): string {
  if (error instanceof ApiError) {
    const first = Object.values(error.errors)[0]?.[0]
    return first ?? error.message
  }
  if (error instanceof Error) return error.message
  return 'Something went wrong.'
}
