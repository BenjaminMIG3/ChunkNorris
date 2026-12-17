import { Link } from 'react-router-dom';
import { Icon, type IconName } from './components/Icon';
import { ActionLink, Panel } from './components/UI';
import type { Doc, Page, Conversation } from './services/api';
import { useQuery, useSession, date, statusLabel } from './services/hooks';
import { Loading } from './components/Controls';
import s from './Dashboard.module.css';

function Metric({
  icon,
  label,
  value,
  detail,
  to,
}: {
  icon: IconName;
  label: string;
  value: number;
  detail: string;
  to: string;
}) {
  return (
    <Link className={s.metric} to={to}>
      <span className={s.tile}>
        <Icon name={icon} size={22} />
      </span>
      <div>
        {label}
        <strong>{value}</strong>
        <small>{detail}</small>
      </div>
      <Icon name="right" size={17} />
    </Link>
  );
}
function AssistantBanner() {
  return (
    <section className={s.banner}>
      <svg className={s.waves} viewBox="0 0 550 190" preserveAspectRatio="none" aria-hidden="true">
        {Array.from({ length: 34 }, (_, i) => (
          <path
            key={i}
            d={`M0 ${165 + i * 2} C160 ${172 - i * 5},245 ${-60 + i * 7},375 ${76 + i * 2} S540 ${108 - i * 6},600 32`}
          />
        ))}
      </svg>
      <span className={s.star}>
        <Icon name="spark" size={48} />
      </span>
      <h2>Interrogez vos documents</h2>
      <p>Obtenez une réponse précise avec ses sources.</p>
      <ActionLink to="/chat" icon="spark">
        Continuer l’assistant IA
      </ActionLink>
    </section>
  );
}
export function Dashboard() {
  const { user } = useSession();
  const docs = useQuery<Page<Doc>>('/documents');
  const chats = useQuery<Page<Conversation>>('/conversations');
  if (!docs.data) return <Loading {...docs} />;
  if (!chats.data) return <Loading {...chats} />;
  return (
    <div className={s.page}>
      <div className={s.intro}>
        <div>
          <h1>Bonjour, {user.name.split(' ')[0]}</h1>
          <p>Voici un aperçu de votre espace de travail.</p>
        </div>
        <ActionLink to="/documents/new" icon="upload">
          Ajouter un document
        </ActionLink>
      </div>
      <div className={s.metrics}>
        <Metric
          label="Documents"
          value={docs.data.meta.total}
          icon="folder"
          detail="Bibliothèque privée"
          to="/documents"
        />
        <Metric
          label="Conversations"
          value={chats.data.meta.total}
          icon="chat"
          detail="Historique complet"
          to="/history"
        />
        <Metric
          label="Crédits disponibles"
          value={user.credit_balance}
          icon="coins"
          detail="Acheter des crédits"
          to="/credits"
        />
      </div>
      <AssistantBanner />
      <div className={s.panels}>
        <Panel title="Documents récents" to="/documents">
          {!docs.data.data.length ? (
            <p className="empty">Ajoutez votre premier document.</p>
          ) : (
            docs.data.data.slice(0, 4).map((doc) => (
              <Link className={s.row} key={doc.id} to={'/documents/' + doc.id}>
                <span className={s[doc.original_filename.split('.').pop()?.toUpperCase() || 'TXT']}>
                  <Icon name="file" />
                </span>
                <div>
                  {doc.title}
                  <small>
                    {doc.original_filename.split('.').pop()?.toUpperCase() || 'TXT'} ·{' '}
                    {date(doc.created_at)}
                  </small>
                </div>
                <span className={doc.status === 'ready' ? s.ready : s.pending}>
                  {statusLabel[doc.status]}
                </span>
              </Link>
            ))
          )}
        </Panel>
        <Panel title="Conversations récentes" to="/history">
          {!chats.data.data.length ? (
            <p className="empty">Aucune conversation pour le moment.</p>
          ) : (
            chats.data.data.slice(0, 4).map((item) => (
              <Link className={s.row} key={item.id} to={'/chat/' + item.id}>
                <span className={s.message}>
                  <Icon name="chat" size={18} />
                </span>
                <div>
                  {item.title || 'Sans titre'}
                  <small>{date(item.updated_at)}</small>
                </div>
                <Icon name="right" size={16} />
              </Link>
            ))
          )}
        </Panel>
      </div>
    </div>
  );
}
