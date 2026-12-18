import { appName } from './config';
import { useEffect, useRef, useState } from 'react';
import {
  BrowserRouter,
  Routes,
  Route,
  Navigate,
  useNavigate,
  Link,
  NavLink,
  Outlet,
  useLocation,
  useMatch,
} from 'react-router-dom';
import { Icon, type IconName } from './components/Icon';
import { ActionLink } from './components/UI';
import { Dashboard } from './Dashboard';
import { Session, useSession, useAction, useQuery } from './services/hooks';
import { ConversationProvider } from './services/conversation';
import { api, tokenKey, type User } from './services/api';
import { Loading, Feedback } from './components/Controls';
import { Auth, Profile, VerifyEmail } from './Account';
import { Documents, DocumentEditor } from './Documents';
import { Chat, History } from './Chat';
import { Credits, Invoices } from './Billing';
import { Admin } from './Admin';
import { AssistantHost } from './components/Assistant/AssistantHost';
import s from './Layout.module.css';

type Page = { path: string; title: string; icon: IconName };
const workspace: Page[] = [
  { path: '/', title: 'Tableau de bord', icon: 'dashboard' },
  { path: '/documents', title: 'Mes documents', icon: 'folder' },
  { path: '/chat', title: 'Assistant IA', icon: 'spark' },
  { path: '/credits', title: 'Boutique', icon: 'coins' },
  { path: '/history', title: 'Historique', icon: 'history' },
];
const account: Page[] = [
  { path: '/billing', title: 'Factures', icon: 'invoice' },
  { path: '/settings/profile', title: 'Mon profil', icon: 'user' },
];
const adminPage: Page = { path: '/admin', title: 'Administration', icon: 'dashboard' };
const pages = [...workspace, ...account, adminPage];
function Sidebar({ close }: { close?: () => void }) {
  const { user } = useSession();
  const navigate = useNavigate();
  const action = useAction();
  return (
    <div className={s.sidebar}>
      <div className={s.brand}>
        <Link to="/" onClick={close}>
          <img width="35" height="35" src="/favicon.svg" alt="" />
          {appName}
        </Link>
        {close && (
          <button aria-label="Fermer le menu" onClick={close}>
            <Icon name="close" />
          </button>
        )}
      </div>
      <nav aria-label="Navigation principale">
        {[workspace, user.role === 'admin' ? [...account, adminPage] : account].map((group, i) => (
          <div key={i}>
            <p>{i ? 'Compte' : 'Espace de travail'}</p>
            {group.map(({ title, path, icon }) => (
              <NavLink key={path} to={path} onClick={close}>
                <Icon name={icon} />
                {title}
                {path === '/credits' && (
                  <span className={s.badge} aria-label={user.credit_balance + ' crédits'}>
                    {user.credit_balance}
                  </span>
                )}
              </NavLink>
            ))}
          </div>
        ))}
      </nav>
      <div className={s.logout}>
        <button
          className="btn"
          disabled={action.busy}
          onClick={() =>
            action.run(async () => {
              let message = '';
              try {
                await api('/logout', 'POST');
              } catch {
                message = 'Session fermée localement. Révocation du jeton non confirmée.';
              }
              sessionStorage.removeItem(tokenKey);
              navigate('/login', { replace: true, state: { message } });
            })
          }
        >
          Déconnexion
        </button>
        <Feedback {...action} />
      </div>
    </div>
  );
}
function Layout() {
  const dialog = useRef<HTMLDialogElement>(null);
  const main = useRef<HTMLElement>(null);
  const shell = useRef<HTMLDivElement>(null);
  const isChat = Boolean(useMatch('/chat/*'));

  // Le clavier mobile peut réduire la zone visible sans modifier 100dvh.
  useEffect(() => {
    const viewport = window.visualViewport;
    const container = shell.current;
    if (!isChat || !viewport || !container) return;
    const resize = () => {
      container.style.height = viewport.scale === 1 ? viewport.height + 'px' : '';
    };
    resize();
    viewport.addEventListener('resize', resize);
    return () => {
      viewport.removeEventListener('resize', resize);
      container.style.height = '';
    };
  }, [isChat]);
  const { pathname } = useLocation();
  const {
    user: { name },
  } = useSession();
  const title =
    pages.find((page) => (page.path === '/' ? pathname === '/' : pathname.startsWith(page.path)))
      ?.title ?? appName;
  useEffect(() => {
    document.title = title === appName ? appName : title + ' · ' + appName;
    main.current?.focus();
  }, [pathname, title]);
  return (
    <>
      <a className={s.skip} href="#content">
        Aller au contenu
      </a>
      <aside className={s.desktop}>
        <Sidebar />
      </aside>
      <dialog
        aria-label="Menu"
        ref={dialog}
        onClick={(event) => {
          if (event.target === event.currentTarget) dialog.current?.close();
        }}
      >
        <Sidebar close={() => dialog.current?.close()} />
      </dialog>
      <div ref={shell} className={isChat ? `${s.body} ${s.chatLayout}` : s.body}>
        <header className={s.top}>
          <button
            onClick={() => dialog.current?.showModal()}
            aria-label="Ouvrir le menu"
            aria-haspopup="dialog"
          >
            <Icon name="menu" />
          </button>
          <span className={s.crumb}>
            Mon espace <Icon name="right" size={15} />
          </span>
          {title}
          <Link className={s.profile} to="/settings/profile" aria-label={'Profil de ' + name}>
            <b>
              {name
                .trim()
                .split(/\s+/)
                .slice(0, 2)
                .map((word) => word[0])
                .join('')}
            </b>
            <span>{name}</span>
          </Link>
        </header>
        <main id="content" tabIndex={-1} ref={main}>
          <Outlet key={pathname} />
        </main>
      </div>
    </>
  );
}

function Workspace() {
  const navigate = useNavigate();
  const token = sessionStorage.getItem(tokenKey);
  const query = useQuery<User>(token ? '/user' : null);
  const [updated, setUser] = useState<User>();
  const user = updated ?? query.data;
  useEffect(() => {
    function expire() {
      navigate('/login', {
        replace: true,
        state: { message: 'Session expirée. Reconnectez-vous.' },
      });
    }
    window.addEventListener('session-expired', expire);
    return () => window.removeEventListener('session-expired', expire);
  }, [navigate]);
  if (!token) return <Navigate to="/login" replace />;
  if (!user)
    return (
      <div className="auth">
        <Loading {...query} />
      </div>
    );
  return (
    <Session.Provider value={{ user, setUser }}>
      <ConversationProvider>
        <Layout />
        <AssistantHost />
      </ConversationProvider>
    </Session.Provider>
  );
}
export default function App() {
  return (
    <BrowserRouter>
      <Routes>
        {['login', 'register', 'forgot-password', 'reset-password'].map((path) => (
          <Route key={path} path={path} element={<Auth key={path} />} />
        ))}
        <Route path="verify-email/:id/:hash" element={<VerifyEmail />} />
        <Route element={<Workspace />}>
          <Route index element={<Dashboard />} />
          <Route path="documents" element={<Documents />} />
          <Route path="documents/new" element={<DocumentEditor />} />
          <Route path="documents/:id" element={<DocumentEditor />} />
          <Route path="history" element={<History />} />
          <Route path="chat/:id?" element={<Chat />} />
          <Route path="credits" element={<Credits />} />
          <Route path="billing" element={<Invoices />} />
          <Route path="settings/profile" element={<Profile />} />
          <Route path="settings/company" element={<Profile />} />
          <Route path="settings/security" element={<Profile />} />
          <Route path="admin" element={<Admin />} />
          <Route
            path="*"
            element={
              <section className={s.placeholder}>
                <h1>Page introuvable</h1>
                <ActionLink to="/" icon="dashboard">
                  Retour au tableau de bord
                </ActionLink>
              </section>
            }
          />
        </Route>
      </Routes>
    </BrowserRouter>
  );
}
