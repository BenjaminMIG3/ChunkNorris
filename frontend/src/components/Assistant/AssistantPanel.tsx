import { useCallback, useEffect, useRef, useState, type FormEvent } from 'react';
import { createPortal } from 'react-dom';
import { Link, useNavigate } from 'react-router-dom';
import { ApiError, errorText } from '../../services/api';
import { useSession } from '../../services/hooks';
import { useConversation } from '../../services/conversation';
import { Icon } from '../Icon';
import { persistPanelSize, readPanelSize, SIZE_OPTS, type PanelSize } from './assistant-panel-size';
import s from './Assistant.module.css';

const SUGGESTIONS = [
  'Résume le contenu de mes documents',
  'Quelle procédure de remboursement est décrite ?',
  'Quels points importants ressortent de mes fichiers ?',
];

export function AssistantPanel() {
  const navigate = useNavigate();
  const { user } = useSession();
  const {
    conversationId,
    messages,
    loading,
    busy,
    panelOpen,
    setPanelOpen,
    startNewConversation,
    send,
  } = useConversation();
  const [size, setSize] = useState<PanelSize>(readPanelSize);
  const [input, setInput] = useState('');
  const [status, setStatus] = useState('');
  const [error, setError] = useState('');
  const wasOpen = useRef(false);
  const trigger = useRef<HTMLButtonElement>(null);
  const closeButton = useRef<HTMLButtonElement>(null);
  const [compact, setCompact] = useState(false);
  const modal = panelOpen && (compact || size !== 'sm');
  const logRef = useRef<HTMLDivElement>(null);
  const ctlRef = useRef<AbortController | null>(null);

  useEffect(() => {
    const media = window.matchMedia('(max-width: 640px)');
    const update = () => setCompact(media.matches);
    update();
    media.addEventListener('change', update);
    return () => media.removeEventListener('change', update);
  }, []);

  useEffect(() => {
    if (panelOpen) closeButton.current?.focus();
    else if (wasOpen.current) trigger.current?.focus();
    wasOpen.current = panelOpen;
  }, [panelOpen]);

  useEffect(() => {
    const root = document.getElementById('root');
    if (!modal || !root) return;
    root.inert = true;
    return () => {
      root.inert = false;
    };
  }, [modal]);

  const scrollLog = useCallback(() => {
    const el = logRef.current;
    if (el) el.scrollTop = el.scrollHeight;
  }, []);

  useEffect(() => {
    scrollLog();
  }, [messages, status, scrollLog]);

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape' && panelOpen) setPanelOpen(false);
    };
    document.addEventListener('keydown', onKey);
    return () => document.removeEventListener('keydown', onKey);
  }, [panelOpen, setPanelOpen]);

  const chooseSize = (next: PanelSize) => {
    setSize(next);
    persistPanelSize(next);
  };

  const ask = async (question: string) => {
    const content = question.trim();
    if (!content || busy) return;
    if (user.credit_balance < 1) {
      setError('Crédits insuffisants. Achetez des crédits pour poser une question.');
      return;
    }

    setInput('');
    setError('');
    setStatus('Réflexion…');
    const ctl = new AbortController();
    ctlRef.current = ctl;

    try {
      await send(content, ctl.signal);
    } catch (err) {
      if (err instanceof ApiError && err.status === 499) setError('Réponse interrompue.');
      else setError(errorText(err));
    } finally {
      if (ctlRef.current === ctl) ctlRef.current = null;
      setStatus('');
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

  const empty = messages.length === 0 && !status && !loading;
  const sizeClass = size === 'lg' ? s.sizeLg : size === 'md' ? s.sizeMd : s.sizeSm;

  const ui = (
    <>
      <button
        type="button"
        ref={trigger}
        aria-haspopup="dialog"
        aria-controls="assistant-panel"
        className={s.fab}
        hidden={panelOpen}
        aria-label="Ouvrir l’assistant"
        onClick={() => setPanelOpen(true)}
      >
        <Icon name="spark" size={18} />
        <span>Assistant</span>
      </button>
      {panelOpen && size !== 'sm' ? (
        <button
          type="button"
          className={size === 'md' ? `${s.scrim} ${s.scrimSoft}` : s.scrim}
          tabIndex={-1}
          aria-label="Fermer l’assistant"
          onClick={() => setPanelOpen(false)}
        />
      ) : null}
      <section
        id="assistant-panel"
        role="dialog"
        aria-modal={modal}
        className={`${s.panel} ${sizeClass}`}
        aria-label="Assistant IA"
        hidden={!panelOpen}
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
                aria-label={opt.label + ' · ' + opt.title}
                title={opt.title}
                onClick={() => chooseSize(opt.id)}
              >
                {opt.label}
              </button>
            ))}
          </div>
          <button
            type="button"
            className={s.iconBtn}
            onClick={() => {
              ctlRef.current?.abort();
              startNewConversation();
              navigate('/chat', { state: { fresh: true } });
            }}
          >
            Nouvelle
          </button>
          <button
            type="button"
            className={`${s.iconBtn} ${s.close}`}
            ref={closeButton}
            aria-label="Fermer l’assistant"
            onClick={() => setPanelOpen(false)}
          >
            ×
          </button>
        </header>
        <div className={s.log} role="log" tabIndex={0} aria-label="Messages" ref={logRef}>
          {loading && !messages.length ? (
            <div className={s.status}>Chargement de la conversation…</div>
          ) : null}
          {empty ? (
            <div className={s.empty}>
              <p>
                Posez une question sur vos documents analysés. Les réponses s’appuient uniquement
                sur vos fichiers, avec sources consultables.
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
            <>
              {messages.map((message) =>
                message.role === 'user' ? (
                  <div className={`${s.msg} ${s.user}`} key={message.id}>
                    <strong className={s.author}>Vous</strong>
                    {message.content}
                  </div>
                ) : (
                  <div className={`${s.msg} ${s.assistant}`} key={message.id}>
                    <strong className={s.author}>Assistant IA</strong>
                    <div className={s.answer}>
                      {message.found === false
                        ? 'Information introuvable dans vos documents.'
                        : message.content}
                    </div>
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
                              onClick={() => setPanelOpen(false)}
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
              )}
              {status ? (
                <div className={`${s.msg} ${s.assistant}`}>
                  <div className={s.status}>{status}</div>
                </div>
              ) : null}
              {error ? (
                <div className={`${s.msg} ${s.assistant}`}>
                  <div role="alert" className={s.alert}>
                    {error}
                  </div>
                </div>
              ) : null}
            </>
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
            <Link to="/credits" onClick={() => setPanelOpen(false)}>
              Acheter des crédits
            </Link>
          ) : null}
          {conversationId ? (
            <Link to={'/chat/' + conversationId} onClick={() => setPanelOpen(false)}>
              Ouvrir en page complète
            </Link>
          ) : (
            <Link to="/chat" state={{ fresh: true }} onClick={() => setPanelOpen(false)}>
              Page assistant
            </Link>
          )}
          <Link to="/history" onClick={() => setPanelOpen(false)}>
            Historique
          </Link>
        </p>
      </section>
    </>
  );

  return createPortal(ui, document.body);
}
