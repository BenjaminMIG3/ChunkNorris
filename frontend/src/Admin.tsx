import { api, type Page, type User } from './services/api';
import { date, useAction, usePage, useQuery, useSession } from './services/hooks';
import { Feedback, Loading, Pager } from './components/Controls';
const events: Record<string, string> = {
  'auth.login': 'Connexion',
  'document.upload': 'Import de document',
  'document.delete': 'Suppression de document',
  'chat.query': 'Question IA',
  'credits.purchase_simulated': 'Achat simulé',
  'admin.user.disable': 'Désactivation de compte',
  'admin.user.delete': 'Suppression de compte',
  'admin.user.role_update': 'Changement de rôle',
};
const roleLabels: Record<User['role'], string> = {
  admin: 'Administrateur',
  ceo: 'CEO',
  user: 'Utilisateur',
};
type Stats = {
  users_total: number;
  users_disabled: number;
  documents_total: number;
  ai_usage_rows: number;
  ai_estimated_cost_cents: number;
  ai_by_operation: { operation: string; total: number; cost_cents: number }[];
  audit_recent: {
    id: number;
    action: string;
    user_id: number | null;
    ip_address: string;
    created_at: string;
  }[];
};
export function Admin() {
  const { user } = useSession();
  return user.role === 'admin' ? (
    <AdminPanel user={user} />
  ) : (
    <p role="alert">Accès administrateur requis.</p>
  );
}
function AdminPanel({ user }: { user: User }) {
  const page = usePage();
  const stats = useQuery<Stats>('/admin/stats');
  const users = useQuery<Page<User>>('/admin/users?page=' + page);
  const action = useAction();
  function manage(target: User, disable: boolean) {
    if (!confirm((disable ? 'Désactiver ' : 'Supprimer définitivement ') + target.email + ' ?'))
      return;
    void action.run(async () => {
      await api(
        '/admin/users/' + target.id + (disable ? '/disable' : ''),
        disable ? 'POST' : 'DELETE',
      );
      users.refresh();
      stats.refresh();
      return target.email + (disable ? ' désactivé.' : ' supprimé.');
    });
  }
  function changeRole(target: User, role: User['role']) {
    if (role === target.role) return;
    void action.run(async () => {
      await api('/admin/users/' + target.id + '/role', 'PATCH', { role });
      users.refresh();
      stats.refresh();
      return target.email + ' est maintenant ' + roleLabels[role] + '.';
    });
  }
  const data = stats.data;
  return (
    <div className="stack">
      <h1>Administration</h1>
      {!data ? (
        <Loading {...stats} />
      ) : (
        <>
          <div className="cards">
            <div className="box">
              <h2>{data.users_total} comptes</h2>
              <p>{data.users_disabled} désactivés</p>
            </div>
            <div className="box">
              <h2>{data.documents_total} documents</h2>
              <p>Tous les comptes</p>
            </div>
            <div className="box">
              <h2>{data.ai_usage_rows} opérations IA</h2>
              <p>Coût estimé · {data.ai_estimated_cost_cents} centimes</p>
            </div>
          </div>
          <section className="box">
            <h2>Coûts IA par opération</h2>
            {data.ai_by_operation.map((row) => (
              <p key={row.operation}>
                {row.operation === 'ingest' ? 'Analyse' : 'Génération'} · {row.total} opérations ·{' '}
                {row.cost_cents} centimes
              </p>
            ))}
          </section>
        </>
      )}
      <section className="box">
        <h2>Utilisateurs</h2>
        <Feedback {...action} />
        {!users.data ? (
          <Loading {...users} />
        ) : (
          <>
            {users.data.data.map((target) => (
              <div className="line" key={target.id}>
                <div>
                  <strong>
                    #{target.id} · {target.name}
                  </strong>{' '}
                  · {roleLabels[target.role]}
                  <p>{target.email}</p>
                </div>
                {user.id !== target.id && (
                  <div className="bar">
                    <select
                      aria-label={'Rôle de ' + target.email}
                      disabled={action.busy}
                      value={target.role}
                      onChange={(e) => changeRole(target, e.target.value as User['role'])}
                    >
                      <option value="user">Utilisateur</option>
                      <option value="ceo">CEO</option>
                      <option value="admin">Administrateur</option>
                    </select>
                    <button
                      aria-label={'Désactiver le compte de ' + target.email}
                      disabled={action.busy}
                      className="btn"
                      onClick={() => manage(target, true)}
                    >
                      Désactiver
                    </button>
                    <button
                      aria-label={'Supprimer le compte de ' + target.email}
                      disabled={action.busy}
                      className="btn danger"
                      onClick={() => manage(target, false)}
                    >
                      Supprimer
                    </button>
                  </div>
                )}
              </div>
            ))}
            <Pager meta={users.data.meta} />
          </>
        )}
      </section>
      {data && (
        <section className="box">
          <h2>Activité récente</h2>
          {data.audit_recent.map((row) => (
            <div className="line" key={row.id}>
              <div>
                {events[row.action] ?? row.action}
                <p>{date(row.created_at)}</p>
              </div>
              <span>
                Compte #{row.user_id ?? '—'} · {row.ip_address}
              </span>
            </div>
          ))}
        </section>
      )}
    </div>
  );
}
