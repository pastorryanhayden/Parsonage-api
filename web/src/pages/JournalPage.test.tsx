import { afterEach, describe, expect, it, vi } from 'vitest'
import { screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'

import { App } from '@/App'
import type { JournalEntry } from '@/lib/types'
import { haydens, mockApi, renderApp, ryan, signedIn } from '@/test/utils'

afterEach(() => vi.unstubAllGlobals())

const snowDay: JournalEntry = {
  id: 7,
  entry_date: '2026-12-04',
  body: 'Snow day! Sledding at the park.',
  author: { membership_id: 11, name: 'Amanda', color: '#D6336C' },
  can_edit: true,
  photos: [{ id: 3, width: 2048, height: 1536, url: '/api/journal-photos/3/full?signature=a', thumb_url: '/api/journal-photos/3/thumb?signature=b' }],
  created_at: null,
  updated_at: null,
}

describe('journal', () => {
  it('shows entries with who wrote them and their photos', async () => {
    signedIn()
    mockApi({
      'GET /me': () => ryan,
      'GET /household': () => haydens,
      'GET /journal': () => ({ entries: [snowDay], next_before: null }),
    })
    renderApp(<App />, { route: '/journal' })

    expect(await screen.findByText('Snow day! Sledding at the park.')).toBeInTheDocument()
    expect(screen.getByText('Amanda')).toBeInTheDocument()
    expect(screen.getByText('Fri, Dec 4')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Open photo' }).querySelector('img')).toHaveAttribute('src', snowDay.photos[0].thumb_url)
  })

  it('opens straight to a new entry and sends words and photos together', async () => {
    signedIn()
    const { calls } = mockApi({
      'GET /me': () => ryan,
      'GET /household': () => haydens,
      'GET /journal': () => ({ entries: [], next_before: null }),
      'POST /journal': () => snowDay,
    })
    renderApp(<App />, { route: '/journal/new' })

    await userEvent.type(await screen.findByRole('textbox', { name: 'Entry' }), 'Tree is up')
    const photo = new File(['jpeg'], 'tree.jpg', { type: 'image/jpeg' })
    await userEvent.upload(screen.getByTestId('photo-input'), photo)
    await userEvent.click(screen.getByRole('button', { name: 'Save entry' }))

    await waitFor(() => expect(calls.find((c) => c.method === 'POST')).toBeDefined())
    const form = calls.find((c) => c.method === 'POST')!.body as FormData
    expect(form.get('body')).toBe('Tree is up')
    expect(form.getAll('photos[]')).toHaveLength(1)
    expect((form.get('photos[]') as File).name).toBe('tree.jpg')
    expect(form.get('entry_date')).toMatch(/^\d{4}-\d{2}-\d{2}$/)
    expect(calls.find((c) => c.method === 'POST')!.headers['Content-Type']).toBeUndefined()
  })
})
