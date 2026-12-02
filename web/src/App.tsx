import { Navigate, Route, Routes, useLocation } from 'react-router'

import { useAuth } from '@/lib/auth'
import { AppShell } from '@/components/AppShell'
import { FullPageSpinner } from '@/components/common'
import { SignInPage } from '@/pages/SignInPage'
import { WelcomePage } from '@/pages/WelcomePage'
import { WeekPage } from '@/pages/WeekPage'
import { MealsPage } from '@/pages/MealsPage'
import { RecipesPage } from '@/pages/RecipesPage'
import { RecipeEditPage } from '@/pages/RecipeEditPage'
import { GroceriesPage } from '@/pages/GroceriesPage'
import { ListsPage } from '@/pages/ListsPage'
import { ListPage } from '@/pages/ListPage'
import { CalendarPage } from '@/pages/CalendarPage'
import { CalendarSettingsPage } from '@/pages/CalendarSettingsPage'
import { FamilyPage } from '@/pages/FamilyPage'

export function App() {
  const { status, user } = useAuth()
  const location = useLocation()

  if (status === 'loading') return <FullPageSpinner />

  if (status === 'signed-out') {
    return (
      <Routes>
        <Route path="/sign-in" element={<SignInPage />} />
        <Route path="*" element={<Navigate to="/sign-in" replace state={{ from: location.pathname }} />} />
      </Routes>
    )
  }

  if (!user?.memberships.length) {
    return (
      <Routes>
        <Route path="/welcome" element={<WelcomePage />} />
        <Route path="*" element={<Navigate to="/welcome" replace />} />
      </Routes>
    )
  }

  return (
    <Routes>
      <Route element={<AppShell />}>
        <Route index element={<WeekPage />} />
        <Route path="meals" element={<MealsPage />} />
        <Route path="recipes" element={<RecipesPage />} />
        <Route path="recipes/new" element={<RecipeEditPage />} />
        <Route path="recipes/:id" element={<RecipeEditPage />} />
        <Route path="groceries" element={<GroceriesPage />} />
        <Route path="lists" element={<ListsPage />} />
        <Route path="lists/:id" element={<ListPage />} />
        <Route path="calendar" element={<CalendarPage />} />
        <Route path="calendar/settings" element={<CalendarSettingsPage />} />
        <Route path="family" element={<FamilyPage />} />
      </Route>
      <Route path="/welcome" element={<WelcomePage />} />
      <Route path="/sign-in" element={<Navigate to="/" replace />} />
      <Route path="*" element={<Navigate to="/" replace />} />
    </Routes>
  )
}
