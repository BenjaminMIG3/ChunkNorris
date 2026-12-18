import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import { Link, useLocation, useNavigate, useParams } from 'react-router-dom';
import { ApiError, type Page, type Conversation, type Message } from './services/api';
import { usePage, useAction, useQuery, useSession, date } from './services/hooks';
import { useConversation } from './services/conversation';
import { Feedback, Loading, Pager } from './components/Controls';
import { Icon } from './components/Icon';

export function History() {
  const page = usePage();
  const navigate = useNavigate();
  const query = useQuery<Page<Conversation>>('/conversations?page=' + page);
  const { conversationId, selectConversation, startNewConversation } = useConversation();
  if (!query.data) return <Loading {...query} />;
  return (
    <div className="stack">
      <div className="bar spread">
        <h1>Historique</h1>
        <button
          type="button"
          className="btn primary"
          onClick={() => {
            startNewConversation();
            navigate('/chat', { state: { fresh: true } });
          }}
        >
          <Icon name="spark" size={16} /> Nouvelle conversation
        </button>
      </div>
      <section className="box">
        {query.data.data.map((c) => (
          <button
            className={'line' + (c.id === conversationId ? ' active' : '')}
            type="button"
            key={c.id}
            aria-current={c.id === conversationId ? 'true' : undefined}
            onClick={() => {
              void selectConversation(c.id).then(() => {
                navigate('/chat/' + c.id);
              });
            }}
          >
            <div>
              <strong>{c.title || 'Sans titre'}</strong>
              <p>{date(c.updated_at)}</p>
            </div>
            <Icon name="right" />
          </button>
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
  const location = useLocation();
  const navigate = useNavigate();
  const { user } = useSession();
  const {
    conversationId,
    messages,
    loading,
    busy,
    selectConversation,
    startNewConversation,
    send,
  } = useConversation();
  const [question, setQuestion] = useState('');
  const log = useRef<HTMLDivElement>(null);
  const input = useRef<HTMLTextAreaElement>(null);
  const action = useAction();
  const routeId = id ? Number(id) : null;
  const fresh = Boolean((location.state as { fresh?: boolean } | null)?.fresh);

  useEffect(() => {
    if (routeId && Number.isFinite(routeId)) {
      if (routeId !== conversationId) void selectConversation(routeId);
      return;
    }
    if (fresh) return;
    if (conversationId) navigate('/chat/' + conversationId, { replace: true });
  }, [routeId, conversationId, fresh, selectConversation, navigate]);

  useLayoutEffect(() => {
    const field = input.current;
    if (!field) return;
    const resize = () => {
      const list = log.current;
      const atBottom = list && list.scrollHeight - list.clientHeight - list.scrollTop < 2;
      field.style.height = 'auto';
      field.style.height = field.scrollHeight + field.offsetHeight - field.clientHeight + 'px';
      if (atBottom) list.scrollTop = list.scrollHeight;
    };
    resize();
    window.addEventListener('resize', resize);
    return () => window.removeEventListener('resize', resize);
  }, [question]);

  useLayoutEffect(() => {
    const list = log.current;
    if (list) list.scrollTop = list.scrollHeight;
  }, [messages, loading]);

  async function submit() {
    const content = question.trim();
    if (!content || user.credit_balance < 1) return;
    try {
      const threadId = await send(content);
      setQuestion('');
      if (routeId !== threadId) navigate('/chat/' + threadId, { replace: true });
    } catch (error) {
      if (!(error instanceof ApiError && error.status === 499)) throw error;
    }
  }

  if (routeId && loading && routeId !== conversationId)
    return <Loading refresh={() => void selectConversation(routeId)} />;

  return (
    <div className="chat narrow">
      <div className="bar spread">
        <h1>Assistant IA</h1>
        <Link className="text" to="/history">
          <Icon name="history" size={16} /> Historique
        </Link>
        <button
          type="button"
          className="text"
          onClick={() => {
            startNewConversation();
            navigate('/chat', { state: { fresh: true } });
          }}
        >
          <Icon name="spark" size={16} /> Nouvelle conversation
        </button>
      </div>
      <div ref={log} className="stack chatMessages" tabIndex={0} role="log" aria-label="Messages">
        {!messages.length && !busy && (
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
        {messages.map((item) => (
          <Bubble key={item.id} item={item} />
        ))}
      </div>
      <form
        className="box composer"
        onSubmit={(e) => {
          e.preventDefault();
          void action.run(submit);
        }}
      >
        <label>
          <span className="questionLabel">
            Votre question <small id="chat-keyboard-hint">Maj + Entrée pour aller à la ligne</small>
          </span>
          <textarea
            aria-label="Votre question"
            aria-describedby="chat-keyboard-hint"
            value={question}
            onChange={(e) => setQuestion(e.target.value)}
            onKeyDown={(e) => {
              if (e.key === 'Enter' && !e.shiftKey && !e.nativeEvent.isComposing) {
                e.preventDefault();
                if (question.trim() && user.credit_balance > 0)
                  e.currentTarget.form?.requestSubmit();
              }
            }}
            disabled={action.busy || busy}
            maxLength={8000}
            ref={input}
            rows={1}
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
            <button className="btn primary" disabled={!question.trim() || action.busy || busy}>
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
