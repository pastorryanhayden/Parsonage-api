import { Link, NavLink, Outlet } from 'react-router'
import { BookOpen, CalendarDays, ChevronDown, Home, LogOut, ShieldCheck, ShoppingCart, Users, UtensilsCrossed } from 'lucide-react'

import { useAuth } from '@/lib/auth'
import { cn } from '@/lib/utils'
import { useFamily } from '@/hooks/useFamily'
import { Button } from '@/components/ui/button'
import {
  DropdownMenu,
  DropdownMenuCheckboxItem,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu'

const NAV = [
  { to: '/', label: 'Week', icon: Home, end: true },
  { to: '/calendar', label: 'Calendar', icon: CalendarDays },
  { to: '/meals', label: 'Meals', icon: UtensilsCrossed },
  { to: '/groceries', label: 'Groceries', icon: ShoppingCart },
  { to: '/journal', label: 'Journal', icon: BookOpen },
  { to: '/family', label: 'Family', icon: Users },
]

export function AppShell() {
  const { user, householdId, switchHousehold, signOut } = useAuth()
  const { household } = useFamily()
  const familyName = household?.name ?? user?.memberships.find((m) => m.household.id === householdId)?.household.name

  return (
    <div className="flex min-h-dvh flex-col md:flex-row">
      <aside className="bg-muted/30 hidden w-56 shrink-0 flex-col border-r p-3 md:flex">
        <div className="mb-4 px-2 pt-1 text-lg font-semibold tracking-tight">Parsonage</div>
        <nav className="flex flex-col gap-1">
          {NAV.map((item) => (
            <NavLink
              key={item.to}
              to={item.to}
              end={item.end}
              className={({ isActive }) =>
                cn(
                  'flex items-center gap-2 rounded-md px-2 py-2 text-sm font-medium transition-colors',
                  isActive ? 'bg-accent text-accent-foreground' : 'text-muted-foreground hover:bg-accent/60',
                )
              }
            >
              <item.icon className="size-4" />
              {item.label}
            </NavLink>
          ))}
        </nav>
      </aside>

      <div className="flex min-w-0 flex-1 flex-col">
        <header className="bg-background/95 supports-[backdrop-filter]:bg-background/80 sticky top-0 z-30 flex h-14 items-center justify-between gap-2 border-b px-4 backdrop-blur">
          <DropdownMenu>
            <DropdownMenuTrigger asChild>
              <Button variant="ghost" className="-ml-2 px-2 text-base font-semibold">
                {familyName ?? 'Parsonage'}
                <ChevronDown className="text-muted-foreground" />
              </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start" className="w-56">
              <DropdownMenuLabel className="text-muted-foreground text-xs font-normal">
                Signed in as {user?.name}
              </DropdownMenuLabel>
              {(user?.memberships.length ?? 0) > 1 && (
                <>
                  <DropdownMenuSeparator />
                  <DropdownMenuLabel>Families</DropdownMenuLabel>
                  {user!.memberships.map((m) => (
                    <DropdownMenuCheckboxItem
                      key={m.household.id}
                      checked={m.household.id === householdId}
                      onSelect={() => switchHousehold(m.household.id)}
                    >
                      {m.household.name}
                    </DropdownMenuCheckboxItem>
                  ))}
                </>
              )}
              <DropdownMenuSeparator />
              <DropdownMenuItem asChild>
                <Link to="/account">
                  <ShieldCheck />
                  Your account
                </Link>
              </DropdownMenuItem>
              <DropdownMenuItem onSelect={() => void signOut()}>
                <LogOut />
                Sign out
              </DropdownMenuItem>
            </DropdownMenuContent>
          </DropdownMenu>
        </header>

        <main className="mx-auto w-full max-w-5xl flex-1 px-4 pt-4 pb-24 md:pb-8">
          <Outlet />
        </main>
      </div>

      <nav className="bg-background/95 supports-[backdrop-filter]:bg-background/80 fixed inset-x-0 bottom-0 z-30 grid grid-cols-6 border-t pb-[env(safe-area-inset-bottom)] backdrop-blur md:hidden">
        {NAV.map((item) => (
          <NavLink
            key={item.to}
            to={item.to}
            end={item.end}
            className={({ isActive }) =>
              cn(
                'flex flex-col items-center gap-0.5 py-2 text-[11px] font-medium',
                isActive ? 'text-foreground' : 'text-muted-foreground',
              )
            }
          >
            <item.icon className="size-5" />
            {item.label}
          </NavLink>
        ))}
      </nav>
    </div>
  )
}
