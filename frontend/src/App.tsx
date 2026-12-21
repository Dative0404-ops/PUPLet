import { createBrowserRouter, Navigate, RouterProvider } from "react-router-dom";
import { AuthLoadingScreen } from "@/auth/auth-loading";
import { ROLE_HOME, useAuth } from "@/auth/auth-context";
import { GuestRoute } from "@/auth/guest-route";
import { ProtectedRoute } from "@/auth/protected-route";
import { AdminLayout } from "@/components/layout/admin-layout";
import { StudentLayout } from "@/components/layout/student-layout";
import ProfilePage from "@/pages/account/ProfilePage";
import AdminDashboardPage from "@/pages/admin/AdminDashboardPage";
import AiMonitorPage from "@/pages/admin/AiMonitorPage";
import DocumentsPage from "@/pages/admin/DocumentsPage";
import GenerateQuestionsPage from "@/pages/admin/GenerateQuestionsPage";
import QuestionReportsPage from "@/pages/admin/QuestionReportsPage";
import QuestionsPage from "@/pages/admin/QuestionsPage";
import ReportsPage from "@/pages/admin/ReportsPage";
import SettingsPage from "@/pages/admin/SettingsPage";
import SubjectsPage from "@/pages/admin/SubjectsPage";
import UsersPage from "@/pages/admin/UsersPage";
import ForgotPasswordPage from "@/pages/auth/ForgotPasswordPage";
import LoginPage from "@/pages/auth/LoginPage";
import RegisterPage from "@/pages/auth/RegisterPage";
import ResetPasswordPage from "@/pages/auth/ResetPasswordPage";
import VerifyEmailPage from "@/pages/auth/VerifyEmailPage";
import DesignPage from "@/pages/DesignPage";
import NotFoundPage from "@/pages/NotFoundPage";
import DashboardPage from "@/pages/student/DashboardPage";
import ExamCataloguePage from "@/pages/student/ExamCataloguePage";
import ExamHistoryPage from "@/pages/student/ExamHistoryPage";
import ExamResultPage from "@/pages/student/ExamResultPage";
import ExamSetupPage from "@/pages/student/ExamSetupPage";
import ExamTakePage from "@/pages/student/ExamTakePage";
import ProgressPage from "@/pages/student/ProgressPage";
import StudyAssistantPage from "@/pages/student/StudyAssistantPage";

/**
 * `/` has no screen of its own: signed-in users go to their role's home, everyone
 * else to sign-in. The session has to settle first, or a reload would be read as
 * "signed out" and bounce the user to the login form.
 */
function HomeRedirect() {
  const { role, isLoading } = useAuth();

  if (isLoading) return <AuthLoadingScreen />;

  return <Navigate to={role ? ROLE_HOME[role] : "/login"} replace />;
}

const router = createBrowserRouter([
  { path: "/", element: <HomeRedirect /> },

  /* Account screens. `GuestRoute` sends an already-signed-in visitor on to where
     they belong; `reset-password` and `verify-email` deliberately sit outside it,
     because a user with a live session is exactly who those two are for. */
  {
    element: <GuestRoute />,
    children: [
      { path: "/login", element: <LoginPage /> },
      { path: "/register", element: <RegisterPage /> },
      { path: "/forgot-password", element: <ForgotPasswordPage /> },
    ],
  },
  { path: "/reset-password", element: <ResetPasswordPage /> },
  { path: "/verify-email", element: <VerifyEmailPage /> },

  /* Always available, in every environment: it is the shared reference for
     every component and state, so it is deliberately not behind a role guard. */
  { path: "/design", element: <DesignPage /> },

  {
    element: <ProtectedRoute allow={["student"]} />,
    children: [
      {
        path: "/student",
        element: <StudentLayout />,
        children: [
          { index: true, element: <DashboardPage /> },
          /* Practice and mock exams are the paid-for features, so they are the
             two that wait for a confirmed address. Everything else in this
             subtree — dashboard, progress, profile — stays reachable without
             one, and `EnsureUserIsNotSuspended` plus the same `verified` check
             are enforced again server-side. */
          {
            element: <ProtectedRoute allow={["student"]} requireVerified />,
            children: [
              { path: "practice", element: <ExamSetupPage /> },
              { path: "exams", element: <ExamCataloguePage /> },
              { path: "history", element: <ExamHistoryPage /> },
              { path: "attempts/:attemptId", element: <ExamTakePage /> },
              { path: "attempts/:attemptId/results", element: <ExamResultPage /> },
            ],
          },
          {
            path: "progress",
            element: <ProgressPage />,
          },
          {
            /* The RAG study assistant. Like progress, it sits outside the
               `requireVerified` group: it reads the library rather than sitting
               a paid exam, and every turn is authorised and rate-limited again
               server-side. */
            path: "assistant",
            element: <StudyAssistantPage />,
          },
          {
            path: "profile",
            element: (
              <ProfilePage
                breadcrumbs={[{ label: "Dashboard", to: "/student" }, { label: "Profile" }]}
              />
            ),
          },
        ],
      },
    ],
  },

  {
    element: <ProtectedRoute allow={["admin"]} />,
    children: [
      {
        path: "/admin",
        element: <AdminLayout />,
        children: [
          {
            index: true,
            element: <AdminDashboardPage />,
          },
          { path: "questions", element: <QuestionsPage /> },
          {
            /* The moderation queue is part of the Questions area rather than a
               sidebar entry of its own: it is reached from the question bank. */
            path: "question-reports",
            element: <QuestionReportsPage />,
          },
          { path: "documents", element: <DocumentsPage /> },
          { path: "generate", element: <GenerateQuestionsPage /> },
          { path: "subjects", element: <SubjectsPage /> },
          { path: "users", element: <UsersPage /> },
          { path: "reports", element: <ReportsPage /> },
          { path: "ai-monitor", element: <AiMonitorPage /> },
          {
            /* Not in the sidebar: reached from the avatar in the topbar, which
               is where the admin's own account lives. */
            path: "profile",
            element: (
              <ProfilePage
                breadcrumbs={[{ label: "Dashboard", to: "/admin" }, { label: "Profile" }]}
              />
            ),
          },
          { path: "settings", element: <SettingsPage /> },
        ],
      },
    ],
  },

  { path: "*", element: <NotFoundPage /> },
]);

function App() {
  return <RouterProvider router={router} />;
}

export default App;
