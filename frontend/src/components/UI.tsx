import { Link } from 'react-router-dom';
import type { ReactNode } from 'react';
import { Icon, type IconName } from './Icon';
import type { Doc } from '../services/api';
import { statusLabel } from '../services/hooks';
import s from './UI.module.css';

export function DocumentStatus({
  status,
  inList = false,
}: {
  status: Doc['status'];
  inList?: boolean;
}) {
  if (inList && status === 'ready') return <span className="pill ready">Consulter</span>;
  return <span className={'pill ' + status}>{statusLabel[status]}</span>;
}

export function ActionLink({
  to,
  icon,
  children,
}: {
  to: string;
  icon: IconName;
  children: ReactNode;
}) {
  return (
    <Link className="btn primary" to={to}>
      <Icon name={icon} size={18} />
      {children}
    </Link>
  );
}
export function Panel({ title, to, children }: { title: string; to: string; children: ReactNode }) {
  return (
    <section className={s.panel}>
      <header>
        <h2>{title}</h2>
        <Link to={to} aria-label={'Voir tout — ' + title}>
          Voir tout <Icon name="arrow" size={16} />
        </Link>
      </header>
      {children}
    </section>
  );
}
