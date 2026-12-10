import { afterEach, describe, expect, it, vi } from 'vitest'
import { screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'

import { App } from '@/App'
import type { ListItem, StoreRun } from '@/lib/types'
import { haydens, mockApi, renderApp, ryan, signedIn } from '@/test/utils'

afterEach(() => vi.unstubAllGlobals())

function item(id: number, name: string, extra: Partial<ListItem> = {}): ListItem {
  return {
    id,
    list_id: 1,
    list_name: 'Groceries',
    grocery_item: { id: id + 100, name, default_store_id: 1, section_id: null, is_staple: false, aliases: [] },
    store_id: null,
    qty: null,
    unit: null,
    note: null,
    status: 'needed',
    source: 'web',
    added_by: 'Ryan',
    checked_by: null,
    checked_at: null,
    updated_at: null,
    ...extra,
  }
}

const walmartRun: StoreRun = {
  store: haydens.stores[0],
  either: [],
  sections: [
    {
      section: { id: 101, name: 'Dairy', sort: 2 },
      items: [
        item(1, 'Milk', { qty: '1', unit: 'gal' }),
        item(4, 'Cheese', {
          recipes: [
            { id: 7, name: 'Lasagna', note: 'mozzarella' },
            { id: 8, name: 'Tacos', note: null },
          ],
        }),
      ],
    },
    { section: { id: 100, name: 'Produce', sort: 1 }, items: [item(2, 'Onions', { list_name: 'Chili night' })] },
  ],
  in_cart: [],
  remaining: 3,
}

function setup() {
  signedIn()
  return mockApi({
    'GET /me': () => ryan,
    'GET /household': () => haydens,
    'GET /lists': () => [{ id: 1, name: 'Groceries', kind: 'groceries', owner_membership_id: null, archived_at: null }],
    'GET /pantry-check': () => [],
    'GET /stores/:id/run': () => walmartRun,
    'PATCH /list-items/:id': (call) => ({ ...item(1, 'Milk'), ...(call.body as object) }),
    'PATCH /grocery-items/:id': (call) => ({ id: 103, name: 'Bananas', ...(call.body as object) }),
    'POST /lists/:id/items': (call) => ({ ...item(9, 'Bananas'), ...(call.body as object) }),
  })
}

describe('groceries', () => {
  it('shows the store run in walking order with its sections', async () => {
    setup()
    renderApp(<App />, { route: '/groceries' })

    expect(await screen.findByText('Dairy')).toBeInTheDocument()
    const headings = screen.getAllByRole('heading', { level: 2 }).map((h) => h.textContent)
    expect(headings).toEqual(['Dairy', 'Produce'])
    expect(screen.getByText(/3 to get · in Walmart order, back to front/)).toBeInTheDocument()
    expect(screen.getByText('I’m at')).toBeInTheDocument()
    expect(screen.getByText('Chili night')).toBeInTheDocument()
  })

  it('says which recipes an item is for and links to them', async () => {
    setup()
    renderApp(<App />, { route: '/groceries' })

    const lasagna = await screen.findByRole('link', { name: 'Lasagna' })
    expect(lasagna).toHaveAttribute('href', '/recipes/7')
    expect(screen.getByRole('link', { name: 'Tacos' })).toHaveAttribute('href', '/recipes/8')
    expect(lasagna.closest('span')?.parentElement).toHaveTextContent('For Lasagna (mozzarella), Tacos')
  })

  it('puts an item in the cart at the store you’re in', async () => {
    const { calls } = setup()
    renderApp(<App />, { route: '/groceries' })

    await userEvent.click(await screen.findByRole('checkbox', { name: /Milk/ }))

    await waitFor(() => expect(calls.find((c) => c.method === 'PATCH' && c.path === '/list-items/1')).toBeTruthy())
    const patch = calls.find((c) => c.path === '/list-items/1')!
    expect(patch.body).toEqual({ status: 'in_cart', store_id: 1 })
    expect(patch.headers['X-Household-Id']).toBe('5')
  })

  it('adds to the whole list without picking a store', async () => {
    const { calls } = setup()
    renderApp(<App />, { route: '/groceries?store=2' })

    await screen.findByText('Dairy')
    await userEvent.type(screen.getByPlaceholderText('Add to Groceries'), 'Bananas{Enter}')

    await waitFor(() => expect(calls.find((c) => c.method === 'POST' && c.path === '/lists/1/items')).toBeTruthy())
    expect(calls.find((c) => c.path === '/lists/1/items')!.body).toEqual({ name: 'Bananas' })
    expect(screen.queryByText(/Which store/)).not.toBeInTheDocument()
  })
})
