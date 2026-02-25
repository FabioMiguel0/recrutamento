import React from 'react';
import { ShieldCheck, Users, Activity, HardDrive, ArrowUpRight } from 'lucide-react';
import { Application, Job, User } from '../types';

interface AdminDashboardProps {
  managers: User[];
  jobs: Job[];
  applications: Application[];
  onManagePermissions: () => void;
}

const AdminDashboard: React.FC<AdminDashboardProps> = ({ managers, jobs, applications, onManagePermissions }) => {
  const candidatesCount = new Set(applications.map(a => a.candidateId)).size;
  const openJobs = jobs.filter(j => j.status === 'OPEN').length;

  return (
    <div className="space-y-8 animate-in fade-in duration-500">
      <header>
        <h1 className="text-2xl font-bold text-slate-900">Consola de Administração</h1>
        <p className="text-slate-500">Painel com dados reais do banco.</p>
      </header>

      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
        <div className="bg-white p-6 rounded-3xl border border-slate-100 shadow-sm">
          <div className="flex justify-between items-start mb-4">
            <div className="p-3 bg-emerald-50 text-emerald-600 rounded-2xl"><ShieldCheck size={24} /></div>
            <span className="flex items-center text-xs font-bold text-emerald-600 bg-emerald-50 px-2 py-1 rounded">ATIVO</span>
          </div>
          <h3 className="text-slate-500 text-sm font-medium">Gestores Ativos</h3>
          <p className="text-3xl font-bold text-slate-900 mt-1">{managers.length}</p>
        </div>

        <div className="bg-white p-6 rounded-3xl border border-slate-100 shadow-sm">
          <div className="flex justify-between items-start mb-4">
            <div className="p-3 bg-blue-50 text-blue-600 rounded-2xl"><Users size={24} /></div>
            <span className="text-xs font-bold text-blue-600">BD</span>
          </div>
          <h3 className="text-slate-500 text-sm font-medium">Candidatos Únicos</h3>
          <p className="text-3xl font-bold text-slate-900 mt-1">{candidatesCount}</p>
        </div>

        <div className="bg-white p-6 rounded-3xl border border-slate-100 shadow-sm">
          <div className="flex justify-between items-start mb-4">
            <div className="p-3 bg-slate-100 text-slate-600 rounded-2xl"><Activity size={24} /></div>
            <span className="text-xs font-bold text-slate-400">TOTAL</span>
          </div>
          <h3 className="text-slate-500 text-sm font-medium">Candidaturas</h3>
          <p className="text-3xl font-bold text-slate-900 mt-1">{applications.length}</p>
        </div>

        <div className="bg-white p-6 rounded-3xl border border-slate-100 shadow-sm">
          <div className="flex justify-between items-start mb-4">
            <div className="p-3 bg-amber-50 text-amber-600 rounded-2xl"><HardDrive size={24} /></div>
            <span className="text-xs font-bold text-amber-600">ABERTAS</span>
          </div>
          <h3 className="text-slate-500 text-sm font-medium">Vagas Abertas</h3>
          <p className="text-3xl font-bold text-slate-900 mt-1">{openJobs}</p>
        </div>
      </div>

      <div className="bg-white p-8 rounded-[2rem] border border-slate-100 shadow-sm">
        <h3 className="text-xl font-bold text-slate-900 mb-6">Equipa de Gestão</h3>
        <div className="space-y-4">
          {managers.length === 0 && (
            <p className="text-sm text-slate-500">Nenhum gestor registado no banco de dados.</p>
          )}
          {managers.map(member => (
            <div key={member.id} className="flex items-center justify-between">
              <div className="flex items-center gap-4">
                <div className="w-12 h-12 rounded-2xl bg-slate-100 flex items-center justify-center font-bold text-slate-600">{member.name.charAt(0)}</div>
                <div>
                  <h4 className="font-bold text-slate-900">{member.name}</h4>
                  <p className="text-xs text-slate-500">{member.email}</p>
                </div>
              </div>
              <button onClick={onManagePermissions} className="text-slate-400 hover:text-slate-600"><ArrowUpRight size={18} /></button>
            </div>
          ))}
        </div>
        <button onClick={onManagePermissions} className="mt-8 text-emerald-600 font-bold text-sm hover:underline">Gerir permissões de acesso →</button>
      </div>
    </div>
  );
};

export default AdminDashboard;
