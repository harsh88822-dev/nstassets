import {
  AlertTriangle,
  BarChart3,
  Building2,
  FileText,
  FolderKanban,
  ClipboardList,
  PackagePlus,
  Cloud,
  HardDrive,
  Layers,
  LayoutDashboard,
  ListChecks,
  LogOut,
  MapPin,
  Menu,
  Moon,
  Factory,
  History,
  PanelLeftClose,
  PanelLeftOpen,
  RefreshCw,
  Shapes,
  Sun,
  Tags,
  UserRound,
  Users,
  Contact,
  Coins,
  X,
} from 'lucide-react'
import type { LucideIcon } from 'lucide-react'
import { useEffect, useState } from 'react'
import { NavLink, Outlet, useLocation, useNavigate } from 'react-router-dom'
import { Button } from '@/components/ui'
import { api } from '@/lib/api'
import { useAuth } from '@/lib/auth'
import { cn } from '@/lib/utils'

type NavItem = {
  to: string
  label: string
  permission: string
  icon: LucideIcon
  end?: boolean
}

type NavGroup = {
  label: string
  items: NavItem[]
}

const groups: NavGroup[] = [
  {
    label: 'Overview',
    items: [
      { to: '/', label: 'Dashboard', permission: 'dashboard.view', icon: LayoutDashboard, end: true },
      { to: '/expiry', label: 'Warranty expiry', permission: 'dashboard.view', icon: AlertTriangle },
      { to: '/reports', label: 'Reports', permission: 'reports.view', icon: BarChart3 },
    ],
  },
  {
    label: 'Inventory',
    items: [
      { to: '/assets', label: 'Assets', permission: 'assets.view', icon: HardDrive },
      { to: '/saas', label: 'SAAS', permission: 'saas.view', icon: Cloud },
      { to: '/customer-pos', label: 'Customer PO', permission: 'customer-pos.view', icon: ClipboardList },
      { to: '/incoming-assets', label: 'Incoming Assets', permission: 'assets.create', icon: PackagePlus },
      { to: '/rma', label: 'RMA', permission: 'rma.view', icon: RefreshCw },
    ],
  },
  {
    label: 'Product catalog',
    items: [
      { to: '/categories', label: 'Categories', permission: 'categories.view', icon: Tags },
      { to: '/subcategories', label: 'Subcategories', permission: 'subcategories.view', icon: Layers },
      { to: '/manufacturers', label: 'Brands', permission: 'manufacturers.view', icon: Factory },
      { to: '/product-types', label: 'Products', permission: 'products.view', icon: Shapes },
    ],
  },
  {
    label: 'Organisation',
    items: [
      { to: '/projects', label: 'Projects', permission: 'projects.view', icon: FolderKanban },
      { to: '/locations', label: 'Locations', permission: 'locations.view', icon: MapPin },
      { to: '/customers', label: 'Customers', permission: 'customers.view', icon: Building2 },
      { to: '/end-customers', label: 'End Customers', permission: 'end-customers.view', icon: Contact },
      { to: '/contracts', label: 'Contracts', permission: 'contracts.view', icon: FileText },
    ],
  },
  {
    label: 'Settings',
    items: [
      { to: '/asset-statuses', label: 'Asset statuses', permission: 'assets.view', icon: ListChecks },
      { to: '/currencies', label: 'Currency', permission: 'settings.view', icon: Coins },
      { to: '/activity', label: 'Activity', permission: 'activity.view', icon: History },
      { to: '/users', label: 'Users', permission: 'users.view', icon: Users },
    ],
  },
]

export function AppShell() {
  const { user, can, logout } = useAuth()
  const navigate = useNavigate()
  const location = useLocation()
  const [collapsed, setCollapsed] = useState(false)
  const [mobileOpen, setMobileOpen] = useState(false)
  const [dark, setDark] = useState(() => localStorage.getItem('nst-theme') === 'dark')
  const [counts, setCounts] = useState<Record<string, number>>({})

  useEffect(() => {
    document.documentElement.classList.toggle('dark', dark)
    localStorage.setItem('nst-theme', dark ? 'dark' : 'light')
  }, [dark])

  useEffect(() => {
    let cancelled = false
    api<{ data: Record<string, number> }>('/api/v1/nav-counts')
      .then((response) => {
        if (!cancelled) setCounts(response.data ?? {})
      })
      .catch(() => {
        if (!cancelled) setCounts({})
      })
    return () => {
      cancelled = true
    }
  }, [location.pathname, user?.id])

  async function signOut() {
    await logout()
    navigate('/login')
  }

  const visibleGroups = groups
    .map((group) => ({ ...group, items: group.items.filter((item) => can(item.permission)) }))
    .filter((group) => group.items.length > 0)

  const showLabels = mobileOpen || !collapsed

  return (
    <div className="flex h-full min-h-screen">
      {mobileOpen && (
        <button
          type="button"
          className="fixed inset-0 z-20 bg-ink/40 md:hidden"
          aria-label="Close menu"
          onClick={() => setMobileOpen(false)}
        />
      )}
      <aside
        className={cn(
          'fixed inset-y-0 left-0 z-30 flex w-64 flex-col border-r border-line bg-card transition-all md:static',
          collapsed ? 'md:w-[4.5rem]' : 'md:w-64',
          mobileOpen ? 'translate-x-0' : '-translate-x-full md:translate-x-0',
        )}
      >
        <div className="flex h-16 items-center gap-3 border-b border-line px-4">
          <img src={`${import.meta.env.BASE_URL}nst-logo.jpg`} alt="NST" className="h-9 w-9 shrink-0 rounded-md bg-white object-contain" />
          {showLabels && (
            <div className="min-w-0">
              <p className="truncate text-sm font-semibold text-ink">NST Assets</p>
              <p className="truncate text-xs text-muted">nst pvt. ltd.</p>
            </div>
          )}
        </div>
        <nav className="flex-1 space-y-5 overflow-y-auto p-3">
          {visibleGroups.map((group) => (
            <div key={group.label} className="space-y-1">
              {showLabels && (
                <p className="px-3 pb-1 text-[11px] font-semibold tracking-[0.08em] text-muted uppercase">
                  {group.label}
                </p>
              )}
              {group.items.map((item) => {
                const count = counts[item.to.replace(/^\//, '')]
                const title = count == null ? item.label : `${item.label} (${count.toLocaleString()})`
                return (
                  <NavLink
                    key={item.to}
                    onClick={() => setMobileOpen(false)}
                    to={item.to}
                    end={item.end}
                    title={title}
                    className={({ isActive }) =>
                      cn(
                        'flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium text-muted hover:bg-paper hover:text-ink',
                        !showLabels && 'justify-center px-2',
                        isActive && 'bg-ink text-card hover:bg-ink hover:text-card',
                      )
                    }
                  >
                    {({ isActive }) => (
                      <>
                        <item.icon className="h-4 w-4 shrink-0" />
                        {showLabels && <span className="min-w-0 flex-1 truncate">{item.label}</span>}
                        {showLabels && count != null && (
                          <span
                            className={cn(
                              'ml-auto shrink-0 rounded-full px-1.5 py-0.5 text-[11px] font-semibold tabular-nums',
                              isActive ? 'bg-card/15 text-card' : 'bg-paper text-muted',
                            )}
                          >
                            {count.toLocaleString()}
                          </span>
                        )}
                      </>
                    )}
                  </NavLink>
                )
              })}
            </div>
          ))}
        </nav>
        <div className="hidden border-t border-line p-3 md:block">
          <Button
            variant="ghost"
            className={cn('w-full', collapsed && 'justify-center px-2')}
            onClick={() => setCollapsed((value) => !value)}
            aria-label={collapsed ? 'Expand menu' : 'Collapse menu'}
          >
            {collapsed ? <PanelLeftOpen className="h-4 w-4" /> : (
              <>
                <PanelLeftClose className="h-4 w-4" />
                Collapse
              </>
            )}
          </Button>
        </div>
      </aside>
      <div className="flex min-w-0 flex-1 flex-col">
        <header className="flex h-16 items-center justify-between border-b border-line bg-card/95 px-4 backdrop-blur md:px-6">
          <div className="flex items-center gap-2">
            <Button variant="ghost" size="icon" className="md:hidden" onClick={() => setMobileOpen((value) => !value)} aria-label={mobileOpen ? 'Close menu' : 'Open menu'}>
              {mobileOpen ? <X className="h-4 w-4" /> : <Menu className="h-4 w-4" />}
            </Button>
            <p className="text-sm font-medium text-ink md:hidden">NST Assets</p>
          </div>
          <div className="ml-auto flex items-center gap-2">
            <Button variant="ghost" size="icon" aria-label="Toggle color theme" onClick={() => setDark((value) => !value)}>
              {dark ? <Sun className="h-4 w-4" /> : <Moon className="h-4 w-4" />}
            </Button>
            <button
              type="button"
              className="flex items-center gap-2 rounded-lg px-2 py-1 text-left hover:bg-paper"
              onClick={() => navigate('/account')}
            >
              <UserRound className="h-4 w-4 text-muted" />
              <span className="hidden text-sm md:block">
                <span className="block font-medium leading-4">{user?.name}</span>
                <span className="text-xs text-muted">{user?.roles[0]?.name}</span>
              </span>
            </button>
            <Button variant="ghost" size="icon" aria-label="Sign out" onClick={() => void signOut()}>
              <LogOut className="h-4 w-4" />
            </Button>
          </div>
        </header>
        <main className="flex-1 overflow-auto px-4 py-4 md:px-6 md:py-5">
          <Outlet />
        </main>
      </div>
    </div>
  )
}
