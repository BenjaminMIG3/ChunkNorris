import { useSearchParams } from 'react-router-dom';
import { createContext, useContext, useEffect, useState, useRef } from 'react';
import { api, errorText, type User } from './api';
export const Session = createContext<{ user: User; setUser: (user: User) => void }>(null!);
export const useSession = () => useContext(Session);
export function useQuery<T>(path: string | null, poll?: (value: T) => boolean) {
  const [result, setResult] = useState<{ key: string; data?: T; error?: string }>();
  const [revision, setRevision] = useState(0);
  const refresh = () => setRevision((v) => v + 1);
  useEffect(() => {
    if (!path) return;
    const key = path;
    let active = true;
    let timer: number;
    async function load() {
      try {
        const data = await api<T>(key);
        if (!active) return;
        setResult({ key, data });
        if (poll?.(data)) timer = window.setTimeout(load, 4000);
      } catch (e) {
        if (active) setResult({ key, error: errorText(e) });
      }
    }
    void load();
    return () => {
      active = false;
      clearTimeout(timer);
    };
  }, [path, revision, poll]);
  return { ...(result?.key === path ? result : {}), refresh };
}
export function useAction() {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const locked = useRef(false);
  async function run(task: () => Promise<string | void>) {
    if (locked.current) return;
    locked.current = true;
    setBusy(true);
    setError('');
    setNotice('');
    try {
      setNotice((await task()) || '');
    } catch (e) {
      setError(errorText(e));
    } finally {
      locked.current = false;
      setBusy(false);
    }
  }
  return { busy, error, notice, run };
}
export const date = (value: string) =>
  new Date(value).toLocaleString('fr-FR', { dateStyle: 'medium', timeStyle: 'short' });
export const statusLabel = {
  pending: 'En attente',
  processing: 'En analyse',
  ready: 'Prêt',
  failed: 'Échec',
};

export function usePage() {
  const [params] = useSearchParams();
  return Math.max(1, parseInt(params.get('page') || '1', 10) || 1);
}
