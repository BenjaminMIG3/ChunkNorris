import { useEffect, useRef, useState } from 'react';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom';
import {
  api,
  ApiError,
  type Page,
  type Conversation,
  type Message,
  type User,
} from './services/api';
import { usePage, useAction, useQuery, useSession, date } from './services/hooks';
import { Feedback, Loading, Pager } from './components/Controls';
import { ActionLink } from './components/UI';
import { Icon } from './components/Icon';
export function History() {
  const page = usePage();
  const query = useQuery<Page<Conversation>>('/conversations?page=' + page);
  if (!query.data) return <Loading {...query} />;
  return (
    <div className="stack">
      <div className="bar spread">
        <h1>Historique</h1>
        <ActionLink to="/chat" icon="spark">
          Nouvelle conversation
        </ActionLink>
      </div>
      <section className="box">
        {query.data.data.map((c) => (
          <Link className="line" key={c.id} to={'/chat/' + c.id}>
            <div>
              <strong>{c.title || 'Sans titre'}</strong>
              <p>{date(c.updated_at)}</p>
            </div>
            <Icon name="right" />
          </Link>
        ))}
        {!query.data.data.length && <p>Vous n’avez pas encore posé de question.</p>}
        <Pager meta={query.data.meta} />
      </section>
    </div>
  );
}
export function Bubble({ item }: { item: Message }) {
  const mine = item.role === 'user';
  return (
    <article className={'bubble ' + (mine ? 'mine' : '')}>
      <div className="bar spread">
        <strong>{mine ? 'Vous' : 'Assistant IA'}</strong>
        <small>{date(item.created_at)}</small>
      </div>
      <div className="answer">
        {item.found === false ? 'Information introuvable dans vos documents.' : item.content}
      </div>
      {item.found && !item.sources?.length && (
        <p role="alert">Aucune source fournie pour cette réponse.</p>
      )}
      {item.found &&
        item.sources?.map((source, i) => (
          <details key={i}>
            <summary>
              Source {i + 1} · {source.title}
            </summary>
            <blockquote>{source.excerpt}</blockquote>
            {source.document_id ? (
              <Link className="text" to={'/documents/' + source.document_id}>
                Consulter le document
              </Link>
            ) : (
              <small>Document supprimé</small>
            )}
          </details>
        ))}
    </article>
  );
}
export function Chat() {
  const { id } = useParams();
  const page = usePage();
  const [params, setParams] = useSearchParams();
  const navigate = useNavigate();
  const { user, setUser } = useSession();
  const [question, setQuestion] = useState('');
  const [sending, setSending] = useState('');
  const active = useRef(true);
  useEffect(() => {
    active.current = true;
    return () => {
      active.current = false;
    };
  }, []);
  const thread = useRef(id ? Number(id) : null);
  const end = useRef<HTMLDivElement>(null);
  const action = useAction();
  const query = useQuery<Page<Message>>(
    id ? '/conversations/' + Number(id) + '/messages?page=' + page : null,
  );
  const messages = query.data;
  useEffect(() => {
    if (messages && !params.has('page') && messages.meta.last_page > 1) {
      setParams({ page: String(messages.meta.last_page) }, { replace: true });
      return;
    }
    if (messages?.data.length || sending) end.current?.scrollIntoView({ block: 'center' });
  }, [messages, sending, params, setParams]);
  async function send() {
    const content = question.trim();
    if (!content || user.credit_balance < 1) return;
    if (!thread.current) {
      const conversation = await api<Conversation>('/conversations', 'POST', {
        title: content.slice(0, 100),
      });
      thread.current = conversation.id;
    }
    const path = '/conversations/' + thread.current + '/messages';
    setSending(content);
    try {
      const response = await api<{ answer: string; found: boolean; sources: unknown[] }>(
        path,
        'POST',
        { content },
      );
      if (
        typeof response.answer !== 'string' ||
        typeof response.found !== 'boolean' ||
        !Array.isArray(response.sources)
      )
        throw new ApiError(502, 'Réponse invalide. Consultez l’historique avant de réessayer.');
      if (!active.current) return;
      setQuestion('');
      if (!id) navigate('/chat/' + thread.current, { replace: true });
      else if (params.has('page')) setParams({}, { replace: true });
      else query.refresh();
    } catch (error) {
      if (error instanceof ApiError && error.status === 402)
        setUser({ ...user, credit_balance: 0 });
      throw error;
    } finally {
      setSending('');
      void api<User>('/user')
        .then(setUser)
        .catch(() => {});
    }
  }
  if (id && !messages) return <Loading {...query} />;
  return (
    <div className="stack narrow">
      <div className="bar spread">
        <h1>Assistant IA</h1>
        <Link className="text" to="/history">
          Historique
        </Link>
        {id && (
          <Link className="text" to="/chat">
            Nouvelle conversation
          </Link>
        )}
      </div>
      {messages && <Pager meta={messages.meta} />}
      {!messages?.data.length && !sending && (
        <section className="box welcome">
          <Icon name="spark" size={36} />
          <h2>Que souhaitez-vous savoir ?</h2>
          <p>
            Posez une question sur vos documents analysés. Ouvrez les sources pour vérifier les
            passages cités.
          </p>
          <Link className="text" to="/documents">
            Consulter mes documents
          </Link>
        </section>
      )}
      <div className="stack" role="log" aria-label="Messages">
        {messages?.data.map((item) => (
          <Bubble key={item.id} item={item} />
        ))}
        {sending && <div className="bubble mine">{sending}</div>}
        <div ref={end} />
      </div>
      <form
        className="box composer"
        onSubmit={(e) => {
          e.preventDefault();
          void action.run(send);
        }}
      >
        <label>
          Votre question
          <textarea
            value={question}
            onChange={(e) => setQuestion(e.target.value)}
            onKeyDown={(e) => {
              if (e.key === 'Enter' && !e.shiftKey && !e.nativeEvent.isComposing) {
                e.preventDefault();
                if (question.trim() && user.credit_balance > 0)
                  e.currentTarget.form?.requestSubmit();
              }
            }}
            disabled={action.busy}
            maxLength={8000}
            rows={3}
            required
            placeholder="Quelle est la procédure de remboursement ?"
          />
        </label>
        <Feedback {...action} />
        <div className="bar spread">
          <Link className="text" to="/credits">
            {user.credit_balance} crédits · 1 par question
          </Link>
          {user.credit_balance > 0 ? (
            <button className="btn primary" disabled={!question.trim() || action.busy}>
              Envoyer <Icon name="arrow" size={16} />
            </button>
          ) : (
            <Link to="/credits" className="btn primary">
              Acheter des crédits
            </Link>
          )}
        </div>
      </form>
    </div>
  );
}
