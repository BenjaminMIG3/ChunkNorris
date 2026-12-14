import { useSearchParams } from 'react-router-dom';
import { download, type Page } from '../services/api';
import { useAction } from '../services/hooks';
export function Feedback({
  error,
  notice,
  busy,
}: {
  error?: string;
  notice?: string;
  busy?: boolean;
}) {
  return error ? (
    <p role="alert">{error}</p>
  ) : notice || busy ? (
    <p role="status">{busy ? 'Opération en cours…' : notice}</p>
  ) : null;
}
export function Loading({ error, refresh }: { error?: string; refresh: () => void }) {
  return error ? (
    <div className="box">
      <Feedback error={error} />
      <button className="btn" onClick={refresh}>
        Réessayer
      </button>
    </div>
  ) : (
    <p role="status">Chargement…</p>
  );
}
export function Pager({ meta }: { meta: Page<unknown>['meta'] }) {
  const [, set] = useSearchParams();
  const { current_page: p, last_page: last } = meta;
  return last <= 1 && p === 1 ? null : (
    <nav className="bar" aria-label="Pagination">
      <button
        className="btn"
        disabled={p <= 1}
        onClick={() => set({ page: String(Math.min(last, p - 1)) })}
      >
        Précédent
      </button>
      <span>
        Page {p} sur {last}
      </span>
      <button className="btn" disabled={p >= last} onClick={() => set({ page: String(p + 1) })}>
        Suivant
      </button>
    </nav>
  );
}
export function Download({ path, name, label }: { path: string; name: string; label: string }) {
  const action = useAction();
  return (
    <div>
      <button
        className="btn"
        disabled={action.busy}
        aria-label={label + ' · ' + name}
        onClick={() => action.run(() => download(path, name))}
      >
        {label}
      </button>
      <Feedback {...action} />
    </div>
  );
}
