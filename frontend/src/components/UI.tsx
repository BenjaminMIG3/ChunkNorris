import { Link } from 'react-router-dom';
import type { ReactNode } from 'react';
import { Icon, type IconName } from './Icon';
import s from './UI.module.css';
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
    <Link className={s.action} to={to}>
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
