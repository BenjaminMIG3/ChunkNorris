import { useEffect } from 'react';
import { Link, useLocation, useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { api, ApiError, tokenKey, type User } from './services/api';
import { useSession, useAction } from './services/hooks';
import { Feedback } from './components/Controls';
import { appName } from './config';
const titles: Record<string, string> = {
  '/login': 'Connexion',
  '/register': 'Créer un compte',
  '/forgot-password': 'Mot de passe oublié',
  '/reset-password': 'Nouveau mot de passe',
  '/verify-email': 'Vérification e-mail',
};
function Passwords() {
  return (
    <>
      <label>
        Nouveau mot de passe
        <input name="password" type="password" autoComplete="new-password" minLength={8} required />
        <small>8 caractères minimum</small>
      </label>
      <label>
        Confirmer le mot de passe
        <input name="password_confirmation" type="password" autoComplete="new-password" required />
      </label>
    </>
  );
}
function Identity({ user }: { user?: User }) {
  return (
    <label>
      Nom complet
      <input name="name" autoComplete="name" defaultValue={user?.name} maxLength={255} required />
    </label>
  );
}
export function VerifyEmail() {
  const { id = '', hash = '' } = useParams();
  const [params] = useSearchParams();
  const navigate = useNavigate();
  const action = useAction();
  useEffect(() => {
    document.title = titles['/verify-email'] + ' · ' + appName;
    const query = params.toString();
    void action.run(async () => {
      const path =
        '/email/verify/' +
        encodeURIComponent(id) +
        '/' +
        encodeURIComponent(hash) +
        (query ? '?' + query : '');
      const { message } = await api<{ message: string }>(path, 'GET');
      return message;
    });
    // Une seule tentative au montage (lien signé).
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [id, hash]);
  return (
    <main className="auth">
      <section className="box">
        <div className="bar">
          <img src="/favicon.svg" alt="" width="40" />
          <strong>{appName}</strong>
        </div>
        <div>
          <h1>{titles['/verify-email']}</h1>
          <p className="subtitle">
            {action.busy
              ? 'Validation de votre adresse e-mail…'
              : action.error
                ? 'Impossible de valider ce lien.'
                : 'Votre adresse e-mail est confirmée.'}
          </p>
        </div>
        <Feedback {...action} />
        {!action.busy && (
          <button className="btn primary" type="button" onClick={() => navigate('/login', { replace: true })}>
            {action.error ? 'Retour à la connexion' : 'Se connecter'}
          </button>
        )}
      </section>
    </main>
  );
}

export function Auth() {
  const { pathname, state } = useLocation();
  const path = pathname.toLowerCase().replace(/\/+$/, '');
  const [params] = useSearchParams();
  useEffect(() => {
    document.title = (titles[path] ?? appName) + ' · ' + appName;
  }, [path]);
  const navigate = useNavigate();
  const action = useAction();
  const login = path === '/login',
    reset = path === '/reset-password',
    register = path === '/register';
  return (
    <main className="auth">
      <section className="box">
        <div className="bar">
          <img src="/favicon.svg" alt="" width="40" />
          <strong>{appName}</strong>
        </div>
        <div>
          <h1>{titles[path]}</h1>
          <p className="subtitle">
            {login
              ? 'Retrouvez vos documents et vos conversations.'
              : register
                ? 'Un lien de vérification vous sera envoyé par e-mail.'
                : reset
                  ? 'Choisissez un nouveau mot de passe pour votre compte.'
                  : 'Saisissez l’adresse e-mail associée à votre compte.'}
          </p>
        </div>
        {state?.message && <p role="status">{state.message}</p>}
        <form
          onSubmit={(e) => {
            e.preventDefault();
            const fields = Object.fromEntries(new FormData(e.currentTarget));
            void action.run(async () => {
              if (reset) fields.token = params.get('token') || '';
              if (fields.password_confirmation && fields.password !== fields.password_confirmation)
                throw new ApiError(422, 'Les mots de passe doivent correspondre.');
              if (login) {
                const result = await api<{ token: string }>(path, 'POST', fields);
                if (!result.token) throw new ApiError(502, 'Connexion impossible.');
                sessionStorage.setItem(tokenKey, result.token);
                navigate('/', { replace: true });
                return;
              }
              const { message } = await api<{ message: string }>(path, 'POST', fields);
              navigate('/login', { replace: true, state: { message } });
            });
          }}
        >
          {register && <Identity />}
          <label>
            Adresse e-mail
            <input
              type="email"
              autoComplete="email"
              name="email"
              defaultValue={params.get('email') || ''}
              required
              maxLength={255}
            />
          </label>
          {login && (
            <label>
              Mot de passe
              <input type="password" autoComplete="current-password" name="password" required />
            </label>
          )}
          {(register || reset) && <Passwords />}
          <Feedback {...action} />
          <button className="btn primary" disabled={action.busy}>
            {login
              ? 'Se connecter'
              : register
                ? 'Créer mon compte'
                : reset
                  ? 'Enregistrer'
                  : 'Recevoir le lien'}
          </button>
        </form>
        {login ? (
          <div className="bar">
            <Link className="text" to="/forgot-password">
              Mot de passe oublié ?
            </Link>
            <Link className="text" to="/register">
              Créer un compte
            </Link>
          </div>
        ) : (
          <Link className="text" to="/login">
            Retour à la connexion
          </Link>
        )}
      </section>
    </main>
  );
}
export function Profile() {
  const { user, setUser } = useSession();
  const action = useAction();
  const security = useLocation().pathname.endsWith('security');
  return (
    <div className="stack narrow">
      <h1>Mon compte</h1>
      <div className="bar">
        <Link className="text" to="/settings/profile">
          Profil
        </Link>
        <Link className="text" to="/settings/security">
          Sécurité
        </Link>
      </div>
      <form
        className="box"
        onSubmit={(e) => {
          e.preventDefault();
          const form = e.currentTarget;
          const fields = Object.fromEntries(new FormData(form));
          void action.run(async () => {
            if (security) {
              const res = await api<{ message: string }>('/user/password', 'PUT', fields);
              form.reset();
              return res.message;
            }
            setUser(await api<User>('/user', 'PATCH', fields));
            return 'Profil mis à jour.';
          });
        }}
      >
        <h2>{security ? 'Modifier le mot de passe' : 'Informations personnelles'}</h2>
        {security ? (
          <>
            <label>
              Mot de passe actuel
              <input
                name="current_password"
                type="password"
                autoComplete="current-password"
                required
              />
            </label>
            <Passwords />
          </>
        ) : (
          <>
            <Identity user={user} />
            <label>
              Adresse e-mail
              <input type="email" name="email" defaultValue={user.email} required maxLength={255} />
            </label>
            {user.email_verified_at ? (
              <p>Adresse vérifiée</p>
            ) : (
              <button
                type="button"
                className="btn"
                disabled={action.busy}
                onClick={() =>
                  action.run(
                    async () =>
                      (await api<{ message: string }>('/email/verification-notification', 'POST'))
                        .message,
                  )
                }
              >
                Renvoyer le lien de vérification
              </button>
            )}
          </>
        )}
        <Feedback {...action} />
        <button className="btn primary" disabled={action.busy}>
          Enregistrer
        </button>
      </form>
    </div>
  );
}
