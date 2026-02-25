
import React, { useState } from 'react';
import { Job, OnlineTest } from '../types';
import { Plus, Edit3, Archive, Play, Pause, Search, X } from 'lucide-react';

interface ManagerJobsProps {
  jobs: Job[];
  tests: OnlineTest[];
  onAddJob: (job: Partial<Job>) => void;
  onUpdateJob: (id: string, updates: Partial<Job>) => void;
  onDeleteJob: (id: string) => void;
}

const ManagerJobs: React.FC<ManagerJobsProps> = ({ jobs, tests, onAddJob, onUpdateJob, onDeleteJob }) => {
  const [showModal, setShowModal] = useState(false);
  const [editingJob, setEditingJob] = useState<Job | null>(null);
  const [searchTerm, setSearchTerm] = useState('');

  const [formData, setFormData] = useState<Partial<Job>>({
    title: '',
    department: '',
    description: '',
    requirements: [],
    testId: tests[0]?.id || '',
    deadline: ''
  });

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (editingJob) {
      onUpdateJob(editingJob.id, formData);
    } else {
      onAddJob({ ...formData, status: 'OPEN', createdAt: new Date().toISOString() });
    }
    setShowModal(false);
    setEditingJob(null);
  };

  const filteredJobs = jobs.filter(j => 
    j.title.toLowerCase().includes(searchTerm.toLowerCase()) || 
    j.department.toLowerCase().includes(searchTerm.toLowerCase())
  );

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
          <h1 className="text-2xl font-bold text-gray-900">Gestão de Vagas</h1>
          <p className="text-gray-500">Crie e gere as oportunidades de carreira.</p>
        </div>
        <button 
          onClick={() => { setEditingJob(null); setFormData({ title: '', department: '', description: '', testId: tests[0]?.id || '' }); setShowModal(true); }}
          className="w-full sm:w-auto px-6 py-3 bg-green-600 text-white rounded-xl font-bold flex items-center justify-center gap-2 hover:bg-green-700 shadow-lg shadow-green-100 transition-all active:scale-95"
        >
          <Plus size={20} /> Nova Vaga
        </button>
      </div>

      <div className="bg-white p-4 rounded-xl shadow-sm border border-green-50">
        <div className="relative mb-6">
          <Search className="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400" size={18} />
          <input 
            type="text" 
            placeholder="Pesquisar vagas..." 
            className="w-full pl-10 pr-4 py-3 bg-gray-50 rounded-xl border-transparent focus:bg-white focus:border-green-500 outline-none transition-all"
            value={searchTerm}
            onChange={(e) => setSearchTerm(e.target.value)}
          />
        </div>

        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="text-left text-xs font-bold text-gray-400 uppercase tracking-wider border-b border-gray-50">
                <th className="pb-4 pl-4 min-w-[150px]">Vaga</th>
                <th className="pb-4 min-w-[120px]">Departamento</th>
                <th className="pb-4">Estado</th>
                <th className="pb-4">Criada em</th>
                <th className="pb-4 pr-4 text-right">Ações</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-gray-50">
              {filteredJobs.map(job => (
                <tr key={job.id} className="group hover:bg-gray-50/50 transition-colors">
                  <td className="py-4 pl-4">
                    <div className="font-bold text-gray-900">{job.title}</div>
                    <div className="text-xs text-gray-400">ID: {job.id}</div>
                  </td>
                  <td className="py-4">
                    <span className="px-2 py-1 bg-green-50 text-green-700 rounded text-xs font-medium">{job.department}</span>
                  </td>
                  <td className="py-4">
                    <span className={`px-2 py-1 rounded-full text-xs font-bold ${
                      job.status === 'OPEN' ? 'bg-emerald-100 text-emerald-700' : 
                      job.status === 'PAUSED' ? 'bg-orange-100 text-orange-700' : 'bg-gray-100 text-gray-700'
                    }`}>
                      {job.status === 'OPEN' ? 'Aberta' : job.status === 'PAUSED' ? 'Pausada' : 'Fechada'}
                    </span>
                  </td>
                  <td className="py-4 text-sm text-gray-500">
                    {new Date(job.createdAt).toLocaleDateString()}
                  </td>
                  <td className="py-4 pr-4 text-right">
                    <div className="flex justify-end gap-1 sm:gap-2">
                      <button onClick={() => { setEditingJob(job); setFormData(job); setShowModal(true); }} className="p-2 text-gray-400 hover:text-green-600 hover:bg-green-50 rounded-lg transition-colors">
                        <Edit3 size={18} />
                      </button>
                      {job.status === 'OPEN' ? (
                        <button
                          onClick={() => onUpdateJob(job.id, { status: 'ARCHIVED' })}
                          title="Fechar vaga"
                          className="p-2 text-gray-400 hover:text-orange-600 hover:bg-orange-50 rounded-lg transition-colors"
                        >
                          <Play size={18} />
                        </button>
                      ) : (
                        <button
                          onClick={() => onUpdateJob(job.id, { status: 'OPEN' })}
                          title="Reabrir vaga"
                          className="p-2 text-gray-400 hover:text-emerald-600 hover:bg-emerald-50 rounded-lg transition-colors"
                        >
                          <Pause size={18} />
                        </button>
                      )}
                      <button
                        onClick={() => {
                          const ok = window.confirm(`Deseja eliminar a vaga "${job.title}"? Esta ação é definitiva.`);
                          if (ok) onDeleteJob(job.id);
                        }}
                        title="Eliminar vaga"
                        className="p-2 text-gray-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition-colors"
                      >
                        <Archive size={18} />
                      </button>
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>

      {showModal && (
        <div className="fixed inset-0 bg-black/50 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white w-[95%] sm:w-full max-w-2xl rounded-3xl shadow-2xl overflow-hidden flex flex-col max-h-[90vh] animate-in fade-in zoom-in duration-200">
            <div className="p-6 border-b border-gray-100 flex justify-between items-center bg-gray-50/50">
              <div>
                <h3 className="text-xl font-bold text-gray-900">{editingJob ? 'Editar Vaga' : 'Criar Nova Vaga'}</h3>
                <p className="text-xs text-gray-500 mt-1">Preencha os detalhes da oportunidade de emprego.</p>
              </div>
              <button 
                onClick={() => setShowModal(false)} 
                className="p-2 text-gray-400 hover:text-gray-600 hover:bg-white rounded-full transition-colors"
              >
                <X size={20} />
              </button>
            </div>
            
            <form onSubmit={handleSubmit} className="flex-1 overflow-y-auto p-6 space-y-5 custom-scrollbar">
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div className="space-y-1.5">
                  <label className="text-xs font-bold text-gray-500 uppercase tracking-wider">Título da Vaga</label>
                  <input 
                    type="text" 
                    required 
                    placeholder="Ex: Engenheiro de Software"
                    className="w-full px-4 py-3 bg-gray-50 border-none rounded-xl focus:ring-2 focus:ring-green-500 outline-none font-medium text-gray-900 transition-all"
                    value={formData.title}
                    onChange={e => setFormData({...formData, title: e.target.value})}
                  />
                </div>
                <div className="space-y-1.5">
                  <label className="text-xs font-bold text-gray-500 uppercase tracking-wider">Departamento</label>
                  <select 
                    required 
                    className="w-full px-4 py-3 bg-gray-50 border-none rounded-xl focus:ring-2 focus:ring-green-500 outline-none font-medium text-gray-900 transition-all appearance-none cursor-pointer"
                    value={formData.department}
                    onChange={e => setFormData({...formData, department: e.target.value})}
                  >
                    <option value="">Selecione um departamento...</option>
                    <option value="Direção">Direção</option>
                    <option value="Área Pedagógica">Área Pedagógica</option>
                    <option value="Secretaria Escolar">Secretaria Escolar</option>
                    <option value="Administração e Finanças">Administração e Finanças</option>
                    <option value="Apoio ao Estudante">Apoio ao Estudante</option>
                    <option value="Serviços Gerais">Serviços Gerais</option>
                  </select>
                </div>
              </div>
              
              <div className="space-y-1.5">
                <label className="text-xs font-bold text-gray-500 uppercase tracking-wider">Descrição da Oportunidade</label>
                <textarea 
                  rows={4} 
                  required
                  placeholder="Descreva as responsabilidades e o que a vaga oferece..."
                  className="w-full px-4 py-3 bg-gray-50 border-none rounded-xl focus:ring-2 focus:ring-green-500 outline-none font-medium text-gray-900 transition-all resize-none"
                  value={formData.description}
                  onChange={e => setFormData({...formData, description: e.target.value})}
                />
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div className="space-y-1.5">
                  <label className="text-xs font-bold text-gray-500 uppercase tracking-wider">Teste em Linha Vinculado</label>
                  <select 
                    className="w-full px-4 py-3 bg-gray-50 border-none rounded-xl focus:ring-2 focus:ring-green-500 outline-none font-medium text-gray-900 transition-all appearance-none cursor-pointer"
                    value={formData.testId}
                    onChange={e => setFormData({...formData, testId: e.target.value})}
                  >
                    <option value="">Selecione um teste...</option>
                    {tests.map(t => <option key={t.id} value={t.id}>{t.title}</option>)}
                  </select>
                </div>
                <div className="space-y-1.5">
                  <label className="text-xs font-bold text-gray-500 uppercase tracking-wider">Data Limite de Inscrição</label>
                  <input 
                    type="date" 
                    className="w-full px-4 py-3 bg-gray-50 border-none rounded-xl focus:ring-2 focus:ring-green-500 outline-none font-medium text-gray-900 transition-all cursor-pointer"
                    value={formData.deadline}
                    onChange={e => setFormData({...formData, deadline: e.target.value})}
                  />
                </div>
              </div>
            </form>

            <div className="p-6 border-t border-gray-100 bg-gray-50/50 flex flex-col-reverse sm:flex-row justify-end gap-3">
              <button 
                type="button" 
                onClick={() => setShowModal(false)} 
                className="w-full sm:w-auto px-6 py-3 text-gray-500 font-bold hover:bg-gray-100 rounded-xl transition-colors"
              >
                Cancelar
              </button>
              <button 
                onClick={handleSubmit}
                type="button"
                className="w-full sm:w-auto px-10 py-3 bg-green-600 text-white rounded-xl font-bold hover:bg-green-700 transition-all shadow-lg shadow-green-100 active:scale-95"
              >
                {editingJob ? 'Salvar Alterações' : 'Publicar Vaga'}
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};

export default ManagerJobs;
