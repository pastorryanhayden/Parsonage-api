// Shapes returned by the Parsonage API (see app/Http/Resources in the Laravel app).

export type Role = 'owner' | 'adult' | 'teen' | 'kid'

export interface UserMembership {
  id: number
  role: Role
  color: string | null
  household: { id: number; name: string }
}

export interface User {
  id: number
  name: string
  email: string | null
  email_verified: boolean
  /** Can sign in with email and password. */
  has_password: boolean
  /** Has signed in with Apple. */
  has_apple: boolean
  two_factor_enabled: boolean
  memberships: UserMembership[]
}

/** What /auth/login answers: a signed-in token, or a two-factor challenge to answer with a code. */
export type PasswordSignIn = { token: string; user: User } | { two_factor: true; challenge: string; expires_in: number }

export interface TwoFactorSetup {
  secret: string
  otpauth_url: string
  qr_svg: string
}

export interface Member {
  id: number
  household_id: number
  name: string
  role: Role
  color: string | null
  has_login: boolean
}

export interface Store {
  id: number
  name: string
  sort: number
  walk_from: 'front' | 'back'
}

export interface Section {
  id: number
  name: string
  sort: number
}

export interface Household {
  id: number
  name: string
  timezone: string
  members: Member[]
  stores: Store[]
  sections: Section[]
}

export interface GroceryItem {
  id: number
  name: string
  default_store_id: number | null
  section_id: number | null
  is_staple: boolean
  aliases: string[]
}

export type ListItemStatus = 'needed' | 'pantry_check' | 'in_cart'

export interface ListItemRecipe {
  id: number
  name: string
  note: string | null
}

export interface ListItem {
  id: number
  list_id: number
  list_name?: string
  grocery_item: GroceryItem
  /** Where it was checked off; null while it's still needed. */
  store_id: number | null
  qty: number | string | null
  unit: string | null
  note: string | null
  /** The planned recipes that put it on the list, with each recipe's wording for it. */
  recipes?: ListItemRecipe[]
  status: ListItemStatus
  source: string
  added_by: string | null
  checked_by: string | null
  checked_at: string | null
  updated_at: string | null
}

export type ListKind = 'groceries' | 'person' | 'event' | 'other'

export interface GroceryList {
  id: number
  name: string
  kind: ListKind
  owner_membership_id: number | null
  archived_at: string | null
  items?: ListItem[]
}

export interface StoreRun {
  store: Store
  /** Always empty now: every item shows at every store. Kept for older app builds. */
  either: ListItem[]
  sections: { section: Section | null; items: ListItem[] }[]
  in_cart: ListItem[]
  remaining: number
}

export interface Ingredient {
  id: number
  grocery_item: GroceryItem
  qty: number | string | null
  unit: string | null
  note: string | null
}

export interface Recipe {
  id: number
  name: string
  kind: 'full' | 'quick'
  servings: number | null
  source_url: string | null
  notes: string | null
  tags: string[]
  ingredients?: Ingredient[]
}

export type MealSlot = 'breakfast' | 'lunch' | 'dinner'

/** meal: a recipe or free text. out: no meal at home (a party, eating out); text is an optional note. */
export type MealKind = 'meal' | 'out'

export interface MealPlanEntry {
  id: number
  date: string
  meal: MealSlot
  kind: MealKind
  recipe: { id: number; name: string; kind: 'full' | 'quick' } | null
  text: string | null
  servings: number | null
}

/** A calendar event at dinnertime, offered as a reason to mark the night out. */
export interface DinnerEvent {
  event_id: number
  title: string
  starts_at: string
}

export interface MealPlanDay {
  date: string
  weekday: string
  meals: MealPlanEntry[]
  dinner_events: DinnerEvent[]
}

export interface MealPlan {
  start: string
  end: string
  days: MealPlanDay[]
}

export interface BuildListResult {
  list_id: number
  meals: number
  nights_out: number
  added: number
  merged: number
  pantry_check: number
  skipped: number
  replaced: number
  summary: string
}

export type EventKind = 'event' | 'birthday' | 'anniversary'

/** One day's showing of an event, with repeats already expanded by the API. */
export interface Occurrence {
  id: string
  event_id: number
  title: string
  /** The title without a leading "Noah: " that names family members; older servers leave it out. */
  display_title?: string
  /** Who the event is for, by name ("Darci and Addie"), or null for the whole family. */
  who?: string | null
  all_day: boolean
  date: string
  starts_at: string | null
  ends_at: string | null
  end_date: string
  location: string | null
  notes: string | null
  kind: EventKind
  repeats: boolean
  member_ids: number[]
  colors: string[]
  calendar: string | null
  read_only: boolean
}

export interface CalendarEvent {
  named_calendar_id?: number | null
  id: number
  title: string
  all_day: boolean
  start_date: string | null
  end_date: string | null
  starts_at: string | null
  ends_at: string | null
  rrule: string | null
  skipped_dates: string[]
  location: string | null
  notes: string | null
  kind: EventKind
  source: string
  member_ids?: number[]
  calendar?: string | null
  read_only: boolean
}

export interface WeekDay {
  date: string
  weekday: string
  events: Occurrence[]
  meals: MealPlanEntry[]
  dinner_events: DinnerEvent[]
}

export interface Week {
  start: string
  end: string
  timezone: string
  days: WeekDay[]
}

export interface NamedCalendar {
  id: number
  name: string
}

export interface CalendarImportResult extends NamedCalendar {
  added: number
  existing: number
}

export interface CalendarFeed {
  id: number
  member_id: number | null
  name: string
  include_meals: boolean
  url: string
  webcal_url: string
  created_at: string | null
}

export interface AssistantLink {
  id: number
  kind: 'claude' | 'alexa'
  name: string
  acts_as: string | null
  last_used_at: string | null
  created_at: string | null
  /** Only in the answer that made it: the private link is shown once. */
  url?: string
}

export interface CalendarSubscription {
  id: number
  name: string
  url: string
  member_id: number | null
  color: string | null
  last_synced_at: string | null
  last_error: string | null
  event_count?: number
}

export interface Invitation {
  code: string
  role: 'adult' | 'teen'
  expires_at: string
}

export interface JournalPhoto {
  id: number
  width: number
  height: number
  /** Signed links: they work in an <img> without the token, for a few hours. */
  url: string
  thumb_url: string
}

export interface JournalEntry {
  id: number
  entry_date: string
  body: string | null
  author: { membership_id: number | null; name: string | null; color: string | null }
  /** You wrote it, or you're a parent. */
  can_edit: boolean
  photos: JournalPhoto[]
  created_at: string | null
  updated_at: string | null
}

export interface JournalFeed {
  entries: JournalEntry[]
  next_before: number | null
}
