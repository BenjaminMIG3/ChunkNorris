import { useState } from 'react';
import { Link } from 'react-router-dom';
import { api } from './services/api';
import { useSession, useQuery, useAction, date } from './services/hooks';
import { Feedback, Loading, Download } from './components/Controls';
type Product = {
  id: number;
  name: string;
  description: string;
  unit_price_ht_cents: number;
  currency: string;
  credits: number;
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
  amount_ttc_cents: number;
  currency: string;
  issued_at: string;
};
const money = (cents: number, currency: string) =>
  new Intl.NumberFormat('fr-FR', { style: 'currency', currency }).format(cents / 100);
const reasons: Record<string, string> = {
  signup_bonus: 'Bonus de bienvenue',
  chat_query: 'Question à l’assistant',
  purchase: 'Achat de crédits',
};
export function Credits() {
  const { user, setUser } = useSession();
  const balance = useQuery<Balance>('/credits');
  const products = useQuery<{ data: Product[] }>('/credits/products');
  const [selected, select] = useState<Product>();
  const action = useAction();
  if (!balance.data) return <Loading {...balance} />;
  return (
    <div className="stack">
      <div className="bar spread">
        <h1>Mes crédits</h1>
        <Link className="text" to="/billing">
          Mes factures
        </Link>
      </div>
      <div className="box welcome">
        <h2>{balance.data.credit_balance} crédits disponibles</h2>
        <p>Une question coûte un crédit. Les paiements sont simulés, sans débit bancaire.</p>
      </div>
      {!products.data ? (
        <Loading {...products} />
      ) : !products.data.data.length ? (
        <p>Aucun pack disponible.</p>
      ) : (
        <div className="cards">
          {products.data.data.map((p) => (
            <article key={p.id} className="box">
              <h2>{p.name}</h2>
              <p>{p.description}</p>
              <strong>
                {p.credits} crédits · {money(p.unit_price_ht_cents, p.currency)} HT
              </strong>
              <button className="btn" disabled={action.busy} onClick={() => select(p)}>
                Choisir ce pack
              </button>
            </article>
          ))}
        </div>
      )}
      {selected && (
        <section className="box">
          <h2>Confirmer le paiement simulé</h2>
          <p>
            {selected.name} · {selected.credits} crédits ·{' '}
            {money(selected.unit_price_ht_cents, selected.currency)} HT
          </p>
          <div className="bar">
            <button
              className="btn primary"
              disabled={action.busy}
              onClick={() =>
                action.run(async () => {
                  const result = await api<{ credit_balance: number; invoice: Invoice }>(
                    '/credits/purchase-simulated',
                    'POST',
                    { product_id: selected.id },
                  );
                  setUser({ ...user, credit_balance: result.credit_balance });
                  select(undefined);
                  balance.refresh();
                  return (
                    'Paiement simulé enregistré · Facture ' +
                    result.invoice.number +
                    ' · ' +
                    money(result.invoice.amount_ttc_cents, selected.currency) +
                    ' TTC'
                  );
                })
              }
            >
              Confirmer l’achat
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
    </div>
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
              <p>{date(item.issued_at)}</p>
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
