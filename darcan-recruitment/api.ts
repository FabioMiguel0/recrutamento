import { Application, Job, OnlineTest, User } from './types';

const API_BASE_URL = (import.meta.env.VITE_API_BASE_URL || '/api').replace(/\/$/, '');
const AUTH_TOKEN_KEY = 'darcan_auth_token';
let authToken: string | null =
  typeof window !== 'undefined' ? window.localStorage.getItem(AUTH_TOKEN_KEY) : null;

type ApiMethod = 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';

export interface CommunicationContact {
  id: string;
  name: string;
  role: string;
  avatar?: string | null;
  lastMessage?: string;
  lastMessageTime?: string;
  online: boolean;
  unreadCount: number;
}

export interface CommunicationMessage {
  id: string;
  senderId: string;
  recipientId: string;
  text: string;
  timestamp: string;
  createdAt?: string;
  status: 'sent' | 'delivered' | 'read';
}

function toNumericPublicId(publicId: string): string {
  const match = publicId.match(/(\d+)$/);
  return match ? match[1] : publicId;
}

function isValidUser(payload: unknown): payload is User {
  if (!payload || typeof payload !== 'object') return false;
  const user = payload as Record<string, unknown>;
  return (
    typeof user.id === 'string' &&
    typeof user.name === 'string' &&
    typeof user.email === 'string' &&
    typeof user.role === 'string'
  );
}

async function request<T>(path: string, method: ApiMethod = 'GET', body?: unknown): Promise<T> {
  const headers: Record<string, string> = {
    'Content-Type': 'application/json',
  };
  if (authToken) {
    headers.Authorization = `Bearer ${authToken}`;
  }

  const response = await fetch(`${API_BASE_URL}${path}`, {
    method,
    headers,
    body: body !== undefined ? JSON.stringify(body) : undefined,
  });

  const data = await response.json().catch(() => ({}));
  const payload = data as
    | {
        error?: string | { code?: string; message?: string; details?: unknown };
        detail?: string;
      }
    | undefined;

  if (!response.ok) {
    if (response.status === 401) {
      clearAuthToken();
      if (typeof window !== 'undefined') {
        window.dispatchEvent(new CustomEvent('darcan:auth-required'));
      }
    }
    if (payload?.error && typeof payload.error === 'object') {
      if (
        (payload.error.code === 'AUTH_REQUIRED' || payload.error.code === 'FORBIDDEN_ROLE') &&
        typeof window !== 'undefined'
      ) {
        clearAuthToken();
        window.dispatchEvent(new CustomEvent('darcan:auth-required'));
      }
      const code = payload.error.code ? `[${payload.error.code}] ` : '';
      const message = payload.error.message || 'Falha ao comunicar com a API.';
      throw new Error(`${code}${message}`);
    }
    if (typeof payload?.error === 'string' && payload?.detail) {
      throw new Error(`${payload.error} ${payload.detail}`);
    }
    if (typeof payload?.error === 'string') {
      throw new Error(payload.error);
    }
    throw new Error('Falha ao comunicar com a API.');
  }

  if (data === null || typeof data !== 'object') {
    throw new Error('Resposta inválida da API.');
  }

  return data as T;
}

function setAuthToken(token: string): void {
  authToken = token;
  if (typeof window !== 'undefined') {
    window.localStorage.setItem(AUTH_TOKEN_KEY, token);
  }
}

export function clearAuthToken(): void {
  authToken = null;
  if (typeof window !== 'undefined') {
    window.localStorage.removeItem(AUTH_TOKEN_KEY);
  }
}

export async function login(email: string, password: string): Promise<User> {
  const data = await request<{ user?: User; token?: string }>('/login.php', 'POST', {
    mode: 'LOGIN',
    email,
    password,
  });

  if (!isValidUser(data.user)) {
    throw new Error('Resposta de login inválida: campo "user" ausente.');
  }
  if (!data.token || typeof data.token !== 'string') {
    throw new Error('Resposta de login inválida: token ausente.');
  }
  setAuthToken(data.token);

  return data.user;
}

export async function registerCandidate(name: string, email: string, password: string, phone: string): Promise<User> {
  const data = await request<{ user?: User; token?: string }>('/login.php', 'POST', {
    mode: 'REGISTER',
    name,
    email,
    password,
    phone,
  });

  if (!isValidUser(data.user)) {
    throw new Error('Resposta de cadastro inválida: campo "user" ausente.');
  }
  if (!data.token || typeof data.token !== 'string') {
    throw new Error('Resposta de cadastro inválida: token ausente.');
  }
  setAuthToken(data.token);

  return data.user;
}

export async function logout(): Promise<void> {
  try {
    await request<{ ok?: boolean }>('/logout.php', 'POST', {});
  } finally {
    clearAuthToken();
  }
}

export async function fetchJobs(status?: Job['status']): Promise<Job[]> {
  const query = status ? `?status=${status}` : '';
  const data = await request<{ jobs: Job[] }>(`/jobs.php${query}`);
  return data.jobs;
}

export async function createJob(job: Partial<Job>, performedBy?: string): Promise<Job> {
  const data = await request<{ job: Job }>('/jobs.php', 'POST', { ...job, performedBy });
  return data.job;
}

export async function updateJob(jobId: string, updates: Partial<Job>, performedBy?: string): Promise<Job> {
  const data = await request<{ job: Job }>('/jobs.php', 'PUT', { id: jobId, ...updates, performedBy });
  return data.job;
}

export async function deleteJob(jobId: string, performedBy?: string): Promise<void> {
  const query = new URLSearchParams({ id: jobId });
  if (performedBy) {
    query.set('performedBy', performedBy);
  }
  await request<{ success: boolean }>(`/jobs.php?${query.toString()}`, 'DELETE');
}

export async function fetchApplications(candidateId?: string): Promise<Application[]> {
  const query = candidateId ? `?candidateId=${encodeURIComponent(candidateId)}` : '';
  const data = await request<{ applications: Application[] }>(`/applications.php${query}`);
  return data.applications;
}

export async function createApplication(jobId: string, candidateId: string, cvUrl: string): Promise<Application> {
  const data = await request<{ application: Application }>('/applications.php', 'POST', {
    jobId,
    candidateId,
    cvUrl,
  });
  return data.application;
}

export async function updateApplication(applicationId: string, updates: Partial<Application>): Promise<Application> {
  const data = await request<{ application: Application }>('/applications.php', 'PATCH', {
    id: applicationId,
    ...updates,
  });
  return data.application;
}

export async function deleteApplication(applicationId: string): Promise<void> {
  const query = new URLSearchParams({ id: applicationId });
  await request<{ success: boolean }>(`/applications.php?${query.toString()}`, 'DELETE');
}

export async function fetchTests(): Promise<OnlineTest[]> {
  const data = await request<{ tests: OnlineTest[] }>('/tests.php');
  return data.tests;
}

export async function createTest(test: OnlineTest): Promise<OnlineTest> {
  const data = await request<{ test: OnlineTest }>('/tests.php', 'POST', test);
  return data.test;
}

export async function updateTest(test: OnlineTest): Promise<OnlineTest> {
  const data = await request<{ test: OnlineTest }>('/tests.php', 'PUT', test);
  return data.test;
}

export async function deleteTest(testId: string): Promise<void> {
  const query = new URLSearchParams({ id: testId });
  await request<{ success: boolean }>(`/tests.php?${query.toString()}`, 'DELETE');
}

export async function fetchProfile(userId: string): Promise<User> {
  const query = new URLSearchParams({ id: toNumericPublicId(userId) });
  const data = await request<{ user: User }>(`/profile.php?${query.toString()}`);
  return data.user;
}

export async function updateProfile(
  userId: string,
  payload: Partial<User> & {
    cvPdfDataUrl?: string;
    cvPdfName?: string;
    biPdfDataUrl?: string;
    biPdfName?: string;
    diplomaPdfDataUrl?: string;
    diplomaPdfName?: string;
  }
): Promise<User> {
  const data = await request<{ user: User }>('/profile.php', 'PUT', {
    id: toNumericPublicId(userId),
    ...payload,
  });
  return data.user;
}

export async function fetchManagers(): Promise<User[]> {
  const data = await request<{ managers: User[] }>('/managers.php');
  return data.managers;
}

export async function createManager(payload: {
  name: string;
  email: string;
  password: string;
  restrictions?: { disabledModules: string[] };
  performedBy?: string;
}): Promise<User> {
  const data = await request<{ manager: User }>('/managers.php', 'POST', payload);
  return data.manager;
}

export async function updateManager(managerId: string, updates: {
  name?: string;
  email?: string;
  password?: string;
  restrictions?: { disabledModules: string[] };
  performedBy?: string;
}): Promise<User> {
  const data = await request<{ manager: User }>('/managers.php', 'PUT', { id: managerId, ...updates });
  return data.manager;
}

export async function deleteManager(managerId: string, performedBy?: string): Promise<void> {
  const query = new URLSearchParams({ id: managerId });
  if (performedBy) {
    query.set('performedBy', performedBy);
  }
  await request<{ success: boolean }>(`/managers.php?${query.toString()}`, 'DELETE');
}

export async function fetchCommunicationContacts(userId: string): Promise<CommunicationContact[]> {
  const query = new URLSearchParams({ userId });
  const data = await request<{ contacts: CommunicationContact[] }>(`/communication.php?${query.toString()}`);
  return data.contacts;
}

export async function fetchCommunicationMessages(userId: string, conversationWith: string): Promise<CommunicationMessage[]> {
  const query = new URLSearchParams({ userId, conversationWith });
  const data = await request<{ messages: CommunicationMessage[] }>(`/communication.php?${query.toString()}`);
  return data.messages;
}

export async function sendCommunicationMessage(senderId: string, recipientId: string, text: string): Promise<CommunicationMessage[]> {
  const data = await request<{ messages: CommunicationMessage[] }>('/communication.php', 'POST', {
    senderId,
    recipientId,
    text,
  });
  return data.messages;
}
