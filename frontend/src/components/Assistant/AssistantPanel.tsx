import { useCallback, useEffect, useRef, useState, type FormEvent } from 'react';
import { createPortal } from 'react-dom';
import { Link } from 'react-router-dom';
import {
  api,
  ApiError,
  errorText,
  type Conversation,
  type Message,
  type User,
} from '../../services/api';
import { useSession } from '../../services/hooks';
import { Icon } from '../Icon';
import { persistPanelSize, readPanelSize, SIZE_OPTS, type PanelSize } from './assistant-panel-size';
import s from './Assistant.module.css';

const SUGGESTIONS = [
  'Résume le contenu de mes documents',
  'Quelle procédure de remboursement est décrite ?',
  'Quels points importants ressortent de mes fichiers ?',
];

type Source = NonNullable<Message['sources']>[number];

type ChatMessage =
  | { role: 'user'; text: string }
  | {
      role: 'assistant';
      text?: string;
      status?: string;
      found?: boolean;
      sources?: Source[];
      error?: boolean;
    };

type AskReply = {
  answer: string;
  found: boolean;
  sources: Source[];
};

export function AssistantPanel() {
  const { user, setUser } = useSession();
  const [open, setOpen] = useState(false);
  const [size, setSize] = useState<PanelSize>(readPanelSize);
  const [busy, setBusy] = useState(false);
  const [input, setInput] = useState('');
  const [messages, setMessages] = useState<ChatMessage[]>([]);
  const [conversationId, setConversationId] = useState<number | null>(null);
  const logRef = useRef<HTMLDivElement>(null);
  const ctlRef = useRef<AbortController | null>(null);
  const active = useRef(true);

  useEffect(() => {
    active.current = true;
    return () => {
      active.current = false;
      ctlRef.current?.abort();
    };
  }, []);

  const scrollLog = useCallback(() => {
    const el = logRef.current;
    if (el) el.scrollTop = el.scrollHeight;
  }, []);

  useEffect(() => {
    scrollLog();
  }, [messages, scrollLog]);

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape' && open) setOpen(false);
    };
    document.addEventListener('keydown', onKey);
    return () => document.removeEventListener('keydown', onKey);
  }, [open]);

  const chooseSize = (next: PanelSize) => {
    setSize(next);
    persistPanelSize(next);
  };

  const clear = useCallback(() => {
    ctlRef.current?.abort();
    ctlRef.current = null;
    setConversationId(null);
    setMessages([]);
    setBusy(false);
  }, []);

  const ask = async (question: string) => {
    const content = question.trim();
    if (!content || busy) return;
    if (user.credit_balance < 1) {
      setMessages((m) => [
        ...m,
        { role: 'user', text: content },
        {
          role: 'assistant',
          text: 'Crédits insuffisants. Achetez des crédits pour poser une question.',
          error: true,
        },
      ]);
      return;
    }

    setInput('');
    setMessages((m) => [...m, { role: 'user', text: content }, { role: 'assistant', status: 'Réflexion…' }]);
    setBusy(true);
    const ctl = new AbortController();
    ctlRef.current = ctl;

    try {
      let threadId = conversationId;
      if (!threadId) {
        const conversation = await api<Conversation>(
          '/conversations',
          'POST',
          { title: content.slice(0, 100) },
          ctl.signal,
        );
        threadId = conversation.id;
        if (!active.current) return;
        setConversationId(threadId);
      }

      const response = await api<AskReply>(
        '/conversations/' + threadId + '/messages',
        'POST',
        { content },
        ctl.signal,
      );

      if (
        typeof response.answer !== 'string' ||
        typeof response.found !== 'boolean' ||
        !Array.isArray(response.sources)
      ) {
        throw new ApiError(502, 'Réponse invalide. Réessayez ou ouvrez l’historique.');
      }

      if (!active.current) return;

      const text =
        response.found === false
          ? 'Information introuvable dans vos documents.'
          : response.answer;

      setMessages((m) => {
        const next = [...m];
        next[next.length - 1] = {
          role: 'assistant',
          text,
          found: response.found,
          sources: response.sources,
        };
        return next;
      });
    } catch (error) {
      if (!active.current) return;
      if (error instanceof ApiError && error.status === 499) {
        setMessages((m) => {
          const next = [...m];
          next[next.length - 1] = { role: 'assistant', text: 'Réponse interrompue.', error: true };
          return next;
        });
      } else {
        if (error instanceof ApiError && error.status === 402)
          setUser({ ...user, credit_balance: 0 });
        setMessages((m) => {
          const next = [...m];
          next[next.length - 1] = {
            role: 'assistant',
            text: errorText(error),
            error: true,
          };
          return next;
        });
      }
    } finally {
      if (ctlRef.current === ctl) ctlRef.current = null;
      setBusy(false);
      void api<User>('/user')
        .then((fresh) => {
          if (active.current) setUser(fresh);
        })
        .catch(() => {});
    }
  };

  const onSubmit = (e: FormEvent) => {
    e.preventDefault();
    if (busy) {
      ctlRef.current?.abort();
      return;
    }
    const q = input.trim();
    if (q) void ask(q);
  };

  const empty = messages.length === 0;
  const sizeClass = size === 'lg' ? s.sizeLg : size === 'md' ? s.sizeMd : s.sizeSm;

  const ui = (
    <>
      <button
        type="button"
        className={s.fab}
        hidden={open}
        aria-label="Ouvrir l’assistant"
        onClick={() => setOpen(true)}
      >
        <Icon name="spark" size={18} />
        <span>Assistant</span>
      </button>
      {open && size !== 'sm' ? (
        <button
          type="button"
          className={size === 'md' ? `${s.scrim} ${s.scrimSoft}` : s.scrim}
          aria-label="Fermer l’assistant"
          onClick={() => setOpen(false)}
        />
      ) : null}
      <section
        className={`${s.panel} ${sizeClass}`}
        aria-label="Assistant IA"
        hidden={!open}
      >
        <header className={s.header}>
          <div className={s.title}>
            <b>Assistant</b>
            <span>Questions sourcées sur vos documents</span>
          </div>
          <div className={s.size} role="group" aria-label="Taille du panneau">
            {SIZE_OPTS.map((opt) => (
              <button
                key={opt.id}
                type="button"
                className={`${s.sizeBtn}${size === opt.id ? ` ${s.sizeOn}` : ''}`}
                aria-pressed={size === opt.id}
                title={opt.title}
                onClick={() => chooseSize(opt.id)}
              >
                {opt.label}
              </button>
            ))}
          </div>
          <button type="button" className={s.iconBtn} onClick={clear}>
            Effacer
          </button>
          <button
            type="button"
            className={`${s.iconBtn} ${s.close}`}
            aria-label="Fermer"
            onClick={() => setOpen(false)}
          >
            ×
          </button>
        </header>
        <div className={s.log} aria-live="polite" ref={logRef}>
          {empty ? (
            <div className={s.empty}>
              <p>
                Posez une question sur vos documents analysés. Les réponses s’appuient uniquement sur
                vos fichiers, avec sources consultables.
              </p>
              <div className={s.suggestions}>
                {SUGGESTIONS.map((item) => (
                  <button
                    key={item}
                    type="button"
                    className={s.chip}
                    disabled={busy}
                    onClick={() => void ask(item)}
                  >
                    {item}
                  </button>
                ))}
              </div>
            </div>
          ) : (
            messages.map((message, index) =>
              message.role === 'user' ? (
                <div className={`${s.msg} ${s.user}`} key={index}>
                  {message.text}
                </div>
              ) : (
                <div className={`${s.msg} ${s.assistant}`} key={index}>
                  {message.status && !message.text ? (
                    <div className={s.status}>{message.status}</div>
                  ) : null}
                  {message.text ? (
                    <div className={message.error ? s.alert : s.answer}>{message.text}</div>
                  ) : null}
                  {message.found === true && !message.sources?.length ? (
                    <p className={s.alert} role="alert">
                      Aucune source fournie pour cette réponse.
                    </p>
                  ) : null}
                  {message.found &&
                    message.sources?.map((source, i) => (
                      <details className={s.sourceBlock} key={i}>
                        <summary>
                          Source {i + 1} · {source.title}
                        </summary>
                        <blockquote>{source.excerpt}</blockquote>
                        {source.document_id ? (
                          <Link
                            className="text"
                            to={'/documents/' + source.document_id}
                            onClick={() => setOpen(false)}
                          >
                            Consulter le document
                          </Link>
                        ) : (
                          <small className={s.source}>Document supprimé</small>
                        )}
                      </details>
                    ))}
                </div>
              ),
            )
          )}
        </div>
        <form className={s.form} onSubmit={onSubmit}>
          <textarea
            className={s.input}
            rows={2}
            placeholder="Posez une question…"
            aria-label="Votre question"
            value={input}
            maxLength={8000}
            onChange={(e) => setInput(e.target.value)}
            onKeyDown={(e) => {
              if (e.key === 'Enter' && !e.shiftKey && !e.nativeEvent.isComposing) {
                e.preventDefault();
                onSubmit(e);
              }
            }}
          />
          <button
            type="submit"
            className={s.send}
            disabled={!busy && (!input.trim() || user.credit_balance < 1)}
          >
            {busy ? 'Arrêter' : 'Envoyer'}
          </button>
        </form>
        <p className={s.footer}>
          <span>{user.credit_balance} crédits · 1 par question</span>
          {user.credit_balance < 1 ? (
            <Link to="/credits" onClick={() => setOpen(false)}>
              Acheter des crédits
            </Link>
          ) : null}
          {conversationId ? (
            <Link to={'/chat/' + conversationId} onClick={() => setOpen(false)}>
              Ouvrir en page complète
            </Link>
          ) : (
            <Link to="/chat" onClick={() => setOpen(false)}>
              Page assistant
            </Link>
          )}
          <Link to="/history" onClick={() => setOpen(false)}>
            Historique
          </Link>
        </p>
      </section>
    </>
  );

  return createPortal(ui, document.body);
}
