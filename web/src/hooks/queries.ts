// React Query hooks for every Parsonage resource. Mutations invalidate the
// views they affect, so the week, the store runs and the lists stay in step.

import { useInfiniteQuery, useMutation, useQuery, useQueryClient, type QueryKey } from '@tanstack/react-query'

import { api, apiData } from '@/lib/api'
import type {
  BuildListResult,
  CalendarEvent,
  CalendarImportResult,
  NamedCalendar,
  AssistantLink,
  CalendarFeed,
  CalendarSubscription,
  GroceryItem,
  GroceryList,
  Household,
  Invitation,
  JournalEntry,
  JournalFeed,
  ListItem,
  MealPlan,
  MealKind,
  MealPlanEntry,
  MealSlot,
  Member,
  Occurrence,
  Recipe,
  Section,
  Store,
  StoreRun,
  Week,
} from '@/lib/types'

export const keys = {
  household: ['household'] as const,
  week: (start: string, days: number, memberId?: number | null) => ['week', start, days, memberId ?? null] as const,
  events: (start: string, end: string, memberId?: number | null) => ['events', start, end, memberId ?? null] as const,
  event: (id: number) => ['event', id] as const,
  mealPlan: (start: string, days: number) => ['meal-plan', start, days] as const,
  recipes: (search?: string) => ['recipes', search ?? ''] as const,
  recipe: (id: number) => ['recipe', id] as const,
  lists: (archived = false) => ['lists', archived] as const,
  list: (id: number) => ['list', id] as const,
  run: (storeId: number) => ['run', storeId] as const,
  pantry: ['pantry-check'] as const,
  groceryItems: (search: string) => ['grocery-items', search] as const,
  namedCalendars: ['named-calendars'] as const,
  feeds: ['calendar-feeds'] as const,
  assistants: ['assistant-links'] as const,
  subscriptions: ['calendar-subscriptions'] as const,
}

function useInvalidate() {
  const qc = useQueryClient()
  return (...prefixes: string[]) =>
    Promise.all(prefixes.map((p) => qc.invalidateQueries({ queryKey: [p] as QueryKey })))
}

// ---------- Family ----------

export function useHousehold(enabled = true) {
  return useQuery({ queryKey: keys.household, queryFn: () => apiData<Household>('/household'), enabled })
}

export function useCreateHousehold() {
  return useMutation({
    mutationFn: (body: { name: string; your_name?: string; timezone?: string }) =>
      api<{ household: Household; membership: Member }>('/households', { method: 'POST', body, noHousehold: true }),
  })
}

export function useAcceptInvitation() {
  return useMutation({
    mutationFn: ({ code, name }: { code: string; name?: string }) =>
      api<{ household: Household; membership: Member }>(`/invitations/${encodeURIComponent(code.trim())}/accept`, {
        method: 'POST',
        body: name ? { name } : {},
        noHousehold: true,
      }),
  })
}

export function useUpdateHousehold() {
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: (body: { name?: string; timezone?: string }) =>
      apiData<Household>('/household', { method: 'PATCH', body }),
    onSuccess: () => invalidate('household', 'week', 'events'),
  })
}

export function useCreateInvitation() {
  return useMutation({
    mutationFn: (role: 'adult' | 'teen') => api<Invitation>('/invitations', { method: 'POST', body: { role } }),
  })
}

export function useSaveMember() {
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: ({ id, ...body }: { id?: number; name?: string; color?: string | null; role?: Member['role'] }) =>
      id
        ? apiData<Member>(`/members/${id}`, { method: 'PATCH', body })
        : apiData<Member>('/members', { method: 'POST', body }),
    onSuccess: () => invalidate('household', 'week', 'events'),
  })
}

export function useDeleteMember() {
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: (id: number) => api(`/members/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidate('household', 'week', 'events'),
  })
}

export function useSaveStore() {
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: ({ id, ...body }: { id?: number; name?: string; walk_from?: Store['walk_from'] }) =>
      id
        ? apiData<Store>(`/stores/${id}`, { method: 'PATCH', body })
        : apiData<Store>('/stores', { method: 'POST', body }),
    onSuccess: () => invalidate('household', 'run'),
  })
}

export function useDeleteStore() {
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: (id: number) => api(`/stores/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidate('household', 'run', 'list'),
  })
}

export function useSaveSection() {
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: ({ id, name }: { id?: number; name: string }) =>
      id
        ? apiData<Section>(`/sections/${id}`, { method: 'PATCH', body: { name } })
        : apiData<Section>('/sections', { method: 'POST', body: { name } }),
    onSuccess: () => invalidate('household', 'run'),
  })
}

export function useDeleteSection() {
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: (id: number) => api(`/sections/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidate('household', 'run'),
  })
}

export function useReorderSections() {
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: (ids: number[]) => apiData<Section[]>('/sections/reorder', { method: 'POST', body: { ids } }),
    onSuccess: () => invalidate('household', 'run'),
  })
}

// ---------- Week and calendar ----------

export function useWeek(start: string, days = 7, memberId?: number | null) {
  return useQuery({
    queryKey: keys.week(start, days, memberId),
    queryFn: () => api<Week>('/week', { query: { start, days, member_id: memberId } }),
  })
}

export function useEvents(start: string, end: string, memberId?: number | null, calendarId?: number | null) {
  return useQuery({
    queryKey: [...keys.events(start, end, memberId), calendarId ?? null],
    queryFn: () => api<Occurrence[]>('/events', { query: { start, end, member_id: memberId, named_calendar_id: calendarId } }),
  })
}

export function useEvent(id: number | null) {
  return useQuery({
    queryKey: keys.event(id ?? 0),
    queryFn: () => apiData<CalendarEvent>(`/events/${id}`),
    enabled: id !== null,
  })
}

export interface EventInput {
  title: string
  all_day: boolean
  start_date?: string | null
  end_date?: string | null
  starts_at?: string | null
  ends_at?: string | null
  rrule?: string | null
  location?: string | null
  notes?: string | null
  kind?: CalendarEvent['kind']
  member_ids?: number[]
  named_calendar_id?: number | null
}

export function useSaveEvent() {
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: ({ id, ...body }: EventInput & { id?: number }) =>
      id
        ? apiData<CalendarEvent>(`/events/${id}`, { method: 'PATCH', body })
        : apiData<CalendarEvent>('/events', { method: 'POST', body }),
    onSuccess: () => invalidate('events', 'week', 'event'),
  })
}

export function useDeleteEvent() {
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: ({ id, date, following }: { id: number; date?: string; following?: boolean }) =>
      api(`/events/${id}`, { method: 'DELETE', query: { date, following: following ? 1 : undefined } }),
    onSuccess: () => invalidate('events', 'week', 'event'),
  })
}

export function useNamedCalendars() {
  return useQuery({ queryKey: keys.namedCalendars, queryFn: () => apiData<NamedCalendar[]>('/named-calendars') })
}

export function useCreateNamedCalendar() {
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: (name: string) => apiData<NamedCalendar>('/named-calendars', { method: 'POST', body: { name } }),
    onSuccess: () => invalidate('named-calendars'),
  })
}

export function useImportCalendars() {
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: (body: { name?: string; url?: string; ics?: string }) =>
      apiData<CalendarImportResult[]>('/named-calendars/import', { method: 'POST', body }),
    onSuccess: () => invalidate('named-calendars', 'events', 'week'),
  })
}

export function useFeeds() {
  return useQuery({ queryKey: keys.feeds, queryFn: () => apiData<CalendarFeed[]>('/calendar-feeds') })
}

export function useCreateFeed() {
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: (body: { member_id?: number | null; include_meals?: boolean; named_calendar_id?: number }) =>
      apiData<CalendarFeed>('/calendar-feeds', { method: 'POST', body }),
    onSuccess: () => invalidate('calendar-feeds'),
  })
}

export function useRevokeFeed() {
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: (id: number) => api(`/calendar-feeds/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidate('calendar-feeds'),
  })
}

export function useAssistantLinks() {
  return useQuery({ queryKey: keys.assistants, queryFn: () => apiData<AssistantLink[]>('/assistant-links') })
}

export function useCreateAssistantLink() {
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: (body: { kind: AssistantLink['kind']; name?: string }) =>
      apiData<AssistantLink>('/assistant-links', { method: 'POST', body }),
    onSuccess: () => invalidate('assistant-links'),
  })
}

export function useRevokeAssistantLink() {
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: (id: number) => api(`/assistant-links/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidate('assistant-links'),
  })
}

export function useSubscriptions() {
  return useQuery({
    queryKey: keys.subscriptions,
    queryFn: () => apiData<CalendarSubscription[]>('/calendar-subscriptions'),
  })
}

export function useCreateSubscription() {
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: (body: { name: string; url: string; member_id?: number | null; color?: string | null }) =>
      api<CalendarSubscription & { synced: unknown }>('/calendar-subscriptions', { method: 'POST', body }),
    onSuccess: () => invalidate('calendar-subscriptions', 'events', 'week'),
  })
}

export function useUpdateSubscription() {
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: ({ id, ...body }: { id: number; name?: string; member_id?: number | null; color?: string | null }) =>
      apiData<CalendarSubscription>(`/calendar-subscriptions/${id}`, { method: 'PATCH', body }),
    onSuccess: () => invalidate('calendar-subscriptions', 'events', 'week'),
  })
}

export function useSyncSubscription() {
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: (id: number) => api<{ synced: unknown }>(`/calendar-subscriptions/${id}/sync`, { method: 'POST' }),
    onSettled: () => invalidate('calendar-subscriptions', 'events', 'week'),
  })
}

export function useDeleteSubscription() {
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: (id: number) => api(`/calendar-subscriptions/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidate('calendar-subscriptions', 'events', 'week'),
  })
}

// ---------- Meals ----------

export function useMealPlan(start: string, days = 7) {
  return useQuery({
    queryKey: keys.mealPlan(start, days),
    queryFn: () => api<MealPlan>('/meal-plan', { query: { start, days } }),
  })
}

export function useSetMeal() {
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: ({
      date,
      ...body
    }: {
      date: string
      meal?: MealSlot
      kind?: MealKind
      recipe_id?: number | null
      text?: string | null
      servings?: number | null
    }) =>
      apiData<MealPlanEntry>(`/meal-plan/${date}`, { method: 'PUT', body }),
    onSuccess: () => invalidate('meal-plan', 'week'),
  })
}

export function useClearMeal() {
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: ({ date, meal = 'dinner' }: { date: string; meal?: MealSlot }) =>
      api(`/meal-plan/${date}`, { method: 'DELETE', query: { meal } }),
    onSuccess: () => invalidate('meal-plan', 'week'),
  })
}

export function useBuildList() {
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: (body: { start: string; end?: string }) =>
      api<BuildListResult>('/meal-plan/build-list', { method: 'POST', body }),
    onSuccess: () => invalidate('run', 'list', 'lists', 'pantry-check'),
  })
}

export function useRecipes(search?: string) {
  return useQuery({
    queryKey: keys.recipes(search),
    queryFn: () => apiData<Recipe[]>('/recipes', { query: { search } }),
  })
}

export function useRecipe(id: number | null) {
  return useQuery({
    queryKey: keys.recipe(id ?? 0),
    queryFn: () => apiData<Recipe>(`/recipes/${id}`),
    enabled: id !== null,
  })
}

export interface RecipeInput {
  name: string
  kind: 'full' | 'quick'
  servings: number | null
  source_url: string | null
  notes: string | null
  tags: string[]
  ingredients: { name: string; qty: number | null; unit: string | null; note: string | null }[]
}

export function useSaveRecipe() {
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: ({ id, ...body }: RecipeInput & { id?: number }) =>
      id
        ? apiData<Recipe>(`/recipes/${id}`, { method: 'PATCH', body })
        : apiData<Recipe>('/recipes', { method: 'POST', body }),
    onSuccess: () => invalidate('recipes', 'recipe', 'meal-plan', 'week'),
  })
}

export function useDeleteRecipe() {
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: (id: number) => api(`/recipes/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidate('recipes', 'meal-plan', 'week'),
  })
}

// ---------- Groceries and lists ----------

export function useStoreRun(storeId: number | null) {
  return useQuery({
    queryKey: keys.run(storeId ?? 0),
    queryFn: () => api<StoreRun>(`/stores/${storeId}/run`),
    enabled: storeId !== null,
  })
}

export function useFinishRun() {
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: (storeId: number) => api<{ cleared: number }>(`/stores/${storeId}/run/finish`, { method: 'POST' }),
    onSuccess: () => invalidate('run', 'list'),
  })
}

export function usePantryCheck() {
  return useQuery({ queryKey: keys.pantry, queryFn: () => apiData<ListItem[]>('/pantry-check') })
}

export function useLists(archived = false) {
  return useQuery({
    queryKey: keys.lists(archived),
    queryFn: () => apiData<GroceryList[]>('/lists', { query: { archived: archived || undefined } }),
  })
}

export function useList(id: number | null) {
  return useQuery({
    queryKey: keys.list(id ?? 0),
    queryFn: () => apiData<GroceryList>(`/lists/${id}`),
    enabled: id !== null,
  })
}

export function useSaveList() {
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: ({ id, ...body }: { id?: number; name?: string; kind?: GroceryList['kind']; archived?: boolean; owner_membership_id?: number | null }) =>
      id
        ? apiData<GroceryList>(`/lists/${id}`, { method: 'PATCH', body })
        : apiData<GroceryList>('/lists', { method: 'POST', body }),
    onSuccess: () => invalidate('lists', 'list', 'run'),
  })
}

export function useDeleteList() {
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: (id: number) => api(`/lists/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidate('lists', 'run', 'pantry-check'),
  })
}

export function useAddItem() {
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: ({ listId, ...body }: { listId: number; name?: string; grocery_item_id?: number; store_id?: number | null; qty?: number | null; unit?: string | null; note?: string | null }) =>
      api<{ data: ListItem; already_on_list?: boolean }>(`/lists/${listId}/items`, { method: 'POST', body }),
    onSuccess: () => invalidate('run', 'list'),
  })
}

export function useUpdateItem() {
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: ({ id, ...body }: { id: number; status?: ListItem['status']; store_id?: number | null; qty?: number | null; unit?: string | null; note?: string | null; remember_store?: boolean }) =>
      apiData<ListItem>(`/list-items/${id}`, { method: 'PATCH', body }),
    onSuccess: () => invalidate('run', 'list', 'pantry-check'),
  })
}

export function useDeleteItem() {
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: (id: number) => api(`/list-items/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidate('run', 'list', 'pantry-check'),
  })
}

export function useGroceryItemSearch(search: string) {
  return useQuery({
    queryKey: keys.groceryItems(search),
    queryFn: () => apiData<GroceryItem[]>('/grocery-items', { query: { search } }),
    enabled: search.trim().length > 0,
    staleTime: 30_000,
  })
}

export function useUpdateGroceryItem() {
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: ({ id, ...body }: { id: number; default_store_id?: number | null; section_id?: number | null; is_staple?: boolean; name?: string }) =>
      apiData<GroceryItem>(`/grocery-items/${id}`, { method: 'PATCH', body }),
    onSuccess: () => invalidate('run', 'list', 'grocery-items', 'pantry-check'),
  })
}

// ---------- Journal ----------

export function useJournal() {
  return useInfiniteQuery({
    queryKey: ['journal'],
    queryFn: ({ pageParam }) => api<JournalFeed>('/journal', { query: { before: pageParam } }),
    initialPageParam: null as number | null,
    getNextPageParam: (last) => last.next_before,
  })
}

/** Words, photos or both. Photos go up as multipart form data. */
export function useAddJournalEntry() {
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: ({ body, entry_date, photos }: { body: string; entry_date: string; photos: File[] }) => {
      const form = new FormData()
      if (body.trim()) form.append('body', body.trim())
      form.append('entry_date', entry_date)
      photos.forEach((photo) => form.append('photos[]', photo))
      return api<JournalEntry>('/journal', { method: 'POST', body: form })
    },
    onSuccess: () => invalidate('journal'),
  })
}

export function useUpdateJournalEntry() {
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: ({ id, ...body }: { id: number; body?: string | null; entry_date?: string }) =>
      api<JournalEntry>(`/journal/${id}`, { method: 'PATCH', body }),
    onSuccess: () => invalidate('journal'),
  })
}

export function useDeleteJournalEntry() {
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: (id: number) => api(`/journal/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidate('journal'),
  })
}

export function useDeleteJournalPhoto() {
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: (id: number) => api(`/journal-photos/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidate('journal'),
  })
}
