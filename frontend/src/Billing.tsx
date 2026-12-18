import { useEffect, useMemo, useState } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { api, ApiError } from './services/api';
import { useSession, useQuery, useAction, date } from './services/hooks';
import { Feedback, Loading, Download } from './components/Controls';
import { Icon } from './components/Icon';
import { ActionLink } from './components/UI';
import styles from './Invoices.module.css';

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

function CheckoutBanner({ outcome, onDismiss }: { outcome: string; onDismiss: () => void }) {
  const copy: Record<string, { title: string; body: string }> = {
    success: {
      title: 'Paiement réussi',
      body: 'Confirmation en cours : crédits et facture arrivent sous quelques secondes. Consultez ensuite « Factures ».',
    },
    cancel: {
      title: 'Paiement annulé',
      body: 'Aucun débit n’a été effectué. Vous pouvez reprendre un pack ci-dessous.',
    },
    failed: {
      title: 'Paiement refusé',
      body: 'La carte a été refusée ou la session a expiré. Aucun crédit n’a été ajouté. Réessayez ou utilisez l’achat simulé.',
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
  const [pending, setPending] = useState(readCheckout);
  const action = useAction();
  const checkout = params.get('checkout');

  // Cancel / failed : vider le panier local. Success : on garde payment_id pour /confirm
  if (checkout && (checkout === 'cancel' || checkout === 'failed') && pending) {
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
    const stored = readCheckout();
    let cancelled = false;
    let n = 0;

    const tick = async () => {
      if (cancelled) return;
      n += 1;
      try {
        if (stored?.payment_id) {
          const result = await api<{
            status: string;
            credit_balance: number;
            invoice: { number: string } | null;
          }>('/credits/payments/' + stored.payment_id + '/confirm', 'POST');
          if (cancelled) return;
          if (result.status === 'captured') {
            setUser({ ...user, credit_balance: result.credit_balance });
            clearCheckout();
            setPending(null);
            balance.refresh();
            return;
          }
        }
      } catch {
        // webhook / confirm encore en cours
      }
      balance.refresh();
      if (n < 8) window.setTimeout(tick, 2000);
      else {
        clearCheckout();
        setPending(null);
      }
    };

    void tick();
    return () => {
      cancelled = true;
    };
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
    clearCheckout();
    setPending(null);
    balance.refresh();
    return (
      'Achat simulé · +' +
      product.credits +
      ' crédits · Facture ' +
      result.invoice.number +
      ' · ' +
      money(result.invoice.amount_ttc_cents, product.currency) +
      ' TTC'
    );
  }

  function buyStripeOrSimulated(product: Product) {
    return action.run(async () => {
      try {
        await startStripe(product);
        return;
      } catch (e) {
        // Stripe non configuré → bascule simulé ; sinon afficher l’erreur API
        if (e instanceof ApiError && e.status === 503) {
          return buySimulated(product);
        }
        throw e;
      }
    });
  }

  function dismissCheckout() {
    clearCheckout();
    setPending(null);
    const next = new URLSearchParams(params);
    next.delete('checkout');
    setParams(next, { replace: true });
  }

  if (!balance.data) return <Loading {...balance} />;

  return (
    <div className="stack">
      <div className="bar spread">
        <h1>Boutique de crédits</h1>
        <Link className="text" to="/billing">
          Mes factures
        </Link>
      </div>

      {checkout && ['success', 'cancel', 'failed'].includes(checkout) && (
        <CheckoutBanner outcome={checkout} onDismiss={dismissCheckout} />
      )}

      <div className="box welcome">
        <h2>{balance.data.credit_balance} crédits disponibles</h2>
        <p>
          1 crédit = 1 question à l’assistant. Choisissez un pack ci-dessous : paiement Stripe, ou
          achat simulé si Stripe n’est pas configuré.
        </p>
      </div>

      {pending && !checkout && (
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

      <Feedback {...action} />

      {!products.data ? (
        <Loading {...products} />
      ) : !products.data.data.length ? (
        <section className="box">
          <h2>Catalogue vide</h2>
          <p>
            Aucun pack n’est encore publié côté serveur. Relancez le seed catalogue (
            <code>ProductCatalogSeeder</code>) puis actualisez.
          </p>
          <button className="btn primary" type="button" onClick={() => products.refresh()}>
            Actualiser le catalogue
          </button>
        </section>
      ) : (
        <>
          {units.length > 0 && (
            <section className="stack">
              <h2>À l’unité</h2>
              <div className="cards">
                {units.map((p) => (
                  <ProductCard
                    key={p.id}
                    product={p}
                    busy={action.busy}
                    onStripe={() => buyStripeOrSimulated(p)}
                    onSimulated={() => action.run(() => buySimulated(p))}
                  />
                ))}
              </div>
            </section>
          )}
          {packs.length > 0 && (
            <section className="stack">
              <h2>Packs</h2>
              <div className="cards">
                {packs.map((p) => (
                  <ProductCard
                    key={p.id}
                    product={p}
                    busy={action.busy}
                    onStripe={() => buyStripeOrSimulated(p)}
                    onSimulated={() => action.run(() => buySimulated(p))}
                  />
                ))}
              </div>
            </section>
          )}
        </>
      )}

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
  onStripe,
  onSimulated,
}: {
  product: Product;
  busy: boolean;
  onStripe: () => void;
  onSimulated: () => void;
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
      <div className="bar">
        <button className="btn primary" type="button" disabled={busy} onClick={onStripe}>
          Acheter
        </button>
        <button className="btn" type="button" disabled={busy} onClick={onSimulated}>
          Achat simulé
        </button>
      </div>
    </article>
  );
}

type InvoiceRow = Invoice & {
  status_label?: string;
  label?: string;
  description?: string;
  credits?: number;
  payment_method_label?: string;
};

export function Invoices() {
  const [status, setStatus] = useState('');
  const [q, setQ] = useState('');
  const [search, setSearch] = useState('');
  const path =
    '/invoices' +
    (() => {
      const p = new URLSearchParams();
      if (status) p.set('status', status);
      if (search) p.set('q', search);
      const s = p.toString();
      return s ? '?' + s : '';
    })();
  const query = useQuery<{ data: InvoiceRow[] }>(path);

  const filtered = Boolean(status || search);

  function resetFilters() {
    setStatus('');
    setQ('');
    setSearch('');
  }

  return (
    <div className="stack">
      <div className="bar spread">
        <div>
          <h1>Achats et factures</h1>
          <p className="subtitle">Retrouvez vos achats de crédits et téléchargez vos factures.</p>
        </div>
        <ActionLink to="/credits" icon="coins">
          Boutique de crédits
        </ActionLink>
      </div>

      <section className={styles.history} aria-labelledby="invoice-history">
        <header className="bar spread">
          <h2 id="invoice-history">
            <Icon name="history" /> Historique des achats
          </h2>
          {filtered && (
            <button className="text" type="button" onClick={resetFilters}>
              <Icon name="close" size={16} />
              Réinitialiser les filtres
            </button>
          )}
        </header>
        <div className={`bar filters ${styles.filters}`}>
          <label>
            Statut{' '}
            <select value={status} onChange={(e) => setStatus(e.target.value)}>
              <option value="">Tous</option>
              <option value="issued">Émise</option>
              <option value="paid">Payée</option>
              <option value="credited">Avoir / remboursée</option>
              <option value="cancelled">Annulée</option>
            </select>
          </label>
          <label>
            Rechercher une facture
            <input
              type="search"
              placeholder="Numéro, pack, moyen de paiement…"
              value={q}
              onChange={(e) => setQ(e.target.value)}
              onKeyDown={(e) => {
                if (e.key === 'Enter') setSearch(q.trim());
              }}
            />
          </label>
          <button className="btn primary" type="button" onClick={() => setSearch(q.trim())}>
            <Icon name="search" size={17} /> Filtrer
          </button>
        </div>

        {!query.data ? (
          <Loading {...query} />
        ) : !query.data.data.length ? (
          <div className={styles.empty}>
            {filtered ? (
              <>
                <Icon name="search" size={36} />
                <h3>Aucune facture ne correspond à ces filtres</h3>
                <p>
                  Essayez un autre numéro de facture ou sélectionnez « Tous » dans la liste des
                  statuts.
                </p>
              </>
            ) : (
              <>
                <div className={styles.art} aria-hidden="true">
                  <div className={styles.receipt}>
                    <Icon name="invoice" size={24} />
                  </div>
                  <span>
                    <Icon name="coins" size={26} />
                  </span>
                </div>
                <h3>Votre première facture apparaîtra ici</h3>
                <p>
                  Après un achat de crédits, vous retrouverez ici le détail du paiement et les
                  fichiers à télécharger.
                </p>
                <Link className="text" to="/credits">
                  Découvrir les packs de crédits <Icon name="arrow" size={17} />
                </Link>
              </>
            )}
          </div>
        ) : (
          <>
            <div className={styles.columns} aria-hidden="true">
              <span>Facture et paiement</span>
              <span>Statut</span>
              <span>Montant TTC</span>
              <span>Télécharger</span>
            </div>
            {query.data.data.map((item) => (
              <article key={item.id} className={styles.row}>
                <div className={styles.details}>
                  <Icon name="invoice" />
                  <div>
                    <h3>{item.number}</h3>
                    <p>{item.description || item.label || 'Achat de crédits'}</p>
                    <p>
                      <time dateTime={item.issued_at}>{date(item.issued_at)}</time>
                      {item.payment_method_label ? ' · ' + item.payment_method_label : ''}
                    </p>
                  </div>
                </div>
                <span className={styles.status} data-status={item.status}>
                  {item.status_label || invoiceStatus[item.status || ''] || item.status || '—'}
                </span>
                <strong className={styles.amount}>
                  {money(item.amount_ttc_cents, item.currency)} <small>TTC</small>
                </strong>
                <div className={styles.downloads}>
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
          </>
        )}
      </section>
      <aside className={styles.formats} aria-label="Formats de téléchargement">
        <div>
          <span>PDF</span>
          <p>Pour lire, imprimer ou transmettre votre facture.</p>
        </div>
        <div>
          <span>XML</span>
          <p>Pour importer les données dans un logiciel de comptabilité compatible.</p>
        </div>
      </aside>
    </div>
  );
}
