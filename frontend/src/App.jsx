import React, { Suspense, lazy, useEffect } from 'react';
import { Routes, Route, Navigate, useNavigate } from 'react-router-dom';

// Layouts (lazy-loaded so public visitors never download admin JS/CSS and vice versa)
const PublicLayout = lazy(() => import('./layouts/PublicLayout'));
const AdminLayout = lazy(() => import('./layouts/AdminLayout'));

// Public Pages
const DepartmentsPage = lazy(() => import('./pages/public/DepartmentsPage'));
const DepartmentDetailPage = lazy(() => import('./pages/public/DepartmentDetailPage'));

// Admin Auth
const AdminLoginPage = lazy(() => import('./pages/admin/AdminLoginPage'));

// Super Admin Pages
const SuperAdminDashboard = lazy(() => import('./pages/admin/SuperAdminDashboard'));
const DepartmentsManagePage = lazy(() => import('./pages/admin/DepartmentsManagePage'));
const ContentApprovalCenter = lazy(() => import('./pages/admin/ContentApprovalCenter'));
const UserManagementPage = lazy(() => import('./pages/admin/UserManagementPage'));
const ActivityLogsPage = lazy(() => import('./pages/admin/ActivityLogsPage'));
const SystemSettingsPage = lazy(() => import('./pages/admin/SystemSettingsPage'));

// Department Admin Pages
const DepartmentAdminDashboard = lazy(() => import('./pages/admin/DepartmentAdminDashboard'));
const DepartmentProfilePage = lazy(() => import('./pages/admin/DepartmentProfilePage'));
const DepartmentSectionsManager = lazy(() => import('./pages/admin/DepartmentSectionsManager'));
const DepartmentModuleManagePage = lazy(() => import('./pages/admin/DepartmentModuleManagePage'));
const SubmissionHistoryPage = lazy(() => import('./pages/admin/SubmissionHistoryPage'));
const MediaLibraryPage = lazy(() => import('./pages/admin/MediaLibraryPage'));

function PageLoader() {
  return (
    <div className="d-flex align-items-center justify-content-center" style={{ minHeight: '60vh' }}>
      <div className="spinner-border text-primary" role="status">
        <span className="visually-hidden">Loading...</span>
      </div>
    </div>
  );
}

/**
 * Admin root redirect handler
 */
function AdminRedirect() {
  const navigate = useNavigate();

  useEffect(() => {
    const token = localStorage.getItem('akal_portal_token');
    const userStr = localStorage.getItem('akal_portal_user');

    if (!token) {
      navigate('/admin/login', { replace: true });
      return;
    }

    try {
      const user = userStr ? JSON.parse(userStr) : null;
      if (user?.role === 'super_admin') {
        navigate('/admin/super', { replace: true });
      } else {
        navigate('/admin/department', { replace: true });
      }
    } catch {
      navigate('/admin/login', { replace: true });
    }
  }, [navigate]);

  return <PageLoader />;
}

export default function App() {
  return (
    <Suspense fallback={<PageLoader />}>
      <Routes>
        {/* Public University Department Routes */}
        <Route element={<PublicLayout />}>
          <Route path="/" element={<DepartmentsPage />} />
          <Route path="/departments" element={<DepartmentsPage />} />
          <Route path="/departments/:slug" element={<DepartmentDetailPage />} />
        </Route>

        {/* Admin Authentication */}
        <Route path="/admin/login" element={<AdminLoginPage />} />
        <Route path="/admin" element={<AdminRedirect />} />

        {/* Admin Dashboard Routes (persistent AdminLayout) */}
        <Route element={<AdminLayout />}>
          {/* Super Admin */}
          <Route path="/admin/super" element={<SuperAdminDashboard />} />
          <Route path="/admin/super/departments" element={<DepartmentsManagePage />} />
          <Route path="/admin/super/approvals" element={<ContentApprovalCenter />} />
          <Route path="/admin/super/users" element={<UserManagementPage />} />
          <Route path="/admin/super/activity-logs" element={<ActivityLogsPage />} />
          <Route path="/admin/super/settings" element={<SystemSettingsPage />} />

          {/* Shared Media Library */}
          <Route path="/admin/media" element={<MediaLibraryPage />} />

          {/* Department Admin */}
          <Route path="/admin/department" element={<DepartmentAdminDashboard />} />
          <Route path="/admin/department/profile" element={<DepartmentProfilePage />} />
          <Route path="/admin/department/sections" element={<DepartmentSectionsManager />} />
          <Route path="/admin/department/modules" element={<DepartmentModuleManagePage />} />
          <Route path="/admin/department/submissions" element={<SubmissionHistoryPage />} />
          <Route path="/admin/department/:departmentId/editor" element={<DepartmentSectionsManager />} />
        </Route>

        {/* Catch-all Fallback */}
        <Route path="*" element={<Navigate to="/departments" replace />} />
      </Routes>
    </Suspense>
  );
}
