import { useEffect, useMemo, useState } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { api, ApiError } from './services/api';
import { useSession, useQuery, useAction, date } from './services/hooks';
import { Feedback, Loading, Download } from './components/Controls';

type Product = {
  id: number;
  code: string;
  name: string;
  description: string;
  type: 'credits_unit' | 'credits_pack' | string;
  credits: number;
  unit_price_ht_cents: number;
  vat_amount_cents: number;
  amount_ttc_cents: number;
  price_per_credit_ht_cents: number;
  currency: string;
};

type Balance = {
  credit_balance: number;
  ledger: {
    id: number;
    delta: number;
    balance_after: number;
    reason: string;
    created_at: string;
  }[];
};

type Invoice = {
  id: number;
  number: string;
  status?: string;
  amount_ttc_cents: number;
  currency: string;
  issued_at: string;
};

type CheckoutResult = {
  checkout_url: string;
  purchase_id: number;
  payment_id: number;
  session_id: string;
};

const checkoutKey = 'chunknorris.checkout';
const money = (cents: number, currency: string) =>
  new Intl.NumberFormat('fr-FR', { style: 'currency', currency }).format(cents / 100);

const reasons: Record<string, string> = {
  signup_bonus: 'Bonus de bienvenue',
  chat_query: 'Question à l’assistant',
  purchase: 'Achat de crédits',
  refund: 'Remboursement',
  chargeback: 'Litige / opposition',
};

const invoiceStatus: Record<string, string> = {
  issued: 'Émise',
  paid: 'Payée',
  credited: 'Avoir / remboursée',
  cancelled: 'Annulée',
};

function storeCheckout(data: { payment_id: number; session_id: string; purchase_id: number }) {
  sessionStorage.setItem(checkoutKey, JSON.stringify(data));
}

function readCheckout(): { payment_id: number; session_id: string; purchase_id: number } | null {
  try {
    const raw = sessionStorage.getItem(checkoutKey);
    return raw ? JSON.parse(raw) : null;
  } catch {
    return null;
  }
}

function clearCheckout() {
  sessionStorage.removeItem(checkoutKey);
}

function CheckoutBanner({
  outcome,
  onDismiss,
}: {
  outcome: string;
  onDismiss: () => void;
}) {
  const copy: Record<string, { title: string; body: string; tone: 'ok' | 'warn' | 'err' }> = {
    success: {
      title: 'Paiement réussi',
      body: 'Vos crédits seront crédités dès confirmation Stripe (quelques secondes). Consultez aussi vos factures.',
      tone: 'ok',
    },
    cancel: {
      title: 'Paiement annulé',
      body: 'Aucun débit n’a été effectué. Vous pouvez reprendre un pack ci-dessous.',
      tone: 'warn',
    },
    failed: {
      title: 'Paiement refusé',
      body: 'La carte a été refusée ou la session a expiré. Aucun crédit n’a été ajouté. Réessayez ou choisissez un autre moyen.',
      tone: 'err',
    },
  };
  const msg = copy[outcome] ?? copy.cancel;
  return (
    <section className="box" role="status">
      <h2>{msg.title}</h2>
      <p>{msg.body}</p>
      <div className="bar">
        {outcome === 'success' && (
          <Link className="btn primary" to="/billing">
            Voir mes factures
          </Link>
        )}
        <button className="btn" type="button" onClick={onDismiss}>
          Fermer
        </button>
      </div>
    </section>
  );
}

export function Credits() {
  const { user, setUser } = useSession();
  const [params, setParams] = useSearchParams();
  const navigate = useNavigate();
  const balance = useQuery<Balance>('/credits');
  const products = useQuery<{ data: Product[] }>('/credits/products');
  const [selected, select] = useState<Product>();
  const [pending, setPending] = useState(readCheckout);
  const action = useAction();
  const checkout = params.get('checkout');

  // Retour cancel/failed : vider le panier local pendant le render (pas d’effet)
  if (checkout && checkout !== 'success' && pending) {
    clearCheckout();
    setPending(null);
  }

  useEffect(() => {
    if (!checkout || !['success', 'cancel', 'failed'].includes(checkout)) return;
    balance.refresh();
    // Intentional: run once per checkout query value
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [checkout]);

  useEffect(() => {
    if (checkout !== 'success') return;
    let n = 0;
    const timer = window.setInterval(() => {
      n += 1;
      balance.refresh();
      if (n >= 6) {
        window.clearInterval(timer);
        clearCheckout();
        setPending(null);
      }
    }, 2000);
    return () => window.clearInterval(timer);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [checkout]);

  if (balance.data && balance.data.credit_balance !== user.credit_balance) {
    setUser({ ...user, credit_balance: balance.data.credit_balance });
  }

  const units = useMemo(
    () => products.data?.data.filter((p) => p.type === 'credits_unit') ?? [],
    [products.data],
  );
  const packs = useMemo(
    () => products.data?.data.filter((p) => p.type !== 'credits_unit') ?? [],
    [products.data],
  );

  async function startStripe(product: Product) {
    const result = await api<CheckoutResult>('/credits/checkout', 'POST', {
      product_id: product.id,
    });
    storeCheckout({
      payment_id: result.payment_id,
      session_id: result.session_id,
      purchase_id: result.purchase_id,
    });
    window.location.assign(result.checkout_url);
  }

  async function buySimulated(product: Product) {
    const result = await api<{ credit_balance: number; invoice: Invoice }>(
      '/credits/purchase-simulated',
      'POST',
      { product_id: product.id },
    );
    setUser({ ...user, credit_balance: result.credit_balance });
    select(undefined);
    clearCheckout();
    setPending(null);
    balance.refresh();
    return (
      'Achat simulé · Facture ' +
      result.invoice.number +
      ' · ' +
      money(result.invoice.amount_ttc_cents, product.currency) +
      ' TTC'
    );
  }

  function dismissCheckout() {
    const next = new URLSearchParams(params);
    next.delete('checkout');
    setParams(next, { replace: true });
  }

  if (!balance.data) return <Loading {...balance} />;

  return (
    <div className="stack">
      <div className="bar spread">
        <h1>Mes crédits</h1>
        <Link className="text" to="/billing">
          Mes factures
        </Link>
      </div>

      {checkout && ['success', 'cancel', 'failed'].includes(checkout) && (
        <CheckoutBanner outcome={checkout} onDismiss={dismissCheckout} />
      )}

      <div className="box welcome">
        <h2>{balance.data.credit_balance} crédits disponibles</h2>
        <p>Une question à l’assistant consomme 1 crédit. Paiement sécurisé via Stripe Checkout.</p>
      </div>

      {pending && checkout !== 'success' && (
        <section className="box">
          <h2>Paiement en cours</h2>
          <p>Une session Stripe est encore ouverte pour ce compte.</p>
          <button
            className="btn"
            type="button"
            disabled={action.busy}
            onClick={() =>
              action.run(async () => {
                await api('/credits/payments/' + pending.payment_id + '/cancel', 'POST');
                clearCheckout();
                setPending(null);
                return 'Paiement annulé. Aucun crédit n’a été ajouté.';
              })
            }
          >
            Annuler ce paiement
          </button>
        </section>
      )}

      {!products.data ? (
        <Loading {...products} />
      ) : !products.data.data.length ? (
        <p>Aucun pack disponible.</p>
      ) : (
        <>
          {units.length > 0 && (
            <section className="stack">
              <h2>À l’unité</h2>
              <div className="cards">
                {units.map((p) => (
                  <ProductCard key={p.id} product={p} busy={action.busy} onPick={() => select(p)} />
                ))}
              </div>
            </section>
          )}
          {packs.length > 0 && (
            <section className="stack">
              <h2>Packs</h2>
              <div className="cards">
                {packs.map((p) => (
                  <ProductCard key={p.id} product={p} busy={action.busy} onPick={() => select(p)} />
                ))}
              </div>
            </section>
          )}
        </>
      )}

      {selected && (
        <section className="box">
          <h2>Confirmer l’achat</h2>
          <p>
            {selected.name} · {selected.credits} crédits ·{' '}
            {money(selected.amount_ttc_cents, selected.currency)} TTC
          </p>
          <p>
            HT {money(selected.unit_price_ht_cents, selected.currency)} · TVA{' '}
            {money(selected.vat_amount_cents, selected.currency)} ·{' '}
            {money(selected.price_per_credit_ht_cents, selected.currency)} HT / crédit
          </p>
          <div className="bar">
            <button
              className="btn primary"
              disabled={action.busy}
              onClick={() =>
                action.run(async () => {
                  try {
                    await startStripe(selected);
                    return;
                  } catch (e) {
                    if (e instanceof ApiError && (e.status === 503 || e.status === 422)) {
                      return buySimulated(selected);
                    }
                    throw e;
                  }
                })
              }
            >
              Payer avec Stripe
            </button>
            <button
              className="btn"
              disabled={action.busy}
              onClick={() => action.run(() => buySimulated(selected))}
            >
              Achat simulé (dev)
            </button>
            <button className="btn" disabled={action.busy} onClick={() => select(undefined)}>
              Annuler
            </button>
          </div>
        </section>
      )}

      <Feedback {...action} />

      <section className="box">
        <h2>Derniers mouvements</h2>
        {!balance.data.ledger.length && <p>Aucun mouvement.</p>}
        {balance.data.ledger.map((entry) => (
          <div className="line" key={entry.id}>
            <div>
              {reasons[entry.reason] || entry.reason}
              <p>{date(entry.created_at)}</p>
            </div>
            <strong>
              {entry.delta > 0 ? '+' : ''}
              {entry.delta} · Solde {entry.balance_after}
            </strong>
          </div>
        ))}
      </section>

      <p>
        <button className="text" type="button" onClick={() => navigate('/chat')}>
          Retour à l’assistant
        </button>
      </p>
    </div>
  );
}

function ProductCard({
  product,
  busy,
  onPick,
}: {
  product: Product;
  busy: boolean;
  onPick: () => void;
}) {
  return (
    <article className="box">
      <p>{product.type === 'credits_unit' ? 'Unité' : 'Pack'}</p>
      <h2>{product.name}</h2>
      <p>{product.description}</p>
      <strong>
        {product.credits} crédits · {money(product.amount_ttc_cents, product.currency)} TTC
      </strong>
      <p>
        HT {money(product.unit_price_ht_cents, product.currency)} · TVA{' '}
        {money(product.vat_amount_cents, product.currency)} ·{' '}
        {money(product.price_per_credit_ht_cents, product.currency)} HT / crédit
      </p>
      <button className="btn" disabled={busy} onClick={onPick}>
        Choisir
      </button>
    </article>
  );
}

export function Invoices() {
  const query = useQuery<{ data: Invoice[] }>('/invoices');
  if (!query.data) return <Loading {...query} />;
  return (
    <div className="stack">
      <h1>Achats et factures</h1>
      <section className="box">
        {!query.data.data.length && (
          <p>
            Aucun achat pour le moment.{' '}
            <Link className="text" to="/credits">
              Voir les packs
            </Link>
          </p>
        )}
        {query.data.data.map((item) => (
          <article key={item.id} className="line">
            <div>
              <strong>
                {item.number} · {money(item.amount_ttc_cents, item.currency)} TTC
              </strong>
              <p>
                {date(item.issued_at)}
                {item.status ? ' · ' + (invoiceStatus[item.status] || item.status) : ''}
              </p>
            </div>
            <div className="bar">
              {['pdf', 'xml'].map((ext) => (
                <Download
                  key={ext}
                  path={'/invoices/' + item.id + '/' + ext}
                  name={item.number + '.' + ext}
                  label={ext.toUpperCase()}
                />
              ))}
            </div>
          </article>
        ))}
      </section>
    </div>
  );
}
