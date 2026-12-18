import { apiBaseUrl } from '../config';
export type User = {
  id: number;
  name: string;
  email: string;
  role: 'admin' | 'ceo' | 'user';
  credit_balance: number;
  email_verified_at: string | null;
};
export type BillingProfile = {
  legal_name: string;
  email: string;
  address_line: string | null;
  city: string | null;
  postal_code: string | null;
  country: string;
  vat_number: string | null;
};
export type CompanyProfile = BillingProfile & {
  id: number | null;
};
export type Page<T> = {
  data: T[];
  meta: { total: number; current_page: number; last_page: number };
};
export type Doc = {
  id: number;
  title: string;
  description: string | null;
  original_filename: string;
  byte_size: number;
  created_at: string;
  status: 'pending' | 'processing' | 'ready' | 'failed';
};
export type Conversation = { id: number; title: string | null; updated_at: string };
export type Message = {
  id: number;
  role: string;
  content: string;
  found: boolean | null;
  created_at: string;
  sources?: { title: string; excerpt: string; document_id: number | null }[];
};
export const tokenKey = 'chunknorris.token';
export class ApiError extends Error {
  status: number;
  constructor(status: number, message: string) {
    super(message);
    this.status = status;
  }
}
export function errorText(error: unknown) {
  return error instanceof ApiError
    ? error.message
    : 'Impossible de joindre le serveur. Vérifiez votre connexion.';
}
const failures: Record<number, string> = {
  401: 'Session expirée. Reconnectez-vous.',
  402: 'Crédits insuffisants.',
  403: 'Accès refusé.',
  404: 'Élément introuvable.',
  413: 'Fichier trop volumineux.',
  422: 'Vérifiez les champs du formulaire.',
  429: 'Trop de tentatives. Patientez une minute.',
  503: 'Service temporairement indisponible.',
};
async function request(path: string, method: string, body?: unknown, signal?: AbortSignal) {
  const token = sessionStorage.getItem(tokenKey);
  const headers = new Headers({ Accept: 'application/json' });
  if (token && !['/login', '/register', '/forgot-password', '/reset-password'].includes(path))
    headers.set('Authorization', 'Bearer ' + token);
  if (body !== undefined && !(body instanceof FormData))
    headers.set('Content-Type', 'application/json');
  const timeout = AbortSignal.timeout(90000);
  const combined = signal ? AbortSignal.any([timeout, signal]) : timeout;
  let res: Response;
  try {
    res = await fetch(apiBaseUrl + path, {
      method,
      headers,
      signal: combined,
      credentials: 'omit',
      body: body instanceof FormData ? body : JSON.stringify(body),
    });
  } catch (error) {
    if (signal?.aborted) throw new ApiError(499, 'Requête annulée.');
    if (combined.aborted)
      throw new ApiError(408, 'Délai dépassé. Vérifiez le résultat avant de réessayer.');
    throw error;
  }
  if (token !== sessionStorage.getItem(tokenKey)) throw new ApiError(401, failures[401]);
  if (res.ok) return res;
  if (res.status === 401 && token) {
    sessionStorage.removeItem(tokenKey);
    window.dispatchEvent(new Event('session-expired'));
  }
  const payload = await res.json().catch(() => null);
  const details =
    res.status === 422
      ? Object.values(payload?.errors ?? {})
          .flat()
          .join(' ')
      : '';
  const message = [403, 422].includes(res.status) ? payload?.message : null;
  throw new ApiError(
    res.status,
    details || message || failures[res.status] || 'Opération impossible. Réessayez plus tard.',
  );
}
export async function api<T = void>(
  path: string,
  method = 'GET',
  body?: unknown,
  signal?: AbortSignal,
): Promise<T> {
  const res = await request(path, method, body, signal);
  if (res.status === 204) return undefined as T;
  const value = await res.json().catch(() => null);
  if (!value || typeof value !== 'object') throw new ApiError(502, 'Réponse invalide du serveur.');
  return value;
}
export async function download(path: string, name: string) {
  const response = await request(path, 'GET');
  const url = URL.createObjectURL(await response.blob());
  const link = document.createElement('a');
  link.href = url;
  link.download = name;
  link.click();
  setTimeout(() => URL.revokeObjectURL(url), 30000);
}
