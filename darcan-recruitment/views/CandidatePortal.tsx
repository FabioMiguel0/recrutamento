
import React, { useState, useEffect, useRef } from 'react';
import { Job, Application, ApplicationStatus, OnlineTest } from '../types';
import { fetchProfile, updateProfile } from '../api';
import { 
  Clock, 
  CheckCircle, 
  XCircle, 
  Send, 
  Upload, 
  Info, 
  MoreVertical,
  X,
  Briefcase, 
  CalendarCheck, 
  AlertTriangle,
  User as UserIcon,
  Mail,
  Linkedin,
  FileText,
  Save,
  Camera,
  MapPin,
  GraduationCap
} from 'lucide-react';

interface CandidatePortalProps {
  user: {
    id: string;
    name: string;
    email: string;
    avatar?: string;
    phone?: string;
    cvFileName?: string;
  };
  jobs: Job[];
  tests: OnlineTest[];
  applications: Application[];
  onApply: (jobId: string, cvUrl: string) => Promise<Application>;
  onStartTest: (appId: string) => void;
  onFinishTest: (appId: string, score: number) => void;
  activeTab: string;
  setActiveTab: (tab: string) => void;
}

const CandidatePortal: React.FC<CandidatePortalProps> = ({ 
  user, 
  jobs,
  tests,
  applications, 
  onApply, 
  onStartTest,
  onFinishTest,
  activeTab,
  setActiveTab
}) => {
  const [takingTest, setTakingTest] = useState<{ test: OnlineTest; appId: string } | null>(null);
  const [currentQuestionIndex, setCurrentQuestionIndex] = useState(0);
  const [answers, setAnswers] = useState<Record<string, string>>({});
  const [timeLeft, setTimeLeft] = useState(0);
  const [selectedJobDetails, setSelectedJobDetails] = useState<Job | null>(null);
  const [applyingJobId, setApplyingJobId] = useState<string | null>(null);
  const [pendingTestPrompt, setPendingTestPrompt] = useState<{ app: Application; test: OnlineTest } | null>(null);
  const [dismissedPendingTests, setDismissedPendingTests] = useState<Record<string, boolean>>({});
  
  // Estado do Perfil
  const avatarInputRef = useRef<HTMLInputElement>(null);
  const cvInputRef = useRef<HTMLInputElement>(null);
  const biInputRef = useRef<HTMLInputElement>(null);
  const diplomaInputRef = useRef<HTMLInputElement>(null);
  const [isEditing, setIsEditing] = useState(false);
  const [candidateProfile, setCandidateProfile] = useState({
    name: user.name || '',
    email: user.email || '',
    phone: user.phone || '',
    location: '',
    linkedin: '',
    education: '',
    experience: '',
    cvName: user.cvFileName || '',
    biName: '',
    diplomaName: ''
  });
  const [savingProfile, setSavingProfile] = useState(false);

  const getProgressFromStatus = (status: ApplicationStatus): number => {
    const map: Record<ApplicationStatus, number> = {
      [ApplicationStatus.PENDING_CV]: 20,
      [ApplicationStatus.DOCUMENTS_APPROVED]: 35,
      [ApplicationStatus.DOCUMENTS_REJECTED]: 20,
      [ApplicationStatus.PENDING_TEST]: 50,
      [ApplicationStatus.TEST_IN_PROGRESS]: 65,
      [ApplicationStatus.PENDING_REVIEW]: 75,
      [ApplicationStatus.APPROVED_FOR_INTERVIEW]: 90,
      [ApplicationStatus.INTERVIEWED]: 95,
      [ApplicationStatus.REJECTED]: 100,
      [ApplicationStatus.HIRED]: 100,
    };
    return map[status] ?? 0;
  };

  const getNextStepText = (status: ApplicationStatus): string => {
    const map: Partial<Record<ApplicationStatus, string>> = {
      [ApplicationStatus.PENDING_CV]: 'Aguarde a validacao dos seus documentos.',
      [ApplicationStatus.DOCUMENTS_APPROVED]: 'Prepare-se para iniciar o teste online.',
      [ApplicationStatus.PENDING_TEST]: 'Realize o teste online para continuar.',
      [ApplicationStatus.TEST_IN_PROGRESS]: 'Finalize o teste dentro do tempo limite.',
      [ApplicationStatus.PENDING_REVIEW]: 'Aguarde avaliacao do admin/recrutador.',
      [ApplicationStatus.APPROVED_FOR_INTERVIEW]: 'Confirme a data da entrevista.',
      [ApplicationStatus.INTERVIEWED]: 'Aguarde resultado final da entrevista.',
      [ApplicationStatus.REJECTED]: 'Processo encerrado para esta vaga.',
      [ApplicationStatus.HIRED]: 'Parabens. Processo concluido com sucesso.',
      [ApplicationStatus.DOCUMENTS_REJECTED]: 'Atualize os documentos no perfil e recandidate-se.',
    };
    return map[status] || 'Acompanhe o estado da sua candidatura.';
  };

  const latestApplication = applications.length > 0
    ? [...applications].sort((a, b) => new Date(b.appliedAt).getTime() - new Date(a.appliedAt).getTime())[0]
    : null;

  useEffect(() => {
    let mounted = true;
    const loadProfile = async () => {
      try {
        const profile = await fetchProfile(user.id);
        if (!mounted) return;
        setCandidateProfile(prev => ({
          ...prev,
          name: profile.name || prev.name,
          email: profile.email || prev.email,
          phone: profile.phone || '',
          cvName: profile.cvFileName || '',
          biName: profile.biFileName || '',
          diplomaName: profile.diplomaFileName || '',
        }));
      } catch {
        // Mantém dados locais atuais caso a API de perfil falhe.
      }
    };
    void loadProfile();
    return () => {
      mounted = false;
    };
  }, [user.id]);

  useEffect(() => {
    if (takingTest && timeLeft > 0) {
      const timer = setInterval(() => setTimeLeft(prev => prev - 1), 1000);
      return () => clearInterval(timer);
    } else if (takingTest && timeLeft === 0) {
      handleCompleteTest();
    }
  }, [takingTest, timeLeft]);

  useEffect(() => {
    if (takingTest) return;

    const pending = applications.find((app) => {
      if (dismissedPendingTests[app.id]) return false;
      if (app.status !== ApplicationStatus.PENDING_TEST && app.status !== ApplicationStatus.TEST_IN_PROGRESS) {
        return false;
      }
      const job = jobs.find(j => j.id === app.jobId);
      if (!job?.testId) return false;
      return tests.some(t => t.id === job.testId);
    });

    if (!pending) return;

    const job = jobs.find(j => j.id === pending.jobId);
    const linkedTest = tests.find(t => t.id === job?.testId);
    if (!linkedTest) return;

    if (activeTab !== 'applications') {
      setActiveTab('applications');
    }
    setPendingTestPrompt({ app: pending, test: linkedTest });
  }, [activeTab, applications, dismissedPendingTests, jobs, setActiveTab, takingTest, tests]);

  const openTestSession = (app: Application, test: OnlineTest) => {
    setPendingTestPrompt(null);
    setDismissedPendingTests(prev => {
      const next = { ...prev };
      delete next[app.id];
      return next;
    });
    setTakingTest({ test, appId: app.id });
    setTimeLeft(test.timeLimitMinutes * 60);
    setCurrentQuestionIndex(0);
    setAnswers({});
    onStartTest(app.id);
  };

  const handleStartTest = (app: Application) => {
    const job = jobs.find(j => j.id === app.jobId);
    const test = tests.find(t => t.id === job?.testId);
    if (test) {
      openTestSession(app, test);
    }
  };

  const handleCompleteTest = () => {
    if (!takingTest) return;
    let score = 0;
    takingTest.test.questions.forEach(q => {
      if (answers[q.id] === q.correctAnswer) {
        score += q.points;
      }
    });
    
    const maxScore = takingTest.test.questions.reduce((acc, q) => acc + q.points, 0);
    const percentScore = (score / maxScore) * 100;
    
    onFinishTest(takingTest.appId, percentScore);
    setTakingTest(null);
  };

  const getJobStatusBadge = (status: ApplicationStatus) => {
    const config: Record<string, { label: string; class: string }> = {
      [ApplicationStatus.PENDING_CV]: { label: 'Currículo Enviado', class: 'bg-blue-100 text-blue-800' },
      [ApplicationStatus.DOCUMENTS_APPROVED]: { label: 'Documentos Aprovados', class: 'bg-emerald-100 text-emerald-800' },
      [ApplicationStatus.DOCUMENTS_REJECTED]: { label: 'Documentos Reprovados', class: 'bg-red-100 text-red-800' },
      [ApplicationStatus.PENDING_TEST]: { label: 'Aguardando Teste', class: 'bg-yellow-100 text-yellow-800' },
      [ApplicationStatus.TEST_IN_PROGRESS]: { label: 'Teste Pendente', class: 'bg-orange-100 text-orange-800' },
      [ApplicationStatus.PENDING_REVIEW]: { label: 'Em Avaliação', class: 'bg-purple-100 text-purple-800' },
      [ApplicationStatus.APPROVED_FOR_INTERVIEW]: { label: 'Entrevista Agendada', class: 'bg-green-100 text-green-800' },
      [ApplicationStatus.REJECTED]: { label: 'Não Selecionado', class: 'bg-red-100 text-red-800' },
    };
    const c = config[status] || { label: status, class: 'bg-gray-100 text-gray-800' };
    return <span className={`px-2 py-1 rounded-full text-xs font-medium ${c.class}`}>{c.label}</span>;
  };

  if (takingTest) {
    const currentQuestion = takingTest.test.questions[currentQuestionIndex];
    return (
      <div className="max-w-4xl mx-auto py-12 px-4">
        <div className="bg-white rounded-3xl shadow-2xl overflow-hidden border border-green-100">
          <div className="bg-green-700 p-6 flex justify-between items-center text-white">
            <div>
              <h2 className="text-xl font-bold">{takingTest.test.title}</h2>
              <p className="text-xs text-green-200 mt-1 uppercase tracking-widest font-bold">Sistema Americano V/F</p>
            </div>
            <div className="flex items-center gap-2 font-mono text-xl bg-black/20 px-4 py-2 rounded-2xl border border-white/10">
              <Clock size={20} className="text-green-300" />
              {Math.floor(timeLeft / 60)}:{(timeLeft % 60).toString().padStart(2, '0')}
            </div>
          </div>
          
          <div className="p-10">
            <div className="mb-8 flex gap-2">
              {takingTest.test.questions.map((_, i) => (
                <div key={i} className={`h-1.5 flex-1 rounded-full transition-all duration-500 ${i <= currentQuestionIndex ? 'bg-green-600' : 'bg-gray-100'}`} />
              ))}
            </div>

            <div className="mb-10 text-center sm:text-left">
              <span className="inline-block px-3 py-1 bg-green-50 text-green-700 rounded-lg text-xs font-bold mb-4">
                Questão {currentQuestionIndex + 1} de {takingTest.test.questions.length}
              </span>
              <h3 className="text-2xl font-bold text-gray-900 leading-tight">{currentQuestion.text}</h3>
              <p className="text-gray-400 text-sm mt-3 flex items-center gap-1">
                <AlertTriangle size={14} className="text-amber-500" /> Julgue a afirmação acima como verdadeira ou falsa.
              </p>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-6">
              <button
                onClick={() => setAnswers(prev => ({ ...prev, [currentQuestion.id]: 'TRUE' }))}
                className={`flex flex-col items-center justify-center p-8 rounded-3xl border-4 transition-all group ${
                  answers[currentQuestion.id] === 'TRUE' 
                    ? 'border-green-600 bg-green-50 shadow-xl shadow-green-100' 
                    : 'border-gray-100 hover:border-green-200 hover:bg-green-50/10'
                }`}
              >
                <div className={`w-16 h-16 rounded-full flex items-center justify-center mb-4 transition-colors ${
                  answers[currentQuestion.id] === 'TRUE' ? 'bg-green-600 text-white' : 'bg-gray-100 text-gray-400 group-hover:bg-green-100 group-hover:text-green-600'
                }`}>
                  <CheckCircle size={32} />
                </div>
                <span className={`text-xl font-black uppercase tracking-widest ${
                  answers[currentQuestion.id] === 'TRUE' ? 'text-green-700' : 'text-gray-400'
                }`}>Verdadeiro</span>
              </button>

              <button
                onClick={() => setAnswers(prev => ({ ...prev, [currentQuestion.id]: 'FALSE' }))}
                className={`flex flex-col items-center justify-center p-8 rounded-3xl border-4 transition-all group ${
                  answers[currentQuestion.id] === 'FALSE' 
                    ? 'border-red-600 bg-red-50 shadow-xl shadow-red-100' 
                    : 'border-gray-100 hover:border-red-200 hover:bg-red-50/10'
                }`}
              >
                <div className={`w-16 h-16 rounded-full flex items-center justify-center mb-4 transition-colors ${
                  answers[currentQuestion.id] === 'FALSE' ? 'bg-red-600 text-white' : 'bg-gray-100 text-gray-400 group-hover:bg-red-100 group-hover:text-red-600'
                }`}>
                  <XCircle size={32} />
                </div>
                <span className={`text-xl font-black uppercase tracking-widest ${
                  answers[currentQuestion.id] === 'FALSE' ? 'text-red-700' : 'text-gray-400'
                }`}>Falso</span>
              </button>
            </div>

            <div className="mt-16 flex justify-between items-center">
              <button
                disabled={currentQuestionIndex === 0}
                onClick={() => setCurrentQuestionIndex(prev => prev - 1)}
                className="px-6 py-2 text-gray-400 font-bold hover:text-gray-600 disabled:opacity-30 transition-colors"
              >
                ← Voltar
              </button>
              
              <div className="flex gap-4">
                {currentQuestionIndex < takingTest.test.questions.length - 1 ? (
                  <button
                    onClick={() => setCurrentQuestionIndex(prev => prev + 1)}
                    className="px-10 py-4 bg-green-600 text-white rounded-2xl font-bold hover:bg-green-700 transition-all shadow-lg shadow-green-100 flex items-center gap-2"
                  >
                    Próxima Questão
                  </button>
                ) : (
                  <button
                    onClick={handleCompleteTest}
                    className="px-10 py-4 bg-green-800 text-white rounded-2xl font-bold hover:bg-green-900 transition-all shadow-lg shadow-green-200 flex items-center gap-2"
                  >
                    Finalizar Avaliação <Send size={18} />
                  </button>
                )}
              </div>
            </div>
          </div>
        </div>
      </div>
    );
  }

  return (
    <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
      <style>{`
        @keyframes slowFadePulse {
          0% { opacity: 1; }
          35% { opacity: 1; }
          55% { opacity: 0.08; }
          72% { opacity: 0.08; }
          100% { opacity: 1; }
        }
      `}</style>
      <div className="flex gap-8 border-b border-gray-100 mb-8">
        {[
          { id: 'jobs', label: 'Vagas Disponíveis' },
          { id: 'applications', label: 'Minhas Candidaturas' },
          { id: 'profile', label: 'O Meu Perfil' }
        ].map(tab => (
          <button 
            key={tab.id}
            onClick={() => setActiveTab(tab.id)}
            className={`pb-4 px-2 text-sm font-bold transition-colors border-b-2 ${activeTab === tab.id ? 'border-green-500 text-green-700' : 'border-transparent text-gray-400 hover:text-gray-700'}`}
          >
            {tab.label}
          </button>
        ))}
      </div>

      {activeTab === 'jobs' && (
        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 animate-in fade-in slide-in-from-bottom-2 duration-300">
          {jobs.filter(j => j.status === 'OPEN').map((job, index) => {
            const hasApplied = applications.some(a => a.jobId === job.id);
            return (
              <div
                key={job.id}
                className="bg-white p-6 rounded-3xl shadow-sm border border-green-50 flex flex-col justify-between hover:shadow-md transition-shadow"
                style={{ animation: `slowFadePulse 14s ease-in-out ${index * 0.6}s infinite` }}
              >
                <div>
                  <div className="flex justify-between items-start mb-4">
                    <span className="px-3 py-1 bg-green-50 text-green-700 text-[10px] font-black rounded-lg uppercase tracking-widest">{job.department}</span>
                    <div className="flex items-center gap-2">
                      <span className="text-[10px] text-gray-300 font-bold uppercase">{new Date(job.createdAt).toLocaleDateString()}</span>
                      <button
                        onClick={() => setSelectedJobDetails(job)}
                        className="p-1.5 rounded-lg text-gray-400 hover:text-green-700 hover:bg-green-50 transition-colors"
                        title="Ver detalhes"
                      >
                        <MoreVertical size={16} />
                      </button>
                    </div>
                  </div>
                  <h3 className="text-xl font-bold text-gray-900 mb-2">{job.title}</h3>
                  <p className="text-gray-500 text-sm mb-4 line-clamp-3">{job.description}</p>
                </div>
                <div>
                  {hasApplied ? (
                    <div className="flex items-center gap-2 text-green-600 font-bold py-3 justify-center bg-green-50 rounded-xl">
                      <CheckCircle size={18} /> Inscrito
                    </div>
                  ) : (
                    <button 
                      onClick={async () => {
                        try {
                          setApplyingJobId(job.id);
                          const createdApp = await onApply(job.id, candidateProfile.cvName || '');
                          const linkedTest = tests.find(t => t.id === job.testId);
                          if (linkedTest) {
                            setActiveTab('applications');
                            openTestSession(createdApp, linkedTest);
                          } else {
                            setActiveTab('applications');
                          }
                        } catch {
                          // O erro já é tratado no nível da App (banner API).
                        } finally {
                          setApplyingJobId(null);
                        }
                      }}
                      disabled={applyingJobId === job.id}
                      className="w-full py-4 bg-green-600 text-white rounded-2xl font-bold hover:bg-green-700 transition-colors flex items-center justify-center gap-2 shadow-sm"
                    >
                      {applyingJobId === job.id ? 'A processar...' : 'Candidatar-se'} <Upload size={18} />
                    </button>
                  )}
                </div>
              </div>
            );
          })}
        </div>
      )}

      {activeTab === 'applications' && (
        <div className="space-y-4 animate-in fade-in slide-in-from-bottom-2 duration-300">
          {latestApplication && (
            <div className="grid grid-cols-1 lg:grid-cols-3 gap-4">
              <div className="bg-white rounded-3xl border border-gray-100 p-5">
                <p className="text-[10px] font-black uppercase tracking-widest text-gray-400 mb-2">Processo em tempo real</p>
                <p className="text-xl font-black text-gray-900 mb-2">
                  {getJobStatusBadge(latestApplication.status)}
                </p>
                <div className="w-full h-2 bg-gray-100 rounded-full overflow-hidden">
                  <div
                    className="h-full bg-green-600 transition-all duration-700"
                    style={{ width: `${getProgressFromStatus(latestApplication.status)}%` }}
                  />
                </div>
                <p className="text-xs text-gray-500 mt-2">
                  Progresso estimado: {getProgressFromStatus(latestApplication.status)}%
                </p>
              </div>

              <div className="bg-white rounded-3xl border border-gray-100 p-5">
                <p className="text-[10px] font-black uppercase tracking-widest text-gray-400 mb-2">Proximos passos e prazos</p>
                <p className="text-sm font-bold text-gray-900">{getNextStepText(latestApplication.status)}</p>
                <p className="text-xs text-gray-500 mt-2">
                  Prazo da vaga: {
                    (() => {
                      const job = jobs.find(j => j.id === latestApplication.jobId);
                      return job?.deadline ? new Date(job.deadline).toLocaleDateString() : 'Nao definido';
                    })()
                  }
                </p>
              </div>

              <div className="bg-white rounded-3xl border border-gray-100 p-5">
                <p className="text-[10px] font-black uppercase tracking-widest text-gray-400 mb-2">Feedback e avaliacao</p>
                <p className="text-sm font-bold text-gray-900">
                  {typeof latestApplication.testScore === 'number'
                    ? `Nota do teste: ${latestApplication.testScore}%`
                    : 'Ainda sem nota de teste'}
                </p>
                <p className="text-xs text-gray-500 mt-2">
                  {latestApplication.feedback && latestApplication.feedback.trim() !== ''
                    ? latestApplication.feedback
                    : 'Sem feedback publicado ainda.'}
                </p>
              </div>
            </div>
          )}

          {applications.length === 0 ? (
            <div className="text-center py-24 bg-gray-50 rounded-[2rem] border-2 border-dashed border-gray-200">
              <div className="w-20 h-20 bg-white rounded-3xl flex items-center justify-center mx-auto mb-6 shadow-sm">
                <Info className="text-gray-300" size={32} />
              </div>
              <p className="text-gray-500 font-medium">Ainda não iniciou nenhuma jornada de recrutamento.</p>
              <button onClick={() => setActiveTab('jobs')} className="text-green-600 font-black mt-4 hover:underline uppercase text-xs tracking-widest">Ver Vagas Disponíveis</button>
            </div>
          ) : (
            applications.map(app => {
              const job = jobs.find(j => j.id === app.jobId);
              return (
                <div key={app.id} className="bg-white p-6 rounded-3xl shadow-sm border border-green-50 flex flex-col md:flex-row md:items-center justify-between gap-6 hover:border-green-200 transition-all">
                  <div className="flex gap-5 items-center">
                    <div className="w-14 h-14 bg-green-50 rounded-2xl flex items-center justify-center text-green-600 shrink-0">
                      <Briefcase size={28} />
                    </div>
                    <div>
                      <h4 className="font-bold text-gray-900 text-lg">{job?.title}</h4>
                      <div className="flex items-center gap-3 mt-1.5">
                        <span className="text-xs text-gray-400 font-medium">Candidatou-se em: {new Date(app.appliedAt).toLocaleDateString()}</span>
                        {getJobStatusBadge(app.status)}
                      </div>
                    </div>
                  </div>
                  
                  <div className="flex items-center gap-4">
                    {(app.status === ApplicationStatus.PENDING_TEST || app.status === ApplicationStatus.TEST_IN_PROGRESS) && (
                      <button 
                        onClick={() => handleStartTest(app)}
                        className="px-8 py-3 bg-green-700 text-white rounded-2xl font-bold hover:bg-green-800 transition-all shadow-lg shadow-green-100 flex items-center gap-2"
                      >
                        {app.status === ApplicationStatus.TEST_IN_PROGRESS ? 'Continuar Teste V/F' : 'Iniciar Teste V/F'} <Send size={16} />
                      </button>
                    )}
                    {app.status === ApplicationStatus.APPROVED_FOR_INTERVIEW && (
                      <div className="bg-green-50 px-5 py-3 rounded-2xl border border-green-100">
                        <p className="text-[10px] font-black text-green-800 uppercase mb-1 tracking-widest">Entrevista Agendada</p>
                        <p className="text-sm text-green-700 flex items-center gap-2 font-bold">
                          <CalendarCheck size={14} /> {new Date(app.interviewDate!).toLocaleString()}
                        </p>
                      </div>
                    )}
                    <button className="p-3 text-gray-300 hover:text-green-600 transition-colors">
                      <Info size={24} />
                    </button>
                  </div>

                  <div className="w-full md:w-72 bg-gray-50 rounded-2xl border border-gray-100 p-3">
                    <p className="text-[10px] font-black uppercase tracking-widest text-gray-400 mb-1">Historico</p>
                    <p className="text-xs text-gray-600">Inscricao: {new Date(app.appliedAt).toLocaleString()}</p>
                    {app.testCompletedAt && (
                      <p className="text-xs text-gray-600">Teste concluido: {new Date(app.testCompletedAt).toLocaleString()}</p>
                    )}
                    {app.interviewDate && (
                      <p className="text-xs text-gray-600">Entrevista: {new Date(app.interviewDate).toLocaleString()}</p>
                    )}
                    {app.feedback && (
                      <p className="text-xs text-gray-600 mt-1">Feedback: {app.feedback}</p>
                    )}
                  </div>
                </div>
              );
            })
          )}
        </div>
      )}

      {activeTab === 'profile' && (
        <div className="grid grid-cols-1 lg:grid-cols-3 gap-8 animate-in fade-in slide-in-from-bottom-2 duration-300">
          {/* Perfil Sidebar */}
          <div className="space-y-6">
            <div className="bg-white rounded-[2rem] border border-green-100 overflow-hidden shadow-sm">
              <div className="h-24 bg-green-700" />
              <div className="px-6 pb-8 -mt-12 text-center">
                <div className="relative inline-block mx-auto">
                  <div className="w-24 h-24 rounded-3xl border-4 border-white overflow-hidden shadow-lg bg-green-600 text-white flex items-center justify-center text-4xl font-bold">
                    {user.avatar ? (
                      <img src={user.avatar} alt="Perfil" className="w-full h-full object-cover" />
                    ) : (
                      candidateProfile.name.charAt(0)
                    )}
                  </div>
                  <button 
                    onClick={() => avatarInputRef.current?.click()}
                    className="absolute -bottom-2 -right-2 p-2.5 bg-green-700 text-white rounded-xl shadow-lg border-2 border-white hover:scale-110 transition-transform"
                  >
                    <Camera size={16} />
                  </button>
                  <input
                    type="file"
                    ref={avatarInputRef}
                    className="hidden"
                    accept="image/*"
                    onChange={(e) => {
                      const file = e.target.files?.[0];
                      if (!file) return;
                      const reader = new FileReader();
                      reader.onload = async () => {
                        const avatarDataUrl = String(reader.result || '');
                        if (!avatarDataUrl.startsWith('data:image/')) return;
                        try {
                          await updateProfile(user.id, { avatar: avatarDataUrl });
                        } catch {
                          // Falha silenciosa para não quebrar fluxo do utilizador.
                        }
                      };
                      reader.readAsDataURL(file);
                    }}
                  />
                </div>
                
                <h3 className="mt-4 text-xl font-bold text-gray-900">{candidateProfile.name}</h3>
                <p className="text-gray-500 text-sm">{candidateProfile.email}</p>
                
                <div className="mt-6 space-y-3">
                   <div className="flex items-center gap-3 text-sm text-gray-600 bg-gray-50 p-3 rounded-xl">
                      <MapPin size={16} className="text-green-600" />
                      <span className="text-black font-medium">{candidateProfile.location}</span>
                   </div>
                   <div className="flex items-center gap-3 text-sm text-gray-600 bg-gray-50 p-3 rounded-xl">
                      <Linkedin size={16} className="text-green-600" />
                      <span className="truncate text-black font-medium">{candidateProfile.linkedin}</span>
                   </div>
                </div>
              </div>
            </div>

            <div className="bg-white rounded-[2rem] border border-green-100 p-6 shadow-sm space-y-6">
              <h4 className="font-bold flex items-center gap-2 text-green-700">
                <FileText size={20} /> Documentação (PDF)
              </h4>
              
              <div className="space-y-4">
                {/* Currículo */}
                <div className="p-4 bg-gray-50 rounded-2xl border border-gray-100">
                  <p className="text-[10px] font-black text-gray-400 uppercase tracking-widest mb-2">Currículo Vitae</p>
                  <div className="flex items-center justify-between gap-2">
                    <span className="text-xs font-bold truncate text-gray-700">{candidateProfile.cvName || 'Não inserido'}</span>
                    <button 
                      onClick={() => cvInputRef.current?.click()}
                      className="p-2 bg-green-100 text-green-700 rounded-lg hover:bg-green-200 transition-colors"
                    >
                      <Upload size={14} />
                    </button>
                  </div>
                  <input
                    type="file" 
                    ref={cvInputRef}
                    className="hidden" 
                    accept=".pdf" 
                    onChange={async (e) => {
                      const file = e.target.files?.[0];
                      if (!file) return;
                      if (!file.name.toLowerCase().endsWith('.pdf')) return;
                      const reader = new FileReader();
                      reader.onload = async () => {
                        const cvPdfDataUrl = String(reader.result || '');
                        if (!cvPdfDataUrl.startsWith('data:application/pdf')) return;
                        try {
                          await updateProfile(user.id, { cvPdfDataUrl, cvPdfName: file.name });
                          setCandidateProfile(prev => ({ ...prev, cvName: file.name }));
                        } catch {
                          // Falha silenciosa.
                        }
                      };
                      reader.readAsDataURL(file);
                    }}
                  />
                </div>

                {/* Bilhete de Identidade */}
                <div className="p-4 bg-gray-50 rounded-2xl border border-gray-100">
                  <p className="text-[10px] font-black text-gray-400 uppercase tracking-widest mb-2">Bilhete de Identidade (BI)</p>
                  <div className="flex items-center justify-between gap-2">
                    <span className="text-xs font-bold truncate text-gray-700">{candidateProfile.biName || 'Não inserido'}</span>
                    <button 
                      onClick={() => biInputRef.current?.click()}
                      className="p-2 bg-green-100 text-green-700 rounded-lg hover:bg-green-200 transition-colors"
                    >
                      <Upload size={14} />
                    </button>
                  </div>
                  <input
                    type="file" 
                    ref={biInputRef} 
                    className="hidden" 
                    accept=".pdf" 
                    onChange={(e) => {
                      const file = e.target.files?.[0];
                      if (!file) return;
                      if (!file.name.toLowerCase().endsWith('.pdf')) return;
                      const reader = new FileReader();
                      reader.onload = async () => {
                        const biPdfDataUrl = String(reader.result || '');
                        if (!biPdfDataUrl.startsWith('data:application/pdf')) return;
                        try {
                          await updateProfile(user.id, { biPdfDataUrl, biPdfName: file.name });
                          setCandidateProfile(prev => ({ ...prev, biName: file.name }));
                        } catch {
                          // Falha silenciosa.
                        }
                      };
                      reader.readAsDataURL(file);
                    }}
                  />
                </div>

                {/* Certificado ou Diploma */}
                <div className="p-4 bg-gray-50 rounded-2xl border border-gray-100">
                  <p className="text-[10px] font-black text-gray-400 uppercase tracking-widest mb-2">Certificado ou Diploma</p>
                  <div className="flex items-center justify-between gap-2">
                    <span className="text-xs font-bold truncate text-gray-700">{candidateProfile.diplomaName || 'Não inserido'}</span>
                    <button 
                      onClick={() => diplomaInputRef.current?.click()}
                      className="p-2 bg-green-100 text-green-700 rounded-lg hover:bg-green-200 transition-colors"
                    >
                      <Upload size={14} />
                    </button>
                  </div>
                  <input
                    type="file" 
                    ref={diplomaInputRef} 
                    className="hidden" 
                    accept=".pdf" 
                    onChange={(e) => {
                      const file = e.target.files?.[0];
                      if (!file) return;
                      if (!file.name.toLowerCase().endsWith('.pdf')) return;
                      const reader = new FileReader();
                      reader.onload = async () => {
                        const diplomaPdfDataUrl = String(reader.result || '');
                        if (!diplomaPdfDataUrl.startsWith('data:application/pdf')) return;
                        try {
                          await updateProfile(user.id, { diplomaPdfDataUrl, diplomaPdfName: file.name });
                          setCandidateProfile(prev => ({ ...prev, diplomaName: file.name }));
                        } catch {
                          // Falha silenciosa.
                        }
                      };
                      reader.readAsDataURL(file);
                    }}
                  />
                </div>
              </div>
            </div>
          </div>

          {/* Dados do Perfil */}
          <div className="lg:col-span-2 space-y-6">
            <div className="bg-white rounded-[2rem] border border-gray-100 shadow-sm overflow-hidden">
              <div className="p-6 border-b border-gray-50 bg-gray-50/50 flex justify-between items-center">
                <div className="flex items-center gap-3">
                  <UserIcon className="text-green-700" size={20} />
                  <h3 className="font-bold text-gray-900">Dados do Candidato</h3>
                </div>
                {!isEditing ? (
                  <button onClick={() => setIsEditing(true)} className="text-sm font-bold text-green-700 hover:underline">Editar Dados</button>
                ) : (
                  <button onClick={() => setIsEditing(false)} className="text-sm font-bold text-gray-400">Cancelar</button>
                )}
              </div>
              
              <div className="p-8 space-y-6">
                <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                   <div className="space-y-1.5">
                     <label className="text-xs font-black text-black uppercase tracking-widest">Nome Completo</label>
                     <input 
                       disabled={!isEditing}
                       type="text" 
                       value={candidateProfile.name}
                       onChange={e => setCandidateProfile({...candidateProfile, name: e.target.value})}
                       className="w-full px-4 py-3 bg-gray-50 rounded-xl outline-none focus:ring-2 focus:ring-green-500 font-medium text-black disabled:opacity-80"
                     />
                   </div>
                   <div className="space-y-1.5">
                     <label className="text-xs font-black text-black uppercase tracking-widest">Telefone</label>
                     <input 
                       disabled={!isEditing}
                       type="text" 
                       value={candidateProfile.phone}
                       onChange={e => setCandidateProfile({...candidateProfile, phone: e.target.value})}
                       className="w-full px-4 py-3 bg-gray-50 rounded-xl outline-none focus:ring-2 focus:ring-green-500 font-medium text-black disabled:opacity-80"
                     />
                   </div>
                   <div className="space-y-1.5">
                     <label className="text-xs font-black text-black uppercase tracking-widest">Habilitações Literárias</label>
                     <div className="relative">
                       <GraduationCap className="absolute left-3 top-1/2 -translate-y-1/2 text-gray-300" size={18} />
                       <input 
                         disabled={!isEditing}
                         type="text" 
                         value={candidateProfile.education}
                         onChange={e => setCandidateProfile({...candidateProfile, education: e.target.value})}
                         className="w-full pl-10 pr-4 py-3 bg-gray-50 rounded-xl outline-none focus:ring-2 focus:ring-green-500 font-medium text-black disabled:opacity-80"
                       />
                     </div>
                   </div>
                   <div className="space-y-1.5">
                     <label className="text-xs font-black text-black uppercase tracking-widest">Localidade</label>
                     <div className="relative">
                       <MapPin className="absolute left-3 top-1/2 -translate-y-1/2 text-gray-300" size={18} />
                       <input 
                         disabled={!isEditing}
                         type="text" 
                         value={candidateProfile.location}
                         onChange={e => setCandidateProfile({...candidateProfile, location: e.target.value})}
                         className="w-full pl-10 pr-4 py-3 bg-gray-50 rounded-xl outline-none focus:ring-2 focus:ring-green-500 font-medium text-black disabled:opacity-80"
                       />
                     </div>
                   </div>
                </div>

                <div className="space-y-1.5">
                   <label className="text-xs font-black text-black uppercase tracking-widest">Resumo Profissional</label>
                   <textarea 
                     disabled={!isEditing}
                     rows={4}
                     value={candidateProfile.experience}
                     onChange={e => setCandidateProfile({...candidateProfile, experience: e.target.value})}
                     className="w-full px-4 py-3 bg-gray-50 rounded-xl outline-none focus:ring-2 focus:ring-green-500 font-medium text-black disabled:opacity-80 resize-none"
                   />
                </div>

                {isEditing && (
                  <div className="flex justify-end pt-4">
                    <button 
                      onClick={async () => {
                        try {
                          setSavingProfile(true);
                          await updateProfile(user.id, {
                            name: candidateProfile.name,
                            email: candidateProfile.email,
                            phone: candidateProfile.phone,
                          });
                          setIsEditing(false);
                        } finally {
                          setSavingProfile(false);
                        }
                      }}
                      disabled={savingProfile}
                      className="px-10 py-3 bg-green-700 text-white rounded-xl font-bold flex items-center gap-2 shadow-lg shadow-green-100 hover:bg-green-800 transition-all"
                    >
                      <Save size={18} /> {savingProfile ? 'A guardar...' : 'Salvar Perfil'}
                    </button>
                  </div>
                )}
              </div>
            </div>

            <div className="bg-amber-50 border border-amber-100 rounded-[2rem] p-6 flex gap-4">
               <div className="p-3 bg-white rounded-2xl text-amber-600 shadow-sm shrink-0 h-fit">
                 <AlertTriangle size={20} />
               </div>
               <div>
                 <h4 className="font-bold text-amber-900 text-sm">Dica de Sucesso</h4>
                 <p className="text-xs text-amber-700 mt-1 leading-relaxed">
                   Mantenha o seu perfil atualizado. Candidatos com informações completas e currículos recentes têm uma taxa de resposta 40% superior.
                   Não se esqueça de verificar o seu e-mail regularmente para notificações de entrevistas.
                 </p>
               </div>
            </div>
          </div>
        </div>
      )}

      {selectedJobDetails && (
        <div className="fixed inset-0 z-50 bg-black/40 p-4 flex items-center justify-center">
          <div className="w-full max-w-2xl bg-white rounded-3xl border border-green-100 shadow-2xl overflow-hidden">
            <div className="px-6 py-4 border-b border-gray-100 flex items-start justify-between gap-4">
              <div>
                <p className="text-[10px] font-black uppercase tracking-widest text-green-700">{selectedJobDetails.department}</p>
                <h3 className="text-2xl font-bold text-gray-900 mt-1">{selectedJobDetails.title}</h3>
              </div>
              <button
                onClick={() => setSelectedJobDetails(null)}
                className="p-2 rounded-xl text-gray-400 hover:text-gray-700 hover:bg-gray-50 transition-colors"
              >
                <X size={20} />
              </button>
            </div>

            <div className="px-6 py-5 space-y-5 max-h-[70vh] overflow-y-auto">
              <div>
                <p className="text-[11px] font-black uppercase tracking-widest text-gray-500 mb-2">Descrição</p>
                <p className="text-sm text-gray-700 leading-relaxed">{selectedJobDetails.description || 'Sem descrição disponível.'}</p>
              </div>

              <div>
                <p className="text-[11px] font-black uppercase tracking-widest text-gray-500 mb-2">Requisitos</p>
                {selectedJobDetails.requirements.length === 0 ? (
                  <p className="text-sm text-gray-600">Sem requisitos adicionais.</p>
                ) : (
                  <ul className="space-y-2">
                    {selectedJobDetails.requirements.map((requirement, idx) => (
                      <li key={`${selectedJobDetails.id}-${idx}`} className="text-sm text-gray-700 bg-gray-50 border border-gray-100 rounded-xl px-3 py-2">
                        {requirement}
                      </li>
                    ))}
                  </ul>
                )}
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div className="bg-green-50 border border-green-100 rounded-xl px-3 py-2">
                  <p className="text-[10px] uppercase font-black tracking-widest text-green-700">Publicado em</p>
                  <p className="text-sm font-semibold text-green-900">{new Date(selectedJobDetails.createdAt).toLocaleDateString()}</p>
                </div>
                <div className="bg-blue-50 border border-blue-100 rounded-xl px-3 py-2">
                  <p className="text-[10px] uppercase font-black tracking-widest text-blue-700">Prazo</p>
                  <p className="text-sm font-semibold text-blue-900">{selectedJobDetails.deadline ? new Date(selectedJobDetails.deadline).toLocaleDateString() : 'Não definido'}</p>
                </div>
              </div>
            </div>
          </div>
        </div>
      )}

      {pendingTestPrompt && !takingTest && (
        <div className="fixed inset-0 z-[60] bg-black/45 p-4 flex items-center justify-center">
          <div className="w-full max-w-lg bg-white rounded-3xl border border-green-100 shadow-2xl p-6">
            <p className="text-[10px] uppercase tracking-widest font-black text-green-700 mb-2">Teste obrigatório</p>
            <h3 className="text-xl font-black text-gray-900">Conclua o teste para avançar</h3>
            <p className="text-sm text-gray-600 mt-2">
              A candidatura para esta vaga só avança após a realização do teste online.
            </p>
            <div className="mt-4 bg-gray-50 border border-gray-100 rounded-xl p-3">
              <p className="text-xs text-gray-500">Vaga</p>
              <p className="text-sm font-bold text-gray-900">
                {jobs.find(j => j.id === pendingTestPrompt.app.jobId)?.title || pendingTestPrompt.app.jobId}
              </p>
              <p className="text-xs text-gray-500 mt-2">Teste</p>
              <p className="text-sm font-bold text-gray-900">{pendingTestPrompt.test.title}</p>
            </div>
            <div className="mt-6 flex justify-end gap-3">
              <button
                onClick={() => {
                  setDismissedPendingTests(prev => ({ ...prev, [pendingTestPrompt.app.id]: true }));
                  setPendingTestPrompt(null);
                }}
                className="px-4 py-2 rounded-xl text-sm font-bold text-gray-500 hover:bg-gray-100"
              >
                Depois
              </button>
              <button
                onClick={() => openTestSession(pendingTestPrompt.app, pendingTestPrompt.test)}
                className="px-6 py-2.5 rounded-xl text-sm font-bold bg-green-700 text-white hover:bg-green-800"
              >
                Iniciar agora
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};

export default CandidatePortal;
