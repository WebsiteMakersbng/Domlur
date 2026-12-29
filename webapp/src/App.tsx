import { Route, Routes } from 'react-router-dom';
import { Layout } from '@/components/layout/Layout';
import { RequireAuth, RequirePermission, RequireRole } from '@/routes/RequireAuth';
import { RequireTechAuth } from '@/routes/RequireTechAuth';
import { ROLES } from '@/types/models';
import { Home } from '@/pages/public/Home';
import { AboutDomlur } from '@/pages/public/AboutDomlur';
import { PropertyResults } from '@/pages/public/PropertyResults';
import { ListingDetail } from '@/pages/public/ListingDetail';
import { Login } from '@/pages/public/Login';
import { AdminLogin } from '@/pages/admin/AdminLogin';
import { ResetPassword } from '@/pages/public/ResetPassword';
import { BecomePm } from '@/pages/public/BecomePm';
import { Saved } from '@/pages/user/Saved';
import { Interested } from '@/pages/user/Interested';
import { Applications } from '@/pages/user/Applications';
import { Visits } from '@/pages/user/Visits';
import { Messages } from '@/pages/user/Messages';
import { Notifications } from '@/pages/user/Notifications';
import { Profile } from '@/pages/user/Profile';
import { TenantDashboard } from '@/pages/tenant/TenantDashboard';
import { PmLayout } from '@/pages/pm/PmLayout';
import { PmOverview } from '@/pages/pm/PmOverview';
import { PmListings } from '@/pages/pm/PmListings';
import { PmLeads } from '@/pages/pm/PmLeads';
import { PmApplications } from '@/pages/pm/PmApplications';
import { PmTenants } from '@/pages/pm/PmTenants';
import { PmDues } from '@/pages/pm/PmDues';
import { PmKyc } from '@/pages/pm/PmKyc';
import { PmReviews } from '@/pages/pm/PmReviews';
import { PmTechnicians } from '@/pages/pm/PmTechnicians';
import { PmMaintenance } from '@/pages/pm/PmMaintenance';
import { PmAnnouncements } from '@/pages/pm/PmAnnouncements';
import { PmVisits } from '@/pages/pm/PmVisits';
import { PmReports } from '@/pages/pm/PmReports';
import { TechLayout } from '@/pages/technician/TechLayout';
import { TechLogin } from '@/pages/technician/TechLogin';
import { TechJobs } from '@/pages/technician/TechJobs';
import { TechJobDetail } from '@/pages/technician/TechJobDetail';
import { AdminIndex, AdminLayout } from '@/pages/admin/AdminLayout';
import { AdminMarketplaceVendors } from '@/pages/admin/AdminMarketplaceVendors';
import { AdminListingReview } from '@/pages/admin/AdminListingReview';
import { AdminListingReports } from '@/pages/admin/AdminListingReports';
import { AdminMarketplaceReports } from '@/pages/admin/AdminMarketplaceReports';
import { AdminBannerReview } from '@/pages/admin/AdminBannerReview';
import { AdminMarketplaceServices } from '@/pages/admin/AdminMarketplaceServices';
import { AdminMarketplacePlans } from '@/pages/admin/AdminMarketplacePlans';
import { AdminMarketplaceOrders } from '@/pages/admin/AdminMarketplaceOrders';
import { VendorShell } from '@/pages/vendor/VendorShell';
import { VendorOnboard } from '@/pages/vendor/VendorOnboard';
import { VendorOverview } from '@/pages/vendor/VendorOverview';
import { VendorProfile } from '@/pages/vendor/VendorProfile';
import { PostAd } from '@/pages/post/PostAd';
import { VendorEnquiries } from '@/pages/vendor/VendorEnquiries';
import { VendorServices } from '@/pages/vendor/VendorServices';
import { VendorBanners } from '@/pages/vendor/VendorBanners';
import { VendorBilling } from '@/pages/vendor/VendorBilling';
import { VendorPerformance } from '@/pages/vendor/VendorPerformance';
import { VendorSupport } from '@/pages/vendor/VendorSupport';
import { MARKETPLACE_ENABLED } from '@/lib/flags';
import { DirectoryHome } from '@/pages/directory/DirectoryHome';
import { DirectoryCategory } from '@/pages/directory/DirectoryCategory';
import { DirectoryListing } from '@/pages/directory/DirectoryListing';
import { ContactPass } from '@/pages/directory/ContactPass';
import { AdminPmApplications } from '@/pages/admin/AdminPmApplications';
import { AdminListings } from '@/pages/admin/AdminListings';
import { AdminUsers } from '@/pages/admin/AdminUsers';
import { AdminReviews } from '@/pages/admin/AdminReviews';
import { AdminCoupons } from '@/pages/admin/AdminCoupons';
import { AdminSettings } from '@/pages/admin/AdminSettings';
import { AdminReports } from '@/pages/admin/AdminReports';
import { AdminAuditLog } from '@/pages/admin/AdminAuditLog';
import { NotFound } from '@/pages/NotFound';

function App() {
  return (
    <Routes>
      {/* Its own top-level branch, deliberately outside <Layout /> — a technician
          never needs the consumer Browse/Saved/Interested header, and this keeps
          it that way structurally instead of relying on convention. */}
      <Route path="tech/login" element={<TechLogin />} />
      <Route path="admin/login" element={<AdminLogin />} />
      <Route element={<RequireTechAuth />}>
        <Route path="tech" element={<TechLayout />}>
          <Route index element={<TechJobs />} />
          <Route path="jobs/:id" element={<TechJobDetail />} />
        </Route>
      </Route>

      <Route element={<Layout />}>
        <Route index element={<Home />} />
        <Route path="about/:section?" element={<AboutDomlur />} />
        <Route path="browse" element={<PropertyResults />} />
        <Route path="listings" element={<PropertyResults />} />
        <Route path="listings/:id" element={<ListingDetail />} />
        <Route path="login" element={<Login />} />
        <Route path="reset-password" element={<ResetPassword />} />
        <Route path="become-pm" element={<BecomePm />} />
        {MARKETPLACE_ENABLED && (
          <>
            <Route path="directory" element={<DirectoryHome />} />
            <Route path="directory/:categorySlug" element={<DirectoryCategory />} />
            <Route path="directory/:categorySlug/:listingSlug" element={<DirectoryListing />} />
          </>
        )}

        {/* Public: directory hearts are kept on the device, so a signed-out visitor has a saved list too. */}
        <Route path="saved" element={<Saved />} />

        <Route element={<RequireAuth />}>
          <Route path="interested" element={<Interested />} />
          <Route path="applications" element={<Applications />} />
          <Route path="visits" element={<Visits />} />
          <Route path="messages" element={<Messages />} />
          <Route path="messages/:id" element={<Messages />} />
          <Route path="notifications" element={<Notifications />} />
          <Route path="profile" element={<Profile />} />

          {MARKETPLACE_ENABLED && (
            <>
              <Route path="pass" element={<ContactPass />} />
              <Route path="post" element={<PostAd />} />
              <Route path="vendor/onboard" element={<VendorOnboard />} />
              <Route path="vendor" element={<VendorShell />}>
                <Route index element={<VendorOverview />} />
                <Route path="profile" element={<VendorProfile />} />
                <Route path="services" element={<VendorServices />} />
                <Route path="enquiries" element={<VendorEnquiries />} />
                <Route path="performance" element={<VendorPerformance />} />
                <Route path="banners" element={<VendorBanners />} />
                <Route path="billing" element={<VendorBilling />} />
                <Route path="notifications" element={<Notifications />} />
                <Route path="support" element={<VendorSupport />} />
              </Route>
            </>
          )}

          <Route element={<RequireRole roles={[ROLES.TENANT]} />}>
            <Route path="tenant" element={<TenantDashboard />} />
          </Route>

          <Route element={<RequireRole roles={[ROLES.PROPERTY_MANAGER, ROLES.SUPER_ADMIN, ROLES.MODERATOR]} />}>
            <Route path="pm" element={<PmLayout />}>
              <Route index element={<PmOverview />} />
              <Route path="listings" element={<PmListings />} />
              <Route path="leads" element={<PmLeads />} />
              <Route path="applications" element={<PmApplications />} />
              <Route path="tenants" element={<PmTenants />} />
              <Route path="dues" element={<PmDues />} />
              <Route path="kyc" element={<PmKyc />} />
              <Route path="reviews" element={<PmReviews />} />
              <Route path="technicians" element={<PmTechnicians />} />
              <Route path="maintenance" element={<PmMaintenance />} />
              <Route path="announcements" element={<PmAnnouncements />} />
              <Route path="visits" element={<PmVisits />} />
              <Route path="reports" element={<PmReports />} />
            </Route>
          </Route>

          <Route
            element={<RequireRole roles={MARKETPLACE_ENABLED ? [ROLES.SUPER_ADMIN, ROLES.MODERATOR, ROLES.SUPPORT, ROLES.BILLING] : [ROLES.SUPER_ADMIN, ROLES.MODERATOR]} />}
          >
            <Route path="admin" element={<AdminLayout />}>
              <Route index element={<AdminIndex />} />

              {/* Original property admin: unchanged, super admin + moderator only. */}
              <Route element={<RequireRole roles={[ROLES.SUPER_ADMIN, ROLES.MODERATOR]} />}>
                <Route path="pm-applications" element={<AdminPmApplications />} />
                <Route path="listings" element={<AdminListings />} />
                <Route path="users" element={<AdminUsers />} />
                <Route path="reviews" element={<AdminReviews />} />
                <Route path="listing-reports" element={<AdminListingReports />} />
                <Route path="coupons" element={<AdminCoupons />} />
                <Route path="settings" element={<AdminSettings />} />
                <Route path="reports" element={<AdminReports />} />
                <Route path="audit-log" element={<AdminAuditLog />} />
              </Route>

              {MARKETPLACE_ENABLED && (
                <>
                  <Route element={<RequirePermission permissions={['marketplace.vendors.view']} />}>
                    <Route path="vendors" element={<AdminMarketplaceVendors />} />
                  </Route>
                  <Route element={<RequirePermission permissions={['marketplace.content.review']} />}>
                    <Route path="listing-review" element={<AdminListingReview />} />
                    <Route path="banner-review" element={<AdminBannerReview />} />
                    <Route path="services" element={<AdminMarketplaceServices />} />
                  </Route>
                  <Route element={<RequirePermission permissions={['marketplace.billing.view']} />}>
                    <Route path="marketplace-orders" element={<AdminMarketplaceOrders />} />
                  </Route>
                  <Route element={<RequirePermission permissions={['marketplace.plans.manage']} />}>
                    <Route path="marketplace-plans" element={<AdminMarketplacePlans />} />
                  </Route>
                  <Route element={<RequirePermission permissions={['marketplace.reports.handle']} />}>
                    <Route path="marketplace-reports" element={<AdminMarketplaceReports />} />
                  </Route>
                </>
              )}
            </Route>
          </Route>
        </Route>

        <Route path="*" element={<NotFound />} />
      </Route>
    </Routes>
  );
}

export default App;
