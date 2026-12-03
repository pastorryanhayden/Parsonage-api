import type { DinnerEvent, MealPlanEntry, MealSlot } from '@/lib/types'
import { formatTime, wallTime } from '@/lib/dates'

export const MEAL_SLOTS: MealSlot[] = ['breakfast', 'lunch', 'dinner']

export const MEAL_NAMES: Record<MealSlot, string> = { breakfast: 'Breakfast', lunch: 'Lunch', dinner: 'Dinner' }

/** What a planned meal reads as: the recipe, the free text, or "Eating out" with its note. */
export function mealLabel(entry: MealPlanEntry | undefined): string | null {
  if (!entry) return null
  if (entry.kind === 'out') return entry.text ? `Out: ${entry.text}` : 'Eating out'
  return entry.recipe?.name ?? entry.text ?? null
}

export function mealFor(meals: MealPlanEntry[], slot: MealSlot): MealPlanEntry | undefined {
  return meals.find((m) => m.meal === slot)
}

/** "Christmas party at 6 PM" */
export function dinnerEventLabel(event: DinnerEvent): string {
  return `${event.title} at ${formatTime(wallTime(event.starts_at))}`
}
