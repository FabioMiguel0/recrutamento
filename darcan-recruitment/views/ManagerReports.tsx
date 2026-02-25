
import React, { useMemo, useState } from 'react';
import { 
  AreaChart, Area, XAxis, YAxis, CartesianGrid, Tooltip, ResponsiveContainer, 
  PieChart, Pie, Cell, BarChart, Bar
} from 'recharts';
import { 
  Download, 
  Filter, 
  TrendingUp, 
  Users, 
  Target, 
  Clock, 
  FileText,
  Calendar,
  ChevronDown,
  Printer
} from 'lucide-react';
import { Application, ApplicationStatus, Job, OnlineTest } from '../types';
import { jsPDF } from 'jspdf';

interface ManagerReportsProps {
  jobs: Job[];
  applications: Application[];
  tests: OnlineTest[];
}

const StatCard = ({ title, value, subValue, icon: Icon, colorClass }: { title: string; value: string; subValue: string; icon: React.ComponentType<any>; colorClass: string }) => (
  <div className="bg-white p-6 rounded-[2rem] border border-gray-100 shadow-sm hover:shadow-md transition-all">
    <div className="flex justify-between items-start mb-4">
      <div className={`p-3 rounded-2xl ${colorClass}`}>
        <Icon size={24} />
      </div>
      <span className="flex items-center gap-1 text-emerald-600 text-xs font-bold">
        <TrendingUp size={14} /> Banco de dados
      </span>
    </div>
    <h3 className="text-gray-500 text-xs font-black uppercase tracking-widest">{title}</h3>
    <p className="text-3xl font-black text-gray-900 mt-1">{value}</p>
    <p className="text-xs text-gray-400 mt-2 font-medium">{subValue}</p>
  </div>
);

const ManagerReports: React.FC<ManagerReportsProps> = ({ jobs, applications, tests }) => {
  const [period, setPeriod] = useState('30d');
  const [exporting, setExporting] = useState(false);
  const now = Date.now();

  const filteredApplications = useMemo(() => {
    return applications.filter(app => {
      const appliedAt = new Date(app.appliedAt).getTime();
      if (Number.isNaN(appliedAt)) return false;
      if (period === '7d') return now - appliedAt <= 7 * 86400000;
      if (period === '30d') return now - appliedAt <= 30 * 86400000;
      return now - appliedAt <= 365 * 86400000;
    });
  }, [applications, now, period]);

  const areaData = useMemo(() => {
    const months: Record<string, { sortKey: number; month: string; apps: number; hires: number }> = {};
    filteredApplications.forEach(app => {
      const date = new Date(app.appliedAt);
      const key = `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`;
      if (!months[key]) {
        months[key] = {
          sortKey: date.getFullYear() * 100 + (date.getMonth() + 1),
          month: date.toLocaleString('pt-PT', { month: 'short' }),
          apps: 0,
          hires: 0,
        };
      }
      months[key].apps += 1;
      if (app.status === ApplicationStatus.HIRED) months[key].hires += 1;
    });

    return Object.values(months)
      .sort((a, b) => a.sortKey - b.sortKey)
      .map(({ month, apps, hires }) => ({ month, apps, hires }));
  }, [filteredApplications]);

  const deptData = useMemo(() => {
    const palette = ['#059669', '#10b981', '#34d399', '#6ee7b7', '#a7f3d0'];
    const countByDept: Record<string, number> = {};
    jobs.forEach(job => {
      countByDept[job.department] = (countByDept[job.department] || 0) + 1;
    });
    const entries = Object.entries(countByDept);
    const total = entries.reduce((acc, [, value]) => acc + value, 0) || 1;
    return entries.map(([name, value], index) => ({
      name,
      value: Math.round((value / total) * 100),
      color: palette[index % palette.length],
    }));
  }, [jobs]);

  const funnelData = useMemo(() => {
    const totalApps = filteredApplications.length;
    const testStatuses = [ApplicationStatus.TEST_IN_PROGRESS, ApplicationStatus.PENDING_REVIEW, ApplicationStatus.APPROVED_FOR_INTERVIEW, ApplicationStatus.INTERVIEWED, ApplicationStatus.HIRED];
    const testsDone = filteredApplications.filter(a => testStatuses.includes(a.status)).length;
    const approvedTest = filteredApplications.filter(a => [ApplicationStatus.APPROVED_FOR_INTERVIEW, ApplicationStatus.INTERVIEWED, ApplicationStatus.HIRED].includes(a.status)).length;
    const interviews = filteredApplications.filter(a => [ApplicationStatus.APPROVED_FOR_INTERVIEW, ApplicationStatus.INTERVIEWED, ApplicationStatus.HIRED].includes(a.status)).length;
    const hired = filteredApplications.filter(a => a.status === ApplicationStatus.HIRED).length;
    return [
      { name: 'Candidaturas', value: totalApps },
      { name: 'Testes Realizados', value: testsDone },
      { name: 'Aprovados Teste', value: approvedTest },
      { name: 'Entrevistas', value: interviews },
      { name: 'Contratados', value: hired },
    ];
  }, [filteredApplications]);

  const averageDays = useMemo(() => {
    const hiredApps = filteredApplications.filter(a => a.status === ApplicationStatus.HIRED);
    if (hiredApps.length === 0) return 0;
    const totalDays = hiredApps.reduce((acc, app) => {
      const applied = new Date(app.appliedAt).getTime();
      const done = app.interviewDate ? new Date(app.interviewDate).getTime() : Date.now();
      return acc + Math.max(0, Math.round((done - applied) / 86400000));
    }, 0);
    return Math.round(totalDays / hiredApps.length);
  }, [filteredApplications]);

  const testsCompletedRate = useMemo(() => {
    if (filteredApplications.length === 0) return 0;
    const completed = filteredApplications.filter(a => a.testScore !== undefined && a.testScore !== null).length;
    return Math.round((completed / filteredApplications.length) * 100);
  }, [filteredApplications]);

  const conversionRate = useMemo(() => {
    if (filteredApplications.length === 0) return 0;
    const hired = filteredApplications.filter(a => a.status === ApplicationStatus.HIRED).length;
    return ((hired / filteredApplications.length) * 100).toFixed(1);
  }, [filteredApplications]);

  const interviewSuccess = useMemo(() => {
    const interviewed = filteredApplications.filter(a => a.status === ApplicationStatus.INTERVIEWED || a.status === ApplicationStatus.HIRED).length;
    const hired = filteredApplications.filter(a => a.status === ApplicationStatus.HIRED).length;
    if (interviewed === 0) return 0;
    return Math.round((hired / interviewed) * 100);
  }, [filteredApplications]);

  const handleExportPdf = () => {
    setExporting(true);
    try {
      const doc = new jsPDF({ orientation: 'p', unit: 'mm', format: 'a4' });
      const generatedAt = new Date();
      const fileDate = generatedAt.toISOString().slice(0, 10);
      const periodLabel = period === '7d' ? 'Ultimos 7 dias' : period === '30d' ? 'Ultimos 30 dias' : 'Ultimo ano';

      let y = 16;
      doc.setFont('helvetica', 'bold');
      doc.setFontSize(18);
      doc.text('Relatorio de Recrutamento - Darcan', 14, y);
      y += 8;

      doc.setFont('helvetica', 'normal');
      doc.setFontSize(10);
      doc.text(`Periodo: ${periodLabel}`, 14, y);
      doc.text(`Gerado em: ${generatedAt.toLocaleString('pt-PT')}`, 140, y, { align: 'right' });
      y += 10;

      doc.setDrawColor(220, 220, 220);
      doc.line(14, y, 196, y);
      y += 8;

      doc.setFont('helvetica', 'bold');
      doc.setFontSize(12);
      doc.text('Indicadores', 14, y);
      y += 6;
      doc.setFont('helvetica', 'normal');
      doc.setFontSize(10);
      doc.text(`Total inscritos: ${new Set(filteredApplications.map(a => a.candidateId)).size}`, 14, y);
      y += 6;
      doc.text(`Taxa de conversao: ${conversionRate}%`, 14, y);
      y += 6;
      doc.text(`Tempo medio: ${averageDays} dias`, 14, y);
      y += 6;
      doc.text(`Testes efetuados: ${filteredApplications.filter(a => a.testScore !== undefined && a.testScore !== null).length}`, 14, y);
      y += 10;

      doc.setFont('helvetica', 'bold');
      doc.setFontSize(12);
      doc.text('Funil de Conversao', 14, y);
      y += 6;
      doc.setFont('helvetica', 'normal');
      doc.setFontSize(10);
      funnelData.forEach(item => {
        doc.text(`${item.name}: ${item.value}`, 14, y);
        y += 6;
      });

      y += 4;
      doc.setFont('helvetica', 'bold');
      doc.setFontSize(12);
      doc.text('Distribuicao por Departamento', 14, y);
      y += 6;
      doc.setFont('helvetica', 'normal');
      doc.setFontSize(10);

      if (deptData.length === 0) {
        doc.text('Sem dados de departamentos.', 14, y);
      } else {
        deptData.forEach(item => {
          if (y > 280) {
            doc.addPage();
            y = 16;
          }
          doc.text(`${item.name}: ${item.value}%`, 14, y);
          y += 6;
        });
      }

      doc.save(`relatorio-recrutamento-${fileDate}.pdf`);
    } finally {
      setExporting(false);
    }
  };

  const handlePrintReport = () => {
    const previousTitle = document.title;
    document.title = `relatorio-recrutamento-${new Date().toISOString().slice(0, 10)}`;

    const printStyle = document.createElement('style');
    printStyle.setAttribute('data-report-print', 'true');
    printStyle.innerHTML = `
      @page { size: A4; margin: 14mm; }
      @media print {
        .no-print { display: none !important; }
        body { background: white !important; }
      }
    `;
    document.head.appendChild(printStyle);

    setTimeout(() => {
      window.print();
      document.title = previousTitle;
      printStyle.remove();
    }, 60);
  };

  return (
    <div className="space-y-8 animate-in fade-in slide-in-from-bottom-4 duration-500 print:bg-white">
      <header className="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
        <div>
          <h1 className="text-2xl font-black text-gray-900 tracking-tight">Análises e Relatórios</h1>
          <p className="text-gray-500 font-medium">Análises baseadas em dados para otimizar o seu recrutamento.</p>
        </div>
        
        <div className="flex items-center gap-3 w-full md:w-auto no-print">
          <div className="relative flex-1 md:flex-none">
            <select 
              value={period}
              onChange={(e) => setPeriod(e.target.value)}
              className="appearance-none bg-white border border-gray-100 px-6 py-3 pr-12 rounded-2xl text-sm font-bold text-gray-700 outline-none focus:ring-2 focus:ring-green-500 shadow-sm w-full"
            >
              <option value="7d">Últimos 7 dias</option>
              <option value="30d">Últimos 30 dias</option>
              <option value="12m">Último ano</option>
            </select>
            <ChevronDown className="absolute right-4 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none" size={16} />
          </div>
          
          <button
            onClick={handlePrintReport}
            className="px-6 py-3 bg-white border border-gray-200 text-gray-700 rounded-2xl font-bold text-sm flex items-center gap-2 hover:bg-gray-50 transition-all shadow-sm"
          >
            <Printer size={18} /> Imprimir
          </button>

          <button
            onClick={handleExportPdf}
            disabled={exporting}
            className="px-6 py-3 bg-green-700 text-white rounded-2xl font-bold text-sm flex items-center gap-2 hover:bg-green-800 transition-all shadow-lg shadow-green-100 disabled:opacity-60"
          >
            <Download size={18} /> {exporting ? 'A preparar...' : 'Exportar'} <span className="hidden sm:inline">PDF</span>
          </button>
        </div>
      </header>

      {/* KPI Section */}
      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
        <StatCard 
          title="Total Inscritos" 
          value={String(new Set(filteredApplications.map(a => a.candidateId)).size)}
          subValue="Candidatos únicos" 
          icon={Users} 
          colorClass="bg-blue-50 text-blue-600" 
        />
        <StatCard 
          title="Taxa de Conversão" 
          value={`${conversionRate}%`}
          subValue="Aprovados vs Candidaturas" 
          icon={Target} 
          colorClass="bg-emerald-50 text-emerald-600" 
        />
        <StatCard 
          title="Tempo Médio" 
          value={`${averageDays} dias`}
          subValue="Da candidatura à fase final" 
          icon={Clock} 
          colorClass="bg-amber-50 text-amber-600" 
        />
        <StatCard 
          title="Testes Efetuados" 
          value={String(filteredApplications.filter(a => a.testScore !== undefined && a.testScore !== null).length)}
          subValue={`Taxa de conclusão: ${testsCompletedRate}%`} 
          icon={FileText} 
          colorClass="bg-purple-50 text-purple-600" 
        />
      </div>

      <div className="grid grid-cols-1 lg:grid-cols-3 gap-8">
        {/* Gráfico de Evolução */}
        <div className="lg:col-span-2 bg-white p-8 rounded-[2.5rem] border border-gray-100 shadow-sm">
          <div className="flex justify-between items-center mb-8">
            <h3 className="font-bold text-gray-900 flex items-center gap-2">
              <TrendingUp className="text-green-600" size={20} /> Evolução de Candidaturas
            </h3>
            <div className="flex gap-4">
              <div className="flex items-center gap-2">
                <div className="w-3 h-3 bg-green-600 rounded-full" />
                <span className="text-[10px] font-black uppercase text-gray-400">Inscritos</span>
              </div>
              <div className="flex items-center gap-2">
                <div className="w-3 h-3 bg-slate-300 rounded-full" />
                <span className="text-[10px] font-black uppercase text-gray-400">Contratados</span>
              </div>
            </div>
          </div>
          
          <div className="h-80 w-full">
            <ResponsiveContainer width="100%" height="100%">
              <AreaChart data={areaData}>
                <defs>
                  <linearGradient id="colorApps" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="5%" stopColor="#10b981" stopOpacity={0.1}/>
                    <stop offset="95%" stopColor="#10b981" stopOpacity={0}/>
                  </linearGradient>
                </defs>
                <CartesianGrid strokeDasharray="3 3" vertical={false} stroke="#f0f0f0" />
                <XAxis 
                  dataKey="month" 
                  axisLine={false} 
                  tickLine={false} 
                  tick={{ fontSize: 12, fontWeight: 600, fill: '#94a3b8' }} 
                  dy={10}
                />
                <YAxis 
                  axisLine={false} 
                  tickLine={false} 
                  tick={{ fontSize: 12, fontWeight: 600, fill: '#94a3b8' }} 
                />
                <Tooltip 
                  contentStyle={{ borderRadius: '16px', border: 'none', boxShadow: '0 10px 15px -3px rgb(0 0 0 / 0.1)' }}
                />
                <Area 
                  type="monotone" 
                  dataKey="apps" 
                  stroke="#059669" 
                  strokeWidth={4} 
                  fillOpacity={1} 
                  fill="url(#colorApps)" 
                />
                <Area 
                  type="monotone" 
                  dataKey="hires" 
                  stroke="#94a3b8" 
                  strokeWidth={2} 
                  fillOpacity={0} 
                  strokeDasharray="5 5"
                />
              </AreaChart>
            </ResponsiveContainer>
          </div>
        </div>

        {/* Distribuição por Departamento */}
        <div className="bg-white p-8 rounded-[2.5rem] border border-gray-100 shadow-sm flex flex-col">
          <h3 className="font-bold text-gray-900 mb-8 flex items-center gap-2">
            <Calendar className="text-green-600" size={20} /> Por Departamento
          </h3>
          
          <div className="h-64 w-full relative">
            <ResponsiveContainer width="100%" height="100%">
              <PieChart>
                <Pie
                  data={deptData}
                  cx="50%"
                  cy="50%"
                  innerRadius={60}
                  outerRadius={90}
                  paddingAngle={8}
                  dataKey="value"
                >
                  {deptData.map((entry, index) => (
                    <Cell key={`cell-${index}`} fill={entry.color} />
                  ))}
                </Pie>
                <Tooltip />
              </PieChart>
            </ResponsiveContainer>
            {/* Legend in center */}
            <div className="absolute inset-0 flex items-center justify-center pointer-events-none">
               <div className="text-center">
                 <p className="text-2xl font-black text-gray-900">{deptData.reduce((acc, item) => acc + item.value, 0)}%</p>
                 <p className="text-[10px] font-bold text-gray-400 uppercase">Atividade</p>
               </div>
            </div>
          </div>

          <div className="mt-8 space-y-4 flex-1">
            {deptData.length === 0 && <p className="text-sm text-gray-500">Sem dados de departamentos.</p>}
            {deptData.map((item) => (
              <div key={item.name} className="flex justify-between items-center">
                <div className="flex items-center gap-3">
                  <div className="w-2.5 h-2.5 rounded-full" style={{ backgroundColor: item.color }} />
                  <span className="text-sm font-bold text-gray-600">{item.name}</span>
                </div>
                <span className="text-sm font-black text-gray-900">{item.value}%</span>
              </div>
            ))}
          </div>
        </div>
      </div>

      {/* Funil de Recrutamento */}
      <div className="bg-white p-8 rounded-[2.5rem] border border-gray-100 shadow-sm">
        <h3 className="font-bold text-gray-900 mb-8 flex items-center gap-2">
          <Filter className="text-green-600" size={20} /> Funil de Conversão Global
        </h3>
        
        <div className="h-72 w-full">
          <ResponsiveContainer width="100%" height="100%">
            <BarChart data={funnelData} layout="vertical">
              <CartesianGrid strokeDasharray="3 3" horizontal={true} vertical={false} stroke="#f0f0f0" />
              <XAxis type="number" hide />
              <YAxis 
                dataKey="name" 
                type="category" 
                axisLine={false} 
                tickLine={false} 
                width={120}
                tick={{ fontSize: 11, fontWeight: 700, fill: '#64748b' }}
              />
              <Tooltip 
                cursor={{ fill: '#f8fafc' }}
                contentStyle={{ borderRadius: '16px', border: 'none', boxShadow: '0 4px 6px -1px rgb(0 0 0 / 0.1)' }}
              />
              <Bar dataKey="value" radius={[0, 12, 12, 0]}>
                {funnelData.map((entry, index) => (
                  <Cell 
                    key={`cell-${index}`} 
                    fill={`rgba(16, 185, 129, ${1 - index * 0.15})`} 
                  />
                ))}
              </Bar>
            </BarChart>
          </ResponsiveContainer>
        </div>
        
        <div className="mt-6 flex justify-around text-center border-t border-gray-50 pt-8">
           <div>
             <p className="text-xl font-black text-gray-900">{conversionRate}%</p>
             <p className="text-[10px] font-black text-gray-400 uppercase tracking-widest mt-1">Conversão Final</p>
           </div>
           <div>
             <p className="text-xl font-black text-gray-900">{testsCompletedRate}%</p>
             <p className="text-[10px] font-black text-gray-400 uppercase tracking-widest mt-1">Eficiência de Testes</p>
           </div>
           <div>
             <p className="text-xl font-black text-gray-900">{tests.length > 0 ? tests.length : 0}</p>
             <p className="text-[10px] font-black text-gray-400 uppercase tracking-widest mt-1">Testes Publicados</p>
           </div>
           <div>
             <p className="text-xl font-black text-gray-900">{interviewSuccess}%</p>
             <p className="text-[10px] font-black text-gray-400 uppercase tracking-widest mt-1">Sucesso em Entrevista</p>
           </div>
        </div>
      </div>
    </div>
  );
};

export default ManagerReports;
