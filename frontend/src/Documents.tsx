import { useRef, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { api, ApiError, type Doc, type Page } from './services/api';
import { date, usePage, useQuery, useSession, useAction } from './services/hooks';
import { Download, Feedback, Loading, Pager } from './components/Controls';
import { ActionLink, DocumentStatus } from './components/UI';
import { Icon } from './components/Icon';
import s from './Documents.module.css';

const pending = (doc: Doc) => doc.status === 'pending' || doc.status === 'processing';
const polling = (page: Page<Doc>) => page.data.some(pending);
export function Documents() {
  const page = usePage();
  const query = useQuery<Page<Doc>>('/documents?page=' + page, polling);
  const [search, setSearch] = useState('');
  const searchInput = useRef<HTMLInputElement>(null);
  function clearSearch() {
    setSearch('');
    searchInput.current?.focus();
  }
  if (!query.data) return <Loading {...query} />;
  const term = search.trim().toLowerCase();
  const docs = query.data.data.filter((doc) =>
    [doc.title, doc.original_filename].some((value) => value.toLowerCase().includes(term)),
  );
  const { total } = query.data.meta;
  return (
    <div className="stack">
      <div className="bar spread">
        <h1>Mes documents</h1>
        {total > 0 && (
          <ActionLink to="/documents/new" icon="upload">
            Ajouter un document
          </ActionLink>
        )}
      </div>
      <section className={s.library} aria-label="Bibliothèque">
        <div className={s.toolbar}>
          <h2>
            <Icon name="folder" /> Bibliothèque <span>{total}</span>
          </h2>
          <div className={s.search} role="search" aria-label="Documents">
            <label htmlFor="document-search">Rechercher sur cette page</label>
            <div className={s.field}>
              <Icon name="search" />
              <input
                id="document-search"
                type="search"
                ref={searchInput}
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                onKeyDown={(e) => {
                  if (e.key === 'Escape') clearSearch();
                }}
                placeholder="Titre ou nom du fichier"
              />
              {search && (
                <button type="button" aria-label="Effacer la recherche" onClick={clearSearch}>
                  <Icon name="close" size={18} />
                </button>
              )}
            </div>
          </div>
        </div>
        <div className={s.results} aria-live="polite" aria-atomic="true">
          {term &&
            (docs.length
              ? `${docs.length} résultat${docs.length > 1 ? 's' : ''} sur cette page`
              : 'Aucun document correspondant sur cette page.')}
        </div>
        {docs.length > 0 && (
          <div className={s.head} aria-hidden="true">
            <span>Document</span>
            <span>Ajouté le</span>
            <span>Suivi</span>
          </div>
        )}
        {docs.map((doc) => {
          const format = doc.original_filename.split('.').pop()?.toUpperCase();
          return (
            <Link className={s.row} key={doc.id} to={'/documents/' + doc.id}>
              <div className={s.file}>
                <span className={s.format} data-format={format}>
                  <Icon name="file" size={18} />
                  {format}
                </span>
                <div>
                  <strong>{doc.title}</strong>
                  <p>
                    {doc.original_filename} · {Math.ceil(doc.byte_size / 1024)} Ko
                  </p>
                </div>
              </div>
              <time dateTime={doc.created_at}>{date(doc.created_at)}</time>
              <DocumentStatus status={doc.status} inList />
              <Icon name="right" size={18} />
            </Link>
          );
        })}
        {!docs.length && (total > 0 || term) && (
          <div className={s.empty}>
            {term ? (
              <button className="text" onClick={clearSearch}>
                Effacer la recherche
              </button>
            ) : (
              <p>Aucun document sur cette page.</p>
            )}
          </div>
        )}
        <Pager meta={query.data.meta} />
      </section>
      <section className={s.banner}>
        <div>
          <h2>{total ? 'Interrogez vos documents' : 'Ajoutez votre premier document'}</h2>
          <p>
            {total
              ? 'Posez une question à l’assistant pour retrouver les passages utiles dans vos fichiers prêts.'
              : 'Importez un PDF contenant du texte, un document Word ou un fichier TXT pour obtenir des réponses sourcées.'}
          </p>
          {total ? (
            <Link className="text" to="/chat">
              <Icon name="spark" size={18} /> Ouvrir l’assistant IA <Icon name="arrow" size={16} />
            </Link>
          ) : (
            <ActionLink to="/documents/new" icon="upload">
              Ajouter un document
            </ActionLink>
          )}
        </div>
        <div className={s.art} aria-hidden="true">
          <span>PDF</span>
          <span>DOCX</span>
          <span>TXT</span>
          <Icon name="spark" size={32} />
        </div>
      </section>
      {total === 0 && (
        <section className="box">
          <h2>De l’import à la réponse</h2>
          <ol className={s.steps}>
            <li>
              <Icon name="upload" />
              <strong>1. Choisissez un fichier</strong>
              <p>Donnez-lui un titre pour le retrouver facilement.</p>
            </li>
            <li>
              <Icon name="file" />
              <strong>2. Suivez l’analyse</strong>
              <p>
                Quand l’analyse est terminée, cliquez sur « Consulter » pour ouvrir la fiche du
                document.
              </p>
            </li>
            <li>
              <Icon name="spark" />
              <strong>3. Vérifiez les sources</strong>
              <p>Posez votre question, puis ouvrez les extraits cités dans la réponse.</p>
            </li>
          </ol>
        </section>
      )}
    </div>
  );
}

export function DocumentEditor() {
  const { id } = useParams();
  const path = '/documents/' + Number(id);
  const query = useQuery<Doc>(id ? path : null, pending);
  const doc = query.data;
  const { user } = useSession();
  const navigate = useNavigate();
  const action = useAction();
  const [file, setFile] = useState<File>();
  if (id && !doc) return <Loading {...query} />;
  return (
    <div className="stack narrow">
      <Link className="text" to="/documents">
        ← Mes documents
      </Link>
      <h1>{doc ? doc.title : 'Ajouter un document'}</h1>
      {doc && (
        <section className="box">
          <div className="bar spread">
            <DocumentStatus status={doc.status} />
            <Download path={path + '/download'} name={doc.original_filename} label="Télécharger" />
          </div>
          <p>
            {doc.original_filename} · {Math.ceil(doc.byte_size / 1024)} Ko
          </p>
          <p>
            Ajouté par {user.name} le {date(doc.created_at)}
          </p>
          {doc.status === 'failed' && (
            <p role="alert">
              Analyse impossible. Vérifiez que le fichier contient du texte lisible avant un nouvel
              envoi.
            </p>
          )}
        </section>
      )}
      <form
        className="box"
        onSubmit={(e) => {
          e.preventDefault();
          const fields = new FormData(e.currentTarget);
          void action.run(async () => {
            if (doc) {
              await api(path, 'PATCH', Object.fromEntries(fields));
              query.refresh();
              return 'Modifications enregistrées.';
            }
            if (!file) throw new ApiError(422, 'Choisissez un fichier.');
            if (!/\.(pdf|docx?|txt)$/i.test(file.name))
              throw new ApiError(422, 'Choisissez un document PDF, Word ou TXT.');
            if (!file.size) throw new ApiError(422, 'Le fichier est vide.');
            fields.set('file', file);
            const saved = await api<Doc>('/documents', 'POST', fields);
            navigate('/documents/' + saved.id, { replace: true });
          });
        }}
      >
        {!doc && (
          <label
            className="drop"
            onDragOver={(e) => e.preventDefault()}
            onDrop={(e) => {
              e.preventDefault();
              const input = e.currentTarget.querySelector('input');
              if (input) input.value = '';
              const selected = e.dataTransfer.files[0];
              if (selected) setFile(selected);
            }}
          >
            Déposez un fichier ou choisissez-le sur votre appareil
            <input
              type="file"
              accept=".pdf,.txt,.docx,.doc"
              onChange={(e) => setFile(e.target.files?.[0])}
            />
            <small>{file?.name || 'PDF texte, TXT ou Word'}</small>
          </label>
        )}
        <label>
          Titre
          <input
            name="title"
            defaultValue={doc?.title}
            placeholder={file?.name || 'Titre du document'}
            maxLength={255}
            required={!!doc}
          />
        </label>
        <label>
          Description
          <textarea
            rows={4}
            name="description"
            maxLength={5000}
            defaultValue={doc?.description ?? ''}
          />
        </label>
        <Feedback {...action} />
        <div className="bar spread">
          <button className="btn primary" disabled={action.busy}>
            {doc ? 'Enregistrer' : 'Importer'}
          </button>
          {doc && (
            <button
              type="button"
              className="btn danger"
              disabled={action.busy}
              onClick={() => {
                if (confirm('Supprimer définitivement « ' + doc.title + ' » et ses passages ?'))
                  void action.run(async () => {
                    await api(path, 'DELETE');
                    navigate('/documents', { replace: true });
                  });
              }}
            >
              Supprimer
            </button>
          )}
        </div>
      </form>
    </div>
  );
}
