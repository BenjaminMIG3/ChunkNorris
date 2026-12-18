import test, { after, beforeEach } from 'node:test';
import assert from 'node:assert/strict';
import { mkdtempSync, rmSync } from 'node:fs';
import { build } from 'vite';
import { createElement as h } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { MemoryRouter } from 'react-router-dom';

// Compile the production TSX with Vite without a browser or a listening server.
const outDir = mkdtempSync('node_modules/.frontend-test-');
after(() => rmSync(outDir, { recursive: true, force: true }));
await build({ logLevel: 'error', build: { ssr: 'tests/entry.ts', outDir, copyPublicDir: false } });
const {
  api,
  tokenKey,
  Session,
  Auth,
  Profile,
  Admin,
  DocumentEditor,
  ConversationProvider,
  Chat,
  Bubble,
} = await import('../' + outDir + '/entry.js');
let token;
Object.defineProperty(globalThis, 'sessionStorage', {
  configurable: true,
  value: {
    getItem(key) {
      if (key === 'chunknorris.activeConversation') return null;
      assert.equal(key, tokenKey);
      return token;
    },
    removeItem() {
      token = null;
    },
  },
});
beforeEach(() => {
  token = null;
});
test('Sanctum token and JSON serialization', async () => {
  token = 'example';
  globalThis.fetch = async (url, options) => {
    assert.match(url, /\/api\/conversations\/5\/messages$/);
    assert.equal(options.method, 'POST');
    assert.equal(options.headers.get('authorization'), 'Bearer example');
    assert.equal(options.headers.get('content-type'), 'application/json');
    assert.equal(options.body, JSON.stringify({ content: 'Bonjour' }));
    return Response.json({ found: false, sources: [] }, { status: 201 });
  };
  assert.equal(
    (await api('/conversations/5/messages', 'POST', { content: 'Bonjour' })).found,
    false,
  );
});
test('multipart uploads leave the boundary to the browser', async () => {
  const form = new FormData();
  form.set('file', new Blob(['texte']), 'test.txt');
  globalThis.fetch = async (_, options) => {
    assert.equal(options.headers.has('content-type'), false);
    assert.equal(options.body, form);
    return Response.json({ id: 1 }, { status: 201 });
  };
  assert.equal((await api('/documents', 'POST', form)).id, 1);
});
test('logout accepts an empty response', async () => {
  globalThis.fetch = async () => new Response(null, { status: 204 });
  assert.equal(await api('/logout', 'POST'), undefined);
});
test('unauthorized response clears the token and signals the UI', async () => {
  token = 'old';
  globalThis.window = new EventTarget();
  let expired = false;
  window.addEventListener('session-expired', () => {
    expired = true;
  });
  globalThis.fetch = async () => new Response(null, { status: 401 });
  await assert.rejects(api('/user'), { status: 401 });
  assert.equal(token, null);
  assert.ok(expired);
});
test('validation details are shown and server traces are hidden', async () => {
  globalThis.fetch = async () =>
    Response.json({ errors: { email: ['Adresse invalide'] } }, { status: 422 });
  await assert.rejects(api('/register', 'POST', {}), { message: 'Adresse invalide' });
  globalThis.fetch = async () => Response.json({ message: 'trace' }, { status: 500 });
  await assert.rejects(api('/documents'), (e) => !e.message.includes('trace'));
});
test('invalid responses and insufficient credits', async () => {
  globalThis.fetch = async () => new Response('<html>');
  await assert.rejects(api('/user'), { status: 502 });
  globalThis.fetch = async () => new Response(null, { status: 402 });
  await assert.rejects(api('/conversations/2/messages', 'POST', {}), { status: 402 });
});
function render(component, path, credit_balance = 1) {
  const user = { name: 'Lucie', email: 'lucie@example.org', role: 'user', credit_balance };
  return renderToStaticMarkup(
    h(
      MemoryRouter,
      { initialEntries: [path] },
      h(
        Session.Provider,
        { value: { user } },
        component === Chat ? h(ConversationProvider, null, h(Chat)) : h(component),
      ),
    ),
  );
}
test('authentication forms match Laravel field names', () => {
  assert.match(render(Auth, '/login'), /current-password/);
  assert.match(render(Auth, '/register'), /password_confirmation/);
  assert.match(
    render(Auth, '/reset-password?email=lucie%40example.org&token=secret'),
    /lucie@example.org/,
  );
  assert.match(render(Profile, '/settings/security'), /current_password/);
});
test('admin access, document input and empty credit state', () => {
  assert.match(render(Admin, '/admin'), /Accès administrateur requis/);
  assert.match(render(DocumentEditor, '/documents/new'), /type="file"/);
  assert.match(render(Chat, '/chat', 0), /Acheter des crédits/);
  assert.match(render(Chat, '/chat'), /Envoyer/);
});
test('keyboard access to conversation and current account section', () => {
  const chat = render(Chat, '/chat');
  assert.match(chat, /<div[^>]*tabindex="0"[^>]*role="log"/i);
  assert.match(chat, /aria-describedby="chat-keyboard-hint"/);
  assert.match(chat, /id="chat-keyboard-hint"/);
  assert.match(render(Profile, '/settings/security'), /<a[^>]*aria-current="page"[^>]*>Sécurité/);
});
test('citations link to the document and excerpts stay plain text', () => {
  const item = {
    role: 'assistant',
    content: 'Réponse',
    found: true,
    sources: [{ title: 'Guide', excerpt: '<script>unsafe</script>', document_id: 7 }],
  };
  const html = renderToStaticMarkup(h(MemoryRouter, null, h(Bubble, { item })));
  assert.match(html, /\/documents\/7/);
  assert.match(html, /&lt;script&gt;/);
  assert.doesNotMatch(html, /<script>/);
});
test('unanswered questions never display invented passages', () => {
  const item = {
    role: 'assistant',
    content: 'ignored',
    found: false,
    sources: [{ title: 'ignored' }],
  };
  const html = renderToStaticMarkup(h(Bubble, { item }));
  assert.match(html, /Information introuvable/);
  assert.doesNotMatch(html, /ignored/);
});
