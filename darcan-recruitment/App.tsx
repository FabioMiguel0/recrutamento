import React, { useEffect, useRef, useState } from 'react';
import { User, UserRole, Job, OnlineTest, Application, ApplicationStatus, SystemConfig, Notification } from './types';
import Sidebar from './components/Sidebar';
import CandidateNavbar from './components/CandidateNavbar';
import NotificationPanel from './components/NotificationPanel';
import LandingPage from './views/LandingPage';
import ManagerDashboard from './views/ManagerDashboard';
import AdminDashboard from './views/AdminDashboard';
import ManagerJobs from './views/ManagerJobs';
import ManagerCandidates from './views/ManagerCandidates';
import ManagerTests from './views/ManagerTests';
import TestReview from './views/TestReview';
import ManagerInterviews from './views/ManagerInterviews';
import AdminSettings from './views/AdminSettings';
import AdminSystemSettings from './views/AdminSystemSettings';
import CandidatePortal from './views/CandidatePortal';
import StaffProfile from './views/StaffProfile';
import AuthPage from './views/AuthPage';
import ManagerCommunication from './views/ManagerCommunication';
import ManagerReports from './views/ManagerReports';
import { Menu, Search, Bell } from 'lucide-react';
import {
  createApplication,
  createJob,
  createTest,
  createManager as createManagerApi,
  clearAuthToken,
  deleteApplication as deleteApplicationApi,
  deleteTest as deleteTestApi,
  deleteManager as deleteManagerApi,
  deleteJob as deleteJobApi,
  fetchApplications,
  fetchCommunicationContacts,
  fetchJobs,
  fetchManagers,
  fetchTests,
  login,
  logout as logoutApi,
  registerCandidate,
  updateApplication,
  updateJob as updateJobApi,
  updateManager as updateManagerApi,
  updateTest as updateTestApi,
} from './api';

const App: React.FC = () => {
  const [user, setUser] = useState<User | null>(null);
  const [activeView, setActiveView] = useState(() => {
    if (typeof window === 'undefined') return 'dashboard';
    const saved = window.localStorage.getItem('darcan.activeView');
    return saved || 'dashboard';
  });
  const [authMode, setAuthMode] = useState<'LOGIN' | 'REGISTER' | 'NONE'>('NONE');
  const [isSidebarOpen, setIsSidebarOpen] = useState(false);
  const [showNotifications, setShowNotifications] = useState(false);
  const [notifications, setNotifications] = useState<Notification[]>([]);
  const [commUnreadCount, setCommUnreadCount] = useState(0);
  const [apiError, setApiError] = useState<string | null>(null);
  const lastCommUnreadRef = useRef<number | null>(null);

  const [jobs, setJobs] = useState<Job[]>([]);
  const [tests, setTests] = useState<OnlineTest[]>([]);
  const [applications, setApplications] = useState<Application[]>([]);
  const [managers, setManagers] = useState<User[]>([]);

  const [systemConfig, setSystemConfig] = useState<SystemConfig>({
    companyName: 'Darcan',
    allowNewRegistrations: true,
    auditLogsEnabled: true,
    notificationEmail: 'rh@darcan.com',
    enableNotifications: true,
    heroImages: [
      'https://images.unsplash.com/photo-1523050854058-8df90110c9f1?auto=format&fit=crop&q=80&w=800&h=600',
      'https://images.unsplash.com/photo-1509062522246-3755977927d7?auto=format&fit=crop&q=80&w=800&h=600',
      'https://images.unsplash.com/photo-1577896851231-70ef18881754?auto=format&fit=crop&q=80&w=800&h=600',
    ],
    logoUrl: 'https://picsum.photos/seed/school-logo/100/100',
  });

  const unreadCount = notifications.filter(n => !n.read).length;
  const totalBadgeCount = unreadCount + commUnreadCount;

  const handleApiFailure = (error: unknown, fallbackMessage: string) => {
    const message = error instanceof Error ? error.message : fallbackMessage;
    if (message.includes('[AUTH_REQUIRED]') || message.includes('[FORBIDDEN_ROLE]')) {
      clearAuthToken();
      setUser(null);
      setAuthMode('LOGIN');
      setActiveView('landing');
      setApiError('Sessao expirada. Inicie sessao novamente.');
      return;
    }
    setApiError(message);
  };

  const normalizeViewForRole = (view: string, role: UserRole): string => {
    if (role === UserRole.CANDIDATE) {
      const allowed = new Set(['jobs', 'applications', 'profile']);
      return allowed.has(view) ? view : 'jobs';
    }
    const allowed = new Set([
      'dashboard',
      'profile',
      'jobs',
      'candidates',
      'tests',
      'test-review',
      'interviews',
      'comms',
      'reports',
      'admin',
      'settings',
    ]);
    return allowed.has(view) ? view : 'dashboard';
  };

  useEffect(() => {
    if (!user) return;
    const normalized = normalizeViewForRole(activeView, user.role);
    if (normalized !== activeView) {
      setActiveView(normalized);
      return;
    }
    window.localStorage.setItem('darcan.activeView', activeView);
  }, [activeView, user?.role]);

  const addNotification = (notif: Omit<Notification, 'id' | 'timestamp' | 'read'>) => {
    if (!systemConfig.enableNotifications) return;

    const newNotif: Notification = {
      ...notif,
      id: `notif-${Date.now()}`,
      timestamp: new Date().toISOString(),
      read: false,
    };
    setNotifications(prev => [newNotif, ...prev].slice(0, 50));
  };

  useEffect(() => {
    const onSystemNotification = (event: Event) => {
      const customEvent = event as CustomEvent<{ title?: string; message?: string }>;
      const title = customEvent.detail?.title ?? 'Notificação';
      const message = customEvent.detail?.message ?? 'Nova atividade no sistema.';
      addNotification({
        type: 'INFO',
        title,
        message,
      });
    };

    window.addEventListener('darcan:system-notification', onSystemNotification);
    return () => window.removeEventListener('darcan:system-notification', onSystemNotification);
  }, [systemConfig.enableNotifications]);

  useEffect(() => {
    const onAuthRequired = () => {
      clearAuthToken();
      setUser(null);
      setAuthMode('LOGIN');
      setActiveView('landing');
      setIsSidebarOpen(false);
      setApiError('Sessao expirada. Inicie sessao novamente.');
    };

    window.addEventListener('darcan:auth-required', onAuthRequired);
    return () => window.removeEventListener('darcan:auth-required', onAuthRequired);
  }, []);

  useEffect(() => {
    if (!user) {
      setCommUnreadCount(0);
      lastCommUnreadRef.current = null;
      return;
    }

    const pollCommunicationUnread = async () => {
      try {
        const contacts = await fetchCommunicationContacts(user.id);
        const nextUnread = contacts.reduce((acc, contact) => acc + (contact.unreadCount || 0), 0);
        setCommUnreadCount(nextUnread);
        if (lastCommUnreadRef.current === null) {
          lastCommUnreadRef.current = nextUnread;
          return;
        }
        lastCommUnreadRef.current = nextUnread;
      } catch {
        // silencioso para não interferir no fluxo principal.
      }
    };

    void pollCommunicationUnread();
    const timer = window.setInterval(() => {
      if (document.visibilityState !== 'visible') return;
      void pollCommunicationUnread();
    }, 20000);

    return () => window.clearInterval(timer);
  }, [user?.id, activeView]);

  useEffect(() => {
    if (!user) return;
    void loadApplications(user);
    const timer = window.setInterval(() => {
      if (document.visibilityState !== 'visible') return;
      void loadApplications(user);
    }, 25000);
    return () => window.clearInterval(timer);
  }, [user?.id]);

  const loadPublicData = async (currentUser?: User) => {
    const targetUser = currentUser ?? user;
    if (!targetUser) return;

    try {
      const [jobsData, testsData] = await Promise.all([fetchJobs(), fetchTests()]);
      setJobs(jobsData);
      setTests(testsData);
      if (targetUser.role === UserRole.ADMIN || targetUser.role === UserRole.MANAGER) {
        const managersData = await fetchManagers();
        setManagers(managersData);
      } else {
        setManagers([]);
      }
      setApiError(null);
    } catch (error) {
      handleApiFailure(error, 'Falha ao carregar dados da API.');
    }
  };

  const loadApplications = async (currentUser?: User) => {
    const targetUser = currentUser ?? user;
    if (!targetUser) return;

    try {
      const list = await fetchApplications(targetUser.role === UserRole.CANDIDATE ? targetUser.id : undefined);
      setApplications(list);
      setApiError(null);
    } catch (error) {
      handleApiFailure(error, 'Falha ao carregar candidaturas.');
    }
  };

  const handleAuthSubmit = async (payload: {
    mode: 'LOGIN' | 'REGISTER';
    role: UserRole;
    name: string;
    email: string;
    phone: string;
    password: string;
  }) => {
    const email = payload.email.trim();
    const password = payload.password;
    const name = payload.name.trim();
    const phone = payload.phone.trim();

    if (payload.mode === 'REGISTER' && payload.role !== UserRole.CANDIDATE) {
      throw new Error('Cadastro disponível apenas para candidatos nesta versão.');
    }

    let authenticatedUser: User;
    if (payload.mode === 'REGISTER') {
      authenticatedUser = await registerCandidate(name, email, password, phone);
    } else {
      authenticatedUser = await login(email, password);
    }

    const normalizedRole = authenticatedUser.role as UserRole;
    const normalizedUser: User = {
      ...authenticatedUser,
      role: normalizedRole,
      restrictions: normalizedRole === UserRole.MANAGER ? authenticatedUser.restrictions ?? { disabledModules: [] } : authenticatedUser.restrictions,
    };

    setUser(normalizedUser);
    setAuthMode('NONE');
    const savedView = window.localStorage.getItem('darcan.activeView') || '';
    setActiveView(normalizeViewForRole(savedView, normalizedRole));
    setApiError(null);

    await Promise.all([loadApplications(normalizedUser), loadPublicData(normalizedUser)]);
  };

  const handleLogout = () => {
    void logoutApi().catch(() => {
      clearAuthToken();
    });
    setUser(null);
    setAuthMode('NONE');
    setActiveView('landing');
    setIsSidebarOpen(false);
    setApiError(null);
    window.localStorage.removeItem('darcan.activeView');
  };

  const updateApplicationStatus = async (appId: string, status: ApplicationStatus, interviewDate?: string) => {
    try {
      const updated = await updateApplication(appId, {
        status,
        ...(status === ApplicationStatus.APPROVED_FOR_INTERVIEW
          ? { interviewDate: interviewDate || new Date(Date.now() + 86400000 * 2).toISOString() }
          : {}),
      });
      setApplications(prev => prev.map(a => (a.id === appId ? updated : a)));
      const job = jobs.find(j => j.id === updated.jobId);
      addNotification({
        type: 'INFO',
        title: 'Estado atualizado',
        message: `Candidatura para "${job?.title || updated.jobId}" alterada para ${updated.status}.`,
      });
      setApiError(null);
    } catch (error) {
      setApiError(error instanceof Error ? error.message : 'Falha ao atualizar candidatura.');
    }
  };

  const removeApplication = async (appId: string) => {
    try {
      await deleteApplicationApi(appId);
      setApplications(prev => prev.filter(app => app.id !== appId));
      setApiError(null);
    } catch (error) {
      setApiError(error instanceof Error ? error.message : 'Falha ao eliminar candidatura.');
    }
  };

  const addJob = async (job: Partial<Job>) => {
    try {
      const created = await createJob(job, user?.id);
      setJobs(prev => [created, ...prev]);
      setApiError(null);
    } catch (error) {
      setApiError(error instanceof Error ? error.message : 'Falha ao criar vaga.');
    }
  };

  const updateJob = async (id: string, updates: Partial<Job>) => {
    try {
      const updated = await updateJobApi(id, updates, user?.id);
      setJobs(prev => prev.map(j => (j.id === id ? updated : j)));
      setApiError(null);
    } catch (error) {
      setApiError(error instanceof Error ? error.message : 'Falha ao atualizar vaga.');
    }
  };

  const deleteJob = async (id: string) => {
    try {
      await deleteJobApi(id, user?.id);
      setJobs(prev => prev.filter(j => j.id !== id));
      setApiError(null);
    } catch (error) {
      setApiError(error instanceof Error ? error.message : 'Falha ao remover vaga.');
    }
  };

  const applyToJob = async (jobId: string, cvUrl: string): Promise<Application> => {
    if (!user) {
      throw new Error('Utilizador não autenticado.');
    }

    try {
      const created = await createApplication(jobId, user.id, cvUrl);
      setApplications(prev => [created, ...prev]);

      const job = jobs.find(j => j.id === jobId);
      addNotification({
        type: 'NEW_APPLICATION',
        title: 'Nova Candidatura',
        message: `Candidato ${user.id} inscreveu-se para: ${job?.title || jobId}`,
      });

      setApiError(null);
      return created;
    } catch (error) {
      setApiError(error instanceof Error ? error.message : 'Falha ao candidatar-se.');
      throw error;
    }
  };

  const finishTest = async (appId: string, score: number) => {
    const app = applications.find(a => a.id === appId);
    const job = jobs.find(j => j.id === app?.jobId);

    try {
      const reviewed = await updateApplication(appId, {
        status: ApplicationStatus.PENDING_REVIEW,
        testScore: score,
        testCompletedAt: new Date().toISOString(),
      });
      setApplications(prev => prev.map(a => (a.id === appId ? reviewed : a)));

      addNotification({
        type: 'TEST_COMPLETED',
        title: 'Teste Concluído',
        message: `Candidato ${app?.candidateId} finalizou o teste de ${job?.title} com ${score.toFixed(0)}%`,
      });

      setApiError(null);
    } catch (error) {
      setApiError(error instanceof Error ? error.message : 'Falha ao concluir teste.');
    }
  };

  const startTest = async (appId: string) => {
    try {
      const updated = await updateApplication(appId, { status: ApplicationStatus.TEST_IN_PROGRESS });
      setApplications(prev => prev.map(a => (a.id === appId ? updated : a)));
    } catch (error) {
      setApiError(error instanceof Error ? error.message : 'Falha ao iniciar teste.');
    }
  };

  const handleSaveTest = async (test: OnlineTest) => {
    try {
      const exists = tests.some(t => t.id === test.id);
      if (exists) {
        const updated = await updateTestApi(test);
        setTests(prev => prev.map(t => (t.id === test.id ? updated : t)));
      } else {
        const created = await createTest(test);
        setTests(prev => [created, ...prev]);
      }
      setApiError(null);
    } catch (error) {
      setApiError(error instanceof Error ? error.message : 'Falha ao guardar teste.');
    }
  };

  const handleDeleteTest = async (testId: string) => {
    try {
      await deleteTestApi(testId);
      setTests(prev => prev.filter(test => test.id !== testId));
      setApiError(null);
    } catch (error) {
      setApiError(error instanceof Error ? error.message : 'Falha ao eliminar teste.');
    }
  };

  const updateManagerRestrictions = async (managerId: string, restrictions: { disabledModules: string[] }) => {
    try {
      const updated = await updateManagerApi(managerId, { restrictions, performedBy: user?.id });
      setManagers(prev => prev.map(m => (m.id === managerId ? { ...m, restrictions: updated.restrictions } : m)));
      setApiError(null);
    } catch (error) {
      setApiError(error instanceof Error ? error.message : 'Falha ao atualizar gestor.');
      throw error;
    }
  };

  const addManager = async (payload: { name: string; email: string; password: string; restrictions: { disabledModules: string[] } }) => {
    try {
      const created = await createManagerApi({ ...payload, performedBy: user?.id });
      setManagers(prev => [created, ...prev]);
      setApiError(null);
    } catch (error) {
      setApiError(error instanceof Error ? error.message : 'Falha ao criar gestor.');
      throw error;
    }
  };

  const removeManager = async (managerId: string) => {
    try {
      await deleteManagerApi(managerId, user?.id);
      setManagers(prev => prev.filter(m => m.id !== managerId));
      setApiError(null);
    } catch (error) {
      setApiError(error instanceof Error ? error.message : 'Falha ao eliminar gestor.');
      throw error;
    }
  };

  if (!user && authMode === 'NONE') {
    return (
      <LandingPage
        onLogin={() => setAuthMode('LOGIN')}
        onRegister={() => setAuthMode('REGISTER')}
        onExploreJobs={() => setAuthMode('LOGIN')}
        heroImages={systemConfig.heroImages}
        logoUrl={systemConfig.logoUrl}
      />
    );
  }

  if (authMode !== 'NONE') {
    return (
      <AuthPage
        initialMode={authMode === 'REGISTER' ? 'REGISTER' : 'LOGIN'}
        onAuthSubmit={handleAuthSubmit}
        onBack={() => setAuthMode('NONE')}
        companyName={systemConfig.companyName}
      />
    );
  }

  return (
    <div className="min-h-screen bg-green-50/20">
      {apiError && <div className="bg-red-50 text-red-700 text-xs font-bold px-4 py-2 text-center">Erro API: {apiError}</div>}

      {user?.role === UserRole.CANDIDATE ? (
        <div className="flex flex-col h-screen overflow-auto">
          <CandidateNavbar userName={user.name} onLogout={handleLogout} activeTab={activeView} setActiveTab={setActiveView} logoUrl={systemConfig.logoUrl} />
          <main className="flex-1">
              <CandidatePortal
                user={user}
                jobs={jobs}
                tests={tests}
                applications={applications}
                onApply={applyToJob}
                onStartTest={startTest}
                onFinishTest={finishTest}
                activeTab={activeView}
                setActiveTab={setActiveView}
              />
          </main>
        </div>
      ) : (
        <div className="flex min-h-screen">
          <Sidebar role={user!.role} activeView={activeView} setActiveView={setActiveView} onLogout={handleLogout} restrictions={user?.restrictions} isOpen={isSidebarOpen} setIsOpen={setIsSidebarOpen} logoUrl={systemConfig.logoUrl} />
          <div className="flex-1 flex flex-col min-w-0 transition-all duration-300 lg:ml-64">
            <header className="bg-white border-b border-green-50 h-16 flex items-center justify-between px-6 sticky top-0 z-40">
              <div className="flex items-center gap-4">
                <button onClick={() => setIsSidebarOpen(true)} className="p-2 rounded-lg hover:bg-green-50 lg:hidden text-green-700">
                  <Menu size={24} />
                </button>
                <div className="hidden sm:flex items-center bg-gray-50 px-4 py-2 rounded-xl w-64 lg:w-96 border border-gray-100">
                  <Search size={16} className="text-gray-400 mr-2" />
                  <input type="text" placeholder="Pesquisar no portal..." className="bg-transparent outline-none text-sm w-full" />
                </div>
              </div>

              <div className="flex items-center gap-3 sm:gap-6">
                <div className="relative">
                  <button onClick={() => setShowNotifications(!showNotifications)} className="p-2.5 bg-gray-50 rounded-xl text-gray-500 hover:bg-green-50 hover:text-green-600 transition-all relative">
                    <Bell size={20} />
                    {systemConfig.enableNotifications && totalBadgeCount > 0 && (
                      <span className="absolute -top-1 -right-1 w-5 h-5 bg-green-600 text-white text-[10px] font-black rounded-full flex items-center justify-center border-2 border-white animate-bounce">{Math.min(totalBadgeCount, 99)}</span>
                    )}
                  </button>

                  {showNotifications && (
                    <NotificationPanel
                      notifications={notifications}
                      onMarkAsRead={id => setNotifications(prev => prev.map(n => (n.id === id ? { ...n, read: true } : n)))}
                      onMarkAllAsRead={() => setNotifications(prev => prev.map(n => ({ ...n, read: true })))}
                      onClose={() => setShowNotifications(false)}
                    />
                  )}
                </div>

                <div className="flex items-center gap-3 pl-4 border-l border-gray-100">
                  <div className="hidden sm:block text-right">
                    <p className="text-xs font-bold text-gray-900 leading-none">{user?.name}</p>
                    <p className="text-[10px] text-gray-400 font-bold uppercase tracking-widest mt-1">{user?.role === UserRole.ADMIN ? 'Administrador' : 'Gestor de RH'}</p>
                  </div>
                  <button onClick={() => setActiveView('profile')} className={`w-10 h-10 rounded-xl text-white flex items-center justify-center font-bold shadow-lg shadow-green-100 transition-transform overflow-hidden active:scale-95 ${user?.role === UserRole.ADMIN ? 'bg-slate-900' : 'bg-green-700'}`}>
                    {user?.avatar ? <img src={user.avatar} className="w-full h-full object-cover" alt="User Avatar" /> : user?.name.charAt(0)}
                  </button>
                </div>
              </div>
            </header>

            <main className="flex-1 p-4 sm:p-6 lg:p-8 overflow-x-hidden">
              {activeView === 'dashboard' &&
                (user?.role === UserRole.ADMIN ? (
                  <AdminDashboard
                    managers={managers}
                    jobs={jobs}
                    applications={applications}
                    onManagePermissions={() => setActiveView('admin')}
                  />
                ) : (
                  <ManagerDashboard jobs={jobs} applications={applications} />
                ))}
              {activeView === 'profile' && user && <StaffProfile user={user} onUpdateUser={updates => setUser({ ...user, ...updates })} />}
              {activeView === 'jobs' && <ManagerJobs jobs={jobs} tests={tests} onAddJob={job => void addJob(job)} onUpdateJob={(id, upd) => void updateJob(id, upd)} onDeleteJob={id => void deleteJob(id)} />}
              {activeView === 'candidates' && (
                <ManagerCandidates
                  applications={applications}
                  jobs={jobs}
                  onUpdateStatus={(appId, status) => void updateApplicationStatus(appId, status)}
                  onDeleteApplication={(appId) => void removeApplication(appId)}
                />
              )}
              {activeView === 'tests' && <ManagerTests tests={tests} onAddTest={handleSaveTest} onDeleteTest={handleDeleteTest} />}
              {activeView === 'test-review' && <TestReview applications={applications} jobs={jobs} tests={tests} onUpdateStatus={(appId, status, interviewDate) => void updateApplicationStatus(appId, status, interviewDate)} />}
              {activeView === 'interviews' && <ManagerInterviews applications={applications} jobs={jobs} />}
              {activeView === 'comms' && user && <ManagerCommunication currentUser={user} />}
              {activeView === 'reports' && <ManagerReports jobs={jobs} applications={applications} tests={tests} />}
              {activeView === 'admin' && (
                <AdminSettings
                  managers={managers}
                  onUpdateManagerPermissions={updateManagerRestrictions}
                  onAddManager={addManager}
                  onDeleteManager={removeManager}
                />
              )}
              {activeView === 'settings' && (
                <AdminSystemSettings
                  systemConfig={systemConfig}
                  onUpdateSystemConfig={setSystemConfig}
                />
              )}
            </main>
          </div>
        </div>
      )}
    </div>
  );
};

export default App;
