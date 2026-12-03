import { useAuth } from '@/lib/auth'
import type { Member } from '@/lib/types'
import { today } from '@/lib/dates'
import { useHousehold } from './queries'

/** The current family, you in it, and what you're allowed to change. */
export function useFamily() {
  const { user, householdId } = useAuth()
  const household = useHousehold(householdId !== null)
  const membershipId = user?.memberships.find((m) => m.household.id === householdId)?.id ?? null
  const members = household.data?.members ?? []
  const me: Member | null = members.find((m) => m.id === membershipId) ?? null
  const role = me?.role ?? user?.memberships.find((m) => m.id === membershipId)?.role ?? 'kid'
  const timezone = household.data?.timezone ?? 'America/Chicago'

  return {
    household: household.data ?? null,
    query: household,
    members,
    stores: household.data?.stores ?? [],
    sections: household.data?.sections ?? [],
    me,
    canManage: role === 'owner' || role === 'adult',
    timezone,
    today: today(timezone),
    memberById: (id: number | null | undefined) => members.find((m) => m.id === id) ?? null,
  }
}
