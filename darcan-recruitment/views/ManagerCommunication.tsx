import React, { useState, useRef, useEffect, useMemo } from 'react';
import { User, UserRole } from '../types';
import {
  Send,
  Search,
  MoreVertical,
  Paperclip,
  Smile,
  Phone,
  Video,
  MessageSquare,
  CheckCheck,
} from 'lucide-react';
import {
  CommunicationContact,
  CommunicationMessage,
  fetchCommunicationContacts,
  fetchCommunicationMessages,
  sendCommunicationMessage,
} from '../api';

interface ManagerCommunicationProps {
  currentUser: User;
}

const ManagerCommunication: React.FC<ManagerCommunicationProps> = ({ currentUser }) => {
  const isAdmin = currentUser.role === UserRole.ADMIN;
  const [searchTerm, setSearchTerm] = useState('');
  const [messageInput, setMessageInput] = useState('');
  const [contacts, setContacts] = useState<CommunicationContact[]>([]);
  const [selectedContactId, setSelectedContactId] = useState<string>('');
  const [messages, setMessages] = useState<CommunicationMessage[]>([]);
  const [isLoadingContacts, setIsLoadingContacts] = useState(false);
  const [isLoadingMessages, setIsLoadingMessages] = useState(false);
  const [isSending, setIsSending] = useState(false);
  const [chatError, setChatError] = useState<string | null>(null);
  const [chatNotice, setChatNotice] = useState<string | null>(null);
  const messagesEndRef = useRef<HTMLDivElement>(null);

  const selectedContact = useMemo(
    () => contacts.find(c => c.id === selectedContactId) || null,
    [contacts, selectedContactId],
  );

  const filteredContacts = useMemo(
    () => contacts.filter(c => c.name.toLowerCase().includes(searchTerm.toLowerCase())),
    [contacts, searchTerm],
  );

  const roleLabel = (role: string) => {
    if (role === UserRole.ADMIN) return 'Administrador';
    if (role === UserRole.MANAGER) return 'Gestor';
    return 'Candidato';
  };

  const openCallRoom = (mode: 'voice' | 'video') => {
    if (!selectedContact) return;

    const pair = [currentUser.id, selectedContact.id].sort().join('-');
    const room = `darcan-${pair}`;
    const base = `https://meet.jit.si/${encodeURIComponent(room)}`;
    const query = mode === 'voice'
      ? '#config.startWithVideoMuted=true&config.startAudioMuted=false'
      : '#config.startWithVideoMuted=false&config.startAudioMuted=false';

    window.open(`${base}${query}`, '_blank', 'noopener,noreferrer');
    setChatError(null);
    setChatNotice(mode === 'voice'
      ? `A iniciar chamada de voz com ${selectedContact.name}.`
      : `A iniciar videochamada com ${selectedContact.name}.`);
    window.setTimeout(() => setChatNotice(null), 3500);
  };

  const scrollToBottom = () => {
    messagesEndRef.current?.scrollIntoView({ behavior: 'smooth' });
  };

  useEffect(() => {
    scrollToBottom();
  }, [messages]);

  useEffect(() => {
    const loadContacts = async () => {
      setIsLoadingContacts(true);
      try {
        const nextContacts = await fetchCommunicationContacts(currentUser.id);
        setContacts(nextContacts);
        setSelectedContactId(prev => {
          if (prev && nextContacts.some(contact => contact.id === prev)) {
            return prev;
          }
          return nextContacts[0]?.id || '';
        });
        setChatError(null);
      } catch (error) {
        setChatError(error instanceof Error ? error.message : 'Falha ao carregar contactos.');
      } finally {
        setIsLoadingContacts(false);
      }
    };

    void loadContacts();
  }, [currentUser.id]);

  useEffect(() => {
    const refreshPresence = async () => {
      try {
        const nextContacts = await fetchCommunicationContacts(currentUser.id);
        setContacts(nextContacts);
      } catch {
        // silencioso para não poluir a UI.
      }
    };

    const timer = window.setInterval(() => {
      void refreshPresence();
    }, 15000);

    return () => window.clearInterval(timer);
  }, [currentUser.id]);

  useEffect(() => {
    if (!selectedContactId) {
      setMessages([]);
      return;
    }

    const loadConversation = async () => {
      setIsLoadingMessages(true);
      try {
        const nextMessages = await fetchCommunicationMessages(currentUser.id, selectedContactId);
        setMessages(nextMessages);

        setContacts(prev => prev.map(contact => (
          contact.id === selectedContactId
            ? { ...contact, unreadCount: 0 }
            : contact
        )));

        setChatError(null);
      } catch (error) {
        setChatError(error instanceof Error ? error.message : 'Falha ao carregar mensagens.');
      } finally {
        setIsLoadingMessages(false);
      }
    };

    void loadConversation();
  }, [currentUser.id, selectedContactId]);

  const handleSendMessage = async (e: React.FormEvent) => {
    e.preventDefault();
    const text = messageInput.trim();
    if (!text || !selectedContactId || isSending) return;

    setIsSending(true);
    try {
      const createdMessages = await sendCommunicationMessage(currentUser.id, selectedContactId, text);
      setMessages(prev => {
        const merged = [...prev];
        for (const incoming of createdMessages) {
          if (!merged.some(existing => existing.id === incoming.id)) {
            merged.push(incoming);
          }
        }
        return merged;
      });

      const now = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
      setContacts(prev => prev.map(contact => (
        contact.id === selectedContactId
          ? { ...contact, lastMessage: text, lastMessageTime: now }
          : contact
      )));

      window.dispatchEvent(new CustomEvent('darcan:system-notification', {
        detail: {
          title: 'Mensagem enviada',
          message: `Mensagem enviada para ${selectedContact?.name || 'utilizador'}.`,
        },
      }));

      setMessageInput('');
      setChatError(null);
    } catch (error) {
      setChatError(error instanceof Error ? error.message : 'Falha ao enviar mensagem.');
    } finally {
      setIsSending(false);
    }
  };

  return (
    <div className="h-[calc(100vh-140px)] flex bg-white rounded-[2.5rem] border border-gray-100 shadow-xl overflow-hidden animate-in fade-in slide-in-from-bottom-4 duration-500">
      <aside className="w-full md:w-80 flex flex-col border-r border-gray-50 bg-gray-50/30">
        <div className="p-6">
          <h2 className="text-xl font-black text-gray-900 mb-4 flex items-center gap-2">
            <MessageSquare size={24} className={isAdmin ? 'text-slate-900' : 'text-green-700'} />
            Conversas
          </h2>
          <div className="relative">
            <Search className="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400" size={18} />
            <input
              type="text"
              placeholder="Procurar equipa..."
              className="w-full pl-10 pr-4 py-3 bg-white border-none rounded-2xl text-sm font-medium text-black focus:ring-2 focus:ring-green-500 transition-all shadow-sm"
              value={searchTerm}
              onChange={(e) => setSearchTerm(e.target.value)}
            />
          </div>
        </div>

        <div className="flex-1 overflow-y-auto custom-scrollbar px-3 pb-3">
          {isLoadingContacts ? (
            <p className="px-4 py-2 text-xs font-bold text-gray-400">A carregar contactos...</p>
          ) : filteredContacts.length === 0 ? (
            <p className="px-4 py-2 text-xs font-bold text-gray-400">Sem contactos disponíveis.</p>
          ) : (
            <div className="space-y-1">
              {filteredContacts.map(contact => (
                <button
                  key={contact.id}
                  onClick={() => setSelectedContactId(contact.id)}
                  className={`w-full p-4 rounded-2xl flex items-center gap-4 transition-all relative group ${
                    selectedContactId === contact.id
                      ? (isAdmin ? 'bg-slate-900 text-white shadow-lg' : 'bg-green-700 text-white shadow-lg')
                      : 'hover:bg-white text-gray-600'
                  }`}
                >
                  <div className="relative shrink-0">
                    <div className={`w-12 h-12 rounded-xl flex items-center justify-center font-bold text-lg overflow-hidden border-2 ${
                      selectedContactId === contact.id ? 'border-white/20' : 'border-gray-100 bg-white'
                    }`}>
                      {contact.avatar ? (
                        <img src={contact.avatar} alt={contact.name} className="w-full h-full object-cover" />
                      ) : (
                        contact.name.charAt(0)
                      )}
                    </div>
                    <div className={`absolute -bottom-1 -right-1 w-3.5 h-3.5 border-2 border-white rounded-full ${contact.online ? 'bg-emerald-500' : 'bg-red-500'}`} />
                  </div>

                  <div className="flex-1 text-left min-w-0">
                    <div className="flex justify-between items-center mb-0.5">
                      <h4 className="font-bold truncate text-sm">{contact.name}</h4>
                      <span className={`text-[10px] font-medium ${selectedContactId === contact.id ? 'text-white/60' : 'text-gray-400'}`}>
                        {contact.lastMessageTime || '--:--'}
                      </span>
                    </div>
                    <p className={`text-xs truncate ${selectedContactId === contact.id ? 'text-white/70' : 'text-gray-400'}`}>
                      {contact.lastMessage || 'Sem mensagens ainda.'}
                    </p>
                  </div>

                  {contact.unreadCount > 0 && selectedContactId !== contact.id && (
                    <div className="absolute top-4 right-4 w-5 h-5 bg-emerald-500 text-white text-[10px] font-black rounded-full flex items-center justify-center border-2 border-white">
                      {contact.unreadCount}
                    </div>
                  )}
                </button>
              ))}
            </div>
          )}
        </div>
      </aside>

      <main className="flex-1 flex flex-col bg-white min-w-0">
        <header className="px-4 sm:px-8 py-4 border-b border-gray-50 flex justify-between items-center bg-white/80 backdrop-blur-md sticky top-0 z-10">
          {selectedContact ? (
            <>
              <div className="flex items-center gap-4">
                <div className="relative">
                  <div className="w-10 h-10 rounded-xl bg-gray-50 flex items-center justify-center font-bold text-gray-400 border border-gray-100 overflow-hidden">
                    {selectedContact.avatar ? (
                      <img src={selectedContact.avatar} alt={selectedContact.name} className="w-full h-full object-cover" />
                    ) : (
                      selectedContact.name.charAt(0)
                    )}
                  </div>
                  <div className={`absolute -bottom-0.5 -right-0.5 w-3 h-3 border-2 border-white rounded-full ${selectedContact.online ? 'bg-emerald-500' : 'bg-red-500'}`} />
                </div>
                <div>
                  <div className="flex items-center gap-2">
                    <h3 className="font-bold text-gray-900">{selectedContact.name}</h3>
                    <span className={`px-2 py-0.5 rounded text-[9px] font-black uppercase tracking-widest ${
                      selectedContact.role === UserRole.ADMIN ? 'bg-slate-100 text-slate-900' : 'bg-green-100 text-green-700'
                    }`}>
                      {roleLabel(selectedContact.role)}
                    </span>
                  </div>
                  <p className={`text-[10px] font-bold uppercase tracking-wider ${selectedContact.online ? 'text-emerald-500' : 'text-red-500'}`}>
                    {selectedContact.online ? 'Em linha agora' : 'Fora da linha'}
                  </p>
                </div>
              </div>

              <div className="flex items-center gap-2">
                <button
                  type="button"
                  onClick={() => openCallRoom('voice')}
                  className="p-2.5 text-gray-400 hover:text-green-600 hover:bg-green-50 rounded-xl transition-all"
                  title="Iniciar chamada de voz"
                >
                  <Phone size={20} />
                </button>
                <button
                  type="button"
                  onClick={() => openCallRoom('video')}
                  className="p-2.5 text-gray-400 hover:text-green-600 hover:bg-green-50 rounded-xl transition-all"
                  title="Iniciar videochamada"
                >
                  <Video size={20} />
                </button>
                <button className="p-2.5 text-gray-400 hover:text-gray-900 hover:bg-gray-50 rounded-xl transition-all"><MoreVertical size={20} /></button>
              </div>
            </>
          ) : (
            <h3 className="font-bold text-gray-900">Seleciona um contacto</h3>
          )}
        </header>

        <div className="flex-1 overflow-y-auto p-3 sm:p-6 space-y-4 bg-gray-50/20 custom-scrollbar">
          <div className="flex justify-center mb-8">
            <span className="px-4 py-1.5 bg-white border border-gray-100 rounded-full text-[10px] font-black text-gray-400 uppercase tracking-widest shadow-sm">
              Hoje, {new Date().toLocaleDateString()}
            </span>
          </div>

          {chatError && (
            <div className="text-xs font-bold text-red-600 bg-red-50 border border-red-100 rounded-xl p-3">
              {chatError}
            </div>
          )}
          {chatNotice && (
            <div className="text-xs font-bold text-emerald-700 bg-emerald-50 border border-emerald-100 rounded-xl p-3">
              {chatNotice}
            </div>
          )}

          {isLoadingMessages ? (
            <p className="text-xs font-bold text-gray-400">A carregar mensagens...</p>
          ) : messages.length === 0 ? (
            <p className="text-xs font-bold text-gray-400">Sem mensagens nesta conversa.</p>
          ) : messages.map((msg) => {
            const isMe = msg.senderId === currentUser.id;
            return (
              <div
                key={msg.id}
                className={`flex ${isMe ? 'justify-end' : 'justify-start'} animate-in fade-in slide-in-from-bottom-2 duration-300`}
              >
                <div className={`max-w-[88%] sm:max-w-[75%] group ${isMe ? 'items-end' : 'items-start'}`}>
                  <div className={`px-4 sm:px-5 py-3 rounded-3xl text-sm font-medium leading-relaxed whitespace-pre-wrap break-words shadow-sm transition-all ${
                    isMe
                      ? (isAdmin ? 'bg-slate-100 text-black border border-slate-200 rounded-tr-none' : 'bg-green-100 text-black border border-green-200 rounded-tr-none')
                      : 'bg-white text-black border border-gray-100 rounded-tl-none'
                  }`}>
                    {msg.text}
                  </div>
                  <div className={`flex items-center gap-2 mt-1.5 px-1 ${isMe ? 'justify-end' : 'justify-start'}`}>
                    <span className="text-[10px] font-bold text-gray-400">{msg.timestamp}</span>
                    {isMe && (
                      <span className={msg.status === 'read' ? 'text-emerald-500' : 'text-gray-300'}>
                        <CheckCheck size={14} />
                      </span>
                    )}
                  </div>
                </div>
              </div>
            );
          })}
          <div ref={messagesEndRef} />
        </div>

        <footer className="p-3 sm:p-6 bg-white border-t border-gray-50">
          <form onSubmit={handleSendMessage} className="flex items-center gap-2 sm:gap-4">
            <div className="flex gap-2">
              <button type="button" className="p-3 text-gray-400 hover:text-green-600 hover:bg-green-50 rounded-2xl transition-all">
                <Paperclip size={20} />
              </button>
              <button type="button" className="p-3 text-gray-400 hover:text-green-600 hover:bg-green-50 rounded-2xl transition-all">
                <Smile size={20} />
              </button>
            </div>

            <input
              type="text"
              placeholder="Escreve a tua mensagem aqui..."
              className="flex-1 min-w-0 px-4 sm:px-6 py-3 sm:py-4 bg-gray-50 border-none rounded-[2rem] text-sm font-medium text-black focus:ring-2 focus:ring-green-600 outline-none transition-all"
              value={messageInput}
              onChange={(e) => setMessageInput(e.target.value)}
              disabled={!selectedContact || isSending}
            />

            <button
              type="submit"
              disabled={!messageInput.trim() || !selectedContact || isSending}
              className={`p-4 rounded-2xl text-white shadow-lg transition-all transform active:scale-95 disabled:opacity-50 disabled:scale-100 ${
                isAdmin ? 'bg-slate-900 shadow-slate-200' : 'bg-green-700 shadow-green-100'
              }`}
            >
              <Send size={24} />
            </button>
          </form>
        </footer>
      </main>

    </div>
  );
};

export default ManagerCommunication;
