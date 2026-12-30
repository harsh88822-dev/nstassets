import { Navigate, Route, Routes } from 'react-router-dom'
import { AppShell } from '@/components/app-shell'
import { useAuth } from '@/lib/auth'
import { catalogs } from '@/lib/catalogs'
import { AccountPage } from '@/pages/account-page'
import { ForgotPasswordPage, LoginPage, ResetPasswordPage } from '@/pages/auth-pages'
import { DashboardPage } from '@/pages/dashboard-page'
import { ExpiryPage } from '@/pages/expiry-page'
import { AssetCodePage, AssetFormPage, AssetsPage } from '@/pages/assets-page'
import { MasterFormPage, MasterListPage } from '@/pages/master-page'
import { ActivityPage } from '@/pages/activity-page'
import { ReportDetailPage, ReportsPage } from '@/pages/reports-page'
import { RmaFormPage, RmaPage } from '@/pages/rma-page'
import { CustomerPoFormPage, CustomerPoPage } from '@/pages/customer-po-page'
import { PoAssetsPage } from '@/pages/po-assets-page'
import { VendorOrderFormPage, VendorOrdersPage } from '@/pages/vendor-orders-page'
import { SaasFormPage, SaasPage } from '@/pages/saas-page'
import { UserFormPage, UsersPage } from '@/pages/users-page'
import type { ReactNode } from 'react'

function RequireAuth({ children }: { children: ReactNode }) {
  const { user, ready } = useAuth()
  if (!ready) return <div className="grid h-screen place-items-center text-sm text-muted">Loading…</div>
  if (!user) return <Navigate to="/login" replace />
  return children
}

function GuestOnly({ children }: { children: ReactNode }) {
  const { user, ready } = useAuth()
  if (!ready) return <div className="grid h-screen place-items-center text-sm text-muted">Loading…</div>
  if (user) return <Navigate to="/" replace />
  return children
}

export default function App() {
  return (
    <Routes>
      <Route path="/login" element={<GuestOnly><LoginPage /></GuestOnly>} />
      <Route path="/forgot-password" element={<GuestOnly><ForgotPasswordPage /></GuestOnly>} />
      <Route path="/reset-password" element={<ResetPasswordPage />} />
      <Route
        element={
          <RequireAuth>
            <AppShell />
          </RequireAuth>
        }
      >
        <Route index element={<DashboardPage />} />
        <Route path="expiry" element={<ExpiryPage />} />
        <Route path="reports" element={<ReportsPage />} />
        <Route path="reports/:type" element={<ReportDetailPage />} />
        <Route path="assets" element={<AssetsPage />} />
        <Route path="assets/new" element={<AssetFormPage />} />
        <Route path="assets/code/:code" element={<AssetCodePage />} />
        <Route path="assets/:id" element={<AssetFormPage />} />
        <Route path="saas" element={<SaasPage />} />
        <Route path="saas/new" element={<SaasFormPage />} />
        <Route path="saas/:id" element={<SaasFormPage />} />
        <Route path="customer-pos" element={<CustomerPoPage />} />
        <Route path="customer-pos/new" element={<CustomerPoFormPage />} />
        <Route path="customer-pos/:id" element={<CustomerPoFormPage />} />
        <Route path="po-assets" element={<PoAssetsPage />} />
        <Route path="vendor-orders" element={<VendorOrdersPage />} />
        <Route path="vendor-orders/new" element={<VendorOrderFormPage />} />
        <Route path="vendor-orders/:id" element={<VendorOrderFormPage />} />
        <Route path="rma" element={<RmaPage />} />
        <Route path="rma/new" element={<RmaFormPage />} />
        <Route path="models" element={<Navigate to="/product-types" replace />} />
        <Route path="models/*" element={<Navigate to="/product-types" replace />} />
        {catalogs.map((catalog) => (
          <Route key={catalog.key} path={catalog.key} element={<MasterListPage key={catalog.key} catalog={catalog.key} />} />
        ))}
        {catalogs.map((catalog) => (
          <Route key={`${catalog.key}-new`} path={`${catalog.key}/new`} element={<MasterFormPage key={`${catalog.key}-new`} catalog={catalog.key} />} />
        ))}
        {catalogs.map((catalog) => (
          <Route key={`${catalog.key}-edit`} path={`${catalog.key}/:id`} element={<MasterFormPage key={`${catalog.key}-edit`} catalog={catalog.key} />} />
        ))}
        <Route path="activity" element={<ActivityPage />} />
        <Route path="users" element={<UsersPage />} />
        <Route path="users/new" element={<UserFormPage />} />
        <Route path="users/:id" element={<UserFormPage />} />
        <Route path="account" element={<AccountPage />} />
      </Route>
      <Route path="*" element={<Navigate to="/" replace />} />
    </Routes>
  )
}
