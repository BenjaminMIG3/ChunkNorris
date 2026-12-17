import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useRef,
  useState,
  type ReactNode,
} from 'react';
import { api, ApiError, type Conversation, type Message, type Page, type User } from './api';
import { useSession } from './hooks';

const STORAGE_KEY = 'chunknorris.activeConversation';

type AskReply = {
  answer: string;
  found: boolean;
  sources: NonNullable<Message['sources']>;
  message?: Message;
};

type ConversationContextValue = {
  conversationId: number | null;
  messages: Message[];
  loading: boolean;
  busy: boolean;
  panelOpen: boolean;
  setPanelOpen: (open: boolean) => void;
  selectConversation: (id: number) => Promise<void>;
  startNewConversation: () => void;
  send: (content: string, signal?: AbortSignal) => Promise<number>;
};

const ConversationContext = createContext<ConversationContextValue | null>(null);

function readStoredId(): number | null {
  const raw = sessionStorage.getItem(STORAGE_KEY);
  if (!raw) return null;
  const id = Number(raw);
  return Number.isFinite(id) && id > 0 ? id : null;
}

function persistId(id: number | null) {
  if (id === null) sessionStorage.removeItem(STORAGE_KEY);
  else sessionStorage.setItem(STORAGE_KEY, String(id));
}

async function fetchAllMessages(conversationId: number, signal?: AbortSignal): Promise<Message[]> {
  const first = await api<Page<Message>>(
    '/conversations/' + conversationId + '/messages?page=1',
    'GET',
    undefined,
    signal,
  );
  const pages = first.meta.last_page;
  if (pages <= 1) return first.data;

  const rest = await Promise.all(
    Array.from({ length: pages - 1 }, (_, i) =>
      api<Page<Message>>(
        '/conversations/' + conversationId + '/messages?page=' + (i + 2),
        'GET',
        undefined,
        signal,
      ),
    ),
  );
  return first.data.concat(...rest.map((page) => page.data));
}

export function ConversationProvider({ children }: { children: ReactNode }) {
  const { user, setUser } = useSession();
  const [conversationId, setConversationId] = useState<number | null>(readStoredId);
  const [messages, setMessages] = useState<Message[]>([]);
  const [loading, setLoading] = useState(() => readStoredId() !== null);
  const [busy, setBusy] = useState(false);
  const [panelOpen, setPanelOpen] = useState(false);
  const [bootId] = useState(readStoredId);
  const active = useRef(true);
  const loadSeq = useRef(0);
  const conversationRef = useRef<number | null>(conversationId);

  useEffect(() => {
    active.current = true;
    return () => {
      active.current = false;
    };
  }, []);

  useEffect(() => {
    conversationRef.current = conversationId;
  }, [conversationId]);

  const startNewConversation = useCallback(() => {
    loadSeq.current += 1;
    setConversationId(null);
    setMessages([]);
    setLoading(false);
    setBusy(false);
    persistId(null);
  }, []);

  const selectConversation = useCallback(async (id: number) => {
    if (!Number.isFinite(id) || id <= 0) return;
    const seq = ++loadSeq.current;
    setConversationId(id);
    persistId(id);
    setLoading(true);
    try {
      const loaded = await fetchAllMessages(id);
      if (!active.current || seq !== loadSeq.current) return;
      setMessages(loaded);
    } catch {
      if (!active.current || seq !== loadSeq.current) return;
      setMessages([]);
    } finally {
      if (active.current && seq === loadSeq.current) setLoading(false);
    }
  }, []);

  useEffect(() => {
    if (!bootId) return;
    const seq = ++loadSeq.current;
    let cancelled = false;
    void fetchAllMessages(bootId)
      .then((loaded) => {
        if (cancelled || !active.current || seq !== loadSeq.current) return;
        setMessages(loaded);
      })
      .catch(() => {
        if (cancelled || !active.current || seq !== loadSeq.current) return;
        setMessages([]);
      })
      .finally(() => {
        if (!cancelled && active.current && seq === loadSeq.current) setLoading(false);
      });
    return () => {
      cancelled = true;
    };
  }, [bootId]);

  const send = useCallback(
    async (content: string, signal?: AbortSignal): Promise<number> => {
      const text = content.trim();
      if (!text || busy) throw new ApiError(429, 'Une question est déjà en cours.');
      if (user.credit_balance < 1) throw new ApiError(402, 'Crédits insuffisants.');

      setBusy(true);
      const optimisticId = -Date.now();
      const now = new Date().toISOString();
      setMessages((prev) => [
        ...prev,
        { id: optimisticId, role: 'user', content: text, found: null, created_at: now },
      ]);

      try {
        let threadId = conversationRef.current;
        if (!threadId) {
          const conversation = await api<Conversation>(
            '/conversations',
            'POST',
            { title: text.slice(0, 100) },
            signal,
          );
          threadId = conversation.id;
          if (!active.current) return threadId;
          setConversationId(threadId);
          conversationRef.current = threadId;
          persistId(threadId);
        }

        const response = await api<AskReply>(
          '/conversations/' + threadId + '/messages',
          'POST',
          { content: text },
          signal,
        );

        if (
          typeof response.answer !== 'string' ||
          typeof response.found !== 'boolean' ||
          !Array.isArray(response.sources)
        ) {
          throw new ApiError(502, 'Réponse invalide. Consultez l’historique avant de réessayer.');
        }

        if (!active.current) return threadId;

        const assistant: Message =
          response.message && typeof response.message.id === 'number'
            ? response.message
            : {
                id: optimisticId - 1,
                role: 'assistant',
                content: response.answer,
                found: response.found,
                created_at: new Date().toISOString(),
                sources: response.sources,
              };

        setMessages((prev) => {
          const withoutOptimistic = prev.filter((item) => item.id !== optimisticId);
          return [
            ...withoutOptimistic,
            {
              id: optimisticId,
              role: 'user',
              content: text,
              found: null,
              created_at: now,
            },
            {
              ...assistant,
              sources: assistant.sources ?? response.sources,
              found: assistant.found ?? response.found,
            },
          ];
        });

        return threadId;
      } catch (error) {
        setMessages((prev) => prev.filter((item) => item.id !== optimisticId));
        if (error instanceof ApiError && error.status === 402)
          setUser({ ...user, credit_balance: 0 });
        throw error;
      } finally {
        setBusy(false);
        void api<User>('/user')
          .then((fresh) => {
            if (active.current) setUser(fresh);
          })
          .catch(() => {});
      }
    },
    [busy, setUser, user],
  );

  return (
    <ConversationContext.Provider
      value={{
        conversationId,
        messages,
        loading,
        busy,
        panelOpen,
        setPanelOpen,
        selectConversation,
        startNewConversation,
        send,
      }}
    >
      {children}
    </ConversationContext.Provider>
  );
}

export function useConversation() {
  const value = useContext(ConversationContext);
  if (!value) throw new Error('useConversation hors ConversationProvider');
  return value;
}
