import React, { useMemo } from 'react';
import { BarChart, Bar, XAxis, YAxis, CartesianGrid, Tooltip, ResponsiveContainer, Cell } from 'recharts';
import { Users, Briefcase, FileCheck, CalendarCheck } from 'lucide-react';
import { Application, ApplicationStatus, Job } from '../types';

interface ManagerDashboardProps {
  jobs: Job[];
  applications: Application[];
}

const StatCard = ({ title, value, icon: Icon }: { title: string; value: string; icon: React.ComponentType<any> }) => (
  <div className="bg-white p-6 rounded-xl shadow-sm border border-green-50">
    <div className="flex justify-between items-start">
      <div className="min-w-0">
        <p className="text-sm text-gray-500 font-medium truncate">{title}</p>
        <h3 className="text-2xl font-bold mt-1 text-gray-900">{value}</h3>
      </div>
      <div className="p-2 bg-green-50 rounded-lg text-green-600 shrink-0">
        <Icon size={24} />
      </div>
    </div>
  </div>
);

const ManagerDashboard: React.FC<ManagerDashboardProps> = ({ jobs, applications }) => {
  const openJobs = useMemo(() => jobs.filter(job => job.status === 'OPEN').length, [jobs]);
  const uniqueCandidates = useMemo(() => new Set(applications.map(app => app.candidateId)).size, [applications]);
  const pendingReview = useMemo(() => applications.filter(app => app.status === ApplicationStatus.PENDING_REVIEW).length, [applications]);
  const interviewsToday = useMemo(() => {
    const today = new Date();
    return applications.filter(app => {
      if (!app.interviewDate) return false;
      const d = new Date(app.interviewDate);
      return d.getFullYear() === today.getFullYear() && d.getMonth() === today.getMonth() && d.getDate() === today.getDate();
    }).length;
  }, [applications]);

  const chartData = useMemo(() => {
    const count = {
      triagem: 0,
      testes: 0,
      entrevista: 0,
      aprovados: 0,
    };

    for (const app of applications) {
      if ([ApplicationStatus.PENDING_CV, ApplicationStatus.DOCUMENTS_APPROVED, ApplicationStatus.DOCUMENTS_REJECTED].includes(app.status)) {
        count.triagem += 1;
      }
      if ([ApplicationStatus.PENDING_TEST, ApplicationStatus.TEST_IN_PROGRESS, ApplicationStatus.PENDING_REVIEW].includes(app.status)) {
        count.testes += 1;
      }
      if ([ApplicationStatus.APPROVED_FOR_INTERVIEW, ApplicationStatus.INTERVIEWED].includes(app.status)) {
        count.entrevista += 1;
      }
      if (app.status === ApplicationStatus.HIRED) {
        count.aprovados += 1;
      }
    }

    return [
      { name: 'Triagem', value: count.triagem, color: '#10b981' },
      { name: 'Testes', value: count.testes, color: '#34d399' },
      { name: 'Entrevista', value: count.entrevista, color: '#6ee7b7' },
      { name: 'Aprovados', value: count.aprovados, color: '#059669' },
    ];
  }, [applications]);

  const recentActivities = useMemo(() => {
    return [...applications]
      .sort((a, b) => new Date(b.appliedAt).getTime() - new Date(a.appliedAt).getTime())
      .slice(0, 6)
      .map((app) => {
        const candidateName = app.candidateName || app.candidateEmail || app.candidateId;
        const when = new Date(app.appliedAt);
        const job = jobs.find(j => j.id === app.jobId);
        return {
          id: app.id,
          text: `${candidateName} candidatou-se para ${job?.title || app.jobId}`,
          time: when.toLocaleString('pt-PT'),
        };
      });
  }, [applications, jobs]);

  return (
    <div className="space-y-6">
      <header>
        <h1 className="text-2xl font-bold text-gray-900">Painel de Recrutamento</h1>
        <p className="text-gray-500 text-sm sm:text-base">Resumo com dados reais armazenados no banco de dados.</p>
      </header>

      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-6">
        <StatCard title="Vagas Abertas" value={String(openJobs)} icon={Briefcase} />
        <StatCard title="Total Candidatos" value={String(uniqueCandidates)} icon={Users} />
        <StatCard title="Testes Pendentes" value={String(pendingReview)} icon={FileCheck} />
        <StatCard title="Entrevistas Hoje" value={String(interviewsToday)} icon={CalendarCheck} />
      </div>

      <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div className="lg:col-span-2 bg-white p-4 sm:p-6 rounded-xl shadow-sm border border-green-50 overflow-hidden">
          <h3 className="text-lg font-semibold mb-6">Candidatos por Fase</h3>
          <div className="h-64 sm:h-72 lg:h-80">
            <ResponsiveContainer width="100%" height="100%">
              <BarChart data={chartData}>
                <CartesianGrid strokeDasharray="3 3" vertical={false} stroke="#f0f0f0" />
                <XAxis dataKey="name" axisLine={false} tickLine={false} tick={{ fontSize: 12 }} />
                <YAxis axisLine={false} tickLine={false} tick={{ fontSize: 12 }} allowDecimals={false} />
                <Tooltip cursor={{ fill: '#f8fafc' }} />
                <Bar dataKey="value" radius={[4, 4, 0, 0]}>
                  {chartData.map((entry) => (
                    <Cell key={entry.name} fill={entry.color} />
                  ))}
                </Bar>
              </BarChart>
            </ResponsiveContainer>
          </div>
        </div>

        <div className="bg-white p-4 sm:p-6 rounded-xl shadow-sm border border-green-50">
          <h3 className="text-lg font-semibold mb-4">Atividades Recentes</h3>
          <div className="space-y-4">
            {recentActivities.length === 0 && (
              <p className="text-sm text-gray-500">Sem atividades registadas no banco.</p>
            )}
            {recentActivities.map((activity) => (
              <div key={activity.id} className="flex gap-3 pb-3 border-b border-gray-50 last:border-0">
                <div className="w-2 h-2 mt-2 rounded-full bg-green-500 flex-shrink-0" />
                <div>
                  <p className="text-sm text-gray-800 leading-tight">{activity.text}</p>
                  <span className="text-xs text-gray-400 block mt-1">{activity.time}</span>
                </div>
              </div>
            ))}
          </div>
        </div>
      </div>
    </div>
  );
};

export default ManagerDashboard;
