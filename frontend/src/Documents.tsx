import { useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { api, ApiError, type Doc, type Page } from './services/api';
import { date, usePage, useQuery, useSession, useAction, statusLabel } from './services/hooks';
import { Download, Feedback, Loading, Pager } from './components/Controls';
import { ActionLink } from './components/UI';
const pending = (doc: Doc) => doc.status === 'pending' || doc.status === 'processing';
const polling = (page: Page<Doc>) => page.data.some(pending);
function Status({ doc }: { doc: Doc }) {
  return <span className={'pill ' + doc.status}>{statusLabel[doc.status]}</span>;
}
export function Documents() {
  const page = usePage();
  const query = useQuery<Page<Doc>>('/documents?page=' + page, polling);
  const [search, setSearch] = useState('');
  if (!query.data) return <Loading {...query} />;
  const docs = query.data.data.filter((doc) =>
    doc.title.toLowerCase().includes(search.toLowerCase()),
  );
  return (
    <div className="stack">
      <div className="bar spread">
        <h1>Mes documents</h1>
        <ActionLink to="/documents/new" icon="upload">
          Ajouter un document
        </ActionLink>
      </div>
      <section className="box">
        <label>
          Rechercher sur cette page
          <input
            type="search"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Titre du document"
          />
        </label>
        {docs.map((doc) => (
          <Link className="line" key={doc.id} to={'/documents/' + doc.id}>
            <div>
              <strong>{doc.title}</strong>
              <p>
                {doc.original_filename} · {date(doc.created_at)}
              </p>
            </div>
            <Status doc={doc} />
          </Link>
        ))}
        {!docs.length && <p>Aucun document {search ? 'correspondant.' : 'à afficher.'}</p>}
        <Pager meta={query.data.meta} />
      </section>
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
            <Status doc={doc} />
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
