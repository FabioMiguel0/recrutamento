import React, { useMemo, useState } from 'react';
import { Application, ApplicationStatus, Job } from '../types';
import { Search, User as UserIcon, FileText, Download, X, Trash2 } from 'lucide-react';

interface ManagerCandidatesProps {
  applications: Application[];
  jobs: Job[];
  onUpdateStatus: (appId: string, status: ApplicationStatus) => void;
  onDeleteApplication: (appId: string) => void;
}

const statusLabel = (status: ApplicationStatus): string => {
  switch (status) {
    case ApplicationStatus.PENDING_CV:
      return 'Documentos submetidos';
    case ApplicationStatus.DOCUMENTS_APPROVED:
      return 'Documentos aprovados';
    case ApplicationStatus.DOCUMENTS_REJECTED:
      return 'Documentos rejeitados';
    case ApplicationStatus.PENDING_TEST:
      return 'Aprovado para teste';
    case ApplicationStatus.TEST_IN_PROGRESS:
      return 'Teste em curso';
    case ApplicationStatus.PENDING_REVIEW:
      return 'Em avaliação';
    case ApplicationStatus.APPROVED_FOR_INTERVIEW:
      return 'Entrevista';
    case ApplicationStatus.INTERVIEWED:
      return 'Entrevistado';
    case ApplicationStatus.REJECTED:
      return 'Reprovado';
    case ApplicationStatus.HIRED:
      return 'Contratado';
    default:
      return status;
  }
};

const statusBadgeClass = (status: ApplicationStatus): string => {
  switch (status) {
    case ApplicationStatus.DOCUMENTS_APPROVED:
      return 'bg-emerald-100 text-emerald-700';
    case ApplicationStatus.DOCUMENTS_REJECTED:
    case ApplicationStatus.REJECTED:
      return 'bg-red-100 text-red-700';
    case ApplicationStatus.APPROVED_FOR_INTERVIEW:
    case ApplicationStatus.HIRED:
      return 'bg-blue-100 text-blue-700';
    default:
      return 'bg-gray-100 text-gray-600';
  }
};

const canPreview = (cvUrl?: string): boolean => {
  if (!cvUrl) return false;
  const value = cvUrl.trim().toLowerCase();
  return value.startsWith('data:application/pdf');
};

const candidateDisplayName = (app: Application): string => {
  if (app.candidateName && app.candidateName.trim() !== '') return app.candidateName;
  if (app.candidateEmail && app.candidateEmail.trim() !== '') return app.candidateEmail;
  return 'Candidato';
};

const ManagerCandidates: React.FC<ManagerCandidatesProps> = ({ applications, jobs, onUpdateStatus, onDeleteApplication }) => {
  const [searchTerm, setSearchTerm] = useState('');
  const [statusFilter, setStatusFilter] = useState<string>('ALL');
  const [selectedApp, setSelectedApp] = useState<Application | null>(null);

  const filteredApps = useMemo(() => applications.filter(app => {
    const job = jobs.find(j => j.id === app.jobId);
    const text = searchTerm.toLowerCase();
    const matchesSearch =
      (job?.title || '').toLowerCase().includes(text) ||
      candidateDisplayName(app).toLowerCase().includes(text);

    const matchesStatus = statusFilter === 'ALL' || app.status === statusFilter;
    return matchesSearch && matchesStatus;
  }), [applications, jobs, searchTerm, statusFilter]);

  return (
    <div className="space-y-6">
      <header>
        <h1 className="text-2xl font-bold text-gray-900">Gestão de Candidatos</h1>
        <p className="text-gray-500">Analise documentos e gere o progresso dos talentos.</p>
      </header>

      <div className="bg-white p-4 rounded-xl shadow-sm border border-green-50">
        <div className="flex flex-col md:flex-row gap-4 mb-6">
          <div className="relative flex-1">
            <Search className="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400" size={18} />
            <input
              type="text"
              placeholder="Pesquisar por vaga ou candidato..."
              className="w-full pl-10 pr-4 py-2 bg-gray-50 rounded-lg border-transparent focus:bg-white focus:border-green-500 outline-none transition-all"
              value={searchTerm}
              onChange={(e) => setSearchTerm(e.target.value)}
            />
          </div>
          <select
            className="px-4 py-2 bg-gray-50 rounded-lg border-transparent focus:bg-white focus:border-green-500 outline-none"
            value={statusFilter}
            onChange={(e) => setStatusFilter(e.target.value)}
          >
            <option value="ALL">Todos os estados</option>
            <option value={ApplicationStatus.PENDING_CV}>Documentos Submetidos</option>
            <option value={ApplicationStatus.DOCUMENTS_APPROVED}>Documentos Aprovados</option>
            <option value={ApplicationStatus.DOCUMENTS_REJECTED}>Documentos Rejeitados</option>
            <option value={ApplicationStatus.PENDING_TEST}>Aprovado p/ Teste</option>
            <option value={ApplicationStatus.PENDING_REVIEW}>Em Avaliação</option>
            <option value={ApplicationStatus.APPROVED_FOR_INTERVIEW}>Entrevista</option>
            <option value={ApplicationStatus.REJECTED}>Reprovado</option>
          </select>
        </div>

        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="text-left text-xs font-bold text-gray-400 uppercase tracking-wider border-b border-gray-50">
                <th className="pb-4 pl-4">Candidato / Vaga</th>
                <th className="pb-4">Estado Atual</th>
                <th className="pb-4">Nota / Observação</th>
                <th className="pb-4">Data Inscrição</th>
                <th className="pb-4 pr-4 text-right">Ações</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-gray-50">
              {filteredApps.map(app => {
                const job = jobs.find(j => j.id === app.jobId);
                return (
                  <tr key={app.id} className="hover:bg-gray-50/50 transition-colors">
                    <td className="py-4 pl-4">
                      <div className="flex items-center gap-3">
                        <div className="w-10 h-10 bg-green-100 rounded-full flex items-center justify-center text-green-700">
                          <UserIcon size={20} />
                        </div>
                    <div>
                      <div className="font-bold text-gray-900">{candidateDisplayName(app)}</div>
                      {app.candidateEmail && (
                        <div className="text-xs text-gray-400">{app.candidateEmail}</div>
                      )}
                      <div className="text-xs text-green-600 font-medium">{job?.title}</div>
                    </div>
                      </div>
                    </td>
                    <td className="py-4">
                      <span className={`px-2 py-1 rounded-full text-xs font-bold ${statusBadgeClass(app.status)}`}>
                        {statusLabel(app.status)}
                      </span>
                    </td>
                    <td className="py-4">
                      {app.testScore !== undefined ? (
                        <div>
                          <span className={`font-bold ${app.testScore >= 70 ? 'text-green-600' : 'text-orange-600'}`}>
                            {app.testScore}% ({Math.round((app.testScore / 100) * 20)}/20)
                          </span>
                          <div className="text-xs text-gray-500">{app.feedback ? `Nota: ${app.feedback}` : 'Sem observação'}</div>
                        </div>
                      ) : (
                        <div>
                          <span className="text-gray-300">Sem nota</span>
                          <div className="text-xs text-gray-500">{app.feedback ? `Nota: ${app.feedback}` : 'Sem observação'}</div>
                        </div>
                      )}
                    </td>
                    <td className="py-4 text-sm text-gray-500">
                      {new Date(app.appliedAt).toLocaleDateString()}
                    </td>
                    <td className="py-4 pr-4 text-right">
                      <div className="flex justify-end gap-2">
                        <button
                          onClick={() => setSelectedApp(app)}
                          className="p-2 text-gray-500 hover:text-green-700 hover:bg-green-50 rounded-lg"
                          title="Analisar documentos"
                        >
                          <FileText size={18} />
                        </button>
                        <button
                          onClick={() => {
                            const ok = window.confirm('Deseja eliminar esta candidatura da lista?');
                            if (ok) onDeleteApplication(app.id);
                          }}
                          className="p-2 text-gray-400 hover:text-red-800"
                          title="Eliminar candidato da lista"
                        >
                          <Trash2 size={18} />
                        </button>
                      </div>
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      </div>

      {selectedApp && (
        <div className="fixed inset-0 bg-black/50 backdrop-blur-sm z-[100] flex items-center justify-center p-4">
          <div className="bg-white w-full max-w-3xl rounded-3xl shadow-2xl overflow-hidden">
            <div className="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
              <div>
                <h3 className="text-lg font-black text-gray-900">Documentos do Candidato</h3>
                <p className="text-xs text-gray-500">{candidateDisplayName(selectedApp)}</p>
              </div>
              <button onClick={() => setSelectedApp(null)} className="p-2 text-gray-400 hover:text-gray-700 rounded-lg">
                <X size={20} />
              </button>
            </div>

            <div className="p-6 space-y-4 max-h-[70vh] overflow-y-auto">
              {[
                { label: 'Currículo (PDF)', url: selectedApp.cvUrl, fileName: selectedApp.cvFileName || `cv-${candidateDisplayName(selectedApp)}.pdf` },
                { label: 'Bilhete de Identidade (PDF)', url: selectedApp.biUrl || '', fileName: selectedApp.biFileName || `bi-${candidateDisplayName(selectedApp)}.pdf` },
                { label: 'Certificado / Diploma (PDF)', url: selectedApp.diplomaUrl || '', fileName: selectedApp.diplomaFileName || `diploma-${candidateDisplayName(selectedApp)}.pdf` },
              ].map((doc) => (
                <div key={doc.label} className="p-4 rounded-2xl border border-gray-100 bg-gray-50">
                  <div className="flex items-center justify-between gap-2 mb-3">
                    <h4 className="font-bold text-gray-800">{doc.label}</h4>
                    <button
                      onClick={() => {
                        if (!doc.url) return;
                        const link = document.createElement('a');
                        link.href = doc.url;
                        link.download = doc.fileName;
                        link.target = '_blank';
                        link.click();
                      }}
                      className="px-3 py-2 rounded-lg bg-white border border-gray-200 text-xs font-bold text-gray-700 hover:bg-gray-100 flex items-center gap-2 disabled:opacity-50"
                      disabled={!doc.url}
                    >
                      <Download size={14} /> Baixar documento
                    </button>
                  </div>

                  {doc.url ? (
                    canPreview(doc.url) ? (
                      <iframe
                        src={doc.url}
                        title={doc.label}
                        className="w-full h-[360px] rounded-xl border border-gray-200"
                      />
                    ) : (
                      <div className="text-sm text-gray-600">
                        Formato indisponível para visualização. Use o botão de download.
                      </div>
                    )
                  ) : (
                    <div className="text-sm text-red-600 font-bold">Documento não enviado.</div>
                  )}
                </div>
              ))}
            </div>

            <div className="px-6 py-4 border-t border-gray-100 bg-gray-50 flex flex-wrap gap-3 justify-end">
              <button
                onClick={() => {
                  onUpdateStatus(selectedApp.id, ApplicationStatus.DOCUMENTS_REJECTED);
                  setSelectedApp(null);
                }}
                className="px-4 py-2 rounded-xl bg-red-100 text-red-700 font-bold text-sm hover:bg-red-200"
              >
                Rejeitar documentos
              </button>
              <button
                onClick={() => {
                  onUpdateStatus(selectedApp.id, ApplicationStatus.DOCUMENTS_APPROVED);
                  setSelectedApp(null);
                }}
                className="px-4 py-2 rounded-xl bg-emerald-600 text-white font-bold text-sm hover:bg-emerald-700"
              >
                Aceitar documentos
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};

export default ManagerCandidates;
